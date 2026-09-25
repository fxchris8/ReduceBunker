<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Insight manajemen dari keempat dokumen laporan maritim.
 *
 * Prinsip:
 * - Setiap angka selalu disertai ukuran sampelnya.
 * - Perbandingan lintas kapal dinormalisasi terhadap vc_main_power. Kapal 1 MW
 *   dan 4 MW tidak bisa dibandingkan langsung; tanpa normalisasi, "di atas
 *   rata-rata armada" hanya mengukur ukuran kapal.
 * - Agregasi dikerjakan di SQL, bukan di PHP. Versi pertama memuat seluruh
 *   baris voyages + 24.555 baris harian ke memori dan kehabisan 128 MB.
 */
class ManagementInsights
{
    private const MIN_SAMPLE = 5;

    /**
     * Ekspresi validitas yang dipakai semua query di sini. Harus tetap sama
     * dengan BusinessInsights::validVoyages() — kalau berbeda, satu halaman
     * menampilkan dua angka L/NM yang berbeda untuk hal yang sama.
     */
    private const VALID_LEG = '(v.distance_nm > 0 AND v.departure_at IS NOT NULL AND v.arrival_at IS NOT NULL
        AND v.departure_payload IS NOT NULL
        AND v.total_mfo + v.total_hsd > 0
        AND v.distance_nm / (TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at) / 3600.0) BETWEEN 1 AND 25
        AND v.arrival_at <= ?)';

    private const DAILY_FUEL = '(d.me_mfo + d.ae_mfo + d.boiler_mfo + d.me_hsd + d.ae_hsd + d.boiler_hsd + d.genset_consum_hsd)';

    /**
     * @return array<string, mixed>
     */
    public function scope(?string $vesselId, Carbon $start, Carbon $end): array
    {
        return [
            'scope' => $vesselId ? ['type' => 'vessel', 'vessel_id' => $vesselId] : ['type' => 'fleet'],
            'period' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'headline' => $this->headline($vesselId, $start, $end),
            'quality' => $this->quality($vesselId, $start, $end),
            'efficiency' => $this->efficiency($start, $end),
            'wastage' => $this->wastage($vesselId, $start, $end),
            'pareto' => $this->pareto($vesselId, $start, $end),
            'routes' => $this->routes($vesselId, $start, $end),
            'vessel_routes' => $this->vesselRoutes($vesselId, $start, $end),
            'recent_trips' => $this->recentTrips($vesselId),
            'charts' => $this->charts($vesselId, $start, $end),
            'fleet_ranking' => $this->fleetRanking($start, $end),
        ];
    }

    private function legQuery(Carbon $start, Carbon $end, ?string $vesselId): Builder
    {
        $query = DB::table('voyages as v')
            ->where('v.arrival_at', '>=', $start->copy()->startOfDay()->toDateTimeString())
            ->where('v.arrival_at', '<=', $end->copy()->endOfDay()->toDateTimeString());

        if ($vesselId) {
            $query->where('v.vessel_id', $vesselId);
        }

        return $query;
    }

    private function dailyQuery(Carbon $start, Carbon $end, ?string $vesselId): Builder
    {
        $query = DB::table('vessel_consumption_daily as d')
            ->whereBetween('d.report_date', [$start->toDateString(), $end->toDateString()]);

        if ($vesselId) {
            $query->where('d.vessel_id', $vesselId);
        }

        return $query;
    }

    /** @return array<string, mixed> */
    private function headline(?string $vesselId, Carbon $start, Carbon $end): array
    {
        $row = $this->legQuery($start, $end, $vesselId)
            ->whereRaw(self::VALID_LEG, [now()->toDateTimeString()])
            ->selectRaw('COUNT(*) legs,
                COALESCE(SUM(v.distance_nm),0) nm,
                COALESCE(SUM(v.total_mfo + v.total_hsd),0) fuel,
                COALESCE(SUM(v.at_sea_hours),0) at_sea,
                COALESCE(SUM(v.mfo_at_manoeuvring + v.hsd_at_manoeuvring),0) manoeuvre,
                COALESCE(SUM(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0),0) cal,
                COUNT(DISTINCT v.trip_id) trips')
            ->first();

        $nm = (float) $row->nm;
        $fuel = (float) $row->fuel;
        $atSea = (float) $row->at_sea;
        $cal = (float) $row->cal;
        $manoeuvre = (float) $row->manoeuvre;

        return [
            'legs' => (int) $row->legs,
            'trips' => (int) $row->trips,
            'total_nm' => round($nm, 1),
            'total_fuel_l' => round($fuel),
            'avg_l_per_nm' => $nm > 0 ? round($fuel / $nm, 2) : null,
            'avg_speed_knots' => $atSea > 0 ? round($nm / $atSea, 1) : null,
            'at_sea_hours' => round($atSea, 1),
            'calendar_hours' => round($cal, 1),
            'idle_hours' => round(max(0, $cal - $atSea), 1),
            'manoeuvre_l' => round($manoeuvre),
            'manoeuvre_share_pct' => $fuel > 0 ? round($manoeuvre / $fuel * 100, 1) : null,
        ];
    }

    /**
     * Berapa data yang dipakai, berapa yang dibuang, dan kenapa. Tanpa ini
     * manajemen tidak punya cara tahu seberapa yakin sebuah angka.
     *
     * @return array<string, mixed>
     */
    private function quality(?string $vesselId, Carbon $start, Carbon $end): array
    {
        $row = $this->legQuery($start, $end, $vesselId)
            ->selectRaw('COUNT(*) total,
                SUM(CASE WHEN v.departure_at IS NULL THEN 1 ELSE 0 END) no_departure,
                SUM(CASE WHEN v.departure_at IS NOT NULL AND v.departure_payload IS NULL THEN 1 ELSE 0 END) no_departure_report,
                SUM(CASE WHEN v.departure_at IS NOT NULL AND (v.distance_nm IS NULL OR v.distance_nm <= 0) THEN 1 ELSE 0 END) no_distance,
                SUM(CASE WHEN v.departure_at IS NOT NULL AND v.distance_nm > 0 AND v.total_mfo + v.total_hsd <= 0 THEN 1 ELSE 0 END) no_fuel,
                SUM(CASE WHEN v.departure_at IS NOT NULL AND v.distance_nm > 0 AND v.total_mfo + v.total_hsd > 0
                    AND (v.distance_nm / NULLIF(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0, 0) NOT BETWEEN 1 AND 25
                         OR TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at) <= 0) THEN 1 ELSE 0 END) bad_speed,
                SUM(CASE WHEN v.arrival_at > NOW() THEN 1 ELSE 0 END) future')
            ->first();

        $total = (int) $row->total;
        $future = (int) $row->future;
        $reasons = array_filter([
            'Hanya ada laporan kedatangan, keberangkatan tidak ditemukan' => (int) $row->no_departure,
            'Laporan keberangkatan tidak tersedia, jadi durasi tidak bisa dihitung' => (int) $row->no_departure_report,
            'Jarak tempuh tidak tertulis' => (int) $row->no_distance,
            'Jumlah bahan bakar nol' => (int) $row->no_fuel,
            'Kecepatan di luar 1–25 knot' => (int) $row->bad_speed,
            'Kedatangan di masa depan' => $future,
        ], fn ($n) => $n > 0);

        $excluded = array_sum($reasons);
        $used = max(0, $total - $excluded - $future);

        return [
            'total' => $total,
            'used' => $used,
            'excluded' => $excluded,
            'used_pct' => $total > 0 ? round($used / $total * 100, 1) : null,
            'reasons' => collect($reasons)->map(fn ($n, $label) => ['label' => $label, 'count' => $n])->values()->all(),
            'sources' => $this->legQuery($start, $end, $vesselId)
                ->selectRaw('v.source, COUNT(*) c')->groupBy('v.source')->pluck('c', 'v.source')->all(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function efficiency(Carbon $start, Carbon $end): array
    {
        $rows = $this->legQuery($start, $end, null)
            ->whereRaw(self::VALID_LEG, [now()->toDateTimeString()])
            ->selectRaw('v.vessel_id, COUNT(*) voyages,
                SUM(v.distance_nm) nm, SUM(v.total_mfo + v.total_hsd) fuel')
            ->groupBy('v.vessel_id')
            ->get();

        $power = DB::table('vessels')->pluck('vc_main_power', 'vessel_id');
        $out = [];
        foreach ($rows as $row) {
            $voyages = (int) $row->voyages;
            $nm = (float) $row->nm;
            if ($nm <= 0 || $voyages < self::MIN_SAMPLE) {
                continue;
            }
            $rate = round((float) $row->fuel / $nm, 2);
            $kw = $power[$row->vessel_id] ?? null;
            $out[] = [
                'vessel_id' => $row->vessel_id,
                'voyages' => $voyages,
                'l_per_nm' => $rate,
                'main_power_kw' => $kw !== null ? (float) $kw : null,
                'l_per_nm_per_kw' => $kw ? round($rate * 1000 / (float) $kw, 2) : null,
                'normalized' => $kw !== null,
            ];
        }

        usort($out, fn ($a, $b) => $a['l_per_nm'] <=> $b['l_per_nm']);
        $median = $this->median(array_column(array_filter($out, fn ($r) => $r['normalized'] && $r['l_per_nm_per_kw'] !== null), 'l_per_nm_per_kw'));
        foreach ($out as &$row) {
            $row['vs_fleet_pct'] = $median && $row['l_per_nm_per_kw'] !== null
                ? round(($row['l_per_nm_per_kw'] / $median - 1) * 100, 1) : null;
        }
        unset($row);

        return $out;
    }

    /** @return array<string, mixed> */
    private function fleetRanking(Carbon $start, Carbon $end): array
    {
        $rows = $this->efficiency($start, $end);
        $withDelta = collect($rows)->filter(fn ($r) => $r['vs_fleet_pct'] !== null);

        return [
            'median_l_per_nm_per_kw' => $this->median(array_column(array_filter($rows, fn ($r) => $r['normalized']), 'l_per_nm_per_kw')),
            'worst' => $withDelta->sortByDesc('vs_fleet_pct')->take(5)->values()->all(),
            'best' => $withDelta->sortBy('vs_fleet_pct')->take(5)->values()->all(),
            'missing_power' => collect($rows)->filter(fn ($r) => ! $r['normalized'])->pluck('vessel_id')->values()->all(),
        ];
    }

    /**
     * Bahan bakar yang bisa dihindari: mesin utama nyala di pelabuhan,
     * genset sebagai pengganti listrik darat, manuver, dan excess.
     *
     * @return array<string, mixed>
     */
    private function wastage(?string $vesselId, Carbon $start, Carbon $end): array
    {
        $row = $this->dailyQuery($start, $end, $vesselId)
            ->selectRaw("SUM(CASE WHEN d.session_type='port' THEN 1 ELSE 0 END) port_days,
                SUM(CASE WHEN d.session_type='sea' THEN 1 ELSE 0 END) sea_days,
                SUM(CASE WHEN d.session_type='port' THEN ".self::DAILY_FUEL." ELSE 0 END) port_fuel,
                SUM(CASE WHEN d.session_type='sea' THEN ".self::DAILY_FUEL." ELSE 0 END) sea_fuel,
                SUM(CASE WHEN d.session_type='port' THEN d.me_mfo + d.me_hsd ELSE 0 END) port_me,
                SUM(CASE WHEN d.session_type='port' THEN d.genset_consum_hsd ELSE 0 END) genset,
                SUM(CASE WHEN d.session_type='port' AND d.genset_consum_hsd > 0 THEN 1 ELSE 0 END) genset_days,
                SUM(COALESCE(d.me_manuev_consum,0)) manoeuvre,
                SUM(CASE WHEN d.duration_manuev > 0 THEN 1 ELSE 0 END) manoeuvre_days,
                SUM(COALESCE(d.excess_ae_hsd,0) + COALESCE(d.excess_ae_mfo,0) + COALESCE(d.excess_mefo,0)) excess,
                SUM(d.selisih) selisih")
            ->first();

        $seaDays = (int) $row->sea_days;
        $seaMeAvg = $seaDays > 0
            ? ((float) $this->dailyQuery($start, $end, $vesselId)->where('d.session_type', 'sea')
                ->sum(DB::raw('d.me_mfo + d.me_hsd'))) / $seaDays : 0.0;
        $idleDays = $seaMeAvg > 0
            ? (int) $this->dailyQuery($start, $end, $vesselId)
                ->where('d.session_type', 'port')->whereRaw('d.me_mfo + d.me_hsd > 0')
                ->whereRaw('d.me_mfo + d.me_hsd < ?', [$seaMeAvg * 0.2])->count()
            : 0;

        $portFuel = (float) $row->port_fuel;

        return [
            'port_days' => (int) $row->port_days,
            'sea_days' => $seaDays,
            'port_fuel_l' => round($portFuel),
            'sea_fuel_l' => round((float) $row->sea_fuel),
            'me_in_port_l' => round((float) $row->port_me),
            'me_in_port_pct' => $portFuel > 0 ? round((float) $row->port_me / $portFuel * 100, 1) : null,
            'idle_port_days' => $idleDays,
            'genset_l' => round((float) $row->genset),
            'genset_days' => (int) $row->genset_days,
            'manoeuvre_l' => round((float) $row->manoeuvre),
            'manoeuvre_days' => (int) $row->manoeuvre_days,
            'excess_l' => round((float) $row->excess),
            'selisih_l' => round((float) $row->selisih),
        ];
    }

    /**
     * Distribusi Pareto: berapa persen fuel yang ditopang 10% hari terburuk.
     *
     * @return array<string, mixed>
     */
    private function pareto(?string $vesselId, Carbon $start, Carbon $end): array
    {
        $base = $this->dailyQuery($start, $end, $vesselId);
        $days = (int) (clone $base)->count();
        $total = (float) (clone $base)->sum(DB::raw(self::DAILY_FUEL));
        if ($days === 0 || $total <= 0) {
            return ['days' => $days, 'total_l' => 0, 'top10_pct' => null, 'worst_days' => []];
        }

        $cut = max(1, (int) ceil($days * 0.1));
        $worst = (clone $base)->selectRaw('d.report_date, d.vessel_id, d.session_type, '.self::DAILY_FUEL.' AS fuel_l')
            ->orderByDesc('fuel_l')->limit($cut)->get();
        $topL = (float) $worst->sum('fuel_l');

        $topDays = (clone $base)->selectRaw('d.report_date, d.vessel_id, d.session_type, '.self::DAILY_FUEL.' AS fuel_l')
            ->orderByDesc('fuel_l')->limit(10)->get()
            ->map(fn ($r) => [
                'date' => substr((string) $r->report_date, 0, 10),
                'vessel_id' => $r->vessel_id,
                'session' => $r->session_type,
                'fuel_l' => round((float) $r->fuel_l),
            ])->values()->all();

        return [
            'days' => $days,
            'total_l' => round($total),
            'top10_days' => $cut,
            'top10_pct' => round($topL / $total * 100, 1),
            'top10_l' => round($topL),
            'label' => 'hari laporan',
            'worst_days' => $topDays,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function routes(?string $vesselId, Carbon $start, Carbon $end): array
    {
        $rows = $this->legQuery($start, $end, $vesselId)
            ->whereRaw(self::VALID_LEG, [now()->toDateTimeString()])
            ->selectRaw('v.departure_port origin, v.destination, COUNT(*) voyages,
                SUM(v.distance_nm) nm, SUM(v.total_mfo + v.total_hsd) fuel,
                SUM(v.at_sea_hours) at_sea,
                SUM(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) cal,
                MIN(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) min_h,
                MAX(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) max_h')
            ->groupBy('v.departure_port', 'v.destination')
            ->orderByDesc('voyages')->limit(50)->get();

        return $rows->map(fn ($r) => $this->shapeRoute((array) $r))->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function vesselRoutes(?string $vesselId, Carbon $start, Carbon $end): array
    {
        $rows = $this->legQuery($start, $end, $vesselId)
            ->whereRaw(self::VALID_LEG, [now()->toDateTimeString()])
            ->selectRaw('v.vessel_id, v.departure_port origin, v.destination, COUNT(*) voyages,
                SUM(v.distance_nm) nm, SUM(v.total_mfo + v.total_hsd) fuel,
                SUM(v.at_sea_hours) at_sea,
                SUM(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) cal,
                MIN(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) min_h,
                MAX(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) max_h')
            ->groupBy('v.vessel_id', 'v.departure_port', 'v.destination')
            ->orderByDesc('voyages')->limit(80)->get();

        return $rows->map(fn ($r) => $this->shapeRoute((array) $r))->all();
    }

    /**
     * @param  array<string, mixed>  $r
     * @return array<string, mixed>
     */
    private function shapeRoute(array $r): array
    {
        $nm = (float) $r['nm'];
        $fuel = (float) $r['fuel'];
        $atSea = (float) $r['at_sea'];
        $cal = (float) $r['cal'];
        $voyages = (int) $r['voyages'];

        return array_filter([
            'vessel_id' => $r['vessel_id'] ?? null,
            'origin' => $r['origin'],
            'destination' => $r['destination'],
            'voyages' => $voyages,
            'total_nm' => round($nm, 1),
            'total_fuel_l' => round($fuel),
            'avg_l_per_nm' => $nm > 0 ? round($fuel / $nm, 2) : null,
            'avg_hours' => round($cal / max(1, $voyages), 1),
            'min_hours' => round((float) $r['min_h'], 1),
            'max_hours' => round((float) $r['max_h'], 1),
            'at_sea_hours' => round($atSea, 1),
            'avg_speed_knots' => $atSea > 0 ? round($nm / $atSea, 1) : null,
        ], fn ($v) => $v !== null);
    }

    /**
     * Trip terbaru di atas. API hanya memberi leg, jadi yang ditampilkan
     * adalah trip hasil pengelompokan leg.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recentTrips(?string $vesselId): array
    {
        $query = DB::table('trips')
            ->whereNotNull('started_at')->whereNotNull('ended_at')
            ->where('ended_at', '<=', now()->toDateTimeString())
            ->orderByDesc('started_at')->orderByDesc('id');        if ($vesselId) {
            $query->where('vessel_id', $vesselId);
        }

        return $query->limit(20)->get()->map(function ($trip) {
            $nm = (float) $trip->total_nm;
            $fuel = (float) $trip->total_mfo + (float) $trip->total_hsd;

            return [
                'id' => $trip->id,
                'vessel_id' => $trip->vessel_id,
                'route_chain' => $trip->route_chain,
                'started_at' => $trip->started_at,
                'ended_at' => $trip->ended_at,
                'leg_count' => $trip->leg_count,
                'total_nm' => $nm,
                'total_fuel_l' => round($fuel),
                'l_per_nm' => $nm > 0 ? round($fuel / $nm, 2) : null,
                'at_sea_hours' => (float) $trip->at_sea_hours ?: null,
                'calendar_hours' => (float) $trip->calendar_hours ?: null,
            ];
        })->all();
    }

    /**
     * Data siap pakai Chart.js. Semua grafik mengambil angka dari himpunan
     * baris yang sama dengan angka headline.
     *
     * @return array<string, array<string, mixed>>
     */
    private function charts(?string $vesselId, Carbon $start, Carbon $end): array
    {
        $monthly = $this->legQuery($start, $end, $vesselId)
            ->whereRaw(self::VALID_LEG, [now()->toDateTimeString()])
            ->selectRaw("DATE_FORMAT(v.arrival_at, '%Y-%m') month, COUNT(*) voyages,
                SUM(v.distance_nm) nm, SUM(v.total_mfo + v.total_hsd) fuel, SUM(v.at_sea_hours) at_sea")
            ->groupBy('month')->orderBy('month')->get()
            ->map(fn ($r) => [
                'month' => $r->month,
                'l_per_nm' => (float) $r->nm > 0 ? round((float) $r->fuel / (float) $r->nm, 2) : null,
                'nm' => round((float) $r->nm, 1),
                'fuel_l' => round((float) $r->fuel),
            ]);

        // Rata-rata per bulan, bukan 400 titik harian: 400 titik membuat
        // garis impenetrable dan menutupi pola musiman.
        $speedFuel = $this->dailyQuery($start, $end, $vesselId)
            ->where('d.session_type', 'sea')->where('d.ship_speed', '>', 0)
            ->selectRaw("DATE_FORMAT(d.report_date, '%Y-%m') month,
                AVG(d.ship_speed) speed, AVG(d.me_mfo + d.me_hsd) fuel_l, COUNT(*) days")
            ->groupBy('month')->orderBy('month')->get();

        $powerBands = $this->legQuery($start, $end, null)
            ->whereRaw(self::VALID_LEG, [now()->toDateTimeString()])
            ->join('vessels as ve', 've.vessel_id', '=', 'v.vessel_id')
            ->whereNotNull('ve.vc_main_power')->where('ve.vc_main_power', '>', 0)
            ->selectRaw("CASE WHEN ve.vc_main_power < 1000 THEN '<1 MW'
                    WHEN ve.vc_main_power < 2000 THEN '1-2 MW'
                    WHEN ve.vc_main_power < 3000 THEN '2-3 MW' ELSE '>3 MW' END band,
                SUM(v.distance_nm) nm, SUM(v.total_mfo + v.total_hsd) fuel")
            ->groupBy('band')->get()
            ->map(fn ($r) => [
                'band' => $r->band,
                'median_l_per_nm' => (float) $r->nm > 0 ? round((float) $r->fuel / (float) $r->nm, 2) : null,
            ])
            ->sortBy(fn ($r) => $r['band']);

        return [
            'monthly' => ['labels' => $monthly->pluck('month')->all(),
                'l_per_nm' => $monthly->pluck('l_per_nm')->all(),
                'fuel_l' => $monthly->pluck('fuel_l')->all()],
            'speed_vs_fuel' => ['labels' => $speedFuel->pluck('month')->all(),
                'speed' => $speedFuel->map(fn ($r) => round((float) $r->speed, 1))->all(),
                'fuel_l' => $speedFuel->map(fn ($r) => round((float) $r->fuel_l))->all()],
            'power_bands' => ['labels' => $powerBands->pluck('band')->all(),
                'median_l_per_nm' => $powerBands->pluck('median_l_per_nm')->all()],
            'fuel_by_purpose' => $this->fuelByPurpose($vesselId, $start, $end),
        ];
    }

    /** @return array<string, array<int, float|int>> */
    private function fuelByPurpose(?string $vesselId, Carbon $start, Carbon $end): array
    {
        // Semua komponen yang membentuk total_mfo + total_hsd harus ikut, kalau
        // tidak grafik tidak pernah bisa cocok dengan angka headline. COALESCE
        // per-field karena satu NULL akan membatalkan seluruh baris.
        $leg = $this->legQuery($start, $end, $vesselId)
            ->whereRaw(self::VALID_LEG, [now()->toDateTimeString()])
            ->selectRaw('
                COALESCE(SUM(COALESCE(v.mfo_at_sea,0) + COALESCE(v.hsd_at_sea,0)
                    + COALESCE(v.ae_mfo_at_sea,0) + COALESCE(v.ae_hsd_at_sea,0)
                    + COALESCE(v.boiler_mfo_at_sea,0) + COALESCE(v.boiler_hsd_at_sea,0)),0) sea,
                COALESCE(SUM(COALESCE(v.mfo_at_manoeuvring,0) + COALESCE(v.hsd_at_manoeuvring,0)
                    + COALESCE(v.ae_mfo_at_manoeuvring,0) + COALESCE(v.ae_hsd_at_manoeuvring,0)
                    + COALESCE(v.boiler_mfo_at_manoeuvring,0) + COALESCE(v.boiler_hsd_at_manoeuvring,0)),0) manoeuvre,
                COALESCE(SUM(COALESCE(v.total_mfo,0) + COALESCE(v.total_hsd,0)),0) total')
            ->first();
        $port = (float) $this->dailyQuery($start, $end, $vesselId)
            ->where('d.session_type', 'port')->sum(DB::raw(self::DAILY_FUEL));

        $sea = (float) $leg->sea;
        $manoeuvre = (float) $leg->manoeuvre;
        $total = (float) $leg->total;
        // Sisanya adalah konsumsi yang tidak terpecah pada laporan noon
        // (mis. HSD harian yang tidak tercatat per leg).
        $unassigned = max(0.0, $total - $sea - $manoeuvre);

        return [
            'labels' => ['Berlayar', 'Manuver', 'Di pelabuhan', 'Tidak terkategori'],
            'values' => [round($sea), round($manoeuvre), round($port), round($unassigned)],
            'note' => 'Total leg '.$total.' L, harian pelabuhan '.$port.' L. Keduanya universes berbeda '
                .'(laporan noon vs laporan harian), jadi tidak dijumlahkan menjadi satu angka.',
        ];
    }

    private function median(array $values): ?float
    {
        $values = array_values(array_filter(array_map('floatval', $values)));
        if ($values === []) {
            return null;
        }
        sort($values);
        $mid = (int) floor(count($values) / 2);

        return count($values) % 2 === 1
            ? round($values[$mid], 2)
            : round(($values[$mid - 1] + $values[$mid]) / 2, 2);
    }
}
