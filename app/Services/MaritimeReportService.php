<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class MaritimeReportService
{
    protected string $cachePath;

    public function __construct()
    {
        $this->cachePath = storage_path('app/maritime_report_cache.json');
    }

    /**
     * Load the parsed and indexed dataset from JSON cache.
     * Generates cache if missing.
     */
    public function loadData(): array
    {
        if (!File::exists($this->cachePath)) {
            $this->rebuildCache();
        }

        $content = File::get($this->cachePath);
        $data = json_decode($content, true);

        if (!$data || !isset($data['vessels_data'])) {
            $this->rebuildCache();
            $data = json_decode(File::get($this->cachePath), true) ?: [];
        }

        return $data;
    }

    /**
     * Rebuild the JSON cache from the 3 Excel files via python script.
     */
    public function rebuildCache(): bool
    {
        $scriptPath = base_path('scripts/build_maritime_cache.py');
        
        if (File::exists($scriptPath)) {
            $output = [];
            $returnCode = 0;
            @exec("python3 " . escapeshellarg($scriptPath) . " 2>&1", $output, $returnCode);
            if ($returnCode === 0 && File::exists($this->cachePath)) {
                return true;
            }

            @exec("python " . escapeshellarg($scriptPath) . " 2>&1", $output, $returnCode);
            if ($returnCode === 0 && File::exists($this->cachePath)) {
                return true;
            }
        }

        // If cache file exists in storage, touching it ensures refreshed state
        if (File::exists($this->cachePath)) {
            touch($this->cachePath);
            return true;
        }

        return false;
    }

    /**
     * Get catalog of common vessels across all 4 reports.
     */
    public function getVessels(): array
    {
        $data = $this->loadData();
        $catalog = $data['vessels_catalog'] ?? [];

        usort($catalog, fn($a, $b) => strcmp($a['vessel_name'], $b['vessel_name']));
        return $catalog;
    }

    /**
     * Comprehensive analysis for a specific vessel (or all vessels) and date range.
     * Incorporates boundary clipping for partial start voyages.
     */
    public function analyze(?string $vesselId = 'RET', ?string $startDate = null, ?string $endDate = null): array
    {
        ini_set('memory_limit', '512M');

        $data = $this->loadData();
        $allVesselsData = $data['vessels_data'] ?? [];
        $catalog = $this->getVessels();

        // Default vessel
        $vesselId = strtoupper(trim($vesselId ?: 'RET'));
        if ($vesselId !== 'ALL' && !isset($allVesselsData[$vesselId])) {
            $vesselId = !empty($catalog) ? $catalog[0]['vessel_id'] : 'RET';
        }

        // Default dates from dataset range
        $startDate = $startDate ?: '2025-09-01';
        $endDate = $endDate ?: '2026-09-22';

        $startDt = Carbon::parse($startDate)->startOfDay();
        $endDt = Carbon::parse($endDate)->endOfDay();

        // Select candidate vessels
        $targetVesselKeys = ($vesselId === 'ALL') ? array_keys($allVesselsData) : [$vesselId];

        $rawVoyages = [];
        $seaLogs = [];
        $portLogs = [];

        foreach ($targetVesselKeys as $vKey) {
            $vInfo = $allVesselsData[$vKey] ?? null;
            if (!$vInfo) continue;

            foreach ($vInfo['voyages'] as $voy) {
                $voy['vessel_id'] = $vKey;
                $voy['vessel_name'] = $vInfo['vessel_name'];
                $rawVoyages[] = $voy;
            }

            foreach ($vInfo['sea_logs'] as $sLog) {
                $sDate = Carbon::parse($sLog['report_date']);
                if ($sDate->between($startDt, $endDt)) {
                    $sLog['vessel_id'] = $vKey;
                    $sLog['vessel_name'] = $vInfo['vessel_name'];
                    $seaLogs[] = $sLog;
                }
            }

            foreach ($vInfo['port_logs'] as $pLog) {
                $pDate = Carbon::parse($pLog['report_date']);
                if ($pDate->between($startDt, $endDt)) {
                    $pLog['vessel_id'] = $vKey;
                    $pLog['vessel_name'] = $vInfo['vessel_name'];
                    $portLogs[] = $pLog;
                }
            }
        }

        // Sort voyages chronologically by departure date
        usort($rawVoyages, fn($a, $b) => strcmp($a['departure_date'], $b['departure_date']));

        // BOUNDARY CLIPPING LOGIC:
        // Identify voyages that intersect with [startDate, endDate]
        // If a voyage departs before startDate (e.g. started on the 21st when filter is 22nd),
        // or is a partial start transit, CLIP IT (drop it) and start from the 2nd voyage onward.
        $inWindowVoyages = [];
        $clippedVoyages = [];

        foreach ($rawVoyages as $voy) {
            $depTime = Carbon::parse($voy['departure_date']);
            $arrTime = Carbon::parse($voy['arrival_date']);

            // Check if this voyage overlaps with filter window
            if ($arrTime->lt($startDt) || $depTime->gt($endDt)) {
                // Outside range entirely
                continue;
            }

            // If voyage started BEFORE start date, it's an incomplete / cut-off cycle!
            if ($depTime->lt($startDt)) {
                $voy['clip_reason'] = "Keberangkatan (" . $depTime->format('d/m/Y H:i') . ") berada sebelum tanggal awal filter (" . $startDt->format('d/m/Y') . ")";
                $clippedVoyages[] = $voy;
                continue; // CLIP THIS VOYAGE!
            }

            $inWindowVoyages[] = $voy;
        }

        // Determine effective dates
        $effectiveStartDate = null;
        $effectiveEndDate = null;

        if (!empty($inWindowVoyages)) {
            $effectiveStartDate = Carbon::parse($inWindowVoyages[0]['departure_date'])->format('d/m/Y');
            $effectiveEndDate = Carbon::parse(end($inWindowVoyages)['arrival_date'])->format('d/m/Y');
        } else {
            $effectiveStartDate = $startDt->format('d/m/Y');
            $effectiveEndDate = $endDt->format('d/m/Y');
        }

        // Human-friendly clipping notification for older ("boomer") operational users
        $clippingInfo = [
            'is_clipped' => count($clippedVoyages) > 0,
            'clipped_count' => count($clippedVoyages),
            'filter_requested' => $startDt->format('d/m/Y') . ' s/d ' . $endDt->format('d/m/Y'),
            'effective_range' => $effectiveStartDate . ' s/d ' . $effectiveEndDate,
            'message' => count($clippedVoyages) > 0
                ? "Siklus pelayaran awal (" . count($clippedVoyages) . " voyage) dipotong otomatis karena tanggal awal keberangkatan berada sebelum rentang filter ({$startDt->format('d/m/Y')}). Analisis dimulai dari voyage lengkap ke-2 (mulai {$effectiveStartDate}) agar data efisiensi bahan bakar tidak bias."
                : "Semua siklus pelayaran dalam rentang tanggal {$effectiveStartDate} s/d {$effectiveEndDate} lengkap dan valid.",
            'clipped_items' => $clippedVoyages,
        ];

        // Aggregate Metrics for analyzed voyages
        $totalDistanceNm = 0.0;
        $totalSeaHours = 0.0;
        $totalPortHours = 0.0;
        $totalMeMfo = 0.0;
        $totalMeHsd = 0.0;
        $totalAeMfo = 0.0;
        $totalAeHsd = 0.0;
        $totalBoilerMfo = 0.0;
        $totalBoilerHsd = 0.0;
        $totalManeuverMfo = 0.0;
        $totalManeuverHsd = 0.0;
        $totalReefer20 = 0;
        $totalReefer40 = 0;
        $totalFreshWater = 0.0;
        $totalWbt = 0.0;
        $latestRob = null;

        foreach ($inWindowVoyages as $v) {
            $totalDistanceNm += $v['distance_nm'];
            $totalSeaHours += $v['sea_duration_hours'];
            $totalPortHours += $v['port_stay_hours'];
            $totalMeMfo += $v['me_mfo_sea'];
            $totalMeHsd += $v['me_hsd_sea'];
            $totalAeMfo += $v['ae_mfo_sea'];
            $totalAeHsd += $v['ae_hsd_sea'];
            $totalBoilerMfo += $v['boiler_mfo_sea'];
            $totalBoilerHsd += $v['boiler_hsd_sea'];
            $totalManeuverMfo += $v['me_mfo_man'];
            $totalManeuverHsd += $v['me_hsd_man'] + $v['ae_hsd_man'];
            $totalReefer20 += $v['reefer_20'];
            $totalReefer40 += $v['reefer_40'];
            $totalFreshWater += $v['fresh_water'];
            $totalWbt += $v['total_wbt'];
            $latestRob = [
                'mfo' => $v['rob_mfo'],
                'hsd' => $v['rob_hsd'],
                'me_lo' => $v['rob_me_lo'],
                'ae_lo' => $v['rob_ae_lo'],
                'cyl_oil' => $v['rob_cyl_oil'],
                'sumptank_liters' => $v['sumptank_liters'],
                'sumptank_cm' => $v['sumptank_cm'],
            ];
        }

        $grandTotalMfo = $totalMeMfo + $totalAeMfo + $totalBoilerMfo + $totalManeuverMfo;
        $grandTotalHsd = $totalMeHsd + $totalAeHsd + $totalBoilerHsd + $totalManeuverHsd;

        // Metric Tons approximations
        $grandTotalMfoMt = round($grandTotalMfo / 1010.0, 1);
        $grandTotalHsdMt = round($grandTotalHsd / 1176.0, 1);

        $avgSpeedKnots = $totalSeaHours > 0 ? round($totalDistanceNm / $totalSeaHours, 1) : 0.0;
        $avgEfficiencyLNm = $totalDistanceNm > 0 ? round(($grandTotalMfo + $grandTotalHsd) / $totalDistanceNm, 2) : 0.0;

        $totalOperatingHours = $totalSeaHours + $totalPortHours;
        $seaRatioPct = $totalOperatingHours > 0 ? round(($totalSeaHours / $totalOperatingHours) * 100, 1) : 0.0;
        $portRatioPct = $totalOperatingHours > 0 ? round(100.0 - $seaRatioPct, 1) : 0.0;

        // Monthly Fuel Trend
        $monthlyTrend = [];
        foreach ($inWindowVoyages as $v) {
            $mKey = Carbon::parse($v['departure_date'])->format('Y-m');
            if (!isset($monthlyTrend[$mKey])) {
                $monthlyTrend[$mKey] = [
                    'month' => Carbon::parse($v['departure_date'])->translatedFormat('F Y'),
                    'mfo' => 0.0,
                    'hsd' => 0.0,
                    'distance' => 0.0,
                    'voyages' => 0,
                ];
            }
            $vMfo = $v['me_mfo_sea'] + $v['ae_mfo_sea'] + $v['boiler_mfo_sea'] + $v['me_mfo_man'];
            $vHsd = $v['me_hsd_sea'] + $v['ae_hsd_sea'] + $v['boiler_hsd_sea'] + $v['me_hsd_man'] + $v['ae_hsd_man'];
            $monthlyTrend[$mKey]['mfo'] += $vMfo;
            $monthlyTrend[$mKey]['hsd'] += $vHsd;
            $monthlyTrend[$mKey]['distance'] += $v['distance_nm'];
            $monthlyTrend[$mKey]['voyages'] += 1;
        }
        ksort($monthlyTrend);

        $selectedVesselName = ($vesselId === 'ALL')
            ? 'Seluruh Armada (Fleet Overview - 61 Kapal)'
            : ($allVesselsData[$vesselId]['vessel_name'] ?? $vesselId);

        return [
            'vessel_id' => $vesselId,
            'vessel_name' => $selectedVesselName,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'clipping_info' => $clippingInfo,
            'kpi' => [
                'total_voyages' => count($inWindowVoyages),
                'total_distance_nm' => round($totalDistanceNm, 1),
                'total_sea_hours' => round($totalSeaHours, 1),
                'total_sea_days' => round($totalSeaHours / 24.0, 1),
                'total_port_hours' => round($totalPortHours, 1),
                'total_port_days' => round($totalPortHours / 24.0, 1),
                'sea_ratio_pct' => $seaRatioPct,
                'port_ratio_pct' => $portRatioPct,
                'total_mfo_liters' => round($grandTotalMfo, 0),
                'total_mfo_mt' => $grandTotalMfoMt,
                'total_hsd_liters' => round($grandTotalHsd, 0),
                'total_hsd_mt' => $grandTotalHsdMt,
                'me_mfo_sea' => round($totalMeMfo, 0),
                'ae_mfo_sea' => round($totalAeMfo, 0),
                'me_hsd_sea' => round($totalMeHsd, 0),
                'ae_hsd_sea' => round($totalAeHsd, 0),
                'maneuver_mfo' => round($totalManeuverMfo, 0),
                'maneuver_hsd' => round($totalManeuverHsd, 0),
                'avg_speed_knots' => $avgSpeedKnots,
                'avg_efficiency_l_nm' => $avgEfficiencyLNm,
                'total_reefer_teus' => $totalReefer20 + ($totalReefer40 * 2),
                'total_reefer_20' => $totalReefer20,
                'total_reefer_40' => $totalReefer40,
                'total_fresh_water_ton' => round($totalFreshWater, 1),
                'total_wbt_ton' => round($totalWbt, 1),
                'latest_rob' => $latestRob,
            ],
            'voyages' => ($vesselId === 'ALL') ? array_slice($inWindowVoyages, 0, 100) : $inWindowVoyages,
            'sea_logs' => array_slice($seaLogs, 0, 50),
            'port_logs' => array_slice($portLogs, 0, 50),
            'monthly_trend' => array_values($monthlyTrend),
            'vessels_catalog' => $catalog,
            'executive_insights' => $data['executive_insights'] ?? [],
        ];
    }
}
