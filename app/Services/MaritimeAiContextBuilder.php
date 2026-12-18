<?php

namespace App\Services;

use App\Models\FuelBaseline;

/**
 * Menyusun konteks JSON ringkas dari seluruh hasil statistik operasional & teknis
 * halaman Detail Kapal (BBM, mesin utama & turbocharger, propeller slip, kecepatan,
 * A/E & reefer, dan rute), serta menghasilkan hash stabil per kapal untuk caching.
 */
class MaritimeAiContextBuilder
{
    private const RECENT_POINTS = 7;

    /**
     * @param  array<string, mixed>  $vessel  hasil VesselPassages::forVessel()
     * @param  array<string, mixed>  $evidence  hasil VesselEvidence::of()
     * @param  ?array<string, mixed>  $simNormal  hasil SpeedFuelSimulation::normal()
     * @param  ?list<string>  $hsdSources
     * @return array<string, mixed>
     */
    public function build(
        string $vesselId,
        string $vesselName,
        string $startDate,
        string $endDate,
        array $vessel,
        array $evidence,
        ?FuelBaseline $currentBaseline = null,
        ?array $simNormal = null,
        ?array $hsdSources = null,
    ): array {
        $headline = $vessel['headline'];
        $rates = $headline['rates'];
        $hsdDay = $hsdSources === [] ? null : FuelRates::hsdDay($rates['per_day'], $hsdSources);

        return [
            'kapal' => [
                'id' => $vesselId,
                'nama' => $vesselName,
                'fleet' => $vessel['fleet'],
                'periode' => ['mulai' => $startDate, 'sampai' => $endDate],
                'bbm_utama_me' => strtoupper((string) ($evidence['me_fuel'] ?? 'mfo')),
                'sumber_hsd_dihitung' => $hsdSources === null
                    ? array_keys(FuelRates::HSD_SOURCES)
                    : $hsdSources,
            ],
            'ringkasan_kpi' => [
                'pelayaran' => (int) ($headline['passages'] ?? 0),
                'hari_di_laut' => (int) ($headline['sea_days'] ?? 0),
                'jarak_total_nm' => $this->roundOrNull($headline['sea_nm_known'] ?? null, 1),
                'kecepatan_median_knot' => $this->roundOrNull($headline['speed'] ?? null, 2),
                'kecepatan_normal_knot' => $this->roundOrNull($simNormal['speed'] ?? null, 2),
                'laju_bbm' => [
                    'me_per_nm_l' => $this->roundOrNull($rates['per_nm']['me'] ?? null, 1),
                    'mfo_per_24h_l' => $this->roundOrNull($rates['per_24h']['mfo'] ?? null, 0),
                    'hsd_per_hari_l' => $this->roundOrNull($hsdDay, 0),
                ],
            ],
            'baseline_aktif' => $this->formatBaseline($currentBaseline),
            'grafik_konsumsi_bulanan_xmr' => $this->formatMonthlyXmr(
                $evidence['months'] ?? [],
                $evidence['meanings'] ?? [],
            ),
            'performa_mesin_dan_turbocharger' => $this->formatEnginePerformance(
                $evidence['engine_performance'] ?? null,
            ),
            'diagnostik_mesin_terukur' => $evidence['engine_diagnostics'] ?? null,
            'propeller_slip' => $this->formatPropSlip(
                $evidence['prop_slip'] ?? null,
                $vessel['fleet_prop_slip'] ?? null,
            ),
            'distribusi_kecepatan' => $this->formatSpeedShare($evidence['speed_share'] ?? []),
            'ae_dan_reefer' => $this->formatAeReefer(
                $evidence['reefer'] ?? null,
                $evidence['ae_reefer'] ?? null,
            ),
            'rute_utama' => $this->formatRoutes(
                $vessel['routes'] ?? [],
                $evidence['routes'] ?? null,
            ),
        ];
    }

