@extends('layouts.app')

@section('title', 'Edit Baseline')

@section('content')
<x-page-card title="Edit Baseline" :subtitle="$fuelBaselines->vessel->vessel_id . ' · ' . $fuelBaselines->vessel->vessel_name">
    <x-slot:actions>
        <a href="{{ route('fuel-baseline.index') }}"
           class="text-xs font-medium text-gray-600 transition-colors hover:text-brand-700 hover:underline">
            &larr; Back
        </a>
    </x-slot:actions>

    <x-flash-alerts />

    <form method="POST" action="{{ route('fuel-baseline.update', $fuelBaselines->vessel_id) }}">
        @csrf
        @method('PUT')

        <div class="mb-4 grid grid-cols-2 gap-4">
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">Vessel Code</label>
                <input type="text"
                       value="{{ $fuelBaselines->vessel->vessel_id }}"
                       disabled
                       class="w-full cursor-not-allowed rounded-md border border-gray-200 bg-gray-100 px-4 py-2 text-sm text-gray-500">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">Vessel Name</label>
                <input type="text"
                       value="{{ $fuelBaselines->vessel->vessel_name }}"
                       disabled
                       class="w-full cursor-not-allowed rounded-md border border-gray-200 bg-gray-100 px-4 py-2 text-sm text-gray-500">
            </div>
        </div>

        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Fuel Type</p>
        <div class="mb-4 grid grid-cols-2 gap-4">
            <div x-data="{ meType: @js(in_array(old('me_fuel_type', $fuelBaselines->me_fuel_type ?? 'MFO'), ['MFO', 'HSD']) ? old('me_fuel_type', $fuelBaselines->me_fuel_type ?? 'MFO') : 'Other') }">
                <label class="mb-1 block text-sm font-medium text-gray-700">ME Fuel Type</label>
                <select name="me_fuel_type" x-model="meType" class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                    <option value="MFO">MFO</option>
                    <option value="HSD">HSD</option>
                    <option value="Other">Other</option>
                </select>
                <div x-show="meType === 'Other'" class="mt-2">
                    <input type="text" name="me_fuel_type_other"
                           value="{{ !in_array(old('me_fuel_type', $fuelBaselines->me_fuel_type ?? ''), ['MFO', 'HSD']) ? old('me_fuel_type_other', $fuelBaselines->me_fuel_type ?? '') : '' }}"
                           class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                           placeholder="Enter other fuel type">
                </div>
            </div>
            <div x-data="{ aeType: @js(in_array(old('ae_fuel_type', $fuelBaselines->ae_fuel_type ?? 'HSD'), ['MFO', 'HSD']) ? old('ae_fuel_type', $fuelBaselines->ae_fuel_type ?? 'HSD') : 'Other') }">
                <label class="mb-1 block text-sm font-medium text-gray-700">AE Fuel Type</label>
                <select name="ae_fuel_type" x-model="aeType" class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                    <option value="MFO">MFO</option>
                    <option value="HSD">HSD</option>
                    <option value="Other">Other</option>
                </select>
                <div x-show="aeType === 'Other'" class="mt-2">
                    <input type="text" name="ae_fuel_type_other"
                           value="{{ !in_array(old('ae_fuel_type', $fuelBaselines->ae_fuel_type ?? ''), ['MFO', 'HSD']) ? old('ae_fuel_type_other', $fuelBaselines->ae_fuel_type ?? '') : '' }}"
                           class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                           placeholder="Enter other fuel type">
                </div>
            </div>
        </div>

        {{-- Static Baseline --}}
        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Static Baseline</p>
        <div class="mb-4 grid grid-cols-2 gap-4 md:grid-cols-4">
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">ME (L/Hours)</label>
                <input type="number" step="1" name="static_bl_me" value="{{ old('static_bl_me', $fuelBaselines->static_bl_me) }}"
                       class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">AE (L/Hours)</label>
                <input type="number" step="1" name="static_bl_ae" value="{{ old('static_bl_ae', $fuelBaselines->static_bl_ae) }}"
                       class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">AE 1 Reefer</label>
                <input type="number" step="1" name="bl_ae_1_reffer" value="{{ old('bl_ae_1_reffer', $fuelBaselines->bl_ae_1_reffer) }}"
                       class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">AE 2 Reefer (Parallel)</label>
                <input type="number" step="1" name="ae_parallel_2" value="{{ old('ae_parallel_2', $fuelBaselines->ae_parallel_2) }}"
                       class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">BL L/Nm</label>
                <input type="number" step="1" name="bl_l_nm" value="{{ old('bl_l_nm', $fuelBaselines->bl_l_nm ?? '') }}"
                       class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">SS Multiplier ME</label>
                <input type="number" step="1" name="ss_multiplier_me" value="{{ old('ss_multiplier_me', $fuelBaselines->ss_multiplier_me) }}"
                       class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">SS Multiplier AE</label>
                <input type="number" step="1" name="ss_multiplier_ae" value="{{ old('ss_multiplier_ae', $fuelBaselines->ss_multiplier_ae) }}"
                       class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
        </div>

        {{-- Dynamic Baseline --}}
        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Dynamic Baseline</p>
        <div class="mb-4 grid grid-cols-2 gap-4 md:grid-cols-4">
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">ME (L/Hours)</label>
                <input type="number" step="1" name="dynamic_bl_me" value="{{ old('dynamic_bl_me', $fuelBaselines->dynamic_bl_me) }}"
                       class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">SS Multiplier ME</label>
                <input type="number" step="1" name="ss_multiplier_me_dynamic" value="{{ old('ss_multiplier_me_dynamic', $fuelBaselines->ss_multiplier_me_dynamic) }}"
                       class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
        </div>

        {{-- Other --}}
        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Other</p>
        <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-4">
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">Density</label>
                <input type="number" step="1" name="density" value="{{ old('density', $fuelBaselines->density) }}"
                       class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">Speed (Knot)</label>
                <input type="number" step="1" name="speed" value="{{ old('speed', $fuelBaselines->speed) }}"
                       class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
        </div>

        <button type="submit"
                class="rounded-md bg-brand-600 px-6 py-2 text-sm font-semibold text-white transition-colors hover:bg-brand-700">
            Save
        </button>
    </form>
</x-page-card>
@endsection
