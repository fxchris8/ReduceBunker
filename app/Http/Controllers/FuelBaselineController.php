<?php

namespace App\Http\Controllers;

use App\Models\FuelBaseline;
use App\Models\Vessel;
use App\Services\BaselineFromMaritimeAnalysis;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FuelBaselineController extends Controller
{
    private const API_VESSELS_CACHE_KEY = 'api_vessels_ship_particular_v1';
    private const API_VESSELS_ERROR_CACHE_KEY = 'api_vessels_error_v1';
    
    public function __construct()
    {
        $this->middleware('can:admin-access')->except(['index', 'show']);
    }

    public function index(Request $request)
    {
        $perPage  = $request->get('per_page', 10);
        $sortBy   = $request->get('sort_by', 'updated_at');
        $sortDir  = $request->get('sort_dir', 'desc');

        $allowedSorts = ['vessel_id', 'vessel_name', 'updated_at'];
        $allowedDirs  = ['asc', 'desc'];

        if (!in_array($sortBy, $allowedSorts)) $sortBy = 'updated_at';
        if (!in_array($sortDir, $allowedDirs))  $sortDir = 'desc';

        $search = $request->get('search', '');

        $query = FuelBaseline::with('vessel')
            ->join('vessels', 'fuel_baselines.vessel_id', '=', 'vessels.vessel_id')
            ->select('fuel_baselines.*');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('fuel_baselines.vessel_id', 'like', "%{$search}%")
                ->orWhere('vessels.vessel_name', 'like', "%{$search}%");
            });
        }

        if ($sortBy === 'vessel_name') {
            $query->orderBy('vessels.vessel_name', $sortDir);
        } elseif ($sortBy === 'vessel_id') {
            $query->orderBy('fuel_baselines.vessel_id', $sortDir);
        } else {
            $query->orderBy('fuel_baselines.updated_at', $sortDir);
        }

        if ($perPage === 'all') {
            $fuelBaselines = $query->get();
            $isPaginated   = false;
        } else {
            $fuelBaselines = $query->paginate((int) $perPage)->withQueryString();
            $isPaginated   = true;
        }

        $missingVessels = [];
        $apiError = false;

        // Hanya cek API eksternal jika bukan request AJAX
        if (!$request->ajax()) {
            // Jika dalam 10 menit terakhir API tercatat error/down, langsung tampilkan banner error tanpa mencoba koneksi ulang
            if (Cache::has(self::API_VESSELS_ERROR_CACHE_KEY)) {
                $apiError = true;
            } else {
                try {
                    // Cache for 1 day bila sukses
                    $apiData = Cache::remember(self::API_VESSELS_CACHE_KEY, 86400, function () {
                        $response = Http::timeout(3)
                            ->withHeaders([
                                'Accept' => 'application/json',
                                'Content-Type' => 'application/json',
                            ])
                            ->withBody(json_encode(new \stdClass()), 'application/json')
                            ->get('http://ramiris.spil.co.id:3021/get-list-ship-particular');

                        if (!$response->successful()) {
                            throw new \Exception('API response not successful. Status: ' . $response->status());
                        }

                        $data = $response->json('data_ship');
                        if (empty($data)) {
                            throw new \Exception('API returned empty vessel data.');
                        }

                        return $data;
                    });

                    if (!empty($apiData)) {
                        $apiVessels = collect($apiData)
                            ->map(function ($vessel) {
                                return [
                                    'vessel_id'   => data_get($vessel, 'vessel_id', data_get($vessel, 'vesselid')),
                                    'vessel_name' => data_get($vessel, 'vessel_name', data_get($vessel, 'vesselname')),
                                ];
                            })
                            ->filter(fn ($vessel) => !empty($vessel['vessel_id']))
                            ->values();

                        $apiVesselIds = $apiVessels->pluck('vessel_id')->toArray();
                        $dbVesselIds = Vessel::pluck('vessel_id')->toArray();
                        $missingVesselIds = array_diff($apiVesselIds, $dbVesselIds);

                        if (!empty($missingVesselIds)) {
                            $missingVessels = $apiVessels->whereIn('vessel_id', $missingVesselIds)->values()->all();
                        }
                    }
                } catch (\Exception $e) {
                    Log::error('Failed to fetch API data: ' . $e->getMessage());
                    $apiError = true;
                    // Simpan status error selama 10 menit (600 detik)
                    Cache::put(self::API_VESSELS_ERROR_CACHE_KEY, true, 600);
                    Cache::forget(self::API_VESSELS_CACHE_KEY);
                }
            }
        }

        $defaultEndDate = today('Asia/Jakarta')->toDateString();
        $defaultStartDate = today('Asia/Jakarta')->subMonthsNoOverflow(6)->addDay()->toDateString();

        return view('fuel_baselines.index', compact(
            'fuelBaselines',
            'isPaginated',
            'perPage',
            'sortBy',
            'sortDir',
            'search',
            'missingVessels',
            'apiError',
            'defaultStartDate',
            'defaultEndDate'
        ));
    }

    public function create(Request $request)
    {
        $vessels = Vessel::whereDoesntHave('baseline')
            ->orderBy('vessel_id')
            ->get();

        $prefillVesselId = strtoupper(trim((string) $request->query('vessel_id', '')));
        $prefillVesselName = strtoupper(trim((string) $request->query('vessel_name', '')));

        $vesselExistsInDb = $prefillVesselId !== ''
            && Vessel::where('vessel_id', $prefillVesselId)->exists();

        $initialMode = ($prefillVesselId !== '' && !$vesselExistsInDb)
            ? 'new'
            : 'existing';

        return view('fuel_baselines.create', compact(
            'vessels',
            'prefillVesselId',
            'prefillVesselName',
            'initialMode'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'new_vessel_id'            => 'nullable|string|size:3|uppercase|unique:vessels,vessel_id',
            'new_vessel_name'          => 'nullable|string|max:255|required_with:new_vessel_id',
            'vessel_id'                => 'nullable|exists:vessels,vessel_id',
            'me_fuel_type'             => 'required|string',
            'me_fuel_type_other'       => 'required_if:me_fuel_type,Other|nullable|string|max:255',
            'ae_fuel_type'             => 'required|string',
            'ae_fuel_type_other'       => 'required_if:ae_fuel_type,Other|nullable|string|max:255',
            'static_bl_me'             => 'required|integer|min:0',
            'static_bl_ae'             => 'required|integer|min:0',
            'bl_l_nm'                  => 'nullable|integer|min:0',
            'dynamic_bl_me'            => 'required|integer|min:0',
            'ae_parallel_2'            => 'nullable|integer|min:0',
            'density'                  => 'required|integer|min:0',
            'bl_ae_1_reffer'           => 'nullable|integer|min:0',
            'speed'                    => 'required|integer|min:0',
            'ss_multiplier_me'         => 'required|in:2,3',
            'ss_multiplier_ae'         => 'required|in:2,3',
            'ss_multiplier_me_dynamic' => 'nullable|in:2,3',
        ]);

        $me_fuel_type = $request->me_fuel_type === 'Other' ? $request->me_fuel_type_other : $request->me_fuel_type;
        $ae_fuel_type = $request->ae_fuel_type === 'Other' ? $request->ae_fuel_type_other : $request->ae_fuel_type;

        if (!empty($validated['new_vessel_id'])) {
            $vessel = Vessel::create([
                'vessel_id'   => strtoupper($validated['new_vessel_id']),
                'vessel_name' => $validated['new_vessel_name'],
            ]);

            // Vessel DB berubah, invalidate cache daftar vessel dari API agar sinkron lebih cepat
            Cache::forget(self::API_VESSELS_CACHE_KEY);

            $vessel_id = $vessel->vessel_id;
        } else {
            $vessel_id = $validated['vessel_id'];
        }

        $existing = FuelBaseline::where('vessel_id', $vessel_id)->first();
        if ($existing) {
            return back()->withErrors(['vessel_id' => 'Kapal ini sudah memiliki data baseline. Gunakan fitur Edit.'])->withInput();
        }

        FuelBaseline::create([
            'vessel_id'                => $vessel_id,
            'me_fuel_type'             => $me_fuel_type,
            'ae_fuel_type'             => $ae_fuel_type,
            'static_bl_me'             => $validated['static_bl_me'],
            'static_bl_ae'             => $validated['static_bl_ae'],
            'bl_l_nm'                  => $validated['bl_l_nm'] ?? null,
            'dynamic_bl_me'            => $validated['dynamic_bl_me'],
            'ae_parallel_2'            => $validated['ae_parallel_2'] ?? null,
            'density'                  => $validated['density'],
            'bl_ae_1_reffer'           => $validated['bl_ae_1_reffer'] ?? null,
            'speed'                    => $validated['speed'],
            'ss_multiplier_me'         => $validated['ss_multiplier_me'],
            'ss_multiplier_ae'         => $validated['ss_multiplier_ae'],
            'ss_multiplier_me_dynamic' => $validated['ss_multiplier_me_dynamic'] ?? null,
        ]);

        return redirect()->route('fuel-baseline.index')->with('success', 'Data baseline berhasil ditambahkan.');
    }

    public function edit(FuelBaseline $fuel_baseline)
    {
        $fuel_baseline->load('vessel');

        return view('fuel_baselines.edit', ['fuelBaselines' => $fuel_baseline]);
    }

    public function update(Request $request, FuelBaseline $fuel_baseline)
    {
        $validated = $request->validate([
            'me_fuel_type'             => 'required|string',
            'me_fuel_type_other'       => 'required_if:me_fuel_type,Other|nullable|string|max:255',
            'ae_fuel_type'             => 'required|string',
            'ae_fuel_type_other'       => 'required_if:ae_fuel_type,Other|nullable|string|max:255',
            'static_bl_me'             => 'required|integer|min:0',
            'static_bl_ae'             => 'required|integer|min:0',
            'bl_l_nm'                  => 'nullable|integer|min:0',
            'dynamic_bl_me'            => 'required|integer|min:0',
            'ae_parallel_2'            => 'nullable|integer|min:0',
            'density'                  => 'required|integer|min:0',
            'bl_ae_1_reffer'           => 'nullable|integer|min:0',
            'speed'                    => 'required|integer|min:0',
            'ss_multiplier_me'         => 'required|in:2,3',
            'ss_multiplier_ae'         => 'required|in:2,3',
            'ss_multiplier_me_dynamic' => 'required|in:2,3',
        ]);

        $validated['me_fuel_type'] = $request->me_fuel_type === 'Other'
            ? $request->me_fuel_type_other
            : $request->me_fuel_type;

        $validated['ae_fuel_type'] = $request->ae_fuel_type === 'Other'
            ? $request->ae_fuel_type_other
            : $request->ae_fuel_type;

        unset($validated['me_fuel_type_other'], $validated['ae_fuel_type_other']);

        $fuel_baseline->update($validated);

        return redirect()->route('fuel-baseline.index')->with('success', 'Data baseline berhasil diperbarui.');
    }

    public function destroy(FuelBaseline $fuel_baseline)
    {
        $fuel_baseline->delete();

        return redirect()->route('fuel-baseline.index')->with('success', 'Data baseline berhasil dihapus.');
    }

    public function previewMaritime(Request $request, BaselineFromMaritimeAnalysis $service)
    {
        $validated = $request->validate([
            'vessel_id' => ['nullable', 'string', 'max:20', 'exists:vessels,vessel_id'],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $end = Carbon::parse($validated['end_date'] ?? today('Asia/Jakarta')->toDateString(), 'Asia/Jakarta')->endOfDay();
        $start = Carbon::parse($validated['start_date'] ?? $end->copy()->subMonthsNoOverflow(6)->addDay()->toDateString(), 'Asia/Jakarta')->startOfDay();
        $vesselId = $validated['vessel_id'] ?? null;

        if ($vesselId) {
            $preview = $service->getPreviewForVessel($vesselId, $start, $end);
            $current = $preview['current'];
            $rec = $preview['recommended'];

            $comparison = $service->compareWithTolerance($current, $rec);

            $hasSeaData = !empty($rec['mePerHour']) || !empty($rec['speed']) || !empty($rec['blNm']);

            return response()->json([
                'success' => true,
                'mode' => 'single',
                'vessel_id' => $vesselId,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'exists' => $current !== null,
                'current_fuel_types' => [
                    'me' => $current?->me_fuel_type ?? '-',
                    'ae' => $current?->ae_fuel_type ?? '-',
                ],
                'recommended_fuel_types' => [
                    'me' => $rec['meFuelType'] ?? ($current?->me_fuel_type ?? 'MFO'),
                    'ae' => $rec['aeFuelType'] ?? ($current?->ae_fuel_type ?? 'HSD'),
                ],
                'metrics' => $comparison['items'],
                'has_tolerance_warning' => $comparison['has_warning'],
                'tolerance_limit' => $comparison['tolerance_limit'],
                'warnings' => $comparison['warnings'],
                'has_sea_data' => $hasSeaData,
            ]);
        }

        // Preview untuk semua kapal
        $allPreview = $service->getAllPreview($start, $end);

        return response()->json([
            'success' => true,
            'mode' => 'all',
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            ...$allPreview,
        ]);
    }

    public function pullMaritime(Request $request, BaselineFromMaritimeAnalysis $service)
    {
        $validated = $request->validate([
            'vessel_id' => ['nullable', 'string', 'max:20', 'exists:vessels,vessel_id'],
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
        $vesselId = $validated['vessel_id'] ?? null;

        // Jika tidak ada vessel_id spesifik, lakukan penarikan untuk semua kapal
        if (!$vesselId) {
            $result = $service->applyForAllVessels($start, $end);

            $msg = "Berhasil menarik baseline maritim untuk {$result['total']} kapal ({$result['total_created']} kapal baru, {$result['total_updated']} diperbarui).";
            if (!empty($result['warning_vessels'])) {
                $warnCount = count($result['warning_vessels']);
                $previewList = implode(', ', array_slice($result['warning_vessels'], 0, 4));
                $more = $warnCount > 4 ? " dan " . ($warnCount - 4) . " kapal lainnya" : "";
                $msg .= " (Peringatan Toleransi 15%: {$warnCount} kapal melebihi batas toleransi pada {$previewList}{$more}).";
            }

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                    'result' => $result,
                ]);
            }

            return redirect()->route('fuel-baseline.index')->with('success', $msg);
        }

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

        $existing = FuelBaseline::where('vessel_id', $vesselId)->first();
        $comparison = $service->compareWithTolerance($existing, $customValues ?? $service->getPreviewForVessel($vesselId, $start, $end)['recommended']);

        $baseline = $service->applyForVessel($vesselId, $start, $end, $customValues);

        $reeferMsg = '';
        if ($baseline->bl_ae_1_reffer !== null || $baseline->ae_parallel_2 !== null) {
            $reeferMsg = ', AE 1 Reefer: '.($baseline->bl_ae_1_reffer ?? '—').', AE 2 Reefer: '.($baseline->ae_parallel_2 ?? '—');
        }

        $msg = "Baseline kapal {$vesselId} berhasil ditarik dari analisis maritim: ME {$baseline->static_bl_me} L/h, AE {$baseline->static_bl_ae} L/h, BL {$baseline->bl_l_nm} L/Nm, Speed {$baseline->speed} Knot{$reeferMsg}.";

        if ($comparison['has_warning'] && !empty($comparison['warnings'])) {
            $msg .= ' (Peringatan Toleransi 15%: '.implode('; ', $comparison['warnings']).')';
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'has_tolerance_warning' => $comparison['has_warning'],
                'warnings' => $comparison['warnings'],
            ]);
        }

        return redirect()->route('fuel-baseline.index')->with('success', $msg);
    }
}