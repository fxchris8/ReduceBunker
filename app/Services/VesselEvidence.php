<?php

namespace App\Services;

use Carbon\Carbon;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Bukti di balik angka halaman kapal: pola angka tetap pada BBM M/E, sinyal bulanan (process behaviour chart XmR),
 * beda antar-rute (uji permutasi di tingkat pelayaran), pengaruh reefer pada HSD, dan eksponen kecepatan dari data.
 * Uji acak memakai seed tetap, jadi hasilnya sama setiap kali halaman dibuka.
 */
final class VesselEvidence
{
    /** Pola angka tetap: lebih dari separuh hari berlayar penuh bernilai sama. */
    public const FIXED_SHARE = 0.5;

    public const MIN_FULL_DAYS = 20;

    public const MIN_MONTH_REPORTS = 5;

    public const MIN_MONTHS = 6;

    public const MIN_REEFER_DAYS = 20;

    public const PERMUTATIONS = 999;

    /** Pelayaran lebih pendek dari ini (jam layar sah) tidak ikut beda antar-rute: BBM-nya banyak manuver, jadi L/NM tidak mewakili. */
    public const MIN_PASSAGE_HOURS = 6;

    /** @param  array  $vessel  hasil VesselPassages::forVessel() */
    public static function of(array $vessel): array
    {
        $fuel = FuelRates::meFuel($vessel['headline']['rates']);
        $rows = $vessel['sea_rows'];
        $seed = crc32((string) ($rows[0]['vessel_id'] ?? ''));

        $patterns = self::patterns($rows, $fuel);
        $months = self::months($vessel['months'], $fuel);

        return ['me_fuel' => $fuel, 'patterns' => $patterns,
            // Hari yang diperiksa pola angkanya; di bawah MIN_FULL_DAYS halaman menyebut "belum cukup", bukan "tidak ada pola".
            'full_days' => count(array_filter($rows, fn ($row) => self::fullDay($row) && FuelRates::mainly($row, $fuel))),
            'months' => $months, 'meanings' => self::meanings($rows, $months, $fuel, $patterns),
            'routes' => self::routes($vessel['routes'], $fuel, $seed), 'reefer' => self::reefer($rows, $seed), 'speed' => self::speed($rows, $fuel)];
    }

    /**
     * BBM M/E yang ditulis tetap pada hari berlayar penuh yang mesin utamanya memakai jenis BBM itu: per jam, per hari, atau sebanding jarak
     * (±2% dari nilai tengah L/NM).
     *
     * @return list<array{code: string, share: float, value: float, days: int}> dari yang paling kuat
     */
    public static function patterns(array $rows, string $fuel): array
    {
        $key = 'fuel_me_'.$fuel;
        $full = array_values(array_filter($rows, fn ($row) => self::fullDay($row) && FuelRates::mainly($row, $fuel)));
        if (count($full) < self::MIN_FULL_DAYS) {
            return [];
        }
        $found = [];
        foreach (['per_jam' => fn ($row) => round($row[$key] / $row['hours']), 'per_hari' => fn ($row) => round($row[$key])] as $code => $value) {
            [$mode, $share] = self::mode(array_map($value, $full));
            if ($share >= self::FIXED_SHARE) {
                $found[] = ['code' => $code, 'share' => $share, 'value' => $mode, 'days' => count($full)];
            }
        }
        $perNm = array_map(fn ($row) => $row[$key] / $row['nm'], array_values(array_filter($full, fn ($row) => $row['distance_ok'] && $row['nm'] > 0)));
        if (count($perNm) >= self::MIN_FULL_DAYS) {
            $median = self::median($perNm);
            $share = count(array_filter($perNm, fn ($value) => abs($value / $median - 1) <= 0.02)) / count($perNm);
            if ($share >= self::FIXED_SHARE) {
                $found[] = ['code' => 'per_nm', 'share' => $share, 'value' => $median, 'days' => count($perNm)];
            }
        }
        usort($found, fn ($a, $b) => $b['share'] <=> $a['share']);

        return $found;
    }