    /**
     * Menghasilkan SHA-256 deterministik dari payload kapal, model, dan versi prompt.
     *
     * @param  array<string, mixed>  $payload
     */
    public function hash(array $payload, string $model, string $promptVersion): string
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', ($encoded ?: '').'|'.$model.'|'.$promptVersion);
    }

    /**
     * @return ?array<string, mixed>
     */
    private function formatBaseline(?FuelBaseline $baseline): ?array
    {
        if ($baseline === null) {
            return null;
        }

        return [
            'me_fuel_type' => $baseline->me_fuel_type,
            'ae_fuel_type' => $baseline->ae_fuel_type,
            'static_bl_me_l_per_jam' => $baseline->static_bl_me,
            'static_bl_ae_l_per_jam' => $baseline->static_bl_ae,
            'bl_l_per_nm' => $baseline->bl_l_nm,
            'speed_knot' => $baseline->speed,
            'ae_1_reefer' => $baseline->bl_ae_1_reffer,
            'ae_2_paralel' => $baseline->ae_parallel_2,
        ];
    }

    /**
     * @param  array<string, mixed>  $months
     * @param  array<string, mixed>  $meanings
     * @return array<string, mixed>
     */
    private function formatMonthlyXmr(array $months, array $meanings): array
    {
        $metrics = [
            'me_nm' => ['label' => 'BBM M/E per NM (L/NM)', 'decimals' => 1],
            'mfo_24h' => ['label' => 'MFO per 24 jam layar (L)', 'decimals' => 0],
            'hsd_day' => ['label' => 'HSD per hari (L)', 'decimals' => 0],
        ];
        $formatted = [];

        foreach ($metrics as $key => $meta) {
            $chart = $months[$key] ?? null;
            if (! is_array($chart)) {
                continue;
            }
            $decimals = $meta['decimals'];
            $outside = [];
            foreach (($chart['outside'] ?? []) as $month => $side) {
                $meaning = $meanings[$key][$month] ?? null;
                $outside[] = [
                    'bulan' => $month,
                    'sisi' => $side,
                    'makna' => is_array($meaning) ? ($meaning['text'] ?? null) : null,
                    'kategori' => is_array($meaning) ? ($meaning['kind'] ?? null) : null,
                ];
            }

            $points = [];
            foreach (($chart['points'] ?? []) as $point) {
                if (($point['value'] ?? null) === null) {
                    continue;
                }
                $points[] = [
                    'bulan' => $point['month'],
                    'nilai' => round((float) $point['value'], $decimals),
                ];
            }

            $formatted[$key] = [
                'label' => $meta['label'],
                'tengah' => $this->roundOrNull($chart['center'] ?? null, $decimals),
                'batas_bawah' => $this->roundOrNull($chart['lower'] ?? null, $decimals),
                'batas_atas' => $this->roundOrNull($chart['upper'] ?? null, $decimals),
                'titik_bulanan' => $points,
                'di_luar_batas_normal' => $outside,
            ];
        }

        return $formatted;
    }

    /**
     * @param  ?array<string, mixed>  $engine
     * @return ?array<string, mixed>
     */
    private function formatEnginePerformance(?array $engine): ?array
    {
        if (! is_array($engine)) {
            return null;
        }

        $tcLoad = $this->formatTcUnits($engine['tc_load'] ?? [], 'me_load_median_persen', 1, 5, false);
        $tcScav = $this->formatTcUnits($engine['tc_scav'] ?? [], 'scav_press_median_bar', 2, 6, true);
        $exhaust = $this->formatExhaustTemp($engine['exhaust_temp'] ?? null);

        if ($tcLoad === [] && $tcScav === [] && $exhaust === null) {
            return null;
        }

        return [
            'tc_rpm_vs_me_load' => $tcLoad !== [] ? $tcLoad : null,
            'tc_rpm_vs_scavenge_air' => $tcScav !== [] ? $tcScav : null,
            'suhu_gas_buang_me' => $exhaust,
        ];
    }

    /**
     * @param  array<string, mixed>  $units
     * @return array<string, array<string, mixed>>
     */
    private function formatTcUnits(
        array $units,
        string $yLabel,
        int $yPrecision,
        int $ratioPrecision,
        bool $includeScavTemp,
    ): array {
        $result = [];
        foreach (['tc1' => 'tc_no_1', 'tc2' => 'tc_no_2'] as $sourceKey => $outputKey) {
            $series = $units[$sourceKey] ?? null;
            if (! is_array($series)) {
                continue;
            }

            $points = is_array($series['points'] ?? null) ? $series['points'] : [];
            $recentPoints = array_slice($points, -self::RECENT_POINTS);
            $recentRatios = array_values(array_filter(
                array_column($recentPoints, 'ratio'),
                static fn (mixed $v): bool => is_numeric($v),
            ));
            $recentRatioMedian = $this->medianValue($recentRatios);
            $periodRatioMedian = is_numeric($series['ratio_median'] ?? null) ? (float) $series['ratio_median'] : null;
            $recentDiffPct = ($recentRatioMedian !== null && $periodRatioMedian !== null && $periodRatioMedian > 0.0)
                ? round(100.0 * ($recentRatioMedian - $periodRatioMedian) / $periodRatioMedian, 1)
                : null;

            $unitData = [
                'jumlah_laporan' => (int) ($series['reports'] ?? count($points)),
                'tc_rpm_median' => $this->roundOrNull($series['tc_rpm_median'] ?? null, 0),
                $yLabel => $this->roundOrNull($series['y_median'] ?? null, $yPrecision),
                'rasio_median' => $this->roundOrNull($periodRatioMedian, $ratioPrecision),
                'rasio_min' => $this->roundOrNull($series['ratio_min'] ?? null, $ratioPrecision),
                'rasio_max' => $this->roundOrNull($series['ratio_max'] ?? null, $ratioPrecision),
                'korelasi_r' => $this->roundOrNull($series['regression']['r'] ?? null, 3),
                'rasio_7_laporan_terakhir_median' => $this->roundOrNull($recentRatioMedian, $ratioPrecision),
                'selisih_rasio_terakhir_persen' => $recentDiffPct,
            ];

            if ($includeScavTemp) {
                $temps = array_values(array_filter(
                    array_column($points, 'scav_air_temp'),
                    static fn (mixed $v): bool => is_numeric($v) && (float) $v > 0.0,
                ));
                $unitData['suhu_udara_bilas_median_c'] = $this->roundOrNull($this->medianValue($temps), 1);
            }

            $result[$outputKey] = $unitData;
        }

        return $result;
    }

    /**
     * @param  ?array<string, mixed>  $exhaust
     * @return ?array<string, mixed>
     */
    private function formatExhaustTemp(?array $exhaust): ?array
    {
        if (! is_array($exhaust)) {
            return null;
        }

        $points = is_array($exhaust['points'] ?? null) ? $exhaust['points'] : [];
        $recentPoints = array_slice($points, -self::RECENT_POINTS);
        $recentMaxes = array_values(array_filter(
            array_column($recentPoints, 'max'),
            static fn (mixed $v): bool => is_numeric($v),
        ));
        $recentSpreads = array_values(array_filter(
            array_column($recentPoints, 'spread'),
            static fn (mixed $v): bool => is_numeric($v),
        ));

        $highestMaxDate = null;
        $highestMaxVal = null;
        $highestSpreadDate = null;
        $highestSpreadVal = null;
        foreach ($points as $point) {
            if (is_numeric($point['max'] ?? null) && ($highestMaxVal === null || (float) $point['max'] > $highestMaxVal)) {
                $highestMaxVal = (float) $point['max'];
                $highestMaxDate = (string) ($point['date'] ?? '');
            }
            if (is_numeric($point['spread'] ?? null) && ($highestSpreadVal === null || (float) $point['spread'] > $highestSpreadVal)) {
                $highestSpreadVal = (float) $point['spread'];
                $highestSpreadDate = (string) ($point['date'] ?? '');
            }
        }

        return [
            'jumlah_laporan' => (int) ($exhaust['reports'] ?? count($points)),
            'suhu_min_median_c' => $this->roundOrNull($exhaust['min_median'] ?? null, 0),
            'suhu_max_median_c' => $this->roundOrNull($exhaust['max_median'] ?? null, 0),
            'selisih_silinder_median_c' => $this->roundOrNull($exhaust['spread_median'] ?? null, 0),
            'selisih_silinder_maks_c' => $this->roundOrNull($exhaust['spread_max'] ?? null, 0),
            'suhu_terendah_c' => $this->roundOrNull($exhaust['overall_min'] ?? null, 0),
            'suhu_tertinggi_c' => $this->roundOrNull($exhaust['overall_max'] ?? null, 0),
            'suhu_max_7_laporan_terakhir_median_c' => $this->roundOrNull($this->medianValue($recentMaxes), 0),
            'selisih_silinder_7_laporan_terakhir_median_c' => $this->roundOrNull($this->medianValue($recentSpreads), 0),
            'tanggal_suhu_tertinggi' => $highestMaxDate,
            'tanggal_selisih_silinder_tertinggi' => $highestSpreadDate,
        ];
    }

    /**
     * @param  ?array<string, mixed>  $propSlip
     * @param  ?array<string, mixed>  $fleetPropSlip
     * @return ?array<string, mixed>
     */
    private function formatPropSlip(?array $propSlip, ?array $fleetPropSlip): ?array
    {
        if ($propSlip === null) {
            return null;
        }

        $monthly = [];
        foreach (($propSlip['points'] ?? []) as $point) {
            if (($point['value'] ?? null) === null) {
                continue;
            }
            $monthly[] = [
                'bulan' => $point['month'],
                'median_persen' => round((float) $point['value'], 1),
                'laporan' => (int) ($point['reports'] ?? 0),
            ];
        }

        return [
            'median_persen' => $this->roundOrNull($propSlip['median'] ?? null, 1),
            'min_persen' => $this->roundOrNull($propSlip['min'] ?? null, 1),
            'max_persen' => $this->roundOrNull($propSlip['max'] ?? null, 1),
            'jumlah_laporan' => (int) ($propSlip['reports'] ?? 0),
            'ambang_normal_desain_maks_persen' => VesselEvidence::FLEET_DESIGN_SLIP_MAX_PCT,
            'ambang_indikasi_fouling_persen' => VesselEvidence::FLEET_SLIP_FOULING_ABS_PCT,
            'pembanding_kapal_serupa' => $fleetPropSlip === null ? null : [
                'basis' => 'kW & DWT ±10% (lintas fleet)',
                'median_kapal_serupa_persen' => $this->roundOrNull($fleetPropSlip['median'] ?? null, 1),
                'selisih_poin_persen' => $this->roundOrNull($fleetPropSlip['diff_pt'] ?? null, 1),
                'jumlah_kapal' => (int) ($fleetPropSlip['vessels'] ?? 0),
                'kapal_pembanding' => array_values($fleetPropSlip['peer_ids'] ?? []),
            ],
            'tren_bulanan' => $monthly,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $speedShare
     * @return list<array<string, mixed>>
     */
    private function formatSpeedShare(array $speedShare): array
    {
        usort($speedShare, static fn (array $a, array $b): int => ($b['share'] ?? 0) <=> ($a['share'] ?? 0));

        return array_map(fn (array $bin): array => [
            'rentang_knot' => $bin['label'],
            'persen_jam_layar' => $this->roundOrNull($bin['share'] ?? null, 1),
            'jam_layar' => $this->roundOrNull($bin['hours'] ?? null, 1),
        ], array_slice($speedShare, 0, 5));
    }

    /**
     * @param  ?array<string, mixed>  $reefer
     * @param  ?array<string, mixed>  $aeReefer
     * @return ?array<string, mixed>
     */
    private function formatAeReefer(?array $reefer, ?array $aeReefer): ?array
    {
        if ($reefer === null && $aeReefer === null) {
            return null;
        }

        $result = [];
        if ($reefer !== null) {
            $significant = ($reefer['p'] ?? null) !== null
                && (float) $reefer['p'] < 0.05
                && (float) ($reefer['slope'] ?? 0) > 0;

            $result['hsd_ae_rata_rata_l_per_hari'] = $this->roundOrNull($reefer['mean'] ?? null, 0);
            $result['hari_penuh_dianalisis'] = (int) ($reefer['days'] ?? 0);
            $result['pengaruh_reefer_signifikan'] = $significant;
            $result['tambahan_hsd_per_reefer_l_per_hari'] = $significant
                ? $this->roundOrNull($reefer['slope'] ?? null, 1)
                : null;
            $result['p_value'] = $this->roundOrNull($reefer['p'] ?? null, 4);
            $result['pola_mesin_ae'] = array_map(fn (array $item): array => [
                'jumlah_ae' => $item['running'],
                'laporan' => (int) ($item['reports'] ?? 0),
                'rata_rata_jam_paralel' => $this->roundOrNull($item['parallel_hours'] ?? null, 1),
            ], $reefer['ae'] ?? []);
        }

        if ($aeReefer !== null) {
            $extra = $aeReefer['fuel']['extra'] ?? null;
            $result['maks_reefer_1_ae'] = $aeReefer['single']['max'] ?? null;
            $result['maks_reefer_2_ae_paralel'] = $aeReefer['double']['max'] ?? null;
            $result['pemakaian_lebih_saat_paralel'] = is_array($extra) && ($extra['reports'] ?? 0) > 0
                ? [
                    'batas_reefer_1_ae' => $extra['limit'] ?? null,
                    'jumlah_hari' => (int) ($extra['reports'] ?? 0),
                    'selisih_per_hari_l' => $this->roundOrNull($extra['per_day'] ?? null, 0),
                    'selisih_persen' => $this->roundOrNull($extra['pct'] ?? null, 1),
                    'total_selisih_l' => $this->roundOrNull($extra['total'] ?? null, 0),
                ]
                : null;
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $routes
     * @param  ?array<string, mixed>  $routeEvidence
     * @return array<string, mixed>
     */
    private function formatRoutes(array $routes, ?array $routeEvidence): array
    {
        $topRoutes = array_map(fn (array $route): array => [
            'rute' => ($route['origin'] ?? '?').' → '.($route['destination'] ?? '?'),
            'pelayaran' => (int) ($route['passages'] ?? 0),
            'jarak_median_nm' => $this->roundOrNull($route['distance_median'] ?? null, 0),
            'me_per_nm_l' => $this->roundOrNull($route['me_per_nm'] ?? null, 1),
            'mfo_median_l' => $this->roundOrNull($route['fuel_mfo_median'] ?? null, 0),
            'hsd_median_l' => $this->roundOrNull($route['fuel_hsd_median'] ?? null, 0),
        ], array_slice($routes, 0, 6));

        return [
            'daftar_tersering' => $topRoutes,
            'beda_antar_rute' => $routeEvidence === null ? null : [
                'signifikan' => ($routeEvidence['p'] ?? 1.0) < 0.05,
                'p_value' => $this->roundOrNull($routeEvidence['p'] ?? null, 4),
                'selisih_terbesar_persen' => $this->roundOrNull($routeEvidence['spread_pct'] ?? null, 1),
            ],
        ];
    }

    /**
     * @param  list<int|float|string>  $values
     */
    private function medianValue(array $values): ?float
    {
        if ($values === []) {
            return null;
        }
        $nums = array_map(static fn (mixed $v): float => (float) $v, $values);
        sort($nums);
        $count = count($nums);
        $mid = intdiv($count, 2);

        return $count % 2 === 1 ? $nums[$mid] : ($nums[$mid - 1] + $nums[$mid]) / 2.0;
    }

    private function roundOrNull(mixed $value, int $precision): ?float
    {
        if ($value === null || ! is_numeric($value)) {
            return null;
        }

        return round((float) $value, $precision);
    }
}
