@extends('layouts.app')

@section('title', 'Analisis Laporan Maritim')

@section('content')
@php
    $fmt = static fn ($value, $decimals = 1) => $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
    $rateNum = static fn (?float $value, string $key, int $decimals = 0) => new \Illuminate\Support\HtmlString($value === null
        ? '<span class="text-gray-400">—</span>' : '<span class="font-semibold" data-rate="'.$key.'">'.e($fmt($value, $decimals)).'</span>');
    $meNm = static fn (array $rates) => $rateNum($rates['per_nm']['me'], 'me-nm', 1);
    $meSplit = static fn (array $block, bool $hsdOnly = false) => $block['me_mfo'] === null ? '' : ($hsdOnly ? 'semua HSD' : 'MFO '.($block['me_mfo'] > 0 ? $fmt($block['me_mfo'], 2) : '0')
        .' + HSD '.($block['me_hsd'] > 0 ? $fmt($block['me_hsd'], 2) : '0'));
    $hsdOnly = static fn (array $rates) => $rates['total']['reports'] > 0 && $rates['total']['mfo_l'] < 1 && $rates['total']['hsd_l'] > 0;
    $noMfoCell = new \Illuminate\Support\HtmlString('<span class="text-gray-400" title="Kapal HSD: tidak memakai MFO">—</span>');
    $engineParts = static function (array $litres) use ($fmt): string {
        $shown = array_filter($litres, fn ($value) => $value !== null && round($value) > 0);
        $names = ['me' => 'M/E', 'ae' => 'A/E', 'boiler' => 'boiler', 'genset' => 'genset'];

        return match (count($shown)) {
            0 => '',
            1 => 'semua '.$names[array_key_first($shown)],
            default => implode(' + ', array_map(fn ($key) => $names[$key].' '.$fmt($shown[$key], 0), array_keys($shown))),
        };
    };
    $day = static fn ($date) => \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('j M Y');
    $period = ['start_date' => $start, 'end_date' => $end];
    // Ikon Info (ⓘ) ringkas pengganti tautan "Cara hitung" yang menonjol
    $infoBtnSummary = 'inline-flex h-7 w-7 cursor-pointer list-none items-center justify-center rounded-full border border-gray-200 bg-white text-slate-500 hover:border-sky-300 hover:bg-sky-50 hover:text-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 transition-colors [&::-webkit-details-marker]:hidden';
    $infoBtnIcon = '<svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/></svg>';
    $popoverPanel = 'absolute right-0 z-30 mt-1.5 w-[min(32rem,88vw)] rounded-lg border border-gray-200 bg-white p-4 text-xs font-normal leading-relaxed text-gray-700 shadow-xl';