    /**
     * Process behaviour chart (XmR): batas = rata-rata ± 2,66 × rata-rata selisih bulan berurutan. Sinyal: bulan di luar batas,
     * atau 8 bulan berturut-turut di satu sisi garis tengah. outside = bulan sinyal yang memang di luar batas, supaya halaman tidak
     * menyebut sinyal deret 8 bulan sebagai "di luar kisaran".
     *
     * @param  array<string, float>  $values  bulan (YYYY-MM) => angka, urut waktu
     * @return ?array{center: float, lower: float, upper: float, signals: array<string, string>, outside: array<string, string>}
     */
    public static function xmr(array $values): ?array
    {
        if (count($values) < self::MIN_MONTHS) {
            return null;
        }
        [$months, $list] = [array_keys($values), array_values($values)];
        $center = array_sum($list) / count($list);
        $ranges = array_map(fn (int $i) => abs($list[$i] - $list[$i - 1]), range(1, count($list) - 1));
        $width = 2.66 * array_sum($ranges) / count($ranges);
        [$lower, $upper] = [$center - $width, $center + $width];
        $signals = [];
        $outside = [];
        $run = [];
        foreach ($list as $i => $value) {
            if ($value > $upper || $value < $lower) {
                $signals[$months[$i]] = $outside[$months[$i]] = $value > $upper ? 'atas' : 'bawah';
            }
            $side = $value > $center ? 'atas' : ($value < $center ? 'bawah' : null);
            $run = $side === null ? [] : (($run[0][1] ?? null) === $side ? [...$run, [$i, $side]] : [[$i, $side]]);
            if (count($run) >= 8) {
                foreach ($run as [$at, $direction]) {
                    $signals[$months[$at]] = $direction;
                }
            }
        }
        ksort($signals);

        return compact('center', 'lower', 'upper', 'signals', 'outside');
    }

    /**
     * XmR tiga angka BBM per bulan; bulan dengan kurang dari MIN_MONTH_REPORTS laporan sah tidak dihitung (nilainya null).
     *
     * @param  array  $months  VesselPassages::forVessel()['months']
     * @return array{me_nm: ?array, mfo_24h: ?array, hsd_day: ?array}
     */
    public static function months(array $months, string $fuel): array
    {
        $enough = fn (array $block) => $block['reports'] >= self::MIN_MONTH_REPORTS;
        $pick = [
            'me_nm' => fn (array $rates) => $rates['per_nm']['me_'.$fuel.'_reports'] >= self::MIN_MONTH_REPORTS ? $rates['per_nm']['me_'.$fuel] : null,
            'mfo_24h' => fn (array $rates) => $enough($rates['per_24h']) ? $rates['per_24h']['mfo'] : null,
            'hsd_day' => fn (array $rates) => $enough($rates['per_day']) ? $rates['per_day']['hsd'] : null,
        ];
        $result = [];
        foreach ($pick as $metric => $value) {
            $points = array_map(fn (array $month) => ['month' => $month['month'], 'value' => $value($month['rates'])], $months);
            $xmr = self::xmr(array_column(array_filter($points, fn ($point) => $point['value'] !== null), 'value', 'month'));
            $result[$metric] = $xmr === null ? null : ['points' => $points] + $xmr;
        }

        return $result;
    }

    /**
     * Sinyal di dua bulan terakhir yang dihitung tiap angka: perubahan yang masih berlangsung, untuk daftar "perlu dicek" armada.
     *
     * @param  array  $months  hasil months()
     * @param  array  $meanings  hasil meanings()
     * @return list<array{metric: string, month: string, direction: string, meaning: ?array}>
     */
    public static function recentSignals(array $months, array $meanings = []): array
    {
        $recent = [];
        foreach (array_filter($months) as $metric => $chart) {
            $counted = array_column(array_filter($chart['points'], fn ($point) => $point['value'] !== null), 'month');
            foreach (array_slice($counted, -2) as $month) {
                if (isset($chart['signals'][$month])) {
                    $recent[] = ['metric' => $metric, 'month' => $month, 'direction' => $chart['signals'][$month], 'meaning' => $meanings[$metric][$month] ?? null];
                }
            }
        }

        return $recent;
    }

