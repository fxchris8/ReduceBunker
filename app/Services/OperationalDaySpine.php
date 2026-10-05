<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sumbu hari operasional: untuk setiap kapal dan setiap hari, satu baris yang
 * menjawab tiga pertanyaan sekaligus — kapal sedang di laut atau berlabuh,
 * Consumption hari itu berapa, dan hari itu milik voyage mana.
 *
 * Previously laporan harian dan laporan noon adalah dua himpunan data yang
 * terpisah. Semua insight harus memilih salah satu, sehingga "total konsumsi
 * kapal" bisa berarti dua angka berbeda tergantung dokumen mana yang dipakai.
 * Di sini keduanya bertemu pada satu baris per kapal-hari, dan setiap baris
 * menyebut asal-usul angkanya.
 *
 * Urutannya penting: harian diproses lebih dulu, lalu setiap hari diberi tahu
 * voyage mana yang memuatnya, sehingga jadwal yang tidak lengkap tetap terlihat
 * sebagai hari tanpa voyage dan bukan ikut terhitung ke voyage mana pun.
 */
class OperationalDaySpine
{
    /**
     * @return array<string, mixed>
     */
    public function build(Carbon $start, Carbon $end, ?string $vesselId = null, ?string $routeKey = null): array
    {
        $route = $this->splitRoute($routeKey);
        $days = $this->days($start, $end, $vesselId, $route);
        $legs = $this->legs($start, $end, $vesselId, $route);
        $spine = $this->attach($days, $legs);

        $withLeg = collect($spine)->filter(fn ($d) => $d['leg_id'] !== null);
        $ambiguous = collect($spine)->where('leg_assignment', 'ambiguous_day_boundary')->count();
        $coveredLegs = [];
        foreach ($spine as $day) {
            foreach ($day['leg_candidates'] as $candidate) {
                $coveredLegs[$candidate['id']] = true;
            }
        }
        $fuel = $this->fuelSum($spine);

        return [
            'rows' => $spine,
            'days_total' => count($spine),
            'days_in_leg' => $withLeg->count(),
            'days_without_leg' => count($spine) - $withLeg->count() - $ambiguous,
            'days_ambiguous' => $ambiguous,
            'legs_total' => count($legs),
            'legs_with_no_days' => count($legs) - count($coveredLegs),
            'fuel' => $fuel,
            'vessels' => collect($spine)->pluck('vessel_id')->unique()->count(),
            'recent' => array_slice(array_reverse($spine), 0, 30),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    /**
     * @return array{origin: string, destination: string}|null
     */
    private function splitRoute(?string $routeKey): ?array
    {
        if ($routeKey === null || ! str_contains($routeKey, '|')) {
            return null;
        }
        [$origin, $destination] = explode('|', $routeKey, 2);

        return ['origin' => $origin, 'destination' => $destination];
    }

    private function days(Carbon $start, Carbon $end, ?string $vesselId, ?array $route = null): array
    {
        $query = DB::table('vessel_consumption_daily as d')
            ->select(['d.vessel_id', 'd.report_date', 'd.session_type', 'd.me_mfo', 'd.me_hsd',
                'd.ae_mfo', 'd.ae_hsd', 'd.boiler_mfo', 'd.boiler_hsd', 'd.genset_consum_hsd',
                'd.ship_speed', 'd.position', 'd.steam_time', 'd.steam_dist', 'd.duration_manuev',
                'd.me_manuev_consum', 'd.total_rf', 'd.crane_duration'])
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

        $byDate = [];
        foreach ($query->orderBy('report_date')->get() as $row) {
            $key = $row->vessel_id.'|'.substr((string) $row->report_date, 0, 10);
            $mfo = (float) $row->me_mfo + (float) $row->ae_mfo + (float) $row->boiler_mfo;
            $hsd = (float) $row->me_hsd + (float) $row->ae_hsd + (float) $row->boiler_hsd
                + (float) $row->genset_consum_hsd;

            if (! isset($byDate[$key])) {
                $byDate[$key] = [
                    'vessel_id' => $row->vessel_id,
                    'date' => substr((string) $row->report_date, 0, 10),
                    'sessions' => [], 'mfo' => 0.0, 'hsd' => 0.0, 'me' => 0.0, 'ae' => 0.0,
                    'sea_fuel_l' => 0.0, 'port_fuel_l' => 0.0,
                    'genses' => 0.0, 'me_manoeuvre' => 0.0,
                    'steam_time' => 0.0, 'steam_dist' => 0.0,
                    'speed' => $row->ship_speed === null ? null : (float) $row->ship_speed,
                    'position' => null, 'manoeuvre_hours' => 0.0,
                    'reefers' => 0.0, 'crane_hours' => 0.0,
                ];
            }

            $day = &$byDate[$key];
            $day['sessions'][] = $row->session_type;
            $day['mfo'] += $mfo;
            $day['hsd'] += $hsd;
            $day[$row->session_type === 'sea' ? 'sea_fuel_l' : 'port_fuel_l'] += $mfo + $hsd;
            $day['me'] += (float) $row->me_mfo + (float) $row->me_hsd;
            $day['ae'] += (float) $row->ae_mfo + (float) $row->ae_hsd;
            $day['genses'] += (float) $row->genset_consum_hsd;
            $day['me_manoeuvre'] += (float) $row->me_manuev_consum;
            $day['steam_time'] += (float) $row->steam_time;
            $day['steam_dist'] += (float) ($row->steam_dist ?? 0);
            $day['manoeuvre_hours'] += (float) $row->duration_manuev;
            // Snapshot count: highest reported RF, not a sum of the same units twice.
            $day['reefers'] = max($day['reefers'], (float) $row->total_rf);
            $day['crane_hours'] += (float) $row->crane_duration;
            if ($day['position'] === null && $row->position !== null && $row->position !== '') {
                $day['position'] = $row->position;
            }
            if ($day['speed'] === null && $row->ship_speed !== null) {
                $day['speed'] = (float) $row->ship_speed;
            }
            unset($day);
        }

        $out = array_values($byDate);
        foreach ($out as &$day) {
            $day['total'] = $day['mfo'] + $day['hsd'];
            $day['state'] = $this->state($day);
            $day['l_per_nm'] = $day['steam_dist'] > 0 ? round($day['total'] / $day['steam_dist'], 2) : null;
            $day['sessions'] = array_values(array_unique($day['sessions']));
        }
        unset($day);

        usort($out, fn ($a, $b) => [$a['vessel_id'], $a['date']] <=> [$b['vessel_id'], $b['date']]);

        return $out;
    }

    /** @return array<string, mixed> */
    private function state(array $day): string
    {
        $atSea = in_array('sea', $day['sessions'], true);
        $inPort = in_array('port', $day['sessions'], true);

        return match (true) {
            $atSea && $inPort => 'campuran',
            $atSea => 'di_laut',
            $inPort => 'di_pelabuhan',
            default => 'tidak_klasifikasi',
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function legs(Carbon $start, Carbon $end, ?string $vesselId, ?array $route = null): array
    {
        $query = DB::table('voyages as v')
            ->select(['v.id', 'v.vessel_id', 'v.departure_port', 'v.destination',
                'v.departure_at', 'v.arrival_at', 'v.pairing_status'])
            ->whereNotNull('v.departure_at')
            ->where('v.departure_at', '<=', $end->copy()->endOfDay()->toDateTimeString())
            ->where('v.arrival_at', '>=', $start->copy()->startOfDay()->toDateTimeString())
            ->orderBy('v.departure_at')->orderBy('v.id');
        if ($vesselId) {
            $query->where('v.vessel_id', $vesselId);
        }
        if ($route) {
            $query->where('v.departure_port', $route['origin'])->where('v.destination', $route['destination']);
        }

        return $query->get()->map(fn ($l) => [
            'id' => $l->id, 'vessel_id' => $l->vessel_id,
            'route' => $l->departure_port.' → '.$l->destination,
            'departure_at' => $l->departure_at, 'arrival_at' => $l->arrival_at,
            'pairing_status' => $l->pairing_status,
        ])->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $days
     * @param  array<int, array<string, mixed>>  $legs
     * @return array<int, array<string, mixed>>
     */
    private function attach(array $days, array $legs): array
    {
        $byVessel = collect($legs)->groupBy('vessel_id');

        foreach ($days as &$day) {
            $day['leg_id'] = null;
            $day['leg_route'] = null;
            $day['leg_pairing'] = null;
            $day['leg_candidates'] = [];
            foreach ($byVessel->get($day['vessel_id'], []) as $leg) {
                $from = substr((string) $leg['departure_at'], 0, 10);
                $to = substr((string) $leg['arrival_at'], 0, 10);
                if ($day['date'] >= $from && $day['date'] <= $to) {
                    $day['leg_candidates'][] = $leg;
                }
            }
            $count = count($day['leg_candidates']);
            $day['leg_assignment'] = $count > 1 ? 'ambiguous_day_boundary' : ($count === 1 ? 'candidate' : 'none');
            if ($count === 1) {
                $leg = $day['leg_candidates'][0];
                $day['leg_id'] = $leg['id'];
                $day['leg_route'] = $leg['route'];
                $day['leg_pairing'] = $leg['pairing_status'];
            }
        }
        unset($day);

        return $days;
    }

    /**
     * @param  array<int, array<string, mixed>>  $spine
     * @return array<string, mixed>
     */
    private function fuelSum(array $spine): array
    {
        $atSea = array_values(array_filter($spine, fn ($d) => in_array('sea', $d['sessions'], true)));
        $inPort = array_values(array_filter($spine, fn ($d) => in_array('port', $d['sessions'], true)));
        $sum = fn (array $rows, string $key) => round(array_sum(array_map(fn ($d) => $d[$key], $rows)), 1);

        return [
            'at_sea_l' => $sum($spine, 'sea_fuel_l'),
            'in_port_l' => $sum($spine, 'port_fuel_l'),
            'at_sea_days' => count($atSea),
            'in_port_days' => count($inPort),
            'mfo_l' => $sum($spine, 'mfo'),
            'hsd_l' => $sum($spine, 'hsd'),
            'genset_l' => $sum($spine, 'genses'),
            'me_manoeuvre_l' => $sum($spine, 'me_manoeuvre'),
            'note' => 'Konsumsi harian 14 dan 16 dihitung satu kali per sesi; hari campuran tetap memuat kedua sesi. '
                .'Jumlah hari laut dan pelabuhan dapat beririsan. Total RF menggunakan nilai tertinggi yang dilaporkan hari itu, bukan penjumlahan snapshot. '
                .'Tanggal yang mencakup beberapa perjalanan belum dialokasikan ke satu perjalanan. '
                .'Angka Arrival di tabel lain adalah sumber/periode pengukuran berbeda dan tidak ditambahkan ke total harian.',
        ];
    }
}
