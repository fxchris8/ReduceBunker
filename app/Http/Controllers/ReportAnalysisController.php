<?php

namespace App\Http\Controllers;

use App\Jobs\SyncMaritimeReports;
use App\Models\FuelBaseline;
use App\Services\AtSeaAssessment;
use App\Services\BaselineFromMaritimeAnalysis;
use App\Services\BunkerApiStatus;
use App\Services\DailyAnomalyScan;
use App\Services\MaritimeAnomalyExport;
use App\Services\MaritimeReportService;
use App\Services\SpeedFuelSimulation;
use App\Services\VesselEvidence;
use App\Services\VesselPassages;
use App\Services\VoyageReconciliation;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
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
            return redirect()->route('report.analysis', $remembered);
        }
        // Parameter lama (scope, route_key) sengaja diabaikan: tautan lama tetap terbuka.
        [$start, $end, $vesselId] = $this->period($request);
        $fleetFilter = $request->validate(['fleet' => ['nullable', Rule::in([...VesselPassages::FLEETS, 'tanpa'])]],
            ['fleet.in' => 'Fleet tidak dikenal. Pilih dari tombol fleet.'])['fleet'] ?? null;
        // Input simulasi: kecepatan dan rute; sim_nm dari tautan lama diabaikan.
        $sim = $request->validate(['sim_speed' => ['nullable', 'numeric', 'between:1,25'], 'sim_route' => ['nullable', 'string', 'max:255']],
            ['sim_speed.numeric' => 'Kecepatan simulasi harus berupa angka.', 'sim_speed.between' => 'Kecepatan simulasi harus 1–25 knot.',
                'sim_route.string' => 'Rute simulasi tidak dikenal. Pilih rute dari tombol rute.', 'sim_route.max' => 'Rute simulasi tidak dikenal. Pilih rute dari tombol rute.']);
        $vessels = $passages->vessels();
        if ($vesselId !== null && ! isset($vessels[$vesselId])) {
            throw ValidationException::withMessages(['vessel_id' => 'Kapal yang dipilih tidak ditemukan. Pilih kapal dari daftar.']);
        }
        // Daftar armada dihitung ulang hanya bila data atau kode berubah (VesselPassages::dataVersion); menghitungnya ±1 detik.
        $fleet = $vesselId ? [] : Cache::remember('maritime.fleet:'.$start->toDateString().'|'.$end->toDateString().'|'.$passages->dataVersion(),
            now()->addDay(), fn () => $passages->fleet($start, $end));
        $vessel = $vesselId ? $passages->forVessel($vesselId, $start, $end) : null;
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
        $request->session()->put('maritime.analysis', array_filter($request->only(self::REMEMBERED), fn ($value) => $value !== null && $value !== ''));

        return view('pages.report_analysis', [
            'start' => $start->toDateString(), 'end' => $end->toDateString(),
            'vessels' => $vessels, 'vesselId' => $vesselId,
            'vessel' => $vessel, 'sim' => $sim,
            'currentBaseline' => $currentBaseline,
            'recommendedBaseline' => $recommendedBaseline,
            'simulation' => $vessel !== null && isset($sim['sim_speed']) ? app(SpeedFuelSimulation::class)->simulate($vessel['sea_rows'], (float) $sim['sim_speed']) : null,
            'simNormal' => $simNormal, 'simRoutes' => $simRoutes, 'simRoute' => $simRoute,
            'evidence' => $vessel === null ? null : VesselEvidence::of($vessel),
            'fleet' => $fleetFilter === null ? $fleet : array_values(array_filter($fleet, fn ($row) => ($row['fleet'] ?? 'tanpa') === $fleetFilter)),
            'fleetCodes' => array_values(array_filter([...VesselPassages::FLEETS, 'tanpa'],
                fn ($code) => in_array($code, $present, true) || $code === $fleetFilter)),
            'fleetFilter' => $fleetFilter,
        ]);
    }

    public function applyBaseline(Request $request, BaselineFromMaritimeAnalysis $service)
    {
        $validated = $request->validate([
            'vessel_id' => ['required', 'string', 'max:20', 'exists:vessels,vessel_id'],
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
        $start = Carbon::parse($validated['start_date'] ?? $end->copy()->subYear()->addDay()->toDateString(), 'Asia/Jakarta')->startOfDay();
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
        $page = max(1, $request->integer('page', 1));
        $findings = new LengthAwarePaginator(array_slice($assessment['findings'], ($page - 1) * 50, 50),
            count($assessment['findings']), 50, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('pages.report_analysis_checks', [
            'analysis' => $analysis,
            'management' => app(\App\Services\ManagementInsights::class)->scope($vesselId, $start, $end),
            'dailyAnomalies' => app(DailyAnomalyScan::class)->scan($start, $end, $vesselId, null, $allAssessment),
            'inventory' => app(\App\Services\InventoryReconciliation::class)->fleet($start, $end, $vesselId),
            'assessment' => $assessment,
            'resumeFilters' => $resumeFilters,
            'resumeRoutes' => $resumeRoutes,
            'findings' => $findings,
            'masterVessels' => array_fill_keys(DB::table('vessels')->pluck('vessel_id')->all(), true),
            // Seluruh data kapal pilihan, bukan periode: tanggal masa depan tidak pernah masuk periode yang dipilih.
            'futureDepartures' => DB::table('voyage_departure_reports')->when($vesselId, fn ($query) => $query->where('vessel_id', $vesselId))
                ->where('departed_at', '>', now())->count(),
            'syncRun' => DB::table('maritime_sync_runs')->orderByDesc('created_at')->first(),
            // Pemilih kapal: kapal yang punya laporan di laut pada tanggal yang dipilih, ditambah kapal yang sedang dipilih.
            'pickerVessels' => $this->pickerVessels([...DB::table('vessel_consumption_daily')->where('session_type', 'sea')
                ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()])->distinct()->pluck('vessel_id')->all(), ...array_filter([$vesselId])]),
        ]);
    }

    /** Tombol pemilih kapal: kode, nama, dan fleet-nya. */
    private function pickerVessels(array $ids): array
    {
        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
        $fleets = DB::table('maritime_vessel_fleets')->pluck('fleet', 'vessel_id')->all();

        return array_map(fn ($id) => ['id' => $id, 'name' => $names[$id] ?? $id, 'fleet' => $fleets[$id] ?? null], array_values(array_unique($ids)));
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
        if ($vesselId !== null && ! DB::table('vessels')->where('vessel_id', $vesselId)->exists()
            && ! DB::table('vessel_consumption_daily')->where('vessel_id', $vesselId)->exists()) {
            throw ValidationException::withMessages(['vessel_id' => 'Kapal yang dipilih tidak ditemukan.']);
        }
        $service = app(AtSeaAssessment::class);
        $assessment = $service->forPeriod($start, $end, $vesselId);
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
        $start = Carbon::parse($filters['start_date'] ?? $end->copy()->subYear()->addDay()->toDateString(), 'Asia/Jakarta')->startOfDay();

        return [$start, $end, \App\Services\MaritimeNames::vessel($filters['vessel_id'] ?? '') ?: null];
    }

    public function show(int $id, MaritimeReportService $service)
    {
        $detail = $service->voyageDetail($id);
        abort_if($detail === null, 404);

        return view('pages.report_analysis_voyage', ['detail' => $detail, 'reconciliation' => app(VoyageReconciliation::class)->forVoyage($id)]);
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
        $today = today('Asia/Jakarta')->toDateString();
        $from = $data['from'] ?? $today;
        $to = $data['to'] ?? $from;
        if ($from > $to) {
            throw ValidationException::withMessages(['from' => 'Tanggal mulai harus sebelum tanggal selesai.']);
        }
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) >= 30) {
            throw ValidationException::withMessages(['to' => 'Paling banyak 30 hari sekali tekan. Untuk rentang lebih panjang, pakai perintah console.']);
        }

        return [$from, $to];
    }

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
        ], ['fleet.in' => 'Fleet tidak dikenal. Pilih dari tombol fleet.']);
        if (isset($filters['start_date'], $filters['end_date']) && $filters['start_date'] > $filters['end_date']) {
            throw ValidationException::withMessages(['start_date' => 'Tanggal mulai harus sebelum tanggal selesai.']);
        }

        $type = $filters['type'] ?? 'voyage';
        $datasets = [
            'voyage' => ['table' => 'voyages', 'date' => 'arrival_at'],
            'departure' => ['table' => 'voyage_departure_reports', 'date' => 'departed_at'],
            'sea' => ['table' => 'vessel_consumption_daily', 'date' => 'report_date'],
            'port' => ['table' => 'vessel_consumption_daily', 'date' => 'report_date'],
        ];
        $dataset = $datasets[$type];
        $query = DB::table($dataset['table']);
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

        $flags = [];
        if ($type === 'voyage') {
            $first = min(array_filter([
                DB::table('voyages')->min('arrival_at'), DB::table('voyages')->min('departure_at'),
                DB::table('vessel_consumption_daily')->min('report_date'),
            ]) ?: [today('Asia/Jakarta')->toDateString()]);
            $last = max(array_filter([
                DB::table('voyages')->max('arrival_at'), DB::table('vessel_consumption_daily')->max('report_date'),
                today('Asia/Jakarta')->toDateString(),
            ]));
            $analysis = $service->analyze([
                'start_date' => substr($first, 0, 10),
                'end_date' => substr($last, 0, 10),
            ]);
            foreach ($analysis['anomalies'] as $anomaly) {
                $flags[$anomaly['id']][] = $anomaly;
            }
        }
        $sourceAssessment = [];
        if ($type === 'sea') {
            $firstDaily = (clone $query)->min('report_date');
            $lastDaily = (clone $query)->max('report_date');
            if ($firstDaily && $lastDaily) {
                $assessmentStart = $filters['assessment_start_date'] ?? $filters['start_date'] ?? $firstDaily;
                $assessmentEnd = $filters['assessment_end_date'] ?? $filters['end_date'] ?? $lastDaily;
                $sourceAssessment = app(AtSeaAssessment::class)->forPeriod(Carbon::parse($assessmentStart), Carbon::parse($assessmentEnd),
                    ! empty($filters['vessel_id']) ? \App\Services\MaritimeNames::vessel($filters['vessel_id']) : null);
                foreach ($sourceAssessment['findings'] as $finding) {
                    foreach ($finding['related_row_ids'] as $id) {
                        if (isset($sourceAssessment['rows_by_id'][$id])) {
                            $flags[$id][] = ['type' => $finding['code'], 'reason' => $finding['message'],
                                'label' => $sourceAssessment['rules'][$finding['code']]['label']];
                        }
                    }
                }
            }
        }
        if ($type === 'port') {
            $firstDaily = (clone $query)->min('report_date');
            $lastDaily = (clone $query)->max('report_date');
            if ($firstDaily && $lastDaily) {
                $scan = app(DailyAnomalyScan::class)->scan(Carbon::parse($firstDaily), Carbon::parse($lastDaily),
                    ! empty($filters['vessel_id']) ? strtoupper(trim($filters['vessel_id'])) : null);
                foreach ($scan['findings'] as $finding) {
                    if ($finding['session'] === $type) {
                        $flags[$finding['id']][] = ['type' => $finding['code'], 'reason' => $finding['message']];
                    }
                }
            }
        }
        if (isset($filters['flagged_only']) && in_array($type, ['voyage', 'sea', 'port'], true)) {
            $query->whereIn('id', array_keys($flags) ?: [-1]);
        }

        $usedDepartures = [];
        if ($type === 'departure') {
            $usedQuery = DB::table('voyages')->whereNotNull('departure_at');
            if (! empty($filters['vessel_id'])) {
                $usedQuery->where('vessel_id', strtoupper(trim($filters['vessel_id'])));
            }
            $usedDepartures = $usedQuery->select('vessel_id', 'destination', 'departure_at')->distinct()->get()
                ->mapWithKeys(fn ($row) => [$row->vessel_id.'|'.$row->destination.'|'.$row->departure_at => true])->all();
        }

        return view('pages.report_analysis_data', [
            'type' => $type,
            'filters' => $filters,
            'flags' => $flags,
            'sourceAssessment' => $sourceAssessment['rows_by_id'] ?? [],
            'usedDepartures' => $usedDepartures,
            'pickerVessels' => $pickerVessels,
            'pickerVessel' => $vesselId,
            'records' => $query->orderByDesc($dataset['date'])->orderByDesc('id')->paginate(50)->withQueryString(),
            'counts' => [
                'voyage' => DB::table('voyages')->count(),
                'departure' => DB::table('voyage_departure_reports')->count(),
                'sea' => DB::table('vessel_consumption_daily')->where('session_type', 'sea')->count(),
                'port' => DB::table('vessel_consumption_daily')->where('session_type', 'port')->count(),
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
                foreach (DB::table($table)->select($field)->selectRaw('COUNT(*) n')->whereNotNull($field)->groupBy($field)->get() as $row) {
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

        return view('pages.maritime_names', ['names' => $names, 'catalog' => $catalog, 'suggestions' => $suggestions,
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
                DB::table('voyages')->distinct()->pluck('departure_port')->all(), DB::table('voyages')->distinct()->pluck('destination')->all()), true)) {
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

        return back()->with('success', 'Alias dikonfirmasi. Data analisis dan pengambilan berikutnya memakai nama baku; payload asli tetap tersedia. Latih ulang model pada Forecast agar histori model mengikuti perubahan ini.');
    }

    public function apiStatus(BunkerApiStatus $status)
    {
        return response()->json($status->ping());
    }
}
