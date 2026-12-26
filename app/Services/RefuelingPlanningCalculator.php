<?php

namespace App\Services;

use Carbon\Carbon;

class RefuelingPlanningCalculator
{
    public function __construct(private RefuelingPlanningMetrics $metrics) {}

    /**
     * Menyusun rencana refueling lengkap (Fase 1 sisa current voyage, Fase 2 next voyage per leg,
     * safety stock, rekomendasi isi BBM, alokasi ROB Tanker berurutan per ETB, dan ringkasan).
     *
     * @param  list<array<string, mixed>>  $dvsReports
     * @param  array<string, array<string, mixed>>  $noonReportByVessel
     * @param  array<string, string>  $portIdMap
     * @param  array<string, string>  $portNameMap
     * @param  array<string, array<string, float>>  $jarakMap
     * @param  array{period: array<string, mixed>, vessels: array<string, array<string, mixed>>}  $metricsBundle
     * @return array{reports: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function buildPlan(
        array $dvsReports,
        array $noonReportByVessel,
        array $portIdMap,
        array $portNameMap,
        array $jarakMap,
        array $metricsBundle,
        float $initialTankerMfo,
        float $initialTankerHsd,
        string $noonReportDate,
    ): array {
        $tankerMfoBalance = max(0.0, $initialTankerMfo);
        $tankerHsdBalance = max(0.0, $initialTankerHsd);

        $vesselProfiles = $metricsBundle['vessels'] ?? [];
        $analysisPeriod = $metricsBundle['period'] ?? [];
        $reports = [];

        $summary = [
            'total_vessels' => 0,
            'vessels_needing_refuel' => 0,
            'vessels_missing_metrics' => 0,
            'total_isi_mfo' => 0.0,
            'total_isi_hsd' => 0.0,
            'remaining_tanker_mfo' => $tankerMfoBalance,
            'remaining_tanker_hsd' => $tankerHsdBalance,
            'total_beli_pertamina_mfo' => 0.0,
            'total_beli_pertamina_hsd' => 0.0,
            'analysis_period' => $analysisPeriod,
        ];

        foreach ($dvsReports as $grouped) {
            $vesselKey = strtoupper(trim((string) ($grouped['vesselid'] ?? '')));
            $vesselProfile = $vesselProfiles[$vesselKey] ?? null;

            $row = $this->calculateVesselRow(
                $grouped,
                $vesselKey,
                $vesselProfile,
                $noonReportByVessel[$vesselKey] ?? null,
                $portIdMap,
                $portNameMap,
                $jarakMap,
                $noonReportDate,
                $analysisPeriod,
            );

            $row = $this->applyTankerAllocation($row, $tankerMfoBalance, $tankerHsdBalance);
            $reports[] = $row;

            $summary['total_vessels']++;
            if (! ($row['metrics_available'] ?? false)) {
                $summary['vessels_missing_metrics']++;
            }

            $isiMfo = (float) ($row['isi_bbm_mfo'] ?? 0);
            $isiHsd = (float) ($row['isi_bbm_hsd'] ?? 0);
            $summary['total_isi_mfo'] += $isiMfo;
            $summary['total_isi_hsd'] += $isiHsd;

            if ($isiMfo > 0 || $isiHsd > 0) {
                $summary['vessels_needing_refuel']++;
            }

            $summary['total_beli_pertamina_mfo'] += (float) ($row['detail']['tanker']['beli_pertamina_mfo'] ?? 0);
            $summary['total_beli_pertamina_hsd'] += (float) ($row['detail']['tanker']['beli_pertamina_hsd'] ?? 0);
        }

        $summary['remaining_tanker_mfo'] = $tankerMfoBalance;
        $summary['remaining_tanker_hsd'] = $tankerHsdBalance;

        return [
            'reports' => $reports,
            'summary' => $summary,
        ];
    }

    /**
     * Memecah rute saat ini berdasarkan posisi terakhir kapal (dari Noon Report) dan selisih hari ke ETB.
     *
     * @return array{0: string, 1: string}
     */
    public function splitRouteByPosition(string $currentRouteWithNext, string $position, ?string $etbDate, string $noonReportDate): array
    {
        $routeArray = array_values(array_filter(explode('.', $currentRouteWithNext), fn (string $v): bool => $v !== ''));
        $positionArray = array_values(array_filter(explode('.', $position), fn (string $v): bool => $v !== ''));
        $positionLength = count($positionArray);

        if ($positionLength === 0 || empty($routeArray)) {
            return [$currentRouteWithNext, ''];
        }

        $etb = $etbDate ? $this->parseDateSafe($etbDate) : null;
        $noon = $this->parseDateSafe($noonReportDate);
        $dayDiff = ($etb !== null && $noon !== null) ? $noon->diffInDays($etb, false) : null;

        $matchIndexes = [];
        for ($i = 0; $i <= count($routeArray) - $positionLength; $i++) {
            if (array_slice($routeArray, $i, $positionLength) === $positionArray) {
                $matchIndexes[] = $i;
            }
        }

        if (empty($matchIndexes)) {
            return [$currentRouteWithNext, ''];
        }

        if ($dayDiff !== null) {
            if ($dayDiff <= 2) {
                $matchIndex = end($matchIndexes);
            } elseif ($dayDiff === 3 || $dayDiff === 4) {
                $count = count($matchIndexes);
                $matchIndex = $count >= 2 ? $matchIndexes[$count - 2] : end($matchIndexes);
            } else {
                $matchIndex = $matchIndexes[0];
            }
        } else {
            $matchIndex = $matchIndexes[0];
        }

        $firstPart = array_slice($routeArray, 0, $matchIndex + 1);
        $secondPart = array_slice($routeArray, $matchIndex + 1);

        return [implode('.', $firstPart), implode('.', $secondPart)];
    }