    /**
     * Arti tiap bulan sinyal. M/E per NM dan MFO per 24 jam: dibanding hari berlayar penuh kapal itu sendiri di bulan lain pada kecepatan
     * sama (±0,5 knot); kapal dengan pola angka tetap = angka kru berubah, bila angka tetapnya memang bergeser. HSD per hari: bagian mesin
     * bantu (tanpa HSD M/E), dibanding hari dengan jumlah reefer sama. Beda bulan itu = nilai tengah beda hariannya, supaya beberapa hari
     * yang ganjil tidak membalik artinya. Deret 8 bulan = naik/turun sejak bulan tertentu. Pembanding kurang = kembali ke kata kisaran.
     *
     * @param  array  $charts  hasil months()
     * @param  array  $patterns  hasil patterns()
     * @return array<string, array<string, array{kind: string, pct: ?float, text: string}>>
     */
    public static function meanings(array $rows, array $charts, string $fuel, array $patterns): array
    {
        $result = [];
        foreach (array_filter($charts) as $metric => $chart) {
            $result[$metric] = self::shifts($chart);
            foreach ($chart['outside'] ?? [] as $month => $side) {
                $result[$metric][$month] = $metric === 'hsd_day' ? self::hsdMeaning($rows, $month, $side)
                    : self::rateMeaning($rows, $metric, $month, $side, $fuel, $patterns);
            }
        }

        return $result;
    }

    /** Deret 8 bulan atau lebih di satu sisi rata-rata: tingkatnya bergeser sejak bulan sesudah deret, atau sejak awal deret bila sampai akhir. */
    private static function shifts(array $chart): array
    {
        $counted = array_column(array_filter($chart['points'], fn ($point) => $point['value'] !== null), 'month');
        $name = fn (string $month) => Carbon::parse($month.'-01')->locale('id')->translatedFormat('M Y');
        $result = [];
        $run = [];
        foreach ([...$counted, null] as $index => $month) {
            $side = $month === null ? null : ($chart['signals'][$month] ?? null);
            if ($run !== [] && $side !== $run[0][1]) {
                if (count($run) >= 8) {
                    $toEnd = $month === null;
                    $since = $toEnd ? $run[0][0] : $month;
                    $up = ($run[0][1] === 'atas') === $toEnd;
                    foreach ($run as [$runMonth]) {
                        $result[$runMonth] = ['kind' => 'geser', 'pct' => null, 'text' => ($up ? 'naik' : 'turun').' sejak '.$name($since)];
                    }
                }
                $run = [];
            }
            if ($side !== null) {
                $run[] = [$month, $side];
            }
        }

        return $result;
    }

    private static function rateMeaning(array $rows, string $metric, string $month, string $side, string $fuel, array $patterns): array
    {
        $key = 'fuel_me_'.$fuel;
        $days = array_filter($rows, fn ($row) => self::fullDay($row) && empty($row['me_switched']) && $row['distance_ok'] && $row['nm'] > 0
            && ($metric !== 'me_nm' || FuelRates::mainly($row, $fuel)));
        $inside = array_filter($days, fn ($row) => str_starts_with($row['date'], $month));
        $others = array_diff_key($days, $inside);
        $formula = function () use ($patterns, $inside, $key, $side) {
            [$unitValue, $unit] = ['per_nm' => [fn ($row) => $row[$key] / $row['nm'], 'L per NM'], 'per_jam' => [fn ($row) => $row[$key] / $row['hours'], 'L per jam'],
                'per_hari' => [fn ($row) => $row[$key], 'L per hari']][$patterns[0]['code']];
            if ($inside === []) {
                return self::sparse($side);
            }
            [$usual, $now] = [$patterns[0]['value'], self::median(array_map($unitValue, $inside))];
            // Angka tetap yang tidak bergeser (L/NM dalam ±2%, per jam atau per hari sama setelah dibulatkan) bukan hitungan baru.
            if ($patterns[0]['code'] === 'per_nm' ? abs($now / $usual - 1) <= 0.02 : round($now) == $usual) {
                return ['kind' => 'sedikit', 'pct' => null, 'text' => 'di '.$side.' biasanya; angka kru tetap '.self::num($usual, 1).' '.$unit];
            }

            return ['kind' => 'rumus', 'pct' => null, 'text' => 'kru mengganti hitungan: '.self::num($usual, 1).' → '.self::num($now, 1).' '.$unit];
        };
        // Angka yang memang rumus kru (L/NM pada pola per NM, per jam/hari pada MFO 24 jam) langsung berarti rumusnya berubah;
        // angka turunannya diuji dulu pada kecepatan sama, karena bisa naik hanya karena kecepatan.
        if ($patterns !== [] && ($patterns[0]['code'] === 'per_nm') === ($metric === 'me_nm')) {
            return $formula();
        }
        $value = fn ($row) => $metric === 'me_nm' ? $row[$key] / $row['nm'] : $row['fuel_mfo'] / $row['hours'] * 24;
        $speed = fn ($row) => $row['nm'] / $row['hours'];
        $ratios = [];
        foreach ($inside as $day) {
            $near = array_map($value, array_filter($others, fn ($other) => abs($speed($other) - $speed($day)) <= 0.5));
            if (count($near) >= 3) {
                $ratios[] = $value($day) / self::median($near) - 1;
            }
        }
        if (count($ratios) < 3) {
            return self::sparse($side);
        }
        $pct = 100 * self::median($ratios);
        if (abs($pct) < 5) {
            [$now, $usual] = [array_sum(array_map($speed, $inside)) / count($inside), array_sum(array_map($speed, $others)) / count($others)];

            return ['kind' => 'kecepatan', 'pct' => $pct, 'text' => 'wajar: kapal lebih '.($now < $usual ? 'lambat' : 'cepat').' ('.self::num($now, 1).' knot, biasanya '.self::num($usual, 1).')'];
        }
        if ($patterns !== []) {
            return $formula();
        }

        return ['kind' => $pct > 0 ? 'boros' : 'hemat', 'pct' => $pct, 'text' => self::num(abs($pct), 0).'% lebih '.($pct > 0 ? 'boros' : 'hemat').' dari biasanya, pada kecepatan yang sama'];
    }

