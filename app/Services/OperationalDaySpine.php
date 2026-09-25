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
    public function build(Carbon $start, Carbon $end, ?string $vesselId = null): array
    {
        $days = $this->days($start, $end, $vesselId);
        $legs = $this->legs($start, $end, $vesselId);
        $spine = $this->attach($days, $legs);

        $withLeg = collect($spine)->filter(fn ($d) => $d['leg_id'] !== null);
        $fuel = $this->fuelSum($spine);

        return [
            'rows' => $spine,
            'days_total' => count($spine),
            'days_in_leg' => $withLeg->count(),
            'days_without_leg' => count($spine) - $withLeg->count(),
            'legs_total' => count($legs),
            'legs_with_no_days' => collect($legs)
                ->reject(fn ($l) => $this->hasDays($days, $l))->count(),
            'fuel' => $fuel,
            'vessels' => collect($spine)->pluck('vessel_id')->unique()->count(),
            'recent' => array_slice(array_reverse($spine), 0, 30),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function days(Carbon $start, Carbon $end, ?string $vesselId): array
    {
        $query = DB::table('vessel_consumption_daily')
            ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()]);
        if ($vesselId) {
            $query->where('vessel_id', $vesselId);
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
                    'genses' => 0.0, 'me_manoeuvre' => 0.0,
                    'steam_time' => 0.0, 'steam_dist' => 0.0,
                    'speed' => $row->ship_speed === null ? null : (float) $row->ship_speed,
                    'position' => null, 'manoeuvre_hours' => 0.0,
                    'reefers' => (float) $row->total_rf, 'crane_hours' => (float) $row->crane_duration,
                ];
            }

            $day = &$byDate[$key];
            $day['sessions'][] = $row->session_type;
            $day['mfo'] += $mfo;
            $day['hsd'] += $hsd;
            $day['me'] += (float) $row->me_mfo + (float) $row->me_hsd;
            $day['ae'] += (float) $row->ae_mfo + (float) $row->ae_hsd;
            $day['genses'] += (float) $row->genset_consum_hsd;
            $day['me_manoeuvre'] += (float) $row->me_manuev_consum;
            $day['steam_time'] += (float) $row->steam_time;
            $day['steam_dist'] += (float) ($row->steam_dist ?? 0);
            $day['manoeuvre_hours'] += (float) $row->duration_manuev;
            $day['reefers'] += (float) $row->total_rf;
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
    private function legs(Carbon $start, Carbon $end, ?string $vesselId): array
    {
        $query = DB::table('voyages')
            ->whereNotNull('departure_at')
            ->where('departure_at', '<=', $end->copy()->endOfDay()->toDateTimeString())
            ->where('arrival_at', '>=', $start->copy()->startOfDay()->toDateTimeString())
            ->orderBy('departure_at');
        if ($vesselId) {
            $query->where('vessel_id', $vesselId);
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
            foreach ($byVessel->get($day['vessel_id'], []) as $leg) {
                $from = substr((string) $leg['departure_at'], 0, 10);
                $to = substr((string) $leg['arrival_at'], 0, 10);
                if ($day['date'] >= $from && $day['date'] <= $to) {
                    $day['leg_id'] = $leg['id'];
                    $day['leg_route'] = $leg['route'];
                    $day['leg_pairing'] = $leg['pairing_status'];
                    break;
                }
            }
        }
        unset($day);

        return $days;
    }

    /** @param array<int, array<string, mixed>> $spine */
    private function hasDays(array $days, array $leg): bool
    {
        $from = substr((string) $leg['departure_at'], 0, 10);
        $to = substr((string) $leg['arrival_at'], 0, 10);

        foreach ($days as $day) {
            if ($day['vessel_id'] === $leg['vessel_id'] && $day['date'] >= $from && $day['date'] <= $to) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $spine
     * @return array<string, mixed>
     */
    private function fuelSum(array $spine): array
    {
        $atSea = array_values(array_filter($spine, fn ($d) => $d['state'] === 'di_laut'));
        $inPort = array_values(array_filter($spine, fn ($d) => $d['state'] === 'di_pelabuhan'));
        $sum = fn (array $rows, string $key) => round(array_sum(array_map(fn ($d) => $d[$key], $rows)), 1);

        return [
            'at_sea_l' => $sum($atSea, 'total'),
            'in_port_l' => $sum($inPort, 'total'),
            'at_sea_days' => count($atSea),
            'in_port_days' => count($inPort),
            'mfo_l' => $sum($spine, 'mfo'),
            'hsd_l' => $sum($spine, 'hsd'),
            'genset_l' => $sum($spine, 'genses'),
            'me_manoeuvre_l' => $sum($spine, 'me_manoeuvre'),
            'note' => 'Dihitung dari laporan harian 14 dan 16 satu kali per kapal per hari. Angka voyage di '
                .'tabel lain berasal dari laporan noon 13, jadi keduanya boleh berbeda — perbedaannya '
                .'bukan selisih, melainkan perbedaan sumber pengukuran.',
        ];
    }
}
