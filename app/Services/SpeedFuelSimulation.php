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

    /** @param  array<int, array<string, mixed>>  $rows  baris AtSeaAssessment satu kapal */
    public function simulate(array $rows, float $speed): array
    {
        $normal = $this->normal($rows);
        $result = ['status' => 'none', 'speed' => $speed, 'steady_reports' => count($this->steady($rows)), 'normal' => null, 'factor' => null,
            'far' => false, 'per_hour' => null, 'per_24h' => null, 'per_nm' => null, 'me_per_nm' => null];
        if ($normal === null) {
            return $result;
        }
        $at = $this->at($normal, $speed);

        return ['status' => 'ok', 'normal' => $normal, 'far' => abs($speed - $normal['speed']) > self::FAR_KNOTS]
            + array_intersect_key($at, array_flip(['factor', 'per_hour', 'per_24h', 'per_nm', 'me_per_nm'])) + $result;
    }

    /**
     * Satu pelayaran rute pada satu kecepatan. Pada kecepatan normal lama dan BBM-nya = nilai tengah pelayaran lengkap rute itu (seperti di
     * tabel rute), karena pelayaran nyata juga memuat hari berangkat dan tiba yang tidak ada di titik normal. Kecepatan lain: lama
     * dikali normal ÷ kecepatan, dan BBM ditambah selisih rumus (BBM per jam × lama) dari kecepatan normal, tidak sampai di bawah nol.
     *
     * @param  array  $route  rute VesselPassages: distance_median, hours_median, fuel_mfo_median, fuel_hsd_median
     */
    public function trip(array $normal, array $route, float $speed): array
    {
        // Rute yang lama pelayarannya belum tercatat memakai jarak ÷ kecepatan normal.
        $normalHours = $route['hours_median'] ?? $route['distance_median'] / $normal['speed'];
        $hours = fn (float $at) => $normalHours * $normal['speed'] / $at;
        $formula = fn (float $at) => array_map(fn ($perHour) => $perHour * $hours($at), $this->at($normal, $at)['per_hour']);
        [$now, $base] = [$formula($speed), $formula($normal['speed'])];

        return ['speed' => $speed, 'hours' => $hours($speed),
            'mfo' => max(0.0, $route['fuel_mfo_median'] + $now['mfo'] - $base['mfo']),
            'hsd' => max(0.0, $route['fuel_hsd_median'] + $now['hsd'] - $base['hsd'])];
    }

    /** BBM pada satu kecepatan dari titik normal: per jam, per 24 jam, dan per NM. */
    public function at(array $normal, float $speed): array
    {
        $factor = ($speed / $normal['speed']) ** 3;
        $mfo = $normal['me_mfo'] * $factor + $normal['other_mfo'];
        $hsd = $normal['me_hsd'] * $factor + $normal['other_hsd'];
        $rate = fn (float $scale) => ['total' => ($mfo + $hsd) * $scale, 'mfo' => $mfo * $scale, 'hsd' => $hsd * $scale];

        return ['speed' => $speed, 'factor' => $factor, 'per_hour' => $rate(1), 'per_24h' => $rate(24), 'per_nm' => $rate(1 / $speed),
            'me_per_nm' => ['mfo' => $normal['me_mfo'] * $factor / $speed, 'hsd' => $normal['me_hsd'] * $factor / $speed]];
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

        // Nilai tengah sebagai kecepatan normal; rata-rata hanya untuk dibandingkan di "Cara hitung" (hari lambat menariknya turun).
        return ['speed' => $this->median(array_column($steady, 'speed_used')), 'speed_mean' => $sum('speed_used') / count($steady), 'reports' => count($steady),
            'me_mfo' => $sum('fuel_me_mfo') / $hours, 'me_hsd' => $sum('fuel_me_hsd') / $hours,
            'other_mfo' => ($sum('fuel_mfo') - $sum('fuel_me_mfo')) / $hours,
            'other_hsd' => ($sum('fuel_hsd') - $sum('fuel_me_hsd')) / $hours];
    }

    /** Laporan berlayar penuh yang sah: dasar titik normal. */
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
