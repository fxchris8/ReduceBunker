@props([
    'vessel',
    'evidence',
    'start',
    'end',
    'simNormal' => null,
])

@php
    use App\Services\ChartScale;
    use App\Services\VesselEvidence;
    use App\Support\MaritimeViewHelper as MVH;

    $speedShare = $evidence['speed_share'];
    $propSlip = $evidence['prop_slip'] ?? null;
    $carbonMonth = static fn (string $month) => \Carbon\Carbon::parse($month . '-01')->locale('id');
    $emptyMonths = MVH::emptyMonths($start, $end, $vessel['months']);
@endphp

{{-- Kecepatan Berlayar --}}
@if($speedShare !== [])
    @php
        $topShare = max(array_column($speedShare, 'share'));
        $topBins = array_values(array_filter($speedShare, static fn (array $bin): bool => abs($bin['share'] - $topShare) < 1e-9));
        $shareText = static fn (float $share): string => $share > 0 && $share < 0.5 ? '<1%' : MVH::fmt($share, 0) . '%';
        $knotRange = static fn (array $bin): string => $bin['low'] === null
            ? '< ' . MVH::fmt($bin['high'], 2)
            : ($bin['high'] === null ? '≥ ' . MVH::fmt($bin['low'], 2) : MVH::fmt($bin['low'], 2) . '–' . MVH::fmt($bin['high'] - 0.01, 2));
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
            <details class="relative print:hidden" data-calc="speed-share">
                <summary class="{{ MVH::INFO_BTN_SUMMARY_CLASS }}" title="Info kecepatan berlayar">
                    {{ MVH::infoIcon() }}<span class="sr-only">Info kecepatan berlayar</span>
                </summary>
                <div class="{{ MVH::POPOVER_PANEL_CLASS }} space-y-2">
                    <p>Menampilkan distribusi persentase jam layar ({{ MVH::fmt(array_sum(array_column($speedShare, 'hours'))) }} jam sah) yang dikelompokkan per knot terdekat.</p>
                    @if($normalAt !== null)
                        <p data-speed-normal-calc>Garis hitam adalah kecepatan normal {{ MVH::fmt($normalSpeed, 2) }} knot, yaitu nilai tengah (median) speed dari {{ $simNormal['reports'] }} laporan berlayar 20–25 jam (rata-rata {{ MVH::fmt($simNormal['speed_mean'], 2) }} knot), jatuh di batang {{ $knotRange($speedShare[$normalColumn]) }}.</p>
                    @endif
                </div>
            </details>
        </div>

        <div class="p-5">
            <p class="text-sm text-gray-700" data-speed-lead>
                Kapal paling sering berlayar di {{ implode(' dan ', array_map($knotRange, $topBins)) }} knot, yaitu {{ count($topBins) > 1 ? 'masing-masing ' : '' }}{{ $shareText($topShare) }} dari jam layar.@if($normalAt !== null) Garis hitam adalah kecepatan normal ({{ MVH::fmt($normalSpeed) }} knot).@endif
            </p>
            <p aria-hidden="true" data-axis="speed-y" class="mt-2.5 text-[11px] font-medium text-gray-500">Persen jam layar</p>
            <div class="overflow-x-auto pb-1">
                <div class="maritime-speed-wrap max-w-3xl"
                     style="height: 244px; min-width: {{ $speedMinWidth }}px"
                     role="img"
                     aria-label="Persen jam layar per rentang kecepatan: {{ implode(', ', array_map(static fn (array $bin): string => $knotRange($bin) . ' knot ' . $shareText($bin['share']), $speedShare)) }}">
                    <div class="maritime-speed-plot">
                        @if($normalAt !== null)
                            @php $normalLabelAlign = $normalAt > 58 ? '-translate-x-full pr-1.5' : ($normalAt < 42 ? 'pl-1.5' : '-translate-x-1/2'); @endphp
                            <span aria-hidden="true" data-speed-normal title="Kecepatan normal {{ MVH::fmt($normalSpeed) }} knot" class="absolute -top-6 bottom-0 z-10 w-0.5 -translate-x-1/2 bg-gray-900" style="left: {{ $normalAt }}%"></span>
                            <span aria-hidden="true" data-speed-normal-label class="absolute -top-10 z-10 whitespace-nowrap text-xs font-semibold text-gray-900 {{ $normalLabelAlign }}" style="left: {{ $normalAt }}%">normal {{ MVH::fmt($normalSpeed) }} knot</span>
                        @endif
                        @foreach($speedShare as $bin)
                            @php $barHeight = round($bin['share'] / $topShare * 100, 2); @endphp
                            <div class="relative h-full flex-1" data-speed-bin="{{ $bin['label'] }}" data-share="{{ round($bin['share']) }}"
                                 title="{{ $knotRange($bin) }} knot: {{ MVH::fmt($bin['hours']) }} jam layar ({{ $shareText($bin['share']) }})">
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

