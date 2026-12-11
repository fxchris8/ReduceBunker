<?php

namespace App\Http\Controllers;

use App\Exceptions\MaritimeAiException;
use App\Http\Requests\MaritimeAiSummaryRequest;
use App\Jobs\SyncMaritimeReports;
use App\Models\FuelBaseline;
use App\Services\AtSeaAssessment;
use App\Services\BaselineFromMaritimeAnalysis;
use App\Services\BunkerApiStatus;
use App\Services\DailyAnomalyScan;
use App\Services\FuelRates;
use App\Services\MaritimeAiSummaryService;
use App\Services\MaritimeAnomalyExport;
use App\Services\MaritimeCache;
use App\Services\MaritimeNames;
use App\Services\MaritimeReportService;
use App\Services\ReportCoverage;
use App\Services\SpeedFuelSimulation;
use App\Services\VesselEvidence;
use App\Services\VesselPassages;
use App\Services\VesselPeriodComparison;
use App\Services\VoyageReconciliation;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportAnalysisController extends Controller
{
    /** Pilihan terakhir halaman Kapal, dibuka lagi saat menu samping atau tab "Kapal" membuka URL tanpa parameter. */
    private const REMEMBERED = ['vessel_id', 'start_date', 'end_date', 'fleet', 'sim_speed', 'sim_route'];

    public function index(Request $request, VesselPassages $passages)
    {
        // Diambil sekali (pull): bila pilihan itu kini gagal divalidasi, kunjungan berikutnya membuka halaman awal, bukan galat berulang.
        if ($request->query() === [] && ($remembered = $request->session()->pull('maritime.analysis'))) {
            return redirect()->route('report.analysis', $this->refreshRememberedPeriod($remembered, today('Asia/Jakarta')));
        }
        // Parameter lama (scope, route_key) sengaja diabaikan: tautan lama tetap terbuka.
        [$start, $end, $vesselId] = $this->period($request);
        $fleetFilter = $request->validate(['fleet' => ['nullable', Rule::in([...VesselPassages::FLEETS, 'tanpa'])]],
            ['fleet.in' => 'Fleet tidak dikenal. Pilih dari tombol fleet.'])['fleet'] ?? null;
        // Input simulasi: kecepatan dan rute; sim_nm dari tautan lama diabaikan.
        $sim = $request->validate(['sim_speed' => ['nullable', 'numeric', 'between:1,25'], 'sim_route' => ['nullable', 'string', 'max:255']],
            ['sim_speed.numeric' => 'Kecepatan simulasi harus berupa angka.', 'sim_speed.between' => 'Kecepatan simulasi harus 1–25 knot.',
                'sim_route.string' => 'Rute simulasi tidak dikenal. Pilih rute dari tombol rute.', 'sim_route.max' => 'Rute simulasi tidak dikenal. Pilih rute dari tombol rute.']);
        $todayJakarta = today('Asia/Jakarta');
        $cmp = $request->validate([
            'tab' => ['nullable', Rule::in(['analisis', 'komparasi'])],
            'cmp_mode' => ['nullable', Rule::in(VesselPeriodComparison::MODES)],
            'cmp_year' => ['nullable', 'integer', 'between:2020,'.$todayJakarta->year],
            'cmp_month' => ['nullable', 'date_format:Y-m'],
            'cmp_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'cmp_prev_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [
            'tab.in' => 'Tab tidak dikenal. Pilih Analisis Performa atau Komparasi Periode.',
            'cmp_mode.in' => 'Mode komparasi tidak dikenal. Pilih 1 Tahun, Bulan, atau Hari.',
            'cmp_year.integer' => 'Tahun komparasi harus berupa angka.',
            'cmp_year.between' => 'Tahun komparasi harus antara 2020 sampai '.$todayJakarta->year.'.',
            'cmp_month.date_format' => 'Bulan komparasi harus berformat tahun-bulan.',
            'cmp_date.date_format' => 'Tanggal komparasi harus berformat tahun-bulan-tanggal.',
            'cmp_date.before_or_equal' => 'Tanggal komparasi tidak boleh setelah hari ini.',
            'cmp_prev_date.date_format' => 'Tanggal pembanding harus berformat tahun-bulan-tanggal.',
            'cmp_prev_date.before_or_equal' => 'Tanggal pembanding tidak boleh setelah hari ini.',
        ]);
        $hasCmpParams = isset($cmp['cmp_mode']) || isset($cmp['cmp_year']) || isset($cmp['cmp_month']) || isset($cmp['cmp_date']) || isset($cmp['cmp_prev_date']);
        $vesselTab = ($cmp['tab'] ?? ($hasCmpParams ? 'komparasi' : 'analisis'));
        $hsdSources = $this->hsdSources($request);
        $vessels = $passages->vessels();
        if ($vesselId !== null && ! isset($vessels[$vesselId])) {
            throw ValidationException::withMessages(['vessel_id' => 'Kapal yang dipilih tidak ditemukan. Pilih kapal dari daftar.']);
        }
        // Daftar armada dan data satu kapal dihitung ulang hanya bila data atau kode berubah (dataVersion): ganti sumber HSD, kecepatan
        // simulasi, atau rute untuk kapal dan tanggal yang sama memakai hitungan yang sudah ada.
        $period = $start->toDateString().'|'.$end->toDateString().'|'.$passages->dataVersion();
        $fleet = $vesselId ? [] : MaritimeCache::remember('maritime.fleet:'.$period, fn () => $passages->fleet($start, $end));
        $vessel = $vesselId ? MaritimeCache::remember('maritime.vessel:'.$vesselId.'|'.$period, fn () => $passages->forVessel($vesselId, $start, $end)) : null;
        $syncCutoff = ReportCoverage::latestExpectedDate()->toDateString();
        $syncNotice = MaritimeCache::remember(
            'maritime.sync-notice:'.$period.'|'.$syncCutoff,
            fn () => app(ReportCoverage::class)->unsyncedNotice($start, $end)
        );
        $syncRun = DB::table('maritime_sync_runs')->orderByDesc('created_at')->first();
        $simNormal = $vessel === null ? null : app(SpeedFuelSimulation::class)->normal($vessel['sea_rows']);
        // Rute simulasi: punya jarak dan BBM dari pelayaran lengkap, urut seperti tabel rute (tersering dulu).
        // Rute yang tidak ada pada kapal dan tanggal ini (tautan lama) jatuh ke rute tersering.
        $simRoutes = $vessel === null ? [] : array_values(array_filter($vessel['routes'], fn ($route) => $route['distance_median'] > 0
            && $route['fuel_mfo_median'] !== null && $route['fuel_hsd_median'] !== null && max($route['fuel_mfo_median'], $route['fuel_hsd_median']) >= 1));
        $simRoute = collect($simRoutes)->first(fn ($route) => $route['origin'].'|'.$route['destination'] === ($sim['sim_route'] ?? null), $simRoutes[0] ?? null);
        // Tombol fleet: fleet yang punya kapal ber-At Sea pada periode, ditambah fleet yang sedang dipilih.
        $present = array_map(fn ($row) => $row['fleet'] ?? 'tanpa', $fleet);
        $currentBaseline = $vesselId ? FuelBaseline::where('vessel_id', $vesselId)->first() : null;
        $recommendedBaseline = $vessel !== null ? app(BaselineFromMaritimeAnalysis::class)->extractMetrics($vessel['headline'], $vessel['sea_rows'] ?? []) : null;
        // Hanya pilihan yang lolos validasi yang diingat; angka tetap dihitung ulang dari data setiap kali dibuka.
        $remember = array_filter($request->only(self::REMEMBERED), fn ($value) => $value !== null && $value !== '');
        if ($remember !== []) {
            $todayStr = today('Asia/Jakarta')->toDateString();
            if (($remember['end_date'] ?? null) === $todayStr) {
                $remember['_end_was_today'] = $todayStr;
            }
            $request->session()->put('maritime.analysis', $remember);
        } else {
            $request->session()->forget('maritime.analysis');
        }

        $evidence = $vessel === null ? null : VesselEvidence::of($vessel, $hsdSources);
        $hsdParam = $hsdSources === null ? null : ($hsdSources === [] ? 'none' : implode(',', $hsdSources));
        $cmpMode = $cmp['cmp_mode'] ?? 'yoy';
        $comparisonBundle = ($vessel === null || $vesselTab !== 'komparasi')
            ? null
            : $this->buildComparisonBundle(
                $vesselId,
                $cmpMode,
                $cmp,
                $hsdSources,
                $hsdParam,
                $todayJakarta,
                $passages->dataVersion(),
            );
        $comparison = $comparisonBundle[$cmpMode] ?? null;
        $aiService = app(MaritimeAiSummaryService::class);
        $aiEnabled = $vessel !== null && $vesselTab === 'analisis' && $aiService->isEnabled();
        $aiState = $aiEnabled
            ? $aiService->resolveInitialState(
                $vesselId,
                $vessels[$vesselId] ?? $vesselId,
                $start,
                $end,
                $vessel,
                $evidence,
                $currentBaseline,
                $simNormal,
                $hsdSources,
            )
            : null;

        return view('report_analysis.index', [
            'start' => $start->toDateString(), 'end' => $end->toDateString(),
            'vessels' => $vessels, 'vesselId' => $vesselId,
            'vessel' => $vessel, 'sim' => $sim,
            'currentBaseline' => $currentBaseline,
            'recommendedBaseline' => $recommendedBaseline,
            'simulation' => $vessel !== null && isset($sim['sim_speed']) ? app(SpeedFuelSimulation::class)->simulate($vessel['sea_rows'], (float) $sim['sim_speed']) : null,
            'simNormal' => $simNormal, 'simRoutes' => $simRoutes, 'simRoute' => $simRoute,
            'evidence' => $evidence,
            'vesselTab' => $vesselTab,
            'comparison' => $comparison,
            'comparisonBundle' => $comparisonBundle,
            'cmp' => $cmp,
            'aiEnabled' => $aiEnabled,
            'aiState' => $aiState,
            // Sumber HSD per hari yang dipilih (null = semua) dan nilai ?hsd= yang dibawa form lain di halaman.
            'hsdSources' => $hsdSources,
            'hsdParam' => $hsdParam,
            'fleet' => $fleetFilter === null ? $fleet : array_values(array_filter($fleet, fn ($row) => ($row['fleet'] ?? 'tanpa') === $fleetFilter)),
            'fleetCodes' => array_values(array_filter([...VesselPassages::FLEETS, 'tanpa'],
                fn ($code) => in_array($code, $present, true) || $code === $fleetFilter)),
            'fleetFilter' => $fleetFilter,
            'syncNotice' => $syncNotice,
            'syncRun' => $syncRun,
        ]);
    }

    public function aiSummary(MaritimeAiSummaryRequest $request, MaritimeAiSummaryService $service): JsonResponse
    {
        try {
            $payload = $service->generate(
                $request->vesselId(),
                $request->startDate(),
                $request->endDate(),
                $request->hsdSources(),
                $request->forceRefresh(),
            );

            return response()->json($payload)->header('Cache-Control', 'no-store');
        } catch (MaritimeAiException $exception) {
            return response()->json([
                'ok' => false,
                'code' => $exception->errorCode,
                'message' => $exception->getMessage(),
                'retry_after' => $exception->retryAfter,
            ], $exception->statusCode)->header('Cache-Control', 'no-store');
        }
    }

    public function applyBaseline(Request $request, BaselineFromMaritimeAnalysis $service)
    {
        $validated = $request->validate([
            'vessel_id' => ['required', 'string', 'max:20', 'exists:vessels,vessel_id', function (string $attribute, mixed $value, \Closure $fail) {
                if (MaritimeNames::isExcludedVessel($value)) {
                    $fail('Kapal yang dipilih tidak ditemukan. Pilih kapal dari daftar.');
                }
            }],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'static_bl_me' => ['nullable', 'integer', 'min:0'],
            'static_bl_ae' => ['nullable', 'integer', 'min:0'],
            'bl_l_nm' => ['nullable', 'integer', 'min:0'],
            'speed' => ['nullable', 'integer', 'min:0'],
            'me_fuel_type' => ['nullable', 'string', 'in:MFO,HSD'],
            'ae_fuel_type' => ['nullable', 'string', 'in:MFO,HSD'],
            'bl_ae_1_reffer' => ['nullable', 'integer', 'min:0'],
            'ae_parallel_2' => ['nullable', 'integer', 'min:0'],
        ]);

        $end = Carbon::parse($validated['end_date'] ?? today('Asia/Jakarta')->toDateString(), 'Asia/Jakarta')->endOfDay();
        $start = Carbon::parse($validated['start_date'] ?? $end->copy()->subMonthsNoOverflow(6)->addDay()->toDateString(), 'Asia/Jakarta')->startOfDay();
        $vesselId = $validated['vessel_id'];

        $customValues = null;
        if (isset($validated['static_bl_me']) || isset($validated['static_bl_ae']) || isset($validated['bl_l_nm']) || isset($validated['speed']) || array_key_exists('bl_ae_1_reffer', $validated) || array_key_exists('ae_parallel_2', $validated)) {
            $customValues = [
                'mePerHour' => $validated['static_bl_me'] ?? null,
                'aePerHour' => $validated['static_bl_ae'] ?? null,
                'blNm' => $validated['bl_l_nm'] ?? null,
                'speed' => $validated['speed'] ?? null,
                'meFuelType' => $validated['me_fuel_type'] ?? null,
                'aeFuelType' => $validated['ae_fuel_type'] ?? null,
                'bl_ae_1_reffer' => $validated['bl_ae_1_reffer'] ?? null,
                'ae_parallel_2' => $validated['ae_parallel_2'] ?? null,
            ];
        }

        $baseline = $service->applyForVessel($vesselId, $start, $end, $customValues);

        $reeferMsg = '';
        if ($baseline->bl_ae_1_reffer !== null || $baseline->ae_parallel_2 !== null) {
            $reeferMsg = ', AE 1 Reefer: '.($baseline->bl_ae_1_reffer ?? '—').', AE 2 Reefer: '.($baseline->ae_parallel_2 ?? '—');
        }

        return redirect()->route('report.analysis', array_filter([
            'vessel_id' => $vesselId,
            'start_date' => $request->filled('start_date') ? $start->toDateString() : null,
            'end_date' => $request->filled('end_date') ? $end->toDateString() : null,
        ]))->with('success', "Static baseline kapal {$vesselId} berhasil diperbarui: ME {$baseline->static_bl_me} L/h, AE {$baseline->static_bl_ae} L/h, BL {$baseline->bl_l_nm} L/Nm, Speed {$baseline->speed} Knot{$reeferMsg}.");
    }

    public function checks(Request $request, MaritimeReportService $service)
    {
        [$start, $end, $vesselId, $resumeFilters, $assessment, $resumeRoutes, $allAssessment] = $this->checksAssessment($request);
        $analysis = $service->analyze(['vessel_id' => $vesselId,
            'start_date' => $start->toDateString(), 'end_date' => $end->toDateString()]);
        // Daftar temuan bisa dicari dan diurutkan; ringkasan di atasnya dan Excel tetap memakai semua temuan pilihan.
        $list = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:jenis,tanggal,kapal'],
            'dir' => ['nullable', 'in:asc,desc'],
        ], ['q.max' => 'Kata pencarian paling banyak 100 huruf.', 'sort.in' => 'Kolom ini tidak bisa diurutkan. Tekan judul kolom yang ada di tabel.']);
        $listed = $assessment['findings'];
        $search = trim($list['q'] ?? '');
        if ($search !== '') {
            $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
            $needle = mb_strtolower($search);
            $listed = array_values(array_filter($listed, fn ($finding) => str_contains(mb_strtolower(implode(' ', [$finding['vessel_id'],
                $names[$finding['vessel_id']] ?? '', $finding['date'], $assessment['rules'][$finding['code']]['label'], $finding['message']])), $needle)));
        }
        // Bawaan "jenis": urutan aturan, kapal, tanggal (sama dengan Excel).
        $sort = $list['sort'] ?? 'jenis';
        $dir = $list['dir'] ?? 'asc';
        if ($sort !== 'jenis') {
            usort($listed, fn ($a, $b) => $sort === 'tanggal' ? [$a['date'], $a['vessel_id']] <=> [$b['date'], $b['vessel_id']]
                : [$a['vessel_id'], $a['date']] <=> [$b['vessel_id'], $b['date']]);
        }
        if ($dir === 'desc') {
            $listed = array_reverse($listed);
        }
        $page = max(1, $request->integer('page', 1));
        $findings = new LengthAwarePaginator(array_slice($listed, ($page - 1) * 50, 50),
            count($listed), 50, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('report_analysis.checks', [
            'analysis' => $analysis,
            'management' => app(\App\Services\ManagementInsights::class)->scope($vesselId, $start, $end),
            'dailyAnomalies' => app(DailyAnomalyScan::class)->scan($start, $end, $vesselId, null, $allAssessment),
            'inventory' => app(\App\Services\InventoryReconciliation::class)->fleet($start, $end, $vesselId),
            'assessment' => $assessment,
            'resumeFilters' => $resumeFilters,
            'resumeRoutes' => $resumeRoutes,
            'findings' => $findings,
            'findingSearch' => $search,
            'findingSort' => $sort,
            'findingDir' => $dir,
            'masterVessels' => array_fill_keys(DB::table('vessels')->pluck('vessel_id')->all(), true),
            // Seluruh data kapal pilihan, bukan periode: tanggal masa depan tidak pernah masuk periode yang dipilih.
            'futureDepartures' => DB::table('voyage_departure_reports')
                ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
                ->when($vesselId, fn ($query) => $query->where('vessel_id', $vesselId))
                ->where('departed_at', '>', now())->count(),
            'syncRun' => DB::table('maritime_sync_runs')->orderByDesc('created_at')->first(),
            'coverage' => app(\App\Services\ReportCoverage::class)->scan($start, $end, $vesselId, $vesselId === null ? $this->fleetMatcher($resumeFilters['fleet']) : null),
            'crew' => app(\App\Services\CrewNumbers::class)->scan($allAssessment, $start, $end, $vesselId, $vesselId === null ? $this->fleetMatcher($resumeFilters['fleet']) : null),
            // Pemilih kapal: kapal yang punya laporan di laut pada tanggal yang dipilih, ditambah kapal yang sedang dipilih.
            'pickerVessels' => $this->pickerVessels([...DB::table('vessel_consumption_daily')->where('session_type', 'sea')
                ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
                ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()])->distinct()->pluck('vessel_id')->all(), ...array_filter([$vesselId])]),
        ]);
    }

    /** Tombol pemilih kapal: kode, nama, dan fleet-nya. */
    private function pickerVessels(array $ids): array
    {
        $ids = array_values(array_filter(array_unique($ids), fn ($id) => ! MaritimeNames::isExcludedVessel($id)));
        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
        $fleets = DB::table('maritime_vessel_fleets')->pluck('fleet', 'vessel_id')->all();

        return array_map(fn ($id) => ['id' => $id, 'name' => $names[$id] ?? $id, 'fleet' => $fleets[$id] ?? null], $ids);
    }

    /** Pencocok kapal untuk satu fleet ('tanpa' = kode di luar daftar fleet), atau null bila tidak ada fleet yang dipilih. */
    private function fleetMatcher(?string $fleet): ?\Closure
    {
        if ($fleet === null) {
            return null;
        }
        $fleets = DB::table('maritime_vessel_fleets')->pluck('fleet', 'vessel_id')->all();

        return fn (string $vesselId) => ($fleets[$vesselId] ?? 'tanpa') === $fleet;
    }

    public function exportChecks(Request $request, MaritimeAnomalyExport $export)
    {
        [, , , $filters, $assessment] = $this->checksAssessment($request);

        return $export->download($assessment, $filters);
    }

    private function checksAssessment(Request $request): array
    {
        [$start, $end, $vesselId] = $this->period($request);
        $extra = $request->validate([
            'route_key' => ['nullable', 'string', 'max:255', 'regex:/^[^|]*\|[^|]*$/u'],
            'finding_code' => ['nullable', 'string', 'max:80'],
            'page' => ['nullable', 'integer', 'min:1'],
            'fleet' => ['nullable', Rule::in([...VesselPassages::FLEETS, 'tanpa'])],
        ], ['fleet.in' => 'Fleet tidak dikenal. Pilih dari tombol fleet.']);
        if ($vesselId !== null && (MaritimeNames::isExcludedVessel($vesselId)
            || (! DB::table('vessels')->where('vessel_id', $vesselId)->exists()
                && ! DB::table('vessel_consumption_daily')->where('vessel_id', $vesselId)->exists()))) {
            throw ValidationException::withMessages(['vessel_id' => 'Kapal yang dipilih tidak ditemukan.']);
        }
        $service = app(AtSeaAssessment::class);
        $assessment = MaritimeCache::remember('maritime.assessment:'.$start->toDateString().'|'.$end->toDateString().'|'.($vesselId ?? '*').'|'
            .app(VesselPassages::class)->dataVersion(), fn () => $service->forPeriod($start, $end, $vesselId));
        $allAssessment = $assessment;
        $routes = [];
        foreach ($assessment['rows_by_id'] as $row) {
            if ($row['in_period']) {
                $routes[$row['route_key']] = ($row['departure'] ?: 'Asal belum tersedia').' → '.($row['destination'] ?: 'Tujuan belum tersedia');
            }
        }
        asort($routes);
        $route = \App\Services\MaritimeNames::route($extra['route_key'] ?? null);
        $code = $extra['finding_code'] ?? null;
        if ($route !== null && ! array_key_exists($route, $routes)) {
            throw ValidationException::withMessages(['route_key' => 'Rute tidak tersedia pada pilihan kapal dan periode ini.']);
        }
        if ($code !== null && ! array_key_exists($code, $assessment['rules'])) {
            throw ValidationException::withMessages(['finding_code' => 'Jenis temuan tidak dikenali.']);
        }
        $fleet = $extra['fleet'] ?? null;
        // Fleet menyaring ke kapal-kapalnya bila belum ada kapal yang dipilih.
        $inFleet = $vesselId === null ? $this->fleetMatcher($fleet) : null;
        $selectedRows = array_filter($assessment['rows_by_id'], fn ($row) => $row['in_period']
            && ($route === null || $row['route_key'] === $route) && ($inFleet === null || $inFleet($row['vessel_id'])));
        $selectedFindings = array_values(array_filter($assessment['findings'], function ($finding) use ($code, $selectedRows) {
            if ($code !== null && $finding['code'] !== $code) {
                return false;
            }
            foreach ($finding['related_row_ids'] as $id) {
                if (isset($selectedRows[$id])) {
                    return true;
                }
            }

            return false;
        }));
        // Urutan sama di halaman dan Excel: urutan aturan, kapal, tanggal.
        $order = array_flip(array_keys($assessment['rules']));
        usort($selectedFindings, fn ($a, $b) => [$order[$a['code']], $a['vessel_id'], $a['date']]
            <=> [$order[$b['code']], $b['vessel_id'], $b['date']]);
        $contextIds = [];
        foreach ($selectedFindings as $finding) {
            foreach ($finding['related_row_ids'] as $id) {
                $contextIds[$id] = true;
            }
        }
        $assessment['rows_by_id'] = array_filter($assessment['rows_by_id'], fn ($row) => isset($selectedRows[$row['id']]) || isset($contextIds[$row['id']]));
        // A row outside a selected route remains evidence, never part of the filtered denominator.
        foreach ($assessment['rows_by_id'] as &$row) {
            $row['in_period'] = isset($selectedRows[$row['id']]);
        }
        unset($row);
        $assessment['findings'] = $selectedFindings;
        $assessment['summary'] = $service->summarize($assessment['rows_by_id'], $selectedFindings);
        $filters = ['vessel_id' => $vesselId, 'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(), 'route_key' => $route, 'finding_code' => $code, 'fleet' => $fleet];

        return [$start, $end, $vesselId, $filters, $assessment, $routes, $allAssessment];
    }

    /**
     * Sumber HSD per hari dari ?hsd=: tidak ada = semua (null), "none" = tidak ada sumber ([]), "ae,genset" = sumber itu saja,
     * urut seperti FuelRates::HSD_SOURCES. Ketiganya dipilih = semua (null), supaya angkanya persis angka kartu biasa.
     *
     * @return ?list<string>
     */
    private function hsdSources(Request $request): ?array
    {
        $message = 'Sumber HSD tidak dikenal. Pilih A/E, boiler, atau genset.';
        $value = $request->validate(['hsd' => ['nullable', 'string', 'regex:/^(none|(ae|boiler|genset)(,(ae|boiler|genset))*)$/']],
            ['hsd.string' => $message, 'hsd.regex' => $message])['hsd'] ?? null;
        if ($value === null) {
            return null;
        }
        $sources = array_values(array_intersect(array_keys(FuelRates::HSD_SOURCES), explode(',', $value)));

        return count($sources) === count(FuelRates::HSD_SOURCES) ? null : $sources;
    }

    /** @return array{Carbon, Carbon, ?string} */
    private function period(Request $request): array
    {
        $filters = $request->validate([
            'vessel_id' => ['nullable', 'string', 'max:20'],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], ['date_format' => 'Tanggal harus berformat tahun-bulan-tanggal.', 'before_or_equal' => 'Tanggal tidak boleh setelah hari ini.',
            'vessel_id.max' => 'Kode kapal terlalu panjang. Pilih kapal dari daftar.']);
        if (isset($filters['start_date'], $filters['end_date']) && $filters['start_date'] > $filters['end_date']) {
            throw ValidationException::withMessages(['start_date' => 'Tanggal mulai harus sebelum tanggal selesai.']);
        }
        $end = Carbon::parse($filters['end_date'] ?? today('Asia/Jakarta')->toDateString(), 'Asia/Jakarta')->endOfDay();
        $start = Carbon::parse($filters['start_date'] ?? $end->copy()->subMonthsNoOverflow(6)->addDay()->toDateString(), 'Asia/Jakarta')->startOfDay();

        return [$start, $end, \App\Services\MaritimeNames::vessel($filters['vessel_id'] ?? '') ?: null];
    }

    /**
     * Bila filter terakhir yang disimpan memakai end_date = "hari ini" di hari sebelumnya,
     * geser rentangnya ke hari ini agar status sync dan cache harian tetap selaras dengan tab lain.
     *
     * @param  array<string, mixed>  $remembered
     * @return array<string, mixed>
     */
    private function refreshRememberedPeriod(array $remembered, Carbon $today): array
    {
        $savedToday = $remembered['_end_was_today'] ?? null;
        unset($remembered['_end_was_today']);

        $todayStr = $today->toDateString();
        if (! is_string($savedToday) || $savedToday === $todayStr || ($remembered['end_date'] ?? null) !== $savedToday) {
            return $remembered;
        }

        $savedDay = Carbon::createFromFormat('!Y-m-d', $savedToday, 'Asia/Jakarta');
        if (isset($remembered['start_date']) && is_string($remembered['start_date'])) {
            $presetStarts = [
                $savedDay->copy()->subMonthsNoOverflow(3)->addDay()->toDateString() => $today->copy()->subMonthsNoOverflow(3)->addDay()->toDateString(),
                $savedDay->copy()->subMonthsNoOverflow(6)->addDay()->toDateString() => $today->copy()->subMonthsNoOverflow(6)->addDay()->toDateString(),
                $savedDay->copy()->startOfYear()->toDateString() => $today->copy()->startOfYear()->toDateString(),
                $savedDay->copy()->subYear()->addDay()->toDateString() => $today->copy()->subYear()->addDay()->toDateString(),
                $savedDay->copy()->subYears(2)->addDay()->toDateString() => $today->copy()->subYears(2)->addDay()->toDateString(),
            ];
            if (isset($presetStarts[$remembered['start_date']])) {
                $remembered['start_date'] = $presetStarts[$remembered['start_date']];
            }
        }
        $remembered['end_date'] = $todayStr;

        return $remembered;
    }

    public function show(int $id, MaritimeReportService $service)
    {
        $detail = $service->voyageDetail($id);
        abort_if($detail === null, 404);

        return view('report_analysis.voyage', ['detail' => $detail, 'reconciliation' => app(VoyageReconciliation::class)->forVoyage($id)]);
    }

    public function syncDaily(Request $request)
    {
        // Compatibility URL; all manual web imports now use the same queue.
        return $this->syncAll($request);
    }

    /**
     * @return array{string, string}
     */
    private function syncRange(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $nowJakarta = Carbon::now('Asia/Jakarta');
        $today = $nowJakarta->toDateString();
        $latestExpected = ReportCoverage::latestExpectedDate($nowJakarta)->toDateString();
        $from = $data['from'] ?? $latestExpected;
        $to = $data['to'] ?? $from;
        if ($from > $to) {
            throw ValidationException::withMessages(['from' => 'Tanggal mulai harus sebelum tanggal selesai.']);
        }
        if ($to === $today && $nowJakarta->hour < ReportCoverage::DAILY_SYNC_READY_HOUR) {
            throw ValidationException::withMessages([
                'to' => sprintf('Sinkronisasi data untuk hari ini baru dapat dilakukan setelah pukul %02d:00 WIB.', ReportCoverage::DAILY_SYNC_READY_HOUR),
            ]);
        }
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) >= 30) {
            throw ValidationException::withMessages(['to' => 'Paling banyak 30 hari sekali tekan. Untuk rentang lebih panjang, pakai perintah console.']);
        }

        return [$from, $to];
    }

    /**
     * Kolom Data sumber yang bisa diurutkan, per jenis laporan: kunci di URL => ekspresi SQL. Kunci pertama = urutan bawaan (terbaru dulu).
     * BBM = jumlah kolom yang sama dengan yang tampil di tabel.
     */
    private const DATA_SORTS = [
        'voyage' => ['tanggal' => 'arrival_at', 'nomor' => 'id', 'kapal' => 'vessel_id', 'rute' => 'departure_port', 'berangkat' => 'departure_at',
            'jarak' => 'distance_nm', 'lama' => 'duration_hours', 'kecepatan' => 'average_speed_knots', 'mfo' => 'total_mfo', 'hsd' => 'total_hsd'],
        'departure' => ['tanggal' => 'departed_at', 'nomor' => 'id', 'kapal' => 'vessel_id', 'rute' => 'destination'],
        'sea' => ['tanggal' => 'report_date', 'nomor' => 'id', 'kapal' => 'vessel_id', 'rute' => 'departure', 'jarak' => 'steam_dist', 'jam' => 'steam_time',
            'speed' => 'ship_speed', 'mfo' => 'me_mfo + ae_mfo + boiler_mfo', 'hsd' => 'me_hsd + ae_hsd + boiler_hsd + genset_consum_hsd'],
        'port' => ['tanggal' => 'report_date', 'nomor' => 'id', 'kapal' => 'vessel_id', 'rute' => 'position',
            'mfo' => 'me_mfo + ae_mfo + boiler_mfo', 'hsd' => 'me_hsd + ae_hsd + boiler_hsd + genset_consum_hsd'],
    ];

    /** Kolom teks yang ikut dicari kotak "Cari" Data sumber, selain nomor data, nama kapal, dan tanggal. */
    private const DATA_SEARCH = [
        'voyage' => ['vessel_id', 'departure_port', 'destination', 'voyage_no'],
        'departure' => ['vessel_id', 'destination'],
        'sea' => ['vessel_id', 'departure', 'destination'],
        'port' => ['vessel_id', 'position'],
    ];

    public function data(Request $request, MaritimeReportService $service)
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:voyage,departure,sea,port'],
            'vessel_id' => ['nullable', 'string', 'max:20'],
            'fleet' => ['nullable', Rule::in([...VesselPassages::FLEETS, 'tanpa'])],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'assessment_start_date' => ['nullable', 'required_with:assessment_end_date', 'date_format:Y-m-d'],
            'assessment_end_date' => ['nullable', 'required_with:assessment_start_date', 'date_format:Y-m-d', 'after_or_equal:assessment_start_date'],
            'flagged_only' => ['nullable', 'in:1'],
            'q' => ['nullable', 'string', 'max:100'],
            'flag' => ['nullable', 'string', 'max:160'],
            'sort' => ['nullable', 'string', 'max:20'],
            'dir' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'in:25,50,100'],
        ], ['fleet.in' => 'Fleet tidak dikenal. Pilih dari tombol fleet.', 'q.max' => 'Kata pencarian paling banyak 100 huruf.',
            'per_page.in' => 'Pilih 25, 50, atau 100 baris per halaman.']);
        if (isset($filters['start_date'], $filters['end_date']) && $filters['start_date'] > $filters['end_date']) {
            throw ValidationException::withMessages(['start_date' => 'Tanggal mulai harus sebelum tanggal selesai.']);
        }

        $type = $filters['type'] ?? 'voyage';
        if (isset($filters['sort']) && ! isset(self::DATA_SORTS[$type][$filters['sort']])) {
            throw ValidationException::withMessages(['sort' => 'Kolom ini tidak bisa diurutkan. Tekan judul kolom yang ada di tabel.']);
        }
        $datasets = [
            'voyage' => ['table' => 'voyages', 'date' => 'arrival_at'],
            'departure' => ['table' => 'voyage_departure_reports', 'date' => 'departed_at'],
            'sea' => ['table' => 'vessel_consumption_daily', 'date' => 'report_date'],
            'port' => ['table' => 'vessel_consumption_daily', 'date' => 'report_date'],
        ];
        $dataset = $datasets[$type];
        $query = DB::table($dataset['table'])->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS);
        if (in_array($type, ['sea', 'port'], true)) {
            $query->where('session_type', $type);
        }
        if (! empty($filters['start_date'])) {
            $query->whereDate($dataset['date'], '>=', $filters['start_date']);
        }
        if (! empty($filters['end_date'])) {
            $query->whereDate($dataset['date'], '<=', $filters['end_date']);
        }
        $vesselId = empty($filters['vessel_id']) ? null : strtoupper(trim($filters['vessel_id']));
        // Pemilih kapal: kapal yang punya laporan jenis ini pada tanggal yang dipilih, ditambah kapal yang sedang dipilih.
        $pickerVessels = $this->pickerVessels([...(clone $query)->distinct()->pluck('vessel_id')->all(), ...array_filter([$vesselId])]);
        if ($vesselId !== null) {
            $query->where('vessel_id', $vesselId);
        } elseif (isset($filters['fleet'])) {
            // Fleet menyaring ke kapal-kapalnya bila belum ada kapal yang dipilih; 'tanpa' = kode di luar daftar fleet.
            $fleetVessels = DB::table('maritime_vessel_fleets')->select('vessel_id');
            if ($filters['fleet'] === 'tanpa') {
                $query->whereNotIn('vessel_id', $fleetVessels);
            } else {
                $query->whereIn('vessel_id', $fleetVessels->where('fleet', $filters['fleet']));
            }
        }
        $version = app(VesselPassages::class)->dataVersion();

        $flags = [];
        if ($type === 'voyage') {
            $first = min(array_filter([
                DB::table('voyages')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->min('arrival_at'),
                DB::table('voyages')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->min('departure_at'),
                DB::table('vessel_consumption_daily')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->min('report_date'),
            ]) ?: [today('Asia/Jakarta')->toDateString()]);
            $last = max(array_filter([
                DB::table('voyages')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->max('arrival_at'),
                DB::table('vessel_consumption_daily')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->max('report_date'),
                today('Asia/Jakarta')->toDateString(),
            ]));
            $range = ['start_date' => substr($first, 0, 10), 'end_date' => substr($last, 0, 10)];
            $analysis = MaritimeCache::remember('maritime.data-voyage:'.implode('|', $range).'|'.$version, fn () => $service->analyze($range));
            foreach ($analysis['anomalies'] as $anomaly) {
                $flags[$anomaly['id']][] = $anomaly;
            }
        }
        $sourceAssessment = [];
        if ($type === 'sea') {
            $firstDaily = (clone $query)->min('report_date');
            $lastDaily = (clone $query)->max('report_date');
            if ($firstDaily && $lastDaily) {
                $assessmentStart = $filters['assessment_start_date'] ?? $filters['start_date'] ?? substr($firstDaily, 0, 10);
                $assessmentEnd = $filters['assessment_end_date'] ?? $filters['end_date'] ?? substr($lastDaily, 0, 10);
                $assessedVessel = ! empty($filters['vessel_id']) ? \App\Services\MaritimeNames::vessel($filters['vessel_id']) : null;
                // Yang disimpan hanya temuan per laporan dan kolom yang tampil di tabel: hasil pemeriksaan lengkap dua tahun puluhan MB.
                [$flags, $sourceAssessment] = MaritimeCache::remember('maritime.data-sea-table:'.$assessmentStart.'|'.$assessmentEnd.'|'.($assessedVessel ?? '*').'|'.$version,
                    function () use ($assessmentStart, $assessmentEnd, $assessedVessel) {
                        $assessment = app(AtSeaAssessment::class)->forPeriod(Carbon::parse($assessmentStart), Carbon::parse($assessmentEnd), $assessedVessel);
                        $found = [];
                        foreach ($assessment['findings'] as $finding) {
                            foreach ($finding['related_row_ids'] as $id) {
                                if (isset($assessment['rows_by_id'][$id])) {
                                    $found[$id][] = ['type' => $finding['code'], 'reason' => $finding['message'],
                                        'label' => $assessment['rules'][$finding['code']]['label']];
                                }
                            }
                        }
                        $shown = array_flip(['source_departure', 'source_destination', 'nm', 'nm_written', 'hours', 'hours_written', 'hours_ok', 'speed', 'derived_speed', 'usage']);

                        return [$found, ['rows_by_id' => array_map(fn ($row) => array_intersect_key($row, $shown), $assessment['rows_by_id'])]];
                    });
            }
        }
        if ($type === 'port') {
            $firstDaily = (clone $query)->min('report_date');
            $lastDaily = (clone $query)->max('report_date');
            if ($firstDaily && $lastDaily) {
                $scannedVessel = ! empty($filters['vessel_id']) ? strtoupper(trim($filters['vessel_id'])) : null;
                $scan = MaritimeCache::remember('maritime.data-port:'.substr($firstDaily, 0, 10).'|'.substr($lastDaily, 0, 10).'|'.($scannedVessel ?? '*').'|'.$version,
                    fn () => app(DailyAnomalyScan::class)->scan(Carbon::parse($firstDaily), Carbon::parse($lastDaily), $scannedVessel));
                foreach ($scan['findings'] as $finding) {
                    if ($finding['session'] === $type) {
                        $flags[$finding['id']][] = ['type' => $finding['code'], 'reason' => $finding['message']];
                    }
                }
            }
        }

        // Kotak "Cari": kode atau nama kapal, pelabuhan atau posisi, nomor data, atau tanggal (tahun-bulan-tanggal).
        $search = trim($filters['q'] ?? '');
        if ($search !== '') {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $query->where(function ($where) use ($type, $like, $search, $dataset) {
                foreach (self::DATA_SEARCH[$type] as $column) {
                    $where->orWhere($column, 'like', $like);
                }
                $where->orWhereIn('vessel_id', DB::table('vessels')->where('vessel_name', 'like', $like)->select('vessel_id'));
                if (ctype_digit($search)) {
                    $where->orWhere('id', (int) $search);
                }
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $search)) {
                    $where->orWhereDate($dataset['date'], $search);
                }
            });
        }

        // Pilihan "Temuan": jumlah laporan per jenis temuan di antara baris yang lolos saringan lain.
        $flagOptions = [];
        $flaggedRows = 0;
        if ($flags !== []) {
            foreach ((clone $query)->whereIn('id', array_keys($flags))->pluck('id') as $id) {
                $flaggedRows++;
                foreach ($flags[$id] as $flag) {
                    $flagOptions[$flag['type']] ??= ['label' => $flag['label'] ?? (['nilai_negatif' => 'Angka bertanda minus'][$flag['type']] ?? $flag['type']), 'rows' => []];
                    $flagOptions[$flag['type']]['rows'][$id] = true;
                }
            }
            $flagOptions = array_map(fn ($option) => ['label' => $option['label'], 'count' => count($option['rows'])], $flagOptions);
            uasort($flagOptions, fn ($a, $b) => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);
        }
        // "Hanya yang ditandai" (flagged_only=1, dipakai tautan dari Pemeriksaan data) sama dengan temuan "*".
        $flag = $filters['flag'] ?? (isset($filters['flagged_only']) ? '*' : null);
        if ($flag !== null && in_array($type, ['voyage', 'sea', 'port'], true)) {
            $ids = $flag === '*' ? array_keys($flags)
                : array_keys(array_filter($flags, fn ($rowFlags) => in_array($flag, array_column($rowFlags, 'type'), true)));
            $query->whereIn('id', $ids ?: [-1]);
        }

        $usedDepartures = [];
        if ($type === 'departure') {
            $usedQuery = DB::table('voyages')->whereNotNull('departure_at')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS);
            if (! empty($filters['vessel_id'])) {
                $usedQuery->where('vessel_id', strtoupper(trim($filters['vessel_id'])));
            }
            $usedDepartures = $usedQuery->select('vessel_id', 'destination', 'departure_at')->distinct()->get()
                ->mapWithKeys(fn ($row) => [$row->vessel_id.'|'.$row->destination.'|'.$row->departure_at => true])->all();
        }

        // Urutan: kolom pilihan (kosong di bawah), lalu nomor data terbaru supaya urutan halaman tetap.
        $sort = $filters['sort'] ?? array_key_first(self::DATA_SORTS[$type]);
        $dir = $filters['dir'] ?? 'desc';
        $expression = self::DATA_SORTS[$type][$sort];
        $query->orderByRaw('('.$expression.') IS NULL')->orderByRaw('('.$expression.') '.$dir)->orderByDesc('id');

        $todayJakarta = today('Asia/Jakarta')->endOfDay();
        $noticeEnd = ! empty($filters['end_date'])
            ? min(Carbon::parse($filters['end_date'], 'Asia/Jakarta')->endOfDay(), $todayJakarta)
            : $todayJakarta;
        $noticeStart = ! empty($filters['start_date'])
            ? Carbon::parse($filters['start_date'], 'Asia/Jakarta')->startOfDay()
            : $noticeEnd->copy()->subDays(29)->startOfDay();
        $syncCutoff = ReportCoverage::latestExpectedDate()->toDateString();
        $syncNotice = $noticeStart->lte($noticeEnd)
            ? MaritimeCache::remember(
                'maritime.sync-notice:'.$noticeStart->toDateString().'|'.$noticeEnd->toDateString().'|'.$version.'|'.$syncCutoff,
                fn () => app(ReportCoverage::class)->unsyncedNotice($noticeStart, $noticeEnd)
            )
            : ['start_date' => $noticeStart->toDateString(), 'end_date' => $noticeEnd->toDateString(), 'days' => 0, 'latest_date' => null, 'unsynced_days' => 0, 'unsynced' => [], 'quick_sync' => null];
        $syncRun = DB::table('maritime_sync_runs')->orderByDesc('created_at')->first();

        return view('report_analysis.data', [
            'type' => $type,
            'filters' => $filters,
            'flags' => $flags,
            'flag' => $flag,
            'flagOptions' => $flagOptions,
            'flaggedRows' => $flaggedRows,
            'search' => $search,
            'sort' => $sort,
            'dir' => $dir,
            'sortable' => array_keys(self::DATA_SORTS[$type]),
            'sourceAssessment' => $sourceAssessment['rows_by_id'] ?? [],
            'usedDepartures' => $usedDepartures,
            'pickerVessels' => $pickerVessels,
            'pickerVessel' => $vesselId,
            'vesselNames' => DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all(),
            'records' => $query->paginate((int) ($filters['per_page'] ?? 50))->withQueryString(),
            'syncNotice' => $syncNotice,
            'syncRun' => $syncRun,
            'counts' => [
                'voyage' => DB::table('voyages')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->count(),
                'departure' => DB::table('voyage_departure_reports')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->count(),
                'sea' => DB::table('vessel_consumption_daily')->where('session_type', 'sea')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->count(),
                'port' => DB::table('vessel_consumption_daily')->where('session_type', 'port')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->count(),
            ],
        ]);
    }

    /**
     * Satu tombol: tarik keempat dokumen (Arrival, Departure, At Sea, In Port) sekaligus.
     */
    public function syncAll(Request $request)
    {
        [$from, $to] = $this->syncRange($request);
        try {
            $id = DB::transaction(function () use ($from, $to) {
                $id = (string) Str::uuid();
                DB::table('maritime_sync_runs')->insert([
                    'id' => $id, 'active_key' => 'active', 'from_date' => $from, 'to_date' => $to,
                    'status' => 'queued', 'message' => 'Menunggu worker.',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                SyncMaritimeReports::dispatch($id);

                return $id;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $id = DB::table('maritime_sync_runs')->where('active_key', 'active')->value('id');
            if (! $id) {
                throw $exception;
            }
        }

        return back()->with('success', 'Pengambilan berjalan di latar belakang. Lihat progres di atas; halaman dapat ditutup.')
            ->with('sync_run_id', $id);
    }

    public function syncStatus(string $id)
    {
        $run = DB::table('maritime_sync_runs')->where('id', $id)->first();
        abort_unless($run, 404);

        return response()->json([
            'id' => $run->id, 'status' => $run->status, 'from' => $run->from_date, 'to' => $run->to_date,
            'processed' => $run->processed_documents,
            'total' => (Carbon::parse($run->from_date)->diffInDays(Carbon::parse($run->to_date)) + 1) * 4,
            'message' => $run->message, 'result' => json_decode($run->result ?? 'null', true),
        ])->header('Cache-Control', 'no-store');
    }

    public function names()
    {
        $names = [];
        foreach (['voyages' => ['departure_port', 'destination'], 'voyage_departure_reports' => ['destination'],
            'vessel_consumption_daily' => ['departure', 'destination']] as $table => $fields) {
            foreach ($fields as $field) {
                foreach (DB::table($table)->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->select($field)->selectRaw('COUNT(*) n')->whereNotNull($field)->groupBy($field)->get() as $row) {
                    $name = \App\Services\MaritimeNames::port($row->$field);
                    $names[$name] = ($names[$name] ?? 0) + $row->n;
                }
            }
        }
        ksort($names);
        $catalog = array_keys($names);
        $suggestions = [];
        foreach ($catalog as $name) {
            if (in_array($name, \App\Services\MaritimeNames::knownPorts(), true)) {
                continue;
            }
            $matches = \App\Services\MaritimeNames::suggestions($name, \App\Services\MaritimeNames::knownPorts());
            if ($matches) {
                $suggestions[$name] = $matches;
            }
        }

        return view('report_analysis.names', ['names' => $names, 'catalog' => $catalog, 'suggestions' => $suggestions,
            'aliases' => DB::table('maritime_port_aliases')->orderBy('alias')->get()]);
    }

    public function confirmName(Request $request)
    {
        $data = $request->validate(['alias' => ['required', 'string', 'max:255', 'not_regex:/[|\r\n]/'],
            'canonical' => ['required', 'string', 'max:255', 'not_regex:/[|\r\n]/']]);
        $alias = strtoupper(trim($data['alias']));
        $canonical = \App\Services\MaritimeNames::port($data['canonical']);
        if (\App\Services\MaritimeNames::port($alias) !== $alias || $alias === $canonical
            || in_array($alias, \App\Services\MaritimeNames::knownPorts(), true)
            || ! in_array($canonical, array_merge(\App\Services\MaritimeNames::knownPorts(),
                DB::table('voyages')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->distinct()->pluck('departure_port')->all(),
                DB::table('voyages')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)->distinct()->pluck('destination')->all()), true)) {
            throw ValidationException::withMessages(['alias' => 'Alias sudah dibakukan, sama dengan tujuan, atau nama tujuan belum dikenal.']);
        }
        DB::transaction(function () use ($request, $alias, $canonical) {
            if (DB::table('maritime_sync_runs')->where('active_key', 'active')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['alias' => 'Tunggu pengambilan data selesai sebelum menyatukan nama.']);
            }
            DB::table('maritime_port_aliases')->insert(['alias' => $alias, 'canonical' => $canonical,
                'confirmed_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            \App\Services\MaritimeNames::forgetAliases();
            try {
                $code = \Illuminate\Support\Facades\Artisan::call('bunker:normalize-names', ['--apply' => true]);
                if ($code !== 0) {
                    throw new \RuntimeException('Nama belum dapat diterapkan.');
                }
            } catch (\RuntimeException $exception) {
                throw ValidationException::withMessages(['alias' => 'Penyatuan dibatalkan: periksa konflik identitas laporan sebelum menggabungkan nama.']);
            } finally {
                \App\Services\MaritimeNames::forgetAliases();
            }
        });

        return back()->with('success', 'Alias dikonfirmasi. Data analisis dan pengambilan berikutnya memakai nama baku; payload asli tetap tersedia.');
    }

    public function apiStatus(BunkerApiStatus $status)
    {
        return response()->json($status->ping());
    }

    /**
     * Memuat ketiga mode komparasi (YoY, MoM, DoD) agar cetak PDF pada tab Komparasi selalu lengkap.
     * Mode selain yang aktif memakai fallback otomatis (bulan terakhir berdata / 2 hari At Sea terakhir) bila periode default belum memiliki data At Sea.
     */
    private function buildComparisonBundle(
        string $vesselId,
        string $activeMode,
        array $cmp,
        ?array $hsdSources,
        ?string $hsdParam,
        Carbon $todayJakarta,
        string $dataVersion,
    ): array {
        $bundle = [];
        foreach (['yoy', 'mom', 'dod'] as $mode) {
            $modeParams = $mode === $activeMode ? $cmp : array_intersect_key($cmp, array_flip(match ($mode) {
                'yoy' => ['cmp_year'],
                'mom' => ['cmp_month'],
                'dod' => ['cmp_date', 'cmp_prev_date'],
            }));

            $data = $this->rememberComparison($vesselId, $mode, $modeParams, $hsdSources, $hsdParam, $todayJakarta, $dataVersion);

            if ($mode !== $activeMode) {
                if (
                    $mode === 'mom'
                    && empty($modeParams['cmp_month'])
                    && ($data['current_period']['sea_days'] ?? 0) === 0
                    && ($data['fallback']['type'] ?? null) === 'latest_month'
                ) {
                    $data = $this->rememberComparison(
                        $vesselId,
                        'mom',
                        $data['fallback']['params'],
                        $hsdSources,
                        $hsdParam,
                        $todayJakarta,
                        $dataVersion,
                    );
                } elseif (
                    $mode === 'dod'
                    && empty($modeParams['cmp_date'])
                    && (
                        ! ($data['day_context']['current']['has_data'] ?? false)
                        || ! ($data['day_context']['previous']['has_data'] ?? false)
                    )
                    && ($data['fallback']['type'] ?? null) === 'last_two_sea_days'
                ) {
                    $data = $this->rememberComparison(
                        $vesselId,
                        'dod',
                        $data['fallback']['params'],
                        $hsdSources,
                        $hsdParam,
                        $todayJakarta,
                        $dataVersion,
                    );
                }
            }

            $bundle[$mode] = $data;
        }

        return $bundle;
    }

    private function rememberComparison(
        string $vesselId,
        string $mode,
        array $params,
        ?array $hsdSources,
        ?string $hsdParam,
        Carbon $todayJakarta,
        string $dataVersion,
    ): array {
        return MaritimeCache::remember(
            'maritime.cmp:'.implode('|', [
                $vesselId,
                $mode,
                (string) ($params['cmp_year'] ?? ''),
                (string) ($params['cmp_month'] ?? ''),
                (string) ($params['cmp_date'] ?? ''),
                (string) ($params['cmp_prev_date'] ?? ''),
                $hsdParam ?? '*',
                $mode === 'dod' ? Carbon::now('Asia/Jakarta')->format('Y-m-d-H') : $todayJakarta->toDateString(),
                $dataVersion,
            ]),
            fn () => app(VesselPeriodComparison::class)->compare($vesselId, $mode, $params, $hsdSources)
        );
    }
}
