<?php

namespace App\Services;

/** Laju BBM dari laporan At Sea: jumlah ÷ jumlah, hanya dari angka yang sah. */
final class FuelRates
{
    /**
     * @param  iterable<array<string, mixed>>  $rows  baris AtSeaAssessment
     * @return array{per_nm: array, per_24h: array, per_day: array, coverage: array{valid: int, reports: int}}
     */
    public static function of(iterable $rows): array
    {
        $rows = is_array($rows) ? $rows : iterator_to_array($rows, false);
        // Setiap laju memakai laporan yang angka-angka terkaitnya sah; rata-rata rasio per laporan tidak dipakai.
        $byNm = array_filter($rows, fn ($row) => $row['fuel_ok'] && $row['distance_ok'] && $row['nm'] > 0);
        $byHours = array_filter($rows, fn ($row) => $row['fuel_ok'] && $row['hours_ok'] && $row['hours'] > 0);
        $byDay = array_filter($rows, fn ($row) => $row['fuel_ok']);
        $nm = (float) array_sum(array_column($byNm, 'nm'));
        $hours = (float) array_sum(array_column($byHours, 'hours'));

        return [
            'per_nm' => self::rate($byNm, $nm, 1) + ['nm' => $nm],
            'per_24h' => self::rate($byHours, $hours, 24) + ['hours' => $hours],
            'per_day' => self::rate($byDay, count($byDay), 1),
            'coverage' => ['valid' => count($byNm), 'reports' => count($rows)],
        ];
    }

    private static function rate(array $rows, float $divisor, int $scale): array
    {
        $sum = fn (string $key) => (float) array_sum(array_column($rows, $key));
        $rate = fn (string $key) => $rows === [] ? null : $sum($key) * $scale / $divisor;

        return ['total' => $rate('fuel'), 'mfo' => $rate('fuel_mfo'), 'hsd' => $rate('fuel_hsd'),
            'fuel' => $sum('fuel'), 'reports' => count($rows)];
    }
}
