@props([
    'vessel',
    'vesselId',
    'vessels',
    'start',
    'end',
    'hsdSources' => null,
    'comparison' => null,
    'comparisonBundle' => null,
])

@php
    use App\Services\FuelRates;
    use App\Support\MaritimeViewHelper as MVH;

    $latest = $vessel['latest'] ?? [];
    $vesselEndDate = ($latest !== [] && $latest[0]->report_date >= \Carbon\Carbon::parse($start)->toDateString())
        ? $latest[0]->report_date
        : $end;
    $hsdVessel = MVH::isHsdOnly($vessel['headline']['rates']);
    $hsdFilterText = match (true) {
        $hsdSources === null => null,
        $hsdSources === [] => 'Tidak ada sumber HSD dipilih',
        default => implode(', ', array_map(
            static fn (string $source): string => ucfirst(FuelRates::HSD_SOURCES[$source] ?? $source),
            $hsdSources
        )),
    };
    $printedAt = now('Asia/Jakarta')->locale('id')->translatedFormat('j M Y, H:i') . ' WIB';
@endphp

<header data-print-header class="hidden print:block border-b-2 border-brand-600 pb-3 mb-4">
    <div class="flex items-start justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-red-100 bg-red-50 p-1.5">
                <img src="{{ asset('images/spil_logo.svg') }}" alt="Logo SPIL" width="28" height="28" class="h-7 w-7 object-contain">
            </div>
            <div class="min-w-0">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-700">SPIL Fleet Portal · Maritime Report Analysis</p>
                <div class="mt-0.5 flex flex-wrap items-center gap-2">
                    <h1 class="text-lg font-bold tracking-tight text-gray-900">{{ $vessels[$vesselId] ?? $vesselId }}</h1>
                    <span class="rounded border border-gray-300 bg-white px-2 py-0.5 font-mono text-xs font-semibold text-gray-700">{{ $vesselId }}</span>
                    <span class="rounded bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">{{ $vessel['fleet'] ? 'Fleet ' . $vessel['fleet'] : 'Tanpa fleet' }}</span>
                    @if($hsdVessel)
                        <span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Kapal HSD</span>
                    @endif
                </div>
            </div>
        </div>
        <div class="shrink-0 text-right text-xs text-gray-600">
            @if($comparisonBundle !== null)
                <p class="font-semibold text-gray-900">Komparasi Periode Lengkap (YoY · MoM · DoD)</p>
                <p class="mt-0.5 text-[11px] text-gray-600">
                    {{ $comparisonBundle['yoy']['title'] }} · {{ $comparisonBundle['mom']['title'] }} · {{ $comparisonBundle['dod']['title'] }}
                </p>
            @elseif($comparison !== null)
                <p class="font-semibold text-gray-900">Komparasi: {{ $comparison['title'] }}</p>
            @else
                <p class="font-semibold text-gray-900">Periode: {{ MVH::day($start) }} – {{ MVH::day($vesselEndDate) }}</p>
            @endif
            @if($hsdFilterText !== null)
                <p data-print-hsd-filter class="mt-0.5 text-[11px] text-gray-600">Filter HSD harian: {{ $hsdFilterText }}</p>
            @endif
            <p class="mt-0.5 text-[11px] text-gray-500">Dicetak <span data-print-timestamp>{{ $printedAt }}</span></p>
        </div>
    </div>
</header>
