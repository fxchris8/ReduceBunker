<?php

namespace App\Services;

use App\Models\Vessel;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** Kelompok laporan sumber At Sea, bukan penetapan ulang rute atau pelayaran. */
class VesselPassages
{
    private const SHORT_TRIP_MAX_HOURS = 30;

    private const ARRIVAL_CONTEXT_DAYS = 4;

    private const ROB_UNIT_RATIO = 50;

    /** Urutan fleet di daftar Fleet Division PIC 1 Mei 2026 (SPIL, lalu Mana Lagi). */
    public const FLEETS = [
        'A',
        'B',
        'C',
        'D',
        'E',
        'F',
        'G',
        'H',
        'J1',
        'J2',
        'K',
        'M1',
        'M2',
        'M3',
    ];

    public static function powerDwtExcelPath(): string
    {
        $configured = config('maritime.power_dwt_excel_path');

        return is_string($configured) && $configured !== ''
            ? $configured
            : storage_path('app/power dan deadweight tonage.xlsx');
    }

    public function __construct(private AtSeaAssessment $assessment) {}

    public function forVessel(
        string $vesselId,
        Carbon $start,
        Carbon $end,
    ): array {
        $assessment = $this->assessment->forPeriod($start, $end, $vesselId);
        $assessment['rows_by_id'] = FuelRates::markSwitched(
            $assessment['rows_by_id'],
        );
        $passages = $this->passages(
            $assessment,
            $this->arrivals($start, $end, $vesselId),
            $start,
            $end,
        );
        $daily = DB::table('vessel_consumption_daily')
            ->where('vessel_id', $vesselId)
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS);
        $latestDate = (clone $daily)
            ->where('report_date', '<=', $end->toDateString())
            ->max('report_date');
        // Laporan di laut dan di pelabuhan bisa bertanggal sama; jamnya tidak tercatat, jadi keduanya ditampilkan.
        $latest =
            $latestDate === null
                ? []
                : (clone $daily)
                    ->where('report_date', $latestDate)
                    ->orderByDesc('session_type')
                    ->get([
                        'report_date',
                        'session_type',
                        'position',
                        'departure',
                        'destination',
                        'rob_mfo',
                        'rob_hsd',
                    ])
                    ->all();
        // Sisa BBM yang biasa bagi kapal ini (nilai tengah laporan periode). Sisa jauh di bawahnya ditulis dalam satuan lain (misalnya m³)
        // atau salah isi, bukan hampir habis: kapal mengisi BBM jauh sebelum sisa tinggal 1/ROB_UNIT_RATIO dari biasanya.
        $robs = (clone $daily)
            ->whereBetween('report_date', [
                $start->toDateString(),
                $end->toDateString(),
            ])
            ->get(['rob_mfo', 'rob_hsd']);
        $robUsual = array_map(
            fn (string $fuel) => $robs
                ->pluck('rob_'.$fuel)
                ->map(fn ($value) => (float) $value)
                ->filter(fn ($value) => $value > 0)
                ->median(),
            ['mfo' => 'mfo', 'hsd' => 'hsd'],
        );
        foreach ($latest as $report) {
            foreach ($robUsual as $fuel => $usual) {
                $rob = $report->{'rob_'.$fuel};
                $odd =
                    $rob > 0 &&
                    $usual !== null &&
                    $rob < $usual / self::ROB_UNIT_RATIO;
                // Titik ribuan atau m³ (12,1 untuk 12.100 L): dibaca liter bila ×1.000 jatuh 1/5–5 kali kebiasaan kapal.
                $thousands =
                    $odd &&
                    $rob * 1000 >= $usual / 5 &&
                    $rob * 1000 <= $usual * 5;
                $report->{'rob_'.$fuel.'_written'} = $rob;
                $report->{'rob_'.$fuel} = $thousands ? $rob * 1000 : $rob;
                $report->{'rob_'.$fuel.'_thousands'} = $thousands;
                $report->{'rob_'.$fuel.'_odd'} = $odd && ! $thousands;
            }
        }
        $bothDays = (clone $daily)
            ->whereBetween('report_date', [
                $start->toDateString(),
                $end->toDateString(),
            ])
            ->groupBy('report_date')
            ->havingRaw('COUNT(DISTINCT session_type) = 2')
            ->pluck('report_date')
            ->count();

        $items = collect($passages['items']);
        $seaRows = array_values(
            array_filter(
                $assessment['rows_by_id'],
                fn ($row) => $row['in_period'],
            ),
        );
        $fleetCode = MaritimeNames::isExcludedVessel($vesselId)
            ? null
            : DB::table('maritime_vessel_fleets')
                ->where('vessel_id', $vesselId)
                ->value('fleet');
        $months = $this->months($seaRows);
        $vesselPropSlip = VesselEvidence::propSlip($seaRows, $months);
        $headline = [
            ...$this->headline(
                $passages,
                $this->portDays($start, $end, $vesselId)[$vesselId] ?? 0,
                $seaRows,
            ),
            'both_days' => $bothDays,
        ];
        // Fokus At Sea: rute hanya dari laporan di laut; perjalanan tanpa laporan siang dicatat terpisah.
        $routes = $this->routes(
            $items->where('source_type', 'sea')->values()->all(),
        );
        $peerComparison = $this->peerComparison(
            $vesselId,
            $fleetCode,
            $headline['rates'],
            $vesselPropSlip,
            $routes,
            $start,
            $end,
        );

