<?php

namespace App\Http\Controllers;

use App\Services\BunkerApiStatus;
use App\Services\MaritimeReportService;
use App\Services\UnifiedReportSync;
use App\Services\VoyageReconciliation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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
        $vesselId = ($filters['scope'] ?? 'overall') === 'vessel' ? ($filters['vessel_id'] ?? null) : null;
        $insights = app(\App\Services\BusinessInsights::class)->fleet(
            \Carbon\Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            \Carbon\Carbon::parse($analysis['end_date'], 'Asia/Jakarta'),
            $vesselId
        );
        $management = app(\App\Services\ManagementInsights::class)->scope(
            $vesselId,
            \Carbon\Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            \Carbon\Carbon::parse($analysis['end_date'], 'Asia/Jakarta')
        );
        $reconciliation = app(VoyageReconciliation::class)->fleetSummary(
            Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            Carbon::parse($analysis['end_date'], 'Asia/Jakarta')->endOfDay()
        );
        $dailyAnomalies = app(\App\Services\DailyAnomalyScan::class)->scan(
            Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            Carbon::parse($analysis['end_date'], 'Asia/Jakarta'),
            $vesselId
        );
        $inventory = app(\App\Services\InventoryReconciliation::class)->fleet(
            Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            Carbon::parse($analysis['end_date'], 'Asia/Jakarta')
        );
        $spine = app(\App\Services\OperationalDaySpine::class)->build(
            Carbon::parse($analysis['start_date'], 'Asia/Jakarta'),
            Carbon::parse($analysis['end_date'], 'Asia/Jakarta'),
            $vesselId
        );
        $spine['inventory'] = $inventory;

        return view('pages.report_analysis', [
            'analysis' => $analysis,
            'reconciliation' => $reconciliation,
            'syncStatus' => DB::table('sync_progress')->orderByDesc('updated_at')->limit(4)->get(),
            'insights' => $insights,
            'management' => $management,
            'dailyAnomalies' => $dailyAnomalies,
            'spine' => $spine,
        ]);
    }

    public function show(int $id, MaritimeReportService $service)
    {
        $detail = $service->voyageDetail($id);
        abort_if($detail === null, 404);

        return view('pages.report_analysis_voyage', ['detail' => $detail, 'reconciliation' => app(VoyageReconciliation::class)->forVoyage($id)]);
    }

    public function syncSummary(Request $request)
    {
        [$from, $to] = $this->syncRange($request);
        $code = Artisan::call('bunker:sync-summary', ['--from' => $from, '--to' => $to]);

        return $code === 0
            ? back()->with('success', "Sinkron Noon (Arrival/Departure) {$from} s/d {$to} selesai.")
            : back()->withErrors(['sync' => "Sinkron Noon {$from} s/d {$to} gagal."]);
    }

    public function syncDaily(Request $request)
    {
        [$from, $to] = $this->syncRange($request);
        $code = Artisan::call('bunker:sync-daily', ['--from' => $from, '--to' => $to]);

        return $code === 0
            ? back()->with('success', "Sinkron harian (At Sea/In Port) {$from} s/d {$to} selesai.")
            : back()->withErrors(['sync' => "Sinkron harian {$from} s/d {$to} gagal."]);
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
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 30) {
            throw ValidationException::withMessages(['to' => 'Maksimal 31 hari per klik; rentang lebih panjang lewat console.']);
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
        if (!empty($filters['vessel_id'])) {
            $query->where('vessel_id', strtoupper(trim($filters['vessel_id'])));
        }
        if (!empty($filters['start_date'])) {
            $query->whereDate($dataset['date'], '>=', $filters['start_date']);
        }
        if (!empty($filters['end_date'])) {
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
        if (isset($filters['flagged_only']) && in_array($type, ['voyage', 'sea'], true)) {
            $query->whereIn('id', array_keys($flags) ?: [-1]);
        }

        $usedDepartures = [];
        if ($type === 'departure') {
            $usedQuery = DB::table('voyages')->whereNotNull('departure_at');
            if (!empty($filters['vessel_id'])) {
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
    public function syncAll(Request $request, UnifiedReportSync $sync)
    {
        [$from, $to] = $this->syncRange($request);
        $report = $sync->run(Carbon::parse($from, 'Asia/Jakarta'), Carbon::parse($to, 'Asia/Jakarta'));

        return back()->with('sync_report', $report);
    }

    public function apiStatus(BunkerApiStatus $status)
    {
        return response()->json($status->ping());
    }
}
