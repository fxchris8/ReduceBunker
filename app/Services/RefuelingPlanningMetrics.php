<?php

namespace App\Services;

use App\Models\FuelBaseline;
use Carbon\Carbon;

class RefuelingPlanningMetrics
{
    public const DEFAULT_PERIOD = '6m';

    public const MIN_ROUTE_REPORTS = 2;

    public const DEFAULT_SS_MULTIPLIER = 2.0;

    /** @var array<string, int> */
    public const PERIOD_MONTHS = [
        '3m' => 3,
        '6m' => 6,
        '12m' => 12,
    ];

    public function __construct(private VesselPassages $passages) {}

    /**
     * Resolusi preset periode analisis maritim ke rentang tanggal Asia/Jakarta.
     *
     * @return array{preset: string, months: int, start: Carbon, end: Carbon, start_date: string, end_date: string}
     */
    public function resolvePeriod(?string $preset = null, ?Carbon $referenceDate = null): array
    {
        $key = $preset !== null && isset(self::PERIOD_MONTHS[$preset]) ? $preset : self::DEFAULT_PERIOD;
        $months = self::PERIOD_MONTHS[$key];
        $end = ($referenceDate ? $referenceDate->copy() : today('Asia/Jakarta'))->setTimezone('Asia/Jakarta')->endOfDay();
        $start = $end->copy()->subMonthsNoOverflow($months)->addDay()->startOfDay();

        return [
            'preset' => $key,
            'months' => $months,
            'start' => $start,
            'end' => $end,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
        ];
    }

    /**
     * Memuat profil metrik seluruh kapal dari Maritime Report Analysis (ter-cache ringkas) dengan fallback & multiplier dari fuel_baselines.
     *
     * @return array{
     *     period: array{preset: string, start_date: string, end_date: string},
     *     vessels: array<string, array<string, mixed>>
     * }
     */
    public function loadBundle(?string $preset = null, ?Carbon $referenceDate = null): array
    {
        $resolved = $this->resolvePeriod($preset, $referenceDate);
        $cacheKey = 'maritime.refueling_metrics_v2:'.$resolved['start_date'].'|'.$resolved['end_date'].'|'.$this->passages->dataVersion();

        $maritimeFleet = MaritimeCache::remember(
            $cacheKey,
            fn (): array => $this->passages->fleetForRefuelingPlanning($resolved['start'], $resolved['end']),
        );

        $baselines = FuelBaseline::query()
            ->select([
                'vessel_id',
                'me_fuel_type',
                'ae_fuel_type',
                'static_bl_me',
                'static_bl_ae',
                'bl_l_nm',
                'speed',
                'ss_multiplier_me',
                'ss_multiplier_ae',
            ])
            ->with('vessel:vessel_id,vessel_name')
            ->get()
            ->keyBy(fn (FuelBaseline $row): string => strtoupper(trim($row->vessel_id)));

        $vesselIds = array_values(array_unique(array_merge(
            array_keys($maritimeFleet),
            $baselines->keys()->all(),
        )));

        $vessels = [];
        foreach ($vesselIds as $vesselId) {
            $maritime = $maritimeFleet[$vesselId] ?? null;
            /** @var FuelBaseline|null $baseline */
            $baseline = $baselines->get($vesselId);

            $vessels[$vesselId] = $this->buildVesselProfile($vesselId, $maritime, $baseline);
        }

        return [
            'period' => [
                'preset' => $resolved['preset'],
                'start_date' => $resolved['start_date'],
                'end_date' => $resolved['end_date'],
            ],
            'vessels' => $vessels,
        ];
    }

