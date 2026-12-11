<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Komparasi performa satu kapal terhadap dirinya sendiri antar periode:
 * - yoy: 1 Tahun (Jan–Des, ringkasan KPI YTD apple-to-apple untuk tahun berjalan)
 * - mom: Bulan ke Bulan (harian tanggal 1–31)
 * - dod: Hari ke Hari (dengan deteksi In Port / belum sync dan fallback 2 hari At Sea terakhir)
 */
class VesselPeriodComparison
{
    public const MODES = ['yoy', 'mom', 'dod'];

    /**
     * Definisi metrik lengkap (BBM, Operasional, Engine Performance).
     *
     * @var array<string, array{
     *     group: string,
     *     group_label: string,
     *     label: string,
     *     short_label: string,
     *     unit: string,
     *     decimals: int,
     *     higher_is: string,
     *     delta_mode: string,
     *     stable_threshold: float,
     *     color: string
     * }>
     */
    public const METRICS = [
        'me_nm' => [
            'group' => 'bbm',
            'group_label' => 'Konsumsi BBM',
            'label' => 'BBM M/E per NM',
            'short_label' => 'M/E per NM',
            'unit' => 'L/NM',
            'decimals' => 1,
            'higher_is' => 'worse',
            'delta_mode' => 'pct',
            'stable_threshold' => 2.0,
            'color' => '#0284c7',
        ],
        'mfo_24h' => [
            'group' => 'bbm',
            'group_label' => 'Konsumsi BBM',
            'label' => 'MFO per 24 jam layar',
            'short_label' => 'MFO / 24j',
            'unit' => 'L',
            'decimals' => 0,
            'higher_is' => 'worse',
            'delta_mode' => 'pct',
            'stable_threshold' => 2.0,
            'color' => '#0369a1',
        ],
        'hsd_day' => [
            'group' => 'bbm',
            'group_label' => 'Konsumsi BBM',
            'label' => 'HSD per hari',
            'short_label' => 'HSD / hari',
            'unit' => 'L',
            'decimals' => 0,
            'higher_is' => 'worse',
            'delta_mode' => 'pct',
            'stable_threshold' => 2.0,
            'color' => '#d97706',
        ],
        'speed' => [
            'group' => 'operasional',
            'group_label' => 'Operasional',
            'label' => 'Kecepatan',
            'short_label' => 'Kecepatan',
            'unit' => 'knot',
            'decimals' => 1,
            'higher_is' => 'neutral',
            'delta_mode' => 'pct',
            'stable_threshold' => 2.0,
            'color' => '#059669',
        ],
        'prop_slip' => [
            'group' => 'operasional',
            'group_label' => 'Operasional',
            'label' => 'Propeller Slip',
            'short_label' => 'Prop. Slip',
            'unit' => '%',
            'decimals' => 1,
            'higher_is' => 'worse',
            'delta_mode' => 'pt',
            'stable_threshold' => 1.0,
            'color' => '#0f766e',
        ],
        'exh_max' => [
            'group' => 'engine',
            'group_label' => 'Engine Performance',
            'label' => 'Exhaust Temp Max',
            'short_label' => 'Exh. Max',
            'unit' => '°C',
            'decimals' => 0,
            'higher_is' => 'worse',
            'delta_mode' => 'pct',
            'stable_threshold' => 2.0,
            'color' => '#dc2626',
        ],
        'scav_press' => [
            'group' => 'engine',
            'group_label' => 'Engine Performance',
            'label' => 'Scavenge Air Press',
            'short_label' => 'Scav. Press',
            'unit' => 'bar',
            'decimals' => 2,
            'higher_is' => 'neutral',
            'delta_mode' => 'pct',
            'stable_threshold' => 2.0,
            'color' => '#0d9488',
        ],
        'tc1_rpm' => [
            'group' => 'engine',
            'group_label' => 'Engine Performance',
            'label' => 'T/C No. 1 RPM',
            'short_label' => 'T/C 1 RPM',
            'unit' => 'RPM',
            'decimals' => 0,
            'higher_is' => 'neutral',
            'delta_mode' => 'pct',
            'stable_threshold' => 2.0,
            'color' => '#2563eb',
        ],
        'tc2_rpm' => [
            'group' => 'engine',
            'group_label' => 'Engine Performance',
            'label' => 'T/C No. 2 RPM',
            'short_label' => 'T/C 2 RPM',
            'unit' => 'RPM',
            'decimals' => 0,
            'higher_is' => 'neutral',
            'delta_mode' => 'pct',
            'stable_threshold' => 2.0,
            'color' => '#4f46e5',
        ],
    ];

    public function __construct(private AtSeaAssessment $assessment) {}

