<?php

namespace App\Http\Controllers;

use App\Models\Vessel;
use App\Models\VesselSisterType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class VesselSisterController extends Controller
{
    private const API_VESSELS_CACHE_KEY = 'api_vessels_ship_particular_v1';

    public function index()
    {
        $sisterTypes = VesselSisterType::with('vessels')
            ->orderBy('is_non_sister')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $allVessels = Vessel::with('sisterType')
            ->orderBy('vessel_name')
            ->get();

        $unassignedVessels = $allVessels->whereNull('sister_type_id')->values();

        $regularTypes = $sisterTypes->where('is_non_sister', false);
        $nonSisterType = $sisterTypes->firstWhere('is_non_sister', true);

        $stats = [
            'total_sister_types' => $regularTypes->count(),
            'total_sister_vessels' => $regularTypes->sum(fn (VesselSisterType $type) => $type->vessels->count()),
            'total_non_sister_vessels' => $nonSisterType ? $nonSisterType->vessels->count() : 0,
            'total_unassigned_vessels' => $unassignedVessels->count(),
        ];

        return view('pages.vessel_sisters.index', compact(
            'sisterTypes',
            'allVessels',
            'unassignedVessels',
            'stats'
        ));
    }

    public function storeType(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:vessel_sister_types,name'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $maxSort = (int) VesselSisterType::where('is_non_sister', false)->max('sort_order');

        $sisterType = VesselSisterType::create([
            'name' => trim($validated['name']),
            'description' => !empty($validated['description']) ? trim($validated['description']) : null,
            'is_non_sister' => false,
            'sort_order' => $maxSort + 1,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Tipe \"{$sisterType->name}\" berhasil ditambahkan.",
                'sister_type' => $sisterType->load('vessels'),
            ], 201);
        }

        return redirect()
            ->route('vessel-sisters.index')
            ->with('success', "Tipe \"{$sisterType->name}\" berhasil ditambahkan.");
    }

    public function updateType(Request $request, VesselSisterType $sisterType)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('vessel_sister_types', 'name')->ignore($sisterType->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $sisterType->update([
            'name' => trim($validated['name']),
            'description' => !empty($validated['description']) ? trim($validated['description']) : null,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Tipe \"{$sisterType->name}\" berhasil diperbarui.",
                'sister_type' => $sisterType,
            ]);
        }

        return redirect()
            ->route('vessel-sisters.index')
            ->with('success', "Tipe \"{$sisterType->name}\" berhasil diperbarui.");
    }

    public function destroyType(Request $request, VesselSisterType $sisterType)
    {
        if ($sisterType->is_non_sister) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kategori Non Sister Ship tidak dapat dihapus.',
                ], 422);
            }

            return back()->withErrors(['sister_type' => 'Kategori Non Sister Ship tidak dapat dihapus.']);
        }

        $typeName = $sisterType->name;

        Vessel::where('sister_type_id', $sisterType->id)->update(['sister_type_id' => null]);
        $sisterType->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Tipe \"{$typeName}\" berhasil dihapus.",
            ]);
        }

        return redirect()
            ->route('vessel-sisters.index')
            ->with('success', "Tipe \"{$typeName}\" berhasil dihapus.");
    }

    public function storeVessel(Request $request)
    {
        $mode = $request->input('mode', !empty($request->input('new_vessel_id')) ? 'new' : 'existing');

        if ($mode === 'new') {
            $request->merge([
                'new_vessel_id' => strtoupper(trim((string) $request->input('new_vessel_id'))),
            ]);

            $validated = $request->validate([
                'sister_type_id' => ['required', 'exists:vessel_sister_types,id'],
                'new_vessel_id' => ['required', 'string', 'size:3', 'alpha_num', 'unique:vessels,vessel_id'],
                'new_vessel_name' => ['required', 'string', 'max:255'],
                'vc_main_power' => ['nullable', 'integer', 'min:0'],
            ]);

            $cleanName = preg_replace('/^KM\.?\s+/i', '', trim($validated['new_vessel_name']));

            $vessel = Vessel::create([
                'vessel_id' => strtoupper($validated['new_vessel_id']),
                'vessel_name' => strtoupper($cleanName),
                'vc_main_power' => $validated['vc_main_power'] ?? null,
                'sister_type_id' => (int) $validated['sister_type_id'],
            ]);

            Cache::forget(self::API_VESSELS_CACHE_KEY);
        } else {
            $validated = $request->validate([
                'sister_type_id' => ['required', 'exists:vessel_sister_types,id'],
                'vessel_id' => ['required', 'string', 'exists:vessels,vessel_id'],
            ]);

            $vessel = Vessel::findOrFail($validated['vessel_id']);
            $vessel->update([
                'sister_type_id' => (int) $validated['sister_type_id'],
            ]);
        }

        $vessel->load('sisterType');

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Kapal \"{$vessel->vessel_name}\" berhasil ditambahkan ke {$vessel->sisterType?->name}.",
                'vessel' => $vessel,
            ]);
        }

        return redirect()
            ->route('vessel-sisters.index')
            ->with('success', "Kapal \"{$vessel->vessel_name}\" berhasil ditambahkan ke {$vessel->sisterType?->name}.");
    }

    public function moveVessel(Request $request, Vessel $vessel)
    {
        $validated = $request->validate([
            'sister_type_id' => ['nullable', 'exists:vessel_sister_types,id'],
        ]);

        $targetTypeId = isset($validated['sister_type_id']) && $validated['sister_type_id'] !== ''
            ? (int) $validated['sister_type_id']
            : null;

        $vessel->update([
            'sister_type_id' => $targetTypeId,
        ]);

        $vessel->load('sisterType');
        $targetName = $vessel->sisterType?->name ?? 'Unassigned';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Kapal \"{$vessel->vessel_name}\" dipindahkan ke {$targetName}.",
                'vessel' => [
                    'vessel_id' => $vessel->vessel_id,
                    'vessel_name' => $vessel->vessel_name,
                    'sister_type_id' => $vessel->sister_type_id,
                    'sister_type_name' => $targetName,
                ],
            ]);
        }

        return redirect()
            ->route('vessel-sisters.index')
            ->with('success', "Kapal \"{$vessel->vessel_name}\" dipindahkan ke {$targetName}.");
    }

    public function unassignVessel(Request $request, Vessel $vessel)
    {
        $vesselName = $vessel->vessel_name;
        $vessel->update(['sister_type_id' => null]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Kapal \"{$vesselName}\" dilepas dari tipe sistership.",
                'vessel_id' => $vessel->vessel_id,
            ]);
        }

        return redirect()
            ->route('vessel-sisters.index')
            ->with('success', "Kapal \"{$vesselName}\" dilepas dari tipe sistership.");
    }
}
