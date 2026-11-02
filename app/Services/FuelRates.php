<?php

namespace App\Services;

/** Laju BBM dari laporan At Sea: jumlah ÷ jumlah, hanya dari angka yang sah. */
final class FuelRates
{
    /** Sumber HSD per hari (mesin bantu): kunci => nama di halaman. HSD mesin utama tidak termasuk, karena sudah masuk BBM M/E per NM. */
    public const HSD_SOURCES = ['ae' => 'A/E', 'boiler' => 'boiler', 'genset' => 'genset'];

    /**
     * @param  iterable<array<string, mixed>>  $rows  baris AtSeaAssessment
     * @return array{per_nm: array, per_24h: array, per_day: array, total: array, coverage: array{valid: int, reports: int}} per_nm juga memuat BBM M/E per NM (me) dan rinciannya (me_mfo, me_hsd) beserta liter, jarak, dan jumlah laporannya;
     *                                                                                                                       per_24h dan per_day memuat rincian per mesin (parts per 24 jam atau per hari, parts_l dalam liter)
     */
    public static function of(iterable $rows): array
    {
        $rows = is_array($rows) ? $rows : iterator_to_array($rows, false);
        // Setiap laju memakai laporan yang angka-angka terkaitnya sah; rata-rata rasio per laporan tidak dipakai.
        $byNm = array_filter($rows, fn ($row) => $row['fuel_ok'] && $row['distance_ok'] && $row['nm'] > 0);
        $valid = array_filter($rows, fn ($row) => $row['fuel_ok']);
        // Hari mesin utama memakai BBM selain biasanya (markSwitched) tidak ikut MFO per 24 jam: MFO turun karena ganti BBM,
        // bukan karena hemat. BBM-nya tetap masuk total.
        $byDay = array_filter($valid, fn ($row) => empty($row['me_switched']));
        $byHours = array_filter($byDay, fn ($row) => $row['hours_ok'] && $row['hours'] > 0);
        // HSD per hari = HSD mesin bantu, boiler, dan genset ÷ jumlah laporan. HSD mesin utama sudah masuk BBM M/E per NM, jadi tidak
        // dihitung dua kali, dan hari ganti BBM ikut. Laporan yang hanya HSD-nya salah ketik (hsd_tidak_biasa) tidak ikut; MFO-nya tetap.
        $byHsd = array_filter($valid, fn ($row) => $row['hsd_ok'] ?? true);
        $auxHsd = (float) array_sum(array_map(fn ($row) => self::auxHsd($row), $byHsd));
        $litres = fn (array $rows, array $parts) => array_map(fn ($part) => (float) array_sum(array_column($rows, 'fuel_'.$part)), $parts);
        $mfoParts = $litres($byHours, ['me' => 'me_mfo', 'ae' => 'ae_mfo', 'boiler' => 'boiler_mfo']);
        $hsdParts = $litres($byHsd, ['ae' => 'ae_hsd', 'boiler' => 'boiler_hsd', 'genset' => 'genset_hsd']);
        $nm = (float) array_sum(array_column($byNm, 'nm'));
        $hours = (float) array_sum(array_column($byHours, 'hours'));
        // BBM mesin utama per NM: bagian yang ikut jarak; mesin bantu dan genset menyala terus. MFO dan HSD mesin utama dijumlah, termasuk
        // hari mesin utama berganti BBM, dan rinciannya disimpan per jenis. Laporan yang tidak mencatat BBM mesin utama tidak ikut.
        $byMe = array_filter($byNm, fn ($row) => $row['fuel_me_mfo'] + $row['fuel_me_hsd'] > 0);
        [$meMfo, $meHsd, $meMiles] = array_map(fn ($key) => (float) array_sum(array_column($byMe, $key)), ['fuel_me_mfo', 'fuel_me_hsd', 'nm']);
        $perMile = fn (float $litres) => $byMe === [] ? null : $litres / $meMiles;
        $perDay = fn (float $litres) => $byHsd === [] ? null : $litres / count($byHsd);

        return [
            'per_nm' => self::rate($byNm, $nm, 1) + ['nm' => $nm, 'me' => $perMile($meMfo + $meHsd), 'me_mfo' => $perMile($meMfo), 'me_hsd' => $perMile($meHsd),
                'me_mfo_l' => $meMfo, 'me_hsd_l' => $meHsd, 'me_miles' => $meMiles, 'me_reports' => count($byMe)],
            'per_24h' => self::rate($byHours, $hours, 24) + ['hours' => $hours, 'parts_l' => $mfoParts,
                'parts' => array_map(fn (float $part) => $byHours === [] ? null : $part / $hours * 24, $mfoParts)],
            'per_day' => ['hsd' => $perDay($auxHsd), 'hsd_l' => $auxHsd, 'reports' => count($byHsd), 'parts_l' => $hsdParts,
                'parts' => array_map($perDay, $hsdParts)],
            'total' => ['mfo_l' => (float) array_sum(array_column($valid, 'fuel_mfo')),
                'hsd_l' => (float) array_sum(array_column(array_filter($valid, fn ($row) => $row['hsd_ok'] ?? true), 'fuel_hsd')),
                'reports' => count($valid), 'switched' => count($valid) - count($byDay)],
            'coverage' => ['valid' => count($byNm), 'reports' => count($rows)],
        ];
    }