@endphp
<div id="maritime-analysis" class="container mx-auto px-4 py-6 text-gray-800">
    <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50 px-6 py-4">
            <div>
                <h1 class="text-lg font-semibold text-gray-900">Maritime Report Analysis</h1>
                <p class="mt-0.5 text-xs text-gray-500">Pemantauan konsumsi BBM &amp; performa pelayaran armada · {{ $day($start) }} – {{ $day($end) }}</p>
            </div>
            <button type="button" onclick="openGuideModal()"
                    class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 hover:text-sky-700 transition-colors">
                <i class="fas fa-circle-info text-sky-600"></i>
                <span>Panduan</span>
            </button>
        </div>

        <div class="p-6 space-y-6">
            @if(session('success'))
                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 flex items-center justify-between" role="alert">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-check-circle text-emerald-600 text-base"></i>
                        <span class="font-medium">{{ session('success') }}</span>
                    </div>
                    @if(!session('sync_run_id'))
                        <a href="{{ route('fuel-baseline.index') }}" class="font-semibold text-emerald-800 underline hover:text-emerald-900 ml-4 whitespace-nowrap text-xs">
                            Lihat di Baseline Management &rarr;
                        </a>
                    @endif
                </div>
            @endif
            @if(session('error'))
                <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 flex items-center gap-2" role="alert">
                    <i class="fas fa-exclamation-circle text-red-600 text-base"></i>
                    <span class="font-medium">{{ session('error') }}</span>
                </div>
            @endif
            @if($errors->any())
                <div class="rounded-lg border border-red-200 bg-red-50 p-3.5 text-sm text-red-700 flex items-center gap-2" role="alert">
                    <i class="fas fa-exclamation-circle text-red-600"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            @include('report_analysis.partials.nav')

            <div class="flex flex-wrap items-end justify-between gap-4">
                @include('report_analysis.partials.period_presets', ['route' => 'report.analysis', 'keep' => ['vessel_id' => $vesselId, 'fleet' => $fleetFilter]])
                <form method="GET" action="{{ route('report.analysis') }}" class="flex flex-wrap items-end gap-2" aria-label="Periode">
                    @if($vesselId)<input type="hidden" name="vessel_id" value="{{ $vesselId }}">@endif
                    @if($fleetFilter)<input type="hidden" name="fleet" value="{{ $fleetFilter }}">@endif
                    @if($hsdParam)<input type="hidden" name="hsd" value="{{ $hsdParam }}">@endif
                    <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">Dari tanggal
                        <input type="date" name="start_date" value="{{ $start }}" max="{{ today()->toDateString() }}" required class="h-9 rounded-md border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900 focus:border-sky-600 focus:outline-none focus:ring-1 focus:ring-sky-600">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">Sampai tanggal
                        <input type="date" name="end_date" value="{{ $end }}" max="{{ today()->toDateString() }}" required class="h-9 rounded-md border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900 focus:border-sky-600 focus:outline-none focus:ring-1 focus:ring-sky-600">
                    </label>
                    <button type="submit" class="h-9 rounded-md bg-sky-600 px-4 text-sm font-medium text-white hover:bg-sky-700 transition-colors">Tampilkan</button>
                </form>
            </div>

            @include('report_analysis.partials.sync_warning', ['syncNotice' => $syncNotice, 'syncRun' => $syncRun])

    @if($vessel === null)
        @php
            $fleetLabel = static fn (string $code) => $code === 'tanpa' ? 'Tanpa fleet' : 'Fleet '.$code;
            $groups = collect($fleet)->groupBy(fn ($row) => $row['fleet'] ?? 'tanpa');
            $maxDays = max(1, (int) collect($fleet)->max('sea_days'));
        @endphp
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50/70 px-4 py-3">
            <nav aria-label="Pilih fleet" class="flex flex-wrap items-center gap-1.5 text-xs">
                <span class="mr-1 font-semibold text-gray-600">Fleet:</span>
                @foreach(array_merge([null], $fleetCodes) as $code)
                    <a href="{{ route('report.analysis', $period + array_filter(['fleet' => $code])) }}" @if($fleetFilter === $code) aria-current="page" @endif
                       class="inline-flex min-h-[32px] items-center rounded-md border px-3 py-1 font-medium transition-colors {{ $fleetFilter === $code ? 'border-sky-600 bg-sky-600 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-sky-500 hover:text-sky-700' }}">{{ $code === null ? 'Semua' : $fleetLabel($code) }}</a>
                @endforeach
            </nav>
            <span id="fleet-title" class="text-xs font-medium text-gray-500">{{ $fleetFilter ? $fleetLabel($fleetFilter) : 'Semua kapal' }}@if($fleet !== []) · {{ count($fleet) }} kapal @endif</span>
        </div>

        @if($fleet === [])
            <div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-8 text-center text-sm text-gray-500">
                {{ $fleetFilter ? 'Fleet ini belum punya laporan At Sea pada tanggal yang dipilih.' : 'Belum ada laporan At Sea pada tanggal yang dipilih.' }}
            </div>
        @else
            @php
                $summary = \App\Services\FuelRates::combine(array_column($fleet, 'rates'));
                $validPct = static fn (array $row) => round(100 * $row['rates']['coverage']['valid'] / $row['rates']['coverage']['reports']);
                $isLowValid = static fn (array $row) => $row['rates']['coverage']['reports'] > 0 && $row['rates']['coverage']['valid'] < 0.8 * $row['rates']['coverage']['reports'];
                $metricShort = ['me_nm' => 'BBM M/E per NM', 'mfo_24h' => 'MFO per 24 jam', 'hsd_day' => 'HSD mesin bantu'];
                $metricChip = ['me_nm' => 'M/E per NM', 'mfo_24h' => 'MFO/24j', 'hsd_day' => 'HSD A/E'];
                $monthName = static fn (string $month) => \Carbon\Carbon::parse($month.'-01')->locale('id')->translatedFormat('M Y');
                $change = static function (array $row) use ($monthName, $metricShort, $metricChip) {
                    $order = array_keys($metricShort);
                    $signals = array_values(array_filter($row['recent_signals'], fn ($signal) => in_array($signal['meaning']['kind'] ?? null, ['boros', 'hemat'], true)));
                    if ($signals === []) {
                        return null;
                    }
                    usort($signals, fn ($a, $b) => [array_search($a['metric'], $order), $a['month']] <=> [array_search($b['metric'], $order), $b['month']]);
                    $same = array_values(array_filter($signals, fn ($signal) => $signal['metric'] === $signals[0]['metric'] && $signal['meaning']['kind'] === $signals[0]['meaning']['kind']));
                    $last = end($same);
                    $pct = ($last['meaning']['pct'] > 0 ? '+' : '−').round(abs($last['meaning']['pct'])).'%';
                    $when = count($same) > 1 ? 'sejak '.$monthName($same[0]['month']) : '('.$monthName($last['month']).')';

                    return ['kind' => $last['meaning']['kind'], 'pct' => $pct, 'metric' => $last['metric'],
                        'metric_short' => $metricChip[$last['metric']] ?? $metricShort[$last['metric']],
                        'when' => $when,
                        'text' => $metricShort[$last['metric']].' '.round(abs($last['meaning']['pct'])).'% lebih '
                        .$last['meaning']['kind'].' '.$when];
                };
                $fleetDiag = static fn (array $row) => $row['fleet_benchmark']['diagnosis'] ?? null;
                $vesselLink = fn (array $row) => route('report.analysis', ['vessel_id' => $row['id']] + $period + array_filter(['fleet' => $fleetFilter]));
                $issues = array_filter([
                    'change' => ['attention' => 'changes', 'label' => 'Anomali Konsumsi BBM', 'desc' => 'Lebih boros dari pola normal kapal itu sendiri pada kecepatan atau jumlah reefer yang sama',
                        'rows' => array_filter($fleet, fn ($row) => ($change($row)['kind'] ?? null) === 'boros'), 'icon' => 'M7 17 17 7M8 7h9v9', 'tone' => 'bg-amber-100 text-amber-800', 'accent' => 'border-l-amber-500',
                        'chip_tone' => 'border-amber-200 bg-amber-50/70 text-amber-950 hover:border-amber-400 hover:bg-amber-100/70',
                        'chip_main' => fn ($row) => $row['id'].' '.$change($row)['pct'],
                        'chip_sub' => fn ($row) => $change($row)['metric_short'].' '.$change($row)['when'],
                        'title' => fn ($row) => $row['name'].' · '.$change($row)['text']],
                    'fleet' => ['attention' => 'fleet-compare', 'label' => 'Perbandingan Kapal Se-Fleet (BBM & Slip)', 'desc' => 'BBM M/E per NM ≥ 15% di atas rekan sekelas atau Propeller Slip > 15% dan ≥ +5 pt di atas median fleet',
                        'rows' => array_filter($fleet, fn ($row) => $fleetDiag($row) !== null), 'icon' => 'M3 17l6-6 4 4 8-8M14 7h7v7', 'tone' => 'bg-orange-100 text-orange-800', 'accent' => 'border-l-orange-500',
                        'chip_tone' => 'border-orange-200 bg-orange-50/70 text-orange-950 hover:border-orange-400 hover:bg-orange-100/70',
                        'chip_main' => fn ($row) => $row['id'],
                        'chip_sub' => fn ($row) => $fleetDiag($row)['chip_detail'],
                        'title' => fn ($row) => $row['name'].' · '.$fleetDiag($row)['text']],
                    'valid' => ['attention' => 'valid', 'label' => 'Data Laporan < 80% Valid', 'desc' => 'Kurang dari 80% laporan terpakai',
                        'rows' => array_filter($fleet, $isLowValid), 'icon' => 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zM4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3', 'tone' => 'bg-rose-100 text-rose-800', 'accent' => 'border-l-rose-500',
                        'chip_tone' => 'border-rose-200 bg-rose-50/60 text-rose-950 hover:border-rose-400 hover:bg-rose-100/70',
                        'chip_main' => fn ($row) => $row['id'].' '.$validPct($row).'%',
                        'chip_sub' => fn ($row) => '',
                        'title' => fn ($row) => $row['name'].' · '.$validPct($row).'% laporan terpakai'],
                ], fn ($issue) => $issue['rows'] !== []);
                $total = static fn (string $key) => $fmt(array_sum(array_map(fn ($row) => $row['rates']['total'][$key], $fleet)), 0);
                $stats = $fleetFilter === null ? [
                    ['label' => 'Kapal Aktif', 'key' => 'vessels', 'value' => count($fleet), 'unit' => 'kapal', 'sub' => '', 'accent' => 'border-l-slate-700 bg-slate-50/70', 'labelTone' => 'text-slate-600'],
                    ['label' => 'Total Hari di Laut', 'key' => 'days', 'value' => $fmt(array_sum(array_column($fleet, 'sea_days')), 0), 'unit' => 'hari', 'sub' => '', 'accent' => 'border-l-slate-500 bg-slate-50/50', 'labelTone' => 'text-slate-600'],
                    ['label' => 'MFO di Laut', 'key' => 'mfo-total', 'value' => $total('mfo_l'), 'unit' => 'L', 'sub' => '', 'accent' => 'border-l-amber-500 bg-amber-50/40', 'labelTone' => 'text-amber-800'],
                    ['label' => 'HSD di Laut', 'key' => 'hsd-total', 'value' => $total('hsd_l'), 'unit' => 'L', 'sub' => '', 'accent' => 'border-l-sky-600 bg-sky-50/40', 'labelTone' => 'text-sky-800'],
                    ['label' => 'BBM M/E per NM', 'key' => 'me-nm', 'value' => $fmt($summary['me_nm']), 'unit' => 'L', 'sub' => $meSplit($summary), 'accent' => 'border-l-indigo-600 bg-white', 'labelTone' => 'text-indigo-800'],
                    ['label' => 'MFO per 24 Jam Layar', 'key' => 'mfo-24h', 'value' => $fmt($summary['mfo_24h'], 0), 'unit' => 'L', 'sub' => $engineParts($summary['mfo_parts']), 'accent' => 'border-l-amber-500 bg-white', 'labelTone' => 'text-amber-800'],
                    ['label' => 'HSD per Hari', 'key' => 'hsd-day', 'value' => $fmt($summary['hsd_day'], 0), 'unit' => 'L', 'sub' => $engineParts($summary['hsd_parts']), 'accent' => 'border-l-sky-600 bg-white', 'labelTone' => 'text-sky-800'],
                    ['label' => 'Laporan Valid', 'key' => 'valid', 'value' => ($summary['reports'] > 0 ? round(100 * $summary['valid'] / $summary['reports']) : 0).'%', 'unit' => '',
                        'sub' => isset($issues['valid']) ? count($issues['valid']['rows']).' kapal < 80%' : '', 'accent' => 'border-l-emerald-600 bg-emerald-50/40', 'labelTone' => 'text-emerald-800'],
                ] : [
                    ['label' => 'Kapal Aktif', 'key' => 'vessels', 'value' => count($fleet), 'unit' => 'kapal', 'sub' => '', 'accent' => 'border-l-slate-700 bg-slate-50/70', 'labelTone' => 'text-slate-600', 'span' => 'lg:col-span-2'],
                    ['label' => 'Total Hari di Laut', 'key' => 'days', 'value' => $fmt(array_sum(array_column($fleet, 'sea_days')), 0), 'unit' => 'hari', 'sub' => '', 'accent' => 'border-l-slate-500 bg-slate-50/50', 'labelTone' => 'text-slate-600', 'span' => 'lg:col-span-2'],
                    ['label' => 'Laporan Valid', 'key' => 'valid', 'value' => ($summary['reports'] > 0 ? round(100 * $summary['valid'] / $summary['reports']) : 0).'%', 'unit' => '',
                        'sub' => isset($issues['valid']) ? count($issues['valid']['rows']).' kapal < 80%' : '', 'accent' => 'border-l-emerald-600 bg-emerald-50/40', 'labelTone' => 'text-emerald-800', 'span' => 'sm:col-span-2 lg:col-span-2'],
                    ['label' => 'MFO di Laut', 'key' => 'mfo-total', 'value' => $total('mfo_l'), 'unit' => 'L', 'sub' => '', 'accent' => 'border-l-amber-500 bg-amber-50/40', 'labelTone' => 'text-amber-800', 'span' => 'lg:col-span-3'],
                    ['label' => 'HSD di Laut', 'key' => 'hsd-total', 'value' => $total('hsd_l'), 'unit' => 'L', 'sub' => '', 'accent' => 'border-l-sky-600 bg-sky-50/40', 'labelTone' => 'text-sky-800', 'span' => 'lg:col-span-3'],
                ];
            @endphp
            <section aria-labelledby="gabungan-title" data-fleet-summary class="space-y-3">
                <h3 id="gabungan-title" class="text-sm font-semibold text-gray-900">Ringkasan {{ $fleetFilter ? $fleetLabel($fleetFilter) : 'Armada' }}</h3>
                <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 {{ $fleetFilter === null ? 'lg:grid-cols-4' : 'lg:grid-cols-6' }}">
                    @foreach($stats as $stat)
                        <div class="rounded-lg border border-gray-200 border-l-4 p-4 {{ $stat['accent'] }} {{ $stat['span'] ?? '' }}">
                            <dt class="text-xs font-medium {{ $stat['labelTone'] }}">{{ $stat['label'] }}</dt>
                            <dd class="mt-1 flex items-baseline gap-1.5">
                                <span class="text-2xl font-bold tabular-nums text-slate-900" data-summary="{{ $stat['key'] }}">{{ $stat['value'] }}</span>
                                @if($stat['unit'])<span class="text-xs font-semibold text-slate-500">{{ $stat['unit'] }}</span>@endif
                            </dd>
                            @if($stat['sub'])<dd class="mt-1 text-xs text-slate-500">{{ $stat['sub'] }}</dd>@endif
                        </div>
                    @endforeach
                </dl>
            </section>

            @if($issues !== [])
                <section aria-labelledby="cek-title" class="space-y-2.5" data-attention>
                    <h3 id="cek-title" class="flex items-center gap-1.5 text-sm font-semibold text-gray-900">
                        <i class="fas fa-exclamation-triangle text-amber-500 text-xs"></i>
                        <span>Warning</span>
                    </h3>
                    <div class="grid grid-cols-1 gap-3 {{ count($issues) >= 3 ? 'md:grid-cols-2 xl:grid-cols-3' : 'md:grid-cols-2' }}">
                        @foreach($issues as $key => $issue)
                            <div class="flex flex-col gap-3 rounded-lg border border-gray-200 border-l-4 {{ $issue['accent'] }} bg-white p-4" data-attention="{{ $issue['attention'] }}">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0 space-y-1">
                                        <div class="flex items-center gap-2.5">
                                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md {{ $issue['tone'] }}"><svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $issue['icon'] }}"/></svg></span>
                                            <span class="text-xl font-bold text-gray-900 tabular-nums">{{ count($issue['rows']) }}</span>
                                            <span class="text-xs font-medium text-gray-500">kapal</span>
                                        </div>
                                        <p class="text-xs font-semibold text-gray-800">{{ $issue['label'] }}</p>
                                        <p class="text-[11px] leading-snug text-gray-500">{{ $issue['desc'] }}</p>
                                    </div>
                                    <button type="button" data-issue-filter="{{ $key }}" aria-pressed="false" class="min-h-[30px] shrink-0 rounded-md border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50 transition-colors">Filter</button>
                                </div>
                                <ul class="flex flex-wrap gap-1.5" aria-label="{{ $issue['label'] }}">
                                    @foreach($issue['rows'] as $row)
                                        @php $sub = ($issue['chip_sub'])($row); @endphp
                                        <li><a href="{{ $vesselLink($row) }}" title="{{ ($issue['title'])($row) }}" class="inline-flex min-h-[26px] items-center gap-1 rounded-md border px-2 py-0.5 text-xs tabular-nums transition-colors {{ $issue['chip_tone'] }}"><span class="font-semibold">{{ ($issue['chip_main'])($row) }}</span>@if($sub !== '')<span class="font-normal opacity-80">· {{ $sub }}</span>@endif</a></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <section aria-labelledby="per-kapal-title" class="rounded-lg border border-gray-200 bg-white" data-fleet-table>
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 id="per-kapal-title" class="text-sm font-semibold text-gray-900">Daftar Per Kapal</h3>
                        <span class="rounded-md bg-gray-200/70 px-2 py-0.5 text-xs font-medium text-gray-700 tabular-nums" data-table-note data-total="{{ count($fleet) }}">{{ count($fleet) }} kapal</span>
                    </div>
                    <button type="button" data-issue-clear hidden class="min-h-[30px] rounded-md border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50">Reset Filter</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1000px] text-left text-sm">
                        <thead class="border-b border-gray-200 bg-gray-50 align-middle text-xs font-semibold uppercase tracking-wider text-gray-600">
                            <tr>
                                <th class="py-3 pl-5 pr-3 whitespace-nowrap">Kapal</th>
                                <th class="py-3 pr-3 whitespace-nowrap">Status</th>
                                <th class="py-3 pr-3 whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1 whitespace-nowrap">
                                        <span>Hari di laut</span>
                                        @include('report_analysis.partials.info', ['label' => 'hari di laut', 'text' => 'Jumlah laporan At Sea pada periode terpilih (satu laporan dihitung satu hari).'])
                                    </div>
                                </th>
                                <th class="py-3 pr-3 text-right whitespace-nowrap">Pelayaran</th>
                                <th class="py-3 pr-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 whitespace-nowrap">
                                        <span>Kecepatan (knot)</span>
                                        @include('report_analysis.partials.info', ['label' => 'kecepatan', 'text' => 'Nilai tengah (median) kecepatan dari laporan berlayar 20–25 jam.'])
                                    </div>
                                </th>
                                <th class="py-3 pr-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 whitespace-nowrap">
                                        <span>BBM M/E per NM (L)</span>
                                        @include('report_analysis.partials.info', ['label' => 'BBM M/E per NM', 'text' => 'BBM mesin utama (MFO + HSD) dibagi jarak tempuh dari laporan sah.'])
                                    </div>
                                </th>
                                <th class="py-3 pr-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 whitespace-nowrap">
                                        <span>MFO per 24 jam layar (L)</span>
                                        @include('report_analysis.partials.info', ['label' => 'MFO per 24 jam layar', 'text' => 'MFO yang terpakai per 24 jam berlayar, dirinci per mesin (M/E, A/E, boiler).'])
                                    </div>
                                </th>
                                <th class="py-3 pr-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 whitespace-nowrap">
                                        <span>HSD per hari (L)</span>
                                        @include('report_analysis.partials.info', ['label' => 'HSD per hari', 'text' => 'Rata-rata HSD mesin bantu (A/E, boiler, genset) per laporan harian.'])
                                    </div>
                                </th>
                                <th class="py-3 pl-3 pr-5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1 whitespace-nowrap">
                                        <span>Propeller Slip (%)</span>
                                        @include('report_analysis.partials.info', ['label' => 'Propeller Slip', 'text' => 'Nilai tengah (median) apparent propeller slip (%) dari laporan At Sea sah (speed 1–25 knot). Selisih dibandingkan terhadap median fleet yang sama.'])
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        @foreach([...\App\Services\VesselPassages::FLEETS, 'tanpa'] as $code)
                            @continue(! isset($groups[$code]))
                            <tbody>
                                <tr class="border-y border-gray-200 bg-slate-50/70"><th colspan="9" scope="colgroup" class="px-5 py-2 text-left text-xs font-semibold text-slate-800" data-group-label="{{ $fleetLabel($code) }}" data-group-count="{{ count($groups[$code]) }}">{{ $fleetLabel($code) }} · {{ count($groups[$code]) }} kapal</th></tr>
                                @foreach($groups[$code] as $row)
                                    @php
                                        $rowChange = $change($row);
                                        $rowFleetDiag = $fleetDiag($row);
                                        $fb = $row['fleet_benchmark'] ?? null;
                                        $rowIssues = array_keys(array_filter([
                                            'change' => ($rowChange['kind'] ?? null) === 'boros',
                                            'fleet' => $rowFleetDiag !== null,
                                            'valid' => $isLowValid($row),
                                        ]));
                                    @endphp
                                    <tr class="border-b border-gray-100 hover:bg-gray-50/80 transition-colors" data-issues="{{ implode(' ', $rowIssues) }}">
                                        <th scope="row" class="py-2.5 pl-5 pr-3 font-normal">
                                            <a class="font-semibold text-sky-700 hover:text-sky-800 hover:underline" href="{{ $vesselLink($row) }}">{{ $row['name'] }}</a>
                                            <span class="block text-xs text-gray-500">{{ $row['id'] }}@unless($row['in_master']) · belum terdaftar @endunless @if($hsdOnly($row['rates']))· <span data-hsd-vessel class="font-medium text-amber-700">Kapal HSD</span>@endif</span>
                                        </th>
                                        <td class="py-2.5 pr-3"><div class="flex flex-wrap gap-1">
                                            @if($rowChange)<span data-change="{{ $rowChange['kind'] }}" title="Pembandingnya hari lain kapal ini pada kecepatan/reefer yang sama." class="rounded-md {{ $rowChange['kind'] === 'boros' ? 'bg-amber-100 text-amber-800' : 'bg-teal-100 text-teal-800' }} px-2 py-0.5 text-xs font-medium">{{ $rowChange['text'] }}</span>@endif
                                            @if($rowFleetDiag)<span data-fleet-diag="{{ $rowFleetDiag['kind'] }}" title="{{ $rowFleetDiag['text'] }}" class="rounded-md bg-orange-100 px-2 py-0.5 text-xs font-medium text-orange-800">{{ $rowFleetDiag['badge'] }}</span>@endif
                                            @if($isLowValid($row))<span title="Kurang dari 80% laporan memiliki BBM dan jarak sah." class="rounded-md bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700">Hanya {{ $validPct($row) }}% laporan terpakai</span>@endif
                                            @if(!$rowChange && !$rowFleetDiag && !$isLowValid($row))<span class="text-xs text-gray-400">—</span>@endif
                                        </div></td>
                                        <td class="py-2.5 pr-3"><div class="flex items-center gap-2.5"><span aria-hidden="true" class="relative h-1.5 w-20 shrink-0 rounded-full bg-slate-100"><span class="absolute inset-y-0 left-0 rounded-full" style="width: {{ round(100 * $row['sea_days'] / $maxDays) }}%; background: #0284c7"></span></span><span class="w-9 text-right font-semibold tabular-nums">{{ $fmt($row['sea_days'], 0) }}</span></div></td>
                                        <td class="py-2.5 pr-3 text-right tabular-nums">{{ $fmt($row['passages'], 0) }}</td>
                                        <td class="py-2.5 pr-3 text-right tabular-nums">{{ $row['speed'] === null ? '—' : $fmt($row['speed']) }}</td>
                                        <td class="py-2.5 pr-3 text-right tabular-nums">{{ $meNm($row['rates']) }}@if($meSplit($row['rates']['per_nm'], $hsdOnly($row['rates'])) !== '')<span class="block whitespace-nowrap text-xs text-gray-500" data-me-split>{{ $meSplit($row['rates']['per_nm'], $hsdOnly($row['rates'])) }}</span>@endif</td>
                                        <td class="py-2.5 pr-3 text-right tabular-nums">@if($hsdOnly($row['rates'])){{ $noMfoCell }}@else{{ $rateNum($row['rates']['per_24h']['mfo'], 'mfo-24h') }}@if($engineParts($row['rates']['per_24h']['parts']) !== '')<span class="block whitespace-nowrap text-xs text-gray-500" data-mfo-split>{{ $engineParts($row['rates']['per_24h']['parts']) }}</span>@endif @endif</td>
                                        <td class="py-2.5 pr-3 text-right tabular-nums">{{ $rateNum($row['rates']['per_day']['hsd'], 'hsd-day') }}@if($engineParts($row['rates']['per_day']['parts']) !== '')<span class="block whitespace-nowrap text-xs text-gray-500" data-hsd-split>{{ $engineParts($row['rates']['per_day']['parts']) }}</span>@endif</td>
                                        <td class="py-2.5 pl-3 pr-5 text-right tabular-nums">
                                            @if(($row['prop_slip']['median'] ?? null) !== null)
                                                <span class="font-semibold {{ !empty($fb['slip_high']) ? 'text-orange-700' : '' }}" data-rate="prop-slip">{{ $fmt($row['prop_slip']['median'], 1) }}%</span>
                                                @if(($fb['fleet_slip_median'] ?? null) !== null && ($fb['slip_diff_pt'] ?? null) !== null)
                                                    <span class="block whitespace-nowrap text-xs {{ !empty($fb['slip_high']) ? 'font-medium text-orange-700' : 'text-gray-500' }}" data-slip-fleet>Fleet {{ $fmt($fb['fleet_slip_median'], 1) }}% ({{ ($fb['slip_diff_pt'] >= 0 ? '+' : '−').$fmt(abs($fb['slip_diff_pt']), 1) }} pt)</span>
                                                @endif
                                            @else
                                                <span class="text-gray-400">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
            </section>
            <script>
                (function () {
                    var buttons = document.querySelectorAll('[data-issue-filter]');
                    var clear = document.querySelector('[data-issue-clear]');
                    var note = document.querySelector('[data-table-note]');
                    if (!buttons.length || !note) { return; }
                    var allNote = note.textContent;
                    var apply = function (key) {
                        var shown = 0;
                        document.querySelectorAll('[data-fleet-table] tbody').forEach(function (group) {
                            var visible = 0;
                            group.querySelectorAll('tr[data-issues]').forEach(function (row) {
                                var on = !key || (' ' + row.dataset.issues + ' ').indexOf(' ' + key + ' ') >= 0;
                                row.hidden = !on;
                                visible += on ? 1 : 0;
                            });
                            var label = group.querySelector('[data-group-label]');
                            label.textContent = label.dataset.groupLabel + ' · ' + (key ? visible + ' dari ' + label.dataset.groupCount : label.dataset.groupCount) + ' kapal';
                            group.hidden = visible === 0;
                            shown += visible;
                        });
                        buttons.forEach(function (button) {
                            var on = button.dataset.issueFilter === key;
                            button.setAttribute('aria-pressed', on ? 'true' : 'false');
                            button.textContent = on ? 'Reset' : 'Filter';
                        });
                        clear.hidden = !key;
                        note.textContent = key ? shown + ' dari ' + note.dataset.total + ' kapal' : allNote;
                    };
                    buttons.forEach(function (button) {
                        button.addEventListener('click', function () { apply(button.getAttribute('aria-pressed') === 'true' ? null : button.dataset.issueFilter); });
                    });
                    clear.addEventListener('click', function () { apply(null); });
                })();
            </script>
        @endif
    @else
        @php
            $h = $vessel['headline'];
            $latest = $vessel['latest'];
            $whole = static fn ($value) => $value === null ? '—' : $fmt($value, $value == floor($value) ? 0 : 1);
            $coverage = $h['rates']['coverage'];
            $validPct = $coverage['reports'] > 0 ? round(100 * $coverage['valid'] / $coverage['reports']) : 0;
            $lowData = $coverage['reports'] > 0 && $coverage['valid'] < 0.8 * $coverage['reports'];
            $meType = \App\Services\FuelRates::meFuel($h['rates']);
            $ev = $evidence;
            $carbonMonth = static fn (string $month) => \Carbon\Carbon::parse($month.'-01')->locale('id');
            $monthName = static fn (string $month) => $carbonMonth($month)->translatedFormat('M Y');
            $noMfo = $h['rates']['per_24h']['reports'] > 0 && $h['rates']['per_24h']['mfo_l'] < 1;
            $hsdVessel = $hsdOnly($h['rates']);
            $colors = ['mfo' => '#0284c7', 'hsd' => '#f59e0b'];
            $washes = ['mfo' => 'rgba(2,132,199,0.09)', 'hsd' => 'rgba(245,158,11,0.12)'];
            $infoCache = [];
            $info = function (string $label, string $text) use (&$infoCache) {
                return $infoCache[$label."|".$text] ??= view('report_analysis.partials.info', compact('label', 'text'))->render();
            };
            $pattern = $ev['patterns'][0] ?? null;
            $monthRates = collect($vessel['months'])->keyBy('month');
            $reefersByMonth = collect($vessel['sea_rows'])->filter(fn ($row) => $row['fuel_ok'] && ($row['hsd_ok'] ?? true) && ($row['reefer_ok'] ?? true))
                ->groupBy(fn ($row) => substr($row['date'], 0, 7))->map(fn ($rows) => ['avg' => $rows->avg('reefers'), 'max' => $rows->max('reefers')]);
            $patternSpeed = $pattern['speed'] ?? null;
            $patternText = $pattern === null ? null : 'BBM M/E '.strtoupper($ev['me_fuel']).' tetap '.match ($pattern['code']) {
                'per_jam' => $fmt($pattern['value'], fmod($pattern['value'], 1) != 0 ? 1 : 0).' L per jam',
                'per_hari' => $fmt($pattern['value'], 0).' L per hari',
                default => 'sekitar '.$fmt($pattern['value'], 2).' L per NM',
            }.' di '.round(100 * $pattern['share']).'% dari '.$pattern['days'].' laporan berlayar 20–25 jam'.match (true) {
                $patternSpeed === null => '',
                $fmt($patternSpeed['low'], 1) === $fmt($patternSpeed['high'], 1) => ', pada kecepatan yang sama, '.$fmt($patternSpeed['low'], 1).' knot',
                default => ', padahal kecepatannya berubah antara '.$fmt($patternSpeed['low'], 1).' dan '.$fmt($patternSpeed['high'], 1).' knot',
            }.'.';
            $hsdChosen = $hsdSources ?? array_keys(\App\Services\FuelRates::HSD_SOURCES);
            $hsdParts = static fn (array $parts) => array_intersect_key($parts, array_flip($hsdChosen));
            $hsdLeftOut = array_values(array_diff_key(\App\Services\FuelRates::HSD_SOURCES, array_flip($hsdChosen)));
            $hsdSplit = match (true) {
                $hsdSources === null => $engineParts($h['rates']['per_day']['parts']),
                $hsdSources === [] => 'Pilih sedikitnya satu sumber HSD',
                default => implode(' + ', array_map(fn ($source) => \App\Services\FuelRates::HSD_SOURCES[$source].' '.$fmt($h['rates']['per_day']['parts'][$source] ?? 0, 0), $hsdChosen))
                    .' · '.implode(' dan ', $hsdLeftOut).' tidak dihitung',
            };
            $metrics = [
                'me_nm' => ['label' => 'BBM M/E per NM', 'unit' => 'L/NM', 'decimals' => \App\Services\VesselEvidence::DECIMALS['me_nm'], 'fuel' => $meType, 'chart' => $ev['months']['me_nm'],
                    'value' => $meNm($h['rates']), 'split' => $meSplit($h['rates']['per_nm'], $hsdVessel),
                    'help' => 'BBM mesin utama (MFO + HSD) dibagi jarak tempuh dari laporan sah.'],
                'mfo_24h' => ['label' => 'MFO per 24 jam layar', 'unit' => 'L', 'decimals' => \App\Services\VesselEvidence::DECIMALS['mfo_24h'], 'fuel' => 'mfo', 'chart' => $noMfo ? null : $ev['months']['mfo_24h'],
                    'value' => $rateNum($h['rates']['per_24h']['mfo'], 'mfo-24h'), 'split' => $engineParts($h['rates']['per_24h']['parts']),
                    'help' => 'MFO yang terpakai per 24 jam berlayar (M/E, A/E, boiler) dari laporan sah.'],
                'hsd_day' => ['label' => 'HSD per hari', 'unit' => $hsdSources === [] ? '' : 'L', 'decimals' => \App\Services\VesselEvidence::DECIMALS['hsd_day'], 'fuel' => 'hsd', 'chart' => $ev['months']['hsd_day'],
                    'value' => $rateNum($hsdSources === [] ? null : \App\Services\FuelRates::hsdDay($h['rates']['per_day'], $hsdSources), 'hsd-day'), 'split' => $hsdSplit,
                    'help' => 'Rata-rata HSD mesin bantu (A/E, boiler, genset) per laporan harian.'],
            ];
            if ($hsdVessel) {
                unset($metrics['mfo_24h']);
            }
            $plot = static function (array $chart) {
                $values = array_values(array_filter(array_column($chart['points'], 'value'), fn ($value) => $value !== null));
                $scale = \App\Services\ChartScale::ticks(max(0.0, min($chart['lower'], ...$values)), max($chart['upper'], ...$values));
                $top = fn (float $value) => round(100 - \App\Services\ChartScale::share($value, $scale['lo'], $scale['hi']), 2);
                $left = fn (int $i) => round(($i + 0.5) / count($chart['points']) * 100, 2);
                $line = \App\Services\ChartScale::path(array_map(fn ($point, $i) => $point['value'] === null ? null : [$left($i), $top($point['value'])],
                    $chart['points'], array_keys($chart['points'])));

                return $scale + compact('top', 'left', 'line');
            };
            $meaningOf = static fn (string $key, string $month, string $side) => $ev['meanings'][$key][$month] ?? ['kind' => 'sedikit', 'pct' => null, 'text' => 'di '.$side.' kisaran normal'];
            $kindShort = ['boros' => 'lebih boros', 'hemat' => 'lebih hemat', 'reefer' => 'reefer'];
            $signalParts = static function (string $key, array $chart, bool $long) use ($carbonMonth, $meaningOf, $ev, $fmt) {
                $name = fn (string $month, string $format = 'M Y') => $carbonMonth($month)->translatedFormat($long ? str_replace('M', 'F', $format) : $format);
                $groups = [];
                foreach ($chart['outside'] as $month => $side) {
                    $meaning = $meaningOf($key, $month, $side);
                    $previous = $groups === [] ? null : end($groups[array_key_last($groups)]);
                    if ($previous && $previous[2]['kind'] === $meaning['kind'] && $previous[1] === $side
                        && $carbonMonth($previous[0])->addMonthNoOverflow()->format('Y-m') === $month) {
                        $groups[array_key_last($groups)][] = [$month, $side, $meaning];
                    } else {
                        $groups[] = [[$month, $side, $meaning]];
                    }
                }
                $parts = [];
                foreach ($groups as $group) {
                    [$first, $last] = [$group[0], end($group)];
                    $months = $first === $last ? $name($first[0]) : (substr($first[0], 0, 4) === substr($last[0], 0, 4) ? $name($first[0], 'M') : $name($first[0])).'–'.$name($last[0]);
                    $value = $first === $last ? (collect($chart['points'])->firstWhere('month', $first[0])['value'] ?? null) : null;
                    $subject = $last[2]['kind'] !== 'kecepatan' ? '' : ($value === null ? 'angkanya '
                        : 'kapal memakai '.$fmt($value, $key === 'me_nm' ? 1 : 0).' '.['me_nm' => 'L/NM', 'mfo_24h' => 'L MFO per 24 jam', 'hsd_day' => 'L HSD per hari'][$key].', ');
                    $parts[] = ['side' => $last[1], 'kind' => $last[2]['kind'], 'text' => 'Pada '.$months.', '.$subject.$last[2]['text']];
                }
                foreach (array_unique(array_column(array_filter($ev['meanings'][$key] ?? [], fn ($meaning) => $meaning['kind'] === 'geser'), 'text')) as $text) {
                    $parts[] = ['side' => str_ends_with($text, 'naik') ? 'atas' : 'bawah', 'kind' => 'geser', 'text' => $text];
                }

                return $parts;
            };
            $withChart = array_filter($metrics, fn ($metric) => $metric['chart'] !== null);
            $selected = $hsdSources !== null ? 'hsd_day'
                : (array_key_first(array_filter($withChart, fn ($metric) => $metric['chart']['signals'] !== [])) ?? array_key_first($withChart) ?? 'me_nm');
            $rateAll = $h['rates'];
            $sameEachMonth = ' Titik bulanan memakai rumus yang sama, hanya dari laporan bulan itu.';
            $centerExplain = [
                'me_nm' => 'Rata-rata periode '.$fmt($rateAll['per_nm']['me']).' L/NM = angka di kartu: ('.$fmt($rateAll['per_nm']['me_mfo_l'], 0).' L MFO + '
                    .$fmt($rateAll['per_nm']['me_hsd_l'], 0).' L HSD mesin utama) ÷ '.$fmt($rateAll['per_nm']['me_miles']).' NM dari '.$rateAll['per_nm']['me_reports'].' laporan.'.$sameEachMonth,
                'mfo_24h' => 'Rata-rata periode '.$fmt($rateAll['per_24h']['mfo'], 0).' L = angka di kartu: '.$fmt($rateAll['per_24h']['mfo_l'], 0).' L MFO ÷ '
                    .$fmt($rateAll['per_24h']['hours']).' jam layar × 24, dari '.$rateAll['per_24h']['reports'].' laporan.'.$sameEachMonth,
                'hsd_day' => 'Rata-rata periode '.$fmt(\App\Services\FuelRates::hsdDay($rateAll['per_day'], $hsdSources), 0).' L = angka di kartu: '
                    .$fmt($hsdSources === null ? $rateAll['per_day']['hsd_l'] : array_sum($hsdParts($rateAll['per_day']['parts_l'])), 0)
                    .' L HSD '.($hsdSources === null ? 'mesin bantu' : implode(' dan ', array_map(fn ($source) => \App\Services\FuelRates::HSD_SOURCES[$source], $hsdChosen))).' ÷ '
                    .$rateAll['per_day']['reports'].' laporan (satu laporan dihitung satu hari).'.$sameEachMonth,
            ];
            $enough = static fn (array $block) => $block['reports'] >= \App\Services\VesselEvidence::MIN_MONTH_REPORTS;
            $monthValue = static fn (string $metric, array $rates) => match ($metric) {
                'me_nm' => $rates['per_nm']['me_reports'] >= \App\Services\VesselEvidence::MIN_MONTH_REPORTS ? $rates['per_nm']['me'] : null,
                'mfo_24h' => $enough($rates['per_24h']) ? $rates['per_24h']['mfo'] : null,
                default => $enough($rates['per_day']) && $hsdSources !== [] ? \App\Services\FuelRates::hsdDay($rates['per_day'], $hsdSources) : null,
            };
            $arrow = ['atas' => 'M12 5l8 13H4z', 'bawah' => 'M12 19l8-13H4z'];
            $eligible = static fn (string $metric, array $rates) => match ($metric) {
                'me_nm' => $rates['per_nm']['me_reports'], 'mfo_24h' => $rates['per_24h']['reports'], default => $rates['per_day']['reports'],
            };
            $emptyMonths = collect(\Carbon\CarbonPeriod::create(\Carbon\Carbon::parse($start)->startOfMonth(), '1 month', \Carbon\Carbon::parse($end)->startOfMonth()))
                ->map(fn ($date) => $date->format('Y-m'))->diff(array_column($vessel['months'], 'month'))->map($monthName)->values()->all();
        @endphp

        {{-- 1. Header & Ringkasan Kapal --}}
        <section aria-labelledby="vessel-title" class="rounded-lg border border-gray-200 bg-white" data-vessel-header>
            <div class="space-y-2.5 border-b border-gray-200 bg-gray-50/70 px-5 py-4 rounded-t-lg">
                <div class="flex items-center justify-between gap-3">
                    <nav aria-label="Jejak halaman" class="flex items-center gap-1.5 text-xs text-gray-500">
                        <a class="font-semibold text-sky-700 hover:underline" href="{{ route('report.analysis', $period + array_filter(['fleet' => $fleetFilter])) }}">Semua kapal</a>
                        <span aria-hidden="true">/</span>
                        <span class="font-medium text-gray-700">{{ $vessel['fleet'] ? 'Fleet '.$vessel['fleet'] : 'Tanpa fleet' }}</span>
                    </nav>
                    <details class="relative" data-calc="vessel">
                        <summary class="{{ $infoBtnSummary }}" title="Info rumus ringkasan kapal">{!! $infoBtnIcon !!}<span class="sr-only">Info rumus ringkasan kapal</span></summary>
                        <ul class="{{ $popoverPanel }} space-y-2">
                            <li><strong>Pelayaran ({{ $fmt($h['passages'], 0) }}):</strong> rangkaian laporan At Sea berurutan pada rute yang sama ({{ $h['complete_passages'] }} pelayaran lengkap).</li>
                            <li><strong>Hari di laut ({{ $fmt($h['sea_days'], 0) }}):</strong> jumlah laporan At Sea dalam periode terpilih (1 laporan = 1 hari).</li>
                            <li><strong>Kecepatan:</strong> {{ $h['speed_values'] === [] ? 'belum tersedia (butuh laporan 20–25 jam yang sah).' : 'nilai tengah (median) '.$fmt($h['speed'], 2).' knot dari '.count($h['speed_values']).' laporan berlayar 20–25 jam.' }}</li>
                            <li data-pattern-check><strong>Angka BBM M/E tetap:</strong> @if($pattern)
                                    {{ $patternText }} <a class="font-semibold text-sky-700 underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vesselId] + $period) }}#angka-kru">Lihat laporan aslinya di Pemeriksaan data</a>
                                @elseif($ev['full_days'] < \App\Services\VesselEvidence::MIN_FULL_DAYS)
                                    Belum cukup data (laporan berlayar 20–25 jam baru {{ $ev['full_days'] }} (perlu {{ \App\Services\VesselEvidence::MIN_FULL_DAYS }})).
                                @else
                                    Tidak ditemukan. Yang diperiksa {{ $ev['full_days'] }} laporan berlayar 20–25 jam.
                                @endif</li>
                        </ul>
                    </details>
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <h2 id="vessel-title" class="text-xl font-bold tracking-tight text-gray-900">{{ $vessels[$vesselId] ?? $vesselId }}</h2>
                    <span class="rounded-md border border-gray-300 bg-white px-2 py-0.5 font-mono text-xs font-semibold text-gray-700">{{ $vesselId }}</span>
                    @if($hsdVessel)<span data-hsd-vessel title="Kapal ini hanya memakai HSD pada periode ini." class="rounded-md bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Kapal HSD</span>@endif
                    @php
                        $vesselEndDate = ($latest !== [] && $latest[0]->report_date >= \Carbon\Carbon::parse($start)->toDateString()) ? $latest[0]->report_date : $end;
                    @endphp
                    <span class="text-xs text-gray-500" data-vessel-date-range>{{ $day($start) }} – {{ $day($vesselEndDate) }}</span>
                </div>
                <ul aria-label="Kualitas data" class="flex flex-wrap gap-2 text-xs">
                    <li data-quality="valid" class="inline-flex h-6 items-center gap-1.5 rounded-md px-2.5 {{ $lowData ? 'bg-amber-100 font-semibold text-amber-800' : 'bg-emerald-50 font-medium text-emerald-800 border border-emerald-200' }}"
                        title="Persentase laporan yang BBM dan jaraknya sah.">
                        @unless($lowData)<i class="fas fa-check text-[10px] text-emerald-600"></i>@endunless
                        {{ $lowData ? 'Hanya '.$validPct.'% laporan terpakai' : $validPct.'% laporan terpakai' }}
                    </li>
                    @if($h['incomplete'] > 0)
                        <li data-quality="incomplete" class="inline-flex h-6 items-center rounded-md border border-gray-200 bg-white px-2.5 text-gray-600" title="Pelayaran yang terpotong batas periode atau jeda laporan.">{{ $fmt($h['incomplete'], 0) }} pelayaran tidak lengkap</li>
                    @endif
                    @if($h['noted_rows'] > 0)
                        <li><a data-quality="notes" href="{{ route('report.analysis.checks', ['vessel_id' => $vesselId] + $period) }}" class="inline-flex h-6 items-center gap-1.5 rounded-md border border-sky-200 bg-sky-50 px-2.5 font-medium text-sky-700 hover:bg-sky-100 transition-colors"
                               title="Lihat rincian laporan bercatatan di Pemeriksaan data">{{ $fmt($h['noted_rows'], 0) }} laporan bercatatan &rarr;</a></li>
                    @endif
                </ul>
            </div>
            <dl class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-[repeat(4,minmax(0,1fr))_minmax(0,1.4fr)]">
                <div class="rounded-lg border border-gray-200 border-l-4 border-l-slate-700 bg-slate-50/60 p-3.5">
                    <dt class="text-xs font-medium text-slate-600">Pelayaran</dt>
                    <dd class="mt-1 text-2xl font-bold tabular-nums text-slate-900">{{ $fmt($h['passages'], 0) }}</dd>
                    <dd class="mt-0.5 text-xs text-slate-500">di {{ $fmt($h['routes'], 0) }} rute{{ $h['complete_passages'] < $h['passages'] ? ' · '.$h['complete_passages'].' lengkap' : '' }}</dd>
                </div>
                <div class="rounded-lg border border-gray-200 border-l-4 border-l-sky-600 bg-sky-50/30 p-3.5" title="Jumlah laporan At Sea dan total jam berlayar (steam time).">
                    <dt class="text-xs font-medium text-sky-800">Hari di laut</dt>
                    <dd class="mt-1 text-2xl font-bold tabular-nums text-slate-900">{{ $fmt($h['sea_days'], 0) }}</dd>
                    <dd class="mt-0.5 text-xs text-slate-500">{{ $h['sea_hours'] !== null ? $fmt($h['sea_hours']).' jam berlayar' : ($h['hours_used_rows'] ? $fmt($h['sea_hours_known']).' jam terbaca ('.$h['hours_used_rows'].'/'.$h['sea_days'].')' : 'jam berlayar belum lengkap') }}</dd>
                </div>
                <div class="rounded-lg border border-gray-200 border-l-4 border-l-indigo-600 bg-indigo-50/30 p-3.5">
                    <dt class="text-xs font-medium text-indigo-800">Jarak</dt>
                    @if($h['distance_used_rows'] === 0)
                        <dd class="mt-1 text-2xl font-bold text-slate-900">—</dd>
                        <dd class="mt-0.5 text-xs text-slate-500">belum ada jarak sah</dd>
                    @else
                        <dd class="mt-1 text-2xl font-bold tabular-nums text-slate-900"><span data-total="nm">{{ $fmt($h['sea_nm_known'], 0) }}</span> <span class="text-xs font-semibold text-slate-500">NM</span></dd>
                        <dd class="mt-0.5 text-xs text-slate-500">{{ $h['distance_used_rows'] < $h['sea_days'] ? $h['distance_used_rows'].' dari '.$h['sea_days'].' laporan sah' : 'total jarak At Sea' }}</dd>
                    @endif
                </div>
                <div class="rounded-lg border border-gray-200 border-l-4 border-l-emerald-600 bg-emerald-50/30 p-3.5">
                    <dt class="text-xs font-medium text-emerald-800">Kecepatan</dt>
                    <dd class="mt-1 text-2xl font-bold tabular-nums text-slate-900">{{ $h['speed'] === null ? '—' : $fmt($h['speed']) }} @if($h['speed'] !== null)<span class="text-xs font-semibold text-slate-500">knot</span>@endif</dd>
                    <dd class="mt-0.5 text-xs text-slate-500">{{ $h['speed'] === null ? 'belum ada kecepatan sah' : 'median dari '.count($h['speed_values']).' laporan 20–25 jam' }}</dd>
                </div>
                <div class="rounded-lg border border-gray-200 bg-gray-50/60 p-3.5">
                    @if($latest === [])
                        <dt class="text-xs font-medium text-gray-500">Laporan terakhir</dt>
                        <dd class="mt-1 text-sm text-gray-500">belum ada laporan</dd>
                    @else
                        <dt class="text-xs font-medium text-gray-500">Laporan terakhir · {{ $day($latest[0]->report_date) }}</dt>
                        @foreach($latest as $report)
                            <dd class="mt-1 text-sm font-semibold leading-snug text-gray-900">{{ $report->session_type === 'sea' ? 'Di laut, '.$report->departure.' → '.$report->destination : 'Di pelabuhan'.($report->position ? ', '.$report->position : '') }}</dd>
                            <dd class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-gray-700">
                                @foreach(($hsdVessel && (float) $report->rob_mfo <= 0 ? ['hsd' => 'Sisa HSD'] : ['mfo' => 'Sisa MFO', 'hsd' => 'HSD']) as $fuel => $label)
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap"><span aria-hidden="true" class="h-2 w-2 rounded-sm" style="background: {{ $colors[$fuel] }}"></span>@if($report->{'rob_'.$fuel.'_odd'}){{ $label }} {{ $fmt($report->{'rob_'.$fuel}) }} <span class="rounded bg-amber-100 px-1.5 text-[11px] font-semibold text-amber-800" title="Angka jauh di luar kebiasaan sisa {{ strtoupper($fuel) }} kapal ini.">perlu dicek</span>@else{{ $label }} <strong class="tabular-nums">{{ $fmt($report->{'rob_'.$fuel}, 0) }}</strong> L @if($report->{'rob_'.$fuel.'_thousands'})<span class="rounded bg-sky-50 px-1 text-[11px] font-medium text-sky-700" title="Dikonversi dari satuan m³ ({{ $fmt($report->{'rob_'.$fuel.'_written'}) }}).">×1.000</span>@endif @endif</span>
                                @endforeach
                            </dd>
                        @endforeach
                    @endif
                </div>
            </dl>
        </section>

        {{-- 2. Konsumsi BBM --}}
        <section aria-labelledby="bbm-title" class="rounded-lg border border-gray-200 bg-white" data-fuel-card>
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
                <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                    <h2 id="bbm-title" class="text-sm font-semibold text-gray-900">Konsumsi BBM</h2>
                    @if($h['rates']['total']['reports'] > 0)
                        <p class="flex flex-wrap items-baseline gap-x-3 text-xs text-gray-600" title="Jumlah BBM dari {{ $h['rates']['total']['reports'] }} laporan At Sea yang BBM-nya sah.">Total di laut:
                            @foreach(($hsdVessel ? ['hsd' => 'HSD'] : ['mfo' => 'MFO', 'hsd' => 'HSD']) as $fuel => $fuelName)
                                <span class="inline-flex items-baseline gap-1"><span aria-hidden="true" class="h-2 w-2 self-center rounded-sm" style="background: {{ $colors[$fuel] }}"></span>{{ $fuelName }} <strong class="font-semibold tabular-nums text-gray-900" data-total="{{ $fuel }}">{{ $fmt($h['rates']['total'][$fuel.'_l'], 0) }}</strong> L</span>
                            @endforeach
                        </p>
                    @endif
                    @if($h['rates']['total']['switched'] > 0)
                        @php
                            $otherFuel = $meType === 'mfo' ? 'HSD' : 'MFO';
                            $switchDays = collect($vessel['sea_rows'])->where('fuel_ok', true)->where('me_switched', true)->map(fn ($row) => $day($row['date']))->implode(', ');
                        @endphp
                        <span data-switched="{{ $h['rates']['total']['switched'] }}" class="rounded border border-gray-200 bg-white px-2 py-0.5 text-xs font-medium text-gray-700"
                              title="Pada {{ $switchDays }}, mesin utama terutama memakai {{ $otherFuel }}. BBM hari itu tetap masuk total di laut dan BBM M/E per NM.">Mesin utama pakai {{ $otherFuel }} di {{ $h['rates']['total']['switched'] }} laporan</span>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    @can('admin-access')
                        <button type="button" onclick="openApplyBaselineModal()"
                                class="inline-flex items-center gap-1.5 rounded-md bg-sky-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-sky-700 transition-colors"
                                title="Terapkan hasil analisis kecepatan dan konsumsi BBM ke Static Baseline kapal ini">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                                <path d="M7.707 10.293a1 1 0 10-1.414 1.414l3 3a1 1 0 001.414 0l3-3a1 1 0 00-1.414-1.414L11 11.586V6a1 1 0 10-2 0v5.586l-1.293-1.293z" />
                                <path d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1z" />
                            </svg>
                            Terapkan ke Baseline Management
                        </button>
                    @endcan
                    <details class="relative" data-calc="fuel">
                        <summary class="{{ $infoBtnSummary }}" title="Info rumus konsumsi BBM">{!! $infoBtnIcon !!}<span class="sr-only">Info rumus konsumsi BBM</span></summary>
                        <ul class="{{ $popoverPanel }} space-y-2">
                            @include('report_analysis.partials.rate_calc', ['rates' => $h['rates'], 'meType' => $meType, 'hsdSources' => $hsdSources])
                            <li><strong>Kisaran normal:</strong> pita variasi wajar bulanan kapal ini (tersedia bila ada minimal {{ \App\Services\VesselEvidence::MIN_MONTHS }} bulan laporan sah). Titik di luar pita dibandingkan dengan hari lain kapal ini pada kecepatan atau jumlah reefer yang setara.</li>
                        </ul>
                    </details>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 px-5 pt-4 md:grid-cols-3">
                @foreach($metrics as $key => $metric)
                    @php
                        $chart = $metric['chart'];
                        $geo = $chart ? $plot($chart) : null;
                        $parts = $chart ? $signalParts($key, $chart, false) : [];
                        $parts = array_values(array_merge(array_slice(array_filter($parts, fn ($part) => $part['kind'] !== 'geser'), -1),
                            array_filter($parts, fn ($part) => $part['kind'] === 'geser')));
                        $tone = ['boros' => 'bg-amber-100 text-amber-800', 'sedikit' => 'bg-amber-100 text-amber-800', 'geser' => 'bg-amber-100 text-amber-800',
                            'hemat' => 'bg-teal-100 text-teal-800'][$parts[0]['kind'] ?? ''] ?? 'bg-gray-100 text-gray-700';
                        $lastIndex = $chart ? array_key_last(array_filter($chart['points'], fn ($point) => $point['value'] !== null)) : null;
                    @endphp
                    <button type="button" data-tile="{{ $key }}" aria-pressed="{{ $key === $selected ? 'true' : 'false' }}" title="{{ $metric['help'] }}"
                            class="flex flex-col gap-2 rounded-lg border border-gray-200 px-4 pb-3.5 pt-3.5 text-left text-gray-900 overflow-hidden">
                        <span class="flex items-center gap-2 text-xs font-semibold text-gray-700"><span aria-hidden="true" class="h-1 w-3 rounded" style="background: {{ $colors[$metric['fuel']] }}"></span>{{ $metric['label'] }}@if($key === 'hsd_day')<span class="font-normal text-gray-500" data-hsd-day-scope>(semua laporan di laut)</span>@endif</span>
                        <span class="flex items-baseline gap-1.5"><span class="text-2xl font-bold leading-8 tracking-tight tabular-nums">{{ $metric['value'] }}</span><span class="text-xs font-medium text-gray-500">{{ $metric['unit'] }}</span></span>
                        @if(! empty($metric['split']))<span class="-mt-1 text-xs text-gray-500" {{ ['me_nm' => 'data-me-split', 'mfo_24h' => 'data-mfo-split', 'hsd_day' => 'data-hsd-split'][$key] }}>{{ $metric['split'] }}</span>@endif
                        @if($geo)
                            <span class="relative my-0.5 block w-full" style="height: 36px" data-sparkline>
                                <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible"><path d="{{ $geo['line'] }}" fill="none" stroke="#94a3b8" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/></svg>
                                @foreach($chart['points'] as $i => $point)
                                    @if($point['value'] !== null && (isset($chart['outside'][$point['month']]) || $i === $lastIndex))
                                        <span aria-hidden="true" class="absolute h-[7px] w-[7px] -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white" style="left: {{ ($geo['left'])($i) }}%; top: {{ max(10, min(90, ($geo['top'])($point['value']))) }}%; background: {{ isset($chart['outside'][$point['month']]) ? '#b45309' : $colors[$metric['fuel']] }}"></span>
                                    @endif
                                @endforeach
                            </span>
                        @endif
                        <span class="flex flex-wrap gap-1.5">
                            @if($key === 'mfo_24h' && $noMfo)
                                <span data-tile-status="none" class="text-xs leading-5 text-gray-500">Tidak ada MFO di laporan berlayar sah</span>
                            @elseif($key === 'hsd_day' && $hsdSources === [])
                            @elseif($chart === null)
                                <span data-tile-status="few" class="text-xs leading-5 text-gray-500" title="Kisaran normal membutuhkan minimal {{ \App\Services\VesselEvidence::MIN_MONTHS }} bulan laporan sah.">Belum cukup bulan untuk dibandingkan</span>
                            @elseif($parts !== [])
                                <span data-tile-status="signal" data-meaning="{{ $parts[0]['kind'] }}" class="inline-flex items-center gap-1.5 rounded {{ $tone }} px-2 py-0.5 text-xs font-semibold">
                                    @if(in_array($parts[0]['kind'], ['boros', 'hemat', 'sedikit', 'geser'], true))<svg aria-hidden="true" viewBox="0 0 24 24" class="h-2.5 w-2.5 shrink-0" fill="currentColor"><path d="{{ $arrow[$parts[0]['side']] }}"/></svg>@endif<span>{{ implode('. ', array_column($parts, 'text')) }}</span></span>
                            @else
                                <span data-tile-status="calm" class="text-xs leading-5 text-emerald-700">Semua bulan dalam kisaran normal</span>
                            @endif
                        </span>
                    </button>
                @endforeach
            </div>

            <div class="px-5 pb-5 pt-5">
                @foreach($metrics as $key => $metric)
                    @php
                        $chart = $metric['chart'];
                        $color = $colors[$metric['fuel']];
                    @endphp
                    <div data-month-chart="{{ $key }}" @if($key !== $selected) hidden @endif>
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 space-y-1">
                                <h3 class="text-sm font-semibold text-gray-900">{{ $metric['label'] }}, rata-rata tiap bulan ({{ ['me_nm' => 'L/NM', 'mfo_24h' => 'L per 24 jam', 'hsd_day' => 'L per hari'][$key] }})</h3>
                                @if($chart)
                                    @php $long = $signalParts($key, $chart, true); @endphp
                                    <p class="text-xs text-gray-600" data-month-insight>{{ $long === [] ? 'Semua bulan dalam kisaran normal.' : implode('. ', array_map(fn ($text, $i) => $i > 0 && str_starts_with($text, 'Pada ') ? 'Kemudian, p'.substr($text, 1) : $text, array_column($long, 'text'), array_keys($long))).'.' }}</p>
                                @endif
                            </div>
                            <div role="group" aria-label="Tampilan angka per bulan" class="inline-flex gap-0.5 rounded-md border border-gray-200 bg-gray-100 p-0.5">
                                <button type="button" data-view-toggle="grafik" aria-pressed="true" class="min-h-[32px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Grafik</button>
                                <button type="button" data-view-toggle="tabel" aria-pressed="false" class="min-h-[32px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Tabel</button>
                            </div>
                        </div>
                        @if($key === 'hsd_day')
                            <form method="GET" action="{{ route('report.analysis') }}" class="mt-3 flex flex-wrap items-center gap-1.5" aria-label="Sumber HSD per hari" data-hsd-filter>
                                @foreach(array_filter(['vessel_id' => $vesselId, 'start_date' => $start, 'end_date' => $end, 'fleet' => $fleetFilter, 'sim_speed' => $sim['sim_speed'] ?? null, 'sim_route' => $sim['sim_route'] ?? null]) as $name => $value)
                                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                @endforeach
                                <span class="mr-1 text-xs font-semibold text-gray-600">Sumber HSD:</span>
                                @foreach(\App\Services\FuelRates::HSD_SOURCES as $source => $sourceName)
                                    @php
                                        $on = in_array($source, $hsdChosen, true);
                                        $next = $on ? array_values(array_diff($hsdChosen, [$source])) : array_values(array_intersect(array_keys(\App\Services\FuelRates::HSD_SOURCES), [...$hsdChosen, $source]));
                                        $sourceLitres = $fmt($h['rates']['per_day']['parts'][$source] ?? 0, 0);
                                    @endphp
                                    <button type="submit" name="hsd" value="{{ $next === [] ? 'none' : implode(',', $next) }}" aria-pressed="{{ $on ? 'true' : 'false' }}" data-hsd-source="{{ $source }}"
                                            title="{{ ucfirst($sourceName) }}: {{ $sourceLitres }} L HSD per hari."
                                            class="inline-flex min-h-[30px] items-center gap-1.5 rounded-md border px-2.5 text-xs font-semibold transition-colors {{ $on ? 'border-sky-600 bg-sky-600 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-sky-500' }}">
                                        @if($on)<i class="fas fa-check text-[10px]"></i>@endif
                                        {{ ucfirst($sourceName) }} <span class="font-normal tabular-nums {{ $on ? 'text-sky-100' : 'text-gray-500' }}">{{ $sourceLitres }} L</span>
                                    </button>
                                @endforeach
                                @if(count($hsdChosen) < count(\App\Services\FuelRates::HSD_SOURCES))<a href="{{ route('report.analysis', array_filter(['vessel_id' => $vesselId, 'start_date' => $start, 'end_date' => $end, 'fleet' => $fleetFilter, 'sim_speed' => $sim['sim_speed'] ?? null, 'sim_route' => $sim['sim_route'] ?? null])) }}" data-hsd-all class="ml-1 text-xs font-semibold text-sky-700 hover:underline">Pilih semua</a>@endif
                                @if($hsdChosen !== [])<button type="submit" name="hsd" value="none" class="ml-1 text-xs font-semibold text-gray-500 hover:text-red-700 hover:underline">Kosongkan</button>@endif
                            </form>
                        @endif
                        <div data-view="grafik">
                            @if($chart)
                                @php
                                    $geo = $plot($chart);
                                    $lastOutside = array_key_last($chart['outside']);
                                    $calloutIndex = $lastOutside === null ? null : array_search($lastOutside, array_column($chart['points'], 'month'), true);
                                    $thin = collect($vessel['months'])->filter(fn ($month) => $monthValue($key, $month['rates']) === null)
                                        ->map(fn ($month) => $monthName($month['month']).' ('.$month['rates']['coverage']['reports'].' laporan)')->implode(', ');
                                    $bandTop = ($geo['top'])(min($chart['upper'], $geo['hi']));
                                    $bandBottom = ($geo['top'])(max($chart['lower'], $geo['lo']));
                                    $chartMinWidth = max(560, count($chart['points']) * 56);
                                @endphp
                                <ul aria-label="Keterangan grafik" class="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-600" data-center-explain title="{{ $centerExplain[$key] }}">
                                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-0.5 w-4 rounded" style="background: {{ $color }}"></span>Per bulan</li>
                                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="w-4 border-t border-gray-500"></span>Rata-rata periode {{ $fmt($chart['center'], $metric['decimals']) }} {{ $metric['unit'] }}</li>
                                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-4 rounded-sm" style="background: {{ $washes[$metric['fuel']] }}"></span>Kisaran normal {{ $fmt(max(0, $chart['lower']), $metric['decimals']) }}–{{ $fmt($chart['upper'], $metric['decimals']) }} {{ $metric['unit'] }}</li>
                                    @if($chart['outside'])<li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-2.5 rounded-full" style="background: #b45309"></span>Bulan di luar kisaran normal</li>@endif
                                </ul>
                                {{-- Container dengan overflow-x-auto + dimensi eksplisit agar grafik selalu tampil dan aman untuk rentang 1–2 tahun --}}
                                <div class="mt-2 overflow-x-auto pb-1">
                                    <div class="maritime-chart-wrap" style="height: 344px; min-width: {{ $chartMinWidth }}px">
                                        <div class="maritime-chart-plot">
                                            <span aria-hidden="true" data-axis="{{ $key }}-y" class="absolute -top-9 right-[calc(100%+8px)] whitespace-nowrap text-[11px] font-medium text-gray-500">{{ ['me_nm' => 'L/NM', 'mfo_24h' => 'L per 24 jam', 'hsd_day' => 'L per hari'][$key] }}</span>
                                            <span aria-hidden="true" data-axis="{{ $key }}-x" class="absolute right-[calc(100%+8px)] top-[calc(100%+10px)] text-[11px] leading-[15px] text-gray-500">Bulan</span>
                                            @foreach($geo['ticks'] as $tick)
                                                <span aria-hidden="true" class="absolute inset-x-0 h-px bg-gray-100" style="top: {{ ($geo['top'])($tick) }}%"></span>
                                                <span aria-hidden="true" class="absolute right-[calc(100%+8px)] -translate-y-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="top: {{ ($geo['top'])($tick) }}%">{{ $fmt($tick, $tick == floor($tick) ? 0 : 1) }}</span>
                                            @endforeach
                                            <span aria-hidden="true" data-band style="top: {{ $bandTop }}%; height: {{ round($bandBottom - $bandTop, 2) }}%; background: {{ $washes[$metric['fuel']] }}" class="absolute inset-x-0"></span>
                                            <span aria-hidden="true" class="absolute inset-x-0 border-t border-dashed border-gray-400" style="top: {{ ($geo['top'])($chart['center']) }}%"></span>
                                            <span aria-hidden="true" class="absolute left-[calc(100%+8px)] w-24 -translate-y-1/2 text-[11px] leading-tight text-gray-600 max-sm:hidden" style="top: {{ ($geo['top'])($chart['center']) }}%">rata-rata<br><strong class="font-semibold text-gray-900">{{ $fmt($chart['center'], $metric['decimals']) }} {{ $metric['unit'] }}</strong></span>
                                            <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible"><path d="{{ $geo['line'] }}" fill="none" stroke="{{ $color }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/></svg>
                                            @foreach($chart['points'] as $i => $point)
                                                @continue($point['value'] === null)
                                                @php
                                                    $signal = $chart['outside'][$point['month']] ?? null;
                                                    $thinPoint = isset($monthRates[$point['month']]) && $eligible($key, $monthRates[$point['month']]['rates']) < 5;
                                                @endphp
                                                <span data-point="{{ $point['month'] }}" data-value="{{ $fmt($point['value'], $metric['decimals'] + 1) }}"@if($thinPoint) data-thin @endif @if($signal) data-outside="{{ $signal }}" @endif
                                                      title="{{ $monthName($point['month']) }}: {{ $fmt($point['value'], $metric['decimals']) }} {{ $metric['unit'] }}{{ $key === 'me_nm' && isset($monthRates[$point['month']]) ? ' ('.$meSplit($monthRates[$point['month']]['rates']['per_nm'], $hsdVessel).')' : '' }}{{ $key !== 'me_nm' && isset($monthRates[$point['month']]) && ($pointParts = $engineParts($key === 'mfo_24h' ? $monthRates[$point['month']]['rates']['per_24h']['parts'] : $hsdParts($monthRates[$point['month']]['rates']['per_day']['parts']))) !== '' ? ' ('.$pointParts.')' : '' }}{{ isset($monthRates[$point['month']]) ? ' · dari '.$eligible($key, $monthRates[$point['month']]['rates']).' laporan' : '' }}{{ $signal ? ' · '.$meaningOf($key, $point['month'], $signal)['text'] : '' }}{{ $key === 'hsd_day' && isset($reefersByMonth[$point['month']]) ? ($reefersByMonth[$point['month']]['max'] > 0 ? ' · reefer rata-rata '.$fmt($reefersByMonth[$point['month']]['avg'], 0).', paling banyak '.$reefersByMonth[$point['month']]['max'] : ' · tanpa reefer') : '' }}"
                                                      style="left: {{ ($geo['left'])($i) }}%; top: {{ ($geo['top'])($point['value']) }}%; {{ $thinPoint ? 'background: #fff; box-shadow: inset 0 0 0 2px '.($signal ? '#b45309' : $color) : 'background: '.($signal ? '#b45309' : $color) }}"
                                                      class="absolute -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white {{ $signal ? 'h-3 w-3 z-10' : 'h-[9px] w-[9px]' }}"></span>
                                            @endforeach
                                            @if($calloutIndex !== false && $calloutIndex !== null)
                                                @php
                                                    $calloutPoint = $chart['points'][$calloutIndex];
                                                    $calloutSide = $chart['outside'][$lastOutside];
                                                    [$calloutLeft, $calloutTop] = [($geo['left'])($calloutIndex), ($geo['top'])($calloutPoint['value'])];
                                                    // Penempatan adaptif agar callout tidak pernah keluar dari batas kiri/kanan/atas card
                                                    $calloutX = $calloutLeft <= 22 ? '0%' : ($calloutLeft >= 78 ? '-100%' : '-50%');
                                                    $calloutY = (($calloutSide === 'atas' && $calloutTop >= 22) || ($calloutSide === 'bawah' && $calloutTop > 72))
                                                        ? 'calc(-100% - 12px)'
                                                        : '12px';
                                                    $calloutShift = $calloutX.', '.$calloutY;
                                                @endphp
                                                <span class="absolute z-20 flex max-w-[14rem] flex-col items-center rounded-md border border-amber-300 bg-white/95 px-2.5 py-1 text-center shadow-sm sm:max-w-[17rem]"
                                                      style="left: {{ $calloutLeft }}%; top: {{ $calloutTop }}%; transform: translate({{ $calloutShift }})">
                                                    <strong class="text-xs font-semibold leading-4 tabular-nums text-gray-900">{{ $fmt($calloutPoint['value'], $metric['decimals']) }} {{ $metric['unit'] }}</strong>
                                                    <span class="text-[11px] font-medium leading-tight text-amber-800 break-words" data-callout>{{ $monthName($lastOutside) }} · {{ ($calloutMeaning = $meaningOf($key, $lastOutside, $calloutSide))['kind'] === 'kecepatan' ? 'kapal lebih '.(str_contains($calloutMeaning['text'], 'lebih lambat') ? 'lambat' : 'cepat') : $calloutMeaning['text'] }}</span>
                                                </span>
                                            @endif
                                            @foreach($chart['points'] as $i => $point)
                                                <span aria-hidden="true" class="absolute top-[calc(100%+10px)] flex -translate-x-1/2 flex-col items-center whitespace-nowrap text-[11px] leading-[15px] {{ $point['value'] === null ? 'text-gray-400' : 'text-gray-600' }}" style="left: {{ ($geo['left'])($i) }}%"><span class="max-sm:hidden">{{ $carbonMonth($point['month'])->translatedFormat('M') }}</span><span class="sm:hidden">{{ mb_substr($carbonMonth($point['month'])->translatedFormat('M'), 0, 1) }}</span><span class="text-[10px] text-gray-400">{{ $i === 0 || str_ends_with($point['month'], '-01') ? substr($point['month'], 0, 4) : ' ' }}</span><span class="pt-0.5 text-xs font-semibold tabular-nums text-gray-900" data-month-value="{{ $point['month'] }}">{{ $fmt($point['value'], $metric['decimals']) }}</span>@if($point['value'] !== null && isset($monthRates[$point['month']]) && $eligible($key, $monthRates[$point['month']]['rates']) < 5)<span class="text-[10px] text-gray-500" data-month-thin>{{ $eligible($key, $monthRates[$point['month']]['rates']) }} laporan</span>@endif</span>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                                @if($thin !== '' || $emptyMonths !== [])
                                    <p class="mt-1.5 text-xs text-gray-500">@if($thin !== '')Tidak ada titik untuk {{ $thin }}, karena laporannya tidak punya angka yang sah.@endif @if($emptyMonths !== [])Tidak ada titik untuk {{ implode(', ', $emptyMonths) }}, karena tidak ada laporan At Sea di bulan itu.@endif</p>
                                @endif
                            @elseif($key === 'mfo_24h' && $noMfo)
                                <p class="mt-3 text-sm text-gray-500">Grafik MFO tidak ditampilkan karena kapal ini tidak memakai MFO.</p>
                            @elseif($key === 'hsd_day' && $hsdSources === [])
                                <p class="mt-3 text-sm text-gray-500">Tidak ada sumber HSD yang dipilih. Pilih A/E, boiler, atau genset untuk menghitung HSD per hari.</p>
                            @else
                                <p class="mt-3 text-sm text-gray-500">Grafik bulanan membutuhkan minimal {{ \App\Services\VesselEvidence::MIN_MONTHS }} bulan laporan sah. Perlebar rentang tanggal, atau lihat angkanya pada tampilan Tabel.</p>
                            @endif
                        </div>
                    </div>
                @endforeach
                <div data-view="tabel" hidden tabindex="0" role="region" aria-label="Tabel angka BBM per bulan" class="mt-3.5 overflow-x-auto rounded-lg border border-gray-200">
                    <table class="w-full min-w-[600px] text-left text-sm tabular-nums">
                        <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600"><tr><th class="p-2.5">Bulan</th><th class="p-2.5 text-right">Laporan sah</th>@foreach($metrics as $metric)<th class="p-2.5 text-right">{{ $metric['label'] }} ({{ $metric['unit'] }})</th>@endforeach</tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($vessel['months'] as $month)
                                <tr class="border-b border-gray-100 hover:bg-gray-50/80"><td class="p-2">{{ $monthName($month['month']) }}</td><td class="p-2 text-right">{{ $month['rates']['per_nm']['reports'] }}</td>
                                    @foreach($metrics as $key => $metric)
                                        @php
                                            $value = $monthValue($key, $month['rates']);
                                            $signal = $metric['chart']['outside'][$month['month']] ?? null;
                                            $meaning = $signal ? $meaningOf($key, $month['month'], $signal) : null;
                                        @endphp
                                        <td class="p-2 text-right">@if($signal && $meaning['kind'] !== 'kecepatan')<span class="mr-1.5 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-800">{{ $kindShort[$meaning['kind']] ?? $meaning['text'] }}</span>@endif{!! $value === null ? '<span class="text-xs text-gray-400">kurang data</span>' : e($fmt($value, $metric['decimals'])) !!}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        {{-- 3. A/E dan Reefer --}}
        @php
            $reefer = $ev['reefer'];
            $aeReefer = $ev['ae_reefer'];
            $reeferProven = $reefer !== null && $reefer['p'] !== null && $reefer['p'] < 0.05 && $reefer['slope'] > 0;
        @endphp
        @if($reefer !== null || $aeReefer !== null)
            @php
                $reeferValues = $reefer === null ? [] : array_unique(array_column($reefer['points'], 'x'));
                $runningName = static fn (?int $running) => match (true) { $running === null => 'A/E tidak tertulis', $running >= 2 => $running.' A/E paralel', default => $running.' A/E' };
            @endphp
            <section aria-labelledby="reefer-title" class="rounded-lg border border-gray-200 bg-white" data-reefer>
                <div class="flex items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
                    <h2 id="reefer-title" class="text-sm font-semibold text-gray-900">A/E dan Reefer</h2>
                    <details class="relative" data-calc="reefer">
                        <summary class="{{ $infoBtnSummary }}" title="Info perhitungan A/E & Reefer">{!! $infoBtnIcon !!}<span class="sr-only">Info perhitungan A/E & Reefer</span></summary>
                        <div class="{{ $popoverPanel }} space-y-2">
                            @if($reefer)<p><strong>Grafik sebar:</strong> menggunakan HSD A/E dari laporan berlayar 20–25 jam. Setiap titik mewakili satu laporan; garis gelap menunjukkan rata-rata tiap kelompok 5 reefer (0, 1–5, 6–10, dst.).</p>@endif
                            @if($aeReefer)<p><strong>Perbandingan 1 A/E vs 2 A/E:</strong> menghitung rata-rata HSD A/E harian pada laporan 20–25 jam, serta membandingkan hari paralel ≥ {{ \App\Services\VesselEvidence::FULL_PARALLEL_HOURS }} jam dengan hari 1 A/E pada beban reefer yang setara.</p>@endif
                        </div>
                    </details>
                </div>

                <div class="p-5">
                    <div class="grid gap-8 lg:grid-cols-[19rem_minmax(0,1fr)]">
                        <div class="space-y-3">
                            @if($reeferProven)
                                <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-3.5">
                                    <p class="flex flex-wrap items-baseline gap-x-2"><span class="text-3xl font-bold tracking-tight tabular-nums text-gray-900" data-reefer-slope>+{{ $fmt($reefer['slope'], 0) }} L</span><span class="text-xs text-gray-700">HSD A/E per hari untuk setiap reefer tambahan</span></p>
                                </div>
                            @endif
                            @if($reefer)<p class="text-sm text-gray-700">HSD A/E rata-rata <strong class="font-semibold text-gray-900">{{ $fmt($reefer['mean'], 0) }} L</strong> per hari, dari {{ $reefer['days'] }} laporan berlayar 20–25 jam.</p>@endif
                            @if($aeReefer)
                                @php
                                    [$single, $double] = [$aeReefer['single'], $aeReefer['double']];
                                    $doubleText = match (true) {
                                        $double['max'] === null => '',
                                        $double['max'] === 0 => ' Dengan 2 A/E paralel, kapal tidak pernah membawa reefer.',
                                        default => ' Dengan 2 A/E paralel, paling banyak <strong class="font-semibold">'.$double['max'].' reefer</strong> ('.e($day($double['max_date'])).').',
                                    };
                                @endphp
                                <p class="text-sm text-gray-900" data-ae-answer>@if(! $single['max'] && ! $double['max'])Kapal tidak membawa reefer pada periode ini.@elseif($single['max'] === null)Di semua laporan, kedua A/E menyala paralel.{!! $doubleText !!}@elseif($single['max'] === 0)Dengan 1 A/E, kapal tidak pernah membawa reefer.{!! $doubleText !!}@else Dengan 1 A/E, kapal paling banyak membawa <strong class="font-semibold">{{ $single['max'] }} reefer</strong> ({{ $day($single['max_date']) }}).{!! $doubleText !!}@endif</p>
                                @if($aeReefer['typos'] !== [])<p class="text-xs text-gray-500" data-ae-typo>Jumlah reefer yang janggal tidak dipakai: {{ implode(', ', array_map(fn ($typo) => $typo['reefers'].' reefer ('.$day($typo['date']).')', $aeReefer['typos'])) }}. Angka ini jauh di atas semua laporan lain kapal ini.</p>@endif
                            @endif
                            @if($reefer)
                                <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3">
                                    <p class="text-xs font-semibold text-gray-600">A/E yang jalan (semua laporan)</p>
                                    <ul class="mt-1.5 space-y-0.5 text-xs text-gray-800">
                                        @foreach($reefer['ae'] as $engines)
                                            <li data-ae-running="{{ $engines['running'] ?? 'none' }}">{{ $runningName($engines['running']) }}: {{ $engines['reports'] }} laporan{{ $engines['parallel_hours'] !== null ? ', rata-rata '.$fmt($engines['parallel_hours']).' jam paralel' : '' }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>

                        @if($reefer === null)
                            <p class="self-center text-sm text-gray-500">Grafik HSD A/E per reefer tidak ditampilkan karena A/E kapal ini tidak memakai HSD pada periode ini.</p>
                        @elseif(count($reeferValues) >= 2)
                            @php
                                $reeferX = \App\Services\ChartScale::ticks(0, max(5, max($reeferValues)), 8);
                                $reeferY = \App\Services\ChartScale::ticks(min(array_column($reefer['points'], 'y')), max(array_column($reefer['points'], 'y')));
                                $rx = fn (float $value) => round(($value + 0.6) / ($reeferX['hi'] + 1.2) * 100, 2);
                                $ry = fn (float $value) => round(100 - \App\Services\ChartScale::share($value, $reeferY['lo'], $reeferY['hi']), 2);
                                $hsdColor = $colors['hsd'];
                            @endphp
                            <figure class="min-w-0 overflow-hidden" data-reefer-chart aria-label="Sebaran HSD A/E per hari menurut jumlah reefer, satu titik per laporan">
                                <figcaption class="text-sm font-semibold text-gray-900">HSD A/E per hari menurut jumlah reefer, laporan berlayar 20–25 jam (L)</figcaption>
                                <ul aria-label="Keterangan grafik reefer" class="mt-2 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-600">
                                    @foreach($reefer['ae'] as $engines)
                                        <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2 w-2 rounded-full" style="{{ $engines['running'] === null ? 'border: 1.5px solid #9ca3af' : ($engines['running'] >= 2 ? 'background: '.$hsdColor : 'border: 1.5px solid '.$hsdColor) }}"></span>{{ $runningName($engines['running']) }}</li>
                                    @endforeach
                                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-[3px] w-4 rounded bg-gray-900"></span>Rata-rata tiap kelompok 5 reefer</li>
                                </ul>
                                <p aria-hidden="true" data-axis="reefer-y" class="mt-2 text-[11px] font-medium text-gray-500">HSD A/E (L per hari)</p>
                                <div class="maritime-reefer-wrap" style="height: 300px">
                                    <div class="maritime-reefer-plot">
                                        @foreach($reeferY['ticks'] as $tick)
                                            <span aria-hidden="true" class="absolute inset-x-0 h-px {{ $tick == 0 ? 'bg-gray-300' : 'bg-gray-100' }}" style="top: {{ $ry($tick) }}%"></span>
                                            <span aria-hidden="true" data-reefer-ytick="{{ $tick }}" class="absolute right-[calc(100%+8px)] -translate-y-1/2 text-[11px] tabular-nums text-gray-500" style="top: {{ $ry($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                        @endforeach
                                        @foreach($reefer['points'] as $i => $point)
                                            @php
                                                $jitter = ((($i * 7919) % 9) - 4) * 0.05;
                                                $px = max(0.5, min(99.5, $rx($point['x'] + $jitter)));
                                            @endphp
                                            <span data-reefer-point aria-hidden="true" title="{{ $day($point['date']) }}: {{ $point['x'] }} reefer, HSD A/E {{ $fmt($point['y'], 0) }} L{{ $point['ae'] !== null ? ', '.$runningName($point['ae']).($point['ae'] >= 2 && $point['parallel'] !== null ? ' '.$fmt($point['parallel']).' jam' : '') : '' }}"
                                                  class="absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full" style="left: {{ $px }}%; top: {{ $ry($point['y']) }}%; {{ $point['ae'] === null ? 'border: 1.5px solid #9ca3af; background: #fff' : ($point['ae'] >= 2 ? 'background: '.$hsdColor.'; opacity: .75' : 'border: 1.5px solid '.$hsdColor.'; background: #fff') }}"></span>
                                        @endforeach
                                        @foreach($reefer['bins'] as $bin)
                                            @php
                                                // Batasi garis bin agar tidak pernah melebihi skala maksimum X (mencegah offside keluar card)
                                                $binLeft = max(0, min(98, $rx($bin['from'] - 0.45)));
                                                $binRight = max($binLeft + 1, min(100, $rx(min($bin['to'], $reeferX['hi']) + 0.45)));
                                                $binWidth = round($binRight - $binLeft, 2);
                                                $binMid = round(($binLeft + $binRight) / 2, 2);
                                            @endphp
                                            <span data-reefer-bin="{{ $bin['label'] }}" data-mean="{{ round($bin['mean']) }}" title="{{ $bin['label'] }} reefer: rata-rata {{ $fmt($bin['mean'], 0) }} L per hari dari {{ $bin['days'] }} laporan"
                                                  class="absolute h-[3px] -translate-y-1/2 rounded bg-gray-900" style="left: {{ $binLeft }}%; width: {{ $binWidth }}%; top: {{ $ry($bin['mean']) }}%"></span>
                                            <span aria-hidden="true" class="absolute {{ $binMid > 90 ? '-translate-x-full' : ($binMid < 10 ? 'translate-x-0' : '-translate-x-1/2') }} -translate-y-[calc(100%+5px)] whitespace-nowrap rounded bg-white/90 px-1 text-[11px] font-semibold tabular-nums text-gray-900" style="left: {{ $binMid }}%; top: {{ $ry($bin['mean']) }}%">{{ $fmt($bin['mean'], 0) }}</span>
                                        @endforeach
                                        @foreach($reeferX['ticks'] as $tick)
                                            <span aria-hidden="true" class="absolute top-[calc(100%+8px)] -translate-x-1/2 text-[11px] tabular-nums text-gray-500" style="left: {{ $rx($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                        @endforeach
                                        <span aria-hidden="true" data-axis="reefer-x" class="absolute left-1/2 top-[calc(100%+28px)] -translate-x-1/2 whitespace-nowrap text-[11px] text-gray-500">Jumlah reefer per laporan</span>
                                    </div>
                                </div>
                                <table class="sr-only">
                                    <caption>Rata-rata HSD A/E per hari tiap kelompok jumlah reefer</caption>
                                    <thead><tr><th>Reefer</th><th>HSD A/E per hari (L)</th><th>Laporan</th></tr></thead>
                                    <tbody>@foreach($reefer['bins'] as $bin)<tr><td>{{ $bin['label'] }}</td><td>{{ $fmt($bin['mean'], 0) }}</td><td>{{ $bin['days'] }}</td></tr>@endforeach</tbody>
                                </table>
                            </figure>
                        @else
                            <p class="self-center text-sm text-gray-500">{{ reset($reeferValues) === 0 ? 'Pengaruh reefer belum bisa dilihat karena kapal tidak membawa reefer pada periode ini.' : 'Pengaruh reefer belum bisa dilihat karena jumlah reefer sama di semua laporan ('.reset($reeferValues).').' }}</p>
                        @endif
                    </div>

                    @if($aeReefer && count(array_unique(array_column($aeReefer['points'], 'x'))) >= 2)
                        @php
                            $laneX = \App\Services\ChartScale::ticks(0, max(array_column($aeReefer['points'], 'x')), 8);
                            $lx = fn (float $value) => round(\App\Services\ChartScale::share($value, 0, $laneX['hi']), 2);
                            $single = $aeReefer['single'];
                            $doubles = array_filter($aeReefer['points'], fn ($point) => $point['ae'] >= 2);
                            $doubleHours = array_values(array_filter(array_column($doubles, 'parallel'), fn ($value) => $value !== null));
                            $laneUnit = $lx(1) - $lx(0);
                            $laneStacks = [];
                            foreach ($aeReefer['points'] as $point) {
                                $laneStacks[$point['ae'] >= 2 ? 2 : 1][$point['x']][] = $point;
                            }
                            $lanes = [1 => ['name' => '1 A/E', 'note' => $single['reports'].' laporan'],
                                2 => ['name' => '2 A/E paralel', 'note' => count($doubles).' laporan'.($doubleHours !== [] ? ' · rata-rata '.$fmt(array_sum($doubleHours) / count($doubleHours)).' jam paralel' : '')]];
                        @endphp
                        <figure class="mt-6 border-t border-gray-100 pt-5 overflow-hidden" data-ae-lanes aria-label="Jumlah reefer per laporan, menurut A/E yang jalan">
                            <figcaption class="text-sm font-semibold text-gray-900">Jumlah reefer per laporan, menurut A/E yang jalan</figcaption>
                            <p class="text-xs text-gray-500">Setiap titik adalah laporan satu hari. Makin ke kanan, makin banyak reefer yang dibawa.</p>
                            <div class="mt-7 grid grid-cols-1 gap-x-4 sm:grid-cols-[9.5rem_minmax(0,1fr)]">
                                @foreach($lanes as $lane => $laneInfo)
                                    @php $laneMax = $lane === 1 ? $single : $aeReefer['double']; @endphp
                                    <div class="flex flex-col justify-center pb-1 sm:pb-7">
                                        <span class="text-sm font-semibold text-gray-900">{{ $laneInfo['name'] }}</span>
                                        <span class="text-xs text-gray-500">{{ $laneInfo['note'] }}</span>
                                    </div>
                                    <div class="relative mb-7 rounded-md bg-gray-50 px-12 py-2 sm:px-16">
                                        <div class="grid min-h-8 items-center">
                                            @foreach($laneStacks[$lane] ?? [] as $x => $stack)
                                                <div class="col-start-1 row-start-1 flex flex-wrap content-center gap-px {{ $x === 0 ? 'justify-end' : 'justify-center' }}" style="{{ $x === 0
                                                    ? 'width: calc(2.75rem + 4px); margin-left: -2.75rem'
                                                    : 'width: min('.round(0.9 * $laneUnit, 2).'%, 7.5rem); margin-left: calc('.$lx($x).'% - min('.round(0.45 * $laneUnit, 2).'%, 3.75rem))' }}">
                                                    @foreach($stack as $point)
                                                        @php $isMax = $point['x'] === $laneMax['max'] && $point['date'] === $laneMax['max_date']; @endphp
                                                        <span data-ae-dot="{{ $lane }}" data-x="{{ $point['x'] }}" title="{{ $day($point['date']) }}: {{ $point['x'] }} reefer, {{ $runningName($point['ae']) }}{{ $point['ae'] >= 2 && $point['parallel'] !== null ? ' '.$fmt($point['parallel']).' jam' : '' }}"
                                                              class="h-2 w-2 shrink-0 rounded-full" style="{{ $lane === 2 ? 'background: '.$colors['hsd'].'; opacity: .7' : 'border: 1.5px solid '.$colors['hsd'].'; background: #fff' }}{{ $isMax ? '; outline: 2px solid #0f172a; outline-offset: 2px; opacity: 1' : '' }}"></span>
                                                    @endforeach
                                                </div>
                                            @endforeach
                                        </div>
                                        @if($laneMax['max'] > 0)
                                            @php
                                                $maxPct = $lx($laneMax['max']);
                                                $maxAlign = $maxPct <= 25 ? '' : ($maxPct >= 62 ? '-translate-x-full' : '-translate-x-1/2');
                                            @endphp
                                            <span {{ $lane === 1 ? 'data-ae-max' : 'data-ae-max2' }} class="absolute {{ $lane === 1 ? '-top-5' : 'top-[calc(100%+5px)]' }} max-w-full truncate whitespace-nowrap text-xs font-semibold text-gray-900 {{ $maxAlign }}" style="left: calc(3rem + (100% - 6rem) * {{ $maxPct / 100 }})">Paling banyak {{ $lane === 1 ? 'tanpa paralel' : 'saat paralel' }}: {{ $laneMax['max'] }} reefer ({{ $day($laneMax['max_date']) }})</span>
                                        @endif
                                    </div>
                                @endforeach
                                <div class="hidden sm:block"></div>
                                <div class="px-12 sm:px-16"><div class="relative h-9">
                                    @foreach(array_filter($laneX['ticks'], fn ($tick) => fmod($tick, 1) == 0) as $tick)
                                        <span aria-hidden="true" class="absolute top-1 -translate-x-1/2 text-[11px] tabular-nums text-gray-500" style="left: {{ $lx($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                    @endforeach
                                    <span aria-hidden="true" data-axis="lanes-x" class="absolute left-1/2 top-5 -translate-x-1/2 whitespace-nowrap text-[11px] text-gray-500">Jumlah reefer per laporan</span>
                                </div></div>
                            </div>
                            <table class="sr-only">
                                <caption>A/E yang jalan per kelompok jumlah reefer</caption>
                                <thead><tr><th>Reefer</th><th>Laporan</th><th>1 A/E</th><th>2 A/E</th><th>Rata-rata jam paralel</th></tr></thead>
                                <tbody>@foreach($aeReefer['groups'] as $group)<tr><td>{{ $group['label'] }}</td><td>{{ $group['reports'] }}</td><td>{{ $group['single'] }}</td><td>{{ $group['double'] }}</td><td>{{ $group['parallel_hours'] === null ? '—' : $fmt($group['parallel_hours']) }}</td></tr>@endforeach</tbody>
                            </table>
                        </figure>
                    @endif

                    @if($ev['ae_p95'] && max($ev['ae_p95']['single']['max'] ?? 0, $ev['ae_p95']['double']['max'] ?? 0) > 0)
                        @php
                            $p95Cards = [1 => ['name' => '1 A/E', 'info' => $ev['ae_p95']['single']], 2 => ['name' => '2 A/E paralel', 'info' => $ev['ae_p95']['double']]];
                        @endphp
                        <div class="mt-6 border-t border-gray-100 pt-5" role="group" aria-labelledby="ae-p95-title" data-ae-p95>
                            <h3 id="ae-p95-title" class="text-sm font-semibold text-gray-900">Reefer pada 95% laporan (persentil 95)</h3>
                            <p class="text-xs text-gray-500">Hanya menggambarkan muatan reefer. Kapasitas A/E tidak dihitung di sini.</p>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                @foreach($p95Cards as $engines => $card)
                                    <div class="rounded-lg border border-gray-200 bg-gray-50/50 px-4 py-3" data-ae-p95-card="{{ $engines }}">
                                        <p class="text-xs font-semibold text-gray-700">{{ $card['name'] }}</p>
                                        @if($card['info']['p95'] === null)
                                            <p class="mt-1 text-sm text-gray-500">Tidak ada laporan {{ $card['name'] }}.</p>
                                        @else
                                            <p class="mt-1"><span class="text-2xl font-bold tracking-tight tabular-nums text-gray-900" data-ae-p95-value>{{ $card['info']['p95'] }}</span> <span class="text-xs font-medium text-gray-600">reefer</span></p>
                                            <p class="mt-0.5 text-xs text-gray-500">Dari {{ $card['info']['reports'] }} laporan, 95% membawa {{ $card['info']['p95'] }} reefer atau kurang. Muatan terbanyak {{ $card['info']['max'] }} reefer.</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if($aeReefer && ($aeReefer['fuel']['hsd_share'] ?? 1) < 0.9)
                        <p class="mt-6 border-t border-gray-100 pt-5 text-sm text-gray-600" data-ae-mfo>Perbandingan 1 A/E dan 2 A/E tidak ditampilkan. A/E kapal ini juga memakai MFO ({{ $fmt(100 * (1 - $aeReefer['fuel']['hsd_share']), 0) }}% dari BBM A/E di laporan berlayar 20–25 jam), jadi HSD saja tidak mewakili pemakaian A/E.</p>
                    @elseif($aeReefer && $aeReefer['fuel'][1]['reports'] + $aeReefer['fuel'][2]['reports'] > 0)
                        @php
                            $aeFuel = $aeReefer['fuel'];
                            $bars = array_filter([1 => $aeFuel[1], 2 => $aeFuel[2]], fn ($bar) => $bar['reports'] > 0);
                            $barScale = \App\Services\ChartScale::ticks(0, max(array_column($bars, 'mean')));
                            $bx = fn (float $value) => round(\App\Services\ChartScale::share($value, 0, $barScale['hi']), 2);
                            $extra = $aeFuel['extra'];
                        @endphp
                        <figure class="mt-6 border-t border-gray-100 pt-5 overflow-hidden" data-ae-fuel aria-label="HSD A/E per hari, 1 A/E dibanding 2 A/E paralel">
                            <figcaption class="text-sm font-semibold text-gray-900">HSD A/E per hari (laporan 20–25 jam): 1 A/E dibanding 2 A/E paralel</figcaption>
                            <p class="text-xs text-gray-500">Rata-rata harian dari laporan berlayar 20–25 jam, {{ $day($start) }} – {{ $day($end) }}.</p>
                            <div class="mt-4 max-w-4xl space-y-3">
                                @foreach($bars as $engines => $bar)
                                    <div class="grid grid-cols-1 items-center gap-y-1.5 sm:grid-cols-[9.5rem_minmax(0,1fr)_13rem] sm:gap-x-4" data-ae-bar="{{ $engines }}" data-mean="{{ round($bar['mean']) }}" data-reports="{{ $bar['reports'] }}">
                                        <span class="leading-tight"><span class="block text-sm font-semibold text-gray-900">{{ $engines === 1 ? '1 A/E' : '2 A/E paralel' }}</span><span class="block text-xs text-gray-500">{{ $bar['reports'] }} laporan{{ $bar['parallel_hours'] !== null ? ' · paralel rata-rata '.$fmt($bar['parallel_hours']).' jam' : '' }}</span></span>
                                        <span class="relative block h-7 overflow-hidden rounded-md bg-gray-100"><span aria-hidden="true" class="absolute inset-y-0 left-0 rounded-md" style="width: {{ $bx($bar['mean']) }}%; background: {{ $colors['hsd'] }}; opacity: {{ $engines === 1 ? '.55' : '1' }}"></span></span>
                                        <span class="leading-tight"><span class="block text-sm"><strong class="font-semibold tabular-nums text-gray-900">{{ $fmt($bar['mean'], 0) }} L</strong> per hari</span><span class="block text-xs text-gray-500" data-ae-per-reefer="{{ $engines }}">{{ $bar['per_reefer'] === null ? 'tidak membawa reefer' : $fmt($bar['per_reefer'], 0).' L per reefer (HSD A/E ÷ rata-rata '.$fmt($bar['reefers'], 1).' reefer)' }}</span></span>
                                    </div>
                                @endforeach
                                <div class="hidden sm:grid sm:grid-cols-[9.5rem_minmax(0,1fr)_13rem] sm:gap-x-4" aria-hidden="true">
                                    <span></span>
                                    <span class="relative block h-9 pr-3">
                                        @foreach($barScale['ticks'] as $tick)
                                            <span class="absolute top-0 -translate-x-1/2 text-[11px] tabular-nums text-gray-500" style="left: {{ $bx($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                        @endforeach
                                        <span data-axis="aefuel-x" class="absolute left-1/2 top-5 -translate-x-1/2 whitespace-nowrap text-[11px] text-gray-500">HSD A/E per hari (L)</span>
                                    </span>
                                    <span></span>
                                </div>
                            </div>
                            @if($extra && $extra['long'] > 0)
                                @php
                                    $verdict = $extra['reports'] === 0 ? 'tanpa-pembanding' : ($extra['pct'] >= 10 ? 'lebih' : ($extra['pct'] <= -10 ? 'kurang' : 'sama'));
                                    $hours = \App\Services\VesselEvidence::FULL_PARALLEL_HOURS;
                                    $reeferText = $extra['reports'] === 0 ? null : ($extra['reefers_max'] === 0 ? 'tidak membawa reefer'
                                        : 'membawa '.($extra['reefers_min'] === $extra['reefers_max'] ? $extra['reefers_max'] : $extra['reefers_min'].'–'.$extra['reefers_max']).' reefer');
                                    $title = ['tanpa-pembanding' => null,
                                        'lebih' => '2 A/E menghabiskan '.$fmt($extra['per_day'], 0).' L HSD lebih banyak per hari',
                                        'kurang' => '2 A/E menghabiskan HSD lebih sedikit per hari',
                                        'sama' => '2 A/E menghabiskan HSD hampir sama dengan 1 A/E'][$verdict];
                                @endphp
                                <div class="mt-3 max-w-4xl space-y-1 rounded-lg border px-4 py-3 text-xs {{ $verdict === 'lebih' ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-gray-200 bg-gray-50 text-gray-800' }}" data-ae-extra="{{ $verdict }}">
                                    @if($verdict === 'tanpa-pembanding')
                                        <p>Ada {{ $extra['long'] }} hari ketika 2 A/E beroperasi sepanjang hari, namun belum cukup hari pembanding 1 A/E dengan beban reefer yang relatif sama.</p>
                                    @else
                                        <p class="text-sm font-semibold">{{ $title }}</p>
                                        <p>{{ $extra['date'] !== null ? 'Pada '.$day($extra['date']).', kapal menggunakan 2 A/E secara bersamaan selama '.$fmt($extra['parallel_hours'], fmod($extra['parallel_hours'], 1) == 0 ? 0 : 1).' jam' : 'Dalam '.$extra['reports'].' hari, kapal menggunakan 2 A/E secara bersamaan selama minimal '.$hours.' jam' }} saat {{ $reeferText }}. Sebagai perbandingan, {{ $extra['limit'] > 0 ? 'kapal pernah membawa '.$extra['limit'].' reefer hanya dengan 1 A/E' : 'kapal juga pernah berlayar tanpa reefer hanya dengan 1 A/E' }}.</p>
                                        <ul class="list-disc pl-5">
                                            <li>2 A/E: {{ $fmt($extra['fuel'], 0) }} L HSD per hari</li>
                                            <li>1 A/E, jumlah reefer relatif sama: {{ $fmt($extra['base'], 0) }} L HSD per hari</li>
                                            <li>Selisih: {{ $fmt(abs($extra['per_day']), 0) }} L {{ $extra['per_day'] >= 0 ? 'lebih banyak' : 'lebih sedikit' }} per hari saat 2 A/E digunakan{{ $extra['reports'] > 1 ? ', total ±'.$fmt(abs($extra['total']), 0).' L dalam '.$extra['reports'].' hari' : '' }}.</li>
                                        </ul>
                                    @endif
                                </div>
                            @endif
                        </figure>
                    @endif
                </div>
            </section>
        @endif

        {{-- 4. Kecepatan Berlayar --}}
        @php $speedShare = $ev['speed_share']; @endphp
        @if($speedShare !== [])
            @php
                $topShare = max(array_column($speedShare, 'share'));
                $topBins = array_values(array_filter($speedShare, fn ($bin) => abs($bin['share'] - $topShare) < 1e-9));
                $shareText = static fn (float $share) => $share > 0 && $share < 0.5 ? '<1%' : $fmt($share, 0).'%';
                $knotRange = static fn (array $bin) => $bin['low'] === null ? '< '.$fmt($bin['high'], 2)
                    : ($bin['high'] === null ? '≥ '.$fmt($bin['low'], 2) : $fmt($bin['low'], 2).'–'.$fmt($bin['high'] - 0.01, 2));
                $normalSpeed = $simNormal['speed'] ?? null;
                $normalColumn = $normalSpeed === null ? false : array_search((string) (int) round($normalSpeed), array_column($speedShare, 'label'), true);
                $normalAt = $normalColumn === false ? null : round(($normalColumn + 0.5 + $normalSpeed - round($normalSpeed)) / count($speedShare) * 100, 2);
                $speedMinWidth = max(460, count($speedShare) * 74);
            @endphp
            <section aria-labelledby="speed-share-title" class="rounded-lg border border-gray-200 bg-white" data-speed-share>
                <div class="flex items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
                    <div class="flex flex-wrap items-baseline gap-2">
                        <h2 id="speed-share-title" class="text-sm font-semibold text-gray-900">Kecepatan berlayar</h2>
                        <span class="text-xs text-gray-500">persen jam layar di tiap rentang kecepatan</span>
                    </div>
                    <details class="relative" data-calc="speed-share">
                        <summary class="{{ $infoBtnSummary }}" title="Info kecepatan berlayar">{!! $infoBtnIcon !!}<span class="sr-only">Info kecepatan berlayar</span></summary>
                        <div class="{{ $popoverPanel }} space-y-2">
                            <p>Menampilkan distribusi persentase jam layar ({{ $fmt(array_sum(array_column($speedShare, 'hours'))) }} jam sah) yang dikelompokkan per knot terdekat.</p>
                            @if($normalAt !== null)<p data-speed-normal-calc>Garis hitam adalah kecepatan normal {{ $fmt($normalSpeed, 2) }} knot, yaitu nilai tengah (median) speed dari {{ $simNormal['reports'] }} laporan berlayar 20–25 jam (rata-rata {{ $fmt($simNormal['speed_mean'], 2) }} knot), jatuh di batang {{ $knotRange($speedShare[$normalColumn]) }}.</p>@endif
                        </div>
                    </details>
                </div>
                <div class="p-5">
                    <p class="text-sm text-gray-700" data-speed-lead>Kapal paling sering berlayar di {{ implode(' dan ', array_map($knotRange, $topBins)) }} knot, yaitu {{ count($topBins) > 1 ? 'masing-masing ' : '' }}{{ $shareText($topShare) }} dari jam layar.@if($normalAt !== null) Garis hitam adalah kecepatan normal ({{ $fmt($normalSpeed) }} knot).@endif</p>
                    <p aria-hidden="true" data-axis="speed-y" class="mt-2.5 text-[11px] font-medium text-gray-500">Persen jam layar</p>
                    <div class="overflow-x-auto pb-1">
                        <div class="maritime-speed-wrap max-w-3xl" style="height: 244px; min-width: {{ $speedMinWidth }}px" role="img" aria-label="Persen jam layar per rentang kecepatan: {{ implode(', ', array_map(fn ($bin) => $knotRange($bin).' knot '.$shareText($bin['share']), $speedShare)) }}">
                            <div class="maritime-speed-plot">
                                @if($normalAt !== null)
                                    @php
                                        $normalLabelAlign = $normalAt > 58 ? '-translate-x-full pr-1.5' : ($normalAt < 42 ? 'pl-1.5' : '-translate-x-1/2');
                                    @endphp
                                    <span aria-hidden="true" data-speed-normal title="Kecepatan normal {{ $fmt($normalSpeed) }} knot" class="absolute -top-6 bottom-0 z-10 w-0.5 -translate-x-1/2 bg-gray-900" style="left: {{ $normalAt }}%"></span>
                                    <span aria-hidden="true" data-speed-normal-label class="absolute -top-10 z-10 whitespace-nowrap text-xs font-semibold text-gray-900 {{ $normalLabelAlign }}" style="left: {{ $normalAt }}%">normal {{ $fmt($normalSpeed) }} knot</span>
                                @endif
                                @foreach($speedShare as $bin)
                                    @php $barHeight = round($bin['share'] / $topShare * 100, 2); @endphp
                                    <div class="relative h-full flex-1" data-speed-bin="{{ $bin['label'] }}" data-share="{{ round($bin['share']) }}" title="{{ $knotRange($bin) }} knot: {{ $fmt($bin['hours']) }} jam layar ({{ $shareText($bin['share']) }})">
                                        <span aria-hidden="true" data-speed-bar class="absolute inset-x-0 bottom-0 rounded-t-sm border-x border-white" style="height: {{ $barHeight }}%; background: #0284c7; opacity: 0.85"></span>
                                        <span aria-hidden="true" class="absolute left-1/2 -translate-x-1/2 whitespace-nowrap text-xs font-semibold tabular-nums text-gray-900" style="bottom: calc({{ $barHeight }}% + 4px)">{{ $shareText($bin['share']) }}</span>
                                        <span aria-hidden="true" class="absolute left-1/2 top-[calc(100%+6px)] -translate-x-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-600">{{ $knotRange($bin) }}</span>
                                    </div>
                                @endforeach
                                <span aria-hidden="true" data-axis="speed-x" class="absolute left-1/2 top-[calc(100%+26px)] -translate-x-1/2 whitespace-nowrap text-[11px] text-gray-500">Kecepatan (knot, dibulatkan ke knot terdekat)</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        @endif

        {{-- 5. Tren Propeller Slip --}}
        @php $propSlip = $ev['prop_slip'] ?? null; @endphp
        @if($propSlip !== null)
            @php
                $slipColor = '#0f766e';
                $slipPoints = $propSlip['points'];
                $slipValues = array_values(array_filter(array_column($slipPoints, 'value'), fn ($value) => $value !== null));
                $slipMin = min($propSlip['median'], ...$slipValues);
                $slipMax = max($propSlip['median'], ...$slipValues);
                $slipScale = \App\Services\ChartScale::ticks($slipMin, $slipMax);
                $slipTop = fn (float $value) => round(100 - \App\Services\ChartScale::share($value, $slipScale['lo'], $slipScale['hi']), 2);
                $slipLeft = fn (int $i) => round(($i + 0.5) / count($slipPoints) * 100, 2);
                $slipLine = \App\Services\ChartScale::path(array_map(
                    fn ($point, $i) => $point['value'] === null ? null : [$slipLeft($i), $slipTop($point['value'])],
                    $slipPoints,
                    array_keys($slipPoints),
                ));
                $slipMissingMonths = collect($slipPoints)->filter(fn ($point) => $point['value'] === null)->map(fn ($point) => $monthName($point['month']))->implode(', ');
                $slipMinWidth = max(560, count($slipPoints) * 56);
            @endphp
            <section id="propeller-slip" aria-labelledby="prop-slip-title" class="rounded-lg border border-gray-200 bg-white" data-prop-slip>
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
                    <div class="flex flex-wrap items-baseline gap-2">
                        <h2 id="prop-slip-title" class="text-sm font-semibold text-gray-900">Tren Propeller Slip</h2>
                        <span class="text-xs text-gray-500">nilai tengah propeller slip (%) tiap bulan dari laporan At Sea</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div role="group" aria-label="Tampilan propeller slip per bulan" class="inline-flex gap-0.5 rounded-md border border-gray-200 bg-gray-100 p-0.5">
                            <button type="button" data-slip-toggle="grafik" aria-pressed="true" class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Grafik</button>
                            <button type="button" data-slip-toggle="tabel" aria-pressed="false" class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Tabel</button>
                        </div>
                        <details class="relative" data-calc="prop-slip">
                            <summary class="{{ $infoBtnSummary }}" title="Info perhitungan propeller slip">{!! $infoBtnIcon !!}<span class="sr-only">Info perhitungan propeller slip</span></summary>
                            <ul class="{{ $popoverPanel }} list-disc space-y-1.5 pl-6">
                                <li>Hanya menggunakan laporan At Sea yang speed (1–25 knot) dan jam layarnya sah (nilai ekstrem di luar −100% sampai 100% dikecualikan).</li>
                                <li>Setiap titik menunjukkan nilai tengah (median) bulanan; garis tengah adalah median periode ({{ $fmt($propSlip['median'], 1) }}% dari {{ $fmt($propSlip['reports'], 0) }} laporan).</li>
                                <li>Nilai positif menandakan hambatan arus/ombak atau <em>hull fouling</em>; nilai negatif dapat terjadi saat terdorong arus searah.</li>
                            </ul>
                        </details>
                    </div>
                </div>

                <div class="p-5">
                    <dl class="grid grid-cols-2 gap-3 pb-4 border-b border-gray-100 sm:grid-cols-4">
                        <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                            <dt class="text-xs text-gray-500">Nilai tengah periode</dt>
                            <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-slip-median>{{ $fmt($propSlip['median'], 1) }}%</dd>
                        </div>
                        <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                            <dt class="text-xs text-gray-500">Rata-rata periode</dt>
                            <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-slip-mean>{{ $fmt($propSlip['mean'], 1) }}%</dd>
                        </div>
                        <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                            <dt class="text-xs text-gray-500">Rentang harian</dt>
                            <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900">{{ $fmt($propSlip['min'], 1) }}% – {{ $fmt($propSlip['max'], 1) }}%</dd>
                        </div>
                        <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                            <dt class="text-xs text-gray-500">Laporan terpakai</dt>
                            <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-slip-reports>{{ $fmt($propSlip['reports'], 0) }} <span class="text-xs font-normal text-gray-500">laporan</span></dd>
                        </div>
                    </dl>
                    @php $fleetSlip = $vessel['fleet_prop_slip'] ?? null; @endphp
                    @if($fleetSlip !== null)
                        @php
                            $fleetSlipHigh = $propSlip['median'] > \App\Services\VesselEvidence::FLEET_DESIGN_SLIP_MAX_PCT && $fleetSlip['diff_pt'] >= \App\Services\VesselEvidence::FLEET_LRM_SLIP_PT;
                            $fleetSlipDiff = ($fleetSlip['diff_pt'] >= 0 ? '+' : '−').$fmt(abs($fleetSlip['diff_pt']), 1);
                        @endphp
                        <div data-slip-fleet-compare class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-md border px-3.5 py-2 text-xs {{ $fleetSlipHigh ? 'border-orange-200 bg-orange-50/70 text-orange-900' : 'border-gray-200 bg-gray-50/60 text-gray-700' }}">
                            <span>Pembanding <strong>Fleet {{ $fleetSlip['fleet'] }}</strong> ({{ $fleetSlip['vessels'] }} kapal): nilai tengah fleet <strong class="tabular-nums">{{ $fmt($fleetSlip['median'], 1) }}%</strong></span>
                            <span class="font-semibold tabular-nums {{ $fleetSlipHigh ? 'text-orange-800' : 'text-gray-900' }}">{{ $fleetSlipDiff }} pt dari median Fleet {{ $fleetSlip['fleet'] }}</span>
                        </div>
                    @endif
                    <div data-slip-view="grafik">
                        <ul aria-label="Keterangan grafik propeller slip" class="mt-3.5 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-600">
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-0.5 w-4 rounded" style="background: {{ $slipColor }}"></span>Nilai tengah per bulan</li>
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="w-4 border-t border-gray-500"></span>Nilai tengah periode {{ $fmt($propSlip['median'], 1) }}%</li>
                        </ul>
                        <div class="mt-2 overflow-x-auto pb-1">
                            <div class="maritime-chart-wrap" style="height: 344px; min-width: {{ $slipMinWidth }}px">
                                <div class="maritime-chart-plot">
                                    <span aria-hidden="true" data-axis="slip-y" class="absolute -top-7 right-[calc(100%+8px)] whitespace-nowrap text-[11px] font-medium text-gray-500">Slip (%)</span>
                                    <span aria-hidden="true" data-axis="slip-x" class="absolute right-[calc(100%+8px)] top-[calc(100%+10px)] text-[11px] leading-[15px] text-gray-500">Bulan</span>
                                    @foreach($slipScale['ticks'] as $tick)
                                        <span aria-hidden="true" class="absolute inset-x-0 h-px {{ $tick == 0 ? 'bg-gray-300' : 'bg-gray-100' }}" style="top: {{ $slipTop($tick) }}%"></span>
                                        <span aria-hidden="true" class="absolute right-[calc(100%+8px)] -translate-y-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="top: {{ $slipTop($tick) }}%">{{ $fmt($tick, $tick == floor($tick) ? 0 : 1) }}%</span>
                                    @endforeach
                                    @if($slipScale['lo'] < 0 && $slipScale['hi'] > 0 && ! in_array(0.0, $slipScale['ticks'], true))
                                        <span aria-hidden="true" class="absolute inset-x-0 border-t border-dashed border-gray-300" style="top: {{ $slipTop(0.0) }}%"></span>
                                    @endif
                                    <span aria-hidden="true" class="absolute inset-x-0 border-t border-dashed border-gray-400" style="top: {{ $slipTop($propSlip['median']) }}%"></span>
                                    <span aria-hidden="true" class="absolute left-[calc(100%+8px)] w-24 -translate-y-1/2 text-[11px] leading-tight text-gray-600 max-sm:hidden" style="top: {{ $slipTop($propSlip['median']) }}%">median<br><strong class="font-semibold text-gray-900">{{ $fmt($propSlip['median'], 1) }}%</strong></span>
                                    @if($slipLine !== '')
                                        <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible"><path d="{{ $slipLine }}" fill="none" stroke="{{ $slipColor }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/></svg>
                                    @endif
                                    @foreach($slipPoints as $i => $point)
                                        @continue($point['value'] === null)
                                        @php $slipThin = $point['reports'] < 5; @endphp
                                        <span data-slip-point="{{ $point['month'] }}" data-value="{{ $fmt($point['value'], 1) }}"@if($slipThin) data-thin @endif
                                              title="{{ $monthName($point['month']) }}: nilai tengah {{ $fmt($point['value'], 1) }}% (rata-rata {{ $fmt($point['mean'], 1) }}%, rentang {{ $fmt($point['min'], 1) }}% – {{ $fmt($point['max'], 1) }}%) · dari {{ $point['reports'] }} laporan"
                                              style="left: {{ $slipLeft($i) }}%; top: {{ $slipTop($point['value']) }}%; {{ $slipThin ? 'background: #fff; box-shadow: inset 0 0 0 2px '.$slipColor : 'background: '.$slipColor }}"
                                              class="absolute h-[9px] w-[9px] -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white"></span>
                                    @endforeach
                                    @foreach($slipPoints as $i => $point)
                                        <span aria-hidden="true" class="absolute top-[calc(100%+10px)] flex -translate-x-1/2 flex-col items-center whitespace-nowrap text-[11px] leading-[15px] {{ $point['value'] === null ? 'text-gray-400' : 'text-gray-600' }}" style="left: {{ $slipLeft($i) }}%">
                                            <span class="max-sm:hidden">{{ $carbonMonth($point['month'])->translatedFormat('M') }}</span>
                                            <span class="sm:hidden">{{ mb_substr($carbonMonth($point['month'])->translatedFormat('M'), 0, 1) }}</span>
                                            <span class="text-[10px] text-gray-400">{{ $i === 0 || str_ends_with($point['month'], '-01') ? substr($point['month'], 0, 4) : ' ' }}</span>
                                            <span class="pt-0.5 text-xs font-semibold tabular-nums text-gray-900" data-slip-month-value="{{ $point['month'] }}">{{ $point['value'] === null ? '—' : $fmt($point['value'], 1).'%' }}</span>
                                            @if($point['value'] !== null && $point['reports'] < 5)<span class="text-[10px] text-gray-500" data-slip-month-thin>{{ $point['reports'] }} laporan</span>@endif
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        @if($slipMissingMonths !== '' || $emptyMonths !== [])
                            <p class="mt-1.5 text-xs text-gray-500">@if($slipMissingMonths !== '')Tidak ada titik untuk {{ $slipMissingMonths }}, karena belum ada laporan propeller slip yang sah.@endif @if($emptyMonths !== [])Tidak ada titik untuk {{ implode(', ', $emptyMonths) }}, karena tidak ada laporan At Sea di bulan itu.@endif</p>
                        @endif
                    </div>
                    <div data-slip-view="tabel" hidden tabindex="0" role="region" aria-label="Tabel propeller slip per bulan" class="mt-3.5 overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full min-w-[600px] text-left text-sm tabular-nums">
                            <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600">
                                <tr>
                                    <th class="p-2.5">Bulan</th>
                                    <th class="p-2.5 text-right">Laporan sah</th>
                                    <th class="p-2.5 text-right">Nilai tengah (%)</th>
                                    <th class="p-2.5 text-right">Rata-rata (%)</th>
                                    <th class="p-2.5 text-right">Terendah – Tertinggi (%)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($slipPoints as $point)
                                    <tr class="hover:bg-gray-50/80">
                                        <td class="p-2.5">{{ $monthName($point['month']) }}</td>
                                        <td class="p-2.5 text-right">{{ $point['reports'] }}</td>
                                        <td class="p-2.5 text-right">{!! $point['value'] === null ? '<span class="text-xs text-gray-400">kurang data</span>' : e($fmt($point['value'], 1)).'%' !!}</td>
                                        <td class="p-2.5 text-right">{{ $point['mean'] === null ? '—' : $fmt($point['mean'], 1).'%' }}</td>
                                        <td class="p-2.5 text-right">{{ $point['min'] === null ? '—' : $fmt($point['min'], 1).'% – '.$fmt($point['max'], 1).'%' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        @endif

        {{-- 6. Simulasi Kecepatan --}}
        @php
            $simService = app(\App\Services\SpeedFuelSimulation::class);
            $typed = $simulation && $simulation['status'] === 'ok' ? $simulation['speed'] : null;
            $simOn = $typed !== null;
            $speedValue = static fn (float $speed) => rtrim(rtrim(sprintf('%.2F', $speed), '0'), '.');
            $routeName = static fn (array $route) => ($route['origin'] ?: 'asal tidak tertulis').' → '.($route['destination'] ?: 'tujuan tidak tertulis');
            $routeKey = static fn (array $route) => $route['origin'].'|'.$route['destination'];
        @endphp
        <section id="simulasi" aria-labelledby="sim-title" class="rounded-lg border border-gray-200 bg-white" data-simulation-card>
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
                <h2 id="sim-title" class="text-sm font-semibold text-gray-900">Simulasi kecepatan</h2>
                @if($simNormal)
                    @php
                        $normal = $simNormal;
                        $current = $simService->at($normal, $simOn ? $typed : $normal['speed']);
                        $ratio = $simOn ? '('.$fmt($typed).' ÷ '.$fmt($normal['speed']).')³' : '(kecepatan ÷ '.$fmt($normal['speed']).')³';
                    @endphp
                    <details class="relative" data-calc="simulation">
                        <summary class="{{ $infoBtnSummary }}" title="Info rumus simulasi kecepatan">{!! $infoBtnIcon !!}<span class="sr-only">Info rumus simulasi kecepatan</span></summary>
                        <ul class="{{ $popoverPanel }} list-disc space-y-1.5 pl-6">
                            <li><strong>Titik normal:</strong> {{ $fmt($normal['speed']) }} knot dari {{ $normal['reports'] }} laporan berlayar 20–25 jam yang sah.</li>
                            <li><strong>MFO M/E:</strong> {{ $fmt($normal['me_mfo'], 1) }} L/jam × {{ $ratio }}@if($simOn) = {{ $fmt($normal['me_mfo'] * $current['factor'], 1) }} L/jam @endif (hukum kubik baling-baling). MFO mesin bantu & boiler tetap {{ $fmt($normal['other_mfo'], 1) }} L/jam.</li>
                            <li><strong>HSD mesin bantu:</strong> tetap {{ $fmt($normal['other_hsd'], 1) }} L/jam.@if($normal['me_hsd'] > 0) HSD M/E {{ $fmt($normal['me_hsd'], 1) }} L/jam ikut dikali {{ $ratio }}.@endif</li>
                            @if($simRoute)
                                <li><strong>Pelayaran {{ $routeName($simRoute) }}:</strong> durasi normal {{ $simRoute['hours_median'] !== null ? 'nilai tengah pelayaran lengkap rute ini ('.$fmt($simRoute['hours_median']).' jam)' : $fmt($simRoute['distance_median'], 0).' NM ÷ '.$fmt($normal['speed']).' knot' }}. Hasil simulasi bersifat estimasi kisaran.</li>
                            @endif
                        </ul>
                    </details>
                @endif
            </div>

            <div class="p-5">
            @if(! $simNormal)
                <p class="text-sm text-gray-600" data-simulation="none">Simulasi belum bisa dihitung. {{ $simulation ? 'Baru ada '.$simulation['steady_reports'].' laporan berlayar 20–25 jam yang sah, sedangkan simulasi butuh '.\App\Services\SpeedFuelSimulation::MIN_REPORTS : 'Simulasi butuh sedikitnya '.\App\Services\SpeedFuelSimulation::MIN_REPORTS.' laporan berlayar 20–25 jam yang sah' }}. Perlebar rentang tanggal untuk menambah data.</p>
            @elseif(! $simRoute)
                <p class="text-sm text-gray-600" data-simulation="no-route">Lama dan BBM per pelayaran belum bisa dihitung. Belum ada pelayaran lengkap yang jarak dan BBM-nya sah. Perlebar rentang tanggal untuk menambah data.</p>
            @else
                @php
                    $presets = array_values(array_filter(array_map(fn ($delta) => $delta === 0 ? $normal['speed'] : round($normal['speed'] + $delta, 1), [-2, -1, 0, 1, 2]),
                        fn ($speed) => $speed >= 1 && $speed <= 25));
                    $isNormal = fn (float $speed) => abs($speed - $normal['speed']) < 0.006;
                    $isCurrent = fn (float $speed) => $simOn ? abs($speed - $typed) < 0.006 : $isNormal($speed);
                    $selectedKey = $routeKey($simRoute);
                    $distance = $simRoute['distance_median'];
                    $trip = fn (float $speed) => $simService->trip($normal, $simRoute, $speed);
                    $base = $trip($normal['speed']);
                    $now = $simOn ? $trip($typed) : $base;
                    $atNormal = ! $simOn || $isNormal($typed);
                    $simLink = fn (array $query) => route('report.analysis', ['vessel_id' => $vesselId] + $period + array_filter(['fleet' => $fleetFilter, 'hsd' => $hsdParam]) + $query).'#simulasi';
                    $signed = static fn (float $value, int $decimals) => (($rounded = round($value, $decimals)) > 0 ? '+' : ($rounded < 0 ? '−' : '')).$fmt(abs($rounded), $decimals);
                    $fuels = array_filter(['mfo' => 'MFO', 'hsd' => 'HSD'], fn ($fuel) => $base[$fuel] >= 1, ARRAY_FILTER_USE_KEY);
                    $tiles = ['hours' => ['label' => 'Lama pelayaran', 'unit' => 'jam', 'decimals' => 1]]
                        + array_map(fn ($name) => ['label' => $name.' per pelayaran', 'unit' => 'L', 'decimals' => 0], $fuels);
                    $chartFuel = isset($fuels[$meType]) ? $meType : array_key_first($fuels);
                    $curveTrips = array_map(fn ($point) => $trip($point['speed']), $simService->curve($normal, $typed));
                    [$xLo, $xHi] = [min(array_column($curveTrips, 'hours')), max(array_column($curveTrips, 'hours'))];
                    $passages = collect($simRoute['items'])->filter(fn ($passage) => $passage['median_eligible'] && $passage['fuel_ok'] && ($chartFuel === 'mfo' || $passage['hsd_ok'])
                        && $passage['hours'] > 0 && $passage['distance'] >= $distance / 2)
                        ->map(fn ($passage) => ['start' => $passage['start'], 'knots' => $passage['distance'] / $passage['hours'],
                            'hours' => $passage['hours'] * $distance / $passage['distance'], 'fuel' => $passage['fuel_'.$chartFuel] * $distance / $passage['distance']]);
                    $drawn = $passages->filter(fn ($passage) => $passage['hours'] >= $xLo && $passage['hours'] <= $xHi)->values();
                    $xScale = \App\Services\ChartScale::ticks($xLo, $xHi, 5);
                    $sx = fn (float $hours) => round(\App\Services\ChartScale::share($hours, $xScale['lo'], $xScale['hi']), 2);
                    $chartValues = [...array_column($curveTrips, $chartFuel), ...$drawn->pluck('fuel')->all()];
                    $yScale = \App\Services\ChartScale::ticks(min($chartValues), max($chartValues), 4);
                    $sy = fn (float $value) => round(100 - \App\Services\ChartScale::share($value, $yScale['lo'], $yScale['hi']), 2);
                @endphp
                <div class="space-y-3 rounded-lg border border-gray-200 bg-gray-50/70 p-4">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start" role="group" aria-label="Pilih rute">
                        <span class="w-28 shrink-0 text-xs font-semibold leading-8 text-gray-600">Rute</span>
                        <div class="flex flex-wrap items-center gap-1.5">
                            @foreach(array_slice($simRoutes, 0, 4) as $route)
                                <a href="{{ $simLink(array_filter(['sim_route' => $routeKey($route), 'sim_speed' => $simOn ? $speedValue($typed) : null])) }}" data-sim-route-chip="{{ $routeKey($route) }}" aria-current="{{ $routeKey($route) === $selectedKey ? 'true' : 'false' }}"
                                   class="inline-flex min-h-[34px] items-center rounded-md border px-3 text-xs font-semibold transition-colors {{ $routeKey($route) === $selectedKey ? 'border-sky-600 bg-sky-600 text-white shadow-sm' : 'border-gray-300 bg-white text-gray-700 hover:border-sky-500 hover:text-sky-700' }}">{{ $routeName($route) }}</a>
                            @endforeach
                            @if(count($simRoutes) > 4)
                                <form method="GET" action="{{ route('report.analysis') }}#simulasi" class="flex items-center gap-1.5">
                                    <input type="hidden" name="vessel_id" value="{{ $vesselId }}">
                                    <input type="hidden" name="start_date" value="{{ $start }}">
                                    <input type="hidden" name="end_date" value="{{ $end }}">
                                    @if($fleetFilter)<input type="hidden" name="fleet" value="{{ $fleetFilter }}">@endif
                                    @if($hsdParam)<input type="hidden" name="hsd" value="{{ $hsdParam }}">@endif
                                    @if($simOn)<input type="hidden" name="sim_speed" value="{{ $speedValue($typed) }}">@endif
                                    <label class="sr-only" for="sim-route">Rute lain</label>
                                    <select id="sim-route" name="sim_route" required class="h-[34px] max-w-[22rem] rounded-md border border-gray-300 bg-white px-2.5 text-xs text-gray-800 focus:border-sky-600 focus:outline-none">
                                        <option value="" disabled @selected(! in_array($selectedKey, array_map($routeKey, array_slice($simRoutes, 4)), true))>Rute lain…</option>
                                        @foreach(array_slice($simRoutes, 4) as $route)
                                            <option value="{{ $routeKey($route) }}" data-sim-route-option="{{ $routeKey($route) }}" @selected($routeKey($route) === $selectedKey)>{{ $routeName($route) }} · {{ $route['passages'] }} pelayaran</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="h-[34px] rounded-md border border-gray-300 bg-white px-3 text-xs font-semibold text-gray-700 hover:bg-gray-50">Pilih rute lain</button>
                                </form>
                            @endif
                        </div>
                    </div>
                    <p class="text-xs text-gray-500 sm:pl-[7.5rem]" data-sim-route-info>Jarak {{ $fmt($distance, 0) }} NM per pelayaran · kecepatan normal {{ $fmt($normal['speed']) }} knot</p>
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center" role="group" aria-label="Pilih kecepatan dalam knot">
                        <span class="w-28 shrink-0 text-xs font-semibold text-gray-600">Kecepatan (knot)</span>
                        <div class="flex flex-wrap items-center gap-1.5">
                            @foreach($presets as $speed)
                                <a href="{{ $simLink(['sim_route' => $selectedKey, 'sim_speed' => $speedValue($speed)]) }}" data-speed-preset="{{ $speedValue($speed) }}" aria-current="{{ $isCurrent($speed) ? 'true' : 'false' }}"
                                   class="inline-flex min-h-[34px] min-w-[4.25rem] items-center justify-center rounded-md border px-2.5 text-xs font-semibold tabular-nums transition-colors {{ $isCurrent($speed) ? 'border-sky-600 bg-sky-600 text-white shadow-sm' : 'border-gray-300 bg-white text-gray-800 hover:border-sky-500 hover:text-sky-700' }}">{{ $fmt($speed) }}{{ $isNormal($speed) ? ' normal' : '' }}</a>
                            @endforeach
                            <form method="GET" action="{{ route('report.analysis') }}#simulasi" class="flex items-center gap-1.5" aria-label="Kecepatan lain">
                                <input type="hidden" name="vessel_id" value="{{ $vesselId }}">
                                <input type="hidden" name="start_date" value="{{ $start }}">
                                <input type="hidden" name="end_date" value="{{ $end }}">
                                @if($fleetFilter)<input type="hidden" name="fleet" value="{{ $fleetFilter }}">@endif
                                @if($hsdParam)<input type="hidden" name="hsd" value="{{ $hsdParam }}">@endif
                                <input type="hidden" name="sim_route" value="{{ $selectedKey }}">
                                <label class="sr-only" for="sim-speed">Kecepatan lain (knot)</label>
                                <input id="sim-speed" type="number" name="sim_speed" step="0.1" min="1" max="25" required value="{{ $sim['sim_speed'] ?? '' }}" placeholder="lain"
                                       class="h-[34px] w-20 rounded-md border border-gray-300 bg-white px-2 text-xs focus:border-sky-600 focus:outline-none">
                                <button type="submit" class="h-[34px] rounded-md bg-sky-600 px-3 text-xs font-semibold text-white hover:bg-sky-700 transition-colors">Hitung</button>
                            </form>
                        </div>
                    </div>
                    @if($simOn && $simulation['far'])<p class="text-xs font-semibold text-amber-800 sm:pl-[7.5rem]" data-sim-far>Perkiraan ini kurang akurat karena kecepatannya jauh dari kecepatan normal kapal ({{ $fmt($normal['speed']) }} knot).</p>@endif
                </div>

                <div class="mt-5 grid grid-cols-1 gap-6 xl:grid-cols-2">
                    <div class="min-w-0 space-y-4">
                        <dl class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                            @foreach($tiles as $key => $tile)
                                @php $change = $now[$key] - $base[$key]; @endphp
                                <div class="flex flex-col gap-0.5 rounded-lg border border-gray-200 bg-gray-50/50 px-3.5 py-3">
                                    <dt class="text-xs text-gray-500">{{ $tile['label'] }}</dt>
                                    <dd class="flex items-baseline gap-1"><span class="text-xl font-bold leading-7 tabular-nums text-gray-900" data-sim-result="{{ $key }}">{{ $fmt($now[$key], $tile['decimals']) }}</span><span class="text-xs text-gray-500">{{ $tile['unit'] }}</span></dd>
                                    <dd class="text-xs font-semibold {{ $atNormal || abs($change) < 0.005 * $base[$key] ? 'text-gray-500' : ($change > 0 ? 'text-red-700' : 'text-emerald-700') }}">
                                        @if($atNormal)kecepatan normal @elseif($key === 'hours'){{ $fmt(abs($change)) }} jam {{ $change < 0 ? 'lebih cepat' : 'lebih lama' }} @else{{ $signed($change, 0) }} L @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                        @if(count($fuels) < 2)
                            <p class="text-xs text-gray-500">{{ implode(' dan ', array_diff(['MFO', 'HSD'], $fuels)) }} tidak ditampilkan, karena pemakaiannya di rute ini kurang dari 1 L per pelayaran.</p>
                        @endif
                        <div class="overflow-x-auto rounded-lg border border-gray-200">
                            <table class="w-full text-left text-sm tabular-nums">
                                <caption class="bg-gray-50/70 px-3 py-2 text-left text-xs text-gray-500 border-b border-gray-200">Satu pelayaran {{ $routeName($simRoute) }} ({{ $fmt($distance, 0) }} NM). Angka kecil = selisih dari kecepatan normal.</caption>
                                <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase text-gray-600"><tr><th class="px-3 py-2">Kecepatan</th><th class="px-3 py-2 text-right">Lama (jam)</th>@foreach($fuels as $fuelName)<th class="px-3 py-2 text-right">{{ $fuelName }} (L)</th>@endforeach</tr></thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach($presets as $speed)
                                        @php $point = $trip($speed); @endphp
                                        <tr class="{{ $isCurrent($speed) ? 'bg-blue-50 font-semibold' : 'hover:bg-gray-50/80' }}">
                                            <td class="px-3 py-2">{{ $fmt($speed) }} knot{{ $isNormal($speed) ? ' · normal' : '' }}</td>
                                            <td class="px-3 py-2 text-right">{{ $fmt($point['hours']) }}@unless($isNormal($speed)) <span class="text-xs font-normal text-gray-500">{{ $signed($point['hours'] - $base['hours'], 1) }}</span>@endunless</td>
                                            @foreach($fuels as $fuel => $fuelName)
                                                <td class="px-3 py-2 text-right">{{ $fmt($point[$fuel], 0) }}@unless($isNormal($speed)) <span class="text-xs font-normal text-gray-500">{{ $signed($point[$fuel] - $base[$fuel], 0) }}</span>@endunless</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <figure class="min-w-0 space-y-2.5 overflow-hidden rounded-lg border border-gray-200 p-4" data-trip-chart>
                        <figcaption class="space-y-1">
                            <span class="block text-sm font-semibold text-gray-900">{{ $fuels[$chartFuel] }} per pelayaran dan lama pelayaran</span>
                        </figcaption>
                        <ul aria-label="Keterangan grafik" class="flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-600">
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-0.5 w-4 rounded" style="background: {{ $colors[$chartFuel] }}"></span>Perkiraan (titik = kecepatan di tabel)</li>
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2 w-2 rounded-full bg-gray-400"></span>Pelayaran tercatat di rute ini ({{ $drawn->count() }}), dihitung untuk jarak {{ $fmt($distance, 0) }} NM</li>
                        </ul>
                        <p aria-hidden="true" data-axis="trip-y" class="text-[11px] font-medium text-gray-500">{{ $fuels[$chartFuel] }} per pelayaran (L)</p>
                        <div class="maritime-trip-wrap" style="height: 304px">
                            <div class="maritime-trip-plot">
                                @foreach($yScale['ticks'] as $tick)
                                    <span aria-hidden="true" class="absolute inset-x-0 h-px bg-gray-100" style="top: {{ $sy($tick) }}%"></span>
                                    <span aria-hidden="true" class="absolute right-[calc(100%+8px)] -translate-y-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="top: {{ $sy($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                @endforeach
                                @foreach($drawn as $passage)
                                    <span data-passage-dot="{{ $passage['start'] }}" title="Berangkat {{ $day($passage['start']) }} · {{ $fmt($passage['knots']) }} knot: {{ $fmt($passage['hours']) }} jam, {{ $fmt($passage['fuel'], 0) }} L {{ $fuels[$chartFuel] }}"
                                          class="absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-gray-400/75" style="left: {{ $sx($passage['hours']) }}%; top: {{ $sy($passage['fuel']) }}%"></span>
                                @endforeach
                                <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible">
                                    <path d="{{ \App\Services\ChartScale::path(array_map(fn ($point) => [$sx($point['hours']), $sy($point[$chartFuel])], $curveTrips)) }}" fill="none" stroke="{{ $colors[$chartFuel] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                </svg>
                                @foreach($presets as $speed)
                                    @php
                                        $point = $trip($speed);
                                        $sxVal = $sx($point['hours']);
                                        $syVal = $sy($point[$chartFuel]);
                                        $labelAlignX = $sxVal < 16 ? 'translate-x-0' : ($sxVal > 84 ? '-translate-x-full' : '-translate-x-1/2');
                                        $labelAlignY = $syVal < 14 ? 'translate-y-3' : '-translate-y-[calc(100%+9px)]';
                                    @endphp
                                    @continue($point['hours'] < $xLo || $point['hours'] > $xHi)
                                    <span data-trip-speed="{{ $speedValue($speed) }}" title="{{ $fmt($speed) }} knot: {{ $fmt($point['hours']) }} jam, {{ $fmt($point[$chartFuel], 0) }} L {{ $fuels[$chartFuel] }}"
                                          class="absolute h-[11px] w-[11px] -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 {{ $isCurrent($speed) ? 'ring-gray-900 z-10' : 'ring-white' }}" style="left: {{ $sxVal }}%; top: {{ $syVal }}%; background: {{ $colors[$chartFuel] }}"></span>
                                    <span aria-hidden="true" class="absolute {{ $labelAlignX }} {{ $labelAlignY }} whitespace-nowrap rounded bg-white/90 px-1 text-[11px] font-semibold tabular-nums text-gray-900" style="left: {{ $sxVal }}%; top: {{ $syVal }}%">{{ $fmt($speed) }}{{ $isNormal($speed) ? ' normal' : '' }}</span>
                                @endforeach
                                @foreach($xScale['ticks'] as $tick)
                                    <span aria-hidden="true" class="absolute top-[calc(100%+6px)] -translate-x-1/2 text-[11px] tabular-nums text-gray-500" style="left: {{ $sx($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                @endforeach
                                <span aria-hidden="true" data-axis="trip-x" class="absolute left-1/2 top-[calc(100%+26px)] -translate-x-1/2 whitespace-nowrap text-[11px] text-gray-500">Lama pelayaran (jam)</span>
                            </div>
                        </div>
                        <p class="text-xs text-gray-500">Makin ke kiri, makin cepat pelayarannya.@if($passages->count() > $drawn->count()) {{ $passages->count() - $drawn->count() }} pelayaran di luar rentang ±3 knot tidak digambar.@endif</p>
                    </figure>
                </div>
            @endif
            </div>
        </section>

        {{-- 7. Rute yang Dilayari --}}
        <section id="rute" class="rounded-lg border border-gray-200 bg-white" aria-labelledby="routes-title">
            @php
                $routeTest = $ev['routes'] === null ? 'kurang' : ($ev['routes']['p'] < 0.05 ? 'nyata' : 'belum-terbukti');
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
                <div class="flex flex-wrap items-baseline gap-2">
                    <h2 id="routes-title" class="text-sm font-semibold text-gray-900">Rute yang dilayari</h2>
                    <span class="text-xs text-gray-500">{{ $fmt($h['routes'], 0) }} rute · {{ $fmt($h['passages'], 0) }} pelayaran · klik rute untuk melihat rincian</span>
                </div>
                <details class="relative" data-calc="routes">
                    <summary class="{{ $infoBtnSummary }}" title="Info perhitungan per rute">{!! $infoBtnIcon !!}<span class="sr-only">Info perhitungan per rute</span></summary>
                    <ul class="{{ $popoverPanel }} list-disc space-y-1.5 pl-6">
                        <li><strong>Nilai tengah per pelayaran:</strong> diambil dari pelayaran lengkap (tidak terpotong batas tanggal atau jeda laporan).</li>
                        <li data-route-test="{{ $routeTest }}">@if($routeTest === 'kurang')
                                Rute belum bisa dibandingkan. Perlu sedikitnya 2 rute yang masing-masing punya 2 pelayaran ≥ 6 jam dengan BBM dan jarak yang sah.
                            @else
                                <strong>Perbandingan antar-rute:</strong> membandingkan BBM M/E per NM tiap rute dengan rata-rata kapal. Selisih tertinggi dan terendah {{ $fmt($ev['routes']['spread_pct'], 0) }}% {{ $routeTest === 'nyata' ? 'lebih besar secara signifikan dari' : 'masih sebanding dengan' }} variasi naik-turun antar-pelayaran pada rute yang sama.
                            @endif</li>
                    </ul>
                </details>
            </div>

            @if($ev['routes'] && $h['rates']['per_nm']['me'])
                @php
                    $vesselRate = $h['rates']['per_nm']['me'];
                    $tested = collect($ev['routes']['routes'])->keyBy('route');
                    $picked = collect($vessel['routes'])->filter(fn ($route) => $tested->has($routeName($route)))->take(6);
                    $skipped = collect($vessel['routes'])->take($picked->keys()->last() + 1)->map($routeName)->reject(fn ($name) => $tested->has($name));
                    $chartRoutes = $picked->map(fn ($route) => ['name' => $routeName($route), 'passages' => $route['passages'], 'rate' => $route['rates']['per_nm']['me'],
                            'split' => $meSplit($route['rates']['per_nm'], $hsdVessel), 'each' => $tested[$routeName($route)]['rates'],
                            'diff' => 100 * ($route['rates']['per_nm']['me'] / $vesselRate - 1)])
                        ->sortByDesc('rate')->values();
                    [$top, $bottom] = [$chartRoutes->first(), $chartRoutes->last()];
                    $diffSpan = max(10, 1.4 * $chartRoutes->max(fn ($route) => abs($route['diff'])));
                    $diffScale = \App\Services\ChartScale::ticks(-$diffSpan, $diffSpan);
                    $diffX = fn (float $diff) => round(\App\Services\ChartScale::share($diff, $diffScale['lo'], $diffScale['hi']), 2);
                    $chartCols = 'grid grid-cols-[12rem_minmax(0,1fr)_9.5rem] gap-x-5';
                @endphp
                <figure class="mx-5 mt-4 rounded-lg border border-gray-200 bg-gray-50/40 p-4 overflow-hidden">
                    <figcaption class="space-y-1">
                        <span class="block text-sm font-semibold text-gray-900">BBM M/E per NM per rute, dibanding rata-rata kapal · {{ $chartRoutes->count() }} rute{{ $tested->count() > $chartRoutes->count() ? ' tersering' : '' }}</span>
                        <span class="block text-xs text-gray-600" data-route-caption>@if($routeTest === 'nyata')
                                <strong>{{ $top['name'] }}</strong> paling boros ({{ $fmt($top['rate']) }} L/NM) dan <strong>{{ $bottom['name'] }}</strong> paling hemat ({{ $fmt($bottom['rate']) }} L/NM).
                            @elseif($top['rate'] / $bottom['rate'] - 1 < 0.05)
                                {{ [2 => 'Kedua', 3 => 'Ketiga', 4 => 'Keempat', 5 => 'Kelima', 6 => 'Keenam'][$chartRoutes->count()] }} rute hampir sama, {{ $fmt($bottom['rate']) === $fmt($top['rate']) ? 'sekitar '.$fmt($top['rate']) : $fmt($bottom['rate']).'–'.$fmt($top['rate']) }} L/NM.
                            @else
                                <strong>{{ $top['name'] }}</strong> paling boros ({{ $fmt($top['rate']) }} L/NM) dan <strong>{{ $bottom['name'] }}</strong> paling hemat ({{ $fmt($bottom['rate']) }} L/NM). Selisih ini masih sebesar naik-turun antarpelayaran di rute yang sama.
                            @endif</span>
                    </figcaption>
                    <div class="mt-2 overflow-x-auto" tabindex="0" role="region" aria-label="Grafik BBM M/E per NM tiap rute dibanding rata-rata kapal {{ $fmt($vesselRate) }} L/NM"><div class="min-w-[640px] pr-2">
                        <div class="{{ $chartCols }} h-7 text-[11px] text-gray-500" aria-hidden="true">
                            <span data-axis="route-y" class="self-end pb-1.5 text-right font-medium">Rute</span>
                            <span class="relative block">
                                <span class="absolute bottom-1.5 left-0">← lebih hemat</span>
                                <span class="absolute bottom-1.5 right-0">lebih boros →</span>
                                <span class="absolute bottom-0 left-1/2 h-1.5 w-0.5 -translate-x-1/2 bg-gray-600"></span>
                                <span class="absolute bottom-1.5 left-1/2 -translate-x-1/2 whitespace-nowrap rounded bg-white px-2 font-semibold text-gray-900">Rata-rata kapal {{ $fmt($vesselRate) }} L/NM</span>
                            </span>
                            <span></span>
                        </div>
                        @foreach($chartRoutes as $route)
                            @php
                                $x = $diffX($route['diff']);
                                $left = $route['diff'] <= -0.05;
                                $said = abs($route['diff']) < 0.05 ? 'sama dengan rata-rata kapal' : $fmt(abs($route['diff'])).'% lebih '.($route['diff'] > 0 ? 'boros' : 'hemat').' dari rata-rata kapal';
                            @endphp
                            <div class="{{ $chartCols }} h-[44px] items-center" data-route-row="{{ $route['name'] }}"
                                 title="{{ $route['name'] }}: {{ $fmt($route['rate']) }} L/NM = {{ $route['split'] }}, {{ $said }} · {{ $route['passages'] }} pelayaran, satu pelayaran terendah {{ $fmt(min($route['each'])) }}, tertinggi {{ $fmt(max($route['each'])) }} L/NM">
                                <span class="min-w-0 text-right leading-tight"><span class="block truncate text-xs font-medium text-gray-800">{{ $route['name'] }}</span><span class="block text-[11px] text-gray-500">{{ $route['passages'] }} pelayaran</span></span>
                                <span class="relative block h-full" aria-hidden="true">
                                    @foreach($diffScale['ticks'] as $tick)<span class="absolute inset-y-0 {{ $tick == 0 ? 'w-0.5 -translate-x-1/2 bg-gray-600' : 'w-px bg-gray-200/70' }}" style="left: {{ $diffX($tick) }}%"></span>@endforeach
                                    <span class="absolute top-1/2 h-0.5 -translate-y-1/2 bg-sky-600/70" style="left: {{ min($x, 50) }}%; width: {{ abs($x - 50) }}%"></span>
                                    <span class="absolute top-1/2 h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-sky-700 ring-[3px] ring-white" style="left: {{ $x }}%"></span>
                                    <span class="absolute top-1/2 -translate-y-1/2 {{ $left ? '-translate-x-full' : '' }} whitespace-nowrap text-xs font-semibold tabular-nums text-gray-900" style="left: calc({{ $x }}% {{ $left ? '-' : '+' }} 12px)">{{ abs($route['diff']) < 0.05 ? 'sama' : ($route['diff'] > 0 ? '+' : '−').$fmt(abs($route['diff'])).'%' }}</span>
                                </span>
                                <span class="whitespace-nowrap leading-tight"><span class="block text-xs text-gray-900"><strong class="font-semibold tabular-nums">{{ $fmt($route['rate']) }}</strong> L/NM</span><span class="block text-[11px] text-gray-500" data-route-split>{{ $route['split'] }}</span><span class="sr-only">{{ $said }}</span></span>
                            </div>
                        @endforeach
                        <div class="{{ $chartCols }} h-[24px]" aria-hidden="true">
                            <span></span>
                            <span class="relative block">@foreach($diffScale['ticks'] as $tick)<span class="absolute top-1 -translate-x-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="left: {{ $diffX($tick) }}%">{{ $tick == 0 ? '0' : ($tick > 0 ? '+' : '−').$fmt(abs($tick), 0).'%' }}</span>@endforeach</span>
                            <span></span>
                        </div>
                        <div class="{{ $chartCols }} h-5" aria-hidden="true">
                            <span></span>
                            <span data-axis="route-x" class="text-center text-[11px] text-gray-500">Selisih BBM M/E per NM dari rata-rata kapal (%)</span>
                            <span></span>
                        </div>
                    </div></div>
                    @if($skipped->isNotEmpty())<p class="mt-1.5 text-xs text-gray-500" data-route-skipped>{{ $skipped->implode(', ') }} tidak digambar karena belum punya 2 pelayaran ≥ 6 jam dengan BBM dan jarak yang sah.</p>@endif
                </figure>
            @endif

            @if($vessel['routes'] === [])
                <p class="px-5 py-6 text-sm text-gray-500">Belum ada pelayaran dari laporan At Sea pada tanggal yang dipilih.{{ $h['short_trips'] ? ' Ada '.$h['short_trips'].' perjalanan pendek di bagian Data pendukung di bawah.' : '' }}</p>
            @else
                @php
                    $columns = 'grid items-center gap-x-2.5 grid-cols-[minmax(13rem,2.3fr)_repeat(3,minmax(4.75rem,1fr))_repeat(5,minmax(3.75rem,0.85fr))]';
                    $dot = fn (string $fuel) => '<span aria-hidden="true" class="mr-1 inline-block h-2 w-2 rounded-full align-middle" style="background: '.$colors[$fuel].'"></span>';
                    $shownRoutes = 10;
                @endphp
                <div class="mt-4 overflow-x-auto px-5 pb-4"><div class="min-w-[840px] rounded-lg border border-gray-200 overflow-hidden">
                    <div class="{{ $columns }} bg-gray-50 pt-2 text-[11px] font-semibold uppercase tracking-wider text-gray-500">
                        <span></span>
                        <span class="col-span-3 border-b border-gray-200 pb-1 text-center">Laju BBM (L)</span>
                        <span class="col-span-5 border-b border-gray-200 pb-1 text-center">Satu pelayaran · nilai tengah</span>
                    </div>
                    <div class="{{ $columns }} border-b border-gray-200 bg-gray-50 px-3 py-2 text-xs font-semibold leading-4 text-gray-600">
                        <span>Rute</span>
                        <span class="text-right">{!! $dot($meType) !!}M/E per NM</span>
                        <span class="text-right">{!! $dot('mfo') !!}MFO per 24 jam</span>
                        <span class="text-right">{!! $dot('hsd') !!}HSD per hari @if($hsdSources !== null)<span class="block text-[10px] font-normal text-gray-400" data-route-hsd-all>semua sumber</span>@endif</span>
                        <span class="text-right">Hari</span>
                        <span class="text-right">Jarak (NM)</span>
                        <span class="text-right">Kecepatan</span>
                        <span class="text-right">{!! $dot('mfo') !!}MFO (L)</span>
                        <span class="text-right">{!! $dot('hsd') !!}HSD (L)</span>
                    </div>
                    @foreach($vessel['routes'] as $routeIndex => $route)
                        @php $eligible = collect($route['items'])->where('median_eligible', true); @endphp
                        <details class="border-b border-gray-100 last:border-b-0" data-route="{{ $route['origin'] }}|{{ $route['destination'] }}" @if($routeIndex >= $shownRoutes) data-extra-route @endif>
                            <summary class="{{ $columns }} cursor-pointer list-none px-3 py-2.5 text-sm tabular-nums hover:bg-gray-50/80 transition-colors [&::-webkit-details-marker]:hidden">
                                <span class="flex min-w-0 items-start gap-1.5">
                                    <svg aria-hidden="true" viewBox="0 0 24 24" class="route-chevron mt-0.5 h-4 w-4 shrink-0 text-gray-400 transition-transform" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
                                    <span class="min-w-0"><span class="block font-semibold text-gray-900">{{ $routeName($route) }}</span>
                                        <span class="block text-xs text-gray-500">{{ $fmt($route['passages'], 0) }} pelayaran{{ $route['complete_passages'] < $route['passages'] ? ' · '.$route['complete_passages'].' lengkap' : '' }} · {{ $fmt($route['sea_days'], 0) }} hari di laut</span></span>
                                </span>
                                <span class="text-right">{{ $meNm($route['rates']) }}@if($meSplit($route['rates']['per_nm'], $hsdVessel) !== '')<span class="block whitespace-nowrap text-xs text-gray-500" data-me-split>{{ $meSplit($route['rates']['per_nm'], $hsdVessel) }}</span>@endif</span>
                                <span class="text-right">@if($hsdVessel){{ $noMfoCell }}@else{{ $rateNum($route['rates']['per_24h']['mfo'], 'mfo-24h') }}@if($engineParts($route['rates']['per_24h']['parts']) !== '')<span class="block whitespace-nowrap text-xs text-gray-500" data-mfo-split>{{ $engineParts($route['rates']['per_24h']['parts']) }}</span>@endif @endif</span>
                                <span class="text-right">{{ $rateNum($route['rates']['per_day']['hsd'], 'hsd-day') }}@if($engineParts($route['rates']['per_day']['parts']) !== '')<span class="block whitespace-nowrap text-xs text-gray-500" data-hsd-split>{{ $engineParts($route['rates']['per_day']['parts']) }}</span>@endif</span>
                                <span class="text-right">{{ $whole($route['days_median']) }}</span>
                                <span class="text-right">{{ $fmt($route['distance_median'], 0) }}</span>
                                <span class="text-right">{{ $route['speed_median'] === null ? '—' : $fmt($route['speed_median']) }}@if($route['speed_min'] !== null && $route['speed_min'] !== $route['speed_max'])<span class="block text-xs text-gray-500">{{ $fmt($route['speed_min']) }}–{{ $fmt($route['speed_max']) }}</span>@endif</span>
                                <span class="text-right" data-passage-fuel="mfo">@if($hsdVessel){{ $noMfoCell }}@else{{ $fmt($route['fuel_mfo_median'], 0) }}@endif</span>
                                <span class="text-right" data-passage-fuel="hsd">{{ $fmt($route['fuel_hsd_median'], 0) }}</span>
                            </summary>
                            <div class="border-t border-gray-200 bg-gray-50/70 p-4 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <a class="text-xs font-semibold text-sky-700 hover:underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vesselId] + $period + ['route_key' => $route['origin'].'|'.$route['destination']]) }}">Lihat anomali rute ini &rarr;</a>
                                    <details class="relative" data-calc="route">
                                        <summary class="inline-flex cursor-pointer list-none items-center gap-1 text-xs font-medium text-sky-700 hover:underline [&::-webkit-details-marker]:hidden"><i class="fas fa-circle-info"></i> Ringkasan rumus rute</summary>
                                        <ul class="{{ $popoverPanel }} space-y-1.5">
                                            @include('report_analysis.partials.rate_calc', ['rates' => $route['rates'], 'meType' => $meType, 'hsdSources' => null])
                                        </ul>
                                    </details>
                                </div>
                                <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
                                    <table class="w-full text-left text-sm">
                                        <thead class="border-b border-gray-200 bg-gray-50 align-middle text-xs font-semibold uppercase text-gray-600">
                                            <tr><th class="p-2.5 whitespace-nowrap"><div class="inline-flex items-center gap-1 whitespace-nowrap"><span>Pelayaran</span>{!! $info('status pelayaran', '"lengkap" berarti dipakai untuk semua nilai tengah. Pelayaran terpotong atau BBM tidak sah tidak ikut nilai tengah terkait.') !!}</div></th><th class="p-2.5 text-right whitespace-nowrap">Hari</th><th class="p-2.5 text-right whitespace-nowrap">Jam layar</th><th class="p-2.5 text-right whitespace-nowrap">Jarak (NM)</th><th class="p-2.5 text-right whitespace-nowrap">Kecepatan (knot)</th><th class="p-2.5 text-right whitespace-nowrap">BBM (L)</th></tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100 tabular-nums">
                                            @foreach($route['items'] as $passage)
                                                <tr class="align-top">
                                                    <td class="p-2.5">{{ $day($passage['start']) }}@if($passage['end'] !== $passage['start']) – {{ $day($passage['end']) }}@endif
                                                        @if($passage['median_eligible'])<span data-passage-status="lengkap" class="ml-1 rounded bg-emerald-50 px-1.5 py-0.5 text-[11px] font-medium text-emerald-700">lengkap</span>@endif
                                                        @if($passage['incomplete'])<span data-passage-status="terpotong" class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-[11px] text-amber-800">{{ $passage['missing_days'] ? $passage['missing_days'].' hari kosong' : 'tidak lengkap' }}</span>@endif
                                                        @if($passage['distance_rise'])<span data-passage-status="sisa-jarak-naik" class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-[11px] text-amber-800">mungkin 2 pelayaran</span>@endif
                                                        @unless($passage['fuel_ok'])<span data-passage-status="bbm-tidak-sah" class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-[11px] text-amber-800">BBM perlu dicek</span>@endunless</td>
                                                    <td class="p-2.5 text-right font-semibold">{{ $passage['days'] }}</td>
                                                    <td class="p-2.5 text-right">@if($passage['hours'] === null)<span class="text-xs text-gray-400">{{ $passage['hours_used_rows'] ? $fmt($passage['hours_known']).' ('.$passage['hours_used_rows'].'/'.$passage['days'].')' : '—' }}</span>@else{{ $fmt($passage['hours']) }}@endif</td>
                                                    <td class="p-2.5 text-right">@if($passage['distance'] === null)<span class="text-xs text-gray-400">{{ $passage['distance_used_rows'] ? $fmt($passage['distance_known'], 0).' ('.$passage['distance_used_rows'].'/'.$passage['days'].')' : '—' }}</span>@else{{ $fmt($passage['distance'], 0) }}@endif</td>
                                                    <td class="p-2.5 text-right font-semibold">{{ $passage['speed'] === null ? '—' : $fmt($passage['speed']) }}</td>
                                                    <td class="p-2.5 text-right">{{ $fmt($passage['fuel_noon'], 0) }}</td>
                                                </tr>
                                                <tr class="bg-gray-50/40"><td colspan="6" class="px-3 py-2">
                                                    <details>
                                                        <summary class="cursor-pointer text-xs font-medium text-sky-700 hover:underline">Rincian · {{ count($passage['rows']) }} laporan harian{{ $passage['noted_rows'] ? ' · '.$passage['noted_rows'].' dengan catatan' : '' }}</summary>
                                                        @include('report_analysis.partials.passage_calc', ['passage' => $passage])
                                                        <table class="mt-2.5 w-full text-xs tabular-nums">
                                                            <thead class="border-b border-gray-200 text-gray-500"><tr><th class="p-1.5 text-left">Tanggal</th><th class="p-1.5 text-right">Jam</th><th class="p-1.5 text-right">NM</th><th class="p-1.5 text-right">Speed</th><th class="p-1.5 text-right">Jarak ÷ jam</th><th class="p-1.5 text-right">BBM (L)</th><th class="p-1.5 text-left">Catatan</th></tr></thead>
                                                            <tbody class="divide-y divide-gray-100">
                                                                @foreach($passage['rows'] as $row)
                                                                    <tr class="align-top">
                                                                        <td class="p-1.5"><a class="font-medium text-sky-700 hover:underline" href="{{ route('report.analysis.data', ['type' => 'sea', 'vessel_id' => $vesselId, 'start_date' => $row['date'], 'end_date' => $row['date'], 'assessment_start_date' => $start, 'assessment_end_date' => $end]) }}">{{ $day($row['date']) }}</a>@if($row['departure'] !== $passage['origin'] || $row['destination'] !== $passage['destination'] || strtoupper(trim((string) $row['source_departure'])) !== $row['departure'] || strtoupper(trim((string) $row['source_destination'])) !== $row['destination'])<span class="block text-gray-400">{{ $row['source_departure'] ?: '(kosong)' }} → {{ $row['source_destination'] ?: '(kosong)' }}</span>@endif</td>
                                                                        <td class="p-1.5 text-right">{{ $fmt($row['hours']) }}</td>
                                                                        <td class="p-1.5 text-right">{{ $fmt($row['nm']) }}</td>
                                                                        <td class="p-1.5 text-right">@if($row['counted']){{ $fmt($row['speed'], 2) }}@else<span class="text-gray-400">{{ $fmt($row['speed'], 2) }}</span>@endif</td>
                                                                        <td class="p-1.5 text-right">{{ $fmt($row['derived_speed'], 2) }}</td>
                                                                        <td class="p-1.5 text-right">{{ $fmt($row['fuel'], 0) }}</td>
                                                                        <td class="p-1.5 text-gray-500">{{ $row['note'] }}</td>
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </details>
                                                </td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </details>
                    @endforeach
                </div></div>
                @if(count($vessel['routes']) > $shownRoutes)
                    <div class="flex justify-center px-5 pb-4 pt-1">
                        <button type="button" data-more-routes aria-expanded="true" data-closed-label="Tampilkan {{ count($vessel['routes']) - $shownRoutes }} rute lainnya" data-open-label="Tampilkan {{ $shownRoutes }} rute teratas saja"
                                class="min-h-[36px] rounded-md border border-gray-300 bg-white px-4 text-xs font-semibold text-gray-700 hover:bg-gray-50">Tampilkan {{ $shownRoutes }} rute teratas saja</button>
                    </div>
                @endif
            @endif
        </section>

        {{-- 8. Data Pendukung --}}
        <details class="rounded-lg border border-gray-200 bg-white" data-support="vessel">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 bg-gray-50/70 px-5 py-3.5 rounded-t-lg [&::-webkit-details-marker]:hidden">
                <span class="space-y-0.5">
                    <span class="block text-sm font-semibold text-gray-900">Data pendukung (bukan At Sea)@if($vessel['short_trips'] !== []) <span class="font-normal text-gray-500">· {{ count($vessel['short_trips']) }} perjalanan pendek</span>@endif</span>
                    <span class="block text-xs text-gray-500">Hari di pelabuhan (In Port), laporan tiba, dan perjalanan pendek tanpa laporan At Sea.</span>
                </span>
                <svg aria-hidden="true" viewBox="0 0 24 24" class="route-chevron h-4 w-4 shrink-0 text-gray-500 transition-transform" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
            </summary>
            <div class="border-t border-gray-200 px-5 pb-5 pt-4">
                <ul class="space-y-1.5 text-sm text-gray-700">
                    <li><strong>Hari di pelabuhan:</strong> {{ $fmt($h['port_days'], 0) }} hari (laporan In Port).{{ $h['both_days'] > 0 ? ' '.$h['both_days'].' tanggal memiliki laporan At Sea dan In Port sekaligus.' : '' }}</li>
                    <li><strong>Laporan tiba:</strong> {{ $fmt($h['without_arrival'], 0) }} pelayaran belum punya laporan tiba.
                        @if($h['arrivals_not_shown'] > 0) {{ $fmt($h['arrivals_not_shown'], 0) }} laporan tiba belum tersambung ke pelayaran. <a class="font-semibold text-sky-700 hover:underline" href="{{ route('report.analysis.data', ['type' => 'voyage', 'vessel_id' => $vesselId] + $period) }}">Lihat di Data sumber</a>.@endif</li>
                </ul>
                @if($vessel['short_trips'] !== [])
                    <h3 class="mt-4 text-sm font-semibold text-gray-900">Perjalanan pendek tanpa laporan At Sea ({{ count($vessel['short_trips']) }})</h3>
                    <div class="mt-2 overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full min-w-[640px] text-left text-sm tabular-nums">
                            <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase text-gray-600"><tr><th class="p-2.5">Rute</th><th class="p-2.5">Berangkat – tiba</th><th class="p-2.5 text-right">Lama (jam)</th><th class="p-2.5 text-right">Jarak (NM)</th><th class="p-2.5 text-right">BBM laporan tiba (L)</th></tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($vessel['short_trips'] as $trip)
                                    <tr class="hover:bg-gray-50/80"><td class="p-2.5">{{ $trip['origin'] }} → {{ $trip['destination'] }}</td>
                                        <td class="p-2.5">{{ $day($trip['start']) }} – <a class="font-medium text-sky-700 hover:underline" href="{{ route('report.analysis.voyage', $trip['arrival_id']) }}">{{ $day($trip['arrival_at']) }}</a></td>
                                        <td class="p-2.5 text-right">{{ $fmt($trip['arrival_hours']) }}</td>
                                        <td class="p-2.5 text-right">{{ $fmt($trip['arrival_distance'], 0) }}</td>
                                        <td class="p-2.5 text-right">{{ $fmt($trip['fuel_arrival'], 0) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </details>

        <script>
            (function () {
                var tiles = document.querySelectorAll('[data-tile]');
                tiles.forEach(function (tile) {
                    tile.addEventListener('click', function () {
                        tiles.forEach(function (other) {
                            other.setAttribute('aria-pressed', other === tile ? 'true' : 'false');
                            document.querySelector('[data-month-chart="' + other.dataset.tile + '"]').hidden = other !== tile;
                        });
                    });
                });
                var toggles = document.querySelectorAll('[data-view-toggle]');
                toggles.forEach(function (button) {
                    button.addEventListener('click', function () {
                        var view = button.dataset.viewToggle;
                        toggles.forEach(function (other) { other.setAttribute('aria-pressed', other.dataset.viewToggle === view ? 'true' : 'false'); });
                        document.querySelectorAll('[data-view]').forEach(function (part) { part.hidden = part.dataset.view !== view; });
                    });
                });
                var slipToggles = document.querySelectorAll('[data-slip-toggle]');
                slipToggles.forEach(function (button) {
                    button.addEventListener('click', function () {
                        var view = button.dataset.slipToggle;
                        slipToggles.forEach(function (other) { other.setAttribute('aria-pressed', other.dataset.slipToggle === view ? 'true' : 'false'); });
                        document.querySelectorAll('[data-slip-view]').forEach(function (part) { part.hidden = part.dataset.slipView !== view; });
                    });
                });
                var more = document.querySelector('[data-more-routes]');
                if (more) {
                    var extra = document.querySelectorAll('[data-extra-route]');
                    var show = function (open) {
                        extra.forEach(function (route) { route.hidden = !open; });
                        more.setAttribute('aria-expanded', open ? 'true' : 'false');
                        more.textContent = open ? more.dataset.openLabel : more.dataset.closedLabel;
                    };
                    show(false);
                    more.addEventListener('click', function () { show(more.getAttribute('aria-expanded') !== 'true'); });
                }
                var params = new URLSearchParams(location.search);
                params.delete('hsd');
                params.sort();
                var stateKey = 'maritim:' + params.toString();
                var saved = {};
                try { saved = JSON.parse(sessionStorage.getItem(stateKey)) || {}; } catch (e) { saved = {}; }
                var savedTile = saved.tile && document.querySelector('[data-tile="' + saved.tile + '"]');
                if (savedTile) { savedTile.click(); }
                var savedView = saved.view && document.querySelector('[data-view-toggle="' + saved.view + '"]');
                if (savedView) { savedView.click(); }
                var savedSlipView = saved.slipView && document.querySelector('[data-slip-toggle="' + saved.slipView + '"]');
                if (savedSlipView) { savedSlipView.click(); }
                if (more && saved.more) { more.click(); }
                if (!location.hash && saved.y) { window.scrollTo(0, saved.y); }
                window.maritimeSaveView = function (fromUrl) {
                    var now = new URL(fromUrl || location.href).searchParams;
                    now.delete('hsd');
                    now.sort();
                    var tile = document.querySelector('[data-tile][aria-pressed="true"]');
                    var view = document.querySelector('[data-view-toggle][aria-pressed="true"]');
                    var slipView = document.querySelector('[data-slip-toggle][aria-pressed="true"]');
                    var moreNow = document.querySelector('[data-more-routes]');
                    try {
                        sessionStorage.setItem('maritim:' + now.toString(), JSON.stringify({ tile: tile && tile.dataset.tile, view: view && view.dataset.viewToggle,
                            slipView: slipView && slipView.dataset.slipToggle,
                            more: !!moreNow && moreNow.getAttribute('aria-expanded') === 'true', y: window.scrollY }));
                    } catch (e) {}
                };
                if (!window.maritimeSaveBound) {
                    window.maritimeSaveBound = true;
                    window.addEventListener('pagehide', function () { if (window.maritimeSaveView) { window.maritimeSaveView(); } });
                }
            })();

            function openApplyBaselineModal() {
                var modal = document.getElementById('applyBaselineModal');
                if (modal) { modal.classList.remove('hidden'); }
            }
            function closeApplyBaselineModal() {
                var modal = document.getElementById('applyBaselineModal');
                if (modal) { modal.classList.add('hidden'); }
            }
        </script>

        @can('admin-access')
            <div id="applyBaselineModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
                <div class="flex min-h-screen items-center justify-center p-4 text-center sm:p-0">
                    <div class="fixed inset-0 bg-gray-900/50 transition-opacity" onclick="closeApplyBaselineModal()"></div>

                    <div class="relative transform overflow-hidden rounded-lg text-left shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-xl">
                        <form method="POST" action="{{ route('report.analysis.apply-baseline') }}">
                            @csrf
                            <input type="hidden" name="vessel_id" value="{{ $vesselId }}">
                            <input type="hidden" name="start_date" value="{{ $start }}">
                            <input type="hidden" name="end_date" value="{{ $end }}">

                            <div class="bg-gray-800 px-6 py-4 flex items-center justify-between border-b border-gray-700 text-white">
                                <div>
                                    <h3 class="text-base font-semibold" id="modal-title">Terapkan ke Baseline Management</h3>
                                    <p class="text-xs text-gray-300 mt-0.5">
                                        Kapal: <span class="font-semibold text-white">{{ $vesselId }} ({{ $vessels[$vesselId] ?? $vesselId }})</span> · Periode {{ $start }} s/d {{ $end }}
                                    </p>
                                </div>
                                <button type="button" onclick="closeApplyBaselineModal()" class="text-gray-400 hover:text-white rounded-md p-1 focus:outline-none">
                                    <span class="sr-only">Tutup</span>
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>

                            <div class="bg-white px-6 py-4">
                                <p class="text-xs text-gray-600 mb-3">
                                    Nilai <strong>Static Baseline</strong> di bawah dihitung dari hasil analisis At Sea laporan kapal. Anda dapat memeriksa atau menyesuaikan angka sebelum disimpan ke database:
                                </p>

                                <div class="overflow-hidden rounded-lg border border-gray-200">
                                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                                        <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-600">
                                            <tr>
                                                <th class="px-4 py-2.5 text-left">Parameter</th>
                                                <th class="px-4 py-2.5 text-center text-gray-500">Saat Ini</th>
                                                <th class="px-2 py-2.5 text-center"></th>
                                                <th class="px-4 py-2.5 text-center text-sky-700 bg-sky-50/50">Nilai Baru</th>
                                                <th class="px-4 py-2.5 text-right text-gray-500">Satuan</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100 bg-white">
                                            <tr>
                                                <td class="px-4 py-2.5 font-medium text-gray-900">ME (Main Engine)</td>
                                                <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->static_bl_me ?? '—' }}</td>
                                                <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                <td class="px-3 py-2.5 text-center bg-sky-50/50">
                                                    <input type="number" name="static_bl_me" value="{{ $recommendedBaseline['mePerHour'] ?? '' }}" min="0"
                                                           class="w-24 text-center font-bold text-sky-700 bg-white border border-sky-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-sky-500" required>
                                                </td>
                                                <td class="px-4 py-2.5 text-right text-xs text-gray-500">L/hours</td>
                                            </tr>
                                            <tr>
                                                <td class="px-4 py-2.5 font-medium text-gray-900">AE (Auxiliary Engine)</td>
                                                <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->static_bl_ae ?? '—' }}</td>
                                                <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                <td class="px-3 py-2.5 text-center bg-sky-50/50">
                                                    <input type="number" name="static_bl_ae" value="{{ $recommendedBaseline['aePerHour'] ?? '' }}" min="0"
                                                           class="w-24 text-center font-bold text-sky-700 bg-white border border-sky-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-sky-500" required>
                                                </td>
                                                <td class="px-4 py-2.5 text-right text-xs text-gray-500">L/hours</td>
                                            </tr>
                                            <tr>
                                                <td class="px-4 py-2.5 font-medium text-gray-900">BL L/Nm</td>
                                                <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->bl_l_nm ?? '—' }}</td>
                                                <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                <td class="px-3 py-2.5 text-center bg-sky-50/50">
                                                    <input type="number" name="bl_l_nm" value="{{ $recommendedBaseline['blNm'] ?? '' }}" min="0"
                                                           class="w-24 text-center font-bold text-sky-700 bg-white border border-sky-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-sky-500" required>
                                                </td>
                                                <td class="px-4 py-2.5 text-right text-xs text-gray-500">L/Nm</td>
                                            </tr>
                                            <tr>
                                                <td class="px-4 py-2.5 font-medium text-gray-900">Speed (Kecepatan)</td>
                                                <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->speed ?? '—' }}</td>
                                                <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                <td class="px-3 py-2.5 text-center bg-sky-50/50">
                                                    <input type="number" name="speed" value="{{ $recommendedBaseline['speed'] ?? '' }}" min="0"
                                                           class="w-24 text-center font-bold text-sky-700 bg-white border border-sky-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-sky-500" required>
                                                </td>
                                                <td class="px-4 py-2.5 text-right text-xs text-gray-500">Knot</td>
                                            </tr>
                                            <tr>
                                                <td class="px-4 py-2.5 font-medium text-gray-900">AE 1 Reefer (Max 1 AE)</td>
                                                <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->bl_ae_1_reffer ?? '—' }}</td>
                                                <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                <td class="px-3 py-2.5 text-center bg-sky-50/50">
                                                    <input type="number" name="bl_ae_1_reffer" value="{{ $recommendedBaseline['blAe1Reefer'] ?? '' }}" min="0" placeholder="—"
                                                           class="w-24 text-center font-bold text-sky-700 bg-white border border-sky-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-sky-500">
                                                </td>
                                                <td class="px-4 py-2.5 text-right text-xs text-gray-500">Reefer</td>
                                            </tr>
                                            <tr>
                                                <td class="px-4 py-2.5 font-medium text-gray-900">AE 2 Reefer (Parallel)</td>
                                                <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->ae_parallel_2 ?? '—' }}</td>
                                                <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                <td class="px-3 py-2.5 text-center bg-sky-50/50">
                                                    <input type="number" name="ae_parallel_2" value="{{ $recommendedBaseline['aeParallel2'] ?? '' }}" min="0" placeholder="—"
                                                           class="w-24 text-center font-bold text-sky-700 bg-white border border-sky-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-sky-500">
                                                </td>
                                                <td class="px-4 py-2.5 text-right text-xs text-gray-500">Reefer</td>
                                            </tr>
                                            <tr>
                                                <td class="px-4 py-2.5 font-medium text-gray-900">Tipe BBM ME</td>
                                                <td class="px-4 py-2.5 text-center text-gray-500">{{ $currentBaseline?->me_fuel_type ?? '-' }}</td>
                                                <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                <td class="px-3 py-2.5 text-center bg-sky-50/50">
                                                    <select name="me_fuel_type" class="w-24 text-center font-bold text-sky-700 bg-white border border-sky-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-sky-500">
                                                        <option value="MFO" {{ ($recommendedBaseline['meFuelType'] ?? 'MFO') === 'MFO' ? 'selected' : '' }}>MFO</option>
                                                        <option value="HSD" {{ ($recommendedBaseline['meFuelType'] ?? '') === 'HSD' ? 'selected' : '' }}>HSD</option>
                                                    </select>
                                                </td>
                                                <td class="px-4 py-2.5 text-right text-xs text-gray-500">-</td>
                                            </tr>
                                            <tr>
                                                <td class="px-4 py-2.5 font-medium text-gray-900">Tipe BBM AE</td>
                                                <td class="px-4 py-2.5 text-center text-gray-500">{{ $currentBaseline?->ae_fuel_type ?? '-' }}</td>
                                                <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                <td class="px-3 py-2.5 text-center bg-sky-50/50">
                                                    <select name="ae_fuel_type" class="w-24 text-center font-bold text-sky-700 bg-white border border-sky-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-sky-500">
                                                        <option value="HSD" {{ ($recommendedBaseline['aeFuelType'] ?? 'HSD') === 'HSD' ? 'selected' : '' }}>HSD</option>
                                                        <option value="MFO" {{ ($recommendedBaseline['aeFuelType'] ?? '') === 'MFO' ? 'selected' : '' }}>MFO</option>
                                                    </select>
                                                </td>
                                                <td class="px-4 py-2.5 text-right text-xs text-gray-500">-</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                @if($currentBaseline === null)
                                    <div class="mt-3 rounded-md bg-amber-50 p-2.5 text-xs text-amber-800 border border-amber-200">
                                        <strong>Catatan:</strong> Kapal ini belum terdaftar di Baseline Management. Data baru akan dibuatkan dengan pengaturan default (Density: {{ ($recommendedBaseline['meFuelType'] ?? 'MFO') === 'MFO' ? '991' : '850' }}, Multiplier: 2).
                                    </div>
                                @endif
                            </div>

                            <div class="bg-gray-50 px-6 py-3 flex items-center justify-end gap-3 rounded-b-lg border-t border-gray-200">
                                <button type="button" onclick="closeApplyBaselineModal()"
                                        class="rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-medium text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none">
                                    Batal
                                </button>
                                <button type="submit"
                                        class="inline-flex items-center gap-1.5 rounded-md bg-sky-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-sky-700 focus:outline-none">
                                    <i class="fas fa-check text-xs"></i>
                                    Konfirmasi &amp; Terapkan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endcan
    @endif
        </div>
    </div>
