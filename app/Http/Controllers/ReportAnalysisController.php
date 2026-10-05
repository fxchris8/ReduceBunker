<?php

namespace App\Http\Controllers;

use App\Services\BunkerApiStatus;
use App\Services\DailyAnomalyScan;
use App\Services\MaritimeReportService;
use App\Jobs\SyncMaritimeReports;
use App\Services\VoyageReconciliation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class ReportAnalysisController extends Controller
{
    public function index(Request $request, MaritimeReportService $service)
    {
        $filters = $request->validate([
            'scope' => ['nullable', 'in:overall,vessel,route'],
            'vessel_id' => ['nullable', 'string', 'max:20'],
            'route_key' => ['nullable', 'string', 'max:510'],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        if (isset($filters['start_date'], $filters['end_date']) && $filters['start_date'] > $filters['end_date']) {
            throw ValidationException::withMessages(['start_date' => 'Tanggal mulai harus sebelum tanggal selesai.']);
        }

        $analysis = $service->analyze($filters);
        $scope = $filters['scope'] ?? 'overall';
        $vesselId = $scope === 'vessel' ? ($analysis['vessel_id'] ?? null) : null;
        $routeKey = $scope === 'route' ? ($analysis['route_key'] ?? null) : null;
        $insights = app(\App\Services\BusinessInsights::class)->fleet(
            \Carbon\Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            \Carbon\Carbon::parse($analysis['end_date'], 'Asia/Jakarta'),
            $vesselId,
            $routeKey
        );
        $management = app(\App\Services\ManagementInsights::class)->scope(
            $vesselId,
            \Carbon\Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            \Carbon\Carbon::parse($analysis['end_date'], 'Asia/Jakarta'),
            $routeKey
        );
        $reconciliation = app(VoyageReconciliation::class)->fleetSummary(
            Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            Carbon::parse($analysis['end_date'], 'Asia/Jakarta')->endOfDay(),
            200,
            $vesselId,
            $routeKey
        );
        $dailyAnomalies = app(\App\Services\DailyAnomalyScan::class)->scan(
            Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            Carbon::parse($analysis['end_date'], 'Asia/Jakarta'),
            $vesselId,
            $routeKey
        );
        $inventory = app(\App\Services\InventoryReconciliation::class)->fleet(
            Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            Carbon::parse($analysis['end_date'], 'Asia/Jakarta'),
            $vesselId,
            $routeKey
        );
        $spine = app(\App\Services\OperationalDaySpine::class)->build(
            \Carbon\Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            \Carbon\Carbon::parse($analysis['end_date'], 'Asia/Jakarta'),
            $vesselId,
            $routeKey
        );
        $spine['inventory'] = $inventory;
        $spine['scope'] = $management['scope'];

        return view('pages.report_analysis', [
            'analysis' => $analysis,
            'reconciliation' => $reconciliation,
            'syncStatus' => DB::table('sync_progress')->orderByDesc('updated_at')->limit(4)->get(),
            'insights' => $insights,
            'management' => $management,
            'dailyAnomalies' => $dailyAnomalies,
            'spine' => $spine,
            'syncRun' => DB::table('maritime_sync_runs')->orderByDesc('created_at')->first(),
        ]);
    }

    public function show(int $id, MaritimeReportService $service)
    {
        $detail = $service->voyageDetail($id);
        abort_if($detail === null, 404);

        return view('pages.report_analysis_voyage', ['detail' => $detail, 'reconciliation' => app(VoyageReconciliation::class)->forVoyage($id)]);
    }

    public function metric(Request $request, \App\Services\BusinessInsights $insights)
    {
        $filters = $request->validate([
            'metric' => ['required', 'in:journeys,distance,average_distance,speed,fuel,consumption,time,fuel_split,trend'],
            'scope' => ['required', 'in:overall,vessel,route'],
            'vessel_id' => ['required_if:scope,vessel', 'nullable', 'string', 'max:20'],
            'route_key' => ['required_if:scope,route', 'nullable', 'string', 'max:510', 'regex:/^[^|]+\|[^|]+$/'],
            'start_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:today'],
            'dataset' => ['nullable', 'in:voyages,port,previous'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $detail = $insights->metricDetail($filters['metric'], Carbon::parse($filters['start_date'], 'Asia/Jakarta'),
            Carbon::parse($filters['end_date'], 'Asia/Jakarta')->endOfDay(),
            $filters['scope'] === 'vessel' ? \App\Services\MaritimeNames::vessel($filters['vessel_id']) : null,
            $filters['scope'] === 'route' ? \App\Services\MaritimeNames::route($filters['route_key']) : null,
            $filters['dataset'] ?? 'voyages', (int) ($filters['page'] ?? 1));

        return view($request->ajax() ? 'pages.partials.maritime_metric' : 'pages.report_analysis_metric', compact('detail'));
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
            throw ValidationException::withMessages(['to' => 'Maksimal 30 hari per klik; rentang lebih panjang lewat console.']);
        }

        return [$from, $to];
    }

    public function data(Request $request, MaritimeReportService $service)
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:voyage,departure,sea,port'],
            'vessel_id' => ['nullable', 'string', 'max:20'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'flagged_only' => ['nullable', 'in:1'],
        ]);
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
        if (! empty($filters['vessel_id'])) {
            $query->where('vessel_id', strtoupper(trim($filters['vessel_id'])));
        }
        if (! empty($filters['start_date'])) {
            $query->whereDate($dataset['date'], '>=', $filters['start_date']);
        }
        if (! empty($filters['end_date'])) {
            $query->whereDate($dataset['date'], '<=', $filters['end_date']);
        }

        $flags = [];
        if (in_array($type, ['voyage', 'sea'], true)) {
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
                if (($type === 'sea') === str_starts_with((string) $anomaly['id'], 'SEA-')) {
                    $id = str_replace('SEA-', '', (string) $anomaly['id']);
                    $flags[$id][] = $anomaly;
                }
            }
        }
        if (in_array($type, ['sea', 'port'], true)) {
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
            'usedDepartures' => $usedDepartures,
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
            if (in_array($name, \App\Services\MaritimeNames::knownPorts(), true)) continue;
            $matches = \App\Services\MaritimeNames::suggestions($name, \App\Services\MaritimeNames::knownPorts());
            if ($matches) $suggestions[$name] = $matches;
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
                if ($code !== 0) throw new \RuntimeException('Nama belum dapat diterapkan.');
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