    private static function hsdMeaning(array $rows, string $month, string $side): array
    {
        $days = array_filter($rows, fn ($row) => $row['in_period'] && $row['fuel_ok'] && empty($row['me_switched']));
        $inside = array_filter($days, fn ($row) => str_starts_with($row['date'], $month));
        $others = array_diff_key($days, $inside);
        if ($inside === [] || $others === []) {
            return self::sparse($side);
        }
        $aux = fn ($row) => $row['fuel_hsd'] - $row['fuel_me_hsd'];
        $usual = array_sum(array_map($aux, $others)) / count($others);
        if ($usual > 0 && abs(array_sum(array_map($aux, $inside)) / count($inside) / $usual - 1) < 0.1) {
            return ['kind' => 'me_hsd', 'pct' => null, 'text' => ($side === 'atas' ? 'naik karena mesin utama ikut memakai HSD' : 'turun karena mesin utama lebih sedikit memakai HSD').'; mesin bantu normal'];
        }
        [$most, $usualMost] = [max(array_column($inside, 'reefers')), max(array_column($others, 'reefers'))];
        if ($side === 'atas' && $most > $usualMost) {
            return ['kind' => 'reefer', 'pct' => null, 'text' => 'naik karena reefer lebih banyak (sampai '.$most.', biasanya paling banyak '.$usualMost.')'];
        }
        $ratios = [];
        foreach ($inside as $day) {
            $near = array_map($aux, array_filter($others, fn ($other) => abs($other['reefers'] - $day['reefers']) <= 1));
            if (count($near) >= 3 && self::median($near) > 0) {
                $ratios[] = $aux($day) / self::median($near) - 1;
            }
        }
        if (count($ratios) < 3) {
            return self::sparse($side);
        }
        $pct = 100 * self::median($ratios);
        if (abs($pct) < 10) {
            return ['kind' => 'reefer', 'pct' => $pct, 'text' => 'wajar untuk jumlah reefernya'];
        }

        return ['kind' => $pct > 0 ? 'boros' : 'hemat', 'pct' => $pct,
            'text' => 'HSD mesin bantu '.self::num(abs($pct), 0).'% lebih '.($pct > 0 ? 'boros' : 'hemat').' dari biasanya, pada jumlah reefer yang sama'];
    }

    private static function sparse(string $side): array
    {
        return ['kind' => 'sedikit', 'pct' => null, 'text' => 'di '.$side.' biasanya'];
    }

