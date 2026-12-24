@props([
    'evidence',
    'start',
    'end',
])

@php
    use App\Services\ChartScale;
    use App\Services\VesselEvidence;
    use App\Support\MaritimeViewHelper as MVH;

    $reefer = $evidence['reefer'];
    $aeReefer = $evidence['ae_reefer'];
    $reeferProven = $reefer !== null && $reefer['p'] !== null && $reefer['p'] < 0.05 && $reefer['slope'] > 0;
    $colors = MVH::fuelColors();
@endphp

@if($reefer !== null || $aeReefer !== null)
    @php
        $reeferValues = $reefer === null ? [] : array_unique(array_column($reefer['points'], 'x'));
        $runningName = static fn (?int $running): string => match (true) {
            $running === null => 'A/E tidak tertulis',
            $running >= 2 => $running . ' A/E paralel',
            default => $running . ' A/E',
        };
    @endphp
    <section aria-labelledby="reefer-title" class="rounded-lg border border-gray-200 bg-white" data-reefer>
        <div class="flex items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
            <h2 id="reefer-title" class="text-sm font-semibold text-gray-900">A/E dan Reefer</h2>
            <details class="relative print:hidden" data-calc="reefer">
                <summary class="{{ MVH::INFO_BTN_SUMMARY_CLASS }}" title="Metodologi analisis A/E dan Reefer">
                    {{ MVH::infoIcon() }}<span class="sr-only">Metodologi analisis A/E dan Reefer</span>
                </summary>
                <ul class="{{ MVH::POPOVER_PANEL_CLASS }} list-disc space-y-2 pl-6">
                    @if($reefer)<li><strong>Grafik sebar (scatter):</strong> Menggunakan data HSD A/E dari laporan berlayar 20–25 jam. Setiap titik mewakili satu laporan harian; garis horizontal gelap menunjukkan rata-rata tiap kelompok 5 reefer (0, 1–5, 6–10, dst.).</li>@endif
                    @if($aeReefer)<li><strong>Perbandingan 1 A/E vs 2 A/E:</strong> Membandingkan rata-rata konsumsi HSD A/E harian pada laporan 20–25 jam, termasuk operasi paralel (≥ {{ VesselEvidence::FULL_PARALLEL_HOURS }} jam) terhadap operasi 1 A/E pada beban reefer yang setara.</li>@endif
                </ul>
            </details>
        </div>

        <div class="p-5">
            <div data-reefer-grid class="grid gap-8 lg:grid-cols-[19rem_minmax(0,1fr)]">
                <div class="space-y-3">
                    @if($reeferProven)
                        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-3.5">
                            <p class="flex flex-wrap items-baseline gap-x-2">
                                <span class="text-3xl font-bold tracking-tight tabular-nums text-gray-900" data-reefer-slope>+{{ MVH::fmt($reefer['slope'], 0) }} L</span>
                                <span class="text-xs text-gray-700">HSD A/E per hari untuk setiap reefer tambahan</span>
                            </p>
                        </div>
                    @endif
                    @if($reefer)
                        <p class="text-sm text-gray-700">HSD A/E rata-rata <strong class="font-semibold text-gray-900">{{ MVH::fmt($reefer['mean'], 0) }} L</strong> per hari, dari {{ $reefer['days'] }} laporan berlayar 20–25 jam.</p>
                    @endif
                    @if($aeReefer)
                        @php
                            [$single, $double] = [$aeReefer['single'], $aeReefer['double']];
                            $doubleText = match (true) {
                                $double['max'] === null => '',
                                $double['max'] === 0 => ' Dengan 2 A/E paralel, kapal tidak pernah membawa reefer.',
                                default => ' Dengan 2 A/E paralel, paling banyak <strong class="font-semibold">' . $double['max'] . ' reefer</strong> (' . e(MVH::day($double['max_date'])) . ').',
                            };
                        @endphp
                        <p class="text-sm text-gray-900" data-ae-answer>
                            @if(!$single['max'] && !$double['max'])
                                Kapal tidak membawa reefer pada periode ini.
                            @elseif($single['max'] === null)
                                Di semua laporan, kedua A/E menyala paralel.{!! $doubleText !!}
                            @elseif($single['max'] === 0)
                                Dengan 1 A/E, kapal tidak pernah membawa reefer.{!! $doubleText !!}
                            @else
                                Dengan 1 A/E, kapal paling banyak membawa <strong class="font-semibold">{{ $single['max'] }} reefer</strong> ({{ MVH::day($single['max_date']) }}).{!! $doubleText !!}
                            @endif
                        </p>
                        @if($aeReefer['typos'] !== [])
                            <p class="text-xs text-gray-500" data-ae-typo>
                                Jumlah reefer yang janggal tidak dipakai: {{ implode(', ', array_map(static fn (array $typo): string => $typo['reefers'] . ' reefer (' . MVH::day($typo['date']) . ')', $aeReefer['typos'])) }}. Angka ini jauh di atas semua laporan lain kapal ini.
                            </p>
                        @endif
                    @endif
                    @if($reefer)
                        <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3">
                            <p class="text-xs font-semibold text-gray-600">A/E yang jalan (semua laporan)</p>
                            <ul class="mt-1.5 space-y-0.5 text-xs text-gray-800">
                                @foreach($reefer['ae'] as $engines)
                                    <li data-ae-running="{{ $engines['running'] ?? 'none' }}">
                                        {{ $runningName($engines['running']) }}: {{ $engines['reports'] }} laporan{{ $engines['parallel_hours'] !== null ? ', rata-rata ' . MVH::fmt($engines['parallel_hours']) . ' jam paralel' : '' }}
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>

                @if($reefer === null)
                    <p class="self-center text-sm text-gray-500">Grafik HSD A/E per reefer tidak ditampilkan karena A/E kapal ini tidak memakai HSD pada periode ini.</p>
                @elseif(count($reeferValues) >= 2)
                    @php
                        $reeferX = ChartScale::ticks(0, max(5, max($reeferValues)), 8);
                        $reeferY = ChartScale::ticks(min(array_column($reefer['points'], 'y')), max(array_column($reefer['points'], 'y')));
                        $rx = static fn (float $value): float => round(($value + 0.6) / ($reeferX['hi'] + 1.2) * 100, 2);
                        $ry = static fn (float $value): float => round(100 - ChartScale::share($value, $reeferY['lo'], $reeferY['hi']), 2);
                        $hsdColor = $colors['hsd'];
                    @endphp
                    <figure class="min-w-0 overflow-hidden" data-reefer-chart aria-label="Sebaran HSD A/E per hari menurut jumlah reefer, satu titik per laporan">
                        <figcaption class="text-sm font-semibold text-gray-900">HSD A/E per hari menurut jumlah reefer, laporan berlayar 20–25 jam (L)</figcaption>
                        <ul aria-label="Keterangan grafik reefer" class="mt-2 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-600">
                            @foreach($reefer['ae'] as $engines)
                                <li class="inline-flex items-center gap-1.5">
                                    <span aria-hidden="true" class="h-2 w-2 rounded-full" style="{{ $engines['running'] === null ? 'border: 1.5px solid #9ca3af' : ($engines['running'] >= 2 ? 'background: ' . $hsdColor : 'border: 1.5px solid ' . $hsdColor) }}"></span>
                                    {{ $runningName($engines['running']) }}
                                </li>
                            @endforeach
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-[3px] w-4 rounded bg-gray-900"></span>Rata-rata tiap kelompok 5 reefer</li>
                        </ul>
                        <p aria-hidden="true" data-axis="reefer-y" class="mt-2 text-[11px] font-medium text-gray-500">HSD A/E (L per hari)</p>
                        <div class="maritime-reefer-wrap" style="height: 300px">
                            <div class="maritime-reefer-plot">
                                @foreach($reeferY['ticks'] as $tick)
                                    <span aria-hidden="true" class="absolute inset-x-0 h-px {{ $tick == 0 ? 'bg-gray-300' : 'bg-gray-100' }}" style="top: {{ $ry($tick) }}%"></span>
                                    <span aria-hidden="true" data-reefer-ytick="{{ $tick }}" class="absolute right-[calc(100%+8px)] -translate-y-1/2 text-[11px] tabular-nums text-gray-500" style="top: {{ $ry($tick) }}%">{{ MVH::fmt($tick, 0) }}</span>
                                @endforeach
                                @foreach($reefer['points'] as $i => $point)
                                    @php
                                        $jitter = ((($i * 7919) % 9) - 4) * 0.05;
                                        $px = max(0.5, min(99.5, $rx($point['x'] + $jitter)));
                                        $reeferPointTip = MVH::day($point['date'])
                                            . "\nMuatan reefer: " . $point['x'] . ' unit · HSD A/E: ' . MVH::fmt($point['y'], 0) . ' L/hari'
                                            . ($point['ae'] !== null ? "\nOperasi A/E: " . $runningName($point['ae']) . ($point['ae'] >= 2 && $point['parallel'] !== null ? ' (' . MVH::fmt($point['parallel']) . ' jam)' : '') : '');
                                    @endphp
                                    <span data-reefer-point aria-hidden="true"
                                          title="{{ $reeferPointTip }}"
                                          class="absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full"
                                          style="left: {{ $px }}%; top: {{ $ry($point['y']) }}%; {{ $point['ae'] === null ? 'border: 1.5px solid #9ca3af; background: #fff' : ($point['ae'] >= 2 ? 'background: ' . $hsdColor . '; opacity: .75' : 'border: 1.5px solid ' . $hsdColor . '; background: #fff') }}"></span>
                                @endforeach
                                @foreach($reefer['bins'] as $bin)
                                    @php
                                        $binLeft = max(0, min(98, $rx($bin['from'] - 0.45)));
                                        $binRight = max($binLeft + 1, min(100, $rx(min($bin['to'], $reeferX['hi']) + 0.45)));
                                        $binWidth = round($binRight - $binLeft, 2);
                                        $binMid = round(($binLeft + $binRight) / 2, 2);
                                    @endphp
                                    <span data-reefer-bin="{{ $bin['label'] }}" data-mean="{{ round($bin['mean']) }}"
                                          title="Kelompok {{ $bin['label'] }} reefer&#10;Rata-rata HSD A/E: {{ MVH::fmt($bin['mean'], 0) }} L/hari ({{ $bin['days'] }} laporan)"
                                          class="absolute h-[3px] -translate-y-1/2 rounded bg-gray-900"
                                          style="left: {{ $binLeft }}%; width: {{ $binWidth }}%; top: {{ $ry($bin['mean']) }}%"></span>
                                    <span aria-hidden="true" class="absolute {{ $binMid > 90 ? '-translate-x-full' : ($binMid < 10 ? 'translate-x-0' : '-translate-x-1/2') }} -translate-y-[calc(100%+5px)] whitespace-nowrap rounded bg-white/90 px-1 text-[11px] font-semibold tabular-nums text-gray-900"
                                          style="left: {{ $binMid }}%; top: {{ $ry($bin['mean']) }}%">{{ MVH::fmt($bin['mean'], 0) }}</span>
                                @endforeach
                                @foreach($reeferX['ticks'] as $tick)
                                    <span aria-hidden="true" class="absolute top-[calc(100%+8px)] -translate-x-1/2 text-[11px] tabular-nums text-gray-500" style="left: {{ $rx($tick) }}%">{{ MVH::fmt($tick, 0) }}</span>
                                @endforeach
                                <span aria-hidden="true" data-axis="reefer-x" class="absolute left-1/2 top-[calc(100%+28px)] -translate-x-1/2 whitespace-nowrap text-[11px] text-gray-500">Jumlah reefer per laporan</span>
                            </div>
                        </div>
                        <table class="sr-only">
                            <caption>Rata-rata HSD A/E per hari tiap kelompok jumlah reefer</caption>
                            <thead><tr><th>Reefer</th><th>HSD A/E per hari (L)</th><th>Laporan</th></tr></thead>
                            <tbody>
                                @foreach($reefer['bins'] as $bin)
                                    <tr><td>{{ $bin['label'] }}</td><td>{{ MVH::fmt($bin['mean'], 0) }}</td><td>{{ $bin['days'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </figure>
                @else
                    <p class="self-center text-sm text-gray-500">
                        {{ reset($reeferValues) === 0 ? 'Pengaruh reefer belum bisa dilihat karena kapal tidak membawa reefer pada periode ini.' : 'Pengaruh reefer belum bisa dilihat karena jumlah reefer sama di semua laporan (' . reset($reeferValues) . ').' }}
                    </p>
                @endif
            </div>

            @if($aeReefer && count(array_unique(array_column($aeReefer['points'], 'x'))) >= 2)
                @php
                    $laneX = ChartScale::ticks(0, max(array_column($aeReefer['points'], 'x')), 8);
                    $lx = static fn (float $value): float => round(ChartScale::share($value, 0, $laneX['hi']), 2);
                    $single = $aeReefer['single'];
                    $doubles = array_filter($aeReefer['points'], static fn (array $point): bool => $point['ae'] >= 2);
                    $doubleHours = array_values(array_filter(array_column($doubles, 'parallel'), static fn ($value): bool => $value !== null));
                    $laneUnit = $lx(1) - $lx(0);
                    $laneStacks = [];
                    foreach ($aeReefer['points'] as $point) {
                        $laneStacks[$point['ae'] >= 2 ? 2 : 1][$point['x']][] = $point;
                    }
                    $lanes = [
                        1 => ['name' => '1 A/E', 'note' => $single['reports'] . ' laporan'],
                        2 => ['name' => '2 A/E paralel', 'note' => count($doubles) . ' laporan' . ($doubleHours !== [] ? ' · rata-rata ' . MVH::fmt(array_sum($doubleHours) / count($doubleHours)) . ' jam paralel' : '')],
                    ];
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
                                        <div class="col-start-1 row-start-1 flex flex-wrap content-center gap-px {{ $x === 0 ? 'justify-end' : 'justify-center' }}"
                                             style="{{ $x === 0
                                                 ? 'width: calc(2.75rem + 4px); margin-left: -2.75rem'
                                                 : 'width: min(' . round(0.9 * $laneUnit, 2) . '%, 7.5rem); margin-left: calc(' . $lx($x) . '% - min(' . round(0.45 * $laneUnit, 2) . '%, 3.75rem))' }}">
                                            @foreach($stack as $point)
                                                @php $isMax = $point['x'] === $laneMax['max'] && $point['date'] === $laneMax['max_date']; @endphp
                                                <span data-ae-dot="{{ $lane }}" data-x="{{ $point['x'] }}"
                                                      title="{{ MVH::day($point['date']) }}&#10;Muatan: {{ $point['x'] }} reefer · {{ $runningName($point['ae']) }}{{ $point['ae'] >= 2 && $point['parallel'] !== null ? ' (' . MVH::fmt($point['parallel']) . ' jam)' : '' }}"
                                                      class="h-2 w-2 shrink-0 rounded-full"
                                                      style="{{ $lane === 2 ? 'background: ' . $colors['hsd'] . '; opacity: .7' : 'border: 1.5px solid ' . $colors['hsd'] . '; background: #fff' }}{{ $isMax ? '; outline: 2px solid #0f172a; outline-offset: 2px; opacity: 1' : '' }}"></span>
                                            @endforeach
                                        </div>
                                    @endforeach
                                </div>
                                @if($laneMax['max'] > 0)
                                    @php
                                        $maxPct = $lx($laneMax['max']);
                                        $maxAlign = $maxPct <= 25 ? '' : ($maxPct >= 62 ? '-translate-x-full' : '-translate-x-1/2');
                                    @endphp
                                    <span {{ $lane === 1 ? 'data-ae-max' : 'data-ae-max2' }}
                                          class="absolute {{ $lane === 1 ? '-top-5' : 'top-[calc(100%+5px)]' }} max-w-full truncate whitespace-nowrap text-xs font-semibold text-gray-900 {{ $maxAlign }}"
                                          style="left: calc(3rem + (100% - 6rem) * {{ $maxPct / 100 }})">Paling banyak {{ $lane === 1 ? 'tanpa paralel' : 'saat paralel' }}: {{ $laneMax['max'] }} reefer ({{ MVH::day($laneMax['max_date']) }})</span>
                                @endif
                            </div>
                        @endforeach
                        <div class="hidden sm:block"></div>
                        <div class="px-12 sm:px-16">
                            <div class="relative h-9">
                                @foreach(array_filter($laneX['ticks'], static fn ($tick): bool => fmod((float) $tick, 1) == 0) as $tick)
                                    <span aria-hidden="true" class="absolute top-1 -translate-x-1/2 text-[11px] tabular-nums text-gray-500" style="left: {{ $lx($tick) }}%">{{ MVH::fmt($tick, 0) }}</span>
                                @endforeach
                                <span aria-hidden="true" data-axis="lanes-x" class="absolute left-1/2 top-5 -translate-x-1/2 whitespace-nowrap text-[11px] text-gray-500">Jumlah reefer per laporan</span>
                            </div>
                        </div>
                    </div>
                    <table class="sr-only">
                        <caption>A/E yang jalan per kelompok jumlah reefer</caption>
                        <thead><tr><th>Reefer</th><th>Laporan</th><th>1 A/E</th><th>2 A/E</th><th>Rata-rata jam paralel</th></tr></thead>
                        <tbody>
                            @foreach($aeReefer['groups'] as $group)
                                <tr><td>{{ $group['label'] }}</td><td>{{ $group['reports'] }}</td><td>{{ $group['single'] }}</td><td>{{ $group['double'] }}</td><td>{{ $group['parallel_hours'] === null ? '—' : MVH::fmt($group['parallel_hours']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </figure>
            @endif

            @if($evidence['ae_p95'] && max($evidence['ae_p95']['single']['max'] ?? 0, $evidence['ae_p95']['double']['max'] ?? 0) > 0)
                @php
                    $p95Cards = [
                        1 => ['name' => '1 A/E', 'info' => $evidence['ae_p95']['single']],
                        2 => ['name' => '2 A/E paralel', 'info' => $evidence['ae_p95']['double']],
                    ];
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
                                    <p class="mt-1">
                                        <span class="text-2xl font-bold tracking-tight tabular-nums text-gray-900" data-ae-p95-value>{{ $card['info']['p95'] }}</span>
                                        <span class="text-xs font-medium text-gray-600">reefer</span>
                                    </p>
                                    <p class="mt-0.5 text-xs text-gray-500">Dari {{ $card['info']['reports'] }} laporan, 95% membawa {{ $card['info']['p95'] }} reefer atau kurang. Muatan terbanyak {{ $card['info']['max'] }} reefer.</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if($aeReefer && ($aeReefer['fuel']['hsd_share'] ?? 1) < 0.9)
                <p class="mt-6 border-t border-gray-100 pt-5 text-sm text-gray-600" data-ae-mfo>
                    Perbandingan 1 A/E dan 2 A/E tidak ditampilkan. A/E kapal ini juga memakai MFO ({{ MVH::fmt(100 * (1 - $aeReefer['fuel']['hsd_share']), 0) }}% dari BBM A/E di laporan berlayar 20–25 jam), jadi HSD saja tidak mewakili pemakaian A/E.
                </p>
            @elseif($aeReefer && $aeReefer['fuel'][1]['reports'] + $aeReefer['fuel'][2]['reports'] > 0)
                @php
                    $aeFuel = $aeReefer['fuel'];
                    $bars = array_filter([1 => $aeFuel[1], 2 => $aeFuel[2]], static fn (array $bar): bool => $bar['reports'] > 0);
                    $barScale = ChartScale::ticks(0, max(array_column($bars, 'mean')));
                    $bx = static fn (float $value): float => round(ChartScale::share($value, 0, $barScale['hi']), 2);
                    $extra = $aeFuel['extra'];
                @endphp
                <figure class="mt-6 border-t border-gray-100 pt-5 overflow-hidden" data-ae-fuel aria-label="HSD A/E per hari, 1 A/E dibanding 2 A/E paralel">
                    <figcaption class="text-sm font-semibold text-gray-900">HSD A/E per hari (laporan 20–25 jam): 1 A/E dibanding 2 A/E paralel</figcaption>
                    <p class="text-xs text-gray-500">Rata-rata harian dari laporan berlayar 20–25 jam, {{ MVH::day($start) }} – {{ MVH::day($end) }}.</p>
                    <div class="mt-4 max-w-4xl space-y-3">
                        @foreach($bars as $engines => $bar)
                            <div class="grid grid-cols-1 items-center gap-y-1.5 sm:grid-cols-[9.5rem_minmax(0,1fr)_13rem] sm:gap-x-4"
                                 data-ae-bar="{{ $engines }}" data-mean="{{ round($bar['mean']) }}" data-reports="{{ $bar['reports'] }}">
                                <span class="leading-tight">
                                    <span class="block text-sm font-semibold text-gray-900">{{ $engines === 1 ? '1 A/E' : '2 A/E paralel' }}</span>
                                    <span class="block text-xs text-gray-500">{{ $bar['reports'] }} laporan{{ $bar['parallel_hours'] !== null ? ' · paralel rata-rata ' . MVH::fmt($bar['parallel_hours']) . ' jam' : '' }}</span>
                                </span>
                                <span class="relative block h-7 overflow-hidden rounded-md bg-gray-100">
                                    <span aria-hidden="true" class="absolute inset-y-0 left-0 rounded-md" style="width: {{ $bx($bar['mean']) }}%; background: {{ $colors['hsd'] }}; opacity: {{ $engines === 1 ? '.55' : '1' }}"></span>
                                </span>
                                <span class="leading-tight">
                                    <span class="block text-sm"><strong class="font-semibold tabular-nums text-gray-900">{{ MVH::fmt($bar['mean'], 0) }} L</strong> per hari</span>
                                    <span class="block text-xs text-gray-500" data-ae-per-reefer="{{ $engines }}">{{ $bar['per_reefer'] === null ? 'tidak membawa reefer' : MVH::fmt($bar['per_reefer'], 0) . ' L per reefer (HSD A/E ÷ rata-rata ' . MVH::fmt($bar['reefers'], 1) . ' reefer)' }}</span>
                                </span>
                            </div>
                        @endforeach
                        <div class="hidden sm:grid sm:grid-cols-[9.5rem_minmax(0,1fr)_13rem] sm:gap-x-4" aria-hidden="true">
                            <span></span>
                            <span class="relative block h-9 pr-3">
                                @foreach($barScale['ticks'] as $tick)
                                    <span class="absolute top-0 -translate-x-1/2 text-[11px] tabular-nums text-gray-500" style="left: {{ $bx($tick) }}%">{{ MVH::fmt($tick, 0) }}</span>
                                @endforeach
                                <span data-axis="aefuel-x" class="absolute left-1/2 top-5 -translate-x-1/2 whitespace-nowrap text-[11px] text-gray-500">HSD A/E per hari (L)</span>
                            </span>
                            <span></span>
                        </div>
                    </div>

                    @if($extra && $extra['long'] > 0)
                        @php
                            $verdict = $extra['reports'] === 0 ? 'tanpa-pembanding' : ($extra['pct'] >= 10 ? 'lebih' : ($extra['pct'] <= -10 ? 'kurang' : 'sama'));
                            $hours = VesselEvidence::FULL_PARALLEL_HOURS;
                            $reeferText = $extra['reports'] === 0 ? null : ($extra['reefers_max'] === 0
                                ? 'tidak membawa reefer'
                                : 'membawa ' . ($extra['reefers_min'] === $extra['reefers_max'] ? $extra['reefers_max'] : $extra['reefers_min'] . '–' . $extra['reefers_max']) . ' reefer');
                            $title = [
                                'tanpa-pembanding' => null,
                                'lebih' => '2 A/E menghabiskan ' . MVH::fmt($extra['per_day'], 0) . ' L HSD lebih banyak per hari',
                                'kurang' => '2 A/E menghabiskan HSD lebih sedikit per hari',
                                'sama' => '2 A/E menghabiskan HSD hampir sama dengan 1 A/E',
                            ][$verdict];
                        @endphp
                        <div class="mt-3 max-w-4xl space-y-1 rounded-lg border px-4 py-3 text-xs {{ $verdict === 'lebih' ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-gray-200 bg-gray-50 text-gray-800' }}" data-ae-extra="{{ $verdict }}">
                            @if($verdict === 'tanpa-pembanding')
                                <p>Ada {{ $extra['long'] }} hari ketika 2 A/E beroperasi sepanjang hari, namun belum cukup hari pembanding 1 A/E dengan beban reefer yang relatif sama.</p>
                            @else
                                <p class="text-sm font-semibold">{{ $title }}</p>
                                <p>{{ $extra['date'] !== null ? 'Pada ' . MVH::day($extra['date']) . ', kapal menggunakan 2 A/E secara bersamaan selama ' . MVH::fmt($extra['parallel_hours'], fmod((float) $extra['parallel_hours'], 1) == 0 ? 0 : 1) . ' jam' : 'Dalam ' . $extra['reports'] . ' hari, kapal menggunakan 2 A/E secara bersamaan selama minimal ' . $hours . ' jam' }} saat {{ $reeferText }}. Sebagai perbandingan, {{ $extra['limit'] > 0 ? 'kapal pernah membawa ' . $extra['limit'] . ' reefer hanya dengan 1 A/E' : 'kapal juga pernah berlayar tanpa reefer hanya dengan 1 A/E' }}.</p>
                                <ul class="list-disc pl-5">
                                    <li>2 A/E: {{ MVH::fmt($extra['fuel'], 0) }} L HSD per hari</li>
                                    <li>1 A/E, jumlah reefer relatif sama: {{ MVH::fmt($extra['base'], 0) }} L HSD per hari</li>
                                    <li>Selisih: {{ MVH::fmt(abs($extra['per_day']), 0) }} L {{ $extra['per_day'] >= 0 ? 'lebih banyak' : 'lebih sedikit' }} per hari saat 2 A/E digunakan{{ $extra['reports'] > 1 ? ', total ±' . MVH::fmt(abs($extra['total']), 0) . ' L dalam ' . $extra['reports'] . ' hari' : '' }}.</li>
                                </ul>
                            @endif
                        </div>
                    @endif
                </figure>
            @endif
        </div>
    </section>
@endif
