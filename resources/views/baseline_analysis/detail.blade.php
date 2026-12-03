@extends('layouts.app')

@section('title', 'Baseline Analysis Detail')

@section('loader')
    <div id="loader" class="fixed inset-0 z-50 flex hidden flex-col items-center justify-center bg-white/90">
        <div class="h-16 w-16 animate-spin rounded-full border-4 border-gray-300 border-t-brand-600"></div>
        <p class="mt-4 font-semibold text-brand-600">Loading...</p>
    </div>
@endsection

@section('content')
<x-page-card
    id="baseline-analysis-detail-page"
    :data-detail-url-template="route('baseline-analysis.detail', ['vessel' => '__VESSEL__'])"
    :data-selected-vessel="$selectedVessel ?? ''"
    title="Baseline Analysis Detail"
    :subtitle="isset($selectedVessel) ? 'Kurva SFOC & estimasi konsumsi · Kapal ' . $selectedVessel : 'Kurva SFOC & estimasi konsumsi'">
    <x-slot:actions>
        <a href="{{ route('baseline-analysis.index') }}"
           class="rounded-md bg-gray-200 px-3.5 py-2 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-300">
            &larr; Back to List
        </a>
    </x-slot:actions>

    <x-flash-alerts :error="$error ?? null" class="mb-4" />

    @isset($vessels)
        <div class="space-y-6">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label for="vessel" class="mb-1.5 block text-xs font-medium text-gray-700">Pilih Vessel:</label>
                    <select id="vessel" name="vessel"
                            class="block w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-700 shadow-sm transition focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                        @foreach($vessels as $vessel)
                            <option value="{{ $vessel }}" @selected($vessel === $selectedVessel)>
                                {{ $vessel }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="density" class="mb-1.5 block text-xs font-medium text-gray-700">Masukkan Density (g/L):</label>
                    <input type="number" step="any" name="density" id="density"
                           value="{{ $density }}"
                           class="block w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-700 shadow-sm transition focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                </div>
            </div>

            <div>
                <h2 class="mb-4 text-base font-semibold text-gray-900">Grafik Kurva</h2>
                <div class="flex flex-wrap gap-6">
                    <div class="min-w-[300px] flex-1">
                        <h3 class="mb-2 text-sm font-semibold text-gray-700">Grafik BHP</h3>
                        <canvas id="grafikKurvaBHP" height="100"></canvas>
                    </div>
                    <div class="min-w-[300px] flex-1">
                        <h3 class="mb-2 text-sm font-semibold text-gray-700">Grafik kW</h3>
                        <canvas id="grafikKurvaKW" height="100"></canvas>
                    </div>
                </div>
            </div>

            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                <h3 class="text-sm font-bold text-gray-900">
                    Persamaan Kurva kW: <span class="text-brand-700">{{ $labelKurva_kw }}</span>
                </h3>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label for="power_kw" class="mb-1.5 block text-xs font-medium text-gray-700">Power (kW):</label>
                    <input type="number" step="any" name="power_kw" id="power_kw"
                           value="{{ $power_kw }}"
                           class="block w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-700 shadow-sm transition focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                </div>

                <div>
                    <label for="steam_time" class="mb-1.5 block text-xs font-medium text-gray-700">Steam Time (hr):</label>
                    <input type="number" step="any" name="steam_time" id="steam_time"
                           value="{{ $steam_time }}"
                           class="block w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-700 shadow-sm transition focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                    <span class="text-xs font-semibold uppercase tracking-wide text-gray-500">SFOC</span>
                    <p class="mt-1 text-xl font-bold tabular-nums text-brand-700">{{ $sfoc_kw }} <span class="text-xs font-normal text-gray-500">L/kW/hr</span></p>
                </div>
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                    <span class="text-xs font-semibold uppercase tracking-wide text-gray-500">Baseline Konsumsi</span>
                    <p class="mt-1 text-xl font-bold tabular-nums text-brand-700">{{ $konsumsi }} <span class="text-xs font-normal text-gray-500">L</span></p>
                </div>
            </div>
        </div>

        @php
            $toFloat = static fn (mixed $value): ?float => is_numeric($value) ? (float) $value : null;
            $chartConfig = [
                'bhp' => [
                    'label' => $labelKurva_bhp,
                    'data' => is_array($grafikData_bhp) ? $grafikData_bhp : [],
                    'xMin' => $toFloat($ori_x_min),
                    'xMax' => $toFloat($ori_x_max),
                    'yMin' => $toFloat($ori_y_min),
                    'yMax' => $toFloat($ori_y_max),
                ],
                'kw' => [
                    'label' => $labelKurva_kw,
                    'data' => is_array($grafikData_kw) ? $grafikData_kw : [],
                    'xMin' => $toFloat($convert_x_min),
                    'xMax' => $toFloat($convert_x_max),
                    'yMin' => $toFloat($convert_y_min),
                    'yMax' => $toFloat($convert_y_max),
                ],
            ];
        @endphp
        <script type="application/json" id="baseline-detail-config">@json($chartConfig)</script>
    @endisset
</x-page-card>
@endsection

@push('scripts')
    <script defer
            src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"
            integrity="sha384-vsrfeLOOY6KuIYKDlmVH5UiBmgIdB1oEf7p01YgWHuqmOHfZr374+odEv96n9tNC"
            crossorigin="anonymous"
            referrerpolicy="no-referrer"></script>
    <script defer src="{{ asset('js/baseline-analysis.js') }}?v={{ @filemtime(public_path('js/baseline-analysis.js')) }}"></script>
@endpush
