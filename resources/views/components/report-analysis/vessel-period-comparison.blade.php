@props([
    'comparison',
    'vesselId',
    'start',
    'end',
    'fleetFilter' => null,
    'hsdParam' => null,
    'sim' => [],
    'printOnly' => false,
    'sectionNumber' => null,
])

@php
    use App\Services\ChartScale;
    use App\Support\MaritimeViewHelper as MVH;
    use Carbon\Carbon;

    $mode = $comparison['mode'];
    $curr = $comparison['current_period'];
    $prev = $comparison['previous_period'];
    $metrics = $comparison['metrics'];
    $series = $comparison['series'];
    $selected = $comparison['selected'];
    $availability = $comparison['availability'];
    $periodContext = $comparison['period_context'] ?? null;
    $dayContext = $comparison['day_context'];
    $fallback = $comparison['fallback'];

    $baseQuery = array_filter([
        'vessel_id' => $vesselId,
        'start_date' => $start,
        'end_date' => $end,
        'fleet' => $fleetFilter,
        'hsd' => $hsdParam,
        'sim_speed' => $sim['sim_speed'] ?? null,
        'sim_route' => $sim['sim_route'] ?? null,
        'tab' => 'komparasi',
    ], static fn ($value): bool => $value !== null && $value !== '');

    $cmpLink = static fn (array $extra): string => route('report.analysis', $baseQuery + array_filter($extra, static fn ($v): bool => $v !== null && $v !== ''));

    $modeLabels = [
        'yoy' => '1 Tahun (YoY)',
        'mom' => 'Bulan (MoM)',
        'dod' => 'Hari (DoD)',
    ];

    $defaultMetric = array_key_first(array_filter($metrics, static fn (array $m): bool => $m['has_series'] || $m['current'] !== null || $m['previous'] !== null))
        ?? array_key_first($metrics)
        ?? 'me_nm';

    $formatDelta = static function (array $metric): ?array {
        if ($metric['diff'] === null) {
            return null;
        }
        $toneClass = match ($metric['tone']) {
            'worse' => 'border-amber-200 bg-amber-50 text-amber-800',
            'better' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
            default => 'border-gray-200 bg-gray-100 text-gray-700',
        };
        if ($metric['direction'] === 'flat') {
            return ['text' => '≈ stabil', 'class' => $toneClass];
        }
        $arrow = $metric['direction'] === 'up' ? '▲' : '▼';
        $sign = $metric['diff'] > 0 ? '+' : '−';
        if ($metric['delta_mode'] === 'pt') {
            $num = MVH::fmt(abs($metric['diff']), 1) . ' pt';
        } elseif ($metric['pct'] !== null) {
            $num = MVH::fmt(abs($metric['pct']), 1) . '%';
        } else {
            $num = MVH::fmt(abs($metric['diff']), $metric['decimals']) . ' ' . $metric['unit'];
        }

        return ['text' => $arrow . ' ' . $sign . $num, 'class' => $toneClass];
    };

    $monthLabel = static fn (string $ym): string => Carbon::createFromFormat('!Y-m', $ym, 'Asia/Jakarta')->locale('id')->translatedFormat('M Y');
@endphp

