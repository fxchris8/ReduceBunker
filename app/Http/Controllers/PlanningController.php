<?php

namespace App\Http\Controllers;

use App\Http\Requests\RefuelingPlanningRequest;
use App\Services\MaritimeNames;
use App\Services\RefuelingPlanningCalculator;
use App\Services\RefuelingPlanningExport;
use App\Services\RefuelingPlanningMetrics;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PlanningController extends Controller
{
    private const PLANNING_API_BASE_URL = 'http://ramiris.spil.co.id:3021';

    private const SESSION_FORMAT_VERSION = 2;

    /** @var array<string, string> */
    private const EXTRA_PORT_ALIASES = [
        'BAUBAU' => 'IDBUW',
        'BAU BAU' => 'IDBUW',
        'SAMARINDA' => 'IDSRI',
        'BALIKPAPAN' => 'IDBPN',
        'CILEGON' => 'IDCGN',
        'LAMPUNG' => 'IDTKG',
        'PALEMBANG' => 'IDPLM',
        'BOMBANA' => 'IDBOE',
        'MAKASAR' => 'IDMAK',
        'MAKASSAR' => 'IDMAK',
        'SBY' => 'IDSUB',
        'SURABAYA' => 'IDSUB',
        'JAKARTA' => 'IDJKT',
        'KUALATANJUNG' => 'IDKTJ',
        'KUALA TANJUNG' => 'IDKTJ',
    ];

    public function __construct(
        private RefuelingPlanningMetrics $metrics,
        private RefuelingPlanningCalculator $calculator,
        private RefuelingPlanningExport $export,
    ) {}

    public function show(RefuelingPlanningRequest $request): View
    {
        set_time_limit(1200);

        $reportDate = (string) $request->input('report_date', date('Y-m-d'));
        $nextWeekDate = (string) $request->input('next_week_date', date('Y-m-d', strtotime('+7 days')));
        $analysisPeriod = $request->analysisPeriod();

        $dvsFormattedDate = Carbon::parse($reportDate)->format('d/m/Y');
        $dvsFormattedNextWeekDate = Carbon::parse($nextWeekDate)->format('d/m/Y');
        $noonReportFormattedDate = Carbon::now('Asia/Jakarta')->subDay()->format('d/m/Y');
        $hasFetchedPlanning = $request->boolean('hit_api');

        $planningViewData = [
            'analysisPeriodMeta' => null,
            'reports' => [],
            'hasFetchedPlanning' => $hasFetchedPlanning,
        ];

        if (! $hasFetchedPlanning) {
            if (session('planning_format_version') === self::SESSION_FORMAT_VERSION && session()->has('planning_reports')) {
                return view('refueling_planning.index', [
                    'analysisPeriodMeta' => session('planning_analysis_period_meta'),
                    'reports' => session('planning_reports'),
                    'hasFetchedPlanning' => true,
                ]);
            }

            return view('refueling_planning.index', $planningViewData);
        }

        $robTankerMfo = (float) $request->validated('rob_tanker_mfo') * 1000.0;
        $robTankerHsd = (float) $request->validated('rob_tanker_hsd') * 1000.0;

        try {
            $dvsReportsRaw = $this->fetchPlanningApiData('/get-data-dvs', [
                'tanggal_awal' => $dvsFormattedDate,
                'tanggal_akhir' => $dvsFormattedNextWeekDate,
            ], 'DVS', 300);
            $noonReportGroupedByVessel = $this->fetchLatestNoonReports($noonReportFormattedDate);
            [$portIdMap, $portNameMap, $jarakMap] = $this->fetchMasterRouteMaps();
        } catch (\RuntimeException $exception) {
            return view('refueling_planning.index', array_merge($planningViewData, [
                'error' => $exception->getMessage(),
            ]));
        }

        $dvsReports = $this->filterAndSortDvsReports($dvsReportsRaw);
        $metricsBundle = $this->metrics->loadBundle($analysisPeriod);

        $plan = $this->calculator->buildPlan(
            $dvsReports,
            $noonReportGroupedByVessel,
            $portIdMap,
            $portNameMap,
            $jarakMap,
            $metricsBundle,
            $robTankerMfo,
            $robTankerHsd,
            $noonReportFormattedDate,
        );

        session([
            'planning_format_version' => self::SESSION_FORMAT_VERSION,
            'planning_reports' => $plan['reports'],
            'planning_analysis_period_meta' => $metricsBundle['period'],
            'planning_date' => $dvsFormattedDate,
            'planning_next_week_date' => $dvsFormattedNextWeekDate,
            'planning_robTankerMfo' => $request->validated('rob_tanker_mfo'),
            'planning_robTankerHsd' => $request->validated('rob_tanker_hsd'),
            'planning_report_date_input' => $reportDate,
            'planning_next_week_date_input' => $nextWeekDate,
        ]);

        Log::info('Refueling planning rendered', [
            'report_date' => $dvsFormattedDate,
            'next_week_date' => $dvsFormattedNextWeekDate,
            'analysis_period' => $analysisPeriod,
            'rows' => count($plan['reports']),
        ]);

        return view('refueling_planning.index', [
            'analysisPeriodMeta' => $metricsBundle['period'],
            'reports' => $plan['reports'],
            'hasFetchedPlanning' => true,
        ]);
    }

    public function download(): BinaryFileResponse|RedirectResponse
    {
        $reports = session('planning_reports');
        $date = (string) session('planning_date', date('d/m/Y'));
        $nextWeekDate = (string) session('planning_next_week_date', date('d/m/Y'));

        if (session('planning_format_version') !== self::SESSION_FORMAT_VERSION || ! is_array($reports) || empty($reports)) {
            return redirect()
                ->route('refueling-planning.index')
                ->with('error', 'Belum ada data Refueling Planning untuk diunduh. Silakan jalankan Hit API terlebih dahulu.');
        }

        $filePath = $this->export->generate($reports, $date, $nextWeekDate);
        $filename = 'refueling_planning_from_'.str_replace(['/', ':', ' '], '_', $date).'_until_'.str_replace(['/', ':', ' '], '_', $nextWeekDate).'.xlsx';

        return response()->download($filePath, $filename)->deleteFileAfterSend(true);
    }

    /**
     * @param  list<array<string, mixed>>  $dvsReportsRaw
     * @return list<array<string, mixed>>
     */
    private function filterAndSortDvsReports(array $dvsReportsRaw): array
    {
        $sortable = [];
        foreach ($dvsReportsRaw as $row) {
            if (! isset($row['vesselid'], $row['etb'])) {
                continue;
            }
            if (trim((string) $row['vesselid']) === '' || trim((string) $row['etb']) === '') {
                continue;
            }

            $parsed = $this->parseEtb((string) $row['etb']);
            $sortable[] = [
                'ts' => $parsed !== null ? $parsed->getTimestamp() : PHP_INT_MAX,
                'etb' => (string) $row['etb'],
                'row' => $row,
            ];
        }

        usort($sortable, static fn (array $a, array $b): int => [$a['ts'], $a['etb']] <=> [$b['ts'], $b['etb']]);

        return array_column($sortable, 'row');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function fetchPlanningApiData(string $path, array $payload, string $label, int $ttlSeconds = 300): array
    {
        $cacheKey = 'planning_api:'.sha1($path.'|'.json_encode($payload));

        return Cache::remember($cacheKey, $ttlSeconds, function () use ($path, $payload, $label): array {
            $startedAt = microtime(true);

            Log::info("Mulai ambil data API {$label}", [
                'path' => $path,
                'payload' => $payload,
            ]);

            try {
                $response = Http::connectTimeout(10)
                    ->timeout(60)
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                    ])
                    ->withBody((string) json_encode($payload), 'application/json')
                    ->get(self::PLANNING_API_BASE_URL.$path);
            } catch (\Throwable $exception) {
                Log::error("Gagal ambil data API {$label}", [
                    'path' => $path,
                    'message' => $exception->getMessage(),
                ]);

                throw new \RuntimeException("Gagal ambil data API {$label}: ".$exception->getMessage());
            }

            if (! $response->successful()) {
                throw new \RuntimeException("Gagal ambil data API {$label} (status: ".$response->status().')');
            }

            $data = $response->json();
            $rows = $data['data'] ?? [];

            Log::info("Selesai ambil data API {$label}", [
                'path' => $path,
                'rows' => is_array($rows) ? count($rows) : 0,
                'duration_seconds' => round(microtime(true) - $startedAt, 2),
            ]);

            return is_array($rows) ? $rows : [];
        });
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fetchLatestNoonReports(string $noonReportFormattedDate): array
    {
        $latestByVessel = [];
        $latestTsByVessel = [];

        foreach ([14, 16] as $reportId) {
            $robReports = $this->fetchPlanningApiData(
                '/get-bunker-analysis',
                [
                    'tanggal' => $noonReportFormattedDate,
                    'report_id' => (string) $reportId,
                ],
                'bunker analysis report_id '.$reportId,
                1800,
            );

            foreach ($robReports as $row) {
                $vesselId = strtoupper(trim((string) ($row['vesselid'] ?? '')));
                $tanggal = $row['tanggal'] ?? null;
                if ($vesselId === '' || ! $tanggal) {
                    continue;
                }

                try {
                    $ts = Carbon::parse($tanggal)->getTimestamp();
                } catch (\Throwable) {
                    continue;
                }
                if (! isset($latestTsByVessel[$vesselId]) || $ts > $latestTsByVessel[$vesselId]) {
                    $latestTsByVessel[$vesselId] = $ts;
                    $latestByVessel[$vesselId] = [
                        'rob_hsd' => $row['rob_hsd'] ?? null,
                        'rob_mfo' => $row['rob_mfo'] ?? null,
                        'distance_to_go' => $row['distance_to_go'] ?? null,
                        'departure' => isset($row['departure']) ? strtoupper((string) $row['departure']) : null,
                        'destination' => isset($row['destination']) ? strtoupper((string) $row['destination']) : null,
                        'pos' => isset($row['pos']) ? strtoupper((string) $row['pos']) : null,
                    ];
                }
            }
        }

        return $latestByVessel;
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, string>, 2: array<string, array<string, float>>}
     */
    private function fetchMasterRouteMaps(): array
    {
        $masterRouteData = $this->fetchPlanningApiData('/get-master-route', [
            'load_port' => '-',
            'disc_port' => '-',
        ], 'master route', 86400);

        $portIdMap = [];
        $portNameMap = [];
        $jarakMap = [];

        foreach ($masterRouteData as $route) {
            $discName = strtoupper(trim((string) ($route['discportname'] ?? '')));
            $discCode = strtoupper(trim((string) ($route['discport_unportid'] ?? '')));
            $loadName = strtoupper(trim((string) ($route['loadportname'] ?? '')));
            $loadCode = strtoupper(trim((string) ($route['loadport_unportid'] ?? '')));

            if ($discName !== '' && $discCode !== '') {
                $portIdMap[$discName] = $discCode;
                $canonical = $this->normalizeMasterPortName($discName);
                if ($canonical !== '') {
                    $portIdMap[$canonical] = $discCode;
                    $portNameMap[$discCode] = $canonical;
                }
            }

            if ($loadName !== '' && $loadCode !== '') {
                $portIdMap[$loadName] = $loadCode;
                $canonical = $this->normalizeMasterPortName($loadName);
                if ($canonical !== '') {
                    $portIdMap[$canonical] = $loadCode;
                    $portNameMap[$loadCode] = $canonical;
                }
            }

            $dist = (float) ($route['nmile'] ?? 0);
            if ($loadCode !== '' && $discCode !== '') {
                if (! isset($jarakMap[$loadCode][$discCode]) || $jarakMap[$loadCode][$discCode] < $dist) {
                    $jarakMap[$loadCode][$discCode] = $dist;
                }
            }
        }

        foreach (self::EXTRA_PORT_ALIASES as $alias => $code) {
            $portIdMap[$alias] = $code;
            $canonical = MaritimeNames::port($alias);
            if ($canonical !== '' && ! isset($portNameMap[$code])) {
                $portNameMap[$code] = $canonical;
            }
        }

        return [$portIdMap, $portNameMap, $jarakMap];
    }

    private function normalizeMasterPortName(string $rawName): string
    {
        $direct = MaritimeNames::port($rawName);
        if ($direct === '') {
            return '';
        }

        if (! str_contains($direct, ',') && ! str_contains($direct, '/')) {
            return $direct;
        }

        $knownPorts = MaritimeNames::knownPorts();
        $segments = array_values(array_filter(
            array_map(static fn (string $part): string => MaritimeNames::port($part), preg_split('/[,\/]/', $direct) ?: []),
            static fn (string $part): bool => $part !== '',
        ));

        foreach ($segments as $segment) {
            if (in_array($segment, $knownPorts, true)) {
                return $segment;
            }
        }

        foreach ($segments as $segment) {
            if (isset(self::EXTRA_PORT_ALIASES[$segment])) {
                return $segment;
            }
        }

        if (str_contains($direct, '/') && isset($segments[0])) {
            return $segments[0];
        }

        return ! empty($segments) ? end($segments) : $direct;
    }

    private function parseEtb(string $etb): ?Carbon
    {
        try {
            return Carbon::createFromFormat('d/m/Y H:i', trim($etb));
        } catch (\Throwable) {
            try {
                return Carbon::parse($etb);
            } catch (\Throwable) {
                return null;
            }
        }
    }
}
