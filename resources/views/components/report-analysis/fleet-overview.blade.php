@props([
    'fleet',
    'fleetCodes',
    'fleetFilter' => null,
    'period',
])

@php
    use App\Services\FuelRates;
    use App\Services\VesselPassages;
    use App\Support\MaritimeViewHelper as MVH;

    $fleetLabel = static fn (string $code): string => $code === 'tanpa' ? 'Tanpa fleet' : 'Fleet ' . $code;
    $groups = collect($fleet)->groupBy(static fn (array $row): string => $row['fleet'] ?? 'tanpa');
    $maxDays = max(1, (int) collect($fleet)->max('sea_days'));
@endphp

<div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50/70 px-4 py-3">
    <nav aria-label="Pilih fleet" class="flex flex-wrap items-center gap-1.5 text-xs">
        <span class="mr-1 font-semibold text-gray-600">Fleet:</span>
        @foreach(array_merge([null], $fleetCodes) as $code)
            <a href="{{ route('report.analysis', $period + array_filter(['fleet' => $code])) }}" @if($fleetFilter === $code) aria-current="page" @endif
               class="inline-flex min-h-[32px] items-center rounded-md border px-3 py-1 font-medium transition-colors {{ $fleetFilter === $code ? 'border-brand-600 bg-brand-600 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-brand-500 hover:text-brand-700' }}">{{ $code === null ? 'Semua' : $fleetLabel($code) }}</a>
        @endforeach
    </nav>
    <span id="fleet-title" class="text-xs font-medium text-gray-500">
        {{ $fleetFilter ? $fleetLabel($fleetFilter) : 'Semua kapal' }}@if($fleet !== []) · {{ count($fleet) }} kapal @endif
    </span>
</div>

@if($fleet === [])
    <div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-8 text-center text-sm text-gray-500">
        {{ $fleetFilter ? 'Fleet ini belum punya laporan At Sea pada tanggal yang dipilih.' : 'Belum ada laporan At Sea pada tanggal yang dipilih.' }}
    </div>
