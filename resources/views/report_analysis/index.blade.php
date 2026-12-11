@extends('layouts.app')

@section('title', 'Analisis Laporan Maritim')

@section('content')
@php
    use App\Support\MaritimeViewHelper as MVH;
    use Illuminate\Support\Str;

    $period = ['start_date' => $start, 'end_date' => $end];
    $printFilename = $vessel === null
        ? null
        : 'Maritime-Report-Analysis-' . $vesselId . '-' . Str::slug($vessels[$vesselId] ?? $vesselId) . '-' . $start . '_' . $end;
    $printEndDate = $vessel === null
        ? $end
        : (($vessel['latest'] ?? []) !== [] && $vessel['latest'][0]->report_date >= \Carbon\Carbon::parse($start)->toDateString()
            ? $vessel['latest'][0]->report_date
            : $end);
    $printFooterLabel = $vessel === null
        ? null
        : ($vessels[$vesselId] ?? $vesselId) . ' (' . $vesselId . ') · ' . MVH::day($start) . ' – ' . MVH::day($printEndDate);
@endphp

<x-page-card
    id="maritime-analysis"
    :data-maritime-base="route('report.analysis')"
    :data-print-vessel="$vessel !== null ? '1' : null"
    :data-print-filename="$printFilename"
    :data-print-footer-label="$printFooterLabel"
    title="Maritime Report Analysis"
    :subtitle="'Pemantauan konsumsi BBM & performa pelayaran armada · ' . MVH::day($start) . ' – ' . MVH::day($end)"
    body-class="p-6 space-y-6">
    <x-slot:actions>
        @if($vessel !== null)
            <button type="button"
                    data-print-report
                    class="inline-flex items-center gap-1.5 rounded-md bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition-colors hover:bg-brand-700 disabled:cursor-wait disabled:opacity-70">
                <i class="fas fa-file-pdf" aria-hidden="true"></i>
                <span data-print-report-label>Generate PDF</span>
            </button>
        @endif
        <button type="button" command="show-modal" commandfor="analysisGuideModal"
                class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-50 hover:text-brand-700">
            <i class="fas fa-circle-info text-brand-600" aria-hidden="true"></i>
            <span>Panduan</span>
        </button>
    </x-slot:actions>

    <div class="print:hidden space-y-6">
        <x-flash-alerts
            :success-action-url="!session('sync_run_id') ? route('fuel-baseline.index') : null"
            :success-action-label="!session('sync_run_id') ? 'Lihat di Baseline Management →' : null" />

        <x-report-analysis.nav />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <x-report-analysis.period-presets
                route="report.analysis"
                :start="$start"
                :end="$end"
                :keep="['vessel_id' => $vesselId, 'fleet' => $fleetFilter]" />
            <form method="GET" action="{{ route('report.analysis') }}" class="flex flex-wrap items-end gap-2" aria-label="Periode">
                @if($vesselId)<input type="hidden" name="vessel_id" value="{{ $vesselId }}">@endif
                @if($fleetFilter)<input type="hidden" name="fleet" value="{{ $fleetFilter }}">@endif
                @if($hsdParam)<input type="hidden" name="hsd" value="{{ $hsdParam }}">@endif
                <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">Dari tanggal
                    <input type="date" name="start_date" value="{{ $start }}" max="{{ today()->toDateString() }}" required class="h-9 rounded-md border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                </label>
                <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">Sampai tanggal
                    <input type="date" name="end_date" value="{{ $end }}" max="{{ today()->toDateString() }}" required class="h-9 rounded-md border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                </label>
                <button type="submit" class="h-9 rounded-md bg-brand-600 px-4 text-sm font-medium text-white transition-colors hover:bg-brand-700">Tampilkan</button>
            </form>
        </div>

        <x-report-analysis.sync-warning :sync-notice="$syncNotice" :sync-run="$syncRun" />
    </div>

    @if($vessel === null)
        <x-report-analysis.fleet-overview
            :fleet="$fleet"
            :fleet-codes="$fleetCodes"
            :fleet-filter="$fleetFilter"
            :period="$period" />
    @else
        <x-report-analysis.print-header
            :vessel="$vessel"
            :vessel-id="$vesselId"
            :vessels="$vessels"
            :start="$start"
            :end="$end"
            :hsd-sources="$hsdSources" />

        <x-report-analysis.vessel-summary
            :vessel="$vessel"
            :vessel-id="$vesselId"
            :vessels="$vessels"
            :evidence="$evidence"
            :start="$start"
            :end="$end"
            :period="$period"
            :fleet-filter="$fleetFilter" />

        @if($aiEnabled ?? false)
            <x-report-analysis.vessel-ai-summary
                :vessel-id="$vesselId"
                :start="$start"
                :end="$end"
                :hsd-param="$hsdParam"
                :ai-state="$aiState" />
        @endif

        <x-report-analysis.vessel-consumption-charts
            :vessel="$vessel"
            :vessel-id="$vesselId"
            :evidence="$evidence"
            :start="$start"
            :end="$end"
            :fleet-filter="$fleetFilter"
            :hsd-sources="$hsdSources"
            :sim="$sim" />

        <x-report-analysis.vessel-ae-reefer
            :evidence="$evidence"
            :start="$start"
            :end="$end" />

        <x-report-analysis.vessel-speed-slip
            :vessel="$vessel"
            :evidence="$evidence"
            :start="$start"
            :end="$end"
            :sim-normal="$simNormal" />

        <x-report-analysis.vessel-engine-performance
            :evidence="$evidence"
            :start="$start"
            :end="$end" />

        <x-report-analysis.vessel-speed-sim
            :vessel="$vessel"
            :vessel-id="$vesselId"
            :start="$start"
            :end="$end"
            :period="$period"
            :fleet-filter="$fleetFilter"
            :hsd-param="$hsdParam"
            :simulation="$simulation"
            :sim-normal="$simNormal"
            :sim-route="$simRoute"
            :sim-routes="$simRoutes"
            :sim="$sim" />

        <x-report-analysis.vessel-routes
            :vessel="$vessel"
            :vessel-id="$vesselId"
            :evidence="$evidence"
            :start="$start"
            :end="$end"
            :period="$period"
            :hsd-sources="$hsdSources" />

        @can('admin-access')
            <x-report-analysis.apply-baseline-modal
                :vessel-id="$vesselId"
                :vessels="$vessels"
                :start="$start"
                :end="$end"
                :current-baseline="$currentBaseline"
                :recommended-baseline="$recommendedBaseline" />
        @endcan
    @endif
</x-page-card>

<x-report-analysis.guide-modal />
@endsection

@push('scripts')
    <script defer src="{{ asset('js/report-analysis.js') }}?v={{ @filemtime(public_path('js/report-analysis.js')) }}"></script>
@endpush
