@props([
    'vessel',
    'vesselId',
    'start',
    'end',
    'period',
    'fleetFilter' => null,
    'hsdParam' => null,
    'simulation' => null,
    'simNormal' => null,
    'simRoute' => null,
    'simRoutes' => [],
    'sim' => [],
])

@php
    use App\Services\ChartScale;
    use App\Services\FuelRates;
    use App\Services\SpeedFuelSimulation;
    use App\Support\MaritimeViewHelper as MVH;

    $h = $vessel['headline'];
    $meType = FuelRates::meFuel($h['rates']);
    $colors = MVH::fuelColors();
    $simService = app(SpeedFuelSimulation::class);
    $typed = $simulation && $simulation['status'] === 'ok' ? $simulation['speed'] : null;
    $simOn = $typed !== null;
@endphp

<section id="simulasi" aria-labelledby="sim-title" class="rounded-lg border border-gray-200 bg-white" data-simulation-card>
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
        <h2 id="sim-title" class="text-sm font-semibold text-gray-900">Simulasi kecepatan</h2>
        @if($simNormal)
            @php
                $normal = $simNormal;
                $current = $simService->at($normal, $simOn ? $typed : $normal['speed']);
                $ratio = $simOn ? '(' . MVH::fmt($typed) . ' ÷ ' . MVH::fmt($normal['speed']) . ')³' : '(kecepatan ÷ ' . MVH::fmt($normal['speed']) . ')³';
            @endphp
            <details class="relative print:hidden" data-calc="simulation">
                <summary class="{{ MVH::INFO_BTN_SUMMARY_CLASS }}" title="Metodologi simulasi kecepatan">{{ MVH::infoIcon() }}<span class="sr-only">Metodologi simulasi kecepatan</span></summary>
                <ul class="{{ MVH::POPOVER_PANEL_CLASS }} list-disc space-y-2 pl-6">
                    <li><strong>Acuan normal:</strong> {{ MVH::fmt($normal['speed']) }} knot dari {{ $normal['reports'] }} laporan berlayar 20–25 jam yang sah.</li>
                    <li><strong>MFO mesin utama (M/E):</strong> {{ MVH::fmt($normal['me_mfo'], 1) }} L/jam × {{ $ratio }}@if($simOn) = {{ MVH::fmt($normal['me_mfo'] * $current['factor'], 1) }} L/jam @endif (hukum kubik baling-baling). Konsumsi MFO mesin bantu &amp; boiler tetap {{ MVH::fmt($normal['other_mfo'], 1) }} L/jam.</li>
                    <li><strong>HSD mesin bantu:</strong> Tetap {{ MVH::fmt($normal['other_hsd'], 1) }} L/jam.@if($normal['me_hsd'] > 0) HSD M/E sebesar {{ MVH::fmt($normal['me_hsd'], 1) }} L/jam ikut dikalikan {{ $ratio }}.@endif</li>
                    @if($simRoute)
                        <li><strong>Estimasi durasi rute ({{ MVH::routeName($simRoute) }}):</strong> Acuan durasi normal dari {{ $simRoute['hours_median'] !== null ? 'nilai tengah pelayaran lengkap rute ini (' . MVH::fmt($simRoute['hours_median']) . ' jam)' : MVH::fmt($simRoute['distance_median'], 0) . ' NM ÷ ' . MVH::fmt($normal['speed']) . ' knot' }}. Hasil simulasi bersifat estimasi kisaran.</li>
                    @endif
                </ul>
            </details>
        @endif
    </div>

    <div class="p-5">
        @if(! $simNormal)
            <p class="text-sm text-gray-600" data-simulation="none">Simulasi belum bisa dihitung. {{ $simulation ? 'Baru ada ' . $simulation['steady_reports'] . ' laporan berlayar 20–25 jam yang sah, sedangkan simulasi butuh ' . SpeedFuelSimulation::MIN_REPORTS : 'Simulasi butuh sedikitnya ' . SpeedFuelSimulation::MIN_REPORTS . ' laporan berlayar 20–25 jam yang sah' }}. Perlebar rentang tanggal untuk menambah data.</p>
        @elseif(! $simRoute)
            <p class="text-sm text-gray-600" data-simulation="no-route">Lama dan BBM per pelayaran belum bisa dihitung. Belum ada pelayaran lengkap yang jarak dan BBM-nya sah. Perlebar rentang tanggal untuk menambah data.</p>
        @else
            @php
                $presets = array_values(array_filter(
                    array_map(static fn (int $delta): float => $delta === 0 ? $normal['speed'] : round($normal['speed'] + $delta, 1), [-2, -1, 0, 1, 2]),
                    static fn (float $speed): bool => $speed >= 1 && $speed <= 25
                ));
                $isNormal = static fn (float $speed): bool => abs($speed - $normal['speed']) < 0.006;
                $isCurrent = static fn (float $speed): bool => $simOn ? abs($speed - $typed) < 0.006 : $isNormal($speed);
                $selectedKey = MVH::routeKey($simRoute);
                $distance = $simRoute['distance_median'];
                $trip = static fn (float $speed): array => $simService->trip($normal, $simRoute, $speed);
                $base = $trip($normal['speed']);
                $now = $simOn ? $trip($typed) : $base;
                $atNormal = ! $simOn || $isNormal($typed);
                $simLink = static fn (array $query): string => route('report.analysis', ['vessel_id' => $vesselId] + $period + array_filter(['fleet' => $fleetFilter, 'hsd' => $hsdParam]) + $query) . '#simulasi';
                $signed = static function (float $value, int $decimals): string {
                    $rounded = round($value, $decimals);

                    return ($rounded > 0 ? '+' : ($rounded < 0 ? '−' : '')) . MVH::fmt(abs($rounded), $decimals);
                };
                $fuels = array_filter(['mfo' => 'MFO', 'hsd' => 'HSD'], static fn (string $fuel): bool => $base[$fuel] >= 1, ARRAY_FILTER_USE_KEY);
                $tiles = ['hours' => ['label' => 'Lama pelayaran', 'unit' => 'jam', 'decimals' => 1]]
                    + array_map(static fn (string $name): array => ['label' => $name . ' per pelayaran', 'unit' => 'L', 'decimals' => 0], $fuels);
                $chartFuel = isset($fuels[$meType]) ? $meType : array_key_first($fuels);
                $curveTrips = array_map(static fn (array $point): array => $trip($point['speed']), $simService->curve($normal, $typed));
                [$xLo, $xHi] = [min(array_column($curveTrips, 'hours')), max(array_column($curveTrips, 'hours'))];
                $passages = collect($simRoute['items'])
                    ->filter(static fn (array $passage): bool => $passage['median_eligible'] && $passage['fuel_ok'] && ($chartFuel === 'mfo' || $passage['hsd_ok']) && $passage['hours'] > 0 && $passage['distance'] >= $distance / 2)
                    ->map(static fn (array $passage): array => [
                        'start' => $passage['start'],
                        'knots' => $passage['distance'] / $passage['hours'],
                        'hours' => $passage['hours'] * $distance / $passage['distance'],
                        'fuel' => $passage['fuel_' . $chartFuel] * $distance / $passage['distance'],
                    ]);
                $drawn = $passages->filter(static fn (array $passage): bool => $passage['hours'] >= $xLo && $passage['hours'] <= $xHi)->values();
                $xScale = ChartScale::ticks($xLo, $xHi, 5);
                $sx = static fn (float $hours): float => round(ChartScale::share($hours, $xScale['lo'], $xScale['hi']), 2);
                $chartValues = [...array_column($curveTrips, $chartFuel), ...$drawn->pluck('fuel')->all()];
                $yScale = ChartScale::ticks(min($chartValues), max($chartValues), 4);
                $sy = static fn (float $value): float => round(100 - ChartScale::share($value, $yScale['lo'], $yScale['hi']), 2);
            @endphp
            <div class="space-y-3 rounded-lg border border-gray-200 bg-gray-50/70 p-4 print:hidden">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start" role="group" aria-label="Pilih rute">
                    <span class="w-28 shrink-0 text-xs font-semibold leading-8 text-gray-600">Rute</span>
                    <div class="flex flex-wrap items-center gap-1.5">
                        @foreach(array_slice($simRoutes, 0, 4) as $route)
                            <a href="{{ $simLink(array_filter(['sim_route' => MVH::routeKey($route), 'sim_speed' => $simOn ? MVH::speedValue($typed) : null])) }}" data-sim-route-chip="{{ MVH::routeKey($route) }}" aria-current="{{ MVH::routeKey($route) === $selectedKey ? 'true' : 'false' }}"
                               class="inline-flex min-h-[34px] items-center rounded-md border px-3 text-xs font-semibold transition-colors {{ MVH::routeKey($route) === $selectedKey ? 'border-brand-600 bg-brand-600 text-white shadow-sm' : 'border-gray-300 bg-white text-gray-700 hover:border-brand-500 hover:text-brand-700' }}">{{ MVH::routeName($route) }}</a>
                        @endforeach
                        @if(count($simRoutes) > 4)
                            <form method="GET" action="{{ route('report.analysis') }}#simulasi" class="flex items-center gap-1.5">
                                <input type="hidden" name="vessel_id" value="{{ $vesselId }}">
                                <input type="hidden" name="start_date" value="{{ $start }}">
                                <input type="hidden" name="end_date" value="{{ $end }}">
                                @if($fleetFilter)<input type="hidden" name="fleet" value="{{ $fleetFilter }}">@endif
                                @if($hsdParam)<input type="hidden" name="hsd" value="{{ $hsdParam }}">@endif
                                @if($simOn)<input type="hidden" name="sim_speed" value="{{ MVH::speedValue($typed) }}">@endif
                                <label class="sr-only" for="sim-route">Rute lain</label>
                                <select id="sim-route" name="sim_route" required class="h-[34px] max-w-[22rem] rounded-md border border-gray-300 bg-white px-2.5 text-xs text-gray-800 focus:border-brand-600 focus:outline-none">
                                    <option value="" disabled @selected(! in_array($selectedKey, array_map([MVH::class, 'routeKey'], array_slice($simRoutes, 4)), true))>Rute lain…</option>
                                    @foreach(array_slice($simRoutes, 4) as $route)
                                        <option value="{{ MVH::routeKey($route) }}" data-sim-route-option="{{ MVH::routeKey($route) }}" @selected(MVH::routeKey($route) === $selectedKey)>{{ MVH::routeName($route) }} · {{ $route['passages'] }} pelayaran</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="h-[34px] rounded-md border border-gray-300 bg-white px-3 text-xs font-semibold text-gray-700 hover:bg-gray-50">Pilih rute lain</button>
                            </form>
                        @endif
                    </div>
                </div>
                <p class="text-xs text-gray-500 sm:pl-[7.5rem]" data-sim-route-info>Jarak {{ MVH::fmt($distance, 0) }} NM per pelayaran · kecepatan normal {{ MVH::fmt($normal['speed']) }} knot</p>
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center" role="group" aria-label="Pilih kecepatan dalam knot">
                    <span class="w-28 shrink-0 text-xs font-semibold text-gray-600">Kecepatan (knot)</span>
                    <div class="flex flex-wrap items-center gap-1.5">
                        @foreach($presets as $speed)
                            <a href="{{ $simLink(['sim_route' => $selectedKey, 'sim_speed' => MVH::speedValue($speed)]) }}" data-speed-preset="{{ MVH::speedValue($speed) }}" aria-current="{{ $isCurrent($speed) ? 'true' : 'false' }}"
                               class="inline-flex min-h-[34px] min-w-[4.25rem] items-center justify-center rounded-md border px-2.5 text-xs font-semibold tabular-nums transition-colors {{ $isCurrent($speed) ? 'border-brand-600 bg-brand-600 text-white shadow-sm' : 'border-gray-300 bg-white text-gray-800 hover:border-brand-500 hover:text-brand-700' }}">{{ MVH::fmt($speed) }}{{ $isNormal($speed) ? ' normal' : '' }}</a>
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
                                   class="h-[34px] w-20 rounded-md border border-gray-300 bg-white px-2 text-xs focus:border-brand-600 focus:outline-none">
                            <button type="submit" class="h-[34px] rounded-md bg-brand-600 px-3 text-xs font-semibold text-white hover:bg-brand-700 transition-colors">Hitung</button>
                        </form>
                    </div>
                </div>
                @if($simOn && $simulation['far'])<p class="text-xs font-semibold text-amber-800 sm:pl-[7.5rem]" data-sim-far>Perkiraan ini kurang akurat karena kecepatannya jauh dari kecepatan normal kapal ({{ MVH::fmt($normal['speed']) }} knot).</p>@endif
            </div>

            <div data-sim-print-summary class="hidden print:flex flex-wrap items-center justify-between gap-2 rounded-md border border-gray-200 bg-gray-50 px-3.5 py-2 text-xs text-gray-700">
                <span>
                    Rute: <strong class="font-semibold text-gray-900">{{ MVH::routeName($simRoute) }}</strong>
                    ({{ MVH::fmt($distance, 0) }} NM) ·
                    Kecepatan normal: <strong class="font-semibold text-gray-900">{{ MVH::fmt($normal['speed']) }} knot</strong>
                </span>
            </div>

            <div data-sim-body-grid class="mt-5 grid grid-cols-1 gap-6 xl:grid-cols-2">
                <div class="min-w-0 space-y-4">
                    <dl class="grid grid-cols-1 gap-2.5 sm:grid-cols-3 {{ $atNormal ? '' : 'print:hidden' }}">
                        @foreach($tiles as $key => $tile)
                            @php $change = $now[$key] - $base[$key]; @endphp
                            <div class="flex flex-col gap-0.5 rounded-lg border border-gray-200 bg-gray-50/50 px-3.5 py-3">
                                <dt class="text-xs text-gray-500">{{ $tile['label'] }}</dt>
                                <dd class="flex items-baseline gap-1"><span class="text-xl font-bold leading-7 tabular-nums text-gray-900" data-sim-result="{{ $key }}">{{ MVH::fmt($now[$key], $tile['decimals']) }}</span><span class="text-xs text-gray-500">{{ $tile['unit'] }}</span></dd>
                                <dd class="text-xs font-semibold {{ $atNormal || abs($change) < 0.005 * $base[$key] ? 'text-gray-500' : ($change > 0 ? 'text-red-700' : 'text-emerald-700') }}">
                                    @if($atNormal)kecepatan normal @elseif($key === 'hours'){{ MVH::fmt(abs($change)) }} jam {{ $change < 0 ? 'lebih cepat' : 'lebih lama' }} @else{{ $signed($change, 0) }} L @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                    @unless($atNormal)
                        <dl data-sim-normal-tiles class="hidden print:grid grid-cols-3 gap-2.5">
                            @foreach($tiles as $key => $tile)
                                <div class="flex flex-col gap-0.5 rounded-lg border border-gray-200 bg-gray-50 px-3.5 py-3">
                                    <dt class="text-xs text-gray-500">{{ $tile['label'] }}</dt>
                                    <dd class="flex items-baseline gap-1"><span class="text-xl font-bold leading-7 text-gray-900">{{ MVH::fmt($base[$key], $tile['decimals']) }}</span><span class="text-xs text-gray-500">{{ $tile['unit'] }}</span></dd>
                                    <dd class="text-xs font-semibold text-gray-500">kecepatan normal</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endunless
                    @if(count($fuels) < 2)
                        <p class="text-xs text-gray-500">{{ implode(' dan ', array_diff(['MFO', 'HSD'], $fuels)) }} tidak ditampilkan, karena pemakaiannya di rute ini kurang dari 1 L per pelayaran.</p>
                    @endif
                    <div class="overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full text-left text-sm tabular-nums">
                            <caption class="border-b border-gray-200 bg-gray-50/70 px-3 py-2 text-left text-xs text-gray-500">Satu pelayaran {{ MVH::routeName($simRoute) }} ({{ MVH::fmt($distance, 0) }} NM). Angka kecil = selisih dari kecepatan normal.</caption>
                            <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase text-gray-600"><tr><th class="px-3 py-2">Kecepatan</th><th class="px-3 py-2 text-right">Lama (jam)</th>@foreach($fuels as $fuelName)<th class="px-3 py-2 text-right">{{ $fuelName }} (L)</th>@endforeach</tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($presets as $speed)
                                    @php $point = $trip($speed); @endphp
                                    <tr class="{{ $isCurrent($speed) ? 'bg-brand-50 font-semibold' : 'hover:bg-gray-50/80' }} {{ $isNormal($speed) ? 'print:bg-brand-50 print:font-semibold' : 'print:bg-white print:font-normal' }}">
                                        <td class="px-3 py-2">{{ MVH::fmt($speed) }} knot{{ $isNormal($speed) ? ' · normal' : '' }}</td>
                                        <td class="px-3 py-2 text-right">{{ MVH::fmt($point['hours']) }}@unless($isNormal($speed)) <span class="text-xs font-normal text-gray-500">{{ $signed($point['hours'] - $base['hours'], 1) }}</span>@endunless</td>
                                        @foreach($fuels as $fuel => $fuelName)
                                            <td class="px-3 py-2 text-right">{{ MVH::fmt($point[$fuel], 0) }}@unless($isNormal($speed)) <span class="text-xs font-normal text-gray-500">{{ $signed($point[$fuel] - $base[$fuel], 0) }}</span>@endunless</td>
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
                        <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2 w-2 rounded-full bg-gray-400"></span>Pelayaran tercatat di rute ini ({{ $drawn->count() }}), dihitung untuk jarak {{ MVH::fmt($distance, 0) }} NM</li>
                    </ul>
                    <p aria-hidden="true" data-axis="trip-y" class="text-[11px] font-medium text-gray-500">{{ $fuels[$chartFuel] }} per pelayaran (L)</p>
                    <div class="maritime-trip-wrap" style="height: 304px">
                        <div class="maritime-trip-plot">
                            @foreach($yScale['ticks'] as $tick)
                                <span aria-hidden="true" class="absolute inset-x-0 h-px bg-gray-100" style="top: {{ $sy($tick) }}%"></span>
                                <span aria-hidden="true" class="absolute right-[calc(100%+8px)] -translate-y-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="top: {{ $sy($tick) }}%">{{ MVH::fmt($tick, 0) }}</span>
                            @endforeach
                            @foreach($drawn as $passage)
                                <span data-passage-dot="{{ $passage['start'] }}" title="Berangkat {{ MVH::day($passage['start']) }}&#10;Kecepatan: {{ MVH::fmt($passage['knots']) }} knot · Durasi: {{ MVH::fmt($passage['hours']) }} jam&#10;Konsumsi {{ $fuels[$chartFuel] }}: {{ MVH::fmt($passage['fuel'], 0) }} L"
                                      class="absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-gray-400/75" style="left: {{ $sx($passage['hours']) }}%; top: {{ $sy($passage['fuel']) }}%"></span>
                            @endforeach
                            <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible">
                                <path d="{{ ChartScale::path(array_map(static fn (array $point): array => [$sx($point['hours']), $sy($point[$chartFuel])], $curveTrips)) }}" fill="none" stroke="{{ $colors[$chartFuel] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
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
                                <span data-trip-speed="{{ MVH::speedValue($speed) }}" title="Estimasi pada {{ MVH::fmt($speed) }} knot&#10;Durasi: {{ MVH::fmt($point['hours']) }} jam · {{ $fuels[$chartFuel] }}: {{ MVH::fmt($point[$chartFuel], 0) }} L"
                                      class="absolute h-[11px] w-[11px] -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 {{ $isCurrent($speed) ? 'ring-gray-900 z-10' : 'ring-white' }} {{ $isNormal($speed) ? 'print:ring-gray-900 print:z-10' : 'print:ring-white print:z-0' }}" style="left: {{ $sxVal }}%; top: {{ $syVal }}%; background: {{ $colors[$chartFuel] }}"></span>
                                <span aria-hidden="true" class="absolute {{ $labelAlignX }} {{ $labelAlignY }} whitespace-nowrap rounded bg-white/90 px-1 text-[11px] font-semibold tabular-nums text-gray-900" style="left: {{ $sxVal }}%; top: {{ $syVal }}%">{{ MVH::fmt($speed) }}{{ $isNormal($speed) ? ' normal' : '' }}</span>
                            @endforeach
                            @foreach($xScale['ticks'] as $tick)
                                <span aria-hidden="true" class="absolute top-[calc(100%+6px)] -translate-x-1/2 text-[11px] tabular-nums text-gray-500" style="left: {{ $sx($tick) }}%">{{ MVH::fmt($tick, 0) }}</span>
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