</div>

{{-- Modal Panduan Analisis Maritim --}}
<div id="analysisGuideModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="analysis-guide-title">
    <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity" onclick="closeGuideModal()"></div>
    <div class="relative z-10 flex w-full max-w-xl flex-col overflow-hidden rounded-lg shadow-2xl">
        <div class="flex items-center justify-between border-b border-gray-700 bg-gray-800 px-5 py-4 text-white">
            <h3 id="analysis-guide-title" class="text-sm font-semibold flex items-center gap-2"><i class="fas fa-book-open text-sky-400"></i>Panduan Maritime Report Analysis</h3>
            <button type="button" onclick="closeGuideModal()" class="text-gray-400 hover:text-white transition-colors p-1 rounded focus:outline-none" aria-label="Tutup panduan"><i class="fas fa-times"></i></button>
        </div>
        <div class="bg-white p-5 space-y-3 text-xs leading-relaxed text-gray-700">
            <p class="font-semibold text-gray-900">Semua metrik utama dihitung dari laporan harian At Sea (satu laporan dihitung satu hari).</p>
            <ul class="list-disc space-y-1.5 pl-5">
                <li><strong>Pelayaran:</strong> laporan At Sea berurutan pada rute yang sama. Nilai tengah hari, jarak, dan BBM diambil dari pelayaran yang lengkap.</li>
                <li><strong>BBM M/E per NM:</strong> BBM mesin utama (MFO + HSD) dibagi jarak tempuh (NM) dari laporan sah.</li>
                <li><strong>MFO per 24 jam layar:</strong> pemakaian MFO per 24 jam berlayar (dirinci untuk M/E, A/E, dan boiler).</li>
                <li><strong>HSD per hari:</strong> pemakaian HSD mesin bantu (A/E, boiler, dan genset) dibagi jumlah laporan harian.</li>
                <li><strong>Propeller Slip &amp; Perbandingan Se-Fleet:</strong> perbandingan <em>BBM M/E per NM</em> dilakukan antar kapal sekelas dalam satu fleet (satu tipe sister atau daya mesin ±25% dengan jenis BBM sama, ambang ≥ +15% </em>), sedangkan <em>Apparent Propeller Slip (%)</em> dibandingkan terhadap median fleet yang sama (ambang &gt; 15% dan ≥ +5 pt di atas median fleet</em>).</li>
                <li><strong>Kualitas data:</strong> laporan dengan isian tidak sah dikecualikan dari perhitungan rata-rata dan dapat ditinjau pada tab <em>Pemeriksaan data</em>.</li>
            </ul>
        </div>
    </div>
</div>

<script>
    function openGuideModal() {
        var modal = document.getElementById('analysisGuideModal');
        if (modal) { modal.classList.remove('hidden'); }
    }
    function closeGuideModal() {
        var modal = document.getElementById('analysisGuideModal');
        if (modal) { modal.classList.add('hidden'); }
    }
    if (!window.maritimeEscapeBound) {
        window.maritimeEscapeBound = true;
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeGuideModal();
                if (typeof closeApplyBaselineModal === 'function') { closeApplyBaselineModal(); }
            }
        });
    }
</script>
@include('report_analysis.partials.page_styles')
@include('report_analysis.partials.soft_nav')
@endsection