<section @unless($printOnly) id="komparasi" aria-labelledby="komparasi-title" data-period-comparison data-cmp-mode="{{ $mode }}" @else data-cmp-print-only="{{ $mode }}" @endunless
         data-cmp-print-section="{{ $mode }}"
         class="{{ $printOnly ? 'hidden print:block ' : '' }}rounded-lg border border-gray-200 bg-white">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
        @unless($printOnly)
            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 print:hidden">
                <h2 id="komparasi-title" class="text-sm font-semibold text-gray-900">Komparasi Periode</h2>
                <span class="rounded-md border border-gray-200 bg-white px-2 py-0.5 text-xs font-medium text-gray-700" data-cmp-active-label>
                    {{ $modeLabels[$mode] }} · {{ $comparison['title'] }}
                </span>
            </div>
        @endunless

        <div class="hidden print:flex items-center gap-2 min-w-0">
            @if($sectionNumber !== null)
                <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded bg-brand-600 text-[11px] font-bold text-white">{{ $sectionNumber }}</span>
            @endif
            <h2 class="text-xs font-bold tracking-tight text-gray-900">Komparasi {{ $modeLabels[$mode] }} · {{ $comparison['title'] }}</h2>
        </div>

        <div data-cmp-print-summary class="hidden print:flex flex-wrap items-center gap-2 text-[11px] text-gray-700">
            <span><strong class="font-semibold text-gray-900">{{ $curr['label'] }}:</strong> {{ MVH::fmt($curr['sea_days'], 0) }} hari · {{ MVH::fmt($curr['distance_nm'], 0) }} NM</span>
            <span class="text-gray-300">|</span>
            <span><strong class="font-semibold text-gray-700">{{ $prev['label'] }}:</strong> {{ MVH::fmt($prev['sea_days'], 0) }} hari · {{ MVH::fmt($prev['distance_nm'], 0) }} NM</span>
        </div>

        @unless($printOnly)
            <div class="flex flex-wrap items-center gap-2 print:hidden">
                <div role="group" aria-label="Pilih mode komparasi periode" class="inline-flex gap-0.5 rounded-md border border-gray-200 bg-gray-100 p-0.5">
                    @foreach($modeLabels as $modeKey => $modeLabel)
                        <a href="{{ $cmpLink(['cmp_mode' => $modeKey]) }}"
                           data-cmp-mode-link="{{ $modeKey }}"
                           aria-current="{{ $mode === $modeKey ? 'true' : 'false' }}"
                           class="inline-flex min-h-[30px] items-center rounded px-2.5 text-xs font-semibold transition-colors {{ $mode === $modeKey ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
                            {{ $modeLabel }}
                        </a>
                    @endforeach
                </div>

                <details class="relative print:hidden" data-calc="comparison">
                    <summary class="{{ MVH::INFO_BTN_SUMMARY_CLASS }}" title="Info perhitungan komparasi periode">
                        {{ MVH::infoIcon() }}<span class="sr-only">Info perhitungan komparasi periode</span>
                    </summary>
                    <ul class="{{ MVH::POPOVER_PANEL_CLASS }} list-disc space-y-1.5 pl-6">
                        <li><strong>Independen dari filter periode utama:</strong> Komparasi ini membandingkan kapal terhadap dirinya sendiri tanpa terikat rentang 6 bulan di atas halaman.</li>
                        <li><strong>1 Tahun (YoY):</strong> Grafik menampilkan 12 bulan (Jan–Des). Bila membandingkan tahun berjalan, kartu KPI memakai periode YTD setara agar perbandingan adil.</li>
                        <li><strong>Bulan (MoM):</strong> Membandingkan bulan terpilih terhadap bulan sebelumnya per tanggal (1–31).</li>
                        <li><strong>Hari (DoD):</strong> Membandingkan laporan At Sea hari terpilih terhadap hari sebelumnya (atau 2 hari At Sea terakhir bila kapal sedang di pelabuhan).</li>
                        <li><strong>Warna selisih:</strong> Untuk BBM, Propeller Slip, dan Exhaust Temp Max, kenaikan ≥ 2% (≥ 1 pt untuk slip) ditandai amber dan penurunan ditandai hijau; Kecepatan, Scavenge Air Press, dan T/C RPM bersifat netral/kontekstual.</li>
                    </ul>
                </details>
            </div>
        @endunless
    </div>

    <div class="p-5 space-y-4">
        @unless($printOnly)
            {{-- Selector periode & ringkasan cakupan --}}
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50/70 px-4 py-3 print:hidden">
                <form method="GET" action="{{ route('report.analysis') }}" class="flex flex-wrap items-center gap-2 text-xs" aria-label="Pilih periode komparasi">
                    @foreach($baseQuery as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <input type="hidden" name="cmp_mode" value="{{ $mode }}">

                    @if($mode === 'yoy')
                        <label for="cmp-year" class="font-semibold text-gray-700">Bandingkan tahun:</label>
                        <select id="cmp-year" name="cmp_year" data-autosubmit
                                class="h-8 rounded-md border border-gray-300 bg-white px-2.5 text-xs font-medium text-gray-800 focus:border-brand-600 focus:outline-none">
                            @foreach($availability['years'] as $y)
                                <option value="{{ $y }}" @selected($selected['cmp_year'] === $y)>{{ $y }} vs {{ $y - 1 }}</option>
                            @endforeach
                        </select>
                    @elseif($mode === 'mom')
                        <label for="cmp-month" class="font-semibold text-gray-700">Bandingkan bulan:</label>
                        <select id="cmp-month" name="cmp_month" data-autosubmit
                                class="h-8 rounded-md border border-gray-300 bg-white px-2.5 text-xs font-medium text-gray-800 focus:border-brand-600 focus:outline-none">
                            @foreach($availability['months'] as $ym)
                                @php
                                    $prevYm = Carbon::createFromFormat('!Y-m', $ym, 'Asia/Jakarta')->subMonthNoOverflow()->format('Y-m');
                                @endphp
                                <option value="{{ $ym }}" @selected($selected['cmp_month'] === $ym)>{{ $monthLabel($ym) }} vs {{ $monthLabel($prevYm) }}</option>
                            @endforeach
                        </select>
                    @else
                        <label for="cmp-date" class="font-semibold text-gray-700">Tanggal:</label>
                        <input id="cmp-date" type="date" name="cmp_date" value="{{ $selected['cmp_date'] }}" max="{{ today('Asia/Jakarta')->toDateString() }}" required
                               class="h-8 rounded-md border border-gray-300 bg-white px-2.5 text-xs text-gray-800 focus:border-brand-600 focus:outline-none">
                        <button type="submit" class="h-8 rounded-md bg-brand-600 px-3 text-xs font-semibold text-white hover:bg-brand-700 transition-colors">Bandingkan</button>
                        @if($availability['last_two_sea_days'] !== null)
                            @php [$lastSea1, $lastSea2] = $availability['last_two_sea_days']; @endphp
                            <a href="{{ $cmpLink(['cmp_mode' => 'dod', 'cmp_date' => $lastSea1, 'cmp_prev_date' => $lastSea2]) }}"
                               data-cmp-last-two
                               class="inline-flex h-8 items-center rounded-md border border-gray-300 bg-white px-2.5 text-xs font-medium text-gray-700 hover:border-brand-500 hover:text-brand-700 transition-colors">
                                2 hari At Sea terakhir
                            </a>
                        @endif
                    @endif
                </form>

                <div class="flex flex-wrap items-center gap-3 text-xs text-gray-600">
                    <span class="inline-flex items-center gap-1.5">
                        <span aria-hidden="true" class="h-2.5 w-2.5 rounded-full bg-brand-600"></span>
                        <strong class="font-semibold text-gray-900">{{ $curr['label'] }}:</strong>
                        <span class="tabular-nums">{{ MVH::fmt($curr['sea_days'], 0) }} hari · {{ MVH::fmt($curr['distance_nm'], 0) }} NM</span>
                    </span>
                    <span class="text-gray-300">|</span>
                    <span class="inline-flex items-center gap-1.5">
                        <span aria-hidden="true" class="h-2.5 w-2.5 rounded-full bg-slate-400"></span>
                        <strong class="font-semibold text-gray-700">{{ $prev['label'] }}:</strong>
                        <span class="tabular-nums">{{ MVH::fmt($prev['sea_days'], 0) }} hari · {{ MVH::fmt($prev['distance_nm'], 0) }} NM</span>
                    </span>
                </div>
            </div>
        @endunless

        <p class="text-xs text-gray-600" data-cmp-scope-note>{{ $comparison['scope_note'] }}</p>

        @if(! $printOnly && $fallback !== null)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50/70 px-4 py-2.5 text-xs text-amber-900 print:hidden" data-cmp-fallback-banner>
                <span>Sebagian data At Sea belum tersedia pada tanggal terpilih.</span>
                <a href="{{ $cmpLink($fallback['params']) }}"
                   data-cmp-fallback
                   class="inline-flex min-h-[28px] items-center gap-1.5 rounded-md border border-amber-300 bg-white px-3 py-1 text-xs font-semibold text-amber-900 hover:bg-amber-100 transition-colors">
                    <span>{{ $fallback['label'] }}</span>
                    <span aria-hidden="true">&rarr;</span>
                </a>
            </div>
        @endif

        {{-- Grid Kartu KPI Delta (BBM + Operasional + Engine Performance) --}}
        <div data-cmp-kpi-grid class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach($metrics as $key => $metric)
                @php
                    $delta = $formatDelta($metric);
                    $isInteractive = ! $printOnly && $mode !== 'dod';
                @endphp
                @if($isInteractive)
                    <button type="button"
                            data-cmp-metric="{{ $key }}"
                            aria-pressed="{{ $key === $defaultMetric ? 'true' : 'false' }}"
                            class="flex flex-col gap-1.5 rounded-lg border border-gray-200 bg-slate-50/70 px-3.5 py-3 text-left transition-colors hover:border-slate-400">
                @else
                    <div data-cmp-metric-card="{{ $key }}"
                         class="flex flex-col gap-1.5 rounded-lg border border-gray-200 bg-slate-50/70 px-3.5 py-3 text-left">
                @endif
                    <div class="flex items-center justify-between gap-2">
                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-700 min-w-0">
                            <span aria-hidden="true" class="h-2 w-2 shrink-0 rounded-full" style="background: {{ $metric['color'] }}"></span>
                            <span class="truncate">{{ $metric['label'] }}</span>
                        </span>
                        <span class="shrink-0 rounded bg-white px-1.5 py-0.5 text-[10px] font-medium text-gray-500 border border-gray-200">{{ $metric['group'] === 'bbm' ? 'BBM' : ($metric['group'] === 'operasional' ? 'Ops' : 'Engine') }}</span>
                    </div>

                    <div class="flex items-baseline justify-between gap-2">
                        <div class="flex items-baseline gap-1 min-w-0">
                            <span class="text-xl font-bold leading-7 tabular-nums text-gray-900" data-cmp-current="{{ $key }}">
                                {{ $metric['current'] === null ? '—' : MVH::fmt($metric['current'], $metric['decimals']) }}
                            </span>
                            @if($metric['current'] !== null)
                                <span class="text-[11px] font-medium text-gray-500">{{ $metric['unit'] }}</span>
                            @endif
                        </div>
                        @if($delta !== null)
                            <span data-cmp-delta="{{ $key }}" class="inline-flex shrink-0 items-center rounded border px-1.5 py-0.5 text-[11px] font-semibold tabular-nums {{ $delta['class'] }}">
                                {{ $delta['text'] }}
                            </span>
                        @else
                            <span class="text-[11px] text-gray-400">—</span>
                        @endif
                    </div>

                    <div class="flex items-center justify-between gap-2 text-[11px] text-gray-500 tabular-nums">
                        <span>vs {{ $prev['short_label'] }}: <strong class="font-semibold text-gray-700" data-cmp-previous="{{ $key }}">{{ $metric['previous'] === null ? '—' : MVH::fmt($metric['previous'], $metric['decimals']) . ' ' . $metric['unit'] }}</strong></span>
                        <span>{{ $metric['current_reports'] }}/{{ $metric['previous_reports'] }} lap</span>
                    </div>
                @if($isInteractive)
                    </button>
                @else
                    </div>
                @endif
            @endforeach
        </div>

        {{-- Visualisasi Adaptif per Mode --}}
        @if($mode === 'dod')
            {{-- Konteks Harian Side-by-Side --}}
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2" data-cmp-dod-context>
                @foreach(['current' => ['label' => $curr['label'], 'accent' => 'border-l-brand-600'], 'previous' => ['label' => $prev['label'], 'accent' => 'border-l-slate-400']] as $side => $sideMeta)
                    @php $ctx = $dayContext[$side]; @endphp
                    <div class="rounded-lg border border-gray-200 border-l-4 {{ $sideMeta['accent'] }} bg-gray-50/50 px-4 py-3 text-xs space-y-1.5" data-cmp-day-context="{{ $side }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold text-gray-900">{{ $ctx['label'] }}</span>
                            <span class="rounded px-2 py-0.5 text-[11px] font-medium {{ $ctx['has_data'] ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                {{ $ctx['status_label'] }}
                            </span>
                        </div>
                        @if($ctx['has_data'])
                            <p class="font-medium text-gray-800">{{ $ctx['route'] }}</p>
                            <div class="flex flex-wrap gap-x-3 gap-y-1 text-gray-600 tabular-nums">
                                @if($ctx['hours'] !== null)<span>Jam layar: <strong class="text-gray-800">{{ MVH::fmt($ctx['hours']) }} jam</strong></span>@endif
                                @if($ctx['nm'] !== null)<span>Jarak: <strong class="text-gray-800">{{ MVH::fmt($ctx['nm'], 0) }} NM</strong></span>@endif
                                @if($ctx['reefers'] !== null)<span>Reefer: <strong class="text-gray-800">{{ $ctx['reefers'] }}</strong></span>@endif
                                @if($ctx['ae_running'] !== null)<span>A/E: <strong class="text-gray-800">{{ $ctx['ae_running'] }} unit</strong>{{ $ctx['parallel_hours'] !== null ? ' (' . MVH::fmt($ctx['parallel_hours']) . ' jam paralel)' : '' }}</span>@endif
                                @if($ctx['weather'] !== null)<span>Cuaca: <strong class="text-gray-800">{{ $ctx['weather'] }}</strong></span>@endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            {{-- Horizontal Bar Comparison DoD --}}
            @php
                $dodBarMetrics = array_filter($metrics, static fn (array $m): bool => $m['current'] !== null || $m['previous'] !== null);
            @endphp
            @if($dodBarMetrics === [])
                <div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-6 text-center text-xs text-gray-600">
                    Belum ada data laporan At Sea pada kedua tanggal yang dipilih untuk digambar ke grafik batang komparasi.
                </div>
            @else
                <figure class="rounded-lg border border-gray-200 bg-white p-4 space-y-3" data-cmp-dod-bars aria-label="Perbandingan metrik harian {{ $comparison['title'] }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <figcaption class="text-xs font-semibold text-gray-900">Perbandingan Metrik Harian · {{ $comparison['title'] }}</figcaption>
                        <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600" aria-label="Keterangan bar harian">
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-3.5 rounded-sm bg-brand-600"></span>{{ $curr['short_label'] }}</li>
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-3.5 rounded-sm bg-slate-400"></span>{{ $prev['short_label'] }}</li>
                        </ul>
                    </div>
                    <div class="space-y-3">
                        @foreach($dodBarMetrics as $key => $metric)
                            @php
                                $cVal = $metric['current'];
                                $pVal = $metric['previous'];
                                $absMax = max(abs((float) ($cVal ?? 0)), abs((float) ($pVal ?? 0)), 1e-6);
                                $cWidth = $cVal === null ? 0 : max(2, round(abs($cVal) / $absMax * 100, 1));
                                $pWidth = $pVal === null ? 0 : max(2, round(abs($pVal) / $absMax * 100, 1));
                                $delta = $formatDelta($metric);
                            @endphp
                            <div class="grid grid-cols-1 items-center gap-2 sm:grid-cols-[11rem_minmax(0,1fr)_6.5rem]" data-cmp-bar="{{ $key }}">
                                <div class="text-xs font-semibold text-gray-800">{{ $metric['label'] }} <span class="font-normal text-gray-500">({{ $metric['unit'] }})</span></div>
                                <div class="space-y-1.5">
                                    <div class="flex items-center gap-2">
                                        <span class="w-14 shrink-0 text-[11px] text-gray-500 truncate">{{ $curr['short_label'] }}</span>
                                        <div class="relative h-4 flex-1 overflow-hidden rounded bg-gray-100">
                                            @if($cVal !== null)
                                                <span aria-hidden="true" class="absolute inset-y-0 left-0 rounded" style="width: {{ $cWidth }}%; background: {{ $metric['color'] }}"></span>
                                            @endif
                                        </div>
                                        <span class="w-16 shrink-0 text-right text-xs font-semibold tabular-nums text-gray-900">{{ $cVal === null ? '—' : MVH::fmt($cVal, $metric['decimals']) }}</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="w-14 shrink-0 text-[11px] text-gray-500 truncate">{{ $prev['short_label'] }}</span>
                                        <div class="relative h-4 flex-1 overflow-hidden rounded bg-gray-100">
                                            @if($pVal !== null)
                                                <span aria-hidden="true" class="absolute inset-y-0 left-0 rounded bg-slate-400" style="width: {{ $pWidth }}%"></span>
                                            @endif
                                        </div>
                                        <span class="w-16 shrink-0 text-right text-xs font-medium tabular-nums text-gray-600">{{ $pVal === null ? '—' : MVH::fmt($pVal, $metric['decimals']) }}</span>
                                    </div>
                                </div>
                                <div class="text-right">
                                    @if($delta !== null)
                                        <span class="inline-flex items-center rounded border px-2 py-0.5 text-[11px] font-semibold tabular-nums {{ $delta['class'] }}">{{ $delta['text'] }}</span>
                                    @else
                                        <span class="text-xs text-gray-400">—</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </figure>
            @endif
        @else
            {{-- Konteks Operasional Periode Side-by-Side (YoY / MoM) --}}
            @if($periodContext !== null)
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2" data-cmp-period-context>
                    @foreach(['current' => ['label' => $curr['label'], 'accent' => 'border-l-brand-600'], 'previous' => ['label' => $prev['label'], 'accent' => 'border-l-slate-400']] as $side => $sideMeta)
                        @php $pCtx = $periodContext[$side]; @endphp
                        <div class="rounded-lg border border-gray-200 border-l-4 {{ $sideMeta['accent'] }} bg-gray-50/50 px-4 py-3 text-xs space-y-1.5" data-cmp-period-context-card="{{ $side }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-semibold text-gray-900">{{ $sideMeta['label'] }}</span>
                                <span class="rounded px-2 py-0.5 text-[11px] font-medium tabular-nums {{ $pCtx['sea_days'] > 0 ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                    {{ $pCtx['sea_days'] > 0 ? MVH::fmt($pCtx['sea_days'], 0) . ' hari At Sea' : 'Belum ada laporan At Sea' }}
                                </span>
                            </div>
                            @if($pCtx['sea_days'] > 0)
                                @if($pCtx['top_route'] !== null)
                                    <p class="font-medium text-gray-800">
                                        Rute tersering: {{ $pCtx['top_route'] }}
                                        <span class="font-normal text-gray-500">({{ $pCtx['top_route_days'] }} hari{{ $pCtx['route_count'] > 1 ? ' · total ' . $pCtx['route_count'] . ' rute' : '' }})</span>
                                    </p>
                                @endif
                                <div class="flex flex-wrap gap-x-3 gap-y-1 text-gray-600 tabular-nums">
                                    @if($pCtx['steam_hours'] > 0)<span>Jam layar: <strong class="text-gray-800">{{ MVH::fmt($pCtx['steam_hours'], 0) }} jam</strong></span>@endif
                                    @if($pCtx['distance_nm'] > 0)<span>Jarak: <strong class="text-gray-800">{{ MVH::fmt($pCtx['distance_nm'], 0) }} NM</strong></span>@endif
                                    @if($pCtx['reefer_avg'] !== null)<span>Reefer: <strong class="text-gray-800">rata-rata {{ MVH::fmt($pCtx['reefer_avg'], 1) }}</strong> (maks {{ $pCtx['reefer_max'] }})</span>@endif
                                    @if($pCtx['parallel_share_pct'] !== null)<span>2 A/E paralel: <strong class="text-gray-800">{{ $pCtx['parallel_days'] }} hari ({{ MVH::fmt($pCtx['parallel_share_pct'], 0) }}%)</strong></span>@endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            {{-- Ringkasan Batang Komparasi Semua Metrik (YoY / MoM) --}}
            @php
                $summaryBarMetrics = array_filter($metrics, static fn (array $m): bool => $m['current'] !== null || $m['previous'] !== null);
            @endphp
            @if($summaryBarMetrics !== [])
                <figure class="rounded-lg border border-gray-200 bg-white p-4 space-y-3" data-cmp-summary-bars aria-label="Ringkasan perbandingan semua metrik {{ $comparison['title'] }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <figcaption class="text-xs font-semibold text-gray-900">Ringkasan Perbandingan Semua Metrik · {{ $comparison['title'] }}</figcaption>
                        <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600" aria-label="Keterangan batang ringkasan">
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-3.5 rounded-sm bg-brand-600"></span>{{ $curr['label'] }}</li>
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-3.5 rounded-sm bg-slate-400"></span>{{ $prev['label'] }}</li>
                        </ul>
                    </div>
                    <div class="space-y-2.5">
                        @foreach($summaryBarMetrics as $key => $metric)
                            @php
                                $cVal = $metric['current'];
                                $pVal = $metric['previous'];
                                $absMax = max(abs((float) ($cVal ?? 0)), abs((float) ($pVal ?? 0)), 1e-6);
                                $cWidth = $cVal === null ? 0 : max(2, round(abs($cVal) / $absMax * 100, 1));
                                $pWidth = $pVal === null ? 0 : max(2, round(abs($pVal) / $absMax * 100, 1));
                                $delta = $formatDelta($metric);
                            @endphp
                            <div class="grid grid-cols-1 items-center gap-2 sm:grid-cols-[11rem_minmax(0,1fr)_6.5rem]" data-cmp-bar="{{ $key }}">
                                <div class="text-xs font-semibold text-gray-800">{{ $metric['label'] }} <span class="font-normal text-gray-500">({{ $metric['unit'] }})</span></div>
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2">
                                        <span class="w-16 shrink-0 text-[11px] text-gray-500 truncate">{{ $curr['short_label'] }}</span>
                                        <div class="relative h-3.5 flex-1 overflow-hidden rounded bg-gray-100">
                                            @if($cVal !== null)
                                                <span aria-hidden="true" class="absolute inset-y-0 left-0 rounded" style="width: {{ $cWidth }}%; background: {{ $metric['color'] }}"></span>
                                            @endif
                                        </div>
                                        <span class="w-16 shrink-0 text-right text-xs font-semibold tabular-nums text-gray-900">{{ $cVal === null ? '—' : MVH::fmt($cVal, $metric['decimals']) }}</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="w-16 shrink-0 text-[11px] text-gray-500 truncate">{{ $prev['short_label'] }}</span>
                                        <div class="relative h-3.5 flex-1 overflow-hidden rounded bg-gray-100">
                                            @if($pVal !== null)
                                                <span aria-hidden="true" class="absolute inset-y-0 left-0 rounded bg-slate-400" style="width: {{ $pWidth }}%"></span>
                                            @endif
                                        </div>
                                        <span class="w-16 shrink-0 text-right text-xs font-medium tabular-nums text-gray-600">{{ $pVal === null ? '—' : MVH::fmt($pVal, $metric['decimals']) }}</span>
                                    </div>
                                </div>
                                <div class="text-right">
                                    @if($delta !== null)
                                        <span class="inline-flex items-center rounded border px-2 py-0.5 text-[11px] font-semibold tabular-nums {{ $delta['class'] }}">{{ $delta['text'] }}</span>
                                    @else
                                        <span class="text-xs text-gray-400">—</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </figure>
            @endif

            {{-- Mode YoY (12 bulan Jan–Des) & MoM (harian tgl 1–31): Grafik 2 garis + Tabel --}}
            @php
                $hasAnySeries = count(array_filter($metrics, static fn (array $m): bool => $m['has_series'])) > 0;
                $firstSeries = $series !== [] ? reset($series) : [];
                $firstSeriesCount = is_array($firstSeries) ? count($firstSeries) : 0;
            @endphp
            <div class="border-t border-gray-100 pt-4" data-cmp-charts-section data-cmp-has-charts="{{ $hasAnySeries ? '1' : '0' }}">
                @unless($printOnly)
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2 print:hidden">
                        <p class="text-xs text-gray-500">Klik kartu metrik di atas untuk fokus ke satu grafik, atau tekan <strong>Semua grafik</strong> untuk menampilkan semuanya sekaligus.</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button"
                                    data-cmp-show-all
                                    aria-pressed="false"
                                    class="inline-flex min-h-[30px] items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 text-xs font-semibold text-gray-700 transition-colors hover:border-brand-500 hover:text-brand-700">
                                <i class="fas fa-layer-group text-[10px]" aria-hidden="true"></i>
                                <span>Semua grafik</span>
                            </button>
                            <div role="group" aria-label="Tampilan komparasi periode" class="inline-flex gap-0.5 rounded-md border border-gray-200 bg-gray-100 p-0.5">
                                <button type="button" data-cmp-view-toggle="grafik" aria-pressed="true" class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Grafik</button>
                                <button type="button" data-cmp-view-toggle="tabel" aria-pressed="false" class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Tabel</button>
                            </div>
                        </div>
                    </div>
                @endunless

                @if($hasAnySeries)
                    <div data-cmp-print-charts-header class="hidden print:flex items-center justify-between gap-3 border-b border-gray-200 pb-1.5 mb-2">
                        <div class="min-w-0">
                            <h3 class="text-xs font-bold text-gray-900">
                                {{ $sectionNumber !== null ? $sectionNumber . '. ' : '' }}{{ $mode === 'yoy' ? 'Tren Bulanan 12 Bulan (Jan–Des)' : 'Tren Harian per Tanggal (1–' . $firstSeriesCount . ')' }} · {{ $comparison['title'] }}
                            </h3>
                            @if($mode === 'mom')
                                <p class="text-[10px] text-gray-500">Titik = hari At Sea; garis menyambung otomatis melewati hari di pelabuhan (In Port).</p>
                            @endif
                        </div>
                        <ul class="flex shrink-0 items-center gap-3 text-[11px] text-gray-700" aria-label="Keterangan garis tren">
                            <li class="inline-flex items-center gap-1.5">
                                <span aria-hidden="true" class="h-0.5 w-4 rounded bg-brand-600"></span>
                                <span class="font-semibold text-gray-900">{{ $curr['short_label'] }}</span>
                            </li>
                            <li class="inline-flex items-center gap-1.5">
                                <span aria-hidden="true" class="w-4 border-t-2 border-dashed border-slate-400"></span>
                                <span>{{ $prev['short_label'] }}</span>
                            </li>
                        </ul>
                    </div>
                @endif

                <div data-cmp-charts-grid>
                @foreach($metrics as $key => $metric)
                    @php
                        $pts = $series[$key] ?? [];
                        $allVals = [];
                        foreach ($pts as $pt) {
                            if ($pt['current'] !== null) {
                                $allVals[] = $pt['current'];
                            }
                            if ($pt['previous'] !== null) {
                                $allVals[] = $pt['previous'];
                            }
                        }
                        $hasChart = $allVals !== [];
                        $pointCount = count($pts);
                        $chartDelta = $formatDelta($metric);
                    @endphp
                    <div @if($printOnly) data-cmp-print-chart="{{ $key }}" @else data-cmp-chart="{{ $key }}" @if($key !== $defaultMetric) hidden @endif @endif>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="inline-flex items-center gap-1.5 text-sm font-semibold text-gray-900">
                                <span aria-hidden="true" class="hidden print:inline-block h-2 w-2 shrink-0 rounded-full" style="background: {{ $metric['color'] }}"></span>
                                <span>{{ $metric['label'] }} ({{ $metric['unit'] }})<span class="print:hidden"> · {{ $mode === 'yoy' ? 'Per Bulan (Jan–Des)' : 'Per Tanggal (1–' . $pointCount . ')' }}</span></span>
                            </h3>
                            @if($chartDelta !== null)
                                <span class="hidden print:inline-flex shrink-0 items-center rounded border px-1.5 py-0.5 text-[10px] font-semibold {{ $chartDelta['class'] }}">
                                    {{ $chartDelta['text'] }}
                                </span>
                            @endif
                            <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 print:hidden" aria-label="Keterangan grafik komparasi">
                                <li class="inline-flex items-center gap-1.5">
                                    <span aria-hidden="true" class="h-0.5 w-4 rounded" style="background: {{ $metric['color'] }}"></span>
                                    {{ $curr['short_label'] }}
                                </li>
                                <li class="inline-flex items-center gap-1.5">
                                    <span aria-hidden="true" class="w-4 border-t-2 border-dashed border-slate-400"></span>
                                    {{ $prev['short_label'] }}
                                </li>
                            </ul>
                        </div>

                        <div data-cmp-view="grafik">
                            @if($hasChart)
                                @php
                                    $scale = ChartScale::ticks(min($allVals), max($allVals), 4);
                                    $tickDecimals = ChartScale::decimalsForTicks($scale['ticks']);
                                    $topFn = static fn (float $value): float => round(100 - ChartScale::share($value, $scale['lo'], $scale['hi']), 2);
                                    $leftFn = static fn (int $i): float => $pointCount <= 1 ? 50.0 : round(($i + 0.5) / $pointCount * 100, 2);

                                    $currRaw = array_map(
                                        static fn (array $pt, int $i): ?array => $pt['current'] === null ? null : [$leftFn($i), $topFn($pt['current'])],
                                        $pts,
                                        array_keys($pts),
                                    );
                                    $prevRaw = array_map(
                                        static fn (array $pt, int $i): ?array => $pt['previous'] === null ? null : [$leftFn($i), $topFn($pt['previous'])],
                                        $pts,
                                        array_keys($pts),
                                    );

                                    $currConnected = array_values(array_filter($currRaw, static fn (?array $p): bool => $p !== null));
                                    $prevConnected = array_values(array_filter($prevRaw, static fn (?array $p): bool => $p !== null));

                                    // Pada MoM, kapal tidak selalu At Sea setiap hari: sambungkan garis antar hari At Sea melewati hari In Port.
                                    // Pada YoY, garis utama mengikuti bulan berurutan dan jeda bulan kosong (mis. docking) dijembatani garis tipis.
                                    $currPath = ChartScale::path($mode === 'mom' ? $currConnected : $currRaw);
                                    $prevPath = ChartScale::path($mode === 'mom' ? $prevConnected : $prevRaw);
                                    $currBridgePath = $mode === 'yoy' && count($currConnected) >= 2 ? ChartScale::path($currConnected) : '';
                                    $prevBridgePath = $mode === 'yoy' && count($prevConnected) >= 2 ? ChartScale::path($prevConnected) : '';
                                    $minWidth = $mode === 'yoy' ? 560 : 620;
                                @endphp
                                <div class="mt-2 overflow-x-auto pb-1">
                                    <div class="maritime-cmp-wrap" style="min-width: {{ $minWidth }}px">
                                        <div class="maritime-cmp-plot">
                                            <span aria-hidden="true" class="absolute -top-7 right-[calc(100%+8px)] whitespace-nowrap text-[11px] font-medium text-gray-500">{{ $metric['unit'] }}</span>
                                            <span aria-hidden="true" class="absolute right-[calc(100%+8px)] top-[calc(100%+10px)] whitespace-nowrap text-[11px] text-gray-500">{{ $mode === 'yoy' ? 'Bulan' : 'Tgl' }}</span>

                                            @foreach($scale['ticks'] as $tick)
                                                <span aria-hidden="true" class="absolute inset-x-0 h-px {{ $tick == 0 ? 'bg-gray-300' : 'bg-gray-100' }}" style="top: {{ $topFn($tick) }}%"></span>
                                                <span aria-hidden="true" class="absolute right-[calc(100%+8px)] -translate-y-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="top: {{ $topFn($tick) }}%">{{ MVH::fmt($tick, $tickDecimals) }}</span>
                                            @endforeach

                                            <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="pointer-events-none absolute inset-0 h-full w-full overflow-visible">
                                                @if($prevBridgePath !== '' && $prevBridgePath !== $prevPath)
                                                    <path d="{{ $prevBridgePath }}" fill="none" stroke="#cbd5e1" stroke-width="1.25" stroke-dasharray="2 4" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                                @endif
                                                @if($currBridgePath !== '' && $currBridgePath !== $currPath)
                                                    <path d="{{ $currBridgePath }}" fill="none" stroke="{{ $metric['color'] }}" stroke-opacity="0.35" stroke-width="1.5" stroke-dasharray="3 4" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                                @endif
                                                @if($prevPath !== '')
                                                    <path data-cmp-line="previous" d="{{ $prevPath }}" fill="none" stroke="#94a3b8" stroke-width="2" stroke-dasharray="6 4" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                                @endif
                                                @if($currPath !== '')
                                                    <path data-cmp-line="current" d="{{ $currPath }}" fill="none" stroke="{{ $metric['color'] }}" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                                @endif
                                            </svg>

                                            @foreach($pts as $i => $pt)
                                                @if($pt['previous'] !== null)
                                                    <span data-cmp-point="previous"
                                                          title="{{ $pt['previous_label'] }}: {{ MVH::fmt($pt['previous'], $metric['decimals']) }} {{ $metric['unit'] }} ({{ $pt['previous_reports'] }} laporan)"
                                                          style="left: {{ $leftFn($i) }}%; top: {{ $topFn($pt['previous']) }}%"
                                                          class="absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-slate-400 ring-2 ring-white"></span>
                                                @endif
                                                @if($pt['current'] !== null)
                                                    <span data-cmp-point="current"
                                                          title="{{ $pt['current_label'] }}: {{ MVH::fmt($pt['current'], $metric['decimals']) }} {{ $metric['unit'] }} ({{ $pt['current_reports'] }} laporan)"
                                                          style="left: {{ $leftFn($i) }}%; top: {{ $topFn($pt['current']) }}%; background: {{ $metric['color'] }}"
                                                          class="absolute h-2.5 w-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white z-10"></span>
                                                @endif
                                            @endforeach

                                            @foreach($pts as $i => $pt)
                                                @php
                                                    $showX = $mode === 'yoy' || $i === 0 || $i === $pointCount - 1 || (($i + 1) % 5 === 0);
                                                @endphp
                                                @if($showX)
                                                    <span aria-hidden="true" class="absolute top-[calc(100%+10px)] -translate-x-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-600" style="left: {{ $leftFn($i) }}%">{{ $pt['label'] }}</span>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                                @if($mode === 'mom')
                                    <p class="mt-1 text-[11px] text-gray-500 print:hidden">Titik menunjukkan hari dengan laporan At Sea; garis menyambung otomatis melewati hari di pelabuhan (In Port).</p>
                                @endif
                            @else
                                <p class="mt-3 text-sm text-gray-500 print:mt-1 print:text-[11px]">Belum ada data {{ $metric['label'] }} pada kedua periode yang dibandingkan.</p>
                            @endif
                        </div>

                        @unless($printOnly)
                        <div data-cmp-view="tabel" hidden class="mt-3 overflow-x-auto rounded-lg border border-gray-200">
                            <table class="w-full min-w-[520px] text-left text-xs tabular-nums">
                                <thead class="border-b border-gray-200 bg-gray-50 font-semibold uppercase tracking-wider text-gray-600">
                                    <tr>
                                        <th class="p-2.5">{{ $mode === 'yoy' ? 'Bulan' : 'Tanggal ke-' }}</th>
                                        <th class="p-2.5 text-right">{{ $curr['short_label'] }} ({{ $metric['unit'] }})</th>
                                        <th class="p-2.5 text-right">{{ $prev['short_label'] }} ({{ $metric['unit'] }})</th>
                                        <th class="p-2.5 text-right">Selisih</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach($pts as $pt)
                                        @continue($mode === 'mom' && $pt['current'] === null && $pt['previous'] === null)
                                        @php
                                            $rowDiff = ($pt['current'] !== null && $pt['previous'] !== null) ? $pt['current'] - $pt['previous'] : null;
                                            $rowPct = ($rowDiff !== null && abs($pt['previous']) > 1e-9) ? ($rowDiff / abs($pt['previous'])) * 100.0 : null;
                                        @endphp
                                        <tr class="hover:bg-gray-50/80">
                                            <td class="p-2 font-medium text-gray-800">{{ $pt['label'] }}</td>
                                            <td class="p-2 text-right font-semibold text-gray-900">
                                                {{ $pt['current'] === null ? '—' : MVH::fmt($pt['current'], $metric['decimals']) }}
                                                @if($pt['current_reports'] > 0 && $mode === 'yoy')<span class="ml-1 text-[10px] font-normal text-gray-400">({{ $pt['current_reports'] }})</span>@endif
                                            </td>
                                            <td class="p-2 text-right text-gray-700">
                                                {{ $pt['previous'] === null ? '—' : MVH::fmt($pt['previous'], $metric['decimals']) }}
                                                @if($pt['previous_reports'] > 0 && $mode === 'yoy')<span class="ml-1 text-[10px] font-normal text-gray-400">({{ $pt['previous_reports'] }})</span>@endif
                                            </td>
                                            <td class="p-2 text-right text-gray-600">
                                                @if($rowDiff === null)
                                                    —
                                                @elseif($metric['delta_mode'] === 'pt')
                                                    {{ ($rowDiff >= 0 ? '+' : '−') . MVH::fmt(abs($rowDiff), 1) }} pt
                                                @elseif($rowPct !== null)
                                                    {{ ($rowDiff >= 0 ? '+' : '−') . MVH::fmt(abs($rowPct), 1) }}%
                                                @else
                                                    {{ ($rowDiff >= 0 ? '+' : '−') . MVH::fmt(abs($rowDiff), $metric['decimals']) }}
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @endunless
                    </div>
                @endforeach
                </div>
            </div>
        @endif
    </div>
</section>
