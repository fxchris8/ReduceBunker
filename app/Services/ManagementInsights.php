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

    private const DAILY_FUEL = '(d.me_mfo + d.ae_mfo + d.boiler_mfo + d.me_hsd + d.ae_hsd + d.boiler_hsd + d.genset_consum_hsd)';

    public function __construct(private VoyageValidity $validity) {}

    /**
     * @param  string|null  $routeKey  "asal|tujuan". Wajib diteruskan supaya
     *                                 ringkasan benar-benar berubah saat filter
     *                                 rute dipilih, bukan hanya tampilannya.
     * @return array<string, mixed>
     */
    public function scope(?string $vesselId, Carbon $start, Carbon $end, ?string $routeKey = null): array
    {
        $route = $this->splitRoute($routeKey);

        return [
            'scope' => $this->scopeLabel($vesselId, $route),
            'period' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'headline' => $this->headline($vesselId, $start, $end, $route),
            'quality' => $this->quality($vesselId, $start, $end, $route),
            'pairing' => $this->pairing($vesselId, $start, $end, $route),
            'remarks' => $this->remarks($vesselId, $start, $end, $route),
            'efficiency' => $this->efficiency($vesselId, $start, $end, $route),
            'wastage' => $this->wastage($vesselId, $start, $end, $route),
            'operations' => $this->operations($vesselId, $start, $end, $route),
            'pareto' => $this->pareto($vesselId, $start, $end, $route),
            'routes' => $this->routes($vesselId, $start, $end, $route),
            'vessel_routes' => $this->vesselRoutes($vesselId, $start, $end, $route),
            'recent_trips' => $this->recentTrips($vesselId, $start, $end, $route),
            'charts' => $this->charts($vesselId, $start, $end, $route),
            'fleet_ranking' => $this->fleetRanking($vesselId, $start, $end, $route),
        ];
    }

    /**
     * @return array{origin: string, destination: string}|null
     */
    private function splitRoute(?string $routeKey): ?array
    {
        if ($routeKey === null || ! str_contains($routeKey, '|')) {
            return null;
        }
        [$origin, $destination] = explode('|', $routeKey, 2);

        return ['origin' => MaritimeNames::port($origin), 'destination' => MaritimeNames::port($destination)];
    }

    /**
     * @param  array{origin: string, destination: string}|null  $route
     * @return array<string, string>
     */
    private function scopeLabel(?string $vesselId, ?array $route): array
    {
        if ($vesselId && $route) {
            return ['type' => 'vessel_route', 'vessel_id' => $vesselId,
                'text' => 'Kapal '.$vesselId.' pada rute '.$route['origin'].' → '.$route['destination']];
        }
        if ($vesselId) {
            return ['type' => 'vessel', 'vessel_id' => $vesselId, 'text' => 'Kapal '.$vesselId];
        }
        if ($route) {
            return ['type' => 'route', 'text' => 'Seluruh armada pada rute '.$route['origin'].' → '.$route['destination']];
        }

        return ['type' => 'fleet', 'text' => 'Seluruh armada'];
    }

    /**
     * @param  array{origin: string, destination: string}|null  $route
     */
    private function legQuery(Carbon $start, Carbon $end, ?string $vesselId, ?array $route = null): Builder
    {
        $query = DB::table('voyages as v')
            ->where('v.arrival_at', '>=', $start->copy()->startOfDay()->toDateTimeString())
            ->where('v.arrival_at', '<=', $end->copy()->endOfDay()->toDateTimeString());

        if ($vesselId) {
            $query->where('v.vessel_id', $vesselId);
        }
        if ($route) {
            $query->where('v.departure_port', $route['origin'])->where('v.destination', $route['destination']);
        }

        return $query;
    }

    private function dailyQuery(Carbon $start, Carbon $end, ?string $vesselId, ?array $route = null): Builder
    {
        $query = DB::table('vessel_consumption_daily as d')
            ->whereBetween('d.report_date', [$start->toDateString(), $end->toDateString()]);

        if ($vesselId) {
            $query->where('d.vessel_id', $vesselId);
        }
        if ($route) {
            $query->whereExists(function ($sub) use ($route) {
                $sub->selectRaw('1')->from('voyages as rv')
                    ->whereColumn('rv.vessel_id', 'd.vessel_id')
                    ->where('rv.departure_port', $route['origin'])
                    ->where('rv.destination', $route['destination'])
                    ->whereNotNull('rv.departure_at')->whereNotNull('rv.arrival_at')
                    ->whereRaw('d.report_date BETWEEN DATE(rv.departure_at) AND DATE(rv.arrival_at)');
            });
        }

        return $query;
    }

    /**
     * Ringkasan status penyatuan leg, memakai kolom pairing_status yang diisi
     * IntervalVoyageMatcher. Status pencocokan bukan verifikasi independen.
     *
     * @return array<string, mixed>
     */
    private function pairing(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $rows = $this->legQuery($start, $end, $vesselId, $route)
            ->get(['pairing_status', 'pairing_note', 'voyage_no', 'voyage_seq', 'voyage_year']);

        $labels = [
            IntervalVoyageMatcher::PAIRED => 'Pasangan berangkat–tiba ditemukan',
            IntervalVoyageMatcher::PAIRED_SUSPICIOUS => 'Perlu ditinjau',
            IntervalVoyageMatcher::NO_DEPARTURE_RECORDED => 'Belum ada laporan keberangkatan',
            IntervalVoyageMatcher::NO_DEPARTURE_YET => 'Keberangkatan berikutnya belum tercatat',
            IntervalVoyageMatcher::ARRIVAL_BEFORE_DEPARTURE => 'Kedatangan lebih awal dari keberangkatan',
            IntervalVoyageMatcher::DUPLICATE_ARRIVAL => 'Lebih dari satu laporan tiba dalam rentang yang sama',
            IntervalVoyageMatcher::UNASSIGNED => 'Belum dipasangkan',
        ];

        $grouped = $rows->groupBy(fn ($r) => $r->pairing_status ?: IntervalVoyageMatcher::UNASSIGNED)
            ->map(fn ($items, $status) => [
                'status' => $status,
                'label' => $labels[$status] ?? $status,
                'count' => $items->count(),
                'note' => $items->firstWhere(fn ($i) => $i->pairing_note)?->pairing_note,
            ])->sortByDesc('count')->values()->all();

        $voyageNumbers = $rows->filter(fn ($r) => $r->voyage_no !== null && trim((string) $r->voyage_no) !== '')
            ->map(fn ($r) => [
                'raw' => $r->voyage_no,
                'seq' => $r->voyage_seq === null ? null : (int) $r->voyage_seq,
                'year' => $r->voyage_year === null ? null : (int) $r->voyage_year,
            ])->unique('raw')->values()->all();

        return [
            'groups' => $grouped,
            'verified' => (int) $rows->where('pairing_status', IntervalVoyageMatcher::PAIRED)->count(),
            'total' => $rows->count(),
            'voyage_numbers' => $voyageNumbers,
            'voyage_number_note' => 'Nomor voyage sumber tidak bisa dibandingkan antar kapal dan dapat mencakup beberapa perjalanan antarpelabuhan. '
                .'Format yang dikenali dinormalisasi; tahun yang tidak ditulis diasumsikan dari tanggal keberangkatan. '
                .'Format lain disimpan apa adanya, tanpa mengarang urutan.',
        ];
    }

    /**
     * Ringkasan isi kolom REMARKS: Tahapan labuh, koreksi ROB manual, dan
     * suhu bantalan mesin. Kolom ini ditulis manusia dengan format berbeda
     * tiap kali, jadi hanya isi yang maknanya pasti yang ditafsirkan.
     *
     * @return array<string, mixed>
     */
    private function remarks(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $parser = app(RemarksParser::class);
        $legs = $this->legQuery($start, $end, $vesselId, $route)
            ->where(fn ($q) => $q->whereNotNull('remarks')->orWhereNotNull('remarks_duration'))
            ->orderBy('arrival_at')->get(['vessel_id', 'departure_port', 'destination', 'arrival_at',
                'remarks', 'remarks_duration']);

        $phaseCounts = [];
        $unknown = [];
        $robRevisions = [];
        $bearings = [];
        $oilTopups = 0.0;
        $withEvents = 0;

        foreach ($legs as $leg) {
            $parsed = $parser->parse(
                $leg->remarks,
                $leg->remarks_duration,
                $leg->arrival_at ? Carbon::parse($leg->arrival_at) : null
            );
            if ($parsed['events'] !== []) {
                $withEvents++;
            }
            foreach ($parsed['phases'] as $phase => $data) {
                $phaseCounts[$phase] = ['label' => $data['label'], 'count' => ($phaseCounts[$phase]['count'] ?? 0) + $data['count']];
            }
            foreach ($parsed['unknown_codes'] as $item) {
                $unknown[$item['code']] = ($unknown[$item['code']] ?? 0) + $item['count'];
            }
            foreach ($parsed['rob_revisions'] as $revision) {
                $robRevisions[] = ['vessel_id' => $leg->vessel_id,
                    'route' => $leg->departure_port.' → '.$leg->destination] + $revision;
            }
            if ($parsed['bearing_temperatures'] !== []) {
                $bearings[] = [
                    'vessel_id' => $leg->vessel_id,
                    'route' => $leg->departure_port.' → '.$leg->destination,
                    'arrival_at' => $leg->arrival_at,
                    'values' => $parsed['bearing_temperatures'],
                    'max' => max($parsed['bearing_temperatures']),
                ];
            }
            $oilTopups += $parsed['oil_topups_l'];
        }

        uasort($phaseCounts, fn ($a, $b) => $b['count'] <=> $a['count']);
        uasort($unknown, fn ($a, $b) => $b <=> $a);

        return [
            'legs_with_remarks' => $legs->count(),
            'legs_with_events' => $withEvents,
            'phases' => $phaseCounts,
            'unknown_codes' => array_map(fn ($code, $n) => ['code' => $code, 'count' => $n],
                array_keys($unknown), array_values($unknown)),
            'rob_revisions' => $robRevisions,
            'bearing_temperatures' => $bearings,
            'oil_topups_l' => round($oilTopups, 1),
            'note' => 'Singkatan ini belum dikenali, bukan berarti catatan kru salah. '
                .'Tanyakan artinya kepada kru atau mentor; catatan lengkap tetap bisa dibaca pada laporan sumber.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function headline(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $speedHours = $this->validity->speedHoursSql('v');
        $row = $this->legQuery($start, $end, $vesselId, $route)
            ->whereRaw($this->validity->sql('v'), $this->validity->bindings())
            ->selectRaw("COUNT(*) legs,
                COALESCE(SUM(v.distance_nm),0) nm,
                COALESCE(SUM(v.total_mfo + v.total_hsd),0) fuel,
                COALESCE(SUM({$speedHours}),0) speed_hours,
                SUM(CASE WHEN COALESCE(v.at_sea_hours,0) > 0 AND {$speedHours} = v.at_sea_hours THEN 0 ELSE 1 END) speed_fallback,
                COALESCE(SUM(COALESCE(v.mfo_at_manoeuvring,0) + COALESCE(v.hsd_at_manoeuvring,0)),0) manoeuvre,
                COALESCE(SUM(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0),0) cal,
                COUNT(DISTINCT v.trip_id) trips")
            ->first();

        $nm = (float) $row->nm;
        $fuel = (float) $row->fuel;
        $atSea = (float) $row->speed_hours;
        $cal = (float) $row->cal;
        $manoeuvre = (float) $row->manoeuvre;
        $speedFallback = (int) $row->speed_fallback;

        return [
            'legs' => (int) $row->legs,
            'trips' => (int) $row->trips,
            'total_nm' => round($nm, 1),
            'avg_distance_nm' => $row->legs > 0 ? round($nm / $row->legs, 2) : null,
            'total_fuel_l' => round($fuel),
            'avg_l_per_nm' => $nm > 0 ? round($fuel / $nm, 2) : null,
            'avg_speed_knots' => $atSea > 0 ? round($nm / $atSea, 1) : null,
            'at_sea_hours' => round($atSea, 1),
            'speed_basis' => $speedFallback === 0 ? 'jam_berlayar' : 'campuran_kalender',
            'speed_fallback_legs' => $speedFallback,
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
    private function quality(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $rows = $this->legQuery($start, $end, $vesselId, $route)->get();
        $reasons = collect($this->validity->reasons($rows))->keyBy('code');

        $total = $rows->count();
        $excluded = (int) $reasons->sum('count');
        $used = max(0, $total - $excluded);

        return [
            'total' => $total,
            'used' => $used,
            'excluded' => $excluded,
            'used_pct' => $total > 0 ? round($used / $total * 100, 1) : null,
            'reasons' => $reasons->values()->all(),
            'sources' => $rows->groupBy('source')->map->count()->all(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function efficiency(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $rows = $this->legQuery($start, $end, $vesselId, $route)
            ->whereRaw($this->validity->sql('v'), $this->validity->bindings())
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
                // Legacy key retained; 1000 converts assumed kW to MW, not L/(NM*kW).
                'l_per_nm_per_kw' => $kw !== null && (float) $kw > 0 ? round($rate * 1000 / (float) $kw, 2) : null,
                'normalized' => $kw !== null && (float) $kw > 0,
            ];
        }

        usort($out, fn ($a, $b) => $a['l_per_nm'] <=> $b['l_per_nm']);
        $median = $vesselId === null ? $this->median(array_column(array_filter($out, fn ($r) => $r['normalized'] && $r['l_per_nm_per_kw'] !== null), 'l_per_nm_per_kw')) : null;
        foreach ($out as &$row) {
            $row['vs_fleet_pct'] = $median && $row['l_per_nm_per_kw'] !== null
                ? round(($row['l_per_nm_per_kw'] / $median - 1) * 100, 1) : null;
        }
        unset($row);

        return $out;
    }

    /** @return array<string, mixed> */
    private function fleetRanking(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $rows = $this->efficiency($vesselId, $start, $end, $route);
        $withDelta = collect($rows)->filter(fn ($r) => $r['vs_fleet_pct'] !== null);

        return [
            'median_l_per_nm_per_kw' => $this->median(array_column(array_filter($rows, fn ($r) => $r['normalized']), 'l_per_nm_per_kw')),
            'worst' => $withDelta->sortByDesc('vs_fleet_pct')->take(5)->values()->all(),
            'best' => $withDelta->sortBy('vs_fleet_pct')->take(5)->values()->all(),
            'missing_power' => collect($rows)->filter(fn ($r) => ! $r['normalized'])->pluck('vessel_id')->values()->all(),
        ];
    }

    /**
     * Pemakaian yang dilaporkan, bukan volume yang terbukti bisa dihemat.
     *
     * @return array<string, mixed>
     */
    private function wastage(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $row = $this->dailyQuery($start, $end, $vesselId, $route)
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
        $portFuel = (float) $row->port_fuel;

        return [
            'port_days' => (int) $row->port_days,
            'sea_days' => $seaDays,
            'port_fuel_l' => round($portFuel),
            'sea_fuel_l' => round((float) $row->sea_fuel),
            'me_in_port_l' => round((float) $row->port_me),
            'me_in_port_pct' => $portFuel > 0 ? round((float) $row->port_me / $portFuel * 100, 1) : null,
            'idle_port_days' => null,
            'genset_l' => round((float) $row->genset),
            'genset_days' => (int) $row->genset_days,
            'manoeuvre_l' => round((float) $row->manoeuvre),
            'manoeuvre_days' => (int) $row->manoeuvre_days,
            'excess_l' => round((float) $row->excess),
            'selisih_l' => round((float) $row->selisih),
        ];
    }

    /**
     * Ukuran operasi yang tidak tertangkap L/NM: ton-mile, beban mesin, dan
     * konsumsi yang terkait kargo.
     *
     * TOTAL WBT belum terdefinisi sebagai muatan ton sehingga ton-mile ditahan.
     *
     * @return array<string, mixed>
     */
    private function operations(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $leg = $this->legQuery($start, $end, $vesselId, $route)
            ->whereRaw($this->validity->sql('v'), $this->validity->bindings())
            ->selectRaw('COUNT(*) legs,
                COALESCE(SUM(v.distance_nm),0) nm,
                COALESCE(SUM(v.total_mfo + v.total_hsd),0) fuel,
                SUM(CASE WHEN COALESCE(v.total_wbt,0) > 0 THEN 1 ELSE 0 END) wbt_rows')
            ->first();

        $sea = $this->dailyQuery($start, $end, $vesselId, $route)->where('d.session_type', 'sea');
        $seaRows = (int) (clone $sea)->count();
        $engineKw = (float) (clone $sea)->whereNotNull('d.daya_me_kw')->where('d.daya_me_kw', '>', 0)
            ->avg('d.daya_me_kw');
        $rpm = (float) (clone $sea)->whereNotNull('d.me_rpm')->where('d.me_rpm', '>', 0)->avg('d.me_rpm');
        $reefer = $this->dailyQuery($start, $end, $vesselId, $route)
            ->selectRaw('COUNT(*) rows_with_rf,
                COALESCE(SUM(d.l_ae_rf),0) reported_rf,
                COALESCE(SUM(d.l_ae_rf_h),0) reported_rf_h,
                COALESCE(SUM(COALESCE(d.total_rf,0)),0) rf_units,
                COALESCE(SUM(COALESCE(d.ae_hsd,0)),0) ae_hsd')->first();
        $crane = $this->dailyQuery($start, $end, $vesselId, $route)
            ->selectRaw('COALESCE(SUM(COALESCE(d.crane_duration,0)),0) crane_hours,
                COALESCE(SUM(COALESCE(d.jml_crane,0)),0) crane_ops, COUNT(*) days')->first();

        $ratedPower = 0.0;
        if ($vesselId) {
            $ratedPower = (float) (DB::table('vessels')->where('vessel_id', $vesselId)->value('vc_main_power') ?? 0);
        }

        return [
            'ton_mile' => [
                'value' => null,
                'litres_per_ton_mile' => null,
                'fuel_for_ton_mile_l' => null,
                'voyages_with_tonnage' => 0,
                'reported_wbt_rows' => (int) $leg->wbt_rows,
                'voyages_total' => (int) $leg->legs,
                'note' => 'Tidak dihitung: TOTAL WBT pada Arrival belum dikonfirmasi sebagai muatan dalam ton. '
                    .'Angka sumber tetap tersedia, tetapi tidak digunakan untuk mengarang ton-mile kargo.',
            ],
            'engine_load' => [
                'mean_output_kw' => $engineKw > 0 ? round($engineKw, 0) : null,
                'rated_power_kw' => $ratedPower > 0 ? round($ratedPower, 0) : null,
                'load_pct' => ($engineKw > 0 && $ratedPower > 0) ? round($engineKw / $ratedPower * 100, 1) : null,
                'mean_rpm' => $rpm > 0 ? round($rpm, 0) : null,
                'sea_days' => $seaRows,
                'note' => 'Rasio aritmetis daya ME harian terhadap daya master, dengan asumsi keduanya dalam kW '
                    .'dan daya harian merupakan keluaran aktual. Definisi/unit perlu dikonfirmasi; '
                    .'rasio ini tidak membuktikan pembakaran buruk atau beban mesin terukur.',
            ],
            'cargo' => [
                // These two source fields may have different units. Do not add
                // them or label negative corrections as physical consumption.
                'reefer_fuel_l' => null,
                'reported_l_ae_rf' => round((float) $reefer->reported_rf, 2),
                'reported_l_ae_rf_h' => round((float) $reefer->reported_rf_h, 2),
                'reefer_units' => round((float) $reefer->rf_units, 0),
                'ae_hsd_l' => round((float) $reefer->ae_hsd),
                'reefer_share_pct' => null,
                'per_reefer_l' => null,
                'crane_hours' => round((float) $crane->crane_hours, 1),
                'crane_ops' => round((float) $crane->crane_ops, 0),
                'crane_hours_per_day' => (int) $crane->days > 0
                    ? round((float) $crane->crane_hours / (int) $crane->days, 2) : null,
                'note' => 'Persen BBM reefer belum dihitung. Arti, satuan, dan tanda pada l_ae_rf serta l_ae_rf_h '
                    .'belum dipastikan. Nilai negatif bisa berupa selisih atau koreksi; bukan konsumsi fisik negatif. '
                    .'Jumlah total_rf adalah akumulasi isian laporan, bukan jumlah kontainer unik.',
            ],
        ];
    }

    /**
     * Distribusi Pareto: berapa persen fuel yang ditopang 10% hari terburuk.
     *
     * @return array<string, mixed>
     */
    private function pareto(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $base = $this->dailyQuery($start, $end, $vesselId, $route);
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
    private function routes(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $speedHours = $this->validity->speedHoursSql('v');
        $rows = $this->legQuery($start, $end, $vesselId, $route)
            ->whereRaw($this->validity->sql('v'), $this->validity->bindings())
            ->selectRaw("v.departure_port origin, v.destination, COUNT(*) voyages,
                SUM(v.distance_nm) nm, SUM(v.total_mfo + v.total_hsd) fuel,
                SUM({$speedHours}) at_sea,
                SUM(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) cal,
                MIN(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) min_h,
                MAX(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) max_h")
            ->groupBy('v.departure_port', 'v.destination')
            ->orderByDesc('voyages')->limit(50)->get();

        return $rows->map(fn ($r) => $this->shapeRoute((array) $r))->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function vesselRoutes(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $speedHours = $this->validity->speedHoursSql('v');
        $rows = $this->legQuery($start, $end, $vesselId, $route)
            ->whereRaw($this->validity->sql('v'), $this->validity->bindings())
            ->selectRaw("v.vessel_id, v.departure_port origin, v.destination, COUNT(*) voyages,
                SUM(v.distance_nm) nm, SUM(v.total_mfo + v.total_hsd) fuel,
                SUM({$speedHours}) at_sea,
                SUM(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) cal,
                MIN(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) min_h,
                MAX(TIMESTAMPDIFF(SECOND, v.departure_at, v.arrival_at)/3600.0) max_h")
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
    private function recentTrips(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $trips = DB::table('trips')
            ->whereNotNull('started_at')->whereNotNull('ended_at')
            ->where('started_at', '<=', $end->copy()->endOfDay()->toDateTimeString())
            ->where('ended_at', '>=', $start->copy()->startOfDay()->toDateTimeString())
            ->where('ended_at', '<=', now()->toDateTimeString())
            ->when($vesselId, fn ($query) => $query->where('vessel_id', $vesselId))
            ->orderByDesc('started_at')->orderByDesc('id')->limit(100)->get();
        if ($trips->isEmpty()) {
            return [];
        }

        $legs = $this->legQuery($start, $end, $vesselId, $route)
            ->whereIn('v.trip_id', $trips->pluck('id'))
            ->whereRaw($this->validity->sql('v'), $this->validity->bindings())
            ->orderBy('v.departure_at')->get()->groupBy('trip_id');

        return $trips->map(function ($trip) use ($legs) {
            $tripLegs = $legs->get($trip->id, collect());
            if ($tripLegs->isEmpty()) {
                return null;
            }
            $nm = (float) $tripLegs->sum('distance_nm');
            $fuel = (float) $tripLegs->sum(fn ($leg) => (float) $leg->total_mfo + (float) $leg->total_hsd);
            $speedHours = (float) $tripLegs->sum(fn ($leg) => $this->validity->speedHours($leg) ?? 0);
            $calendarHours = (float) $tripLegs->sum(function ($leg) {
                return max(0, (strtotime($leg->arrival_at) - strtotime($leg->departure_at)) / 3600);
            });

            return [
                'id' => $trip->id,
                'vessel_id' => $trip->vessel_id,
                'route_chain' => $tripLegs->map(fn ($leg) => $leg->departure_port.' → '.$leg->destination)->implode(', '),
                'started_at' => $tripLegs->min('departure_at'),
                'ended_at' => $tripLegs->max('arrival_at'),
                'leg_count' => $tripLegs->count(),
                'total_nm' => $nm,
                'total_fuel_l' => round($fuel),
                'l_per_nm' => $nm > 0 ? round($fuel / $nm, 2) : null,
                'at_sea_hours' => $speedHours > 0 ? $speedHours : null,
                'calendar_hours' => $calendarHours > 0 ? $calendarHours : null,
            ];
        })->filter()->take(20)->values()->all();
    }

    /**
     * Data siap pakai Chart.js. Semua grafik mengambil angka dari himpunan
     * baris yang sama dengan angka headline.
     *
     * @return array<string, array<string, mixed>>
     */
    private function charts(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        $monthly = $this->legQuery($start, $end, $vesselId, $route)
            ->whereRaw($this->validity->sql('v'), $this->validity->bindings())
            ->selectRaw("DATE_FORMAT(v.arrival_at, '%Y-%m') month, COUNT(*) voyages,
                SUM(v.distance_nm) nm, SUM(v.total_mfo + v.total_hsd) fuel")
            ->groupBy('month')->orderBy('month')->get()
            ->map(fn ($r) => [
                'month' => $r->month,
                'l_per_nm' => (float) $r->nm > 0 ? round((float) $r->fuel / (float) $r->nm, 2) : null,
                'nm' => round((float) $r->nm, 1),
                'fuel_l' => round((float) $r->fuel),
            ]);

        // Rata-rata per bulan, bukan 400 titik harian: 400 titik membuat
        // garis impenetrable dan menutupi pola musiman.
        $speedFuel = $this->dailyQuery($start, $end, $vesselId, $route)
            ->where('d.session_type', 'sea')->where('d.ship_speed', '>', 0)
            ->selectRaw("DATE_FORMAT(d.report_date, '%Y-%m') month,
                AVG(d.ship_speed) speed, AVG(d.me_mfo + d.me_hsd) fuel_l, COUNT(*) days")
            ->groupBy('month')->orderBy('month')->get();

        $powerBands = $this->legQuery($start, $end, $vesselId, $route)
            ->whereRaw($this->validity->sql('v'), $this->validity->bindings())
            ->join('vessels as ve', 've.vessel_id', '=', 'v.vessel_id')
            ->whereNotNull('ve.vc_main_power')->where('ve.vc_main_power', '>', 0)
            ->selectRaw("CASE WHEN ve.vc_main_power < 1000 THEN '<1 MW'
                    WHEN ve.vc_main_power < 2000 THEN '1-2 MW'
                    WHEN ve.vc_main_power < 3000 THEN '2-3 MW' ELSE '>3 MW' END band,
                SUM(v.distance_nm) nm, SUM(v.total_mfo + v.total_hsd) fuel")
            ->groupBy('band')->get()
            ->map(fn ($r) => [
                'band' => $r->band,
                'l_per_nm' => (float) $r->nm > 0 ? round((float) $r->fuel / (float) $r->nm, 2) : null,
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
                'l_per_nm' => $powerBands->pluck('l_per_nm')->all()],
            'fuel_by_purpose' => $this->fuelByPurpose($vesselId, $start, $end, $route),
        ];
    }

    /** @return array<string, array<int, float|int>> */
    private function fuelByPurpose(?string $vesselId, Carbon $start, Carbon $end, ?array $route = null): array
    {
        // Semua komponen yang membentuk total_mfo + total_hsd harus ikut, kalau
        // tidak grafik tidak pernah bisa cocok dengan angka headline. COALESCE
        // per-field karena satu NULL akan membatalkan seluruh baris.
        $leg = $this->legQuery($start, $end, $vesselId, $route)
            ->whereRaw($this->validity->sql('v'), $this->validity->bindings())
            ->selectRaw('
                COALESCE(SUM(COALESCE(v.mfo_at_sea,0) + COALESCE(v.hsd_at_sea,0)
                    + COALESCE(v.ae_mfo_at_sea,0) + COALESCE(v.ae_hsd_at_sea,0)
                    + COALESCE(v.boiler_mfo_at_sea,0) + COALESCE(v.boiler_hsd_at_sea,0)),0) sea,
                COALESCE(SUM(COALESCE(v.mfo_at_manoeuvring,0) + COALESCE(v.hsd_at_manoeuvring,0)
                    + COALESCE(v.ae_mfo_at_manoeuvring,0) + COALESCE(v.ae_hsd_at_manoeuvring,0)
                    + COALESCE(v.boiler_mfo_at_manoeuvring,0) + COALESCE(v.boiler_hsd_at_manoeuvring,0)),0) manoeuvre,
                COALESCE(SUM(COALESCE(v.total_mfo,0) + COALESCE(v.total_hsd,0)),0) total')
            ->first();
        $port = (float) $this->dailyQuery($start, $end, $vesselId, $route)
            ->where('d.session_type', 'port')->sum(DB::raw(self::DAILY_FUEL));

        $sea = (float) $leg->sea;
        $manoeuvre = (float) $leg->manoeuvre;
        $total = (float) $leg->total;
        // Sisanya adalah konsumsi yang tidak terpecah pada laporan noon
        // (mis. HSD harian yang tidak tercatat per leg).
        $unassigned = max(0.0, $total - $sea - $manoeuvre);

        return [
            'labels' => ['Perjalanan · berlayar', 'Perjalanan · manuver', 'Perjalanan · belum terbagi', 'Harian · pelabuhan'],
            'values' => [round($sea), round($manoeuvre), round($unassigned), round($port)],
            'note' => 'Noon: total perjalanan antarpelabuhan '.$total.' L. Harian: total pelabuhan '.$port.' L. '
                .'Keduanya berasal dari sumber berbeda, jadi tidak dijumlahkan menjadi satu angka.',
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