    /**
     * @param  array<string, mixed>  $grouped
     * @param  array<string, mixed>|null  $vesselProfile
     * @param  array<string, mixed>|null  $robRow
     * @param  array<string, string>  $portIdMap
     * @param  array<string, string>  $portNameMap
     * @param  array<string, array<string, float>>  $jarakMap
     * @param  array<string, mixed>  $analysisPeriod
     * @return array<string, mixed>
     */
    private function calculateVesselRow(
        array $grouped,
        string $vesselKey,
        ?array $vesselProfile,
        ?array $robRow,
        array $portIdMap,
        array $portNameMap,
        array $jarakMap,
        string $noonReportDate,
        array $analysisPeriod,
    ): array {
        $currentRoute = trim((string) ($grouped['from_port'] ?? ''));
        $nextRoute = trim((string) ($grouped['sailing_route'] ?? ''));
        $nextParts = $this->parseRouteParts($nextRoute);
        $firstNextPort = $nextParts[0] ?? '';

        $currentParts = $this->parseRouteParts($currentRoute);
        $lastCurrentPort = ! empty($currentParts) ? end($currentParts) : '';

        $currentRouteWithNext = $currentRoute;
        if ($currentRoute !== '' && $firstNextPort !== '' && $lastCurrentPort !== $firstNextPort) {
            $currentRouteWithNext .= '.'.$firstNextPort;
        } elseif ($currentRoute === '' && $firstNextPort !== '') {
            $currentRouteWithNext = $firstNextPort;
        }

        $noonInfo = $this->parseNoonReport($robRow, $portIdMap);
        $etbRaw = (string) ($grouped['etb'] ?? '');
        $etbDatePart = explode(' ', $etbRaw)[0] ?? null;

        $currentPhase = $this->buildCurrentPhaseLegs(
            $currentRouteWithNext,
            $noonInfo,
            $etbDatePart,
            $noonReportDate,
            $portNameMap,
            $jarakMap,
            $vesselProfile,
        );

        $nextPhase = $this->buildNextPhaseLegs(
            $nextParts,
            $portNameMap,
            $jarakMap,
            $vesselProfile,
        );

        $defaultRate = $this->metrics->resolveLegRate($vesselProfile, null, null);
        $metricsAvailable = $defaultRate['available']
            || $nextPhase['has_any_rate']
            || $currentPhase['has_any_rate'];

        $robMfoPrev = $noonInfo['rob_mfo'];
        $robHsdPrev = $noonInfo['rob_hsd'];

        $robMfoArrival = null;
        $robHsdArrival = null;
        if ($currentPhase['distance_valid'] && $currentPhase['metrics_complete']) {
            if ($robMfoPrev !== null) {
                $robMfoArrival = round($robMfoPrev - $currentPhase['total_mfo'], 1);
            }
            if ($robHsdPrev !== null) {
                $robHsdArrival = round($robHsdPrev - $currentPhase['total_hsd'], 1);
            }
        }

        $currentLegsWithRob = $this->attachRunningRob($currentPhase['legs'], $robMfoPrev, $robHsdPrev);

        $effectiveRobMfo = $robMfoArrival ?? $robMfoPrev;
        $effectiveRobHsd = $robHsdArrival ?? $robHsdPrev;

        $robMfoRounded = $effectiveRobMfo !== null ? floor(max(0.0, $effectiveRobMfo) / 1000.0) * 1000.0 : null;
        $robHsdRounded = $effectiveRobHsd !== null ? floor(max(0.0, $effectiveRobHsd) / 1000.0) * 1000.0 : null;

        $safetyStock = $this->calculateSafetyStock($vesselProfile, $defaultRate);

        $kebutuhanMfo = null;
        $kebutuhanHsd = null;
        $isiBbmMfo = null;
        $isiBbmHsd = null;
        $statusNote = null;

        if (! $metricsAvailable) {
            $statusNote = 'Data performa & baseline tidak ditemukan';
        } elseif (! $nextPhase['distance_valid']) {
            $statusNote = 'Jarak rute next voyage tidak lengkap';
        } elseif (! $nextPhase['metrics_complete']) {
            $statusNote = 'Rate performa tidak lengkap';
        } else {
            $kebutuhanMfo = $this->roundUpToMultiple($nextPhase['total_mfo'], 1000);
            $kebutuhanHsd = $this->roundUpToMultiple($nextPhase['total_hsd'], 1000);

            $baseRobMfo = $robMfoRounded ?? 0.0;
            $baseRobHsd = $robHsdRounded ?? 0.0;

            $robAfterNextMfo = $baseRobMfo - $kebutuhanMfo;
            $robAfterNextHsd = $baseRobHsd - $kebutuhanHsd;

            $isiBbmMfo = $robAfterNextMfo >= $safetyStock['mfo']
                ? 0.0
                : $this->roundUpToMultiple($safetyStock['mfo'] - $robAfterNextMfo, 1000);

            $isiBbmHsd = $robAfterNextHsd >= $safetyStock['hsd']
                ? 0.0
                : $this->roundUpToMultiple($safetyStock['hsd'] - $robAfterNextHsd, 1000);
        }

        $startNextRobMfo = $effectiveRobMfo !== null ? max(0.0, $effectiveRobMfo) + (float) ($isiBbmMfo ?? 0.0) : null;
        $startNextRobHsd = $effectiveRobHsd !== null ? max(0.0, $effectiveRobHsd) + (float) ($isiBbmHsd ?? 0.0) : null;
        $nextLegsWithRob = $this->attachRunningRob($nextPhase['legs'], $startNextRobMfo, $startNextRobHsd);

        $sourceSummary = $this->summarizeLegSources(
            array_merge($currentLegsWithRob, $nextLegsWithRob),
            $defaultRate,
        );

        $meFuelType = $vesselProfile['me_fuel_type'] ?? $defaultRate['me_fuel_type'] ?? 'MFO';
        $aeFuelType = $vesselProfile['ae_fuel_type'] ?? $defaultRate['ae_fuel_type'] ?? 'HSD';

        return [
            'vessel_id' => $vesselKey,
            'vessel_name' => $vesselProfile['vessel_name'] ?? $vesselKey,
            'voyage' => $grouped['voyage'] ?? null,
            'current_route' => $currentRouteWithNext,
            'next_route' => $nextRoute,
            'etb' => $grouped['etb'] ?? null,
            'position_label' => $currentPhase['position_label'],
            'dtg' => $currentPhase['dtg_display'],
            'distance_current' => $currentPhase['total_distance'],
            'distance_next' => $nextPhase['total_distance'],
            'est_days_next' => $nextPhase['total_days'],
            'speed' => $defaultRate['speed'],
            'me_fuel_type' => $meFuelType,
            'ae_fuel_type' => $aeFuelType,
            'me_l_nm' => $defaultRate['me_l_nm'],
            'hsd_per_day' => $defaultRate['hsd_per_day'],
            'metrics_available' => $metricsAvailable,
            'metric_source' => $sourceSummary['key'],
            'metric_source_label' => $sourceSummary['label'],
            'rob_mfo_prev' => $robMfoPrev,
            'rob_hsd_prev' => $robHsdPrev,
            'rob_mfo_arrival' => $robMfoArrival,
            'rob_hsd_arrival' => $robHsdArrival,
            'rob_mfo_effective' => $effectiveRobMfo,
            'rob_hsd_effective' => $effectiveRobHsd,
            'kebutuhan_mfo' => $kebutuhanMfo,
            'kebutuhan_hsd' => $kebutuhanHsd,
            'safety_stock_mfo' => $safetyStock['mfo'],
            'safety_stock_hsd' => $safetyStock['hsd'],
            'isi_bbm_mfo' => $isiBbmMfo,
            'isi_bbm_hsd' => $isiBbmHsd,
            'keterangan' => $statusNote ?? '',
            'status_error' => $statusNote,
            'is_negative_rob' => ($effectiveRobMfo !== null && $effectiveRobMfo < 0)
                || ($effectiveRobHsd !== null && $effectiveRobHsd < 0),
            'detail' => [
                'vessel_id' => $vesselKey,
                'vessel_name' => $vesselProfile['vessel_name'] ?? $vesselKey,
                'voyage' => $grouped['voyage'] ?? null,
                'etb' => $grouped['etb'] ?? null,
                'me_fuel_type' => $meFuelType,
                'ae_fuel_type' => $aeFuelType,
                'analysis_period' => $analysisPeriod,
                'current_phase' => [
                    'route' => $currentRouteWithNext,
                    'distance_total' => $currentPhase['total_distance'],
                    'rob_mfo_prev' => $robMfoPrev,
                    'rob_hsd_prev' => $robHsdPrev,
                    'total_mfo' => round($currentPhase['total_mfo'], 1),
                    'total_hsd' => round($currentPhase['total_hsd'], 1),
                    'rob_mfo_arrival' => $robMfoArrival,
                    'rob_hsd_arrival' => $robHsdArrival,
                    'legs' => $currentLegsWithRob,
                ],
                'next_phase' => [
                    'route' => $nextRoute,
                    'distance_total' => $nextPhase['total_distance'],
                    'total_hours' => $nextPhase['total_hours'],
                    'total_days' => $nextPhase['total_days'],
                    'total_mfo_raw' => round($nextPhase['total_mfo'], 1),
                    'total_hsd_raw' => round($nextPhase['total_hsd'], 1),
                    'kebutuhan_mfo' => $kebutuhanMfo,
                    'kebutuhan_hsd' => $kebutuhanHsd,
                    'safety_stock_mfo' => $safetyStock['mfo'],
                    'safety_stock_hsd' => $safetyStock['hsd'],
                    'rob_mfo_start' => $startNextRobMfo !== null ? round($startNextRobMfo, 1) : null,
                    'rob_hsd_start' => $startNextRobHsd !== null ? round($startNextRobHsd, 1) : null,
                    'isi_bbm_mfo' => $isiBbmMfo,
                    'isi_bbm_hsd' => $isiBbmHsd,
                    'legs' => $nextLegsWithRob,
                ],
                'tanker' => [
                    'tanker_mfo_before' => 0.0,
                    'tanker_hsd_before' => 0.0,
                    'dari_tanker_mfo' => 0.0,
                    'dari_tanker_hsd' => 0.0,
                    'beli_pertamina_mfo' => 0.0,
                    'beli_pertamina_hsd' => 0.0,
                    'tanker_mfo_after' => 0.0,
                    'tanker_hsd_after' => 0.0,
                    'isi_bbm_mfo' => $isiBbmMfo,
                    'isi_bbm_hsd' => $isiBbmHsd,
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function applyTankerAllocation(array $row, float &$tankerMfoBalance, float &$tankerHsdBalance): array
    {
        $tankerMfoBefore = $tankerMfoBalance;
        $tankerHsdBefore = $tankerHsdBalance;

        if ($row['status_error'] !== null) {
            $row['detail']['tanker'] = [
                'tanker_mfo_before' => $tankerMfoBefore,
                'tanker_hsd_before' => $tankerHsdBefore,
                'dari_tanker_mfo' => 0.0,
                'dari_tanker_hsd' => 0.0,
                'beli_pertamina_mfo' => 0.0,
                'beli_pertamina_hsd' => 0.0,
                'tanker_mfo_after' => $tankerMfoBalance,
                'tanker_hsd_after' => $tankerHsdBalance,
                'isi_bbm_mfo' => null,
                'isi_bbm_hsd' => null,
            ];

            return $row;
        }

        $isiMfo = (float) ($row['isi_bbm_mfo'] ?? 0.0);
        $isiHsd = (float) ($row['isi_bbm_hsd'] ?? 0.0);

        $dariTankerMfo = 0.0;
        $beliMfo = 0.0;
        if ($isiMfo > 0) {
            if ($tankerMfoBalance >= $isiMfo) {
                $dariTankerMfo = $isiMfo;
                $tankerMfoBalance -= $isiMfo;
            } else {
                $dariTankerMfo = $tankerMfoBalance;
                $beliMfo = $isiMfo - $tankerMfoBalance;
                $tankerMfoBalance = 0.0;
            }
        }

        $dariTankerHsd = 0.0;
        $beliHsd = 0.0;
        if ($isiHsd > 0) {
            if ($tankerHsdBalance >= $isiHsd) {
                $dariTankerHsd = $isiHsd;
                $tankerHsdBalance -= $isiHsd;
            } else {
                $dariTankerHsd = $tankerHsdBalance;
                $beliHsd = $isiHsd - $tankerHsdBalance;
                $tankerHsdBalance = 0.0;
            }
        }

        $notes = [];
        if ($isiMfo <= 0 && $isiHsd <= 0) {
            $notes[] = 'Tidak perlu isi';
        } else {
            $notes[] = $this->formatFuelAllocationNote('MFO', $isiMfo, $dariTankerMfo, $beliMfo);
            $notes[] = $this->formatFuelAllocationNote('HSD', $isiHsd, $dariTankerHsd, $beliHsd);
        }

        $row['keterangan'] = implode(' | ', $notes);
        $row['detail']['tanker'] = [
            'tanker_mfo_before' => $tankerMfoBefore,
            'tanker_hsd_before' => $tankerHsdBefore,
            'dari_tanker_mfo' => $dariTankerMfo,
            'dari_tanker_hsd' => $dariTankerHsd,
            'beli_pertamina_mfo' => $beliMfo,
            'beli_pertamina_hsd' => $beliHsd,
            'tanker_mfo_after' => $tankerMfoBalance,
            'tanker_hsd_after' => $tankerHsdBalance,
            'isi_bbm_mfo' => $isiMfo,
            'isi_bbm_hsd' => $isiHsd,
        ];

        return $row;
    }

    /**
     * @param  array<string, mixed>|null  $robRow
     * @param  array<string, string>  $portIdMap
     * @return array<string, mixed>
     */
    private function parseNoonReport(?array $robRow, array $portIdMap): array
    {
        $result = [
            'rob_hsd' => null,
            'rob_mfo' => null,
            'dtg' => null,
            'departure_name' => '',
            'destination_name' => '',
            'departure_port' => null,
            'destination_port' => null,
            'pos_port' => '',
            'position' => '',
        ];

        if ($robRow === null) {
            return $result;
        }

        $result['rob_hsd'] = isset($robRow['rob_hsd']) && is_numeric($robRow['rob_hsd']) ? (float) $robRow['rob_hsd'] : null;
        $result['rob_mfo'] = isset($robRow['rob_mfo']) && is_numeric($robRow['rob_mfo']) ? (float) $robRow['rob_mfo'] : null;
        $result['dtg'] = isset($robRow['distance_to_go']) && is_numeric($robRow['distance_to_go']) ? (float) $robRow['distance_to_go'] : null;

        $departureName = strtoupper(trim((string) ($robRow['departure'] ?? '')));
        $destinationName = strtoupper(trim((string) ($robRow['destination'] ?? '')));
        $departurePort = $portIdMap[$departureName] ?? ($portIdMap[MaritimeNames::port($departureName)] ?? null);
        $destinationPort = $portIdMap[$destinationName] ?? ($portIdMap[MaritimeNames::port($destinationName)] ?? null);

        $posPort = strtoupper(trim((string) ($robRow['pos'] ?? '')));
        $parts = preg_split('/[\s,.\-]+/', $posPort, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lastTwoCombined = trim(implode(' ', array_slice($parts, -2)));
        $lastPos = ! empty($parts) ? (string) end($parts) : null;

        $lastPosId = $portIdMap[$lastTwoCombined] ?? ($portIdMap[MaritimeNames::port($lastTwoCombined)] ?? null);
        if ($lastPosId === null && $lastPos !== null) {
            $lastPosId = $portIdMap[$lastPos] ?? ($portIdMap[MaritimeNames::port($lastPos)] ?? null);
        }

        $position = '';
        if ($departurePort || $destinationPort) {
            $position = ($departurePort ?? '').'.'.($destinationPort ?? '');
        }
        if ($posPort !== '') {
            $position = $lastPosId ?? '';
        }

        $result['departure_name'] = $departureName;
        $result['destination_name'] = $destinationName;
        $result['departure_port'] = $departurePort;
        $result['destination_port'] = $destinationPort;
        $result['pos_port'] = $posPort;
        $result['position'] = $position;

        return $result;
    }

    /**
     * @param  array<string, mixed>  $noonInfo
     * @param  array<string, string>  $portNameMap
     * @param  array<string, array<string, float>>  $jarakMap
     * @param  array<string, mixed>|null  $vesselProfile
     * @return array<string, mixed>
     */
    private function buildCurrentPhaseLegs(
        string $currentRouteWithNext,
        array $noonInfo,
        ?string $etbDatePart,
        string $noonReportDate,
        array $portNameMap,
        array $jarakMap,
        ?array $vesselProfile,
    ): array {
        $legs = [];
        $dtgDisplay = $noonInfo['dtg'];
        $positionLabel = '-';
        $distanceValid = false;
        $totalDistance = null;

        if ($noonInfo['dtg'] !== null) {
            $positionLabel = 'AT SEA ('.trim(($noonInfo['departure_port'] ?: $noonInfo['departure_name'] ?: '?').' → '.($noonInfo['destination_port'] ?: $noonInfo['destination_name'] ?: '?')).')';
            [, $part2] = $this->splitRouteByPosition($currentRouteWithNext, $noonInfo['position'], $etbDatePart, $noonReportDate);

            if ($part2 !== '') {
                $part2Ports = array_values(array_filter(explode('.', $part2), fn (string $v): bool => $v !== ''));
                $firstTargetCode = $part2Ports[0] ?? ($noonInfo['destination_port'] ?? '');
                $originCode = $noonInfo['departure_port'] ?: 'AT SEA';
                $originCanonical = MaritimeNames::port($noonInfo['departure_name'] ?: ($portNameMap[$originCode] ?? ''));
                $destCanonical = MaritimeNames::port($portNameMap[$firstTargetCode] ?? $noonInfo['destination_name']);

                $legs[] = $this->calculateLeg(
                    'current',
                    1,
                    $originCode,
                    $originCanonical !== '' ? $originCanonical : ($noonInfo['departure_name'] ?: 'AT SEA'),
                    $firstTargetCode,
                    $destCanonical !== '' ? $destCanonical : $firstTargetCode,
                    (float) $noonInfo['dtg'],
                    $vesselProfile,
                    true,
                );

                $seq = 2;
                for ($i = 0; $i < count($part2Ports) - 1; $i++) {
                    $fromCode = $part2Ports[$i];
                    $toCode = $part2Ports[$i + 1];
                    if ($fromCode === $toCode) {
                        continue;
                    }
                    $dist = isset($jarakMap[$fromCode][$toCode]) ? (float) $jarakMap[$fromCode][$toCode] : null;
                    $legs[] = $this->calculateLeg(
                        'current',
                        $seq++,
                        $fromCode,
                        $this->canonicalPortName($fromCode, $portNameMap),
                        $toCode,
                        $this->canonicalPortName($toCode, $portNameMap),
                        $dist,
                        $vesselProfile,
                        false,
                    );
                }
            }
        } elseif ($noonInfo['rob_hsd'] !== null || $noonInfo['rob_mfo'] !== null) {
            $dtgDisplay = 'AT PORT';
            $positionLabel = 'AT PORT ('.($noonInfo['position'] ?: ($noonInfo['pos_port'] ?: '-')).')';

            if ($noonInfo['position'] !== '') {
                [$part1, $part2] = $this->splitRouteByPosition($currentRouteWithNext, $noonInfo['position'], $etbDatePart, $noonReportDate);

                if ($part2 !== '') {
                    $part1Arr = array_values(array_filter(explode('.', $part1), fn (string $v): bool => $v !== ''));
                    $lastOfPart1 = end($part1Arr) ?: $noonInfo['position'];
                    $ports = array_values(array_filter(explode('.', $lastOfPart1.'.'.$part2), fn (string $v): bool => $v !== ''));
                    $seq = 1;
                    for ($i = 0; $i < count($ports) - 1; $i++) {
                        $fromCode = $ports[$i];
                        $toCode = $ports[$i + 1];
                        if ($fromCode === $toCode) {
                            continue;
                        }
                        $dist = isset($jarakMap[$fromCode][$toCode]) ? (float) $jarakMap[$fromCode][$toCode] : null;
                        $legs[] = $this->calculateLeg(
                            'current',
                            $seq++,
                            $fromCode,
                            $this->canonicalPortName($fromCode, $portNameMap),
                            $toCode,
                            $this->canonicalPortName($toCode, $portNameMap),
                            $dist,
                            $vesselProfile,
                            false,
                        );
                    }
                } elseif (str_contains($currentRouteWithNext, $noonInfo['position'])) {
                    $distanceValid = true;
                    $totalDistance = 0.0;
                }
            }
        }

        $metricsComplete = true;
        $hasAnyRate = false;
        $sumDistance = 0.0;
        $sumMfo = 0.0;
        $sumHsd = 0.0;

        if (! empty($legs)) {
            $distanceValid = true;
            foreach ($legs as $leg) {
                if ($leg['distance'] === null) {
                    $distanceValid = false;
                } else {
                    $sumDistance += (float) $leg['distance'];
                }

                if ($leg['rate_available']) {
                    $hasAnyRate = true;
                    $sumMfo += (float) ($leg['fuel_mfo'] ?? 0.0);
                    $sumHsd += (float) ($leg['fuel_hsd'] ?? 0.0);
                } else {
                    $metricsComplete = false;
                }
            }

            $totalDistance = $distanceValid ? round($sumDistance, 1) : null;
        }

        return [
            'legs' => $legs,
            'dtg_display' => $dtgDisplay,
            'position_label' => $positionLabel,
            'distance_valid' => $distanceValid,
            'metrics_complete' => $metricsComplete,
            'has_any_rate' => $hasAnyRate,
            'total_distance' => $totalDistance,
            'total_mfo' => ($metricsComplete && $distanceValid) ? $sumMfo : 0.0,
            'total_hsd' => ($metricsComplete && $distanceValid) ? $sumHsd : 0.0,
        ];
    }

    /**
     * @param  list<string>  $nextParts
     * @param  array<string, string>  $portNameMap
     * @param  array<string, array<string, float>>  $jarakMap
     * @param  array<string, mixed>|null  $vesselProfile
     * @return array<string, mixed>
     */
    private function buildNextPhaseLegs(
        array $nextParts,
        array $portNameMap,
        array $jarakMap,
        ?array $vesselProfile,
    ): array {
        $legs = [];
        $seq = 1;
        $distanceValid = true;
        $metricsComplete = true;
        $hasAnyRate = false;
        $sumDistance = 0.0;
        $sumHours = 0.0;
        $sumMfo = 0.0;
        $sumHsd = 0.0;

        for ($i = 0; $i < count($nextParts) - 1; $i++) {
            $fromCode = $nextParts[$i];
            $toCode = $nextParts[$i + 1];
            if ($fromCode === $toCode) {
                continue;
            }
            $dist = isset($jarakMap[$fromCode][$toCode]) ? (float) $jarakMap[$fromCode][$toCode] : null;
            $leg = $this->calculateLeg(
                'next',
                $seq++,
                $fromCode,
                $this->canonicalPortName($fromCode, $portNameMap),
                $toCode,
                $this->canonicalPortName($toCode, $portNameMap),
                $dist,
                $vesselProfile,
                false,
            );
            $legs[] = $leg;

            if ($leg['distance'] === null) {
                $distanceValid = false;
            } else {
                $sumDistance += (float) $leg['distance'];
            }

            if ($leg['rate_available']) {
                $hasAnyRate = true;
                $sumHours += (float) ($leg['hours'] ?? 0.0);
                $sumMfo += (float) ($leg['fuel_mfo'] ?? 0.0);
                $sumHsd += (float) ($leg['fuel_hsd'] ?? 0.0);
            } else {
                $metricsComplete = false;
            }
        }

        if (empty($legs)) {
            $distanceValid = false;
            $metricsComplete = false;
        }

        $totalDistance = $distanceValid ? round($sumDistance, 1) : null;
        $totalHours = ($distanceValid && $metricsComplete) ? round($sumHours, 1) : null;
        $totalDays = $totalHours !== null ? round($totalHours / 24.0, 2) : null;

        return [
            'legs' => $legs,
            'distance_valid' => $distanceValid,
            'metrics_complete' => $metricsComplete,
            'has_any_rate' => $hasAnyRate,
            'total_distance' => $totalDistance,
            'total_hours' => $totalHours,
            'total_days' => $totalDays,
            'total_mfo' => ($distanceValid && $metricsComplete) ? $sumMfo : 0.0,
            'total_hsd' => ($distanceValid && $metricsComplete) ? $sumHsd : 0.0,
        ];
    }

    /**
     * Menghitung konsumsi hybrid untuk satu leg:
     * - ME berbasis jarak (Jarak * L/NM, ke MFO atau HSD sesuai me_fuel_type kapal)
     * - AE/Aux berbasis waktu berlayar (Hari * L/hari)
     *
     * @param  array<string, mixed>|null  $vesselProfile
     * @return array<string, mixed>
     */
    private function calculateLeg(
        string $phase,
        int $order,
        string $fromCode,
        string $fromCanonicalName,
        string $toCode,
        string $toCanonicalName,
        ?float $distance,
        ?array $vesselProfile,
        bool $isDtg,
    ): array {
        $rate = $this->metrics->resolveLegRate(
            $vesselProfile,
            $fromCanonicalName,
            $toCanonicalName,
        );

        $hours = null;
        $days = null;
        $fuelMfo = null;
        $fuelHsd = null;

        if ($distance !== null && $rate['available'] && $rate['speed'] !== null && $rate['speed'] > 0) {
            $hours = $distance / $rate['speed'];
            $days = $hours / 24.0;

            $meFuel = $rate['me_l_nm'] !== null ? $distance * $rate['me_l_nm'] : 0.0;
            $auxMfo = $days * $rate['mfo_aux_per_day'];
            $auxHsd = $days * $rate['hsd_per_day'];

            if ($rate['me_fuel_type'] === 'HSD') {
                $fuelMfo = round($auxMfo, 1);
                $fuelHsd = round($meFuel + $auxHsd, 1);
            } else {
                $fuelMfo = round($meFuel + $auxMfo, 1);
                $fuelHsd = round($auxHsd, 1);
            }
        }

        return [
            'phase' => $phase,
            'order' => $order,
            'is_dtg' => $isDtg,
            'from_code' => $fromCode,
            'from_name' => $fromCanonicalName,
            'to_code' => $toCode,
            'to_name' => $toCanonicalName,
            'distance' => $distance !== null ? round($distance, 1) : null,
            'speed' => $rate['speed'],
            'hours' => $hours !== null ? round($hours, 1) : null,
            'days' => $days !== null ? round($days, 2) : null,
            'me_l_nm' => $rate['me_l_nm'],
            'hsd_per_day' => $rate['hsd_per_day'],
            'me_fuel_type' => $rate['me_fuel_type'],
            'rate_available' => $rate['available'],
            'source' => $rate['source'],
            'source_label' => $rate['source_label'],
            'route_me_reports' => $rate['route_me_reports'],
            'fuel_mfo' => $fuelMfo,
            'fuel_hsd' => $fuelHsd,
            'rob_mfo_after' => null,
            'rob_hsd_after' => null,
        ];
    }

    /**
     * Menghitung Safety Stock MFO & HSD berdasarkan konsumsi harian dan multiplier fuel_baselines (default 2 hari).
     *
     * @param  array<string, mixed>|null  $vesselProfile
     * @param  array<string, mixed>  $defaultRate
     * @return array{mfo: float, hsd: float}
     */
    private function calculateSafetyStock(?array $vesselProfile, array $defaultRate): array
    {
        if (! $defaultRate['available']) {
            return ['mfo' => 0.0, 'hsd' => 0.0];
        }

        $multMe = (float) ($vesselProfile['ss_multiplier_me'] ?? RefuelingPlanningMetrics::DEFAULT_SS_MULTIPLIER);
        $multAe = (float) ($vesselProfile['ss_multiplier_ae'] ?? RefuelingPlanningMetrics::DEFAULT_SS_MULTIPLIER);

        $overall = $vesselProfile['overall'] ?? null;
        $baseline = $vesselProfile['baseline'] ?? null;
        $speed = (float) ($defaultRate['speed'] ?? 0.0);
        $meLnm = (float) ($defaultRate['me_l_nm'] ?? 0.0);
        $meDailyEstimated = ($speed > 0 && $meLnm > 0) ? ($meLnm * $speed * 24.0) : (float) ($baseline['me_per_day'] ?? 0.0);

        $hsdDailyAux = (float) ($defaultRate['hsd_per_day'] ?? 0.0);
        $mfoDailyAux = (float) ($defaultRate['mfo_aux_per_day'] ?? 0.0);

        if ($defaultRate['me_fuel_type'] === 'HSD') {
            $meHsdDaily = (float) ($overall['me_hsd_per_day'] ?? $meDailyEstimated);
            $ssMfo = round($mfoDailyAux * $multAe, 0);
            $ssHsd = round(($meHsdDaily * $multMe) + ($hsdDailyAux * $multAe), 0);
        } else {
            $mfoDaily = isset($overall['mfo_per_day']) && $overall['mfo_per_day'] > 0
                ? (float) $overall['mfo_per_day']
                : ($meDailyEstimated + $mfoDailyAux);
            $ssMfo = round($mfoDaily * $multMe, 0);
            $ssHsd = round($hsdDailyAux * $multAe, 0);
        }

        return [
            'mfo' => max(0.0, $ssMfo),
            'hsd' => max(0.0, $ssHsd),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $legs
     * @return list<array<string, mixed>>
     */
    private function attachRunningRob(array $legs, ?float $startMfo, ?float $startHsd): array
    {
        $runningMfo = $startMfo;
        $runningHsd = $startHsd;

        foreach ($legs as &$leg) {
            if ($runningMfo !== null && $leg['fuel_mfo'] !== null) {
                $runningMfo = round($runningMfo - (float) $leg['fuel_mfo'], 1);
                $leg['rob_mfo_after'] = $runningMfo;
            }
            if ($runningHsd !== null && $leg['fuel_hsd'] !== null) {
                $runningHsd = round($runningHsd - (float) $leg['fuel_hsd'], 1);
                $leg['rob_hsd_after'] = $runningHsd;
            }
        }
        unset($leg);

        return $legs;
    }

    /**
     * @param  list<array<string, mixed>>  $allLegs
     * @param  array<string, mixed>  $defaultRate
     * @return array{key: string, label: string}
     */
    private function summarizeLegSources(array $allLegs, array $defaultRate): array
    {
        $total = 0;
        $routeCount = 0;
        $vesselAvgCount = 0;
        $baselineCount = 0;

        foreach ($allLegs as $leg) {
            if (! ($leg['rate_available'] ?? false)) {
                continue;
            }
            $total++;
            if ($leg['source'] === 'route_history') {
                $routeCount++;
            } elseif ($leg['source'] === 'vessel_avg') {
                $vesselAvgCount++;
            } elseif ($leg['source'] === 'fuel_baseline') {
                $baselineCount++;
            }
        }

        if ($total === 0) {
            return [
                'key' => $defaultRate['source'],
                'label' => $defaultRate['source_label'],
            ];
        }

        if ($routeCount === $total) {
            return ['key' => 'route_history', 'label' => 'Riwayat Rute'];
        }
        if ($routeCount > 0) {
            return ['key' => 'mixed', 'label' => 'Rute + Kapal'];
        }
        if ($vesselAvgCount > 0) {
            return ['key' => 'vessel_avg', 'label' => 'Rata-rata Kapal'];
        }
        if ($baselineCount > 0) {
            return ['key' => 'fuel_baseline', 'label' => 'Baseline'];
        }

        return ['key' => 'unavailable', 'label' => 'Tidak Tersedia'];
    }

    /**
     * @return list<string>
     */
    private function parseRouteParts(string $route): array
    {
        $route = strtoupper(trim($route));
        if ($route === '') {
            return [];
        }

        $parts = preg_split('/\s*-\s*|,|_|\s+|\./', $route) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn (string $v): bool => $v !== ''));
    }

    /**
     * @param  array<string, string>  $portNameMap
     */
    private function canonicalPortName(string $portCode, array $portNameMap): string
    {
        $code = strtoupper(trim($portCode));
        $name = $portNameMap[$code] ?? $code;

        return MaritimeNames::port($name) ?: $code;
    }

    private function roundUpToMultiple(float $value, int $multiple): float
    {
        if ($value <= 0) {
            return 0.0;
        }

        return ceil($value / $multiple) * $multiple;
    }

    private function formatFuelAllocationNote(string $fuel, float $isi, float $dariTanker, float $beliPertamina): string
    {
        if ($isi <= 0) {
            return "{$fuel}: Tidak perlu isi";
        }
        if ($beliPertamina > 0 && $dariTanker > 0) {
            return "{$fuel}: Tanker ".$this->formatLiters($dariTanker).' L + Beli Pertamina '.$this->formatLiters($beliPertamina).' L';
        }
        if ($beliPertamina > 0) {
            return "{$fuel}: Beli Pertamina ".$this->formatLiters($beliPertamina).' L';
        }

        return "{$fuel}: Isi dari Tanker ".$this->formatLiters($dariTanker).' L';
    }

    private function formatLiters(float $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    private function parseDateSafe(string $date): ?Carbon
    {
        try {
            return Carbon::createFromFormat('d/m/Y', trim($date));
        } catch (\Throwable) {
            return null;
        }
    }
}
