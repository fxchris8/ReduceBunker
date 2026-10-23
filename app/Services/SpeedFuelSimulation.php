<?php

namespace App\Services;

/**
 * Simulasi kecepatan: titik normal kapal dari laporannya sendiri, lalu BBM mesin utama mengikuti pangkat tiga kecepatan
 * (rumus baling-baling) dan BBM mesin lain tetap. Hasilnya perkiraan, bukan hasil ukur: di laporan, mesin banyak kapal
 * ditulis pada setelan tetap, jadi kecepatan yang kebetulan tinggi (terbantu arus) tidak menunjukkan BBM bila kapal dipacu.
 */
final class SpeedFuelSimulation
{
    public const MIN_REPORTS = 5;

    /** Lebih jauh dari kecepatan normal ini, perkiraan kurang bisa dipercaya. */
    public const FAR_KNOTS = 3.0;

    /** Laporan berlayar penuh: satu hari layar, supaya BBM per jam tidak tergeser laporan pendek. */
    private const FULL_DAY_HOURS = [20, 25];

    /**
     * @param  array<int, array<string, mixed>>  $rows  baris AtSeaAssessment satu kapal
     * @param  array<string, ?float>  $distances  kunci rute "ASAL|TUJUAN" => jarak per pelayaran (NM)
     */
    public function simulate(array $rows, float $speed, array $distances): array
    {
        $normal = $this->normal($rows);
        $result = ['status' => 'none', 'speed' => $speed, 'steady_reports' => count($this->steady($rows)), 'normal' => null, 'factor' => null,
            'far' => false, 'per_hour' => null, 'per_24h' => null, 'per_nm' => null, 'me_per_nm' => null, 'routes' => []];
        if ($normal === null) {
            return $result;
        }
        $at = $this->at($normal, $speed);
        $base = $this->at($normal, $normal['speed'])['per_hour'];
        $routes = [];
        foreach ($distances as $key => $nm) {
            // 'normal' = jarak yang sama pada kecepatan normal, pembanding selisih jam dan BBM per pelayaran.
            $routes[$key] = $nm === null ? null : ['nm' => $nm, 'hours' => $nm / $speed, 'days' => $nm / $speed / 24]
                + array_map(fn ($perHour) => $perHour * $nm / $speed, $at['per_hour'])
                + ['normal' => ['hours' => $nm / $normal['speed']] + array_map(fn ($perHour) => $perHour * $nm / $normal['speed'], $base)];
        }

        return ['status' => 'ok', 'normal' => $normal, 'far' => abs($speed - $normal['speed']) > self::FAR_KNOTS, 'routes' => $routes]
            + array_intersect_key($at, array_flip(['factor', 'per_hour', 'per_24h', 'per_nm', 'me_per_nm'])) + $result;
    }

    /** BBM pada satu kecepatan dari titik normal: per jam, per 24 jam, per NM, dan per 1.000 NM. */
    public function at(array $normal, float $speed): array
    {
        $factor = ($speed / $normal['speed']) ** 3;
        $mfo = $normal['me_mfo'] * $factor + $normal['other_mfo'];
        $hsd = $normal['me_hsd'] * $factor + $normal['other_hsd'];
        $rate = fn (float $scale) => ['total' => ($mfo + $hsd) * $scale, 'mfo' => $mfo * $scale, 'hsd' => $hsd * $scale];

        return ['speed' => $speed, 'factor' => $factor, 'per_hour' => $rate(1), 'per_24h' => $rate(24), 'per_nm' => $rate(1 / $speed),
            'me_per_nm' => ['mfo' => $normal['me_mfo'] * $factor / $speed, 'hsd' => $normal['me_hsd'] * $factor / $speed],
            'per_1000nm' => ['mfo' => $mfo * 1000 / $speed, 'hsd' => $hsd * 1000 / $speed, 'hours' => 1000 / $speed]];
    }

    /**
     * Titik grafik efek kecepatan: tiap 0,5 knot dalam ±FAR_KNOTS dari normal (tetap di 1–25 knot), ditambah kecepatan normal
     * dan kecepatan yang diketik bila masih di dalam rentang itu.
     */
    public function curve(array $normal, ?float $extra = null): array
    {
        $low = max(1.0, ceil(($normal['speed'] - self::FAR_KNOTS) * 2) / 2);
        $high = min(25.0, floor(($normal['speed'] + self::FAR_KNOTS) * 2) / 2);
        $inside = $extra !== null && $extra >= $low && $extra <= $high ? [round($extra, 2)] : [];
        $speeds = array_unique([...range($low, $high, 0.5), round($normal['speed'], 2), ...$inside], SORT_REGULAR);
        sort($speeds);

        return array_map(fn (float $speed) => $this->at($normal, $speed), $speeds);
    }

    /** Titik normal kapal (L/jam per bagian), atau null bila laporan berlayar penuh yang sah kurang dari MIN_REPORTS. */
    public function normal(array $rows): ?array
    {
        $steady = $this->steady($rows);
        if (count($steady) < self::MIN_REPORTS) {
            return null;
        }
        $sum = fn (string $key) => (float) array_sum(array_column($steady, $key));
        $hours = $sum('hours');

        return ['speed' => $this->median(array_column($steady, 'speed_used')), 'reports' => count($steady),
            'me_mfo' => $sum('fuel_me_mfo') / $hours, 'me_hsd' => $sum('fuel_me_hsd') / $hours,
            'other_mfo' => ($sum('fuel_mfo') - $sum('fuel_me_mfo')) / $hours,
            'other_hsd' => ($sum('fuel_hsd') - $sum('fuel_me_hsd')) / $hours];
    }

    /** Laporan berlayar penuh yang sah: dasar titik normal, juga titik hari nyata di grafik simulasi. */
    public function steady(array $rows): array
    {
        return array_values(array_filter($rows, fn ($row) => $row['in_period'] && $row['fuel_ok'] && ($row['hsd_ok'] ?? true) && empty($row['me_switched']) && $row['hours_ok']
            && $row['distance_ok'] && $row['nm'] > 0 && $row['speed_used'] !== null
            && $row['hours'] >= self::FULL_DAY_HOURS[0] && $row['hours'] <= self::FULL_DAY_HOURS[1]));
    }

    private function median(array $values): float
    {
        sort($values);
        $middle = intdiv(count($values), 2);

        return (float) (count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2);
    }
}