@else
    @php
        $summary = FuelRates::combine(array_column($fleet, 'rates'));
        $validPct = static fn (array $row): float => round(100 * $row['rates']['coverage']['valid'] / $row['rates']['coverage']['reports']);
        $isLowValid = static fn (array $row): bool => $row['rates']['coverage']['reports'] > 0 && $row['rates']['coverage']['valid'] < 0.8 * $row['rates']['coverage']['reports'];
        $metricShort = ['me_nm' => 'BBM M/E per NM', 'mfo_24h' => 'MFO per 24 jam', 'hsd_day' => 'HSD mesin bantu'];
        $metricChip = ['me_nm' => 'M/E per NM', 'mfo_24h' => 'MFO/24j', 'hsd_day' => 'HSD A/E'];
        $change = static function (array $row) use ($metricShort, $metricChip): ?array {
            $order = array_keys($metricShort);
            $signals = array_values(array_filter(
                $row['recent_signals'],
                static fn (array $signal): bool => in_array($signal['meaning']['kind'] ?? null, ['boros', 'hemat'], true)
            ));
            if ($signals === []) {
                return null;
            }
            usort($signals, static fn (array $a, array $b): int => [array_search($a['metric'], $order, true), $a['month']] <=> [array_search($b['metric'], $order, true), $b['month']]);
            $same = array_values(array_filter(
                $signals,
                static fn (array $signal): bool => $signal['metric'] === $signals[0]['metric'] && $signal['meaning']['kind'] === $signals[0]['meaning']['kind']
            ));
            $last = end($same);
            $pct = ($last['meaning']['pct'] > 0 ? '+' : '−') . round(abs($last['meaning']['pct'])) . '%';
            $when = count($same) > 1 ? 'sejak ' . MVH::monthName($same[0]['month']) : '(' . MVH::monthName($last['month']) . ')';

            return [
                'kind' => $last['meaning']['kind'],
                'pct' => $pct,
                'metric' => $last['metric'],
                'metric_short' => $metricChip[$last['metric']] ?? $metricShort[$last['metric']],
                'when' => $when,
                'text' => $metricShort[$last['metric']] . ' ' . round(abs($last['meaning']['pct'])) . '% lebih ' . $last['meaning']['kind'] . ' ' . $when,
            ];
        };
        $fleetDiag = static fn (array $row): ?array => $row['fleet_benchmark']['diagnosis'] ?? null;
        $vesselLink = static fn (array $row): string => route('report.analysis', ['vessel_id' => $row['id']] + $period + array_filter(['fleet' => $fleetFilter]));
        $issues = array_filter([
            'change' => [
                'attention' => 'changes',
                'label' => 'Anomali Konsumsi BBM',
                'desc' => 'Lebih boros dari pola normal kapal itu sendiri pada kecepatan atau jumlah reefer yang sama',
                'rows' => array_filter($fleet, static fn (array $row): bool => ($change($row)['kind'] ?? null) === 'boros'),
                'icon' => 'M7 17 17 7M8 7h9v9',
                'tone' => 'bg-amber-100 text-amber-800',
                'accent' => 'border-l-amber-500',
                'chip_tone' => 'border-amber-200 bg-amber-50/70 text-amber-950 hover:border-amber-400 hover:bg-amber-100/70',
                'chip_main' => static fn (array $row): string => $row['id'] . ' ' . $change($row)['pct'],
                'chip_sub' => static fn (array $row): string => $change($row)['metric_short'] . ' ' . $change($row)['when'],
                'title' => static fn (array $row): string => $row['name'] . ' · ' . $change($row)['text'],
            ],
            'fleet' => [
                'attention' => 'fleet-compare',
                'label' => 'Perbandingan Kapal Spesifikasi Serupa (BBM & Slip)',
                'desc' => 'BBM M/E per NM ≥ 15% atau Propeller Slip > 15% dan ≥ +5 pt di atas median kapal serupa (kW & DWT ±10%, lintas fleet)',
                'rows' => array_filter($fleet, static fn (array $row): bool => $fleetDiag($row) !== null),
                'icon' => 'M3 17l6-6 4 4 8-8M14 7h7v7',
                'tone' => 'bg-orange-100 text-orange-800',
                'accent' => 'border-l-orange-500',
                'chip_tone' => 'border-orange-200 bg-orange-50/70 text-orange-950 hover:border-orange-400 hover:bg-orange-100/70',
                'chip_main' => static fn (array $row): string => $row['id'],
                'chip_sub' => static fn (array $row): string => $fleetDiag($row)['chip_detail'],
                'title' => static fn (array $row): string => $row['name'] . ' · ' . $fleetDiag($row)['text'],
            ],
            'valid' => [
                'attention' => 'valid',
                'label' => 'Data Laporan < 80% Valid',
                'desc' => 'Kurang dari 80% laporan terpakai',
                'rows' => array_filter($fleet, $isLowValid),
                'icon' => 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zM4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3',
                'tone' => 'bg-rose-100 text-rose-800',
                'accent' => 'border-l-rose-500',
                'chip_tone' => 'border-rose-200 bg-rose-50/60 text-rose-950 hover:border-rose-400 hover:bg-rose-100/70',
                'chip_main' => static fn (array $row): string => $row['id'] . ' ' . $validPct($row) . '%',
                'chip_sub' => static fn (array $row): string => '',
                'title' => static fn (array $row): string => $row['name'] . ' · ' . $validPct($row) . '% laporan terpakai',
            ],
        ], static fn (array $issue): bool => $issue['rows'] !== []);
        $total = static fn (string $key): string => MVH::fmt(array_sum(array_map(static fn (array $row) => $row['rates']['total'][$key], $fleet)), 0);
        $validRatio = ($summary['reports'] > 0 ? round(100 * $summary['valid'] / $summary['reports']) : 0) . '%';
        $validSub = isset($issues['valid']) ? count($issues['valid']['rows']) . ' kapal < 80%' : '';
        $stats = $fleetFilter === null ? [
            ['label' => 'Kapal Aktif', 'key' => 'vessels', 'value' => count($fleet), 'unit' => 'kapal', 'sub' => '', 'accent' => 'border-l-slate-700 bg-slate-50/70', 'labelTone' => 'text-slate-600'],
            ['label' => 'Total Hari di Laut', 'key' => 'days', 'value' => MVH::fmt(array_sum(array_column($fleet, 'sea_days')), 0), 'unit' => 'hari', 'sub' => '', 'accent' => 'border-l-slate-500 bg-slate-50/50', 'labelTone' => 'text-slate-600'],
            ['label' => 'MFO di Laut', 'key' => 'mfo-total', 'value' => $total('mfo_l'), 'unit' => 'L', 'sub' => '', 'accent' => 'border-l-amber-500 bg-amber-50/40', 'labelTone' => 'text-amber-800'],
            ['label' => 'HSD di Laut', 'key' => 'hsd-total', 'value' => $total('hsd_l'), 'unit' => 'L', 'sub' => '', 'accent' => 'border-l-sky-600 bg-sky-50/40', 'labelTone' => 'text-sky-800'],
            ['label' => 'BBM M/E per NM', 'key' => 'me-nm', 'value' => MVH::fmt($summary['me_nm']), 'unit' => 'L', 'sub' => MVH::meSplit($summary), 'accent' => 'border-l-indigo-600 bg-white', 'labelTone' => 'text-indigo-800'],
            ['label' => 'MFO per 24 Jam Layar', 'key' => 'mfo-24h', 'value' => MVH::fmt($summary['mfo_24h'], 0), 'unit' => 'L', 'sub' => MVH::engineParts($summary['mfo_parts']), 'accent' => 'border-l-amber-500 bg-white', 'labelTone' => 'text-amber-800'],
            ['label' => 'HSD per Hari', 'key' => 'hsd-day', 'value' => MVH::fmt($summary['hsd_day'], 0), 'unit' => 'L', 'sub' => MVH::engineParts($summary['hsd_parts']), 'accent' => 'border-l-sky-600 bg-white', 'labelTone' => 'text-sky-800'],
            ['label' => 'Laporan Valid', 'key' => 'valid', 'value' => $validRatio, 'unit' => '', 'sub' => $validSub, 'accent' => 'border-l-emerald-600 bg-emerald-50/40', 'labelTone' => 'text-emerald-800'],
        ] : [
            ['label' => 'Kapal Aktif', 'key' => 'vessels', 'value' => count($fleet), 'unit' => 'kapal', 'sub' => '', 'accent' => 'border-l-slate-700 bg-slate-50/70', 'labelTone' => 'text-slate-600', 'span' => 'lg:col-span-2'],
            ['label' => 'Total Hari di Laut', 'key' => 'days', 'value' => MVH::fmt(array_sum(array_column($fleet, 'sea_days')), 0), 'unit' => 'hari', 'sub' => '', 'accent' => 'border-l-slate-500 bg-slate-50/50', 'labelTone' => 'text-slate-600', 'span' => 'lg:col-span-2'],
            ['label' => 'Laporan Valid', 'key' => 'valid', 'value' => $validRatio, 'unit' => '', 'sub' => $validSub, 'accent' => 'border-l-emerald-600 bg-emerald-50/40', 'labelTone' => 'text-emerald-800', 'span' => 'sm:col-span-2 lg:col-span-2'],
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
                        @if($stat['unit'])
                            <span class="text-xs font-semibold text-slate-500">{{ $stat['unit'] }}</span>
                        @endif
                    </dd>
                    @if($stat['sub'])
                        <dd class="mt-1 text-xs text-slate-500">{{ $stat['sub'] }}</dd>
                    @endif
                </div>
            @endforeach
        </dl>
    </section>

    @if($issues !== [])
        <section aria-labelledby="cek-title" class="space-y-2.5" data-attention>
            <h3 id="cek-title" class="flex items-center gap-1.5 text-sm font-semibold text-gray-900">
                <i class="fas fa-exclamation-triangle text-amber-500 text-xs" aria-hidden="true"></i>
                <span>Warning</span>
            </h3>
            <div class="grid grid-cols-1 gap-3 {{ count($issues) >= 3 ? 'md:grid-cols-2 xl:grid-cols-3' : 'md:grid-cols-2' }}">
                @foreach($issues as $key => $issue)
                    <div class="flex flex-col gap-3 rounded-lg border border-gray-200 border-l-4 {{ $issue['accent'] }} bg-white p-4" data-attention="{{ $issue['attention'] }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0 space-y-1">
                                <div class="flex items-center gap-2.5">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md {{ $issue['tone'] }}">
                                        <svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $issue['icon'] }}"/></svg>
                                    </span>
                                    <span class="text-xl font-bold text-gray-900 tabular-nums">{{ count($issue['rows']) }}</span>
                                    <span class="text-xs font-medium text-gray-500">kapal</span>
                                </div>
                                <p class="text-xs font-semibold text-gray-800">{{ $issue['label'] }}</p>
                                <p class="text-[11px] leading-snug text-gray-500">{{ $issue['desc'] }}</p>
                            </div>
                            <button type="button" data-issue-filter="{{ $key }}" aria-pressed="false"
                                    class="min-h-[30px] shrink-0 rounded-md border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50 transition-colors">
                                Filter
                            </button>
                        </div>
                        <ul class="flex flex-wrap gap-1.5" aria-label="{{ $issue['label'] }}">
                            @foreach($issue['rows'] as $row)
                                @php $sub = ($issue['chip_sub'])($row); @endphp
                                <li>
                                    <a href="{{ $vesselLink($row) }}" title="{{ ($issue['title'])($row) }}"
                                       class="inline-flex min-h-[26px] items-center gap-1 rounded-md border px-2 py-0.5 text-xs tabular-nums transition-colors {{ $issue['chip_tone'] }}">
                                        <span class="font-semibold">{{ ($issue['chip_main'])($row) }}</span>
                                        @if($sub !== '')
                                            <span class="font-normal opacity-80">· {{ $sub }}</span>
                                        @endif
                                    </a>
                                </li>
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
            <button type="button" data-issue-clear hidden class="min-h-[30px] rounded-md border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50">
                Reset Filter
            </button>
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
                                <x-report-analysis.info label="hari di laut" text="Jumlah laporan At Sea pada periode terpilih (satu laporan dihitung satu hari)." />
                            </div>
                        </th>
                        <th class="py-3 pr-3 text-right whitespace-nowrap">Pelayaran</th>
                        <th class="py-3 pr-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1 whitespace-nowrap">
                                <span>Kecepatan (knot)</span>
                                <x-report-analysis.info label="kecepatan" text="Nilai tengah (median) kecepatan dari laporan berlayar 20–25 jam." />
                            </div>
                        </th>
                        <th class="py-3 pr-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1 whitespace-nowrap">
                                <span>BBM M/E per NM (L)</span>
                                <x-report-analysis.info label="BBM M/E per NM" text="BBM mesin utama (MFO + HSD) dibagi jarak tempuh dari laporan sah." />
                            </div>
                        </th>
                        <th class="py-3 pr-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1 whitespace-nowrap">
                                <span>MFO per 24 jam layar (L)</span>
                                <x-report-analysis.info label="MFO per 24 jam layar" text="MFO yang terpakai per 24 jam berlayar, dirinci per mesin (M/E, A/E, boiler)." />
                            </div>
                        </th>
                        <th class="py-3 pr-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1 whitespace-nowrap">
                                <span>HSD per hari (L)</span>
                                <x-report-analysis.info label="HSD per hari" text="Rata-rata HSD mesin bantu (A/E, boiler, genset) per laporan harian." />
                            </div>
                        </th>
                        <th class="py-3 pl-3 pr-5 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1 whitespace-nowrap">
                                <span>Propeller Slip (%)</span>
                                <x-report-analysis.info label="Propeller Slip" text="Nilai tengah (median) apparent propeller slip (%) dari laporan At Sea sah (speed 1–25 knot). Selisih dibandingkan terhadap median kapal spesifikasi serupa (kW & DWT ±10%, lintas fleet)." />
                            </div>
                        </th>
                    </tr>
                </thead>
                @foreach([...VesselPassages::FLEETS, 'tanpa'] as $code)
                    @continue(!isset($groups[$code]))
                    <tbody>
                        <tr class="border-y border-gray-200 bg-slate-50/70">
                            <th colspan="9" scope="colgroup" class="px-5 py-2 text-left text-xs font-semibold text-slate-800"
                                data-group-label="{{ $fleetLabel($code) }}"
                                data-group-count="{{ count($groups[$code]) }}">
                                {{ $fleetLabel($code) }} · {{ count($groups[$code]) }} kapal
                            </th>
                        </tr>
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
                                $rowHsdOnly = MVH::isHsdOnly($row['rates']);
                            @endphp
                            <tr class="border-b border-gray-100 hover:bg-gray-50/80 transition-colors" data-issues="{{ implode(' ', $rowIssues) }}">
                                <th scope="row" class="py-2.5 pl-5 pr-3 font-normal">
                                    <a class="font-semibold text-brand-700 hover:text-brand-800 hover:underline" href="{{ $vesselLink($row) }}">{{ $row['name'] }}</a>
                                    <span class="block text-xs text-gray-500">
                                        {{ $row['id'] }}@unless($row['in_master']) · belum terdaftar @endunless
                                        @if($rowHsdOnly)· <span data-hsd-vessel class="font-medium text-amber-700">Kapal HSD</span>@endif
                                    </span>
                                </th>
                                <td class="py-2.5 pr-3">
                                    <div class="flex flex-wrap gap-1">
                                        @if($rowChange)
                                            <span data-change="{{ $rowChange['kind'] }}" title="Pembandingnya hari lain kapal ini pada kecepatan/reefer yang sama."
                                                  class="rounded-md {{ $rowChange['kind'] === 'boros' ? 'bg-amber-100 text-amber-800' : 'bg-teal-100 text-teal-800' }} px-2 py-0.5 text-xs font-medium">
                                                {{ $rowChange['text'] }}
                                            </span>
                                        @endif
                                        @if($rowFleetDiag)
                                            <span data-fleet-diag="{{ $rowFleetDiag['kind'] }}" title="{{ $rowFleetDiag['text'] }}"
                                                  class="rounded-md bg-orange-100 px-2 py-0.5 text-xs font-medium text-orange-800">
                                                {{ $rowFleetDiag['badge'] }}
                                            </span>
                                        @endif
                                        @if($isLowValid($row))
                                            <span title="Kurang dari 80% laporan memiliki BBM dan jarak sah." class="rounded-md bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700">
                                                Hanya {{ $validPct($row) }}% laporan terpakai
                                            </span>
                                        @endif
                                        @if(!$rowChange && !$rowFleetDiag && !$isLowValid($row))
                                            <span class="text-xs text-gray-400">—</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-2.5 pr-3">
                                    <div class="flex items-center gap-2.5">
                                        <span aria-hidden="true" class="relative h-1.5 w-20 shrink-0 rounded-full bg-slate-100">
                                            <span class="absolute inset-y-0 left-0 rounded-full" style="width: {{ round(100 * $row['sea_days'] / $maxDays) }}%; background: #0284c7"></span>
                                        </span>
                                        <span class="w-9 text-right font-semibold tabular-nums">{{ MVH::fmt($row['sea_days'], 0) }}</span>
                                    </div>
                                </td>
                                <td class="py-2.5 pr-3 text-right tabular-nums">{{ MVH::fmt($row['passages'], 0) }}</td>
                                <td class="py-2.5 pr-3 text-right tabular-nums">{{ $row['speed'] === null ? '—' : MVH::fmt($row['speed']) }}</td>
                                <td class="py-2.5 pr-3 text-right tabular-nums">
                                    {{ MVH::meNm($row['rates']) }}
                                    @if(MVH::meSplit($row['rates']['per_nm'], $rowHsdOnly) !== '')
                                        <span class="block whitespace-nowrap text-xs text-gray-500" data-me-split>{{ MVH::meSplit($row['rates']['per_nm'], $rowHsdOnly) }}</span>
                                    @endif
                                </td>
                                <td class="py-2.5 pr-3 text-right tabular-nums">
                                    @if($rowHsdOnly)
                                        {{ MVH::noMfoCell() }}
                                    @else
                                        {{ MVH::rateNum($row['rates']['per_24h']['mfo'], 'mfo-24h') }}
                                        @if(MVH::engineParts($row['rates']['per_24h']['parts']) !== '')
                                            <span class="block whitespace-nowrap text-xs text-gray-500" data-mfo-split>{{ MVH::engineParts($row['rates']['per_24h']['parts']) }}</span>
                                        @endif
                                    @endif
                                </td>
                                <td class="py-2.5 pr-3 text-right tabular-nums">
                                    {{ MVH::rateNum($row['rates']['per_day']['hsd'], 'hsd-day') }}
                                    @if(MVH::engineParts($row['rates']['per_day']['parts']) !== '')
                                        <span class="block whitespace-nowrap text-xs text-gray-500" data-hsd-split>{{ MVH::engineParts($row['rates']['per_day']['parts']) }}</span>
                                    @endif
                                </td>
                                <td class="py-2.5 pl-3 pr-5 text-right tabular-nums">
                                    @if(($row['prop_slip']['median'] ?? null) !== null)
                                        <span class="font-semibold {{ !empty($fb['slip_high']) ? 'text-orange-700' : '' }}" data-rate="prop-slip">{{ MVH::fmt($row['prop_slip']['median'], 1) }}%</span>
                                        @if(($fb['fleet_slip_median'] ?? null) !== null && ($fb['slip_diff_pt'] ?? null) !== null)
                                            <span class="block whitespace-nowrap text-xs {{ !empty($fb['slip_high']) ? 'font-medium text-orange-700' : 'text-gray-500' }}" data-slip-fleet title="Median {{ $fb['slip_peer_count'] ?? 0 }} kapal spesifikasi serupa (kW &amp; DWT ±10%, lintas fleet)">Serupa {{ MVH::fmt($fb['fleet_slip_median'], 1) }}% ({{ ($fb['slip_diff_pt'] >= 0 ? '+' : '−') . MVH::fmt(abs($fb['slip_diff_pt']), 1) }} pt)</span>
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
@endif