{{-- Tren Propeller Slip --}}
@if($propSlip !== null)
    @php
        $slipColor = '#0f766e';
        $slipPoints = $propSlip['points'];
        $slipValues = array_values(array_filter(array_column($slipPoints, 'value'), static fn ($value): bool => $value !== null));
        $slipScale = ChartScale::ticks(min($propSlip['median'], ...$slipValues), max($propSlip['median'], ...$slipValues));
        $slipTop = static fn (float $value): float => round(100 - ChartScale::share($value, $slipScale['lo'], $slipScale['hi']), 2);
        $slipLeft = static fn (int $i): float => round(($i + 0.5) / count($slipPoints) * 100, 2);
        $slipLine = ChartScale::path(array_map(
            static fn (array $point, int $i): ?array => $point['value'] === null ? null : [$slipLeft($i), $slipTop($point['value'])],
            $slipPoints,
            array_keys($slipPoints)
        ));
        $slipMissingMonths = collect($slipPoints)
            ->filter(static fn (array $point): bool => $point['value'] === null)
            ->map(static fn (array $point): string => MVH::monthName($point['month']))
            ->implode(', ');
        $slipMinWidth = max(560, count($slipPoints) * 56);
        $fleetSlip = $vessel['fleet_prop_slip'] ?? null;
    @endphp
    <section id="propeller-slip" aria-labelledby="prop-slip-title" class="rounded-lg border border-gray-200 bg-white" data-prop-slip>
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
            <div class="flex flex-wrap items-baseline gap-2">
                <h2 id="prop-slip-title" class="text-sm font-semibold text-gray-900">Tren Propeller Slip</h2>
                <span class="text-xs text-gray-500">nilai tengah propeller slip (%) tiap bulan dari laporan At Sea</span>
            </div>
            <div class="flex items-center gap-2 print:hidden">
                <div role="group" aria-label="Tampilan propeller slip per bulan" class="inline-flex gap-0.5 rounded-md border border-gray-200 bg-gray-100 p-0.5">
                    <button type="button" data-slip-toggle="grafik" aria-pressed="true" class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Grafik</button>
                    <button type="button" data-slip-toggle="tabel" aria-pressed="false" class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Tabel</button>
                </div>
                <details class="relative" data-calc="prop-slip">
                    <summary class="{{ MVH::INFO_BTN_SUMMARY_CLASS }}" title="Info perhitungan propeller slip">
                        {{ MVH::infoIcon() }}<span class="sr-only">Info perhitungan propeller slip</span>
                    </summary>
                    <ul class="{{ MVH::POPOVER_PANEL_CLASS }} list-disc space-y-1.5 pl-6">
                        <li>Hanya menggunakan laporan At Sea yang speed (1–25 knot) dan jam layarnya sah (nilai ekstrem di luar −100% sampai 100% dikecualikan).</li>
                        <li>Setiap titik menunjukkan nilai tengah (median) bulanan; garis tengah adalah median periode ({{ MVH::fmt($propSlip['median'], 1) }}% dari {{ MVH::fmt($propSlip['reports'], 0) }} laporan).</li>
                        <li>Nilai positif menandakan hambatan arus/ombak atau <em>hull fouling</em>; nilai negatif dapat terjadi saat terdorong arus searah.</li>
                    </ul>
                </details>
            </div>
        </div>

        <div class="p-5">
            <dl class="grid grid-cols-2 gap-3 pb-4 border-b border-gray-100 sm:grid-cols-4">
                <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                    <dt class="text-xs text-gray-500">Nilai tengah periode</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-slip-median>{{ MVH::fmt($propSlip['median'], 1) }}%</dd>
                </div>
                <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                    <dt class="text-xs text-gray-500">Rata-rata periode</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-slip-mean>{{ MVH::fmt($propSlip['mean'], 1) }}%</dd>
                </div>
                <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                    <dt class="text-xs text-gray-500">Rentang harian</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900">{{ MVH::fmt($propSlip['min'], 1) }}% – {{ MVH::fmt($propSlip['max'], 1) }}%</dd>
                </div>
                <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                    <dt class="text-xs text-gray-500">Laporan terpakai</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-slip-reports>{{ MVH::fmt($propSlip['reports'], 0) }} <span class="text-xs font-normal text-gray-500">laporan</span></dd>
                </div>
            </dl>

            @if($fleetSlip !== null)
                @php
                    $fleetSlipHigh = $propSlip['median'] > VesselEvidence::FLEET_DESIGN_SLIP_MAX_PCT && $fleetSlip['diff_pt'] >= VesselEvidence::FLEET_LRM_SLIP_PT;
                    $fleetSlipDiff = ($fleetSlip['diff_pt'] >= 0 ? '+' : '−') . MVH::fmt(abs($fleetSlip['diff_pt']), 1);
                    $fleetSlipPeerIds = array_values($fleetSlip['peer_ids'] ?? []);
                @endphp
                <div data-slip-fleet-compare class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-md border px-3.5 py-2 text-xs {{ $fleetSlipHigh ? 'border-orange-200 bg-orange-50/70 text-orange-900' : 'border-gray-200 bg-gray-50/60 text-gray-700' }}">
                    <span>
                        Pembanding <strong>kapal spesifikasi serupa (kW &amp; DWT ±10%)</strong> ({{ $fleetSlip['vessels'] }} kapal @if($fleetSlipPeerIds !== [])· vs <span class="font-mono font-semibold">{{ implode(', ', $fleetSlipPeerIds) }}</span>@endif): nilai tengah kapal serupa <strong class="tabular-nums">{{ MVH::fmt($fleetSlip['median'], 1) }}%</strong>
                    </span>
                    <span class="inline-flex flex-wrap items-center gap-2.5">
                        <span class="font-semibold tabular-nums {{ $fleetSlipHigh ? 'text-orange-800' : 'text-gray-900' }}">{{ $fleetSlipDiff }} pt dari median kapal serupa</span>
                        <a href="#perbandingan-kapal-serupa" class="font-semibold text-brand-700 hover:underline print:hidden">Lihat rincian &rarr;</a>
                    </span>
                </div>
            @endif

            <div data-slip-view="grafik">
                <ul aria-label="Keterangan grafik propeller slip" class="mt-3.5 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-600">
                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-0.5 w-4 rounded" style="background: {{ $slipColor }}"></span>Nilai tengah per bulan</li>
                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="w-4 border-t border-gray-500"></span>Nilai tengah periode {{ MVH::fmt($propSlip['median'], 1) }}%</li>
                </ul>
                <div class="mt-2 overflow-x-auto pb-1">
                    <div class="maritime-chart-wrap" style="height: 344px; min-width: {{ $slipMinWidth }}px">
                        <div class="maritime-chart-plot">
                            <span aria-hidden="true" data-axis="slip-y" class="absolute -top-7 right-[calc(100%+8px)] whitespace-nowrap text-[11px] font-medium text-gray-500">Slip (%)</span>
                            <span aria-hidden="true" data-axis="slip-x" class="absolute right-[calc(100%+8px)] top-[calc(100%+10px)] text-[11px] leading-[15px] text-gray-500">Bulan</span>
                            @foreach($slipScale['ticks'] as $tick)
                                <span aria-hidden="true" class="absolute inset-x-0 h-px {{ $tick == 0 ? 'bg-gray-300' : 'bg-gray-100' }}" style="top: {{ $slipTop($tick) }}%"></span>
                                <span aria-hidden="true" class="absolute right-[calc(100%+8px)] -translate-y-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="top: {{ $slipTop($tick) }}%">{{ MVH::fmt($tick, $tick == floor($tick) ? 0 : 1) }}%</span>
                            @endforeach
                            @if($slipScale['lo'] < 0 && $slipScale['hi'] > 0 && !in_array(0.0, $slipScale['ticks'], true))
                                <span aria-hidden="true" class="absolute inset-x-0 border-t border-dashed border-gray-300" style="top: {{ $slipTop(0.0) }}%"></span>
                            @endif
                            <span aria-hidden="true" class="absolute inset-x-0 border-t border-dashed border-gray-400" style="top: {{ $slipTop($propSlip['median']) }}%"></span>
                            <span aria-hidden="true" class="absolute left-[calc(100%+8px)] w-24 -translate-y-1/2 text-[11px] leading-tight text-gray-600 max-sm:hidden" style="top: {{ $slipTop($propSlip['median']) }}%">median<br><strong class="font-semibold text-gray-900">{{ MVH::fmt($propSlip['median'], 1) }}%</strong></span>
                            @if($slipLine !== '')
                                <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible">
                                    <path d="{{ $slipLine }}" fill="none" stroke="{{ $slipColor }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                </svg>
                            @endif
                            @foreach($slipPoints as $i => $point)
                                @continue($point['value'] === null)
                                @php $slipThin = $point['reports'] < 5; @endphp
                                <span data-slip-point="{{ $point['month'] }}" data-value="{{ MVH::fmt($point['value'], 1) }}"@if($slipThin) data-thin @endif
                                      title="{{ MVH::monthName($point['month']) }}: nilai tengah {{ MVH::fmt($point['value'], 1) }}% (rata-rata {{ MVH::fmt($point['mean'], 1) }}%, rentang {{ MVH::fmt($point['min'], 1) }}% – {{ MVH::fmt($point['max'], 1) }}%) · dari {{ $point['reports'] }} laporan"
                                      style="left: {{ $slipLeft($i) }}%; top: {{ $slipTop($point['value']) }}%; {{ $slipThin ? 'background: #fff; box-shadow: inset 0 0 0 2px ' . $slipColor : 'background: ' . $slipColor }}"
                                      class="absolute h-[9px] w-[9px] -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white"></span>
                            @endforeach
                            @foreach($slipPoints as $i => $point)
                                <span aria-hidden="true" class="absolute top-[calc(100%+10px)] flex -translate-x-1/2 flex-col items-center whitespace-nowrap text-[11px] leading-[15px] {{ $point['value'] === null ? 'text-gray-400' : 'text-gray-600' }}" style="left: {{ $slipLeft($i) }}%">
                                    <span class="max-sm:hidden">{{ $carbonMonth($point['month'])->translatedFormat('M') }}</span>
                                    <span class="sm:hidden">{{ mb_substr($carbonMonth($point['month'])->translatedFormat('M'), 0, 1) }}</span>
                                    <span class="text-[10px] text-gray-400">{{ $i === 0 || str_ends_with($point['month'], '-01') ? substr($point['month'], 0, 4) : ' ' }}</span>
                                    <span class="pt-0.5 text-xs font-semibold tabular-nums text-gray-900" data-slip-month-value="{{ $point['month'] }}">{{ $point['value'] === null ? '—' : MVH::fmt($point['value'], 1) . '%' }}</span>
                                    @if($point['value'] !== null && $point['reports'] < 5)
                                        <span class="text-[10px] text-gray-500" data-slip-month-thin>{{ $point['reports'] }} laporan</span>
                                    @endif
                                </span>
                            @endforeach
                        </div>
                    </div>
                </div>
                @if($slipMissingMonths !== '' || $emptyMonths !== [])
                    <p class="mt-1.5 text-xs text-gray-500">
                        @if($slipMissingMonths !== '')Tidak ada titik untuk {{ $slipMissingMonths }}, karena belum ada laporan propeller slip yang sah.@endif
                        @if($emptyMonths !== [])Tidak ada titik untuk {{ implode(', ', $emptyMonths) }}, karena tidak ada laporan At Sea di bulan itu.@endif
                    </p>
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
                                <td class="p-2.5">{{ MVH::monthName($point['month']) }}</td>
                                <td class="p-2.5 text-right">{{ $point['reports'] }}</td>
                                <td class="p-2.5 text-right">
                                    @if($point['value'] === null)
                                        <span class="text-xs text-gray-400">kurang data</span>
                                    @else
                                        {{ MVH::fmt($point['value'], 1) }}%
                                    @endif
                                </td>
                                <td class="p-2.5 text-right">{{ $point['mean'] === null ? '—' : MVH::fmt($point['mean'], 1) . '%' }}</td>
                                <td class="p-2.5 text-right">{{ $point['min'] === null ? '—' : MVH::fmt($point['min'], 1) . '% – ' . MVH::fmt($point['max'], 1) . '%' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endif