    private static function num(float $value, int $decimals): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    /**
     * Beda BBM M/E per NM antar-rute, diuji di tingkat pelayaran: label rute diacak antar-pelayaran PERMUTATIONS kali.
     * Null bila kurang dari 2 rute yang masing-masing punya 2 pelayaran dengan BBM dan jarak sah. rates = L/NM tiap pelayaran
     * yang ikut diuji, untuk titik grafik rute.
     *
     * @return ?array{p: float, spread_pct: float, routes: list<array{route: string, per_nm: float, passages: int, rates: list<float>}>}
     */
    public static function routes(array $routes, string $fuel, int $seed): ?array
    {
        $key = 'fuel_me_'.$fuel;
        [$labels, $litres, $miles, $perPassage] = [[], [], [], []];
        foreach ($routes as $route) {
            $passages = [];
            foreach ($route['items'] as $passage) {
                $valid = array_filter($passage['rows'], fn ($row) => $row['fuel_ok'] && $row['distance_ok'] && $row['nm'] > 0 && FuelRates::mainly($row, $fuel));
                if (($nm = array_sum(array_column($valid, 'nm'))) > 0 && array_sum(array_column($valid, 'hours')) >= self::MIN_PASSAGE_HOURS) {
                    $passages[] = [array_sum(array_column($valid, $key)), $nm];
                }
            }
            if (count($passages) >= 2 && array_sum(array_column($passages, 0)) > 0) {
                $name = ($route['origin'] ?: 'asal tidak tertulis').' → '.($route['destination'] ?: 'tujuan tidak tertulis');
                foreach ($passages as [$fuelLitres, $nm]) {
                    [$labels[], $litres[], $miles[], $perPassage[$name][]] = [$name, $fuelLitres, $nm, $fuelLitres / $nm];
                }
            }
        }
        if (count(array_unique($labels)) < 2) {
            return null;
        }
        $spread = function (array $labels) use ($litres, $miles): float {
            $rates = self::groupRates($labels, $litres, $miles);

            return min($rates) > 0 ? max($rates) / min($rates) - 1 : INF;
        };
        $actual = $spread($labels);
        $randomizer = new Randomizer(new Mt19937($seed));
        $hits = 0;
        for ($i = 0; $i < self::PERMUTATIONS; $i++) {
            $hits += $spread($randomizer->shuffleArray($labels)) >= $actual - 1e-12 ? 1 : 0;
        }
        $rates = self::groupRates($labels, $litres, $miles);
        arsort($rates);
        $count = array_count_values($labels);

        return ['p' => ($hits + 1) / (self::PERMUTATIONS + 1), 'spread_pct' => 100 * $actual,
            'routes' => array_map(fn (string $name) => ['route' => $name, 'per_nm' => $rates[$name], 'passages' => $count[$name], 'rates' => $perPassage[$name]],
                array_keys($rates))];
    }

    /**
     * Kemiringan HSD per hari terhadap jumlah reefer (garis lurus kuadrat terkecil) dengan nilai p permutasi satu arah.
     * Hari dengan HSD jauh di luar kebiasaan (di atas Q3 + 3 × IQR, pagar Tukey) tidak dihitung supaya satu isian keliru
     * tidak membelokkan garis; jumlahnya dilaporkan. Kelompok: tanpa reefer, lalu hari ber-reefer dibagi tiga menurut jumlah reefer.
     *
     * @return ?array{slope: float, intercept: float, p: float, days: int, reefer_days: int, excluded: int, groups: list<array{label: string, days: int, median: float}>}
     */
    public static function reefer(array $rows, int $seed): ?array
    {
        $all = array_values(array_filter($rows, fn ($row) => $row['in_period'] && $row['fuel_ok'] && empty($row['me_switched'])));
        if ($all === []) {
            return null;
        }
        $hsd = array_map(fn ($row) => (float) $row['fuel_hsd'], $all);
        [$q1, $q3] = [self::quantile($hsd, 0.25), self::quantile($hsd, 0.75)];
        $days = array_values(array_filter($all, fn ($row) => $row['fuel_hsd'] <= $q3 + 3 * ($q3 - $q1)));
        $x = array_map(fn ($row) => (float) $row['reefers'], $days);
        $y = array_map(fn ($row) => (float) $row['fuel_hsd'], $days);
        $reeferDays = count(array_filter($x, fn ($value) => $value > 0));
        if ($reeferDays < self::MIN_REEFER_DAYS || count(array_unique($x)) < 5) {
            return null;
        }
        [$slope, $intercept] = self::line($x, $y);
        $randomizer = new Randomizer(new Mt19937($seed));
        $hits = 0;
        for ($i = 0; $i < self::PERMUTATIONS; $i++) {
            $hits += self::line($randomizer->shuffleArray($x), $y)[0] >= $slope ? 1 : 0;
        }

        return ['slope' => $slope, 'intercept' => $intercept, 'p' => ($hits + 1) / (self::PERMUTATIONS + 1), 'days' => count($days),
            'reefer_days' => $reeferDays, 'excluded' => count($all) - count($days), 'groups' => self::reeferGroups($x, $y)];
    }

