<?php

namespace App\Services;

/**
 * Evaluasi diagnostik performa mesin utama & turbocharger secara deterministik
 * dengan membandingkan jendela pengamatan terbaru (7 laporan terakhir) terhadap
 * baseline historis kapal itu sendiri pada M/E Load yang sebanding.
 */
final class EngineHealthDiagnostics
{
    public const MIN_REPORTS = 10;

    public const RECENT_WINDOW = 7;

    public const MIN_COMPARABLE_BASELINE = 3;

    public const TC_WARNING_DROP_PCT = 5.0;

    public const TC_CRITICAL_DROP_PCT = 10.0;

    public const SCAV_WARNING_DROP_PCT = 5.0;

    public const SCAV_CRITICAL_DROP_PCT = 10.0;

    public const SCAV_WARNING_DROP_BAR = 0.10;

    public const EXH_WARNING_RISE_C = 15.0;

    public const EXH_CRITICAL_RISE_C = 30.0;

    public const EXH_WARNING_SPREAD_C = 50.0;

    public const EXH_CRITICAL_SPREAD_C = 70.0;

    public const AIR_COOLER_WARNING_RISE_C = 5.0;

    public const AIR_COOLER_CRITICAL_RISE_C = 10.0;

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return ?array<string, mixed>
     */
    public static function evaluate(array $rows): ?array
    {
        $telemetry = array_values(array_filter(
            $rows,
            static fn (array $row): bool => ! empty($row['in_period']) && self::hasAnyTelemetry($row),
        ));

        if (count($telemetry) < self::MIN_REPORTS) {
            return null;
        }

        usort(
            $telemetry,
            static fn (array $a, array $b): int => [(string) ($a['date'] ?? ''), (int) ($a['id'] ?? 0)] <=> [(string) ($b['date'] ?? ''), (int) ($b['id'] ?? 0)],
        );

        $recent = array_slice($telemetry, -self::RECENT_WINDOW);
        $baseline = array_slice($telemetry, 0, count($telemetry) - count($recent));
        if ($baseline === []) {
            return null;
        }

        $tc1 = self::evaluateTcVsLoad($baseline, $recent, 'me_tc_rpm');
        $tc2 = self::evaluateTcVsLoad($baseline, $recent, 'me_tc_no2_rpm');
        $scav = self::evaluateScavengePressure($baseline, $recent);
        $exhaust = self::evaluateExhaustTemp($baseline, $recent);
        $airCooler = self::evaluateAirCooler($baseline, $recent);
        $tcTemp1 = self::evaluateTcExhaustTemp($baseline, $recent, 'me_tc_no1_temp_in', 'me_tc_no1_temp_out');
        $tcTemp2 = self::evaluateTcExhaustTemp($baseline, $recent, 'me_tc_no2_temp_in', 'me_tc_no2_temp_out');

        $signals = [
            'tc_rpm_vs_load' => $tc1,
            'tc2_rpm_vs_load' => $tc2,
            'scavenge_pressure' => $scav,
            'exhaust_temp' => $exhaust,
            'air_cooler' => $airCooler,
            'tc_no1_exhaust_temp' => $tcTemp1,
            'tc_no2_exhaust_temp' => $tcTemp2,
        ];

        $diagnosis = self::classify($tc1, $tc2, $scav, $exhaust, $airCooler);

        return [
            'periode_pengamatan' => [
                'mulai' => (string) $recent[0]['date'],
                'sampai' => (string) $recent[array_key_last($recent)]['date'],
                'jumlah_laporan' => count($recent),
            ],
            'periode_baseline' => [
                'mulai' => (string) $baseline[0]['date'],
                'sampai' => (string) $baseline[array_key_last($baseline)]['date'],
                'jumlah_laporan' => count($baseline),
            ],
            'indikasi' => $diagnosis,
            'indikator' => array_filter($signals, static fn (?array $signal): bool => $signal !== null),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function hasAnyTelemetry(array $row): bool
    {
        foreach (['me_tc_rpm', 'me_tc_no2_rpm', 'load_me_ind', 'scav_air_press', 'scav_air_temp', 'exh_me_temp_max'] as $key) {
            if (is_numeric($row[$key] ?? null) && (float) $row[$key] > 0.0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $baseline
     * @param  list<array<string, mixed>>  $recent
     * @return ?array<string, mixed>
     */
    private static function evaluateTcVsLoad(array $baseline, array $recent, string $rpmKey): ?array
    {
        $valid = static fn (array $list): array => array_values(array_filter(
            $list,
            static fn (array $r): bool => is_numeric($r[$rpmKey] ?? null) && (float) $r[$rpmKey] > 0.0
                && is_numeric($r['load_me_ind'] ?? null) && (float) $r['load_me_ind'] > 0.0 && (float) $r['load_me_ind'] <= 120.0,
        ));

        $recRows = $valid($recent);
        $baseRows = $valid($baseline);
        if (count($recRows) < 2 || count($baseRows) < self::MIN_COMPARABLE_BASELINE) {
            return null;
        }

        $recLoad = self::median(array_map(static fn (array $r): float => (float) $r['load_me_ind'], $recRows));
        $recRpm = self::median(array_map(static fn (array $r): float => (float) $r[$rpmKey], $recRows));
        $recRatio = self::median(array_map(static fn (array $r): float => (float) $r['load_me_ind'] / (float) $r[$rpmKey], $recRows));

        $loadBand = max(5.0, 0.10 * $recLoad);
        $comparable = array_values(array_filter(
            $baseRows,
            static fn (array $r): bool => abs((float) $r['load_me_ind'] - $recLoad) <= $loadBand,
        ));

        $usedComparable = count($comparable) >= self::MIN_COMPARABLE_BASELINE;
        $refRows = $usedComparable ? $comparable : $baseRows;

        $baseLoad = self::median(array_map(static fn (array $r): float => (float) $r['load_me_ind'], $refRows));
        $baseRpm = self::median(array_map(static fn (array $r): float => (float) $r[$rpmKey], $refRows));
        $baseRatio = self::median(array_map(static fn (array $r): float => (float) $r['load_me_ind'] / (float) $r[$rpmKey], $refRows));

        $rpmChangePct = $baseRpm > 0.0 ? 100.0 * ($recRpm - $baseRpm) / $baseRpm : 0.0;
        $ratioChangePct = $baseRatio > 0.0 ? 100.0 * ($recRatio - $baseRatio) / $baseRatio : 0.0;
        $effectiveDropPct = $usedComparable ? -$rpmChangePct : $ratioChangePct;

        $status = 'stabil';
        $level = 'normal';
        if ($effectiveDropPct >= self::TC_CRITICAL_DROP_PCT) {
            $status = 'turun';
            $level = 'critical';
        } elseif ($effectiveDropPct >= self::TC_WARNING_DROP_PCT) {
            $status = 'turun';
            $level = 'warning';
        } elseif ($effectiveDropPct <= -self::TC_WARNING_DROP_PCT) {
            $status = 'naik';
        }

        return [
            'status' => $status,
            'tingkat' => $level,
            'beban_sebanding' => $usedComparable,
            'me_load_terbaru_persen' => round($recLoad, 1),
            'me_load_baseline_persen' => round($baseLoad, 1),
            'tc_rpm_terbaru' => round($recRpm, 0),
            'tc_rpm_baseline' => round($baseRpm, 0),
            'perubahan_rpm_persen' => round($rpmChangePct, 1),
            'perubahan_rasio_load_per_rpm_persen' => round($ratioChangePct, 1),
            'laporan_terbaru' => count($recRows),
            'laporan_baseline' => count($refRows),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $baseline
     * @param  list<array<string, mixed>>  $recent
     * @return ?array<string, mixed>
     */
    private static function evaluateScavengePressure(array $baseline, array $recent): ?array
    {
        $valid = static fn (array $list): array => array_values(array_filter(
            $list,
            static fn (array $r): bool => is_numeric($r['scav_air_press'] ?? null)
                && (float) $r['scav_air_press'] > 0.0 && (float) $r['scav_air_press'] <= 10.0,
        ));

        $recRows = $valid($recent);
        $baseRows = $valid($baseline);
        if (count($recRows) < 2 || count($baseRows) < self::MIN_COMPARABLE_BASELINE) {
            return null;
        }

        $recLoads = array_values(array_filter(
            array_map(static fn (array $r): ?float => is_numeric($r['load_me_ind'] ?? null) && (float) $r['load_me_ind'] > 0.0 ? (float) $r['load_me_ind'] : null, $recRows),
            static fn (?float $v): bool => $v !== null,
        ));
        $refRows = $baseRows;
        $usedComparable = false;
        if ($recLoads !== []) {
            $recLoadMedian = self::median($recLoads);
            $band = max(5.0, 0.10 * $recLoadMedian);
            $comparable = array_values(array_filter(
                $baseRows,
                static fn (array $r): bool => is_numeric($r['load_me_ind'] ?? null) && abs((float) $r['load_me_ind'] - $recLoadMedian) <= $band,
            ));
            if (count($comparable) >= self::MIN_COMPARABLE_BASELINE) {
                $refRows = $comparable;
                $usedComparable = true;
            }
        }

        $recPress = self::median(array_map(static fn (array $r): float => (float) $r['scav_air_press'], $recRows));
        $basePress = self::median(array_map(static fn (array $r): float => (float) $r['scav_air_press'], $refRows));
        $changeBar = $recPress - $basePress;
        $changePct = $basePress > 0.0 ? 100.0 * $changeBar / $basePress : 0.0;
        $dropPct = -$changePct;
        $dropBar = -$changeBar;

        $ratioDropPct = null;
        $recWithRpm = array_values(array_filter($recRows, static fn (array $r): bool => is_numeric($r['me_tc_rpm'] ?? null) && (float) $r['me_tc_rpm'] > 0.0));
        $baseWithRpm = array_values(array_filter($refRows, static fn (array $r): bool => is_numeric($r['me_tc_rpm'] ?? null) && (float) $r['me_tc_rpm'] > 0.0));
        if (count($recWithRpm) >= 2 && count($baseWithRpm) >= self::MIN_COMPARABLE_BASELINE) {
            $recRatio = self::median(array_map(static fn (array $r): float => (float) $r['scav_air_press'] / (float) $r['me_tc_rpm'], $recWithRpm));
            $baseRatio = self::median(array_map(static fn (array $r): float => (float) $r['scav_air_press'] / (float) $r['me_tc_rpm'], $baseWithRpm));
            if ($baseRatio > 0.0) {
                $ratioDropPct = -100.0 * ($recRatio - $baseRatio) / $baseRatio;
            }
        }

        $status = 'stabil';
        $level = 'normal';
        if ($dropPct >= self::SCAV_CRITICAL_DROP_PCT || ($ratioDropPct !== null && $ratioDropPct >= self::SCAV_CRITICAL_DROP_PCT)) {
            $status = 'turun';
            $level = 'critical';
        } elseif ($dropPct >= self::SCAV_WARNING_DROP_PCT || $dropBar >= self::SCAV_WARNING_DROP_BAR || ($ratioDropPct !== null && $ratioDropPct >= self::SCAV_WARNING_DROP_PCT)) {
            $status = 'turun';
            $level = 'warning';
        } elseif ($changePct >= self::SCAV_WARNING_DROP_PCT) {
            $status = 'naik';
        }

        return [
            'status' => $status,
            'tingkat' => $level,
            'beban_sebanding' => $usedComparable,
            'tekanan_terbaru_bar' => round($recPress, 2),
            'tekanan_baseline_bar' => round($basePress, 2),
            'perubahan_bar' => round($changeBar, 2),
            'perubahan_persen' => round($changePct, 1),
            'perubahan_rasio_per_tc_rpm_persen' => $ratioDropPct !== null ? round(-$ratioDropPct, 1) : null,
            'laporan_terbaru' => count($recRows),
            'laporan_baseline' => count($refRows),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $baseline
     * @param  list<array<string, mixed>>  $recent
     * @return ?array<string, mixed>
     */
    private static function evaluateExhaustTemp(array $baseline, array $recent): ?array
    {
        $valid = static fn (array $list): array => array_values(array_filter(
            $list,
            static fn (array $r): bool => is_numeric($r['exh_me_temp_min'] ?? null)
                && is_numeric($r['exh_me_temp_max'] ?? null)
                && (float) $r['exh_me_temp_min'] > 0.0
                && (float) $r['exh_me_temp_max'] <= 1000.0
                && (float) $r['exh_me_temp_max'] >= (float) $r['exh_me_temp_min'],
        ));

        $recRows = $valid($recent);
        $baseRows = $valid($baseline);
        if (count($recRows) < 2 || count($baseRows) < self::MIN_COMPARABLE_BASELINE) {
            return null;
        }

        $recMax = self::median(array_map(static fn (array $r): float => (float) $r['exh_me_temp_max'], $recRows));
        $baseMax = self::median(array_map(static fn (array $r): float => (float) $r['exh_me_temp_max'], $baseRows));
        $recSpread = self::median(array_map(static fn (array $r): float => (float) $r['exh_me_temp_max'] - (float) $r['exh_me_temp_min'], $recRows));
        $baseSpread = self::median(array_map(static fn (array $r): float => (float) $r['exh_me_temp_max'] - (float) $r['exh_me_temp_min'], $baseRows));

        $maxDiffC = $recMax - $baseMax;
        $spreadDiffC = $recSpread - $baseSpread;

        $status = 'stabil';
        $level = 'normal';
        if ($maxDiffC >= self::EXH_CRITICAL_RISE_C || $recSpread >= self::EXH_CRITICAL_SPREAD_C || $spreadDiffC >= self::EXH_CRITICAL_RISE_C) {
            $status = 'naik';
            $level = 'critical';
        } elseif ($maxDiffC >= self::EXH_WARNING_RISE_C || $recSpread >= self::EXH_WARNING_SPREAD_C || $spreadDiffC >= self::EXH_WARNING_RISE_C) {
            $status = 'naik';
            $level = 'warning';
        } elseif ($maxDiffC <= -self::EXH_WARNING_RISE_C) {
            $status = 'turun';
        }

        return [
            'status' => $status,
            'tingkat' => $level,
            'suhu_max_terbaru_c' => round($recMax, 0),
            'suhu_max_baseline_c' => round($baseMax, 0),
            'perubahan_suhu_max_c' => round($maxDiffC, 1),
            'selisih_silinder_terbaru_c' => round($recSpread, 0),
            'selisih_silinder_baseline_c' => round($baseSpread, 0),
            'laporan_terbaru' => count($recRows),
            'laporan_baseline' => count($baseRows),
        ];
    }

    /**
     * Indikator performa Air Cooler melalui suhu udara bilas (scav_air_temp).
     *
     * @param  list<array<string, mixed>>  $baseline
     * @param  list<array<string, mixed>>  $recent
     * @return ?array<string, mixed>
     */
    private static function evaluateAirCooler(array $baseline, array $recent): ?array
    {
        $valid = static fn (array $list): array => array_values(array_filter(
            $list,
            static fn (array $r): bool => is_numeric($r['scav_air_temp'] ?? null)
                && (float) $r['scav_air_temp'] > 0.0 && (float) $r['scav_air_temp'] <= 150.0,
        ));

        $recRows = $valid($recent);
        $baseRows = $valid($baseline);
        if (count($recRows) < 2 || count($baseRows) < self::MIN_COMPARABLE_BASELINE) {
            return null;
        }

        $recTemp = self::median(array_map(static fn (array $r): float => (float) $r['scav_air_temp'], $recRows));
        $baseTemp = self::median(array_map(static fn (array $r): float => (float) $r['scav_air_temp'], $baseRows));
        $diffC = $recTemp - $baseTemp;

        $status = 'stabil';
        $level = 'normal';
        if ($diffC >= self::AIR_COOLER_CRITICAL_RISE_C) {
            $status = 'menurun';
            $level = 'critical';
        } elseif ($diffC >= self::AIR_COOLER_WARNING_RISE_C) {
            $status = 'menurun';
            $level = 'warning';
        }

        return [
            'status' => $status,
            'tingkat' => $level,
            'suhu_udara_bilas_terbaru_c' => round($recTemp, 1),
            'suhu_udara_bilas_baseline_c' => round($baseTemp, 1),
            'perubahan_suhu_c' => round($diffC, 1),
            'laporan_terbaru' => count($recRows),
            'laporan_baseline' => count($baseRows),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $baseline
     * @param  list<array<string, mixed>>  $recent
     * @return ?array<string, mixed>
     */
    private static function evaluateTcExhaustTemp(array $baseline, array $recent, string $inKey, string $outKey): ?array
    {
        $valid = static fn (array $list): array => array_values(array_filter(
            $list,
            static fn (array $r): bool => is_numeric($r[$inKey] ?? null) && (float) $r[$inKey] > 0.0 && (float) $r[$inKey] <= 1000.0
                && is_numeric($r[$outKey] ?? null) && (float) $r[$outKey] > 0.0 && (float) $r[$outKey] <= 1000.0,
        ));

        $recRows = $valid($recent);
        $baseRows = $valid($baseline);
        if (count($recRows) < 2 || count($baseRows) < self::MIN_COMPARABLE_BASELINE) {
            return null;
        }

        $recIn = self::median(array_map(static fn (array $r): float => (float) $r[$inKey], $recRows));
        $recOut = self::median(array_map(static fn (array $r): float => (float) $r[$outKey], $recRows));
        $baseIn = self::median(array_map(static fn (array $r): float => (float) $r[$inKey], $baseRows));
        $baseOut = self::median(array_map(static fn (array $r): float => (float) $r[$outKey], $baseRows));

        return [
            'temp_in_terbaru_c' => round($recIn, 0),
            'temp_in_baseline_c' => round($baseIn, 0),
            'temp_out_terbaru_c' => round($recOut, 0),
            'temp_out_baseline_c' => round($baseOut, 0),
            'delta_t_terbaru_c' => round($recIn - $recOut, 0),
            'delta_t_baseline_c' => round($baseIn - $baseOut, 0),
        ];
    }

    /**
     * @param  ?array<string, mixed>  $tc1
     * @param  ?array<string, mixed>  $tc2
     * @param  ?array<string, mixed>  $scav
     * @param  ?array<string, mixed>  $exhaust
     * @param  ?array<string, mixed>  $airCooler
     * @return array{kode: string, label: string, tingkat: 'normal'|'warning'|'critical'}
     */
    private static function classify(
        ?array $tc1,
        ?array $tc2,
        ?array $scav,
        ?array $exhaust,
        ?array $airCooler,
    ): array {
        $tcLevels = array_values(array_filter([$tc1['tingkat'] ?? null, $tc2['tingkat'] ?? null]));
        $tcDegraded = in_array('warning', $tcLevels, true) || in_array('critical', $tcLevels, true);
        $scavDegraded = in_array($scav['tingkat'] ?? null, ['warning', 'critical'], true);
        $exhDegraded = in_array($exhaust['tingkat'] ?? null, ['warning', 'critical'], true);
        $airCoolerDegraded = in_array($airCooler['tingkat'] ?? null, ['warning', 'critical'], true);

        $allLevels = array_values(array_filter([
            $tc1['tingkat'] ?? null,
            $tc2['tingkat'] ?? null,
            $scav['tingkat'] ?? null,
            $exhaust['tingkat'] ?? null,
            $airCooler['tingkat'] ?? null,
        ]));

        $degradedCount = ($tcDegraded ? 1 : 0) + ($scavDegraded ? 1 : 0) + ($exhDegraded ? 1 : 0) + ($airCoolerDegraded ? 1 : 0);

        $severity = 'normal';
        if (in_array('critical', $allLevels, true) || $degradedCount >= 3) {
            $severity = 'critical';
        } elseif ($degradedCount >= 1) {
            $severity = 'warning';
        }

        if ($tcDegraded && ($scavDegraded || $exhDegraded) && ! $airCoolerDegraded) {
            return [
                'kode' => 'turbocharger_degradation',
                'label' => 'Indikasi Degradasi Performa Turbocharger',
                'tingkat' => $severity,
            ];
        }

        if ($airCoolerDegraded && ($scavDegraded || $exhDegraded) && ! $tcDegraded) {
            return [
                'kode' => 'air_cooler_fouling',
                'label' => 'Indikasi Penurunan Performa Air Cooler',
                'tingkat' => $severity,
            ];
        }

        if ($exhDegraded && ! $tcDegraded && ! $scavDegraded) {
            return [
                'kode' => 'exhaust_combustion_issue',
                'label' => 'Indikasi Kenaikan / Ketidakseimbangan M/E Exhaust Temperature',
                'tingkat' => $severity,
            ];
        }

        if ($degradedCount >= 1) {
            return [
                'kode' => 'general_engine_drift',
                'label' => 'Indikasi Perubahan Parameter Mesin Utama',
                'tingkat' => $severity,
            ];
        }

        return [
            'kode' => 'normal',
            'label' => 'Performa Mesin Utama Relatif Stabil',
            'tingkat' => 'normal',
        ];
    }

    /**
     * @param  list<float>  $values
     */
    private static function median(array $values): float
    {
        sort($values);
        $count = count($values);
        $mid = intdiv($count, 2);

        return $count % 2 === 1 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2.0;
    }
}
