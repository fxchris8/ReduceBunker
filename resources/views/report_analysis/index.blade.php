@extends('layouts.app')

@section('title', 'Analisis Laporan Maritim')

@section('content')
@php
    use App\Support\MaritimeViewHelper as MVH;
    use Illuminate\Support\Str;

    $period = ['start_date' => $start, 'end_date' => $end];
    $activeVesselTab = $vesselTab ?? 'analisis';
    $isKomparasiTab = $vessel !== null && $activeVesselTab === 'komparasi';
    $printFilename = $vessel === null
        ? null
        : ($isKomparasiTab && $comparison !== null
            ? 'Maritime-Report-Komparasi-' . $vesselId . '-' . Str::slug($vessels[$vesselId] ?? $vesselId) . '-yoy-mom-dod-' . today('Asia/Jakarta')->toDateString()
            : 'Maritime-Report-Analysis-' . $vesselId . '-' . Str::slug($vessels[$vesselId] ?? $vesselId) . '-' . $start . '_' . $end);
    $printEndDate = $vessel === null
        ? $end
        : (($vessel['latest'] ?? []) !== [] && $vessel['latest'][0]->report_date >= \Carbon\Carbon::parse($start)->toDateString()
            ? $vessel['latest'][0]->report_date
            : $end);
    $printFooterLabel = $vessel === null
        ? null
        : ($isKomparasiTab && $comparison !== null
            ? ($vessels[$vesselId] ?? $vesselId) . ' (' . $vesselId . ') · Komparasi Periode (YoY · MoM · DoD)'
            : ($vessels[$vesselId] ?? $vesselId) . ' (' . $vesselId . ') · ' . MVH::day($start) . ' – ' . MVH::day($printEndDate));
    $vesselTabQuery = array_filter([
        'vessel_id' => $vesselId,
        'start_date' => $start,
        'end_date' => $end,
        'fleet' => $fleetFilter,
        'hsd' => $hsdParam,
    ], static fn ($value): bool => $value !== null && $value !== '');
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

        @unless($isKomparasiTab)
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
        @endunless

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
            :hsd-sources="$hsdSources"
            :comparison="$isKomparasiTab ? $comparison : null"
            :comparison-bundle="$isKomparasiTab ? ($comparisonBundle ?? null) : null" />

        @if($isKomparasiTab)
            <section aria-labelledby="vessel-title" class="rounded-lg border border-gray-200 bg-gray-50/70 px-5 py-3.5 print:hidden" data-vessel-compact-header>
                <nav aria-label="Jejak halaman" class="flex items-center gap-1.5 text-xs text-gray-500">
                    <a class="font-semibold text-brand-700 hover:underline" href="{{ route('report.analysis', $period + array_filter(['fleet' => $fleetFilter])) }}">Semua kapal</a>
                    <span aria-hidden="true">/</span>
                    <span class="font-medium text-gray-700">{{ $vessel['fleet'] ? 'Fleet ' . $vessel['fleet'] : 'Tanpa fleet' }}</span>
                </nav>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1.5">
                    <h2 id="vessel-title" class="text-xl font-bold tracking-tight text-gray-900">{{ $vessels[$vesselId] ?? $vesselId }}</h2>
                    <span class="rounded-md border border-gray-300 bg-white px-2 py-0.5 font-mono text-xs font-semibold text-gray-700">{{ $vesselId }}</span>
                    @if(MVH::isHsdOnly($vessel['headline']['rates']))
                        <span class="rounded-md bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Kapal HSD</span>
                    @endif
                </div>
            </section>
        @else
            <x-report-analysis.vessel-summary
                :vessel="$vessel"
                :vessel-id="$vesselId"
                :vessels="$vessels"
                :evidence="$evidence"
                :start="$start"
                :end="$end"
                :period="$period"
                :fleet-filter="$fleetFilter" />
        @endif

        <nav aria-label="Tampilan detail kapal"
             data-vessel-subtabs
             class="flex flex-wrap items-center gap-2 border-b border-gray-200 pb-3 print:hidden">
            <a href="{{ route('report.analysis', $vesselTabQuery) }}"
               data-vessel-tab="analisis"
               @if(! $isKomparasiTab) aria-current="page" @endif
               class="inline-flex min-h-[38px] items-center gap-2 rounded-lg border px-4 py-2 text-xs font-semibold transition-colors {{ ! $isKomparasiTab ? 'border-brand-600 bg-brand-600 text-white shadow-sm' : 'border-gray-300 bg-white text-gray-700 hover:border-brand-500 hover:text-brand-700' }}">
                <i class="fas fa-chart-line text-[11px]" aria-hidden="true"></i>
                <span>Analisis Performa</span>
            </a>
            <a href="{{ route('report.analysis', $vesselTabQuery + ['tab' => 'komparasi']) }}"
               data-vessel-tab="komparasi"
               @if($isKomparasiTab) aria-current="page" @endif
               class="inline-flex min-h-[38px] items-center gap-2 rounded-lg border px-4 py-2 text-xs font-semibold transition-colors {{ $isKomparasiTab ? 'border-brand-600 bg-brand-600 text-white shadow-sm' : 'border-gray-300 bg-white text-gray-700 hover:border-brand-500 hover:text-brand-700' }}">
                <i class="fas fa-code-compare text-[11px]" aria-hidden="true"></i>
                <span>Komparasi Periode</span>
                <span class="rounded px-1.5 py-0.5 text-[10px] font-medium {{ $isKomparasiTab ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-600' }}">YoY · MoM · DoD</span>
            </a>
        </nav>

        @if($isKomparasiTab && $comparison !== null)
            @php
                $renderComparisons = $comparisonBundle ?? [$comparison['mode'] => $comparison];
                $sectionNumbers = ['yoy' => 1, 'mom' => 2, 'dod' => 3];
            @endphp
            @foreach(['yoy', 'mom', 'dod'] as $bundleMode)
                @continue(! isset($renderComparisons[$bundleMode]))
                <x-report-analysis.vessel-period-comparison
                    :comparison="$renderComparisons[$bundleMode]"
                    :vessel-id="$vesselId"
                    :start="$start"
                    :end="$end"
                    :fleet-filter="$fleetFilter"
                    :hsd-param="$hsdParam"
                    :sim="$sim"
                    :print-only="$bundleMode !== $comparison['mode']"
                    :section-number="$sectionNumbers[$bundleMode]" />
            @endforeach
        @else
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

            <x-report-analysis.vessel-peer-comparison
                :vessel="$vessel"
                :vessel-id="$vesselId"
                :period="$period"
                :fleet-filter="$fleetFilter" />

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
                :fleet-filter="$fleetFilter"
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
    @endif
</x-page-card>

<x-report-analysis.guide-modal />
@endsection

@push('scripts')
    <script defer src="{{ asset('js/report-analysis.js') }}?v={{ @filemtime(public_path('js/report-analysis.js')) }}"></script>
@endpush
