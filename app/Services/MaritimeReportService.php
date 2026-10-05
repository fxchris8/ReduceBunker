<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MaritimeReportService
{
    private const MAX_SPEED_KNOTS = VoyageValidity::MAX_SPEED_KNOTS;

    public function __construct(private VoyageValidity $validity) {}

    public function analyze(array $filters = []): array
    {
        $end = Carbon::parse($filters['end_date'] ?? today('Asia/Jakarta')->toDateString())->endOfDay();
        $start = Carbon::parse($filters['start_date'] ?? $end->copy()->subYear()->addDay()->toDateString())->startOfDay();
        $scope = $filters['scope'] ?? 'overall';
        $specs = $this->shipParticulars();
        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
        $catalog = DB::table('voyages')->select('vessel_id')
            ->union(DB::table('vessel_consumption_daily')->select('vessel_id'))
            ->union(DB::table('vessels')->select('vessel_id'))->orderBy('vessel_id')->pluck('vessel_id')
            ->map(fn ($id) => ['id' => $id, 'name' => $names[$id] ?? $specs[$id]['name'] ?? $id])->all();
        $routeOptions = DB::table('voyages')->select('departure_port', 'destination')
            ->whereNotNull('departure_at')->distinct()->orderBy('departure_port')->orderBy('destination')->get()
            ->map(fn ($row) => ['key' => $row->departure_port.'|'.$row->destination,
                'label' => $row->departure_port.' → '.$row->destination])->all();

        $vesselId = $scope === 'vessel' ? MaritimeNames::vessel($filters['vessel_id'] ?? ($catalog[0]['id'] ?? '')) ?: null : null;
        $routeKey = $scope === 'route' ? MaritimeNames::route($filters['route_key'] ?? ($routeOptions[0]['key'] ?? null)) : null;
        if ($scope === 'vessel' && $vesselId !== null && ! in_array($vesselId, array_column($catalog, 'id'), true)) {
            throw ValidationException::withMessages(['vessel_id' => 'Kapal yang dipilih tidak ditemukan. Pilih kapal dari daftar.']);
        }
        if ($scope === 'route' && $routeKey !== null && ! in_array($routeKey, array_column($routeOptions, 'key'), true)) {
            throw ValidationException::withMessages(['route_key' => 'Rute yang dipilih tidak ditemukan. Pilih rute dari daftar.']);
        }

        $query = DB::table('voyages')->whereBetween('arrival_at', [$start, $end]);
        if ($vesselId) {
            $query->where('vessel_id', $vesselId);
        }
        if ($routeKey) {
            [$origin, $destination] = explode('|', $routeKey, 2);
            $query->where('departure_port', $origin)->where('destination', $destination);
        }

        $mfoUsage = DB::table('vessel_consumption_daily')
            ->select('vessel_id')
            ->selectRaw('COUNT(*) AS reports, SUM(CASE WHEN COALESCE(me_mfo, 0) + COALESCE(ae_mfo, 0) + COALESCE(boiler_mfo, 0) > 100 THEN 1 ELSE 0 END) AS positive_reports')
            ->where('session_type', 'sea')
            ->whereBetween('report_date', [$start->toDateString(), min($end->toDateString(), today('Asia/Jakarta')->toDateString())])
            ->where('steam_dist', '>=', 40)->whereBetween('steam_time', [5, 48])
            ->whereRaw('steam_dist / steam_time BETWEEN 6 AND 20')
            ->groupBy('vessel_id')->get()->keyBy('vessel_id');

        $hsdOnly = [];
        foreach ($mfoUsage as $id => $usage) {
            if ($usage->reports >= 20 && $usage->positive_reports / $usage->reports < 0.1) {
                $hsdOnly[] = ['id' => $id, 'name' => $names[$id] ?? $specs[$id]['name'] ?? $id,
                    'reports' => (int) $usage->reports];
            }
        }

        $valid = collect();
        $quality = ['clipped_start' => 0, 'clipped_end' => 0, 'future_arrival' => 0,
            'missing_departure' => 0, 'invalid_speed' => 0, 'suspect_rob_copy' => 0,
            'zero_fuel' => 0, 'unmeasured_time' => 0, 'low_mfo' => 0, 'daily_speed' => 0];
        $quality['unreadable_port'] = 0;
        $anomalies = [];
        foreach ($query->orderBy('arrival_at')->get() as $row) {
            $departure = $row->departure_at ? Carbon::parse($row->departure_at) : null;
            $arrival = $row->arrival_at ? Carbon::parse($row->arrival_at) : null;
            $hours = $departure && $arrival ? ($arrival->timestamp - $departure->timestamp) / 3600 : null;
            $distance = (float) $row->distance_nm;
            $reason = $this->validity->reason($row);
            if ($reason !== null) {
                $key = match ($reason['code']) {
                    'kedatangan_di_masa_depan' => 'future_arrival',
                    'jarak_kosong', 'kecepatan_tidak_masuk_akal' => 'invalid_speed',
                    'bahan_bakar_nol' => 'zero_fuel',
                    'konsumsi_sama_rob' => 'suspect_rob_copy',
                    'waktu_belum_terukur' => 'unmeasured_time',
                    'pelabuhan_belum_terbaca' => 'unreadable_port',
                    default => 'missing_departure',
                };
                $quality[$key]++;
                $anomalies[] = $this->anomaly($row, $reason['label'],
                    $reason['label'].'. Tidak masuk kelompok data ringkasan sementara; bukan vonis kesalahan laporan.',
                    $this->validity->hasReportedEventTimes($row) && $hours > 0 ? $distance / $hours : null,
                    $this->validity->hasReportedEventTimes($row) ? $hours : null);

                continue;
            }
            $speed = $this->validity->speedKnots($row);
            $row->duration_hours = round($hours, 2);
            $row->average_speed_knots = round($speed, 2);
            $valid->push($row);
            $fuelHistory = $mfoUsage[$row->vessel_id] ?? null;
            if ($distance >= 100 && (float) $row->total_mfo <= 100 && $fuelHistory
                && $fuelHistory->reports >= 20 && $fuelHistory->positive_reports / $fuelHistory->reports >= 0.9) {
                $quality['low_mfo']++;
                $anomalies[] = $this->anomaly($row, 'MFO hampir nol',
                    sprintf('MFO voyage %.0f L untuk %.0f NM; %d dari %d laporan At Sea kapal dalam periode ini mencatat MFO >100 L. Periksa apakah BBM beralih ke HSD atau data Arrival belum lengkap; voyage tetap dihitung.',
                        $row->total_mfo, $distance, $fuelHistory->positive_reports, $fuelHistory->reports),
                    $speed, $hours);
            }
        }

        $quality['fuel_outlier'] = 0;
        $fuelAssessment = ['assessed' => 0, 'not_assessed' => 0];
        foreach ($valid->groupBy(fn ($row) => $row->vessel_id.'|'.$row->departure_port.'|'.$row->destination) as $rows) {
            if ($rows->count() < 5) {
                $fuelAssessment['not_assessed'] += $rows->count();

                continue;
            }
            $median = $rows->map(fn ($row) => ((float) $row->total_mfo + (float) $row->total_hsd) / $row->distance_nm)->median();
            if ($median <= 0) {
                $fuelAssessment['not_assessed'] += $rows->count();

                continue;
            }
            $fuelAssessment['assessed'] += $rows->count();
            foreach ($rows as $row) {
                $rate = ((float) $row->total_mfo + (float) $row->total_hsd) / $row->distance_nm;
                if ($rate >= $median * 0.5 && $rate <= $median * 1.75) {
                    continue;
                }
                $quality['fuel_outlier']++;
                $anomalies[] = $this->anomaly($row, 'Konsumsi perlu ditinjau',
                    sprintf('Pemakaian perjalanan ini setara %s liter per 100 mil laut; nilai tengah dari %d perjalanan kapal yang sama pada rute ini setara %s liter. Angkanya berbeda cukup jauh untuk dicek, tetapi belum berarti boros atau salah. Lihat isian BBM, muatan, cuaca, dan kegiatan kapal.',
                        number_format($rate * 100, 0, ',', '.'), $rows->count(), number_format($median * 100, 0, ',', '.')), $row->average_speed_knots, $row->duration_hours);
            }
        }

        $summary = $this->summarize($valid);
        $byRoute = $valid->groupBy(fn ($row) => $row->departure_port.'|'.$row->destination)
            ->map(function ($rows, $key) {
                [$origin, $destination] = explode('|', $key, 2);

                return ['key' => $key, 'origin' => $origin, 'destination' => $destination,
                    ...$this->summarize($rows)];
            })->sortByDesc('voyages')->values()->all();
        $byVessel = $valid->groupBy('vessel_id')->map(fn ($rows, $id) => [
            'id' => $id, 'name' => $names[$id] ?? $specs[$id]['name'] ?? $id,
            ...$this->summarize($rows),
        ])->sortByDesc('voyages')->values()->all();
        $currentMonth = today('Asia/Jakarta')->format('Y-m');
        $monthly = $valid->groupBy(fn ($row) => substr($row->arrival_at, 0, 7))
            ->map(fn ($rows, $month) => [
                'month' => $month,
                'partial_period' => ($month === $start->format('Y-m') && $start->day > 1)
                    || ($month === $end->format('Y-m') && $end->day < $end->daysInMonth)
                    || $month >= $currentMonth,
                ...$this->summarize($rows),
            ])
            ->sortKeys()->values()->all();
        $executive = [];
        if ($byRoute) {
            $executive[] = 'Rute tersibuk: '.$byRoute[0]['origin'].' → '.$byRoute[0]['destination'].' ('.$byRoute[0]['voyages'].' voyage, rata-rata '.number_format($byRoute[0]['duration_hours'] / $byRoute[0]['voyages'], 1, ',', '.').' jam).';
        }
        if ($quality['invalid_speed'] || $quality['fuel_outlier'] || $quality['suspect_rob_copy']) {
            $executive[] = 'Yang perlu dicek: '.$quality['invalid_speed'].' laporan dengan jarak atau kecepatan di luar batas sementara, '.$quality['suspect_rob_copy'].' laporan dengan angka konsumsi sama dengan sisa stok, dan '.$quality['fuel_outlier'].' perjalanan dengan BBM per jarak berbeda jauh dari perjalanan kapal yang sama pada rute yang sama. Buka laporan sumber sebelum menyimpulkan ada kesalahan.';
        }
        if ($quality['low_mfo']) {
            $executive[] = $quality['low_mfo'].' voyage MFO hampir nol pada kapal yang biasanya memakai MFO. Nilainya tetap dihitung; periksa jenis BBM atau kelengkapan Arrival sebelum memakai total konsumsi.';
        }
        if ($quality['future_arrival']) {
            $executive[] = $quality['future_arrival'].' catatan memiliki Arrival di masa depan dan tidak dihitung; verifikasi statusnya sebagai rencana atau kesalahan tanggal.';
        }
        if ($valid->isNotEmpty() && $valid->every(fn ($row) => $row->source === 'excel')) {
            $executive[] = 'Semua voyage dalam pilihan ini masih berasal dari impor Excel. Perilaku data API mendatang belum terbukti sama.';
        }
        $completedMonths = array_values(array_filter($monthly, fn ($item) => ! $item['partial_period']));
        if (count($completedMonths) >= 2) {
            $recent = $completedMonths[count($completedMonths) - 1];
            $previous = $completedMonths[count($completedMonths) - 2];
            if ($recent['voyages'] >= 5 && $previous['voyages'] >= 5 && $previous['liters_per_nm'] > 0) {
                $change = ($recent['liters_per_nm'] / $previous['liters_per_nm'] - 1) * 100;
                $executive[] = sprintf('Bulan lengkap terakhir %s: %.1f liter per mil laut (%d perjalanan), %s %.1f%% dari %s (%.1f liter per mil laut; %d perjalanan). Artinya BBM per jarak berubah, bukan total BBM. Kapal dan rute yang berbeda bisa menjelaskan perubahan ini; belum tentu lebih hemat atau boros.',
                    $recent['month'], $recent['liters_per_nm'], $recent['voyages'],
                    $change >= 0 ? 'naik' : 'turun', abs($change), $previous['month'],
                    $previous['liters_per_nm'], $previous['voyages']);
            }
        }

        $latest = null;
        $daily = null;
        $timeline = null;
        if ($scope === 'vessel' && $vesselId) {
            $last = $valid->sortByDesc('arrival_at')->first();
            $latestReportDate = DB::table('vessel_consumption_daily')->where('vessel_id', $vesselId)
                ->where('report_date', '<=', $end->toDateString())->max('report_date');
            $rob = DB::table('voyages')->where('vessel_id', $vesselId)
                ->where('arrival_at', '<=', $end)->whereNotNull('arrival_at')
                ->where(fn ($query) => $query->whereNotNull('rob_mfo')->orWhereNotNull('rob_hsd'))
                ->orderByDesc('arrival_at')->first();
            $latest = [
                'voyage' => $last, 'rob_mfo' => $rob?->rob_mfo, 'rob_hsd' => $rob?->rob_hsd,
                'rob_date' => $rob?->arrival_at,
                'rob_history' => DB::table('voyages')->where('vessel_id', $vesselId)
                    ->where('arrival_at', '<=', $end)->whereNotNull('arrival_at')
                    ->where(fn ($query) => $query->whereNotNull('rob_mfo')->orWhereNotNull('rob_hsd'))
                    ->orderByDesc('arrival_at')->limit(10)
                    ->get(['arrival_at', 'destination', 'rob_mfo', 'rob_hsd'])->all(),
                'reports' => $latestReportDate
                    ? DB::table('vessel_consumption_daily')->where('vessel_id', $vesselId)
                        ->where('report_date', $latestReportDate)->orderBy('session_type')->get()->all()
                    : [],
                'sea_speed' => DB::table('vessel_consumption_daily')->where('vessel_id', $vesselId)
                    ->where('session_type', 'sea')->where('report_date', '<=', $end->toDateString())
                    ->orderByDesc('report_date')->first(['report_date', 'ship_speed', 'steam_dist', 'steam_time']),
            ];
            $daily = $this->dailySummary($start, $end, $vesselId);
            $timeline = $this->shipTimeline($vesselId, $start, $end);
        } elseif ($scope === 'overall') {
            $daily = $this->dailySummary($start, $end);
        }
        if ($scope !== 'route') {
            $dailySpeedAnomalies = $this->dailySpeedAnomalies($start, $end, $vesselId);
            $quality['daily_speed'] = count($dailySpeedAnomalies);
            array_push($anomalies, ...$dailySpeedAnomalies);
        }
        array_unshift($executive, $summary['voyages'].' perjalanan lengkap masuk hitungan; '.array_sum($quality).' catatan untuk pemeriksaan sumber. Satu laporan bisa punya beberapa catatan; jumlah ini bukan jumlah kesalahan yang sudah terbukti.');
        if ($quality['daily_speed']) {
            $executive[] = $quality['daily_speed'].' laporan At Sea memiliki speed yang perlu dicek terhadap jarak dan waktu layar.';
        }

        return [
            'scope' => $scope, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
            'vessel_id' => $vesselId, 'route_key' => $routeKey,
            'vessels' => $catalog, 'routes' => $routeOptions,
            'summary' => $summary, 'by_route' => $byRoute, 'by_vessel' => $byVessel,
            'monthly' => $monthly, 'executive' => $executive,
            'source_counts' => $valid->countBy('source')->all(),
            'fuel_assessment' => $fuelAssessment,
            'quality' => $quality, 'anomalies' => $anomalies,
            'voyages' => $valid->sortByDesc('arrival_at')->take(50)->values()->all(),
            'daily' => $daily, 'latest' => $latest, 'timeline' => $timeline, 'hsd_only' => $hsdOnly,
            'similar_ships' => $scope === 'vessel' && $vesselId
                ? $this->similarShips($vesselId, $valid, $specs, $start, $end) : [],
            'ship_spec' => $vesselId ? ($specs[$vesselId] ?? null) : null,
        ];
    }

    public function voyageDetail(int $id): ?array
    {
        $row = DB::table('voyages')->where('id', $id)->first();
        if (! $row) {
            return null;
        }
        $departure = $row->departure_at ? Carbon::parse($row->departure_at) : null;
        $arrival = $row->arrival_at ? Carbon::parse($row->arrival_at) : null;
        $futureArrival = (bool) ($arrival && $arrival->gt(now()));
        $verified = (bool) ($row->departure_payload && $departure && $arrival
            && $arrival->gt($departure) && ! $futureArrival && $this->validity->hasReportedEventTimes($row));
        $hours = $verified ? $departure->diffInMinutes($arrival) / 60 : null;
        $distance = (float) $row->distance_nm;
        $speed = $verified && $hours > 0 ? $distance / $hours : null;
        $arrivalPayload = json_decode($row->arrival_payload ?? '', true);
        $departurePayload = json_decode($row->departure_payload ?? '', true);
        $engine = $this->engineFuelTotal($arrivalPayload, $departurePayload);
        $daily = [];
        if ($departure && $arrival) {
            $daily = DB::table('vessel_consumption_daily')->where('vessel_id', $row->vessel_id)
                ->whereBetween('report_date', [$departure->toDateString(), $arrival->toDateString()])
                ->orderBy('report_date')->orderBy('session_type')->get()->all();
        }
        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
        $specs = $this->shipParticulars();

        return [
            'voyage' => $row, 'verified' => $verified, 'future_arrival' => $futureArrival,
            'reported_duration_hours' => is_array($arrivalPayload)
                ? $this->parseDecimal($arrivalPayload['DURATION AT SEA (HOURS)'] ?? null)
                : null,
            'vessel_name' => $names[$row->vessel_id] ?? $specs[$row->vessel_id]['name'] ?? $row->vessel_id,
            'hours' => $hours === null ? null : round($hours, 1),
            'speed_knots' => $speed === null ? null : round($speed, 1),
            'engine' => $engine,
            'arrival_payload' => is_array($arrivalPayload) ? $arrivalPayload : [],
            'departure_payload' => is_array($departurePayload) ? $departurePayload : [],
            'daily' => $daily,
        ];
    }

    public function shipTimeline(string $vesselId, Carbon $start, Carbon $end): array
    {
        $voyages = DB::table('voyages')->where('vessel_id', $vesselId)
            ->whereNotNull('departure_payload')->whereNotNull('departure_at')->whereNotNull('arrival_at')
            ->where('arrival_at', '>=', $start->toDateTimeString())
            ->where('departure_at', '<=', $end->toDateTimeString())
            ->where('arrival_at', '<=', now()->toDateTimeString())
            ->orderBy('departure_at')->get()
            ->filter(fn ($row) => Carbon::parse($row->arrival_at)->gt(Carbon::parse($row->departure_at))
                && (float) $row->distance_nm > 0 && $this->validity->hasReportedEventTimes($row))->values();

        $daily = DB::table('vessel_consumption_daily')->where('vessel_id', $vesselId)
            ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('report_date')->get();

        $portDates = $daily->where('session_type', 'port')->pluck('report_date')
            ->map(fn ($d) => substr((string) $d, 0, 10))->unique()->sort()->values();
        $stays = [];
        $run = [];
        $prev = null;
        foreach ($portDates as $date) {
            if ($prev !== null && Carbon::parse($date)->diffInDays(Carbon::parse($prev)) === 1) {
                $run[] = $date;
            } else {
                if ($run !== []) {
                    $stays[] = $run;
                }
                $run = [$date];
            }
            $prev = $date;
        }
        if ($run !== []) {
            $stays[] = $run;
        }

        $events = [];
        foreach ($voyages as $row) {
            $dep = Carbon::parse($row->departure_at);
            $arr = Carbon::parse($row->arrival_at);
            $hours = $dep->diffInMinutes($arr) / 60;
            $distance = (float) $row->distance_nm;
            $fuel = (float) $row->total_mfo + (float) $row->total_hsd;
            $events[] = ['kind' => 'sail', 'start' => $dep, 'end' => $arr,
                'label' => $row->departure_port.' → '.$row->destination,
                'detail' => number_format($distance, 0, ',', '.').' NM dalam '
                    .number_format($hours, 1, ',', '.').' jam ('
                    .number_format($hours > 0 ? $distance / $hours : 0, 1, ',', '.').' knot)'
                    .' · MFO '.number_format((float) $row->total_mfo, 0, ',', '.').' L, HSD '
                    .number_format((float) $row->total_hsd, 0, ',', '.').' L'
                    .($distance > 0 ? ' ('.number_format($fuel / $distance, 1, ',', '.').' L/NM)' : ''),
                'voyage_id' => $row->id];
        }
        foreach ($stays as $stay) {
            $events[] = ['kind' => 'port', 'start' => Carbon::parse($stay[0])->startOfDay(),
                'end' => Carbon::parse($stay[count($stay) - 1])->endOfDay(),
                'label' => 'Di pelabuhan ('.count($stay).' hari laporan)',
                'detail' => $stay[0].' s/d '.$stay[count($stay) - 1], 'voyage_id' => null];
        }
        usort($events, fn ($a, $b) => $a['start']->lt($b['start']) ? -1 : 1);

        $segments = [];
        $cursor = $start->copy()->startOfDay();
        foreach ($events as $event) {
            if ($event['start']->gt($cursor) && $cursor->diffInHours($event['start']) > 26) {
                $segments[] = ['kind' => 'unknown', 'label' => 'Tidak ada laporan',
                    'detail' => 'Belum ada laporan perjalanan atau pelabuhan yang mengisi bagian waktu ini. Kita belum bisa menyimpulkan kegiatan kapal.',
                    'from' => $cursor->toDateTimeString(), 'to' => $event['start']->toDateTimeString(),
                    'voyage_id' => null];
            }
            $segments[] = ['kind' => $event['kind'], 'label' => $event['label'], 'detail' => $event['detail'],
                'from' => $event['start']->toDateTimeString(), 'to' => $event['end']->toDateTimeString(),
                'voyage_id' => $event['voyage_id']];
            if ($event['end']->gt($cursor)) {
                $cursor = $event['end']->copy();
            }
        }

        $atSeaHours = 0.0;
        foreach ($voyages as $row) {
            $atSeaHours += Carbon::parse($row->departure_at)->diffInMinutes(Carbon::parse($row->arrival_at)) / 60;
        }
        $lastDaily = $daily->sortByDesc('report_date')->first();
        $lastVoyage = $voyages->sortByDesc('arrival_at')->first();
        $current = null;
        if ($lastDaily) {
            $current = ['date' => substr((string) $lastDaily->report_date, 0, 10),
                'label' => ($lastDaily->session_type === 'sea' ? 'At Sea' : 'In Port')
                    .($lastDaily->position ? ' — '.$lastDaily->position : ''),
                'ship_speed' => $lastDaily->ship_speed === null ? null : round((float) $lastDaily->ship_speed, 1)];
        }
        if ($lastVoyage && (! $lastDaily || Carbon::parse($lastVoyage->arrival_at)->toDateString() > substr((string) $lastDaily->report_date, 0, 10))) {
            $current = ['date' => Carbon::parse($lastVoyage->arrival_at)->toDateString(),
                'label' => 'Tiba di '.$lastVoyage->destination.' (voyage '.$lastVoyage->departure_port.' → '.$lastVoyage->destination.')',
                'ship_speed' => null];
        }

        return ['segments' => array_slice($segments, -60), 'truncated' => count($segments) > 60,
            'at_sea_hours' => round($atSeaHours, 1), 'at_port_days' => $portDates->count(),
            'current' => $current];
    }

    private function anomaly(object $row, string $type, string $reason, ?float $speed = null, ?float $hours = null): array
    {
        return [
            'id' => $row->id, 'type' => $type, 'source' => $row->source ?? 'tidak tercatat', 'vessel' => $row->vessel_id,
            'route' => $row->departure_port.' → '.$row->destination,
            'departure' => $row->departure_at, 'arrival' => $row->arrival_at,
            'distance_nm' => $row->distance_nm, 'hours' => $hours, 'speed' => $speed,
            'reason' => $reason,
        ];
    }

    private function dailySpeedAnomalies(Carbon $start, Carbon $end, ?string $vesselId): array
    {
        $query = DB::table('vessel_consumption_daily')->where('session_type', 'sea')
            ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()]);
        if ($vesselId) {
            $query->where('vessel_id', $vesselId);
        }
        $anomalies = [];
        foreach ($query->get(['id', 'vessel_id', 'report_date', 'position', 'steam_dist', 'steam_time', 'ship_speed']) as $row) {
            $hours = (float) $row->steam_time;
            $distance = (float) $row->steam_dist;
            $derived = $hours > 0 ? $distance / $hours : null;
            $reported = $row->ship_speed === null ? null : (float) $row->ship_speed;
            if ($hours <= 0 || $distance <= 0 || $reported === null || $reported <= 0
                || abs($derived - $reported) <= 3) {
                continue;
            }
            $reason = sprintf('At Sea: %.1f NM ÷ %.1f jam = %s knot; ship_speed tersimpan %s knot. ',
                $distance, $hours, $derived === null ? 'tidak dapat dihitung' : number_format($derived, 1),
                $reported === null ? 'tidak ada' : number_format($reported, 1));
            $reason .= 'Dua angka kecepatan berbeda lebih dari 3 knot. Cek apakah angka kru dan hasil hitung merangkum waktu serta jarak yang sama; perbedaan ini belum membuktikan salah input.';
            $anomalies[] = [
                'id' => 'SEA-'.$row->id, 'type' => 'Speed At Sea perlu ditinjau', 'source' => 'DB harian',
                'vessel' => $row->vessel_id, 'route' => $row->position ?: 'Laporan At Sea',
                'departure' => $row->report_date, 'arrival' => null, 'distance_nm' => $distance,
                'hours' => $hours, 'speed' => $derived, 'reason' => $reason,
            ];
        }

        return $anomalies;
    }

    private function summarize(Collection $rows): array
    {
        $distance = (float) $rows->sum('distance_nm');
        $hours = (float) $rows->sum('duration_hours');
        $speedHours = (float) $rows->sum(fn ($row) => $this->validity->speedHours($row) ?? 0);
        $fallbacks = $rows->filter(fn ($row) => $this->validity->speedHours($row) !== (float) ($row->at_sea_hours ?? 0))->count();
        $mfo = (float) $rows->sum('total_mfo');
        $hsd = (float) $rows->sum('total_hsd');
        $me = 0.0;
        $ae = 0.0;
        $other = 0.0;
        foreach ($rows as $row) {
            $engines = $this->engineFuelTotal(
                json_decode($row->arrival_payload ?? '', true),
                json_decode($row->departure_payload ?? '', true)
            );
            $me += $engines['me'];
            $ae += $engines['ae'];
            $other += $engines['other'];
        }

        return [
            'voyages' => $rows->count(), 'distance_nm' => round($distance, 1),
            'avg_distance_nm' => $rows->isNotEmpty() ? round($distance / $rows->count(), 2) : null,
            'duration_hours' => round($hours, 1), 'mfo_l' => round($mfo), 'hsd_l' => round($hsd),
            'me_l' => round($me), 'ae_l' => round($ae), 'other_l' => round($other),
            'speed_knots' => $speedHours > 0 ? round($distance / $speedHours, 1) : null,
            'speed_hours' => round($speedHours, 1),
            'speed_fallback_legs' => $fallbacks,
            'calendar_speed_knots' => $hours > 0 ? round($distance / $hours, 1) : null,
            'liters_per_nm' => $distance > 0 ? round(($mfo + $hsd) / $distance, 2) : null,
        ];
    }

    public function engineFuel(array $payload): array
    {
        // Kunci persis mengikuti importer (ImportBunkerExcel + SummaryReportService);
        // angka mengikuti number(): pemisah terakhir menang ('1.508,3' maupun '1,508.3' → 1508.3).
        $num = fn ($key) => $this->parseDecimal($payload[$key] ?? null) ?? 0.0;
        $sum = fn (array $keys) => round(array_sum(array_map($num, $keys)), 2);

        return [
            'me' => $sum(['M/E MFO CONSUMPTION AT SEA', 'M/E MFO CONSUMPTION AT MANEUVERING',
                'M/E HSD CONSUMPTION AT SEA', 'M/E HSD CONSUMPTION AT MANEUVERING']),
            'ae' => $sum(['A/E MFO CONSUMPTION AT SEA', 'A/E MFO CONSUMPTION AT MANEUVERING',
                'A/E HSD CONSUMPTION AT SEA', 'A/E HSD CONSUMPTION AT MANEUVERING']),
            'other' => $sum(['BOILER MFO CONSUMPTION AT SEA', 'BOILER MFO CONSUMPTION AT MANEUVERING',
                'BOILER HSD CONSUMPTION AT SEA', 'BOILER HSD CONSUMPTION AT MANEUVERING']),
        ];
    }

    private function parseDecimal(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return (float) $value;
        }
        $value = trim((string) $value);
        $lastComma = strrpos($value, ',');
        $lastDot = strrpos($value, '.');
        if ($lastComma !== false && ($lastDot === false || $lastComma > $lastDot)) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } else {
            $value = str_replace(',', '', $value);
        }

        return is_numeric($value) ? (float) $value : null;
    }

    public function engineFuelTotal(mixed ...$payloads): array
    {
        $total = ['me' => 0.0, 'ae' => 0.0, 'other' => 0.0];
        foreach ($payloads as $payload) {
            if (! is_array($payload)) {
                continue;
            }
            $engines = $this->engineFuel($payload);
            $total['me'] += $engines['me'];
            $total['ae'] += $engines['ae'];
            $total['other'] += $engines['other'];
        }

        return ['me' => round($total['me'], 2), 'ae' => round($total['ae'], 2), 'other' => round($total['other'], 2)];
    }

    private function dailySummary(Carbon $start, Carbon $end, ?string $vesselId = null): array
    {
        $query = DB::table('vessel_consumption_daily')->whereBetween('report_date', [$start->toDateString(), $end->toDateString()]);
        if ($vesselId) {
            $query->where('vessel_id', $vesselId);
        }

        return $query->selectRaw('session_type, COUNT(*) AS reports,
            SUM(me_mfo + ae_mfo + boiler_mfo) AS mfo_l,
            SUM(me_hsd + ae_hsd + boiler_hsd + genset_consum_hsd) AS hsd_l')
            ->groupBy('session_type')->get()->keyBy('session_type')->map(fn ($row) => [
                'reports' => (int) $row->reports, 'mfo_l' => round($row->mfo_l), 'hsd_l' => round($row->hsd_l),
            ])->all();
    }

    private function shipParticulars(): array
    {
        $path = base_path('ship-particular.csv');
        if (! is_file($path) || ! ($handle = fopen($path, 'r'))) {
            return [];
        }
        $headers = fgetcsv($handle);
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        $ships = [];
        while (($values = fgetcsv($handle)) !== false) {
            if (count($values) !== count($headers)) {
                continue;
            }
            $row = array_combine($headers, $values);
            if (! $row || ! $row['vesselid']) {
                continue;
            }
            $power = strtoupper(str_replace(',', '', $row['vcmainpower'] ?? ''));
            $powerKw = (float) preg_replace('/[^0-9.]/', '', $power);
            if (str_contains($power, 'PS')) {
                $powerKw *= 0.7355;
            } elseif (str_contains($power, 'HP')) {
                $powerKw *= 0.7457;
            }
            $ships[strtoupper(trim($row['vesselid']))] = [
                'name' => $row['vesselname'], 'type' => $row['vesseltypeid'],
                'gt' => (float) $row['dblgrosstonnage'], 'power_kw' => round($powerKw),
            ];
        }
        fclose($handle);

        return $ships;
    }

    private function similarShips(string $vesselId, Collection $selected, array $specs, Carbon $start, Carbon $end): array
    {
        $reference = $specs[$vesselId] ?? null;
        if (! $reference || $reference['gt'] <= 0 || $reference['power_kw'] <= 0) {
            return [];
        }
        $routes = $selected->groupBy(fn ($row) => $row->departure_port.'|'.$row->destination);
        if ($routes->isEmpty()) {
            return [];
        }
        $peers = collect($specs)->filter(fn ($ship, $id) => $id !== $vesselId
            && $ship['type'] === $reference['type']
            && $ship['gt'] >= $reference['gt'] * 0.8 && $ship['gt'] <= $reference['gt'] * 1.2
            && $ship['power_kw'] >= $reference['power_kw'] * 0.8 && $ship['power_kw'] <= $reference['power_kw'] * 1.2);
        if ($peers->isEmpty()) {
            return [];
        }
        $rows = DB::table('voyages')->whereIn('vessel_id', $peers->keys()->all())
            ->where('departure_at', '>=', $start)->where('arrival_at', '<=', $end)->get();
        $comparisons = [];
        foreach ($rows->groupBy('vessel_id') as $id => $voyages) {
            $matching = $voyages->filter(function ($row) use ($routes) {
                if (! $row->departure_at || ! $row->arrival_at || $row->distance_nm <= 0
                    || Carbon::parse($row->arrival_at)->lte(Carbon::parse($row->departure_at))) {
                    return false;
                }
                $hours = Carbon::parse($row->departure_at)->diffInMinutes(Carbon::parse($row->arrival_at)) / 60;
                $speed = $hours > 0 ? (float) $row->distance_nm / $hours : 0;

                return $routes->has($row->departure_port.'|'.$row->destination)
                    && $speed >= 1 && $speed <= self::MAX_SPEED_KNOTS;
            });
            $peerByRoute = $matching->groupBy(fn ($row) => $row->departure_port.'|'.$row->destination);
            $sharedKeys = $peerByRoute->filter(fn ($peerRows, $key) => $peerRows->count() >= 2 && $routes[$key]->count() >= 2)->keys();
            if ($sharedKeys->isEmpty()) {
                continue;
            }
            $selectedShared = $selected->filter(fn ($row) => $sharedKeys->contains($row->departure_port.'|'.$row->destination));
            $peerShared = $matching->filter(fn ($row) => $sharedKeys->contains($row->departure_port.'|'.$row->destination));
            $weightedPeerFuel = 0;
            foreach ($selectedShared->groupBy(fn ($row) => $row->departure_port.'|'.$row->destination) as $key => $selectedRoute) {
                $peerRate = $this->summarize($peerByRoute[$key])['liters_per_nm'];
                $weightedPeerFuel += $peerRate * $selectedRoute->sum('distance_nm');
            }
            $selectedSummary = $this->summarize($selectedShared);
            $comparisons[] = [
                'id' => $id, 'name' => $specs[$id]['name'], 'gt' => $specs[$id]['gt'],
                'power_kw' => $specs[$id]['power_kw'], 'shared_routes' => $sharedKeys->count(),
                'selected' => $selectedSummary,
                'peer_liters_per_nm' => round($weightedPeerFuel / $selectedSummary['distance_nm'], 2),
                'peer_voyages' => $peerShared->count(),
            ];
        }

        return array_slice($comparisons, 0, 5);
    }
}