    /**
     * Memilih rate konsumsi untuk satu leg (Origin -> Destination) sesuai prioritas:
     * 1. Riwayat Rute spesifik kapal (>= 2 laporan valid)
     * 2. Rata-rata Kapal (Maritime Report Analysis)
     * 3. Baseline (fuel_baselines)
     *
     * @param  array<string, mixed>|null  $vesselProfile
     * @return array{
     *     available: bool,
     *     source: string,
     *     source_label: string,
     *     me_fuel_type: string,
     *     ae_fuel_type: string,
     *     speed: ?float,
     *     me_l_nm: ?float,
     *     mfo_aux_per_day: float,
     *     hsd_per_day: float,
     *     route_me_reports: int
     * }
     */
    public function resolveLegRate(?array $vesselProfile, ?string $originCanonical, ?string $destCanonical): array
    {
        if ($vesselProfile === null) {
            return $this->unavailableLegRate();
        }

        $overall = $vesselProfile['overall'] ?? null;
        $baseline = $vesselProfile['baseline'] ?? null;
        $meFuelType = (string) ($vesselProfile['me_fuel_type'] ?? 'MFO');
        $aeFuelType = (string) ($vesselProfile['ae_fuel_type'] ?? 'HSD');

        $routeKey = ($originCanonical !== null && $originCanonical !== '' && $destCanonical !== null && $destCanonical !== '')
            ? $originCanonical.'|'.$destCanonical
            : null;
        $route = $routeKey !== null ? ($vesselProfile['routes'][$routeKey] ?? null) : null;

        $meLnm = null;
        $meSource = 'unavailable';
        $routeMeReports = (int) ($route['me_reports'] ?? 0);
        $routePassages = (int) ($route['passages'] ?? 0);
        $routeHsdReports = (int) ($route['hsd_reports'] ?? 0);

        if ($route !== null && $routeMeReports >= self::MIN_ROUTE_REPORTS && ($route['me_l_nm'] ?? 0) > 0) {
            $meLnm = (float) $route['me_l_nm'];
            $meSource = 'route_history';
        } elseif ($overall !== null && ($overall['me_l_nm'] ?? 0) > 0) {
            $meLnm = (float) $overall['me_l_nm'];
            $meSource = 'vessel_avg';
        } elseif ($baseline !== null && ($baseline['me_l_nm'] ?? 0) > 0) {
            $meLnm = (float) $baseline['me_l_nm'];
            $meSource = 'fuel_baseline';
        }

        $speed = null;
        $speedSource = 'unavailable';
        if ($route !== null && $routePassages >= self::MIN_ROUTE_REPORTS && ($route['speed'] ?? 0) > 0) {
            $speed = (float) $route['speed'];
            $speedSource = 'route_history';
        } elseif ($overall !== null && ($overall['speed'] ?? 0) > 0) {
            $speed = (float) $overall['speed'];
            $speedSource = 'vessel_avg';
        } elseif ($baseline !== null && ($baseline['speed'] ?? 0) > 0) {
            $speed = (float) $baseline['speed'];
            $speedSource = 'fuel_baseline';
        }

        $hsdPerDay = 0.0;
        $mfoAuxPerDay = 0.0;
        $aeSource = 'unavailable';

        if ($route !== null && $routeHsdReports >= self::MIN_ROUTE_REPORTS && $route['hsd_per_day'] !== null) {
            $hsdPerDay = max(0.0, (float) $route['hsd_per_day']);
            $mfoAuxPerDay = ($route['mfo_hours'] ?? 0) > 0
                ? max(0.0, (float) ($route['mfo_aux_per_day'] ?? 0.0))
                : max(0.0, (float) ($overall['mfo_aux_per_day'] ?? 0.0));
            $aeSource = 'route_history';
        } elseif ($overall !== null && ($overall['hsd_per_day'] !== null || ($overall['mfo_aux_per_day'] ?? 0) > 0)) {
            $hsdPerDay = max(0.0, (float) ($overall['hsd_per_day'] ?? 0.0));
            $mfoAuxPerDay = max(0.0, (float) ($overall['mfo_aux_per_day'] ?? 0.0));
            $aeSource = 'vessel_avg';
        } elseif ($baseline !== null) {
            if ($aeFuelType === 'MFO') {
                $mfoAuxPerDay = max(0.0, (float) ($baseline['ae_per_day'] ?? 0.0));
            } else {
                $hsdPerDay = max(0.0, (float) ($baseline['ae_per_day'] ?? 0.0));
            }
            $aeSource = 'fuel_baseline';
        }

        if ($speed === null || $speed <= 0 || ($meLnm === null && $hsdPerDay <= 0 && $mfoAuxPerDay <= 0)) {
            return $this->unavailableLegRate();
        }

        if ($meSource === 'route_history') {
            $source = 'route_history';
            $sourceLabel = 'Riwayat Rute ('.$routeMeReports.' lap)';
        } elseif ($meSource === 'vessel_avg' || $aeSource === 'vessel_avg' || $speedSource === 'vessel_avg') {
            $source = 'vessel_avg';
            $sourceLabel = 'Rata-rata Kapal';
        } else {
            $source = 'fuel_baseline';
            $sourceLabel = 'Baseline';
        }

        return [
            'available' => true,
            'source' => $source,
            'source_label' => $sourceLabel,
            'me_fuel_type' => $meFuelType,
            'ae_fuel_type' => $aeFuelType,
            'speed' => round($speed, 2),
            'me_l_nm' => $meLnm !== null ? round($meLnm, 2) : null,
            'mfo_aux_per_day' => round($mfoAuxPerDay, 1),
            'hsd_per_day' => round($hsdPerDay, 1),
            'route_me_reports' => $routeMeReports,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $maritime
     * @return array<string, mixed>
     */
    private function buildVesselProfile(string $vesselId, ?array $maritime, ?FuelBaseline $baseline): array
    {
        $baselineData = $this->extractBaselineData($baseline);
        $overall = null;
        $routes = [];
        $meFuelType = $baselineData['me_fuel_type'] ?? 'MFO';
        $aeFuelType = $baselineData['ae_fuel_type'] ?? 'HSD';

        if ($maritime !== null) {
            $headline = $maritime['headline'] ?? [];
            $rates = $headline['rates'] ?? [];
            $perNm = $rates['per_nm'] ?? [];
            $per24h = $rates['per_24h'] ?? [];
            $perDay = $rates['per_day'] ?? [];

            $meFuelType = strtoupper(FuelRates::meFuel($rates));
            $aeMfoDay = (float) ($per24h['parts']['ae'] ?? 0.0);
            $boilerMfoDay = (float) ($per24h['parts']['boiler'] ?? 0.0);
            $aeHsdDay = (float) ($perDay['parts']['ae'] ?? 0.0);
            $aeFuelType = $aeMfoDay > $aeHsdDay ? 'MFO' : 'HSD';

            $speed = isset($headline['speed']) && is_numeric($headline['speed']) && (float) $headline['speed'] > 0
                ? (float) $headline['speed']
                : null;

            $meLnm = isset($perNm['me']) && is_numeric($perNm['me']) && (float) $perNm['me'] > 0
                ? (float) $perNm['me']
                : null;

            $mfoPerDay = isset($per24h['mfo']) && is_numeric($per24h['mfo']) ? (float) $per24h['mfo'] : null;
            $hsdPerDay = isset($perDay['hsd']) && is_numeric($perDay['hsd']) ? (float) $perDay['hsd'] : null;

            $effectiveSpeed = $speed ?? ($baselineData['speed'] ?? null);
            $meHsdPerDay = ($meFuelType === 'HSD' && $meLnm !== null && $effectiveSpeed !== null && $effectiveSpeed > 0)
                ? $meLnm * $effectiveSpeed * 24.0
                : null;

            $overall = [
                'speed' => $speed !== null ? round($speed, 2) : null,
                'me_l_nm' => $meLnm !== null ? round($meLnm, 2) : null,
                'mfo_per_day' => $mfoPerDay !== null ? round($mfoPerDay, 1) : null,
                'mfo_aux_per_day' => round(max(0.0, $aeMfoDay + $boilerMfoDay), 1),
                'hsd_per_day' => $hsdPerDay !== null ? round(max(0.0, $hsdPerDay), 1) : null,
                'me_hsd_per_day' => $meHsdPerDay !== null ? round($meHsdPerDay, 1) : null,
            ];

            foreach ($maritime['routes'] ?? [] as $route) {
                $origin = MaritimeNames::port($route['origin'] ?? '');
                $destination = MaritimeNames::port($route['destination'] ?? '');
                if ($origin === '' || $destination === '') {
                    continue;
                }

                $routeRates = $route['rates'] ?? [];
                $rPerNm = $routeRates['per_nm'] ?? [];
                $rPer24h = $routeRates['per_24h'] ?? [];
                $rPerDay = $routeRates['per_day'] ?? [];
                $rAeMfo = (float) ($rPer24h['parts']['ae'] ?? 0.0);
                $rBoilerMfo = (float) ($rPer24h['parts']['boiler'] ?? 0.0);

                $routes[$origin.'|'.$destination] = [
                    'passages' => (int) ($route['passages'] ?? 0),
                    'speed' => isset($route['speed_median']) && is_numeric($route['speed_median']) && (float) $route['speed_median'] > 0
                        ? round((float) $route['speed_median'], 2)
                        : null,
                    'me_l_nm' => isset($rPerNm['me']) && is_numeric($rPerNm['me']) && (float) $rPerNm['me'] > 0
                        ? round((float) $rPerNm['me'], 2)
                        : null,
                    'me_reports' => (int) ($rPerNm['me_reports'] ?? 0),
                    'mfo_aux_per_day' => round(max(0.0, $rAeMfo + $rBoilerMfo), 1),
                    'mfo_hours' => (float) ($rPer24h['hours'] ?? 0.0),
                    'hsd_per_day' => isset($rPerDay['hsd']) && is_numeric($rPerDay['hsd'])
                        ? round(max(0.0, (float) $rPerDay['hsd']), 1)
                        : null,
                    'hsd_reports' => (int) ($rPerDay['reports'] ?? 0),
                ];
            }
        }

        return [
            'vessel_id' => $vesselId,
            'vessel_name' => $maritime['name'] ?? ($baseline?->vessel?->vessel_name ?? $vesselId),
            'me_fuel_type' => $meFuelType,
            'ae_fuel_type' => $aeFuelType,
            'overall' => $overall,
            'routes' => $routes,
            'baseline' => $baselineData,
            'ss_multiplier_me' => $baselineData['ss_multiplier_me'] ?? self::DEFAULT_SS_MULTIPLIER,
            'ss_multiplier_ae' => $baselineData['ss_multiplier_ae'] ?? self::DEFAULT_SS_MULTIPLIER,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractBaselineData(?FuelBaseline $baseline): ?array
    {
        if ($baseline === null) {
            return null;
        }

        $speed = (float) $baseline->speed;
        $staticMeHour = (float) $baseline->static_bl_me;
        $staticAeHour = (float) $baseline->static_bl_ae;
        $blLnm = $baseline->bl_l_nm !== null ? (float) $baseline->bl_l_nm : 0.0;

        $meLnm = $blLnm > 0
            ? $blLnm
            : ($speed > 0 && $staticMeHour > 0 ? $staticMeHour / $speed : null);

        $ssMe = (float) $baseline->ss_multiplier_me;
        $ssAe = (float) $baseline->ss_multiplier_ae;

        return [
            'speed' => $speed > 0 ? $speed : null,
            'me_l_nm' => $meLnm !== null ? round($meLnm, 2) : null,
            'me_per_day' => $staticMeHour > 0 ? round($staticMeHour * 24.0, 1) : 0.0,
            'ae_per_day' => $staticAeHour > 0 ? round($staticAeHour * 24.0, 1) : 0.0,
            'me_fuel_type' => strtoupper((string) ($baseline->me_fuel_type ?: 'MFO')),
            'ae_fuel_type' => strtoupper((string) ($baseline->ae_fuel_type ?: 'HSD')),
            'ss_multiplier_me' => $ssMe > 0 ? $ssMe : self::DEFAULT_SS_MULTIPLIER,
            'ss_multiplier_ae' => $ssAe > 0 ? $ssAe : self::DEFAULT_SS_MULTIPLIER,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function unavailableLegRate(): array
    {
        return [
            'available' => false,
            'source' => 'unavailable',
            'source_label' => 'Tidak Tersedia',
            'me_fuel_type' => 'MFO',
            'ae_fuel_type' => 'HSD',
            'speed' => null,
            'me_l_nm' => null,
            'mfo_aux_per_day' => 0.0,
            'hsd_per_day' => 0.0,
            'route_me_reports' => 0,
        ];
    }
}