        return [
            'headline' => $headline,
            'routes' => $routes,
            'short_trips' => $items
                ->where('source_type', 'arrival_only')
                ->values()
                ->all(),
            'latest' => $latest,
            'rob_usual' => $robUsual,
            'fleet' => $fleetCode,
            // Pembanding median propeller slip kapal spesifikasi serupa (kW & DWT ±10%, lintas fleet) agar sinkron dengan halaman armada.
            'fleet_prop_slip' => $peerComparison['fleet_prop_slip'],
            // Rincian perbandingan kapal spesifikasi serupa (BBM M/E per NM & Propeller Slip) beserta daftar kapal pembandingnya.
            'peer_comparison' => [
                'status' => $peerComparison['status'],
                'power_kw' => $peerComparison['power_kw'],
                'dwt' => $peerComparison['dwt'],
                'me_fuel' => $peerComparison['me_fuel'],
                'matched_spec_peers' => $peerComparison['matched_spec_peers'],
                'benchmark' => $peerComparison['benchmark'],
                'route_benchmarks' => $peerComparison['route_benchmarks'],
            ],
            // Baris dalam periode untuk simulasi kecepatan.
            'sea_rows' => $seaRows,
            // Laju BBM per bulan untuk grafik variasi bulanan.
            'months' => $months,
        ];
    }

    /**
     * Perbandingan lengkap kapal spesifikasi serupa (kW & DWT ±10%, lintas fleet) untuk halaman detail kapal,
     * memakai pipeline AtSeaAssessment + FuelRates + VesselEvidence::fleetBenchmarks() yang sama
     * dengan halaman Overview Armada agar seluruh angkanya 100% sinkron.
     *
     * @param  array<string, mixed>  $rates
     * @param  ?array<string, mixed>  $vesselPropSlip
     * @param  list<array<string, mixed>>  $selfRoutes
     * @return array<string, mixed>
     */
    private function peerComparison(
        string $vesselId,
        ?string $fleetCode,
        array $rates,
        ?array $vesselPropSlip,
        array $selfRoutes,
        Carbon $start,
        Carbon $end,
    ): array {
        $vesselMeta = Vessel::query()
            ->get(['vessel_id', 'vessel_name', 'vc_main_power'])
            ->keyBy('vessel_id');
        $specs = $this->vesselSpecs($vesselMeta);
        $targetId = strtoupper(trim($vesselId));
        $targetSpec = $specs[$targetId] ?? ['power_kw' => null, 'dwt' => null];

        $result = [
            'status' => 'ok',
            'power_kw' => $targetSpec['power_kw'],
            'dwt' => $targetSpec['dwt'],
            'me_fuel' => FuelRates::meFuel($rates),
            'matched_spec_peers' => [],
            'benchmark' => null,
            'route_benchmarks' => [],
            'fleet_prop_slip' => null,
        ];

        if (MaritimeNames::isExcludedVessel($vesselId)) {
            $result['status'] = 'excluded';

            return $result;
        }

        if (! VesselEvidence::isComparablePeer($targetSpec, $targetSpec)) {
            $result['status'] = 'missing_spec';

            return $result;
        }

        $candidateIds = [];
        foreach ($specs as $candidateId => $candidateSpec) {
            if ($candidateId === $targetId || MaritimeNames::isExcludedVessel($candidateId)) {
                continue;
            }
            if (VesselEvidence::isComparablePeer($targetSpec, $candidateSpec)) {
                $candidateIds[] = $candidateId;
            }
        }
        sort($candidateIds);
        $result['matched_spec_peers'] = $candidateIds;

        if ($candidateIds === []) {
            $result['status'] = 'no_spec_peers';

            return $result;
        }

        $activePeerIds = DB::table('vessel_consumption_daily')
            ->where('session_type', 'sea')
            ->whereIn('vessel_id', $candidateIds)
            ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()])
            ->distinct()
            ->orderBy('vessel_id')
            ->pluck('vessel_id')
            ->all();

        if ($activePeerIds === []) {
            $result['status'] = 'no_active_peers';

            return $result;
        }

        $names = $vesselMeta->pluck('vessel_name', 'vessel_id')->all();
        $fleets = DB::table('maritime_vessel_fleets')
            ->whereIn('vessel_id', [...$activePeerIds, $vesselId])
            ->pluck('fleet', 'vessel_id')
            ->all();

        $entries = [[
            'id' => $vesselId,
            'name' => $names[$vesselId] ?? $vesselId,
            'fleet' => $fleetCode,
            'rates' => $rates,
            'prop_slip' => $vesselPropSlip,
        ]];

        $selfRouteMap = [];
        foreach ($selfRoutes as $route) {
            $routeKey = ($route['origin'] ?? '').'|'.($route['destination'] ?? '');
            $selfRouteMap[$routeKey] = [
                'origin' => (string) ($route['origin'] ?? ''),
                'destination' => (string) ($route['destination'] ?? ''),
                'me_nm' => isset($route['rates']['per_nm']['me']) ? (float) $route['rates']['per_nm']['me'] : null,
                'me_reports' => (int) ($route['rates']['per_nm']['me_reports'] ?? 0),
                'passages' => (int) ($route['passages'] ?? 0),
                'speed_median' => isset($route['speed_median']) && $route['speed_median'] !== null ? (float) $route['speed_median'] : null,
            ];
        }
        $selfRouteEntry = [
            'id' => $vesselId,
            'name' => $names[$vesselId] ?? $vesselId,
            'fleet' => $fleetCode,
            'power_kw' => $targetSpec['power_kw'],
            'dwt' => $targetSpec['dwt'],
            'me_fuel' => FuelRates::meFuel($rates),
            'routes' => $selfRouteMap,
        ];
        $peerRouteEntries = [];

        foreach ($activePeerIds as $peerId) {
            $peerAssessment = $this->assessment->forPeriod($start, $end, $peerId);
            $peerRows = FuelRates::markSwitched($peerAssessment['rows_by_id']);
            $peerInPeriod = array_values(array_filter(
                $peerRows,
                static fn (array $row): bool => ! empty($row['in_period']),
            ));

            if ($peerInPeriod === []) {
                continue;
            }

            $peerRates = FuelRates::of($peerInPeriod);
            $peerMonths = $this->months($peerInPeriod);
            $peerSpec = $specs[strtoupper(trim($peerId))] ?? ['power_kw' => null, 'dwt' => null];
            $entries[] = [
                'id' => $peerId,
                'name' => $names[$peerId] ?? $peerId,
                'fleet' => $fleets[$peerId] ?? null,
                'rates' => $peerRates,
                'prop_slip' => VesselEvidence::propSlip($peerInPeriod, $peerMonths),
            ];
            $peerRouteEntries[] = [
                'id' => $peerId,
                'name' => $names[$peerId] ?? $peerId,
                'fleet' => $fleets[$peerId] ?? null,
                'power_kw' => $peerSpec['power_kw'],
                'dwt' => $peerSpec['dwt'],
                'me_fuel' => FuelRates::meFuel($peerRates),
                'routes' => $this->routeRatesByKey($peerRows),
            ];
        }

        if (count($entries) < 2) {
            $result['status'] = 'no_active_peers';

            return $result;
        }

        $benchmarks = VesselEvidence::fleetBenchmarks($entries, $specs);
        $benchmark = $benchmarks[$vesselId] ?? null;
        $result['benchmark'] = $benchmark;
        $result['route_benchmarks'] = VesselEvidence::routePeerBenchmarks($selfRouteEntry, $peerRouteEntries);

        if (
            $benchmark !== null &&
            $benchmark['fleet_slip_median'] !== null &&
            $benchmark['slip_diff_pt'] !== null
        ) {
            $result['fleet_prop_slip'] = [
                'basis' => 'kw_dwt_10pct',
                'median' => (float) $benchmark['fleet_slip_median'],
                'diff_pt' => (float) $benchmark['slip_diff_pt'],
                'vessels' => (int) $benchmark['slip_peer_count'],
                'peer_ids' => $benchmark['slip_peer_ids'] ?? [],
                'power_kw' => (float) $targetSpec['power_kw'],
                'dwt' => (float) $targetSpec['dwt'],
            ];
        }

        return $result;
    }

    /**
     * Mengelompokkan baris At Sea kapal pembanding per rute (origin|destination) memakai aturan segmen yang sama dengan passages().
     *
     * @param  array<int|string, array<string, mixed>>  $rowsById
     * @return array<string, array{origin: string, destination: string, me_nm: ?float, me_reports: int, passages: int, speed_median: ?float}>
     */
    private function routeRatesByKey(array $rowsById): array
    {
        $groupedRows = [];
        $groupedPassages = [];
        $groupedSpeeds = [];

        foreach (collect($rowsById)->groupBy('segment_id') as $segment) {
            $routeCounts = $segment->countBy('route_key');
            $first = $segment->first(fn ($row) => $routeCounts[$row['route_key']] === $routeCounts->max());
            $inPeriod = $segment->where('in_period', true)->values();
            if ($inPeriod->isEmpty() || $first === null) {
                continue;
            }

            $origin = (string) ($first['departure'] ?? '');
            $destination = (string) ($first['destination'] ?? '');
            $routeKey = $origin.'|'.$destination;

            if (! isset($groupedRows[$routeKey])) {
                $groupedRows[$routeKey] = ['origin' => $origin, 'destination' => $destination, 'rows' => []];
                $groupedPassages[$routeKey] = 0;
                $groupedSpeeds[$routeKey] = [];
            }

            $groupedPassages[$routeKey]++;
            foreach ($inPeriod as $row) {
                $groupedRows[$routeKey]['rows'][] = $row;
            }

            $segSpeeds = $inPeriod->pluck('speed_used')->filter(fn ($value) => $value !== null);
            if ($segSpeeds->isNotEmpty()) {
                $groupedSpeeds[$routeKey][] = round((float) $segSpeeds->avg(), 2);
            }
        }

        $result = [];
        foreach ($groupedRows as $routeKey => $data) {
            $routeRates = FuelRates::of($data['rows']);
            $result[$routeKey] = [
                'origin' => $data['origin'],
                'destination' => $data['destination'],
                'me_nm' => isset($routeRates['per_nm']['me']) ? (float) $routeRates['per_nm']['me'] : null,
                'me_reports' => (int) ($routeRates['per_nm']['me_reports'] ?? 0),
                'passages' => $groupedPassages[$routeKey],
                'speed_median' => $this->median(collect($groupedSpeeds[$routeKey])),
            ];
        }

        return $result;
    }

    /** @return array<int, array<string, mixed>> */
    public function fleet(Carbon $start, Carbon $end): array
    {
        $vesselMeta = Vessel::query()
            ->get(['vessel_id', 'vessel_name', 'vc_main_power'])
            ->keyBy('vessel_id');
        $names = $vesselMeta->pluck('vessel_name', 'vessel_id')->all();
        $specs = $this->vesselSpecs($vesselMeta);
        $fleets = DB::table('maritime_vessel_fleets')
            ->pluck('fleet', 'vessel_id')
            ->all();
        $assessment = $this->assessment->forPeriod($start, $end);
        $arrivals = $this->arrivals($start, $end)->groupBy('vessel_id');
        $portDays = $this->portDays($start, $end);
        $fleet = [];
        foreach (
            collect($assessment['rows_by_id'])->groupBy('vessel_id') as $vesselId => $rows
        ) {
            $rows = collect(FuelRates::markSwitched($rows->all()));
            $passages = $this->passages(
                [
                    'rows_by_id' => $rows->all(),
                    'findings' => $assessment['findings'],
                ],
                $arrivals[$vesselId] ?? collect(),
                $start,
                $end,
            );
            if (
                collect($passages['items'])
                    ->where('source_type', 'sea')
                    ->isEmpty()
            ) {
                continue;
            }
            $inPeriod = $rows->where('in_period', true)->values()->all();
            $headline = $this->headline(
                $passages,
                $portDays[$vesselId] ?? 0,
                $inPeriod,
            );
            $months = $this->months($inPeriod);
            $charts = VesselEvidence::months($months, $headline['rates']);
            $fleet[] = [
                'id' => $vesselId,
                'name' => $names[$vesselId] ?? $vesselId,
                'in_master' => isset($names[$vesselId]),
                'fleet' => $fleets[$vesselId] ?? null,
                ...$headline,
                'prop_slip' => VesselEvidence::propSlip($inPeriod, $months),
                // Untuk daftar "perlu dicek": bulan terakhir yang di luar variasi biasa beserta artinya.
                'recent_signals' => VesselEvidence::recentSignals(
                    $charts,
                    VesselEvidence::meanings($inPeriod, $charts),
                ),
                // Laporan yang dibaca ulang otomatis, untuk catatan kecil di tabel armada.
                'fixes' => array_count_values(
                    array_column(
                        array_filter(
                            $assessment['findings'],
                            fn ($finding) => $finding['vessel_id'] ===
                                $vesselId &&
                                in_array(
                                    $finding['code'],
                                    [
                                        'bbm_satuan',
                                        'dugaan_kumulatif',
                                        'laporan_telat',
                                    ],
                                    true,
                                ),
                        ),
                        'code',
                    ),
                ),
            ];
        }
        $benchmarks = VesselEvidence::fleetBenchmarks($fleet, $specs);
        foreach ($fleet as &$item) {
            $item['fleet_benchmark'] = $benchmarks[$item['id']] ?? null;
        }
        unset($item);
        usort($fleet, fn ($a, $b) => $b['sea_days'] <=> $a['sea_days']);

        return $fleet;
    }

    /**
     * Spesifikasi daya mesin (kW) dan DWT per kapal untuk perbandingan antar-kapal spesifikasi serupa (±10% kW & DWT).
     * Prioritas kW: vessels.vc_main_power (DB) -> power dan deadweight tonage.xlsx.
     * Sumber DWT: power dan deadweight tonage.xlsx.
     *
     * @return array<string, array{power_kw: ?float, dwt: ?float}>
     */
    private function vesselSpecs(?Collection $vesselMeta = null): array
    {
        if ($vesselMeta === null) {
            $vesselMeta = Vessel::query()
                ->get(['vessel_id', 'vessel_name', 'vc_main_power'])
                ->keyBy('vessel_id');
        }

        $specs = [];

        $excelPath = self::powerDwtExcelPath();
        if (is_file($excelPath)) {
            $rows = IOFactory::load($excelPath)
                ->getActiveSheet()
                ->toArray(null, true, true, true);

            if (! empty($rows)) {
                $vesselCol = 'A';
                $dwtCol = 'B';
                $kwCol = 'C';
                $headerRow = reset($rows);

                if (is_array($headerRow)) {
                    foreach ($headerRow as $col => $headerValue) {
                        $normalized = strtoupper(trim((string) $headerValue));

                        if (
                            $normalized === 'VESSEL ID' ||
                            $normalized === 'VESSEL_ID'
                        ) {
                            $vesselCol = $col;
                        } elseif ($normalized === 'DWT') {
                            $dwtCol = $col;
                        } elseif ($normalized === 'KW') {
                            $kwCol = $col;
                        }
                    }
                }

                foreach (array_slice($rows, 1) as $row) {
                    $id = strtoupper(trim((string) ($row[$vesselCol] ?? '')));
                    if ($id === '') {
                        continue;
                    }
                    $excelDwt = (float) trim((string) ($row[$dwtCol] ?? '0'));
                    $excelKw = (float) trim((string) ($row[$kwCol] ?? '0'));

                    $specs[$id] = [
                        'power_kw' => $excelKw > 0
                                ? $excelKw
                                : $specs[$id]['power_kw'] ?? null,
                        'dwt' => $excelDwt > 0
                                ? $excelDwt
                                : $specs[$id]['dwt'] ?? null,
                    ];
                }
            }
        }

        foreach ($vesselMeta as $id => $row) {
            $key = strtoupper(trim((string) $id));
            $dbPower =
                is_numeric($row->vc_main_power) &&
                (float) $row->vc_main_power > 0
                    ? (float) $row->vc_main_power
                    : $this->parsePowerKw($row->vc_main_power ?? null);
            $specs[$key] = [
                'power_kw' => $dbPower ?? ($specs[$key]['power_kw'] ?? null),
                'dwt' => $specs[$key]['dwt'] ?? null,
            ];
        }

        return $specs;
    }

    private function parsePowerKw(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $text = strtoupper(str_replace(',', '', trim((string) $raw)));
        if ($text === '') {
            return null;
        }
        if (preg_match("/(\d+(?:\.\d+)?)\s*KW/", $text, $match)) {
            $val = (float) $match[1];

            return $val > 0 ? round($val, 1) : null;
        }
        $num = (float) preg_replace('/[^0-9.]/', '', $text);
        if ($num <= 0) {
            return null;
        }
        if (str_contains($text, 'PS')) {
            $num *= 0.7355;
        } elseif (str_contains($text, 'HP') || str_contains($text, 'BHP')) {
            $num *= 0.7457;
        }

        return round($num, 1);
    }

    /**
     * Mengambil data analisis maritim At Sea untuk semua kapal untuk kebutuhan baseline.
     *
     * @return array<int, array{id: string, name: string, headline: array, sea_rows: array}>
     */
    public function fleetForBaseline(Carbon $start, Carbon $end): array
    {
        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
        $assessment = $this->assessment->forPeriod($start, $end);
        $arrivals = $this->arrivals($start, $end)->groupBy('vessel_id');
        $portDays = $this->portDays($start, $end);
        $fleet = [];

        foreach (
            collect($assessment['rows_by_id'])->groupBy('vessel_id') as $vesselId => $rows
        ) {
            $rows = collect(FuelRates::markSwitched($rows->all()));
            $passages = $this->passages(
                [
                    'rows_by_id' => $rows->all(),
                    'findings' => $assessment['findings'],
                ],
                $arrivals[$vesselId] ?? collect(),
                $start,
                $end,
            );
            $seaItems = collect($passages['items'])
                ->where('source_type', 'sea')
                ->values()
                ->all();
            if (empty($seaItems)) {
                continue;
            }
            $inPeriod = $rows->where('in_period', true)->values()->all();
            $headline = $this->headline(
                $passages,
                $portDays[$vesselId] ?? 0,
                $inPeriod,
            );
            $fleet[] = [
                'id' => $vesselId,
                'name' => $names[$vesselId] ?? $vesselId,
                'headline' => $headline,
                'sea_rows' => $inPeriod,
            ];
        }

        usort($fleet, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return $fleet;
    }

    /**
     * Mengambil metrik ringkas analisis maritim At Sea (keseluruhan kapal & per rute) untuk Refueling Planning dalam satu pass.
     *
     * @return array<string, array{
     *     id: string,
     *     name: string,
     *     headline: array{speed: ?float, rates: array<string, mixed>},
     *     routes: list<array{origin: string, destination: string, passages: int, speed_median: ?float, rates: array<string, mixed>}>
     * }>
     */
    public function fleetForRefuelingPlanning(Carbon $start, Carbon $end): array
    {
        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
        $assessment = $this->assessment->forPeriod($start, $end);
        $arrivals = $this->arrivals($start, $end)->groupBy('vessel_id');
        $fleet = [];

        foreach (
            collect($assessment['rows_by_id'])->groupBy('vessel_id') as $vesselId => $rows
        ) {
            $rows = collect(FuelRates::markSwitched($rows->all()));
            $passages = $this->passages(
                [
                    'rows_by_id' => $rows->all(),
                    'findings' => $assessment['findings'],
                ],
                $arrivals[$vesselId] ?? collect(),
                $start,
                $end,
            );
            $seaItems = collect($passages['items'])
                ->where('source_type', 'sea')
                ->values()
                ->all();
            if (empty($seaItems)) {
                continue;
            }
            $inPeriod = $rows->where('in_period', true)->values()->all();
            $headline = $this->headline($passages, 0, $inPeriod);
            $compactRoutes = array_map(
                static fn (array $route): array => [
                    'origin' => $route['origin'],
                    'destination' => $route['destination'],
                    'passages' => $route['passages'],
                    'speed_median' => $route['speed_median'],
                    'rates' => $route['rates'],
                ],
                $this->routes($seaItems),
            );
            $key = strtoupper(trim((string) $vesselId));
            $fleet[$key] = [
                'id' => $key,
                'name' => $names[$vesselId] ?? $key,
                'headline' => [
                    'speed' => $headline['speed'],
                    'rates' => $headline['rates'],
                ],
                'routes' => $compactRoutes,
            ];
        }

        return $fleet;
    }

    /**
     * Penanda versi data dan kode untuk cache daftar armada: berubah bila ada laporan baru, diperbarui, atau dihapus (sinkron selalu
     * mengisi updated_at), bila nama kapal, fleet, atau alias pelabuhan berubah, bila kode layanan berubah, dan setiap ganti hari
     * (laporan tiba/berangkat dibatasi sampai hari ini).
     */
    public function dataVersion(): string
    {
        $excelPath = self::powerDwtExcelPath();
        $parts = [
            Carbon::now('Asia/Jakarta')->toDateString(),
            max(array_map('filemtime', glob(app_path('Services/*.php')))),
            is_file($excelPath) ? (int) filemtime($excelPath) : 0,
        ];
        foreach (
            [
                'vessel_consumption_daily' => true,
                'voyages' => true,
                'voyage_departure_reports' => true,
                'vessels' => false,
                'maritime_vessel_fleets' => false,
                'maritime_port_aliases' => false,
            ] as $table => $hasId
        ) {
            $parts[] = json_encode(
                DB::table($table)
                    ->selectRaw(
                        'COUNT(*) AS n, MAX(updated_at) AS t'.
                            ($hasId ? ', MAX(id) AS i' : ''),
                    )
                    ->first(),
            );
        }

        return md5(implode('|', $parts));
    }

    /** @return array<string, string> id => nama */
    public function vessels(): array
    {
        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();

        return DB::table('vessel_consumption_daily')
            ->where('session_type', 'sea')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->distinct()
            ->orderBy('vessel_id')
            ->pluck('vessel_id')
            ->mapWithKeys(fn ($id) => [$id => $names[$id] ?? $id])
            ->all();
    }

    private function arrivals(
        Carbon $start,
        Carbon $end,
        ?string $vesselId = null,
    ): Collection {
        return DB::table('voyages')
            ->whereNotNull('arrival_at')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->when(
                $vesselId,
                fn ($query) => $query->where('vessel_id', $vesselId),
            )
            ->whereBetween('arrival_at', [
                $start->copy()->subDays(14)->startOfDay(),
                min(
                    $end
                        ->copy()
                        ->addDays(self::ARRIVAL_CONTEXT_DAYS)
                        ->endOfDay(),
                    now(),
                ),
            ])
            ->orderBy('arrival_at')
            ->get([
                'id',
                'vessel_id',
                'departure_port',
                'destination',
                'departure_at',
                'arrival_at',
                'distance_nm',
                'total_mfo',
                'total_hsd',
                'pairing_status',
            ]);
    }

    /** @return array<string, int> */
    private function portDays(
        Carbon $start,
        Carbon $end,
        ?string $vesselId = null,
    ): array {
        return DB::table('vessel_consumption_daily')
            ->where('session_type', 'port')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->when(
                $vesselId,
                fn ($query) => $query->where('vessel_id', $vesselId),
            )
            ->whereBetween('report_date', [
                $start->toDateString(),
                $end->toDateString(),
            ])
            ->groupBy('vessel_id')
            ->selectRaw('vessel_id, COUNT(DISTINCT report_date) AS days')
            ->pluck('days', 'vessel_id')
            ->map(fn ($days) => (int) $days)
            ->all();
    }

    private function passages(
        array $assessment,
        Collection $arrivals,
        Carbon $start,
        Carbon $end,
    ): array {
        $findings = collect($assessment['findings'])->keyBy('id');
        $segments = collect($assessment['rows_by_id'])
            ->groupBy('segment_id')
            ->values();
        $used = [];
        $items = [];
        foreach ($segments as $index => $segment) {
            // Rute pelayaran = rute tertulis yang paling sering; bila seri, rute laporan pertama.
            $routeCounts = $segment->countBy('route_key');
            $first = $segment->first(
                fn ($row) => $routeCounts[$row['route_key']] ===
                    $routeCounts->max(),
            );
            $routeKeys = $routeCounts->keys()->all();
            $segmentEnd = $segment->last()['date'];
            $next = isset($segments[$index + 1])
                ? $segments[$index + 1]->first()
                : null;
            $nextDate = $next['date'] ?? '9999-12-31';
            $limit = min(
                Carbon::parse($segmentEnd)
                    ->addDays(self::ARRIVAL_CONTEXT_DAYS)
                    ->toDateString(),
                $nextDate,
            );
            // Arrival is a source reference for the final segment, never a replacement for its totals.
            // Tiba di tanggal laporan pertama rute berikutnya masih milik pelayaran ini; bila rutenya sama, pelayaran ini yang berlanjut.
            $sameRouteNext =
                $next !== null &&
                in_array($next['route_key'], $routeKeys, true);
            $arrival = $arrivals->first(function ($voyage) use (
                $routeKeys,
                $segmentEnd,
                $limit,
                $nextDate,
                $sameRouteNext,
                &$used,
            ) {
                $date = substr((string) $voyage->arrival_at, 0, 10);

                return ! isset($used[$voyage->id]) &&
                    $date >= $segmentEnd &&
                    $date <= $limit &&
                    ($date < $nextDate || ! $sameRouteNext) &&
                    in_array(
                        MaritimeNames::port($voyage->departure_port).
                            '|'.
                            MaritimeNames::port($voyage->destination),
                        $routeKeys,
                        true,
                    );
            });
            if ($arrival) {
                $used[$arrival->id] = true;
            }
            // Pelayaran yang seluruhnya di luar periode tetap memakai laporan tibanya, supaya tidak muncul sebagai pelayaran pendek palsu.
            $rows = $segment->where('in_period', true)->values();
            if ($rows->isEmpty()) {
                continue;
            }
            $last = $rows->last();
            $missingDays = 0;
            $displayRows = $rows->map(function ($row) use (
                $findings,
                &$missingDays,
            ) {
                $notes = [];
                foreach ($row['finding_ids'] as $findingId) {
                    if (isset($findings[$findingId])) {
                        $notes[] = $findings[$findingId]['message'];
                        if ($findings[$findingId]['code'] === 'jeda_laporan') {
                            $missingDays = max(
                                $missingDays,
                                count(
                                    $findings[$findingId]['evidence'][
                                        'missing_dates'
                                    ] ?? [],
                                ),
                            );
                        }
                    }
                }
                // Tanpa temuan (misalnya kapal berhenti), alasan pemakaian menjadi catatannya.
                $notes =
                    $notes ?:
                    array_unique(
                        array_merge(...array_values($row['metric_reasons'])),
                    );

                return [
                    ...$row,
                    'counted' => $row['speed_used'] !== null,
                    'note' => trim(implode(' ', $notes).' '.$row['usage']) ?:
                        null,
                ];
            });
            $hours = $this->coverage($rows, 'hours', 'hours_ok');
            $distance = $this->coverage($rows, 'nm', 'distance_ok');
            $incomplete =
                $rows->contains('incomplete', true) ||
                $rows->count() !== $segment->count();
            // Sisa jarak naik di tengah: mungkin dua pelayaran dengan nama rute yang sama, jadi tidak dipakai untuk nilai tengah.
            $distanceRise = $rows->contains(
                fn ($row) => collect($row['finding_ids'])->contains(
                    fn ($findingId) => ($findings[$findingId]['code'] ??
                        null) ===
                        'sisa_jarak_naik',
                ),
            );
            $speeds = $rows
                ->pluck('speed_used')
                ->filter(fn ($value) => $value !== null);
            $fuel = round((float) $rows->sum('fuel'), 1);
            $items[] = [
                'origin' => $first['departure'],
                'destination' => $first['destination'],
                'start' => $rows->first()['date'],
                'end' => $last['date'],
                'days' => $rows->count(),
                'hours' => $hours['total'],
                'hours_known' => $hours['known'],
                'hours_used_rows' => $hours['used'],
                'speed' => $speeds->isEmpty()
                    ? null
                    : round((float) $speeds->avg(), 2),
                'distance' => $distance['total'],
                'distance_known' => $distance['known'],
                'distance_used_rows' => $distance['used'],
                'distance_source' => 'harian',
                'fuel_noon' => $fuel,
                'fuel' => $fuel,
                'fuel_ok' => $rows->every('fuel_ok'),
                'hsd_ok' => $rows->every(fn ($row) => $row['hsd_ok'] ?? true),
                'fuel_mfo' => round((float) $rows->sum('fuel_mfo'), 1),
                'fuel_hsd' => round((float) $rows->sum('fuel_hsd'), 1),
                ...$this->arrivalReference($arrival),
                'excluded_rows' => $rows->count() - $speeds->count(),
                'noted_rows' => $displayRows->whereNotNull('note')->count(),
                'incomplete' => $incomplete,
                'median_eligible' => ! $incomplete && ! $distanceRise,
                'distance_rise' => $distanceRise,
                'missing_days' => $missingDays,
                'source_type' => 'sea',
                'rows' => $displayRows->all(),
            ];
        }

        $notShown = 0;
        $reportDates = collect($assessment['rows_by_id'])
            ->pluck('date')
            ->unique();
        foreach ($arrivals as $voyage) {
            $date = substr((string) $voyage->arrival_at, 0, 10);
            if (
                isset($used[$voyage->id]) ||
                $date < $start->toDateString() ||
                $date > $end->toDateString()
            ) {
                continue;
            }
            $hours = $this->arrivalHours($voyage);
            // Ada laporan di laut di antara berangkat dan tiba: bukan pelayaran tanpa laporan siang, walau nama rutenya berbeda.
            if (
                $hours === null ||
                $hours <= 0 ||
                $hours > self::SHORT_TRIP_MAX_HOURS ||
                $voyage->pairing_status !== IntervalVoyageMatcher::PAIRED ||
                $reportDates->contains(
                    fn ($day) => AtSeaAssessment::noonInside(
                        $day,
                        $voyage->departure_at,
                        $voyage->arrival_at,
                    ),
                )
            ) {
                $notShown++;

                continue;
            }
            $items[] = [
                'origin' => MaritimeNames::port($voyage->departure_port),
                'destination' => MaritimeNames::port($voyage->destination),
                'start' => substr((string) $voyage->departure_at, 0, 10),
                'end' => $date,
                'days' => 0,
                'hours' => null,
                'hours_known' => 0.0,
                'hours_used_rows' => 0,
                'speed' => null,
                'distance' => null,
                'distance_known' => 0.0,
                'distance_used_rows' => 0,
                'distance_source' => 'harian',
                'fuel_noon' => 0.0,
                'fuel' => 0.0,
                'fuel_mfo' => 0.0,
                'fuel_hsd' => 0.0,
                ...$this->arrivalReference($voyage),
                'excluded_rows' => 0,
                'noted_rows' => 0,
                'incomplete' => false,
                'median_eligible' => false,
                'distance_rise' => false,
                'missing_days' => 0,
                'source_type' => 'arrival_only',
                'rows' => [],
            ];
        }
        usort($items, fn ($a, $b) => $b['end'] <=> $a['end']);

        return ['items' => $items, 'arrivals_not_shown' => $notShown];
    }

    private function coverage(
        Collection $rows,
        string $value,
        string $eligible,
    ): array {
        $used = $rows->where($eligible, true);
        $known = round((float) $used->sum($value), 1);

        return [
            'total' => $used->count() === $rows->count() ? $known : null,
            'known' => $known,
            'used' => $used->count(),
        ];
    }

    private function arrivalHours(object $arrival): ?float
    {
        return $arrival->departure_at
            ? (strtotime((string) $arrival->arrival_at) -
                    strtotime((string) $arrival->departure_at)) /
                    3600
            : null;
    }

    private function arrivalReference(?object $arrival): array
    {
        return [
            'arrival_id' => $arrival->id ?? null,
            'arrival_at' => $arrival->arrival_at ?? null,
            'arrival_hours' => $arrival ? $this->arrivalHours($arrival) : null,
            'arrival_distance' => $arrival && $arrival->distance_nm !== null
                    ? (float) $arrival->distance_nm
                    : null,
            'fuel_arrival' => $arrival
                ? round(
                    (float) $arrival->total_mfo + (float) $arrival->total_hsd,
                    1,
                )
                : null,
        ];
    }

    private function headline(
        array $passages,
        int $portDays,
        array $rows,
    ): array {
        $items = collect($passages['items']);
        $sea = $items->where('source_type', 'sea');
        $complete = $sea->where('median_eligible', true);
        // Kecepatan jelajah: laporan berlayar 20–25 jam, sama dengan kecepatan normal simulasi.
        $speeds = collect(app(SpeedFuelSimulation::class)->steady($rows))
            ->pluck('speed_used')
            ->map(fn ($speed) => (float) $speed)
            ->sort()
            ->values();

        return [
            'routes' => $sea
                ->map(fn ($item) => $item['origin'].'|'.$item['destination'])
                ->unique()
                ->count(),
            'passages' => $sea->count(),
            'complete_passages' => $complete->count(),
            'short_trips' => $items
                ->where('source_type', 'arrival_only')
                ->count(),
            'speed_values' => $speeds->all(),
            'sea_days' => (int) $sea->sum('days'),
            'port_days' => $portDays,
            'sea_hours' => $sea->isEmpty() ||
                $sea->contains(fn ($item) => $item['hours'] === null)
                    ? null
                    : round((float) $sea->sum('hours'), 1),
            'sea_hours_known' => round((float) $sea->sum('hours_known'), 1),
            'hours_used_rows' => (int) $sea->sum('hours_used_rows'),
            'sea_nm_known' => round((float) $sea->sum('distance_known'), 1),
            'distance_used_rows' => (int) $sea->sum('distance_used_rows'),
            'speed' => $speeds->median(),
            'rates' => FuelRates::of($sea->flatMap(fn ($item) => $item['rows'])),
            'excluded_rows' => (int) $sea->sum('excluded_rows'),
            'noted_rows' => (int) $sea->sum('noted_rows'),
            'incomplete' => $sea->where('incomplete', true)->count(),
            'without_arrival' => $sea->whereNull('arrival_id')->count(),
            'arrivals_not_shown' => $passages['arrivals_not_shown'],
        ];
    }

    private function routes(array $items): array
    {
        return collect($items)
            ->groupBy(fn ($item) => $item['origin'].'|'.$item['destination'])
            ->map(function (Collection $group) {
                $eligible = $group->where('median_eligible', true);
                // BBM pelayaran yang memuat BBM tidak sah kurang dari sebenarnya, jadi hanya pelayaran ber-BBM sah semua yang dipakai.
                $fuelOk = $eligible->where('fuel_ok', true);
                $speeds = $group
                    ->pluck('speed')
                    ->filter(fn ($speed) => $speed !== null);

                return [
                    'origin' => $group[0]['origin'],
                    'destination' => $group[0]['destination'],
                    'passages' => $group->count(),
                    'complete_passages' => $eligible->count(),
                    'sea_days' => (int) $group->sum('days'),
                    'days_median' => $this->median($eligible->pluck('days')),
                    'hours_median' => $this->median($eligible->pluck('hours')),
                    'speed_median' => $this->median($speeds),
                    'speed_min' => $speeds->isEmpty()
                        ? null
                        : (float) $speeds->min(),
                    'speed_max' => $speeds->isEmpty()
                        ? null
                        : (float) $speeds->max(),
                    'distance_median' => $this->median(
                        $eligible->pluck('distance'),
                    ),
                    'fuel_median' => $this->median($fuelOk->pluck('fuel')),
                    'fuel_mfo_median' => $this->median(
                        $fuelOk->pluck('fuel_mfo'),
                    ),
                    'fuel_hsd_median' => $this->median(
                        $fuelOk->where('hsd_ok', true)->pluck('fuel_hsd'),
                    ),
                    'rates' => FuelRates::of(
                        $group->flatMap(fn ($item) => $item['rows']),
                    ),
                    'excluded_rows' => (int) $group->sum('excluded_rows'),
                    'items' => $group->values()->all(),
                ];
            })
            ->sortBy([['passages', 'desc'], ['sea_days', 'desc']])
            ->values()
            ->all();
    }

    /** @return list<array{month: string, rates: array}> laju BBM per bulan dari baris dalam periode */
    private function months(array $rows): array
    {
        return collect($rows)
            ->groupBy(fn ($row) => substr($row['date'], 0, 7))
            ->sortKeys()
            ->map(
                fn ($rows, $month) => [
                    'month' => $month,
                    'rates' => FuelRates::of($rows->all()),
                ],
            )
            ->values()
            ->all();
    }

    private function median(Collection $values): ?float
    {
        $median = $values->filter(fn ($value) => $value !== null)->median();

        return $median === null ? null : round((float) $median, 2);
    }
}