    /**
     * @param  array{cmp_year?: int|string|null, cmp_month?: ?string, cmp_date?: ?string, cmp_prev_date?: ?string}  $params
     * @param  ?list<string>  $hsdSources
     * @return array<string, mixed>
     */
    public function compare(
        string $vesselId,
        string $mode = 'yoy',
        array $params = [],
        ?array $hsdSources = null,
        ?Carbon $now = null,
    ): array {
        $mode = in_array($mode, self::MODES, true) ? $mode : 'yoy';
        $nowJakarta = ($now ?? Carbon::now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');
        $today = $nowJakarta->copy()->startOfDay();
        $availability = $this->availability($vesselId, $today);

        return match ($mode) {
            'mom' => $this->compareMom($vesselId, $params, $hsdSources, $today, $availability),
            'dod' => $this->compareDod($vesselId, $params, $hsdSources, $nowJakarta, $today, $availability),
            default => $this->compareYoy($vesselId, $params, $hsdSources, $today, $availability),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  ?list<string>  $hsdSources
     * @param  array<string, mixed>  $availability
     * @return array<string, mixed>
     */
    private function compareYoy(
        string $vesselId,
        array $params,
        ?array $hsdSources,
        Carbon $today,
        array $availability,
    ): array {
        $year = isset($params['cmp_year']) && is_numeric($params['cmp_year'])
            ? (int) $params['cmp_year']
            : $today->year;
        $prevYear = $year - 1;
        $isCurrentYear = $year === $today->year;

        $assessStart = Carbon::create($prevYear, 1, 1, 0, 0, 0, 'Asia/Jakarta')->startOfDay();
        $assessEnd = $isCurrentYear
            ? $today->copy()->endOfDay()
            : Carbon::create($year, 12, 31, 23, 59, 59, 'Asia/Jakarta')->endOfDay();

        $rows = $this->assessedRows($vesselId, $assessStart, $assessEnd);

        $currYearRows = $this->filterDateRange($rows, sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year));
        $prevYearRows = $this->filterDateRange($rows, sprintf('%04d-01-01', $prevYear), sprintf('%04d-12-31', $prevYear));

        if ($isCurrentYear) {
            $currSummaryStart = sprintf('%04d-01-01', $year);
            $currSummaryEnd = $today->toDateString();
            $prevCutoffDay = min($today->day, Carbon::create($prevYear, $today->month, 1, 0, 0, 0, 'Asia/Jakarta')->daysInMonth);
            $prevSummaryStart = sprintf('%04d-01-01', $prevYear);
            $prevSummaryEnd = sprintf('%04d-%02d-%02d', $prevYear, $today->month, $prevCutoffDay);

            $currSummaryRows = $this->filterDateRange($currYearRows, $currSummaryStart, $currSummaryEnd);
            $prevSummaryRows = $this->filterDateRange($prevYearRows, $prevSummaryStart, $prevSummaryEnd);
            $summaryScopeNote = 'Ringkasan KPI memakai periode YTD setara: 1 Jan – '.$this->shortDay($currSummaryEnd).' '.$year
                .' dibanding 1 Jan – '.$this->shortDay($prevSummaryEnd).' '.$prevYear.'. Grafik menampilkan 12 bulan (Jan–Des).';
        } else {
            $currSummaryStart = sprintf('%04d-01-01', $year);
            $currSummaryEnd = sprintf('%04d-12-31', $year);
            $prevSummaryStart = sprintf('%04d-01-01', $prevYear);
            $prevSummaryEnd = sprintf('%04d-12-31', $prevYear);

            $currSummaryRows = $currYearRows;
            $prevSummaryRows = $prevYearRows;
            $summaryScopeNote = 'Perbandingan penuh Januari–Desember '.$year.' terhadap '.$prevYear.'.';
        }

        $currSummary = $this->summarizeRows($currSummaryRows, $hsdSources, false);
        $prevSummary = $this->summarizeRows($prevSummaryRows, $hsdSources, false);
        $isHsdOnly = $this->isHsdOnlyPair($currSummary, $prevSummary);

        $currByMonth = $this->groupBySubstr($currYearRows, 0, 7);
        $prevByMonth = $this->groupBySubstr($prevYearRows, 0, 7);

        $buckets = [];
        for ($month = 1; $month <= 12; $month++) {
            $currKey = sprintf('%04d-%02d', $year, $month);
            $prevKey = sprintf('%04d-%02d', $prevYear, $month);
            $label = Carbon::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta')->locale('id')->translatedFormat('M');
            $buckets[] = [
                'key' => sprintf('%02d', $month),
                'label' => $label,
                'current_label' => $label.' '.$year,
                'previous_label' => $label.' '.$prevYear,
                'current' => $this->summarizeRows($currByMonth[$currKey] ?? [], $hsdSources, false),
                'previous' => $this->summarizeRows($prevByMonth[$prevKey] ?? [], $hsdSources, false),
            ];
        }

        [$metrics, $series] = $this->buildMetricsAndSeries($currSummary, $prevSummary, $buckets, $isHsdOnly);

        return [
            'mode' => 'yoy',
            'title' => $year.' vs '.$prevYear,
            'scope_note' => $summaryScopeNote,
            'is_hsd_only' => $isHsdOnly,
            'current_period' => [
                'label' => $isCurrentYear ? $year.' (YTD)' : (string) $year,
                'short_label' => (string) $year,
                'start' => $currSummaryStart,
                'end' => $currSummaryEnd,
                'sea_days' => $currSummary['sea_days'],
                'distance_nm' => $currSummary['distance_nm'],
            ],
            'previous_period' => [
                'label' => $isCurrentYear ? $prevYear.' (YTD)' : (string) $prevYear,
                'short_label' => (string) $prevYear,
                'start' => $prevSummaryStart,
                'end' => $prevSummaryEnd,
                'sea_days' => $prevSummary['sea_days'],
                'distance_nm' => $prevSummary['distance_nm'],
            ],
            'selected' => [
                'cmp_year' => $year,
                'cmp_month' => $today->format('Y-m'),
                'cmp_date' => $today->toDateString(),
                'cmp_prev_date' => null,
            ],
            'availability' => $availability,
            'metrics' => $metrics,
            'series' => $series,
            'period_context' => [
                'current' => $this->periodContext($currSummaryRows),
                'previous' => $this->periodContext($prevSummaryRows),
            ],
            'day_context' => null,
            'fallback' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  ?list<string>  $hsdSources
     * @param  array<string, mixed>  $availability
     * @return array<string, mixed>
     */
    private function compareMom(
        string $vesselId,
        array $params,
        ?array $hsdSources,
        Carbon $today,
        array $availability,
    ): array {
        $monthStr = is_string($params['cmp_month'] ?? null) && preg_match('/^\d{4}-\d{2}$/', $params['cmp_month'])
            ? $params['cmp_month']
            : $today->format('Y-m');

        $currStart = Carbon::createFromFormat('!Y-m', $monthStr, 'Asia/Jakarta')->startOfMonth();
        if ($currStart->gt($today->copy()->startOfMonth())) {
            $currStart = $today->copy()->startOfMonth();
            $monthStr = $currStart->format('Y-m');
        }
        $isCurrentMonth = $currStart->format('Y-m') === $today->format('Y-m');
        $currEnd = $isCurrentMonth ? $today->copy()->endOfDay() : $currStart->copy()->endOfMonth();

        $prevStart = $currStart->copy()->subMonthNoOverflow()->startOfMonth();
        $prevEnd = $prevStart->copy()->endOfMonth();

        $rows = $this->assessedRows($vesselId, $prevStart, $currEnd);
        $currRows = $this->filterDateRange($rows, $currStart->toDateString(), $currEnd->toDateString());
        $prevRows = $this->filterDateRange($rows, $prevStart->toDateString(), $prevEnd->toDateString());

        $currSummary = $this->summarizeRows($currRows, $hsdSources, false);
        $prevSummary = $this->summarizeRows($prevRows, $hsdSources, false);
        $isHsdOnly = $this->isHsdOnlyPair($currSummary, $prevSummary);

        $currByDate = $this->groupBySubstr($currRows, 0, 10);
        $prevByDate = $this->groupBySubstr($prevRows, 0, 10);

        $currLabel = $currStart->copy()->locale('id')->translatedFormat('M Y');
        $prevLabel = $prevStart->copy()->locale('id')->translatedFormat('M Y');
        $maxDays = max($currStart->daysInMonth, $prevStart->daysInMonth);

        $buckets = [];
        for ($day = 1; $day <= $maxDays; $day++) {
            $currDateKey = $day <= $currStart->daysInMonth ? sprintf('%s-%02d', $currStart->format('Y-m'), $day) : null;
            $prevDateKey = $day <= $prevStart->daysInMonth ? sprintf('%s-%02d', $prevStart->format('Y-m'), $day) : null;

            $buckets[] = [
                'key' => (string) $day,
                'label' => (string) $day,
                'current_label' => $currDateKey !== null ? $day.' '.$currLabel : '—',
                'previous_label' => $prevDateKey !== null ? $day.' '.$prevLabel : '—',
                'current' => $this->summarizeRows($currDateKey !== null ? ($currByDate[$currDateKey] ?? []) : [], $hsdSources, true),
                'previous' => $this->summarizeRows($prevDateKey !== null ? ($prevByDate[$prevDateKey] ?? []) : [], $hsdSources, true),
            ];
        }

        [$metrics, $series] = $this->buildMetricsAndSeries($currSummary, $prevSummary, $buckets, $isHsdOnly);

        $scopeNote = $isCurrentMonth && $today->day < $today->daysInMonth
            ? 'Bulan berjalan '.$currLabel.' (s.d. '.$this->shortDay($today->toDateString()).', '.$currSummary['sea_days'].' laporan At Sea) dibanding penuh '.$prevLabel.' ('.$prevSummary['sea_days'].' laporan).'
            : 'Perbandingan bulanan '.$currLabel.' ('.$currSummary['sea_days'].' laporan At Sea) terhadap '.$prevLabel.' ('.$prevSummary['sea_days'].' laporan).';

        $fallback = null;
        if ($currSummary['sea_days'] === 0 && $availability['latest_month'] !== null && $availability['latest_month'] !== $monthStr) {
            $fallbackMonth = Carbon::createFromFormat('!Y-m', $availability['latest_month'], 'Asia/Jakarta')->locale('id')->translatedFormat('M Y');
            $fallback = [
                'type' => 'latest_month',
                'label' => 'Bandingkan bulan terakhir berdata ('.$fallbackMonth.')',
                'params' => ['cmp_mode' => 'mom', 'cmp_month' => $availability['latest_month']],
            ];
        }

        return [
            'mode' => 'mom',
            'title' => $currLabel.' vs '.$prevLabel,
            'scope_note' => $scopeNote,
            'is_hsd_only' => $isHsdOnly,
            'current_period' => [
                'label' => $currLabel,
                'short_label' => $currLabel,
                'start' => $currStart->toDateString(),
                'end' => $currEnd->toDateString(),
                'sea_days' => $currSummary['sea_days'],
                'distance_nm' => $currSummary['distance_nm'],
            ],
            'previous_period' => [
                'label' => $prevLabel,
                'short_label' => $prevLabel,
                'start' => $prevStart->toDateString(),
                'end' => $prevEnd->toDateString(),
                'sea_days' => $prevSummary['sea_days'],
                'distance_nm' => $prevSummary['distance_nm'],
            ],
            'selected' => [
                'cmp_year' => $today->year,
                'cmp_month' => $monthStr,
                'cmp_date' => $today->toDateString(),
                'cmp_prev_date' => null,
            ],
            'availability' => $availability,
            'metrics' => $metrics,
            'series' => $series,
            'period_context' => [
                'current' => $this->periodContext($currRows),
                'previous' => $this->periodContext($prevRows),
            ],
            'day_context' => null,
            'fallback' => $fallback,
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  ?list<string>  $hsdSources
     * @param  array<string, mixed>  $availability
     * @return array<string, mixed>
     */
    private function compareDod(
        string $vesselId,
        array $params,
        ?array $hsdSources,
        Carbon $nowJakarta,
        Carbon $today,
        array $availability,
    ): array {
        $currDate = is_string($params['cmp_date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $params['cmp_date'])
            ? Carbon::createFromFormat('!Y-m-d', $params['cmp_date'], 'Asia/Jakarta')->startOfDay()
            : $today->copy();
        if ($currDate->gt($today)) {
            $currDate = $today->copy();
        }

        $prevDate = is_string($params['cmp_prev_date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $params['cmp_prev_date'])
            ? Carbon::createFromFormat('!Y-m-d', $params['cmp_prev_date'], 'Asia/Jakarta')->startOfDay()
            : $currDate->copy()->subDay();
        if ($prevDate->gte($currDate)) {
            $prevDate = $currDate->copy()->subDay();
        }

        // Jendela konteks minimal 60 hari agar deteksi konversi satuan (×1.000) & outlier sama dengan halaman utama.
        $assessStart = $prevDate->copy()->subDays(59)->startOfDay();
        $assessEnd = $currDate->copy()->endOfDay();
        $rows = $this->assessedRows($vesselId, $assessStart, $assessEnd);

        $currDateStr = $currDate->toDateString();
        $prevDateStr = $prevDate->toDateString();
        $currRows = $this->filterDateRange($rows, $currDateStr, $currDateStr);
        $prevRows = $this->filterDateRange($rows, $prevDateStr, $prevDateStr);

        $currSummary = $this->summarizeRows($currRows, $hsdSources, true);
        $prevSummary = $this->summarizeRows($prevRows, $hsdSources, true);
        $isHsdOnly = $this->isHsdOnlyPair($currSummary, $prevSummary);

        [$metrics] = $this->buildMetricsAndSeries($currSummary, $prevSummary, [], $isHsdOnly);

        $currContext = $this->dayContext($vesselId, $currDate, $currRows, $nowJakarta);
        $prevContext = $this->dayContext($vesselId, $prevDate, $prevRows, $nowJakarta);

        $currLabel = $this->fullDay($currDateStr);
        $prevLabel = $this->fullDay($prevDateStr);

        $fallback = null;
        $lastTwo = $availability['last_two_sea_days'];
        if (
            $lastTwo !== null
            && ($currRows === [] || $prevRows === [])
            && ! ($lastTwo[0] === $currDateStr && $lastTwo[1] === $prevDateStr)
        ) {
            $fallback = [
                'type' => 'last_two_sea_days',
                'label' => 'Bandingkan 2 hari At Sea terakhir ('.$this->shortDay($lastTwo[0]).' vs '.$this->shortDay($lastTwo[1]).')',
                'params' => [
                    'cmp_mode' => 'dod',
                    'cmp_date' => $lastTwo[0],
                    'cmp_prev_date' => $lastTwo[1],
                ],
            ];
        }

        $isCustomPrev = isset($params['cmp_prev_date']) && $prevDateStr !== $currDate->copy()->subDay()->toDateString();
        $scopeNote = $isCustomPrev
            ? 'Membandingkan dua tanggal laporan At Sea: '.$currLabel.' terhadap '.$prevLabel.'.'
            : 'Membandingkan laporan harian At Sea '.$currLabel.' terhadap hari sebelumnya ('.$prevLabel.').';

        return [
            'mode' => 'dod',
            'title' => $currLabel.' vs '.$prevLabel,
            'scope_note' => $scopeNote,
            'is_hsd_only' => $isHsdOnly,
            'current_period' => [
                'label' => $currLabel,
                'short_label' => $this->shortDay($currDateStr),
                'start' => $currDateStr,
                'end' => $currDateStr,
                'sea_days' => $currSummary['sea_days'],
                'distance_nm' => $currSummary['distance_nm'],
            ],
            'previous_period' => [
                'label' => $prevLabel,
                'short_label' => $this->shortDay($prevDateStr),
                'start' => $prevDateStr,
                'end' => $prevDateStr,
                'sea_days' => $prevSummary['sea_days'],
                'distance_nm' => $prevSummary['distance_nm'],
            ],
            'selected' => [
                'cmp_year' => $today->year,
                'cmp_month' => $today->format('Y-m'),
                'cmp_date' => $currDateStr,
                'cmp_prev_date' => $isCustomPrev ? $prevDateStr : null,
            ],
            'availability' => $availability,
            'metrics' => $metrics,
            'series' => [],
            'period_context' => null,
            'day_context' => [
                'current' => $currContext,
                'previous' => $prevContext,
            ],
            'fallback' => $fallback,
        ];
    }

    /**
     * @return array{years: list<int>, months: list<string>, latest_month: ?string, last_two_sea_days: ?array{0: string, 1: string}}
     */
    private function availability(string $vesselId, Carbon $today): array
    {
        $dates = DB::table('vessel_consumption_daily')
            ->where('vessel_id', $vesselId)
            ->where('session_type', 'sea')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->where('report_date', '<=', $today->toDateString())
            ->distinct()
            ->orderByDesc('report_date')
            ->pluck('report_date')
            ->map(static fn ($date): string => substr((string) $date, 0, 10))
            ->values()
            ->all();

        $years = array_values(array_unique(array_merge(
            [$today->year],
            array_map(static fn (string $date): int => (int) substr($date, 0, 4), $dates),
        )));
        rsort($years);

        $months = array_values(array_unique(array_merge(
            [$today->format('Y-m')],
            array_map(static fn (string $date): string => substr($date, 0, 7), $dates),
        )));
        rsort($months);

        return [
            'years' => $years,
            'months' => $months,
            'latest_month' => $dates !== [] ? substr($dates[0], 0, 7) : null,
            'last_two_sea_days' => count($dates) >= 2 ? [$dates[0], $dates[1]] : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function assessedRows(string $vesselId, Carbon $start, Carbon $end): array
    {
        $assessment = $this->assessment->forPeriod($start, $end, $vesselId);
        $rows = FuelRates::markSwitched($assessment['rows_by_id']);

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => ! empty($row['in_period']),
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function filterDateRange(array $rows, string $start, string $end): array
    {
        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => ($row['date'] ?? '') >= $start && ($row['date'] ?? '') <= $end,
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private function groupBySubstr(array $rows, int $offset, int $length): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $key = substr((string) ($row['date'] ?? ''), $offset, $length);
            if ($key !== '') {
                $grouped[$key][] = $row;
            }
        }

        return $grouped;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  ?list<string>  $hsdSources
     * @return array{
     *     sea_days: int,
     *     distance_nm: float,
     *     rates: array<string, mixed>,
     *     values: array<string, ?float>,
     *     counts: array<string, int>
     * }
     */
    private function summarizeRows(array $rows, ?array $hsdSources, bool $singleDay): array
    {
        $rates = FuelRates::of($rows);
        $distanceNm = (float) array_sum(array_map(
            static fn (array $row): float => (! empty($row['distance_ok']) && ($row['nm'] ?? 0) > 0) ? (float) $row['nm'] : 0.0,
            $rows,
        ));

        $steadySpeeds = [];
        $allSpeeds = [];
        $slips = [];
        $exhMaxs = [];
        $scavPress = [];
        $tc1Rpms = [];
        $tc2Rpms = [];

        foreach ($rows as $row) {
            $speedUsed = $row['speed_used'] ?? null;
            $hoursOk = ! empty($row['hours_ok']);
            $hours = (float) ($row['hours'] ?? 0);

            if ($speedUsed !== null) {
                $allSpeeds[] = (float) $speedUsed;
                if ($hoursOk && $hours >= 20.0 && $hours <= 25.0) {
                    $steadySpeeds[] = (float) $speedUsed;
                }
            }

            if (
                $speedUsed !== null
                && $hoursOk
                && $hours > 0.0
                && ($row['prop_slip'] ?? null) !== null
                && (float) $row['prop_slip'] > -100.0
                && (float) $row['prop_slip'] < 100.0
            ) {
                $slips[] = (float) $row['prop_slip'];
            }

            $exhMin = $row['exh_me_temp_min'] ?? null;
            $exhMax = $row['exh_me_temp_max'] ?? null;
            if (is_numeric($exhMin) && is_numeric($exhMax)) {
                $minF = (float) $exhMin;
                $maxF = (float) $exhMax;
                if ($minF > 0.0 && $maxF <= 1000.0 && $maxF >= $minF) {
                    $exhMaxs[] = $maxF;
                }
            }

            $scav = $row['scav_air_press'] ?? null;
            if (is_numeric($scav) && (float) $scav > 0.0 && (float) $scav <= 10.0) {
                $scavPress[] = (float) $scav;
            }

            $tc1 = $row['me_tc_rpm'] ?? null;
            if (is_numeric($tc1) && (float) $tc1 > 0.0) {
                $tc1Rpms[] = (float) $tc1;
            }

            $tc2 = $row['me_tc_no2_rpm'] ?? null;
            if (is_numeric($tc2) && (float) $tc2 > 0.0) {
                $tc2Rpms[] = (float) $tc2;
            }
        }

        $speedPool = (! $singleDay && $steadySpeeds !== []) ? $steadySpeeds : $allSpeeds;

        $hsdDayVal = $hsdSources === []
            ? null
            : FuelRates::hsdDay($rates['per_day'], $hsdSources);

        return [
            'sea_days' => count($rows),
            'distance_nm' => $distanceNm,
            'rates' => $rates,
            'values' => [
                'me_nm' => $rates['per_nm']['me'],
                'mfo_24h' => $rates['per_24h']['mfo'],
                'hsd_day' => $hsdDayVal,
                'speed' => $this->median($speedPool),
                'prop_slip' => $this->median($slips),
                'exh_max' => $this->median($exhMaxs),
                'scav_press' => $this->median($scavPress),
                'tc1_rpm' => $this->median($tc1Rpms),
                'tc2_rpm' => $this->median($tc2Rpms),
            ],
            'counts' => [
                'me_nm' => (int) $rates['per_nm']['me_reports'],
                'mfo_24h' => (int) $rates['per_24h']['reports'],
                'hsd_day' => $hsdSources === [] ? 0 : (int) $rates['per_day']['reports'],
                'speed' => count($speedPool),
                'prop_slip' => count($slips),
                'exh_max' => count($exhMaxs),
                'scav_press' => count($scavPress),
                'tc1_rpm' => count($tc1Rpms),
                'tc2_rpm' => count($tc2Rpms),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $currSummary
     * @param  array<string, mixed>  $prevSummary
     */
    private function isHsdOnlyPair(array $currSummary, array $prevSummary): bool
    {
        $mfo = (float) ($currSummary['rates']['total']['mfo_l'] ?? 0) + (float) ($prevSummary['rates']['total']['mfo_l'] ?? 0);
        $hsd = (float) ($currSummary['rates']['total']['hsd_l'] ?? 0) + (float) ($prevSummary['rates']['total']['hsd_l'] ?? 0);
        $reports = (int) ($currSummary['rates']['total']['reports'] ?? 0) + (int) ($prevSummary['rates']['total']['reports'] ?? 0);

        return $reports > 0 && $mfo < 1.0 && $hsd > 0.0;
    }

    /**
     * @param  array<string, mixed>  $currSummary
     * @param  array<string, mixed>  $prevSummary
     * @param  list<array<string, mixed>>  $buckets
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, list<array<string, mixed>>>}
     */
    private function buildMetricsAndSeries(
        array $currSummary,
        array $prevSummary,
        array $buckets,
        bool $isHsdOnly,
    ): array {
        $metrics = [];
        $series = [];

        foreach (self::METRICS as $key => $meta) {
            if ($key === 'mfo_24h' && $isHsdOnly) {
                continue;
            }

            $currVal = $currSummary['values'][$key] ?? null;
            $prevVal = $prevSummary['values'][$key] ?? null;

            $points = [];
            $hasSeriesData = false;
            foreach ($buckets as $bucket) {
                $cVal = $bucket['current']['values'][$key] ?? null;
                $pVal = $bucket['previous']['values'][$key] ?? null;
                if ($cVal !== null || $pVal !== null) {
                    $hasSeriesData = true;
                }
                $points[] = [
                    'key' => $bucket['key'],
                    'label' => $bucket['label'],
                    'current_label' => $bucket['current_label'],
                    'previous_label' => $bucket['previous_label'],
                    'current' => $cVal,
                    'previous' => $pVal,
                    'current_reports' => $bucket['current']['counts'][$key] ?? 0,
                    'previous_reports' => $bucket['previous']['counts'][$key] ?? 0,
                ];
            }

            // Metrik Engine Performance hanya ditampilkan bila kapal memiliki data di salah satu periode.
            if ($meta['group'] === 'engine' && $currVal === null && $prevVal === null && ! $hasSeriesData) {
                continue;
            }

            $diff = ($currVal !== null && $prevVal !== null) ? $currVal - $prevVal : null;
            $pct = ($diff !== null && abs($prevVal) > 1e-9) ? ($diff / abs($prevVal)) * 100.0 : null;

            $tone = 'muted';
            $direction = 'none';
            if ($diff !== null) {
                $magnitude = $meta['delta_mode'] === 'pt' ? abs($diff) : abs((float) ($pct ?? 0.0));
                if ($magnitude < $meta['stable_threshold']) {
                    $direction = 'flat';
                    $tone = 'neutral';
                } else {
                    $direction = $diff > 0 ? 'up' : 'down';
                    $tone = match ($meta['higher_is']) {
                        'worse' => $diff > 0 ? 'worse' : 'better',
                        'better' => $diff > 0 ? 'better' : 'worse',
                        default => 'neutral',
                    };
                }
            }

            $metrics[$key] = $meta + [
                'key' => $key,
                'current' => $currVal,
                'previous' => $prevVal,
                'current_reports' => $currSummary['counts'][$key] ?? 0,
                'previous_reports' => $prevSummary['counts'][$key] ?? 0,
                'diff' => $diff,
                'pct' => $pct,
                'direction' => $direction,
                'tone' => $tone,
                'has_series' => $hasSeriesData,
            ];

            if ($buckets !== []) {
                $series[$key] = $points;
            }
        }

        return [$metrics, $series];
    }

    /**
     * Ringkasan konteks operasional periode (YoY / MoM) agar perubahan BBM/mesin mudah dijelaskan.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{
     *     sea_days: int,
     *     steam_hours: float,
     *     distance_nm: float,
     *     reefer_avg: ?float,
     *     reefer_max: ?int,
     *     parallel_days: int,
     *     parallel_share_pct: ?float,
     *     top_route: ?string,
     *     top_route_days: int,
     *     route_count: int
     * }
     */
    private function periodContext(array $rows): array
    {
        $steamHours = 0.0;
        $distanceNm = 0.0;
        $reefers = [];
        $aeKnownDays = 0;
        $parallelDays = 0;
        $routeCounts = [];

        foreach ($rows as $row) {
            if (! empty($row['hours_ok']) && ($row['hours'] ?? 0) > 0) {
                $steamHours += (float) $row['hours'];
            }
            if (! empty($row['distance_ok']) && ($row['nm'] ?? 0) > 0) {
                $distanceNm += (float) $row['nm'];
            }
            if (! empty($row['reefer_ok']) && isset($row['reefers']) && is_numeric($row['reefers'])) {
                $reefers[] = (int) $row['reefers'];
            }
            if (isset($row['ae_running']) && is_numeric($row['ae_running'])) {
                $aeKnownDays++;
                if ((int) $row['ae_running'] >= 2) {
                    $parallelDays++;
                }
            }
            $dep = trim((string) ($row['departure'] ?? ''));
            $dst = trim((string) ($row['destination'] ?? ''));
            if ($dep !== '' && $dst !== '') {
                $routeKey = $dep.' → '.$dst;
                $routeCounts[$routeKey] = ($routeCounts[$routeKey] ?? 0) + 1;
            }
        }

        arsort($routeCounts);
        $topRoute = $routeCounts !== [] ? (string) array_key_first($routeCounts) : null;
        $topRouteDays = $topRoute !== null ? $routeCounts[$topRoute] : 0;

        return [
            'sea_days' => count($rows),
            'steam_hours' => $steamHours,
            'distance_nm' => $distanceNm,
            'reefer_avg' => $reefers !== [] ? array_sum($reefers) / count($reefers) : null,
            'reefer_max' => $reefers !== [] ? max($reefers) : null,
            'parallel_days' => $parallelDays,
            'parallel_share_pct' => $aeKnownDays > 0 ? ($parallelDays / $aeKnownDays) * 100.0 : null,
            'top_route' => $topRoute,
            'top_route_days' => $topRouteDays,
            'route_count' => count($routeCounts),
        ];
    }

    /**
     * Konteks harian (At Sea / In Port / Belum sync / Kosong) untuk mode DoD.
     *
     * @param  list<array<string, mixed>>  $seaRows
     * @return array<string, mixed>
     */
    private function dayContext(string $vesselId, Carbon $date, array $seaRows, Carbon $nowJakarta): array
    {
        $dateStr = $date->toDateString();

        if ($seaRows !== []) {
            $first = $seaRows[0];
            $routeParts = array_filter([
                trim((string) ($first['departure'] ?? '')),
                trim((string) ($first['destination'] ?? '')),
            ], static fn (string $v): bool => $v !== '');
            $route = count($routeParts) === 2 ? $routeParts[0].' → '.$routeParts[1] : ($routeParts[0] ?? 'Rute tidak tercatat');

            $weatherParts = [];
            if (! empty($first['sea_state'])) {
                $weatherParts[] = (string) $first['sea_state'];
            }
            $wind = trim(implode(' ', array_filter([
                $first['wind_direction'] ?? null,
                $first['force_wind_direction'] ?? null,
            ], static fn ($v): bool => $v !== null && $v !== '')));
            if ($wind !== '') {
                $weatherParts[] = 'Angin '.$wind;
            }

            return [
                'date' => $dateStr,
                'label' => $this->fullDay($dateStr),
                'status' => 'sea',
                'status_label' => 'Di laut (At Sea)',
                'has_data' => true,
                'route' => $route,
                'hours' => ! empty($first['hours_ok']) ? (float) $first['hours'] : null,
                'nm' => ! empty($first['distance_ok']) ? (float) $first['nm'] : null,
                'reefers' => ! empty($first['reefer_ok']) ? (int) ($first['reefers'] ?? 0) : null,
                'ae_running' => $first['ae_running'] ?? null,
                'parallel_hours' => $first['ae_parallel_hours'] ?? null,
                'weather' => $weatherParts !== [] ? implode(' · ', $weatherParts) : null,
            ];
        }

        $port = DB::table('vessel_consumption_daily')
            ->where('vessel_id', $vesselId)
            ->where('report_date', $dateStr)
            ->where('session_type', 'port')
            ->first(['position']);

        if ($port !== null) {
            $position = trim((string) ($port->position ?? ''));

            return [
                'date' => $dateStr,
                'label' => $this->fullDay($dateStr),
                'status' => 'port',
                'status_label' => 'Di pelabuhan (In Port)'.($position !== '' ? ' · '.$position : ''),
                'has_data' => false,
                'route' => null,
                'hours' => null,
                'nm' => null,
                'reefers' => null,
                'ae_running' => null,
                'parallel_hours' => null,
                'weather' => null,
            ];
        }

        if ($date->isSameDay($nowJakarta) && $nowJakarta->hour < ReportCoverage::DAILY_SYNC_READY_HOUR) {
            return [
                'date' => $dateStr,
                'label' => $this->fullDay($dateStr),
                'status' => 'pending_sync',
                'status_label' => sprintf('Laporan hari ini baru siap sync setelah pukul %02d:00 WIB', ReportCoverage::DAILY_SYNC_READY_HOUR),
                'has_data' => false,
                'route' => null,
                'hours' => null,
                'nm' => null,
                'reefers' => null,
                'ae_running' => null,
                'parallel_hours' => null,
                'weather' => null,
            ];
        }

        return [
            'date' => $dateStr,
            'label' => $this->fullDay($dateStr),
            'status' => 'no_report',
            'status_label' => 'Belum ada laporan At Sea pada tanggal ini',
            'has_data' => false,
            'route' => null,
            'hours' => null,
            'nm' => null,
            'reefers' => null,
            'ae_running' => null,
            'parallel_hours' => null,
            'weather' => null,
        ];
    }

    /**
     * @param  list<float>  $values
     */
    private function median(array $values): ?float
    {
        $count = count($values);
        if ($count === 0) {
            return null;
        }
        sort($values);
        $mid = intdiv($count, 2);

        return $count % 2 === 1
            ? $values[$mid]
            : ($values[$mid - 1] + $values[$mid]) / 2.0;
    }

    private function shortDay(string $date): string
    {
        return Carbon::parse($date, 'Asia/Jakarta')->locale('id')->translatedFormat('j M');
    }

    private function fullDay(string $date): string
    {
        return Carbon::parse($date, 'Asia/Jakarta')->locale('id')->translatedFormat('j M Y');
    }
}
