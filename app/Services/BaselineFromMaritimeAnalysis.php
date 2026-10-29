<?php

namespace App\Services;

use App\Models\FuelBaseline;
use Carbon\Carbon;

class BaselineFromMaritimeAnalysis
{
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

        // 6. Reefer yang biasa untuk 1 AE dan 2 AE paralel (angka 95%, tanpa laporan reefer salah ketik)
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
        $passages = $this->passages->forVessel($vesselId, $start, $end);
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
     * Menerapkan hasil analisis maritim ke tabel fuel_baselines untuk satu kapal.
     *
     * @param  array<string, mixed>|null  $customValues
     */
    public function applyForVessel(
        string $vesselId,
        Carbon $start,
        Carbon $end,
        ?array $customValues = null,
    ): FuelBaseline {
        $metrics =
            $customValues ??
            $this->getPreviewForVessel($vesselId, $start, $end)["recommended"];

        $existing = FuelBaseline::where("vessel_id", $vesselId)->first();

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
            $data["vessel_id"] = $vesselId;
            $data["density"] = $meType === "MFO" ? 991 : 850;
            $data["ss_multiplier_me"] = 2;
            $data["ss_multiplier_ae"] = 2;
            $data["ss_multiplier_me_dynamic"] = 2;
            $data["dynamic_bl_me"] = 0;
        }

        return FuelBaseline::updateOrCreate(["vessel_id" => $vesselId], $data);
    }
}
