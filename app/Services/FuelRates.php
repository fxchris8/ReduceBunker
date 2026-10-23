<?php

namespace App\Services;

/** Laju BBM dari laporan At Sea: jumlah ÷ jumlah, hanya dari angka yang sah. */
final class FuelRates
{
    /**
     * @param  iterable<array<string, mixed>>  $rows  baris AtSeaAssessment
     * @return array{per_nm: array, per_24h: array, per_day: array, total: array, coverage: array{valid: int, reports: int}} per_nm juga memuat me_mfo/me_hsd (L/NM) beserta liter, jarak, dan jumlah laporannya
     */
    public static function of(iterable $rows): array
    {
        $rows = is_array($rows) ? $rows : iterator_to_array($rows, false);
        // Setiap laju memakai laporan yang angka-angka terkaitnya sah; rata-rata rasio per laporan tidak dipakai.
        $byNm = array_filter($rows, fn ($row) => $row['fuel_ok'] && $row['distance_ok'] && $row['nm'] > 0);
        $valid = array_filter($rows, fn ($row) => $row['fuel_ok']);
        // Hari mesin utama memakai BBM selain biasanya (markSwitched) tidak ikut laju: MFO turun dan HSD naik karena ganti BBM,
        // bukan karena hemat atau boros. BBM-nya tetap masuk total.
        $byDay = array_filter($valid, fn ($row) => empty($row['me_switched']));
        $byHours = array_filter($byDay, fn ($row) => $row['hours_ok'] && $row['hours'] > 0);
        $nm = (float) array_sum(array_column($byNm, 'nm'));
        $hours = (float) array_sum(array_column($byHours, 'hours'));
        // BBM mesin utama per NM: bagian yang ikut jarak; mesin bantu dan genset menyala terus. Tiap jenis hanya dari hari mesin utama
        // terutama memakai jenis itu, karena hari berganti jenis menyumbang jarak tanpa BBM (bulan itu tampak hemat palsu).
        $me = function (string $fuel) use ($byNm): array {
            $days = array_filter($byNm, fn ($row) => self::mainly($row, $fuel));
            [$litres, $miles] = [(float) array_sum(array_column($days, 'fuel_me_'.$fuel)), (float) array_sum(array_column($days, 'nm'))];

            return ['me_'.$fuel => $days === [] ? null : $litres / $miles, 'me_'.$fuel.'_l' => $litres, 'me_'.$fuel.'_nm' => $miles, 'me_'.$fuel.'_reports' => count($days)];
        };

        return [
            'per_nm' => self::rate($byNm, $nm, 1) + ['nm' => $nm] + $me('mfo') + $me('hsd'),
            'per_24h' => self::rate($byHours, $hours, 24) + ['hours' => $hours],
            'per_day' => self::rate($byDay, count($byDay), 1),
            'total' => ['mfo_l' => (float) array_sum(array_column($valid, 'fuel_mfo')), 'hsd_l' => (float) array_sum(array_column($valid, 'fuel_hsd')),
                'reports' => count($valid), 'switched' => count($valid) - count($byDay)],
            'coverage' => ['valid' => count($byNm), 'reports' => count($rows)],
        ];
    }

    /** Jenis BBM yang paling banyak dipakai mesin utama pada laporan-laporan ini: 'mfo' atau 'hsd'. */
    public static function meFuel(array $rates): string
    {
        return $rates['per_nm']['me_hsd_l'] > $rates['per_nm']['me_mfo_l'] ? 'hsd' : 'mfo';
    }

    /**
     * Tandai laporan yang mesin utamanya terutama memakai BBM selain BBM biasanya (me_switched). BBM biasa ditentukan dari laporan
     * dalam periode, sama dengan meFuel() di halaman.
     *
     * @param  array<int|string, array<string, mixed>>  $rows  baris AtSeaAssessment satu kapal
     */
    public static function markSwitched(array $rows): array
    {
        $usual = self::meFuel(self::of(array_filter($rows, fn ($row) => $row['in_period'])));
        $other = $usual === 'mfo' ? 'hsd' : 'mfo';

        return array_map(fn ($row) => ['me_switched' => $row['fuel_me_'.$other] > 0 && ! self::mainly($row, $usual)] + $row, $rows);
    }

    /** Pada laporan ini mesin utama terutama memakai jenis BBM ini ('mfo' atau 'hsd'). */
    public static function mainly(array $row, string $fuel): bool
    {
        $other = $fuel === 'mfo' ? 'hsd' : 'mfo';

        return $row['fuel_me_'.$fuel] > 0 && $row['fuel_me_'.$fuel] >= $row['fuel_me_'.$other];
    }

    /**
     * Gabungan beberapa kapal, jumlah ÷ jumlah. Kapal yang mesin utamanya ber-HSD tidak ikut BBM M/E MFO per NM.
     *
     * @param  array<int, array>  $ratesList  hasil of() per kapal
     * @return array{me_nm: ?float, mfo_24h: ?float, hsd_day: ?float, valid: int, reports: int, all: array<string, ?float>}
     */
    public static function combine(array $ratesList): array
    {
        $sum = fn (string $block, string $key, array $list) => (float) array_sum(array_map(fn ($rates) => $rates[$block][$key], $list));
        $mfoEngines = array_filter($ratesList, fn ($rates) => self::meFuel($rates) === 'mfo');
        [$nm, $hours, $days] = [$sum('per_nm', 'me_mfo_nm', $mfoEngines), $sum('per_24h', 'hours', $ratesList), $sum('per_day', 'reports', $ratesList)];
        // Semua BBM (MFO + HSD) semua kapal, jumlah ÷ jumlah seperti per kapal.
        $all = [];
        foreach (['per_nm' => [$sum('per_nm', 'nm', $ratesList), 1], 'per_24h' => [$hours, 24], 'per_day' => [$days, 1]] as $block => [$divisor, $scale]) {
            foreach (['total' => 'fuel', 'mfo' => 'mfo_l', 'hsd' => 'hsd_l'] as $name => $key) {
                $all[$block][$name] = $divisor > 0 ? $sum($block, $key, $ratesList) * $scale / $divisor : null;
            }
        }

        return ['me_nm' => $nm > 0 ? $sum('per_nm', 'me_mfo_l', $mfoEngines) / $nm : null,
            'mfo_24h' => $hours > 0 ? $sum('per_24h', 'mfo_l', $ratesList) / $hours * 24 : null,
            'hsd_day' => $days > 0 ? $sum('per_day', 'hsd_l', $ratesList) / $days : null,
            'valid' => (int) $sum('coverage', 'valid', $ratesList), 'reports' => (int) $sum('coverage', 'reports', $ratesList), 'all' => $all];
    }

    private static function rate(array $rows, float $divisor, int $scale): array
    {
        $sum = fn (string $key) => (float) array_sum(array_column($rows, $key));
        $rate = fn (string $key) => $rows === [] ? null : $sum($key) * $scale / $divisor;

        return ['total' => $rate('fuel'), 'mfo' => $rate('fuel_mfo'), 'hsd' => $rate('fuel_hsd'),
            'fuel' => $sum('fuel'), 'mfo_l' => $sum('fuel_mfo'), 'hsd_l' => $sum('fuel_hsd'), 'reports' => count($rows)];
    }
}
