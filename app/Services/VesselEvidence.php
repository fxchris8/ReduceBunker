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

    /** Bulan dengan satu laporan sah pun dihitung (usul mentor), supaya grafik tidak bolong. */
    public const MIN_MONTH_REPORTS = 1;

    public const MIN_MONTHS = 6;

    public const MIN_REEFER_DAYS = 20;

    /** Jam paralel yang dihitung "paralel seharian" (usulan; paralel 0–4 jam memakai HSD A/E ±1,1× hari 1 A/E, 20–25 jam ±1,7×). */
    public const FULL_PARALLEL_HOURS = 20;

    /** Hari 1 A/E di kelompok reefer yang sama yang dibutuhkan sebagai pembanding (usulan, sama dengan pembanding kecepatan). */
    public const MIN_SAME_LOAD_DAYS = 3;

    public const PERMUTATIONS = 999;

    /** Desimal tiap angka bulanan di halaman. Kisaran normal dibandingkan pada ketelitian ini, jadi angka yang tampil sama dengan batasnya tetap normal. */
    public const DECIMALS = ['me_nm' => 1, 'mfo_24h' => 0, 'hsd_day' => 0];

    /** Pelayaran lebih pendek dari ini (jam layar sah) tidak ikut beda antar-rute: BBM-nya banyak manuver, jadi L/NM tidak mewakili. */
    public const MIN_PASSAGE_HOURS = 6;

    /** MAN Energy Solutions (Basic Principles of Ship Propulsion, Sec. 2.6) & BaselineFromMaritimeAnalysis: 15% Sea Margin. */
    public const FLEET_SEA_MARGIN_PCT = 15.0;

    /** MAN Energy Solutions (Sec. 2.5): 5% Light Running Margin (3–7%) sebelum propeller masuk zona Heavy Running. */
    public const FLEET_LRM_SLIP_PT = 5.0;

    /** Carlton (2018): batas atas apparent propeller slip desain normal kapal niaga (5–15%). */
    public const FLEET_DESIGN_SLIP_MAX_PCT = 15.0;

    /** Ambang slip absolut saat disertai lonjakan BBM/SFOC (Schultz 2007 / MAN ES heavy running). */
    public const FLEET_SLIP_FOULING_ABS_PCT = 20.0;

    /** Jumlah laporan sah minimal agar kapal masuk perbandingan antar-kapal dalam satu fleet. */
    public const MIN_FLEET_BENCHMARK_REPORTS = 3;

    /** Jumlah laporan sah minimal pada satu rute agar kapal masuk perbandingan antar kapal spesifikasi serupa di rute tersebut. */
    public const MIN_PEER_ROUTE_REPORTS = 2;

    /** Toleransi kesamaan spesifikasi kW dan DWT (±10%) untuk perbandingan kapal spesifikasi serupa lintas fleet. */
    public const PEER_SPEC_TOLERANCE = 0.10;

    /**
     * @param  array  $vessel  hasil VesselPassages::forVessel()
     * @param  ?list<string>  $hsd  sumber HSD per hari yang dihitung (FuelRates::HSD_SOURCES); null = semua
     */
    public static function of(array $vessel, ?array $hsd = null): array
    {
        $fuel = FuelRates::meFuel($vessel['headline']['rates']);
        $rows = $vessel['sea_rows'];
        $seed = crc32((string) ($rows[0]['vessel_id'] ?? ''));

        $patterns = self::patterns($rows, $fuel);
        $months = self::months($vessel['months'], $vessel['headline']['rates'], $hsd);

        return [
            'me_fuel' => $fuel,
            'patterns' => $patterns,
            // Hari yang diperiksa pola angkanya; di bawah MIN_FULL_DAYS halaman menyebut "belum cukup", bukan "tidak ada pola".
            'full_days' => count(self::checkedRows($rows, $fuel)),
            'months' => $months,
            'meanings' => self::meanings($rows, $months, $hsd),
            'routes' => self::routes($vessel['routes'], $seed),
            'reefer' => self::reefer($rows, $seed),
            'ae_reefer' => self::aeByReefer($rows),
            'ae_p95' => self::aeP95($rows),
            'speed' => self::speed($rows),
            'speed_share' => self::speedShare($rows),
            'prop_slip' => self::propSlip($rows, $vessel['months']),
            'engine_performance' => self::enginePerformance($rows),
            'engine_diagnostics' => EngineHealthDiagnostics::evaluate($rows),
        ];
    }

    /** Selisih paling banyak dari angka tetap kru: 0,5 L per jam (kru membulatkan liter), atau 2% per NM. */
    public const PATTERN_HOUR_TOLERANCE = 0.5;

    public const PATTERN_NM_TOLERANCE = 0.02;

    /** Laporan yang diperiksa pola angkanya: berlayar 20–25 jam dengan BBM dan jam sah, mesin utama terutama memakai $fuel. */
    public static function checkedRows(array $rows, string $fuel): array
    {
        return array_values(
            array_filter(
                $rows,
                fn ($row) => self::fullDay($row) && FuelRates::mainly($row, $fuel),
            ),
        );
    }

    /**
     * BBM M/E yang ditulis tetap pada laporan yang diperiksa (checkedRows): per jam (angka per jam tersering sampai 0,1 L, cocok bila
     * selisihnya paling banyak PATTERN_HOUR_TOLERANCE), per hari (liter yang sama persis), atau sebanding jarak (±PATTERN_NM_TOLERANCE
     * dari nilai tengah L/NM). Laporan cocok atau tidak ditentukan patternMatches(), sama untuk halaman kapal dan Pemeriksaan data.
     *
     * low/high: BBM per satuan (perUnit) terendah dan tertinggi di laporan yang cocok. speed: kisaran speed sah di laporan yang cocok,
     * pembanding yang menunjukkan BBM tetap walaupun kecepatan berubah (null bila tidak ada speed sah).
     *
     * @return list<array{code: string, share: float, value: float, days: int, matched: int, low: float, high: float,
     *     speed: ?array{low: float, high: float, reports: int}}> dari yang paling kuat
     */
    public static function patterns(array $rows, string $fuel): array
    {
        $key = 'fuel_me_'.$fuel;
        $full = self::checkedRows($rows, $fuel);
        if (count($full) < self::MIN_FULL_DAYS) {
            return [];
        }
        $candidates = [
            ['code' => 'per_jam', 'rows' => $full, 'value' => self::mode(array_map(fn ($row) => round($row[$key] / $row['hours'], 1), $full))[0]],
            ['code' => 'per_hari', 'rows' => $full, 'value' => self::mode(array_map(fn ($row) => round($row[$key]), $full))[0]],
        ];
        $byNm = array_values(
            array_filter($full, fn ($row) => $row['distance_ok'] && $row['nm'] > 0),
        );
        if (count($byNm) >= self::MIN_FULL_DAYS) {
            $candidates[] = ['code' => 'per_nm', 'rows' => $byNm, 'value' => self::median(array_map(fn ($row) => $row[$key] / $row['nm'], $byNm))];
        }
        $found = [];
        foreach ($candidates as $candidate) {
            $matchedRows = array_filter(
                $candidate['rows'],
                fn ($row) => self::patternMatches($row, $candidate, $fuel),
            );
            $matched = count($matchedRows);
            $share = $matched / count($candidate['rows']);
            if ($share >= self::FIXED_SHARE) {
                $per = array_map(fn ($row) => self::perUnit($row, $candidate['code'], $fuel), $matchedRows);
                $speeds = array_filter(array_map(fn ($row) => $row['speed_used'] ?? null, $matchedRows), fn ($speed) => $speed > 0);
                $found[] = [
                    'code' => $candidate['code'],
                    'share' => $share,
                    'value' => (float) $candidate['value'],
                    'days' => count($candidate['rows']),
                    'matched' => $matched,
                    'low' => min($per),
                    'high' => max($per),
                    'speed' => $speeds === [] ? null : ['low' => (float) min($speeds), 'high' => (float) max($speeds), 'reports' => count($speeds)],
                ];
            }
        }
        usort($found, fn ($a, $b) => $b['share'] <=> $a['share']);

        return $found;
    }

    /** BBM M/E laporan ini dalam satuan pola: L per jam layar (per_jam), L per laporan (per_hari), atau L per NM (per_nm). */
    public static function perUnit(array $row, string $code, string $fuel): float
    {
        $litres = $row['fuel_me_'.$fuel];

        return match ($code) {
            'per_jam' => $litres / $row['hours'], 'per_hari' => (float) $litres, default => $litres / $row['nm']
        };
    }

    /** Laporan ini mengikuti angka tetap kru ($pattern dari patterns()). */
    public static function patternMatches(array $row, array $pattern, string $fuel): bool
    {
        $litres = $row['fuel_me_'.$fuel];

        return match ($pattern['code']) {
            'per_jam' => $row['hours'] > 0 &&
                abs($litres / $row['hours'] - $pattern['value']) <= self::PATTERN_HOUR_TOLERANCE,
            'per_hari' => round($litres) == $pattern['value'],
            default => $row['distance_ok'] &&
                $row['nm'] > 0 &&
                abs($litres / $row['nm'] / $pattern['value'] - 1) <= self::PATTERN_NM_TOLERANCE,
        };
    }

    /**
     * Process behaviour chart (XmR): batas = garis tengah ± 2,66 × rata-rata selisih bulan berurutan. Garis tengah = $center bila diberikan
     * (laju periode, sama dengan angka kartu), selain itu rata-rata angka bulanan. Sinyal: bulan di luar batas,
     * atau 8 bulan berturut-turut di satu sisi garis tengah. outside = bulan sinyal yang memang di luar batas (side()), satu-satunya
     * dasar tanda "di luar kisaran" di halaman; deret 8 bulan hanya diceritakan sebagai pergeseran (shifts()).
     *
     * @param  array<string, float>  $values  bulan (YYYY-MM) => angka, urut waktu
     * @param  ?int  $decimals  ketelitian tampil angka ini (DECIMALS); null = angka apa adanya
     * @return ?array{center: float, lower: float, upper: float, signals: array<string, string>, outside: array<string, string>}
     */
    public static function xmr(array $values, ?float $center = null, ?int $decimals = null): ?array
    {
        if (count($values) < self::MIN_MONTHS) {
            return null;
        }
        [$months, $list] = [array_keys($values), array_values($values)];
        $center ??= array_sum($list) / count($list);
        $ranges = array_map(
            fn (int $i) => abs($list[$i] - $list[$i - 1]),
            range(1, count($list) - 1),
        );
        $width = (2.66 * array_sum($ranges)) / count($ranges);
        [$lower, $upper] = [$center - $width, $center + $width];
        $signals = [];
        $outside = [];
        $run = [];
        foreach ($list as $i => $value) {
            $beyond = self::side($value, $lower, $upper, $decimals);
            if ($beyond !== null) {
                $signals[$months[$i]] = $outside[$months[$i]] = $beyond;
            }
            $side =
                $value > $center ? 'atas' : ($value < $center ? 'bawah' : null);
            $run =
                $side === null
                    ? []
                    : (($run[0][1] ?? null) === $side
                        ? [...$run, [$i, $side]]
                        : [[$i, $side]]);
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
     * Di sisi mana angka ini keluar dari kisaran [$lower, $upper]: "atas", "bawah", atau null bila di dalam. Kedua batas termasuk kisaran.
     * Dengan $decimals, angka dan batas dibulatkan seperti yang tampil di halaman sebelum dibandingkan.
     */
    public static function side(float $value, float $lower, float $upper, ?int $decimals = null): ?string
    {
        [$value, $lower, $upper] = $decimals === null ? [$value, $lower, $upper] : [round($value, $decimals), round($lower, $decimals), round($upper, $decimals)];

        return $value > $upper ? 'atas' : ($value < $lower ? 'bawah' : null);
    }

    /**
     * XmR tiga angka BBM per bulan; bulan tanpa laporan sah tidak dihitung (nilainya null). Garis tengah = laju periode yang sama dengan
     * angka kartu (jumlah ÷ jumlah sepanjang periode), bukan rata-rata angka bulanan, supaya grafik dan kartu menulis angka yang sama.
     *
     * @param  array  $months  VesselPassages::forVessel()['months']
     * @param  array  $rates  FuelRates::of() seluruh periode (angka kartu)
     * @param  ?list<string>  $hsd  sumber HSD per hari (FuelRates::hsdDay); null = semua, [] = tidak ada grafik HSD
     * @return array{me_nm: ?array, mfo_24h: ?array, hsd_day: ?array}
     */
    public static function months(array $months, array $rates, ?array $hsd = null): array
    {
        $center = [
            'me_nm' => $rates['per_nm']['me'],
            'mfo_24h' => $rates['per_24h']['mfo'],
            'hsd_day' => FuelRates::hsdDay($rates['per_day'], $hsd),
        ];
        $enough = fn (array $block) => $block['reports'] >=
            self::MIN_MONTH_REPORTS;
        $pick = [
            'me_nm' => fn (array $rates) => $rates['per_nm']['me_reports'] >=
            self::MIN_MONTH_REPORTS
                ? $rates['per_nm']['me']
                : null,
            'mfo_24h' => fn (array $rates) => $enough($rates['per_24h'])
                ? $rates['per_24h']['mfo']
                : null,
            'hsd_day' => fn (array $rates) => $enough($rates['per_day'])
                ? FuelRates::hsdDay($rates['per_day'], $hsd)
                : null,
        ];
        $result = $hsd === [] ? ['hsd_day' => null] : [];
        foreach (array_diff_key($pick, $result) as $metric => $value) {
            $points = array_map(
                fn (array $month) => [
                    'month' => $month['month'],
                    'value' => $value($month['rates']),
                ],
                $months,
            );
            $xmr = self::xmr(
                array_column(
                    array_filter(
                        $points,
                        fn ($point) => $point['value'] !== null,
                    ),
                    'value',
                    'month',
                ),
                $center[$metric],
                self::DECIMALS[$metric],
            );
            $result[$metric] =
                $xmr === null ? null : ['points' => $points] + $xmr;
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
    public static function recentSignals(
        array $months,
        array $meanings = [],
    ): array {
        $recent = [];
        foreach (array_filter($months) as $metric => $chart) {
            $counted = array_column(
                array_filter(
                    $chart['points'],
                    fn ($point) => $point['value'] !== null,
                ),
                'month',
            );
            foreach (array_slice($counted, -2) as $month) {
                if (isset($chart['signals'][$month])) {
                    $recent[] = [
                        'metric' => $metric,
                        'month' => $month,
                        'direction' => $chart['signals'][$month],
                        'meaning' => $meanings[$metric][$month] ?? null,
                    ];
                }
            }
        }

        return $recent;
    }

    /**
     * Arti tiap bulan sinyal. M/E per NM dan MFO per 24 jam: dibanding hari berlayar penuh kapal itu sendiri di bulan lain pada kecepatan
     * sama (±0,5 knot). HSD per hari: bagian mesin bantu (tanpa HSD M/E), dibanding hari dengan jumlah reefer sama. Beda bulan itu = nilai
     * tengah beda hariannya, supaya beberapa hari yang ganjil tidak membalik artinya. Deret 8 bulan = naik/turun sejak bulan tertentu.
     * Pembanding kurang = kembali ke kata kisaran.
     *
     * @param  array  $charts  hasil months()
     * @return array<string, array<string, array{kind: string, pct: ?float, text: string}>>
     */
    public static function meanings(array $rows, array $charts, ?array $hsd = null): array
    {
        $result = [];
        foreach (array_filter($charts) as $metric => $chart) {
            $result[$metric] = self::shifts($chart);
            foreach ($chart['outside'] ?? [] as $month => $side) {
                $result[$metric][$month] =
                    $metric === 'hsd_day'
                        ? self::hsdMeaning($rows, $month, $side, $hsd)
                        : self::rateMeaning($rows, $metric, $month, $side);
            }
        }

        return $result;
    }

    /** Deret 8 bulan atau lebih di satu sisi rata-rata: tingkatnya bergeser sejak bulan sesudah deret, atau sejak awal deret bila sampai akhir. */
    private static function shifts(array $chart): array
    {
        $counted = array_column(
            array_filter(
                $chart['points'],
                fn ($point) => $point['value'] !== null,
            ),
            'month',
        );
        $name = fn (string $month) => Carbon::parse($month.'-01')
            ->locale('id')
            ->translatedFormat('M Y');
        $result = [];
        $run = [];
        foreach ([...$counted, null] as $index => $month) {
            $side = $month === null ? null : $chart['signals'][$month] ?? null;
            if ($run !== [] && $side !== $run[0][1]) {
                if (count($run) >= 8) {
                    $toEnd = $month === null;
                    $since = $toEnd ? $run[0][0] : $month;
                    $up = ($run[0][1] === 'atas') === $toEnd;
                    foreach ($run as [$runMonth]) {
                        $result[$runMonth] = [
                            'kind' => 'geser',
                            'pct' => null,
                            'text' => 'Sejak '.
                                $name($since).
                                ', angkanya '.
                                ($up ? 'naik' : 'turun'),
                        ];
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

    private static function rateMeaning(
        array $rows,
        string $metric,
        string $month,
        string $side,
    ): array {
        // BBM M/E per NM: MFO dan HSD mesin utama dijumlah, jadi hari ganti BBM ikut; MFO per 24 jam tanpa hari ganti BBM.
        $days = array_filter(
            $rows,
            fn ($row) => self::fullDay($row) &&
                $row['distance_ok'] &&
                $row['nm'] > 0 &&
                ($metric === 'me_nm'
                    ? self::mainEngine($row) > 0
                    : empty($row['me_switched'])),
        );
        $inside = array_filter(
            $days,
            fn ($row) => str_starts_with($row['date'], $month),
        );
        $others = array_diff_key($days, $inside);
        $value = fn ($row) => $metric === 'me_nm'
            ? self::mainEngine($row) / $row['nm']
            : ($row['fuel_mfo'] / $row['hours']) * 24;
        $speed = fn ($row) => $row['nm'] / $row['hours'];
        $ratios = [];
        foreach ($inside as $day) {
            $near = array_map(
                $value,
                array_filter(
                    $others,
                    fn ($other) => abs($speed($other) - $speed($day)) <= 0.5,
                ),
            );
            if (count($near) >= 3 && self::median($near) > 0) {
                $ratios[] = $value($day) / self::median($near) - 1;
            }
        }
        if (count($ratios) < 3) {
            return self::sparse($side);
        }
        $pct = 100 * self::median($ratios);
        if (abs($pct) < 5) {
            [$now, $usual] = [
                array_sum(array_map($speed, $inside)) / count($inside),
                array_sum(array_map($speed, $others)) / count($others),
            ];

            return [
                'kind' => 'kecepatan',
                'pct' => $pct,
                'text' => 'di '.
                    $side.
                    ' kisaran normal, '.
                    (($side === 'atas') === ($now < $usual) ? 'padahal' : 'karena').
                    ' kapal berlayar lebih '.
                    ($now < $usual ? 'lambat' : 'cepat').
                    ' (rata-rata '.
                    self::num($now, 1).
                    ' knot, sedangkan bulan lain '.
                    self::num($usual, 1).
                    ' knot)',
            ];
        }

        return [
            'kind' => $pct > 0 ? 'boros' : 'hemat',
            'pct' => $pct,
            'text' => 'kapal '.
                self::num(abs($pct), 0).
                '% lebih '.
                ($pct > 0 ? 'boros' : 'hemat').
                ' dari hari lain dengan kecepatan sama',
        ];
    }

    private static function hsdMeaning(
        array $rows,
        string $month,
        string $side,
        ?array $hsd = null,
    ): array {
        // HSD per hari = HSD mesin bantu, jadi semua hari ber-HSD sah ikut, termasuk hari mesin utama ganti BBM.
        $days = array_filter(
            $rows,
            fn ($row) => $row['in_period'] &&
                $row['fuel_ok'] &&
                ($row['hsd_ok'] ?? true) &&
                ($row['reefer_ok'] ?? true),
        );
        $inside = array_filter(
            $days,
            fn ($row) => str_starts_with($row['date'], $month),
        );
        $others = array_diff_key($days, $inside);
        if ($inside === [] || $others === []) {
            return self::sparse($side);
        }
        $aux = fn ($row) => FuelRates::auxHsd($row, $hsd);
        [$most, $usualMost] = [
            max(array_column($inside, 'reefers')),
            max(array_column($others, 'reefers')),
        ];
        if ($side === 'atas' && $most > $usualMost) {
            return [
                'kind' => 'reefer',
                'pct' => null,
                'text' => 'HSD naik karena reefer lebih banyak (sampai '.
                    $most.
                    ', sedangkan bulan lain paling banyak '.
                    $usualMost.
                    ')',
            ];
        }
        $ratios = [];
        foreach ($inside as $day) {
            $near = array_map(
                $aux,
                array_filter(
                    $others,
                    fn ($other) => abs($other['reefers'] - $day['reefers']) <= 1,
                ),
            );
            if (count($near) >= 3 && self::median($near) > 0) {
                $ratios[] = $aux($day) / self::median($near) - 1;
            }
        }
        if (count($ratios) < 3) {
            return self::sparse($side);
        }
        $pct = 100 * self::median($ratios);
        if (abs($pct) < 10) {
            return [
                'kind' => 'reefer',
                'pct' => $pct,
                'text' => 'HSD '.
                    ($side === 'atas' ? 'lebih tinggi' : 'lebih rendah').
                    ', sesuai jumlah reefer yang dibawa',
            ];
        }

        return [
            'kind' => $pct > 0 ? 'boros' : 'hemat',
            'pct' => $pct,
            'text' => 'HSD mesin bantu '.
                self::num(abs($pct), 0).
                '% lebih '.
                ($pct > 0 ? 'boros' : 'hemat').
                ' dari hari lain dengan jumlah reefer sama',
        ];
    }

    private static function sparse(string $side): array
    {
        return [
            'kind' => 'sedikit',
            'pct' => null,
            'text' => 'angkanya di '.
                $side.
                ' kisaran normal, tetapi hari pembandingnya terlalu sedikit untuk mencari sebabnya',
        ];
    }

    private static function num(float $value, int $decimals): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    /**
     * Beda BBM M/E per NM (MFO + HSD mesin utama) antar-rute, diuji di tingkat pelayaran: label rute diacak antar-pelayaran PERMUTATIONS kali.
     * Null bila kurang dari 2 rute yang masing-masing punya 2 pelayaran dengan BBM dan jarak sah. rates = L/NM tiap pelayaran
     * yang ikut diuji, untuk titik grafik rute.
     *
     * @return ?array{p: float, spread_pct: float, routes: list<array{route: string, per_nm: float, passages: int, rates: list<float>}>}
     */
    public static function routes(array $routes, int $seed): ?array
    {
        [$labels, $litres, $miles, $perPassage] = [[], [], [], []];
        foreach ($routes as $route) {
            $passages = [];
            foreach ($route['items'] as $passage) {
                $valid = array_filter(
                    $passage['rows'],
                    fn ($row) => $row['fuel_ok'] &&
                        $row['distance_ok'] &&
                        $row['nm'] > 0 &&
                        self::mainEngine($row) > 0,
                );
                if (
                    ($nm = array_sum(array_column($valid, 'nm'))) > 0 &&
                    array_sum(array_column($valid, 'hours')) >=
                        self::MIN_PASSAGE_HOURS
                ) {
                    $passages[] = [
                        array_sum(
                            array_map(
                                fn ($row) => self::mainEngine($row),
                                $valid,
                            ),
                        ),
                        $nm,
                    ];
                }
            }
            if (
                count($passages) >= 2 &&
                array_sum(array_column($passages, 0)) > 0
            ) {
                $name =
                    ($route['origin'] ?: 'asal tidak tertulis').
                    ' → '.
                    ($route['destination'] ?: 'tujuan tidak tertulis');
                foreach ($passages as [$fuelLitres, $nm]) {
                    [$labels[], $litres[], $miles[], $perPassage[$name][]] = [
                        $name,
                        $fuelLitres,
                        $nm,
                        $fuelLitres / $nm,
                    ];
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
            $hits +=
                $spread($randomizer->shuffleArray($labels)) >= $actual - 1e-12
                    ? 1
                    : 0;
        }
        $rates = self::groupRates($labels, $litres, $miles);
        arsort($rates);
        $count = array_count_values($labels);

        return [
            'p' => ($hits + 1) / (self::PERMUTATIONS + 1),
            'spread_pct' => 100 * $actual,
            'routes' => array_map(
                fn (string $name) => [
                    'route' => $name,
                    'per_nm' => $rates[$name],
                    'passages' => $count[$name],
                    'rates' => $perPassage[$name],
                ],
                array_keys($rates),
            ),
        ];
    }

    /**
     * HSD A/E (L per laporan = per hari) menurut jumlah reefer: titik tiap laporan, rata-rata tiap kelompok 5 reefer (0, 1–5, 6–10, …;
     * jumlah ÷ jumlah), dan kemiringan garis lurus kuadrat terkecil dengan nilai p permutasi satu arah bila ada cukup hari ber-reefer.
     * Hanya HSD A/E (usul mentor), bukan boiler atau genset, dan hanya laporan berlayar 20–25 jam: laporan pendek (hari berangkat atau tiba)
     * hanya memuat HSD sebagian hari. Titik, kelompok, dan rata-rata memakai semua laporan itu; hanya garis lurus yang meninggalkan laporan dengan HSD A/E jauh di atas kebiasaan
     * (di atas Q3 + 3 × IQR, pagar Tukey), supaya satu isian keliru tidak membelokkan garis; jumlahnya dilaporkan. Juga jumlah A/E yang jalan
     * per laporan (isian "ae" laporan; null = tidak tertulis) dan rata-rata jam paralel bila 2 A/E atau lebih.
     *
     * @return ?array{points: list<array{date: string, x: int, y: float, ae: ?int, parallel: ?float}>, bins: list<array{label: string, from: int, to: int, days: int, mean: float}>,
     *     slope: ?float, p: ?float, days: int, line_days: int, reefer_days: int, excluded: int, mean: float, ae: list<array{running: ?int, reports: int, parallel_hours: ?float}>}
     *     null bila tidak ada laporan sah atau A/E tidak memakai HSD sama sekali
     */
    public static function reefer(array $rows, int $seed): ?array
    {
        $all = array_values(
            array_filter(
                $rows,
                fn ($row) => self::fullDay($row) &&
                    ($row['hsd_ok'] ?? true) &&
                    ($row['reefer_ok'] ?? true),
            ),
        );
        $hsd = array_map(fn ($row) => (float) ($row['fuel_ae_hsd'] ?? 0), $all);
        if (array_sum($hsd) <= 0) {
            return null;
        }
        [$q1, $q3] = [self::quantile($hsd, 0.25), self::quantile($hsd, 0.75)];
        $days = array_values(
            array_filter(
                $all,
                fn ($row) => $row['fuel_ae_hsd'] <= $q3 + 3 * ($q3 - $q1),
            ),
        );
        $x = array_map(fn ($row) => (int) $row['reefers'], $days);
        $y = array_map(fn ($row) => (float) $row['fuel_ae_hsd'], $days);
        $reeferDays = count(array_filter($x, fn ($value) => $value > 0));
        [$slope, $p] = [null, null];
        if (
            $reeferDays >= self::MIN_REEFER_DAYS &&
            count(array_unique($x)) >= 5
        ) {
            $slope = self::line($x, $y)[0];
            $randomizer = new Randomizer(new Mt19937($seed));
            $hits = 0;
            for ($i = 0; $i < self::PERMUTATIONS; $i++) {
                $hits +=
                    self::line($randomizer->shuffleArray($x), $y)[0] >= $slope
                        ? 1
                        : 0;
            }
            $p = ($hits + 1) / (self::PERMUTATIONS + 1);
        }
        $bins = [];
        foreach ($all as $i => $row) {
            $bins[
                $row['reefers'] === 0
                    ? 0
                    : intdiv($row['reefers'] - 1, 5) * 5 + 1
            ][] = $hsd[$i];
        }
        ksort($bins);
        // A/E yang jalan dari semua laporan dalam periode, sama dengan strip A/E per jumlah reefer.
        $running = [];
        foreach (array_filter($rows, fn ($row) => $row['in_period']) as $row) {
            $running[$row['ae_running'] ?? 'none'][] =
                $row['ae_parallel_hours'] ?? null;
        }
        uksort(
            $running,
            fn ($a, $b) => ($a === 'none') <=> ($b === 'none') ?: $b <=> $a,
        );

        return [
            'points' => array_map(
                fn ($row) => [
                    'date' => $row['date'],
                    'x' => (int) $row['reefers'],
                    'y' => (float) $row['fuel_ae_hsd'],
                    'ae' => $row['ae_running'] ?? null,
                    'parallel' => $row['ae_parallel_hours'] ?? null,
                ],
                $all,
            ),
            'bins' => array_map(
                fn (int $from, array $values) => [
                    'label' => $from === 0 ? '0' : $from.'–'.($from + 4),
                    'from' => $from,
                    'to' => $from === 0 ? 0 : $from + 4,
                    'days' => count($values),
                    'mean' => array_sum($values) / count($values),
                ],
                array_keys($bins),
                $bins,
            ),
            'slope' => $slope,
            'p' => $p,
            'days' => count($all),
            'line_days' => count($days),
            'reefer_days' => $reeferDays,
            'excluded' => count($all) - count($days),
            'mean' => array_sum($hsd) / count($hsd),
            'ae' => array_map(
                function ($key, array $hours) {
                    $parallel = array_values(
                        array_filter($hours, fn ($value) => $value !== null),
                    );

                    return [
                        'running' => $key === 'none' ? null : (int) $key,
                        'reports' => count($hours),
                        'parallel_hours' => $key !== 'none' && $key >= 2 && $parallel !== []
                                ? array_sum($parallel) / count($parallel)
                                : null,
                    ];
                },
                array_keys($running),
                $running,
            ),
        ];
    }

    /**
     * A/E menurut jumlah reefer, dari semua laporan dalam periode yang mengisi "ae" (tanpa laporan yang jumlah reefernya salah ketik):
     * reefer terbanyak tanpa paralel (ae = 1) dan saat paralel (ae ≥ 2), dengan tanggal terakhirnya. HSD A/E per hari 1 A/E dan 2 A/E dari
     * laporan berlayar 20–25 jam (laporan pendek hanya memuat BBM sebagian hari); HSD A/E 0 L tidak tercatat, jadi tidak dihitung.
     * HSD per reefer = HSD A/E ÷ reefer pada laporan yang membawa reefer. "Lebih" = hari 2 A/E padahal reefernya tidak lebih dari yang
     * pernah ditangani 1 A/E, dibanding rata-rata hari 1 A/E.
     *
     * @return ?array{single: array{max: ?int, max_date: ?string, reports: int},
     *     double: array{max: ?int, max_date: ?string, reports: int},
     *     groups: list<array{label: string, reports: int, single: int, double: int, parallel_hours: ?float}>,
     *     points: list<array{date: string, x: int, ae: int, parallel: ?float}>, typos: list<array{date: string, reefers: int}>,
     *     fuel: array{1: array, 2: array, hsd_share: ?float, extra: ?array{limit: int, reports: int, per_day: float, total: float}}}
     */
    public static function aeByReefer(array $rows): ?array
    {
        $known = array_values(
            array_filter(
                $rows,
                fn ($row) => $row['in_period'] &&
                    ($row['ae_running'] ?? null) !== null &&
                    ($row['reefer_ok'] ?? true),
            ),
        );
        if ($known === []) {
            return null;
        }
        $typos = array_values(
            array_map(
                fn ($row) => [
                    'date' => $row['date'],
                    'reefers' => (int) $row['reefers'],
                ],
                array_filter(
                    $rows,
                    fn ($row) => $row['in_period'] &&
                        ! ($row['reefer_ok'] ?? true),
                ),
            ),
        );
        $single = array_values(
            array_filter($known, fn ($row) => $row['ae_running'] === 1),
        );
        [$max, $maxDate] = self::mostReefers($single);
        $grouped = [];
        foreach ($known as $row) {
            $grouped[
                $row['reefers'] === 0
                    ? 0
                    : intdiv($row['reefers'] - 1, 5) * 5 + 1
            ][] = $row;
        }
        ksort($grouped);
        $groups = [];
        foreach ($grouped as $from => $list) {
            $double = array_values(
                array_filter($list, fn ($row) => $row['ae_running'] >= 2),
            );
            $hours = array_values(
                array_filter(
                    array_column($double, 'ae_parallel_hours'),
                    fn ($value) => $value !== null,
                ),
            );
            $groups[] = [
                'label' => $from === 0 ? '0' : $from.'–'.($from + 4),
                'reports' => count($list),
                'single' => count($list) - count($double),
                'double' => count($double),
                'parallel_hours' => $hours === [] ? null : array_sum($hours) / count($hours),
            ];
        }
        $double = array_values(
            array_filter($known, fn ($row) => $row['ae_running'] >= 2),
        );
        [$doubleMax, $doubleDate] = self::mostReefers($double);
        // Bagian HSD dari BBM A/E: bila A/E juga memakai MFO (pola KLE, MYA, APE), HSD saja tidak mewakili A/E; halaman membandingkan bila HSD ≥ 90%.
        $sailing = array_filter(
            $known,
            fn ($row) => self::fullDay($row) && ($row['hsd_ok'] ?? true),
        );
        $aeTotal =
            array_sum(array_column($sailing, 'fuel_ae_hsd')) +
            array_sum(array_column($sailing, 'fuel_ae_mfo'));
        $days = array_values(
            array_filter(
                $known,
                fn ($row) => self::fullDay($row) &&
                    ($row['hsd_ok'] ?? true) &&
                    ($row['fuel_ae_hsd'] ?? 0) > 0,
            ),
        );
        $mean = fn (array $list, string $key) => $list === []
            ? null
            : array_sum(array_column($list, $key)) / count($list);
        $fuel = [];
        foreach ([1, 2] as $count) {
            $list = array_values(
                array_filter(
                    $days,
                    fn ($row) => ($row['ae_running'] >= 2 ? 2 : 1) === $count,
                ),
            );
            $carrying = array_values(
                array_filter($list, fn ($row) => $row['reefers'] > 0),
            );
            $fuel[$count] = [
                'reports' => count($list),
                'mean' => $mean($list, 'fuel_ae_hsd'),
                'parallel_hours' => $count === 2
                        ? $mean(
                            array_filter(
                                $list,
                                fn ($row) => ($row['ae_parallel_hours'] ??
                                    null) !==
                                    null,
                            ),
                            'ae_parallel_hours',
                        )
                        : null,
                'reefer_reports' => count($carrying),
                'reefers' => $mean($carrying, 'reefers'),
                'per_reefer' => $carrying === []
                        ? null
                        : array_sum(array_column($carrying, 'fuel_ae_hsd')) /
                            array_sum(array_column($carrying, 'reefers')),
            ];
        }
        $fuel['hsd_share'] =
            $aeTotal > 0
                ? array_sum(array_column($sailing, 'fuel_ae_hsd')) / $aeTotal
                : null;
        $fuel['extra'] = self::parallelExtra($days, $max);

        return [
            'single' => [
                'max' => $max,
                'max_date' => $maxDate,

                'reports' => count($single),
            ],
            'double' => [
                'max' => $doubleMax,
                'max_date' => $doubleDate,

                'reports' => count($double),
            ],

            'groups' => $groups,
            'points' => array_map(
                fn ($row) => [
                    'date' => $row['date'],
                    'x' => (int) $row['reefers'],
                    'ae' => $row['ae_running'],
                    'parallel' => $row['ae_parallel_hours'] ?? null,
                ],
                $known,
            ),
            'typos' => $typos,
            'fuel' => $fuel,
        ];
    }

    /**
     * HSD A/E tambahan saat 2 A/E paralel padahal reefernya tidak lebih banyak dari yang pernah ditangani 1 A/E ($limit).
     * Hanya hari paralel seharian (sedikitnya FULL_PARALLEL_HOURS jam): paralel beberapa jam (biasanya saat manuver) memakai HSD A/E
     * hampir sama dengan hari 1 A/E. Tiap hari dibanding rata-rata hari 1 A/E di kelompok reefer yang sama (0 | 1–5 | 6–10 …),
     * karena beban reefer ikut menaikkan HSD A/E; kelompok dengan kurang dari MIN_SAME_LOAD_DAYS hari 1 A/E tidak punya pembanding.
     * $days = laporan berlayar 20–25 jam ber-HSD A/E sah.
     *
     * @return ?array{limit: int, long: int, short: int, reports: int, fuel: ?float, base: ?float, per_day: ?float, total: ?float,
     *     pct: ?float, parallel_hours: ?float, reefers_min: ?int, reefers_max: ?int, date: ?string} null bila tidak ada hari 2 A/E dengan reefer ≤ $limit
     */
    private static function parallelExtra(array $days, ?int $limit): ?array
    {
        if ($limit === null) {
            return null;
        }
        // Kunci kelompok = reefer terkecilnya, sama dengan kelompok grafik reefer: 0, 1 (1–5), 6 (6–10), …
        $group = fn (array $row) => $row['reefers'] === 0
            ? 0
            : intdiv($row['reefers'] - 1, 5) * 5 + 1;
        $handled = array_filter(
            $days,
            fn ($row) => $row['ae_running'] >= 2 && $row['reefers'] <= $limit,
        );
        if ($handled === []) {
            return null;
        }
        $long = array_filter(
            $handled,
            fn ($row) => ($row['ae_parallel_hours'] ?? 0) >=
                self::FULL_PARALLEL_HOURS,
        );
        $base = [];
        foreach ($days as $row) {
            if ($row['ae_running'] === 1) {
                $base[$group($row)][] = $row['fuel_ae_hsd'];
            }
        }
        $compared = array_values(
            array_filter(
                $long,
                fn ($row) => count($base[$group($row)] ?? []) >=
                    self::MIN_SAME_LOAD_DAYS,
            ),
        );
        $baseOf = fn (array $row) => array_sum($base[$group($row)]) /
            count($base[$group($row)]);
        $n = count($compared);
        $fuelMean = $n
            ? array_sum(array_column($compared, 'fuel_ae_hsd')) / $n
            : null;
        $baseMean = $n ? array_sum(array_map($baseOf, $compared)) / $n : null;

        return [
            'limit' => $limit,
            'long' => count($long),
            'short' => count($handled) - count($long),
            'reports' => $n,
            'fuel' => $fuelMean,
            'base' => $baseMean,
            'per_day' => $n ? $fuelMean - $baseMean : null,
            'total' => $n ? ($fuelMean - $baseMean) * $n : null,
            'pct' => $n && $baseMean > 0
                ? (100 * ($fuelMean - $baseMean)) / $baseMean
                : null,
            'parallel_hours' => $n
                ? array_sum(array_column($compared, 'ae_parallel_hours')) / $n
                : null,
            'reefers_min' => $n
                ? min(array_column($compared, 'reefers'))
                : null,
            'reefers_max' => $n
                ? max(array_column($compared, 'reefers'))
                : null,
            // Bila hanya satu hari, halaman menyebut tanggal dan jam paralelnya.
            'date' => $n === 1 ? $compared[0]['date'] : null,
        ];
    }

    /** @return array{0: ?int, 1: ?string} reefer terbanyak dan tanggal terakhirnya */
    private static function mostReefers(array $rows): array
    {
        $max =
            $rows === []
                ? null
                : max(array_map(fn ($row) => (int) $row['reefers'], $rows));
        $date = null;
        foreach ($rows as $row) {
            $date = (int) $row['reefers'] === $max ? $row['date'] : $date;
        }

        return [$max, $date];
    }

    /**
     * Angka 95% reefer untuk 1 A/E dan 2 A/E paralel, dengan maksimumnya sebagai pembanding; laporan reefer salah ketik tidak ikut.
     *
     * @return ?array{single: array{p95: ?int, max: ?int, reports: int}, double: array{p95: ?int, max: ?int, reports: int}}
     */
    public static function aeP95(array $rows): ?array
    {
        $known = array_filter(
            $rows,
            fn ($row) => $row['in_period'] &&
                ($row['ae_running'] ?? null) !== null &&
                ($row['reefer_ok'] ?? true),
        );
        if ($known === []) {
            return null;
        }
        $summary = function (callable $keep) use ($known) {
            $reefers = array_values(
                array_map(
                    fn ($row) => (int) $row['reefers'],
                    array_filter($known, $keep),
                ),
            );

            return [
                'p95' => self::usualReefers($reefers),
                'max' => $reefers === [] ? null : max($reefers),
                'reports' => count($reefers),
            ];
        };

        return [
            'single' => $summary(fn ($row) => $row['ae_running'] === 1),
            'double' => $summary(fn ($row) => $row['ae_running'] >= 2),
        ];
    }

    /** Angka 95%: 95% laporan membawa reefer sebanyak ini atau kurang, jadi satu hari ganjil tidak menaikkannya. */
    public static function usualReefers(array $reefers): ?int
    {
        return $reefers === []
            ? null
            : (int) floor(self::quantile(array_map('intval', $reefers), 0.95));
    }

    /**
     * Persen jam layar per knot, speed dibulatkan ke knot terdekat (10 knot = 9,5 sampai di bawah 10,5; 9,9 termasuk 10), dari laporan
     * dalam periode yang speed-nya lolos pemeriksaan dan jamnya sah. Knot kosong di antara yang terendah dan tertinggi tetap ada dengan 0%;
     * ujung yang tiap knotnya di bawah 1% (dua knot atau lebih) digabung ("≤ 6", "≥ 14"), supaya satu laporan janggal tidak membuat deretan 0%.
     *
     * @return list<array{label: string, low: ?float, high: ?float, hours: float, share: float}> low ≤ speed < high; null = ujung terbuka
     */
    public static function speedShare(array $rows): array
    {
        $hours = [];
        foreach ($rows as $row) {
            if (
                $row['in_period'] &&
                $row['speed_used'] !== null &&
                $row['hours_ok'] &&
                $row['hours'] > 0
            ) {
                $knot = (int) round($row['speed_used']);
                $hours[$knot] = ($hours[$knot] ?? 0.0) + (float) $row['hours'];
            }
        }
        if ($hours === []) {
            return [];
        }
        $total = array_sum($hours);
        $bins = array_map(
            fn (int $from) => [
                'label' => (string) $from,
                'from' => $from,
                'low' => $from - 0.5,
                'high' => $from + 0.5,
                'hours' => $hours[$from] ?? 0.0,
                'share' => (100 * ($hours[$from] ?? 0.0)) / $total,
            ],
            range(min(array_keys($hours)), max(array_keys($hours))),
        );
        $main = array_keys(array_filter($bins, fn ($bin) => $bin['share'] >= 1));
        if ($main === []) {
            return array_map(
                fn ($bin) => array_diff_key($bin, ['from' => 0]),
                $bins,
            );
        }
        [$first, $last] = [min($main), max($main)];
        $fold = fn (
            array $part,
            string $label,
            ?float $low,
            ?float $high,
        ) => count($part) < 2
            ? $part
            : [
                [
                    'label' => $label,
                    'low' => $low,
                    'high' => $high,
                    'hours' => array_sum(array_column($part, 'hours')),
                    'share' => array_sum(array_column($part, 'share')),
                ],
            ];

        return array_map(fn ($bin) => array_diff_key($bin, ['from' => 0]), [
            ...$fold(
                array_slice($bins, 0, $first),
                '≤ '.($bins[$first]['from'] - 1),
                null,
                $bins[$first]['low'],
            ),
            ...array_slice($bins, $first, $last - $first + 1),
            ...$fold(
                array_slice($bins, $last + 1),
                '≥ '.($bins[$last]['from'] + 1),
                $bins[$last]['high'],
                null,
            ),
        ]);
    }

    /**
     * Tren propeller slip (%) per bulan dari laporan At Sea dalam periode yang speed dan jam layarnya sah.
     * Laporan saat kapal berhenti (speed 0 / slip 100%) atau nilai ekstrem di luar (-100%, 100%) tidak ikut dihitung.
     * Nilai tiap bulan dan garis tengah periode memakai nilai tengah (median), supaya satu salah ketik RPM tidak menggeser tren.
     *
     * @param  array  $rows  baris AtSeaAssessment dalam periode
     * @param  array  $months  daftar bulan dari VesselPassages::forVessel()['months'] (opsional)
     * @return ?array{median: float, mean: float, min: float, max: float, reports: int,
     *     points: list<array{month: string, value: ?float, mean: ?float, min: ?float, max: ?float, reports: int}>}
     */
    public static function propSlip(array $rows, array $months = []): ?array
    {
        $valid = [];
        $byMonth = [];
        foreach ($rows as $row) {
            if (
                ! empty($row['in_period']) &&
                ($row['speed_used'] ?? null) !== null &&
                ! empty($row['hours_ok']) &&
                ($row['hours'] ?? 0) > 0 &&
                ($row['prop_slip'] ?? null) !== null &&
                $row['prop_slip'] > -100.0 &&
                $row['prop_slip'] < 100.0
            ) {
                $slip = (float) $row['prop_slip'];
                $valid[] = $slip;
                $byMonth[substr((string) $row['date'], 0, 7)][] = $slip;
            }
        }
        if ($valid === []) {
            return null;
        }
        $monthKeys = array_values(
            array_unique(
                array_merge(array_column($months, 'month'), array_keys($byMonth)),
            ),
        );
        sort($monthKeys);

        $points = [];
        foreach ($monthKeys as $month) {
            $values = $byMonth[$month] ?? [];
            $count = count($values);
            $points[] = [
                'month' => $month,
                'value' => $count >= self::MIN_MONTH_REPORTS
                        ? self::median($values)
                        : null,
                'mean' => $count > 0 ? array_sum($values) / $count : null,
                'min' => $count > 0 ? min($values) : null,
                'max' => $count > 0 ? max($values) : null,
                'reports' => $count,
            ];
        }

        return [
            'median' => self::median($valid),
            'mean' => array_sum($valid) / count($valid),
            'min' => min($valid),
            'max' => max($valid),
            'reports' => count($valid),
            'points' => $points,
        ];
    }

    /**
     * Performa mesin utama & turbocharger dari laporan harian At Sea dalam periode:
     * 1. T/C RPM vs M/E Load (%) terpisah untuk T/C No. 1 (me_tc_rpm) & T/C No. 2 (me_tc_no2_rpm) + rasio harian M/E Load ÷ T/C RPM.
     * 2. T/C RPM vs Scavenge Air Pressure (bar) terpisah untuk T/C No. 1 & T/C No. 2 + rasio harian Scav Air Press ÷ T/C RPM.
     * 3. Tren M/E Exhaust Temp (°C) harian Min & Max dari exh_me_temp_unit_min_max.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{
     *     tc_load: array{tc1: ?array<string, mixed>, tc2: ?array<string, mixed>},
     *     tc_scav: array{tc1: ?array<string, mixed>, tc2: ?array<string, mixed>},
     *     exhaust_temp: ?array<string, mixed>
     * }
     */
    public static function enginePerformance(array $rows): array
    {
        $inPeriod = array_values(array_filter(
            $rows,
            fn (array $row): bool => ! empty($row['in_period']),
        ));
        usort($inPeriod, fn (array $a, array $b): int => [$a['date'], $a['id'] ?? 0] <=> [$b['date'], $b['id'] ?? 0]);

        return [
            'tc_load' => [
                'tc1' => self::tcScatterSeries($inPeriod, 'me_tc_rpm', 'load_me_ind', 120.0, ['sea_state', 'wind_direction', 'force_wind_direction']),
                'tc2' => self::tcScatterSeries($inPeriod, 'me_tc_no2_rpm', 'load_me_ind', 120.0, ['sea_state', 'wind_direction', 'force_wind_direction']),
            ],
            'tc_scav' => [
                'tc1' => self::tcScatterSeries($inPeriod, 'me_tc_rpm', 'scav_air_press', 10.0, ['scav_air_temp', 'sea_state', 'wind_direction', 'force_wind_direction']),
                'tc2' => self::tcScatterSeries($inPeriod, 'me_tc_no2_rpm', 'scav_air_press', 10.0, ['scav_air_temp', 'sea_state', 'wind_direction', 'force_wind_direction']),
            ],
            'exhaust_temp' => self::exhaustTempSeries($inPeriod),
        ];
    }

    /**
     * Seri scatter + rasio harian (Y ÷ X) untuk satu unit turbocharger terhadap metrik mesin (M/E Load atau Scavenge Air Pressure).
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $extraKeys
     * @return ?array{
     *     points: list<array<string, mixed>>,
     *     reports: int,
     *     tc_rpm_median: float,
     *     y_median: float,
     *     ratio_median: float,
     *     ratio_mean: float,
     *     ratio_min: float,
     *     ratio_max: float,
     *     regression: ?array{slope: float, intercept: float, r: ?float}
     * }
     */
    private static function tcScatterSeries(array $rows, string $rpmKey, string $yKey, float $yMax, array $extraKeys = []): ?array
    {
        $points = [];
        $xs = [];
        $ys = [];
        $ratios = [];
        foreach ($rows as $row) {
            $rpm = $row[$rpmKey] ?? null;
            $y = $row[$yKey] ?? null;
            if (! is_numeric($rpm) || ! is_numeric($y)) {
                continue;
            }
            $rpm = (float) $rpm;
            $y = (float) $y;
            if ($rpm <= 0.0 || $y <= 0.0 || $y > $yMax) {
                continue;
            }
            $ratio = $y / $rpm;
            $point = [
                'date' => (string) $row['date'],
                'x' => $rpm,
                'y' => $y,
                'ratio' => $ratio,
            ];
            foreach ($extraKeys as $extraKey) {
                $point[$extraKey] = $row[$extraKey] ?? null;
            }
            $points[] = $point;
            $xs[] = $rpm;
            $ys[] = $y;
            $ratios[] = $ratio;
        }
        if ($points === []) {
            return null;
        }

        $regression = null;
        if (count($points) >= 3 && max($xs) - min($xs) > 1e-9) {
            [$slope, $intercept] = self::line($xs, $ys);
            $meanX = array_sum($xs) / count($xs);
            $meanY = array_sum($ys) / count($ys);
            [$sxy, $sxx, $syy] = [0.0, 0.0, 0.0];
            foreach ($xs as $i => $xVal) {
                $dx = $xVal - $meanX;
                $dy = $ys[$i] - $meanY;
                $sxy += $dx * $dy;
                $sxx += $dx * $dx;
                $syy += $dy * $dy;
            }
            $r = $sxx > 0.0 && $syy > 1e-12 ? $sxy / sqrt($sxx * $syy) : null;
            $regression = ['slope' => $slope, 'intercept' => $intercept, 'r' => $r];
        }

        return [
            'points' => $points,
            'reports' => count($points),
            'tc_rpm_median' => self::median($xs),
            'y_median' => self::median($ys),
            'ratio_median' => self::median($ratios),
            'ratio_mean' => array_sum($ratios) / count($ratios),
            'ratio_min' => min($ratios),
            'ratio_max' => max($ratios),
            'regression' => $regression,
        ];
    }

    /**
     * Deret waktu harian suhu gas buang M/E (Min & Max per silinder dari exh_me_temp_unit_min_max).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return ?array{
     *     points: list<array{date: string, min: float, max: float, avg: float, spread: float, raw: ?string, load: ?float, tc1_rpm: ?float, tc2_rpm: ?float}>,
     *     reports: int,
     *     min_median: float,
     *     max_median: float,
     *     spread_median: float,
     *     spread_max: float,
     *     overall_min: float,
     *     overall_max: float,
     *     has_tc2: bool
     * }
     */
    private static function exhaustTempSeries(array $rows): ?array
    {
        $points = [];
        $mins = [];
        $maxs = [];
        $spreads = [];
        $hasTc2 = false;
        foreach ($rows as $row) {
            $min = $row['exh_me_temp_min'] ?? null;
            $max = $row['exh_me_temp_max'] ?? null;
            if (! is_numeric($min) || ! is_numeric($max)) {
                continue;
            }
            $min = (float) $min;
            $max = (float) $max;
            if ($min <= 0.0 || $max > 1000.0 || $max < $min) {
                continue;
            }
            $spread = $max - $min;
            $load = isset($row['load_me_ind']) && is_numeric($row['load_me_ind']) && (float) $row['load_me_ind'] > 0 && (float) $row['load_me_ind'] <= 120
                ? (float) $row['load_me_ind'] : null;
            $tc1 = isset($row['me_tc_rpm']) && is_numeric($row['me_tc_rpm']) && (float) $row['me_tc_rpm'] > 0
                ? (float) $row['me_tc_rpm'] : null;
            $tc2 = isset($row['me_tc_no2_rpm']) && is_numeric($row['me_tc_no2_rpm']) && (float) $row['me_tc_no2_rpm'] > 0
                ? (float) $row['me_tc_no2_rpm'] : null;
            if ($tc2 !== null) {
                $hasTc2 = true;
            }
            $points[] = [
                'date' => (string) $row['date'],
                'min' => $min,
                'max' => $max,
                'avg' => ($min + $max) / 2.0,
                'spread' => $spread,
                'raw' => isset($row['exh_me_temp_raw']) ? (string) $row['exh_me_temp_raw'] : null,
                'load' => $load,
                'tc1_rpm' => $tc1,
                'tc2_rpm' => $tc2,
            ];
            $mins[] = $min;
            $maxs[] = $max;
            $spreads[] = $spread;
        }
        if ($points === []) {
            return null;
        }

        return [
            'points' => $points,
            'reports' => count($points),
            'min_median' => self::median($mins),
            'max_median' => self::median($maxs),
            'spread_median' => self::median($spreads),
            'spread_max' => max($spreads),
            'overall_min' => min($mins),
            'overall_max' => max($maxs),
            'has_tc2' => $hasTc2,
        ];
    }

    /**
     * Menentukan apakah dua kapal memiliki spesifikasi serupa berdasarkan kesamaan kW dan DWT dalam toleransi ±10%.
     *
     * @param  array{power_kw?: ?float, dwt?: ?float}  $vessel
     * @param  array{power_kw?: ?float, dwt?: ?float}  $peer
     */
    public static function isComparablePeer(array $vessel, array $peer): bool
    {
        $vKw = $vessel['power_kw'] ?? null;
        $pKw = $peer['power_kw'] ?? null;
        $vDwt = $vessel['dwt'] ?? null;
        $pDwt = $peer['dwt'] ?? null;

        if ($vKw === null || $pKw === null || $vDwt === null || $pDwt === null) {
            return false;
        }
        if ($vKw <= 0.0 || $pKw <= 0.0 || $vDwt <= 0.0 || $pDwt <= 0.0) {
            return false;
        }

        $tolerance = self::PEER_SPEC_TOLERANCE + 1e-9;

        return abs($pKw / $vKw - 1.0) <= $tolerance
            && abs($pDwt / $vDwt - 1.0) <= $tolerance;
    }

    /**
     * Perbandingan antar-kapal spesifikasi serupa lintas fleet berdasarkan kesamaan kW & DWT (±10%):
     * 1. BBM M/E per NM (L/NM): dibandingkan terhadap median kapal serupa (kW & DWT ±10%, jenis BBM utama sama).
     * 2. Apparent Propeller Slip (%): dibandingkan terhadap median kapal serupa (kW & DWT ±10%).
     * Kapal tanpa data kW atau DWT, atau tanpa kapal pembanding serupa, tidak dipaksa dibandingkan.
     * Ambang mengacu pada MAN Energy Solutions (15% Sea Margin & 5% Light Running Margin), Carlton (2018:
     * apparent slip desain normal 5–15%), dan ISO 19030 (penyaringan data operasional).
     *
     * @param  list<array<string, mixed>>  $fleet
     * @param  array<string, array{power_kw?: ?float, dwt?: ?float}>  $specs
     * @return array<string, array<string, mixed>>
     */
    public static function fleetBenchmarks(array $fleet, array $specs = []): array
    {
        $members = [];
        foreach ($fleet as $row) {
            $id = strtoupper(trim((string) ($row['id'] ?? '')));
            if ($id === '') {
                continue;
            }
            $spec = $specs[$id] ?? ($specs[(string) $row['id']] ?? []);
            $rates = $row['rates'] ?? [];
            $meNm = $rates['per_nm']['me'] ?? null;
            $meReports = (int) ($rates['per_nm']['me_reports'] ?? 0);
            $powerKw = isset($spec['power_kw']) && (float) $spec['power_kw'] > 0
                ? (float) $spec['power_kw']
                : null;
            $dwt = isset($spec['dwt']) && (float) $spec['dwt'] > 0
                ? (float) $spec['dwt']
                : null;
            $propSlip = $row['prop_slip'] ?? null;
            $slipReports = is_array($propSlip) ? (int) ($propSlip['reports'] ?? 0) : 0;
            $slipMedian = is_array($propSlip) && isset($propSlip['median']) && $slipReports >= self::MIN_FLEET_BENCHMARK_REPORTS
                ? (float) $propSlip['median']
                : null;

            $members[] = [
                'id' => (string) $row['id'],
                'name' => (string) ($row['name'] ?? $row['id']),
                'fleet' => $row['fleet'] ?? null,
                'me_fuel' => FuelRates::meFuel($rates),
                'me_nm' => $meNm !== null ? (float) $meNm : null,
                'me_reports' => $meReports,
                'power_kw' => $powerKw,
                'dwt' => $dwt,
                'slip_median' => $slipMedian,
                'slip_reports' => $slipReports,
            ];
        }

        $results = [];
        foreach ($members as $v) {
            $basis = null;
            $basisLabel = null;
            $fuelValue = null;
            $fuelFleetMedian = null;
            $fuelPeerCount = 0;
            $fuelPeerIdSet = [];

            if ($v['me_nm'] !== null && $v['me_nm'] > 0 && $v['me_reports'] >= self::MIN_FLEET_BENCHMARK_REPORTS) {
                $classPeers = array_values(array_filter(
                    $members,
                    static fn (array $p): bool => $p['id'] === $v['id']
                        || ($p['me_fuel'] === $v['me_fuel']
                            && $p['me_nm'] !== null
                            && $p['me_nm'] > 0
                            && $p['me_reports'] >= self::MIN_FLEET_BENCHMARK_REPORTS
                            && self::isComparablePeer($v, $p)),
                ));

                if (count($classPeers) >= 2) {
                    $basis = 'l_nm';
                    $basisLabel = 'BBM M/E per NM';
                    $fuelValue = $v['me_nm'];
                    $fuelFleetMedian = self::median(array_column($classPeers, 'me_nm'));
                    $fuelPeerCount = count($classPeers);
                    foreach ($classPeers as $cp) {
                        $fuelPeerIdSet[$cp['id']] = true;
                    }
                }
            }

            $fuelPct = $fuelValue !== null && $fuelFleetMedian !== null && $fuelFleetMedian > 0
                ? 100.0 * ($fuelValue / $fuelFleetMedian - 1.0)
                : null;
            $fuelHigh = $fuelPct !== null && $fuelPct >= self::FLEET_SEA_MARGIN_PCT;

            $fleetSlipMedian = null;
            $slipPeerCount = 0;
            $slipPeerIdSet = [];

            if ($v['slip_median'] !== null) {
                $slipPeers = array_values(array_filter(
                    $members,
                    static fn (array $p): bool => $p['id'] === $v['id']
                        || ($p['slip_median'] !== null && self::isComparablePeer($v, $p)),
                ));

                if (count($slipPeers) >= 2) {
                    $fleetSlipMedian = self::median(array_column($slipPeers, 'slip_median'));
                    $slipPeerCount = count($slipPeers);
                    foreach ($slipPeers as $sp) {
                        $slipPeerIdSet[$sp['id']] = true;
                    }
                }
            }

            $comparableMembers = array_values(array_filter(
                $members,
                static fn (array $p): bool => $p['id'] === $v['id'] || self::isComparablePeer($v, $p),
            ));

            $peers = [];
            if (count($comparableMembers) >= 2 && $v['power_kw'] !== null && $v['dwt'] !== null) {
                usort($comparableMembers, static function (array $a, array $b) use ($v): int {
                    $aSelf = $a['id'] === $v['id'] ? 0 : 1;
                    $bSelf = $b['id'] === $v['id'] ? 0 : 1;

                    return [$aSelf, $a['id']] <=> [$bSelf, $b['id']];
                });

                foreach ($comparableMembers as $p) {
                    $isSelf = $p['id'] === $v['id'];
                    $peers[] = [
                        'id' => $p['id'],
                        'name' => $p['name'],
                        'fleet' => $p['fleet'],
                        'is_self' => $isSelf,
                        'power_kw' => (float) $p['power_kw'],
                        'dwt' => (float) $p['dwt'],
                        'kw_diff_pct' => $isSelf ? 0.0 : round(100.0 * ((float) $p['power_kw'] / $v['power_kw'] - 1.0), 1),
                        'dwt_diff_pct' => $isSelf ? 0.0 : round(100.0 * ((float) $p['dwt'] / $v['dwt'] - 1.0), 1),
                        'me_fuel' => $p['me_fuel'],
                        'me_nm' => $p['me_nm'],
                        'me_reports' => $p['me_reports'],
                        'slip_median' => $p['slip_median'],
                        'slip_reports' => $p['slip_reports'],
                        'in_fuel_benchmark' => isset($fuelPeerIdSet[$p['id']]),
                        'in_slip_benchmark' => isset($slipPeerIdSet[$p['id']]),
                    ];
                }
            }

            $fuelPeerIds = array_values(array_map(
                static fn (array $p): string => $p['id'],
                array_filter($peers, static fn (array $p): bool => ! $p['is_self'] && $p['in_fuel_benchmark']),
            ));
            $slipPeerIds = array_values(array_map(
                static fn (array $p): string => $p['id'],
                array_filter($peers, static fn (array $p): bool => ! $p['is_self'] && $p['in_slip_benchmark']),
            ));

            $slipDiffPt = $v['slip_median'] !== null && $fleetSlipMedian !== null
                ? $v['slip_median'] - $fleetSlipMedian
                : null;
            $slipHigh = $v['slip_median'] !== null
                && $slipDiffPt !== null
                && $v['slip_median'] > self::FLEET_DESIGN_SLIP_MAX_PCT
                && $slipDiffPt >= self::FLEET_LRM_SLIP_PT;
            $slipWithFuel = $slipHigh || ($v['slip_median'] !== null && $v['slip_median'] >= self::FLEET_SLIP_FOULING_ABS_PCT);

            $diagnosis = null;
            if ($fuelHigh || $slipHigh) {
                $pctStr = $fuelPct !== null ? self::num(abs($fuelPct), 0) : '';
                $valStr = $fuelValue !== null ? self::num($fuelValue, 1).' L/NM' : '';
                $medStr = $fuelFleetMedian !== null ? self::num($fuelFleetMedian, 1).' L/NM' : '';
                $slipStr = $v['slip_median'] !== null ? self::num($v['slip_median'], 1) : '';
                $fleetSlipStr = $fleetSlipMedian !== null ? self::num($fleetSlipMedian, 1) : '';
                $slipDiffAbsStr = $slipDiffPt !== null ? self::num(abs($slipDiffPt), 1) : '';
                $slipDiffSign = $slipDiffPt !== null ? ($slipDiffPt >= 0 ? '+' : '−').$slipDiffAbsStr : '';

                if ($fuelHigh && $slipWithFuel) {
                    $diagnosis = [
                        'kind' => 'fuel_slip',
                        'short' => 'L/NM & Slip tinggi',
                        'chip_detail' => 'L/NM +'.$pctStr.'% · Slip '.$slipStr.'%'.($slipDiffPt !== null ? ' ('.$slipDiffSign.' pt)' : ''),
                        'badge' => 'L/NM +'.$pctStr.'% & Slip '.$slipStr.'% di atas Kapal Serupa',
                        'text' => $basisLabel.' '.$valStr.' (+'.$pctStr.'% dari median kapal serupa kW & DWT ±10% '.$medStr.', '.$fuelPeerCount.' kapal) dan propeller slip '
                            .$slipStr.'%'.($slipDiffPt !== null ? ' ('.$slipDiffSign.' pt vs median kapal serupa '.$fleetSlipStr.'%, '.$slipPeerCount.' kapal)' : '')
                            .'. Dapat dipengaruhi rute/arus, beban, atau kondisi lambung & baling-baling.',
                    ];
                } elseif ($fuelHigh) {
                    $diagnosis = [
                        'kind' => 'fuel',
                        'short' => 'L/NM tinggi vs Kapal Serupa',
                        'chip_detail' => 'L/NM +'.$pctStr.'% vs Kapal Serupa',
                        'badge' => 'L/NM +'.$pctStr.'% di atas kapal serupa (kW & DWT ±10%)',
                        'text' => $basisLabel.' '.$valStr.' (+'.$pctStr.'% dari median kapal serupa kW & DWT ±10% '.$medStr.', '.$fuelPeerCount.' kapal)'
                            .($v['slip_median'] !== null ? ', dengan propeller slip '.$slipStr.'%.' : '.')
                            .' Perlu ditinjau profil kecepatan, rute, atau performa mesin.',
                    ];
                } else {
                    $diagnosis = [
                        'kind' => 'slip',
                        'short' => 'Slip tinggi vs Kapal Serupa',
                        'chip_detail' => 'Slip '.$slipStr.'% (+'.$slipDiffAbsStr.' pt vs Kapal Serupa)',
                        'badge' => 'Propeller slip '.$slipStr.'% (+'.$slipDiffAbsStr.' pt vs Kapal Serupa)',
                        'text' => 'Propeller slip '.$slipStr.'% (+'.$slipDiffAbsStr.' pt di atas median kapal serupa kW & DWT ±10% '.$fleetSlipStr
                            .'%, '.$slipPeerCount.' kapal), melewati batas normal 15% & margin 5 pt (MAN ES / Carlton). Dapat dipengaruhi cuaca/arus, muatan, kondisi lambung/baling-baling, atau kalibrasi pitch/RPM.',
                    ];
                }
            }

            $results[$v['id']] = [
                'power_kw' => $v['power_kw'],
                'dwt' => $v['dwt'],
                'me_fuel' => $v['me_fuel'],
                'basis' => $basis,
                'basis_label' => $basisLabel,
                'fuel_value' => $fuelValue,
                'fuel_fleet_median' => $fuelFleetMedian,
                'fuel_pct' => $fuelPct,
                'fuel_high' => $fuelHigh,
                'fuel_peer_count' => $fuelPeerCount,
                'fuel_peer_ids' => $fuelPeerIds,
                'slip_median' => $v['slip_median'],
                'fleet_slip_median' => $fleetSlipMedian,
                'slip_peer_count' => $slipPeerCount,
                'slip_peer_ids' => $slipPeerIds,
                'slip_diff_pt' => $slipDiffPt,
                'slip_high' => $slipHigh,
                'peers' => $peers,
                'diagnosis' => $diagnosis,
            ];
        }

        return $results;
    }

    /**
     * Perbandingan BBM M/E per NM per rute antar kapal spesifikasi serupa (kW & DWT ±10%) pada rute yang sama.
     * Setiap kapal dalam $peerVessels diasumsikan sudah terfilter sebagai rekan spesifikasi serupa.
     *
     * @param  array{
     *     id: string,
     *     name: string,
     *     fleet: ?string,
     *     power_kw: ?float,
     *     dwt: ?float,
     *     me_fuel: string,
     *     routes: array<string, array{origin: string, destination: string, me_nm: ?float, me_reports: int, passages: int, speed_median: ?float}>
     * }  $selfVessel
     * @param  list<array{
     *     id: string,
     *     name: string,
     *     fleet: ?string,
     *     power_kw: ?float,
     *     dwt: ?float,
     *     me_fuel: string,
     *     routes: array<string, array{origin: string, destination: string, me_nm: ?float, me_reports: int, passages: int, speed_median: ?float}>
     * }>  $peerVessels
     * @return array<string, array<string, mixed>>
     */
    public static function routePeerBenchmarks(array $selfVessel, array $peerVessels): array
    {
        $selfRoutes = $selfVessel['routes'] ?? [];
        if ($selfRoutes === [] || $peerVessels === []) {
            return [];
        }

        $selfFuel = (string) ($selfVessel['me_fuel'] ?? 'mfo');
        $benchmarks = [];

        foreach ($selfRoutes as $routeKey => $selfRoute) {
            $matchedPeers = [];
            foreach ($peerVessels as $peer) {
                if (($peer['id'] ?? '') === ($selfVessel['id'] ?? '')) {
                    continue;
                }
                if (isset($peer['routes'][$routeKey])) {
                    $matchedPeers[] = $peer;
                }
            }

            if ($matchedPeers === []) {
                continue;
            }

            $allEntries = array_merge([$selfVessel], $matchedPeers);
            $eligibleValues = [];
            $eligibleIds = [];
            $selfMeNm = isset($selfRoute['me_nm']) && (float) $selfRoute['me_nm'] > 0
                ? (float) $selfRoute['me_nm']
                : null;
            $selfReports = (int) ($selfRoute['me_reports'] ?? 0);
            $selfEligible = $selfMeNm !== null && $selfReports >= self::MIN_PEER_ROUTE_REPORTS;

            $vesselRows = [];
            foreach ($allEntries as $entry) {
                $isSelf = ($entry['id'] ?? '') === ($selfVessel['id'] ?? '');
                $r = $entry['routes'][$routeKey];
                $meNm = isset($r['me_nm']) && (float) $r['me_nm'] > 0 ? (float) $r['me_nm'] : null;
                $meReports = (int) ($r['me_reports'] ?? 0);
                $meFuel = (string) ($entry['me_fuel'] ?? 'mfo');
                $eligible = $selfEligible
                    && $meFuel === $selfFuel
                    && $meNm !== null
                    && $meReports >= self::MIN_PEER_ROUTE_REPORTS;

                if ($eligible) {
                    $eligibleValues[] = $meNm;
                    $eligibleIds[$entry['id']] = true;
                }

                $vesselRows[] = [
                    'id' => (string) $entry['id'],
                    'name' => (string) ($entry['name'] ?? $entry['id']),
                    'fleet' => $entry['fleet'] ?? null,
                    'is_self' => $isSelf,
                    'power_kw' => isset($entry['power_kw']) ? (float) $entry['power_kw'] : null,
                    'dwt' => isset($entry['dwt']) ? (float) $entry['dwt'] : null,
                    'me_fuel' => $meFuel,
                    'me_nm' => $meNm,
                    'me_reports' => $meReports,
                    'passages' => (int) ($r['passages'] ?? 0),
                    'speed_median' => isset($r['speed_median']) && $r['speed_median'] !== null ? (float) $r['speed_median'] : null,
                    'in_benchmark' => false,
                    'diff_pct' => null,
                ];
            }

            $peerMedian = count($eligibleValues) >= 2 ? self::median($eligibleValues) : null;
            $peerCount = $peerMedian !== null ? count($eligibleValues) : 0;

            foreach ($vesselRows as &$vr) {
                $vr['in_benchmark'] = $peerMedian !== null && isset($eligibleIds[$vr['id']]);
                if ($peerMedian !== null && $peerMedian > 0 && $vr['me_nm'] !== null) {
                    $vr['diff_pct'] = 100.0 * ($vr['me_nm'] / $peerMedian - 1.0);
                }
            }
            unset($vr);

            usort($vesselRows, static function (array $a, array $b): int {
                $aSelf = $a['is_self'] ? 0 : 1;
                $bSelf = $b['is_self'] ? 0 : 1;
                if ($aSelf !== $bSelf) {
                    return $aSelf <=> $bSelf;
                }
                $aHas = $a['me_nm'] !== null ? 0 : 1;
                $bHas = $b['me_nm'] !== null ? 0 : 1;
                if ($aHas !== $bHas) {
                    return $aHas <=> $bHas;
                }
                if ($a['me_nm'] !== null && $b['me_nm'] !== null && abs($a['me_nm'] - $b['me_nm']) > 1e-9) {
                    return $a['me_nm'] <=> $b['me_nm'];
                }

                return $a['id'] <=> $b['id'];
            });

            $peerIds = array_values(array_map(
                static fn (array $vr): string => $vr['id'],
                array_filter($vesselRows, static fn (array $vr): bool => ! $vr['is_self'] && $vr['in_benchmark']),
            ));
            sort($peerIds);

            $diffPct = $peerMedian !== null && $peerMedian > 0 && $selfMeNm !== null
                ? 100.0 * ($selfMeNm / $peerMedian - 1.0)
                : null;
            $origin = (string) ($selfRoute['origin'] ?? '');
            $destination = (string) ($selfRoute['destination'] ?? '');

            $benchmarks[$routeKey] = [
                'route_key' => $routeKey,
                'route_name' => ($origin !== '' ? $origin : 'asal tidak tertulis').' → '.($destination !== '' ? $destination : 'tujuan tidak tertulis'),
                'self_me_nm' => $selfMeNm,
                'self_reports' => $selfReports,
                'peer_median' => $peerMedian,
                'diff_pct' => $diffPct,
                'is_high' => $diffPct !== null && $diffPct >= self::FLEET_SEA_MARGIN_PCT,
                'peer_count' => $peerCount,
                'peer_ids' => $peerIds,
                'vessels' => $vesselRows,
            ];
        }

        return $benchmarks;
    }

    /** Kuantil dengan interpolasi linear (sama dengan bawaan numpy). */
    private static function quantile(array $values, float $q): float
    {
        sort($values);
        $position = (count($values) - 1) * $q;
        $lower = (int) floor($position);

        return $values[$lower] +
            ($position - $lower) *
                (($values[$lower + 1] ?? $values[$lower]) - $values[$lower]);
    }

    /**
     * Seberapa BBM M/E per jam (MFO + HSD mesin utama) ikut kecepatan laporan: kemiringan ln(L/jam) terhadap ln(knot) pada hari berlayar penuh.
     * Rumus baling-baling memakai 3; angka mendekati 0 berarti BBM per jam tidak berubah walau kecepatan laporan berubah.
     *
     * @return ?array{exponent: float, days: int}
     */
    public static function speed(array $rows): ?array
    {
        $days = array_values(
            array_filter(
                $rows,
                fn ($row) => self::fullDay($row) &&
                    self::mainEngine($row) > 0 &&
                    ($row['speed_used'] ?? 0) > 0,
            ),
        );
        $x = array_map(fn ($row) => log($row['speed_used']), $days);
        if (count($days) < self::MIN_FULL_DAYS || max($x) - min($x) < 1e-9) {
            return null;
        }

        return [
            'exponent' => self::line(
                $x,
                array_map(
                    fn ($row) => log(self::mainEngine($row) / $row['hours']),
                    $days,
                ),
            )[0],
            'days' => count($days),
        ];
    }

    /** BBM mesin utama satu laporan: MFO dan HSD dijumlah. */
    private static function mainEngine(array $row): float
    {
        return $row['fuel_me_mfo'] + $row['fuel_me_hsd'];
    }

    /** Laporan berlayar 20–25 jam dalam periode, dengan BBM dan jam yang sah. */
    public static function fullDay(array $row): bool
    {
        return $row['in_period'] &&
            $row['fuel_ok'] &&
            $row['hours_ok'] &&
            $row['hours'] >= 20 &&
            $row['hours'] <= 25;
    }

    /** @return array{0: float, 1: float} nilai yang paling sering dan porsinya */
    private static function mode(array $values): array
    {
        $counts = array_count_values(
            array_map(fn ($value) => (string) $value, $values),
        );
        arsort($counts);

        return [
            (float) array_key_first($counts),
            reset($counts) / count($values),
        ];
    }

    private static function median(array $values): float
    {
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2
            ? $values[$middle]
            : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    /** @return array{0: float, 1: float} kemiringan dan titik potong garis kuadrat terkecil */
    private static function line(array $x, array $y): array
    {
        [$meanX, $meanY] = [
            array_sum($x) / count($x),
            array_sum($y) / count($y),
        ];
        [$sxy, $sxx] = [0.0, 0.0];
        foreach ($x as $i => $value) {
            $sxy += ($value - $meanX) * ($y[$i] - $meanY);
            $sxx += ($value - $meanX) ** 2;
        }
        $slope = $sxx > 0 ? $sxy / $sxx : 0.0;

        return [$slope, $meanY - $slope * $meanX];
    }

    /** @return array<string, float> L/NM per rute dari rasio jumlah */
    private static function groupRates(
        array $labels,
        array $litres,
        array $miles,
    ): array {
        $sums = [];
        foreach ($labels as $i => $label) {
            $sums[$label] = [
                ($sums[$label][0] ?? 0) + $litres[$i],
                ($sums[$label][1] ?? 0) + $miles[$i],
            ];
        }

        return array_map(fn (array $sum) => $sum[0] / $sum[1], $sums);
    }
}