    /** @return list<array{label: string, days: int, median: float}> nilai tengah HSD per hari tiap kelompok jumlah reefer */
    private static function reeferGroups(array $x, array $y): array
    {
        $carried = array_values(array_filter($x, fn ($value) => $value > 0));
        sort($carried);
        [$first, $second] = [(int) $carried[intdiv(count($carried), 3)], (int) $carried[intdiv(2 * count($carried), 3)]];
        $groups = [];
        foreach ([[0, 0], [1, $first], [$first + 1, $second], [$second + 1, (int) end($carried)]] as [$from, $to]) {
            $values = array_values(array_filter($y, fn ($value, $i) => $x[$i] >= $from && $x[$i] <= $to, ARRAY_FILTER_USE_BOTH));
            if ($from <= $to && $values !== []) {
                $groups[] = ['label' => $from === $to ? (string) $from : $from.'–'.$to, 'days' => count($values), 'median' => self::median($values)];
            }
        }

        return $groups;
    }

    /** Kuantil dengan interpolasi linear (sama dengan bawaan numpy). */
    private static function quantile(array $values, float $q): float
    {
        sort($values);
        $position = (count($values) - 1) * $q;
        $lower = (int) floor($position);

        return $values[$lower] + ($position - $lower) * (($values[$lower + 1] ?? $values[$lower]) - $values[$lower]);
    }

    /**
     * Seberapa BBM M/E per jam ikut kecepatan laporan: kemiringan ln(L/jam) terhadap ln(knot) pada hari berlayar penuh yang mesin utamanya
     * memakai jenis BBM itu.
     * Rumus baling-baling memakai 3; angka mendekati 0 berarti BBM per jam tidak berubah walau kecepatan laporan berubah.
     *
     * @return ?array{exponent: float, days: int}
     */
    public static function speed(array $rows, string $fuel): ?array
    {
        $key = 'fuel_me_'.$fuel;
        $days = array_values(array_filter($rows, fn ($row) => self::fullDay($row) && FuelRates::mainly($row, $fuel) && ($row['speed_used'] ?? 0) > 0));
        $x = array_map(fn ($row) => log($row['speed_used']), $days);
        if (count($days) < self::MIN_FULL_DAYS || max($x) - min($x) < 1e-9) {
            return null;
        }

        return ['exponent' => self::line($x, array_map(fn ($row) => log($row[$key] / $row['hours']), $days))[0], 'days' => count($days)];
    }

    private static function fullDay(array $row): bool
    {
        return $row['in_period'] && $row['fuel_ok'] && $row['hours_ok'] && $row['hours'] >= 20 && $row['hours'] <= 25;
    }

    /** @return array{0: float, 1: float} nilai yang paling sering dan porsinya */
    private static function mode(array $values): array
    {
        $counts = array_count_values(array_map(fn ($value) => (string) $value, $values));
        arsort($counts);

        return [(float) array_key_first($counts), reset($counts) / count($values)];
    }

    private static function median(array $values): float
    {
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    /** @return array{0: float, 1: float} kemiringan dan titik potong garis kuadrat terkecil */
    private static function line(array $x, array $y): array
    {
        [$meanX, $meanY] = [array_sum($x) / count($x), array_sum($y) / count($y)];
        [$sxy, $sxx] = [0.0, 0.0];
        foreach ($x as $i => $value) {
            $sxy += ($value - $meanX) * ($y[$i] - $meanY);
            $sxx += ($value - $meanX) ** 2;
        }
        $slope = $sxx > 0 ? $sxy / $sxx : 0.0;

        return [$slope, $meanY - $slope * $meanX];
    }

    /** @return array<string, float> L/NM per rute dari rasio jumlah */
    private static function groupRates(array $labels, array $litres, array $miles): array
    {
        $sums = [];
        foreach ($labels as $i => $label) {
            $sums[$label] = [($sums[$label][0] ?? 0) + $litres[$i], ($sums[$label][1] ?? 0) + $miles[$i]];
        }

        return array_map(fn (array $sum) => $sum[0] / $sum[1], $sums);
    }
}
