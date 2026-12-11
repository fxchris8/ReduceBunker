@extends('layouts.app')

@section('title', 'Consumption Analysis')

@if(!$isDinamis)
    @section('loader')
        <div id="loader" class="fixed inset-0 z-50 flex hidden flex-col items-center justify-center bg-white/90">
            <div class="h-16 w-16 animate-spin rounded-full border-4 border-gray-300 border-t-brand-600"></div>
            <p class="mt-4 font-semibold text-brand-600">Loading Consumption Analysis...</p>
        </div>
    @endsection
@endif

@section('content')
@php
    $hasData = $isDinamis
        ? is_array($report16 ?? null)
        : (is_array($report14 ?? null) || is_array($report16 ?? null));
@endphp

<x-page-card
    id="consumption-page"
    :data-success-email="session('success_email', '')"
    title="Consumption Analysis"
    subtitle="Evaluasi konsumsi BBM harian At Port, At Sea, dan gabungan">
    <x-flash-alerts :error="$error ?? null" class="mb-4" />

    <form method="GET" action="{{ route('consumption.index') }}" class="mb-6 flex flex-wrap items-end gap-3">
        <div>
            <label for="report_date" class="mb-1 block text-xs font-medium text-gray-700">
                Tanggal Laporan
            </label>
            <input type="date" id="report_date" name="report_date"
                   value="{{ request('report_date', session('consumption_report_date')) }}"
                   class="w-64 rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
        </div>

        <div>
            <label for="density" class="mb-1 block text-xs font-medium text-gray-700">
                Masukkan Density (g/L)
            </label>
            <input type="number" step="any" name="density" id="density"
                   value="{{ request('density', session('consumption_density', 950)) }}"
                   class="w-64 rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
        </div>

        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-brand-700">
            Tampilkan
        </button>
    </form>

    @if($hasData)
        <form action="{{ route('send.email') }}" method="POST">
            @csrf

            @if(!$isDinamis && !empty($report14))
                <x-consumption.port-table :headers="$headers_port" :rows="$report14" />
            @endif

            @if(!empty($report16 ?? null))
                <x-consumption.sea-table :rows="$report16" />
            @else
                <p class="mt-4 py-4 text-center text-sm text-gray-500">Tidak ada data untuk At Sea.</p>
            @endif

            @if(!$isDinamis && !empty($port_sea_data ?? null))
                <x-consumption.combined-table
                    :headers="$port_sea_header"
                    :rows="$port_sea_data"
                    :port-rows="$report14 ?? []"
                    :sea-rows="$report16 ?? []" />
            @endif

            <div class="mt-6 flex justify-end">
                <button type="submit" class="rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-emerald-700">
                    Send Email
                </button>
            </div>
        </form>
    @else
        <p class="px-4 py-4 text-sm text-gray-500">Tidak ada data tersedia.</p>
    @endif
</x-page-card>

@if(!$isDinamis)
    <x-consumption.detail-modal />
    <x-consumption.info-modal />
@endif
@endsection

@if(!$isDinamis || session('success_email'))
    @push('scripts')
        <script defer src="{{ asset('js/consumption.js') }}?v={{ @filemtime(public_path('js/consumption.js')) }}"></script>
    @endpush
@endif