    /**
     * HSD per hari dari sumber terpilih (HSD_SOURCES): liter sumber itu ÷ laporan yang sama dengan angka kartu. Null = semua sumber,
     * yaitu angka kartu apa adanya. Null juga bila tidak ada laporan.
     */
    public static function hsdDay(array $perDay, ?array $sources = null): ?float
    {
        if ($sources === null) {
            return $perDay['hsd'];
        }

        return $perDay['reports'] > 0 ? (float) array_sum(array_map(fn (string $source) => $perDay['parts_l'][$source], $sources)) / $perDay['reports'] : null;
    }

    /** HSD mesin bantu satu laporan: semua sumber (HSD total − HSD M/E), atau jumlah sumber terpilih saja. */
    public static function auxHsd(array $row, ?array $sources = null): float
    {
        return $sources === null ? (float) ($row['fuel_hsd'] - $row['fuel_me_hsd'])
            : (float) array_sum(array_map(fn (string $source) => $row['fuel_'.$source.'_hsd'] ?? 0, $sources));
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
     * Gabungan beberapa kapal, jumlah ÷ jumlah. BBM M/E per NM memakai MFO dan HSD mesin utama semua kapal, dengan rinciannya.
     *
     * @param  array<int, array>  $ratesList  hasil of() per kapal
     * @return array{me_nm: ?float, me_mfo: ?float, me_hsd: ?float, mfo_24h: ?float, mfo_parts: array<string, ?float>, hsd_day: ?float, hsd_parts: array<string, ?float>, valid: int, reports: int}
     */
    public static function combine(array $ratesList): array
    {
        $sum = fn (string $block, string $key) => (float) array_sum(array_map(fn ($rates) => $rates[$block][$key], $ratesList));
        [$nm, $hours, $days] = [$sum('per_nm', 'me_miles'), $sum('per_24h', 'hours'), $sum('per_day', 'reports')];
        $perMile = fn (float $litres) => $nm > 0 ? $litres / $nm : null;
        $parts = fn (string $block, array $keys, float $divisor, int $scale) => array_combine($keys, array_map(fn (string $key) => $divisor > 0
            ? array_sum(array_map(fn ($rates) => $rates[$block]['parts_l'][$key], $ratesList)) / $divisor * $scale : null, $keys));

        return ['me_nm' => $perMile($sum('per_nm', 'me_mfo_l') + $sum('per_nm', 'me_hsd_l')),
            'me_mfo' => $perMile($sum('per_nm', 'me_mfo_l')), 'me_hsd' => $perMile($sum('per_nm', 'me_hsd_l')),
            'mfo_24h' => $hours > 0 ? $sum('per_24h', 'mfo_l') / $hours * 24 : null, 'mfo_parts' => $parts('per_24h', ['me', 'ae', 'boiler'], $hours, 24),
            'hsd_day' => $days > 0 ? $sum('per_day', 'hsd_l') / $days : null, 'hsd_parts' => $parts('per_day', ['ae', 'boiler', 'genset'], $days, 1),
            'valid' => (int) $sum('coverage', 'valid'), 'reports' => (int) $sum('coverage', 'reports')];
    }

    private static function rate(array $rows, float $divisor, int $scale): array
    {
        $sum = fn (string $key) => (float) array_sum(array_column($rows, $key));
        $rate = fn (string $key) => $rows === [] ? null : $sum($key) * $scale / $divisor;

        return ['total' => $rate('fuel'), 'mfo' => $rate('fuel_mfo'), 'hsd' => $rate('fuel_hsd'),
            'fuel' => $sum('fuel'), 'mfo_l' => $sum('fuel_mfo'), 'hsd_l' => $sum('fuel_hsd'), 'reports' => count($rows)];
    }
}
