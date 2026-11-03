<?php

namespace App\Services;

use App\Models\FuelBaseline;
use App\Models\Vessel;
use App\Services\MaritimeCache;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BaselineFromMaritimeAnalysis
{
    public const TOLERANCE_PERCENT = 15.0;

    public function __construct(private VesselPassages $passages) {}

    /**
     * Ekstraksi metrik baseline dari headline hasil analisis At Sea.
     *
     * @param  array<string, mixed>  $headline
     * @param  iterable<array<string, mixed>>  $rows
     * @return array{speed: ?int, blNm: ?int, mePerHour: ?int, aePerHour: ?int, meFuelType: string, aeFuelType: string, blAe1Reefer: ?int, aeParallel2: ?int}
     */
    public function extractMetrics(array $headline, iterable $rows = []): array
    {
        $rates = $headline["rates"] ?? [];
        $perNm = $rates["per_nm"] ?? [];
        $per24h = $rates["per_24h"] ?? [];
        $perDay = $rates["per_day"] ?? [];

        // 1. Kecepatan (Knot) dari median kecepatan pelayaran valid
        $speed =
            isset($headline["speed"]) && is_numeric($headline["speed"])
                ? (int) round((float) $headline["speed"])
                : null;

        // 2. BL L/Nm: dari M/E per NM (atau total jika M/E belum ada)
        $rawBlNm = $perNm["me"] ?? ($perNm["total"] ?? null);
        $blNm =
            $rawBlNm !== null && is_numeric($rawBlNm)
                ? (int) round((float) $rawBlNm)
                : null;

        // 3. ME (L/hours): dari total BBM M/E dibagi jam berlayar
        $mePerHour = null;
        $rowList = is_array($rows) ? $rows : iterator_to_array($rows, false);
        $validHoursRows = array_filter(
            $rowList,
            fn($r) => ($r["fuel_ok"] ?? false) &&
                ($r["hours_ok"] ?? false) &&
                ($r["hours"] ?? 0) > 0,
        );

        if (!empty($validHoursRows)) {
            $totalMe = (float) array_sum(
                array_map(
                    fn($r) => ($r["fuel_me_mfo"] ?? 0) +
                        ($r["fuel_me_hsd"] ?? 0),
                    $validHoursRows,
                ),
            );
            $totalHours = (float) array_sum(
                array_column($validHoursRows, "hours"),
            );
            if ($totalHours > 0 && $totalMe > 0) {
                $mePerHour = (int) round($totalMe / $totalHours);
            }
        }

        if ($mePerHour === null) {
            // Fallback ke laju MFO per 24 jam dibagi 24 atau laju HSD per jam
            $me24h = $per24h["parts"]["me"] ?? null;
            if ($me24h !== null && is_numeric($me24h) && $me24h > 0) {
                $mePerHour = (int) round((float) $me24h / 24);
            } elseif (
                ($per24h["hours"] ?? 0) > 0 &&
                ($perNm["me_hsd_l"] ?? 0) > 0
            ) {
                $mePerHour = (int) round(
                    ((float) $perNm["me_hsd_l"]) / ((float) $per24h["hours"]),
                );
            }
        }

        // 4. AE (L/hours): konsumsi harian mesin bantu (HSD + MFO) dibagi 24 jam
        $aeDayHsd = (float) ($perDay["parts"]["ae"] ?? 0);
        $aeDayMfo = (float) ($per24h["parts"]["ae"] ?? 0);
        $aeTotalDay = $aeDayHsd + $aeDayMfo;
        $aePerHour = $aeTotalDay > 0 ? (int) round($aeTotalDay / 24) : null;

        if ($aePerHour === null && !empty($rowList)) {
            $validFuelRows = array_filter(
                $rowList,
                fn($r) => $r["fuel_ok"] ?? false,
            );
            $daysCount = count($validFuelRows);
            if ($daysCount > 0) {
                $totalAe = (float) array_sum(
                    array_map(
                        fn($r) => ($r["fuel_ae_mfo"] ?? 0) +
                            ($r["fuel_ae_hsd"] ?? 0),
                        $validFuelRows,
                    ),
                );
                if ($totalAe > 0) {
                    $aePerHour = (int) round($totalAe / ($daysCount * 24));
                }
            }
        }

        // 5. Tipe bahan bakar
        $meFuelType = strtoupper(FuelRates::meFuel($rates));
        $aeFuelType = $aeDayMfo > $aeDayHsd ? "MFO" : "HSD";

        // 6. Persentil 95% reefer untuk 1 AE dan 2 AE paralel
        $blAe1Reefer = null;
        $aeParallel2 = null;
        if (!empty($rowList)) {
            $knownAe = array_values(
                array_filter(
                    $rowList,
                    fn($r) => ($r["in_period"] ?? true) &&
                        ($r["reefer_ok"] ?? true) &&
                        ($r["ae_running"] ?? null) !== null,
                ),
            );
            $singleList = array_values(
                array_filter($knownAe, fn($r) => (int) $r["ae_running"] === 1),
            );
            $doubleList = array_values(
                array_filter($knownAe, fn($r) => (int) $r["ae_running"] >= 2),
            );

            $singleReefers = array_map(
                fn($r) => (int) ($r["reefers"] ?? 0),
                $singleList,
            );
            $doubleReefers = array_map(
                fn($r) => (int) ($r["reefers"] ?? 0),
                $doubleList,
            );

            $blAe1Reefer = VesselEvidence::usualReefers($singleReefers);
            $aeParallel2 = VesselEvidence::usualReefers($doubleReefers);
        }

        return compact(
            "speed",
            "blNm",
            "mePerHour",
            "aePerHour",
            "meFuelType",
            "aeFuelType",
            "blAe1Reefer",
            "aeParallel2",
        );
    }

    /**
     * Mengambil komparasi baseline saat ini vs nilai rekomendasi hasil analisis maritim.
     *
     * @return array{current: ?FuelBaseline, recommended: array, headline: array}
     */
    public function getPreviewForVessel(
        string $vesselId,
        Carbon $start,
        Carbon $end,
    ): array {
        $current = FuelBaseline::where("vessel_id", $vesselId)->first();
        $period = $start->toDateString().'|'.$end->toDateString().'|'.$this->passages->dataVersion();
        $passages = MaritimeCache::remember('maritime.vessel:'.$vesselId.'|'.$period, fn () => $this->passages->forVessel($vesselId, $start, $end));
        $recommended = $this->extractMetrics(
            $passages["headline"],
            $passages["sea_rows"] ?? [],
        );

        return [
            "current" => $current,
            "recommended" => $recommended,
            "headline" => $passages["headline"],
        ];
    }

    /**
     * Membandingkan baseline saat ini dengan nilai rekomendasi/analisis maritim
     * dan mendeteksi deviasi yang melebihi batas toleransi 15%.
     *
     * @param  \App\Models\FuelBaseline|null  $current
     * @param  array<string, mixed>  $metrics
     * @return array{
     *     is_new: bool,
     *     tolerance_limit: float,
     *     has_warning: bool,
     *     warnings: list<string>,
     *     items: array<string, array{
     *         key: string,
     *         label: string,
     *         unit: string,
     *         current: ?int,
     *         new: ?int,
     *         diff: ?int,
     *         percent: ?float,
     *         exceeds_tolerance: bool
     *     }>
     * }
     */
    public function compareWithTolerance(?FuelBaseline $current, array $metrics): array
    {
        $definitions = [
            'static_bl_me' => [
                'label' => 'ME (Main Engine)',
                'unit' => 'L/hours',
                'val' => $metrics['mePerHour'] ?? $metrics['static_bl_me'] ?? null,
            ],
            'static_bl_ae' => [
                'label' => 'AE (Auxiliary Engine)',
                'unit' => 'L/hours',
                'val' => $metrics['aePerHour'] ?? $metrics['static_bl_ae'] ?? null,
            ],
            'bl_l_nm' => [
                'label' => 'BL L/Nm',
                'unit' => 'L/Nm',
                'val' => $metrics['blNm'] ?? $metrics['bl_l_nm'] ?? null,
            ],
            'speed' => [
                'label' => 'Speed (Kecepatan)',
                'unit' => 'Knot',
                'val' => $metrics['speed'] ?? null,
            ],
            'bl_ae_1_reffer' => [
                'label' => 'AE 1 Reefer (Max 1 AE)',
                'unit' => 'Reefer',
                'val' => array_key_exists('bl_ae_1_reffer', $metrics)
                    ? ($metrics['bl_ae_1_reffer'] !== null && $metrics['bl_ae_1_reffer'] !== '' ? (int) $metrics['bl_ae_1_reffer'] : null)
                    : ($metrics['blAe1Reefer'] ?? null),
            ],
            'ae_parallel_2' => [
                'label' => 'AE 2 Reefer (Parallel)',
                'unit' => 'Reefer',
                'val' => array_key_exists('ae_parallel_2', $metrics)
                    ? ($metrics['ae_parallel_2'] !== null && $metrics['ae_parallel_2'] !== '' ? (int) $metrics['ae_parallel_2'] : null)
                    : ($metrics['aeParallel2'] ?? null),
            ],
        ];

        $items = [];
        $hasWarning = false;
        $warnings = [];

        foreach ($definitions as $key => $def) {
            $old = $current ? ($current->{$key} !== null ? (int) $current->{$key} : null) : null;
            $new = $def['val'] !== null && $def['val'] !== '' ? (int) $def['val'] : null;
            $diff = null;
            $pct = null;
            $exceeds = false;

            if ($current !== null && $old !== null && $old > 0 && $new !== null) {
                $diff = $new - $old;
                $pct = round(($diff / $old) * 100, 1);
                if (abs($pct) > self::TOLERANCE_PERCENT) {
                    $exceeds = true;
                    $hasWarning = true;
                    $sign = $diff > 0 ? '+' : '';
                    $warnings[] = "{$def['label']}: {$sign}{$pct}% (Saat ini: {$old} {$def['unit']}, Baru: {$new} {$def['unit']})";
                }
            }

            $items[$key] = [
                'key' => $key,
                'label' => $def['label'],
                'unit' => $def['unit'],
                'current' => $old,
                'new' => $new,
                'diff' => $diff,
                'percent' => $pct,
                'exceeds_tolerance' => $exceeds,
            ];
        }

        return [
            'is_new' => $current === null,
            'tolerance_limit' => self::TOLERANCE_PERCENT,
            'has_warning' => $hasWarning,
            'warnings' => $warnings,
            'items' => $items,
        ];
    }

    /**
     * Menerapkan hasil analisis maritim ke tabel fuel_baselines untuk satu kapal.
     *
     * @param  array<string, mixed>|null  $customValues
     */
    public function applyForVessel(
        string $vesselId,
        Carbon $start,
        Carbon $end,
        ?array $customValues = null,
        ?string $vesselName = null,
        ?FuelBaseline $existing = null,
    ): FuelBaseline {
        $cleanVesselId = substr(strtoupper(trim($vesselId)), 0, 3);

        // Pastikan kapal terdaftar di master tabel vessels untuk memenuhi foreign key constraint
        Vessel::firstOrCreate(
            ['vessel_id' => $cleanVesselId],
            ['vessel_name' => $vesselName ?: $cleanVesselId]
        );

        $metrics =
            $customValues ??
            $this->getPreviewForVessel($cleanVesselId, $start, $end)["recommended"];

        $existing = $existing ?? FuelBaseline::where("vessel_id", $cleanVesselId)->first();

        $staticMe = isset($metrics["mePerHour"])
            ? (int) $metrics["mePerHour"]
            : $existing?->static_bl_me ?? 0;
        $staticAe = isset($metrics["aePerHour"])
            ? (int) $metrics["aePerHour"]
            : $existing?->static_bl_ae ?? 0;
        $blNm = isset($metrics["blNm"])
            ? (int) $metrics["blNm"]
            : $existing?->bl_l_nm ?? 0;
        $speed = isset($metrics["speed"])
            ? (int) $metrics["speed"]
            : $existing?->speed ?? 0;
        $meType = $metrics["meFuelType"] ?? ($existing?->me_fuel_type ?? "MFO");
        $aeType = $metrics["aeFuelType"] ?? ($existing?->ae_fuel_type ?? "HSD");

        $blAe1Reefer = array_key_exists("bl_ae_1_reffer", $metrics)
            ? ($metrics["bl_ae_1_reffer"] !== null &&
            $metrics["bl_ae_1_reffer"] !== ""
                ? (int) $metrics["bl_ae_1_reffer"]
                : null)
            : (array_key_exists("blAe1Reefer", $metrics) &&
            $metrics["blAe1Reefer"] !== null
                ? (int) $metrics["blAe1Reefer"]
                : $existing?->bl_ae_1_reffer);

        $aeParallel2 = array_key_exists("ae_parallel_2", $metrics)
            ? ($metrics["ae_parallel_2"] !== null &&
            $metrics["ae_parallel_2"] !== ""
                ? (int) $metrics["ae_parallel_2"]
                : null)
            : (array_key_exists("aeParallel2", $metrics) &&
            $metrics["aeParallel2"] !== null
                ? (int) $metrics["aeParallel2"]
                : $existing?->ae_parallel_2);

        $data = [
            "static_bl_me" => $staticMe,
            "static_bl_ae" => $staticAe,
            "bl_l_nm" => $blNm,
            "speed" => $speed,
            "me_fuel_type" => $meType,
            "ae_fuel_type" => $aeType,
            "bl_ae_1_reffer" => $blAe1Reefer,
            "ae_parallel_2" => $aeParallel2,
        ];

        if ($existing === null) {
            $data["vessel_id"] = $cleanVesselId;
            $data["density"] = $meType === "MFO" ? 991 : 850;
            $data["ss_multiplier_me"] = 2;
            $data["ss_multiplier_ae"] = 2;
            $data["ss_multiplier_me_dynamic"] = 2;
            $data["dynamic_bl_me"] = 0;
        }

        return FuelBaseline::updateOrCreate(["vessel_id" => $cleanVesselId], $data);
    }

    /**
     * Mengambil preview komparasi baseline untuk semua kapal yang memiliki data analisis At Sea.
     *
     * @return array{
     *     total_vessels: int,
     *     new_vessels_count: int,
     *     normal_vessels_count: int,
     *     warning_vessels_count: int,
     *     has_tolerance_warning: bool,
     *     tolerance_limit: float,
     *     warnings_summary: list<string>,
     *     vessels: list<array<string, mixed>>
     * }
     */
    public function getAllPreview(Carbon $start, Carbon $end): array
    {
        $period = $start->toDateString().'|'.$end->toDateString().'|'.$this->passages->dataVersion();
        $fleet = MaritimeCache::remember('maritime.fleet_baseline_v2:'.$period, fn () => $this->passages->fleetForBaseline($start, $end));

        $allBaselines = FuelBaseline::all()->keyBy('vessel_id');

        $vessels = [];
        $newCount = 0;
        $normalCount = 0;
        $warningCount = 0;
        $warningsSummary = [];

        foreach ($fleet as $item) {
            $vesselId = $item['id'];
            $vesselName = $item['name'];
            $current = $allBaselines[$vesselId] ?? null;
            $recommended = $this->extractMetrics($item['headline'], $item['sea_rows']);
            $comparison = $this->compareWithTolerance($current, $recommended);

            if ($current === null) {
                $status = 'new';
                $newCount++;
            } elseif ($comparison['has_warning']) {
                $status = 'warning';
                $warningCount++;
                $warningsSummary[] = "{$vesselName} ({$vesselId}): " . implode(', ', array_map(fn($w) => explode(' (Saat ini:', $w)[0], $comparison['warnings']));
            } else {
                $status = 'normal';
                $normalCount++;
            }

            $vessels[] = [
                'vessel_id' => $vesselId,
                'vessel_name' => $vesselName,
                'status' => $status,
                'exists' => $current !== null,
                'current' => $current ? [
                    'static_bl_me' => $current->static_bl_me,
                    'static_bl_ae' => $current->static_bl_ae,
                    'bl_l_nm' => $current->bl_l_nm,
                    'speed' => $current->speed,
                    'bl_ae_1_reffer' => $current->bl_ae_1_reffer,
                    'ae_parallel_2' => $current->ae_parallel_2,
                    'me_fuel_type' => $current->me_fuel_type,
                    'ae_fuel_type' => $current->ae_fuel_type,
                ] : null,
                'recommended' => $recommended,
                'comparison' => $comparison['items'],
                'has_warning' => $comparison['has_warning'],
                'warnings' => $comparison['warnings'],
            ];
        }

        return [
            'total_vessels' => count($vessels),
            'new_vessels_count' => $newCount,
            'normal_vessels_count' => $normalCount,
            'warning_vessels_count' => $warningCount,
            'has_tolerance_warning' => $warningCount > 0,
            'tolerance_limit' => self::TOLERANCE_PERCENT,
            'warnings_summary' => $warningsSummary,
            'vessels' => $vessels,
        ];
    }

    /**
     * Menerapkan hasil analisis maritim untuk semua kapal sekaligus.
     *
     * @return array{total_updated: int, total_created: int, total: int, warning_vessels: list<string>}
     */
    public function applyForAllVessels(Carbon $start, Carbon $end): array
    {
        $preview = $this->getAllPreview($start, $end);
        $updated = 0;
        $created = 0;
        $warnings = [];

        DB::transaction(function () use ($preview, $start, $end, &$updated, &$created, &$warnings) {
            // Daftarkan sekaligus kapal yang belum ada di master vessels dalam 1 query bulk insert
            $existingVesselIds = Vessel::pluck('vessel_id')->all();
            $missingIds = array_diff(array_column($preview['vessels'], 'vessel_id'), $existingVesselIds);
            if (!empty($missingIds)) {
                $now = now();
                $rows = [];
                foreach ($preview['vessels'] as $item) {
                    if (in_array($item['vessel_id'], $missingIds, true)) {
                        $rows[] = [
                            'vessel_id' => $item['vessel_id'],
                            'vessel_name' => $item['vessel_name'] ?: $item['vessel_id'],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
                Vessel::insert($rows);
            }

            $allBaselines = FuelBaseline::all()->keyBy('vessel_id');

            foreach ($preview['vessels'] as $item) {
                if ($item['exists']) {
                    $updated++;
                } else {
                    $created++;
                }

                if ($item['has_warning']) {
                    $warnings[] = $item['vessel_name'] . ' (' . $item['vessel_id'] . ')';
                }

                $this->applyForVessel(
                    $item['vessel_id'],
                    $start,
                    $end,
                    $item['recommended'],
                    $item['vessel_name'],
                    $allBaselines[$item['vessel_id']] ?? null
                );
            }
        });

        return [
            'total_updated' => $updated,
            'total_created' => $created,
            'total' => count($preview['vessels']),
            'warning_vessels' => $warnings,
        ];
    }
}
