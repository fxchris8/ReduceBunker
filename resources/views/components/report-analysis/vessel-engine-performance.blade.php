@props([
    'evidence',
    'start',
    'end',
])

@php
    use App\Services\ChartScale;
    use App\Support\MaritimeViewHelper as MVH;
    use Carbon\Carbon;

    $engine = $evidence['engine_performance'] ?? null;
    $tcLoad = $engine['tc_load'] ?? ['tc1' => null, 'tc2' => null];
    $tcScav = $engine['tc_scav'] ?? ['tc1' => null, 'tc2' => null];
    $exhaust = $engine['exhaust_temp'] ?? null;

    $shortDay = static fn (string $date): string => Carbon::parse($date)->locale('id')->translatedFormat('j M');
    $formatWeather = static function (array $point): string {
        $parts = [];
        if (! empty($point['sea_state'])) {
            $parts[] = (string) $point['sea_state'];
        }
        $wind = trim(implode(' ', array_filter([
            $point['wind_direction'] ?? null,
            $point['force_wind_direction'] ?? null,
        ], static fn ($value): bool => $value !== null && $value !== '')));
        if ($wind !== '') {
            $parts[] = 'Angin ' . $wind;
        }

        return implode(' · ', $parts);
    };

    $scatterCards = [
        'tc-load' => [
            'id' => 'tc-rpm-me-load',
            'title' => 'T/C RPM vs M/E Load',
            'subtitle' => 'hubungan putaran turbocharger dengan beban M/E (%) dan rasio harian M/E Load ÷ T/C RPM',
            'units' => array_filter([
                'tc1' => ['label' => 'T/C No. 1', 'series' => $tcLoad['tc1'] ?? null],
                'tc2' => ['label' => 'T/C No. 2', 'series' => $tcLoad['tc2'] ?? null],
            ], static fn (array $unit): bool => $unit['series'] !== null),
            'lead' => 'Memantau kesesuaian putaran turbocharger terhadap beban mesin utama. Normalnya makin tinggi M/E Load (%), putaran T/C (RPM) ikut naik sebanding; jika beban tinggi tetapi putaran T/C tertinggal (titik bergeser ke kiri atas / rasio naik), indikasi turbocharger kotor, kebocoran gas buang, atau hambatan udara.',
            'color' => '#0284c7',
            'recentColor' => '#0369a1',
            'yLabel' => 'M/E Load (%)',
            'yShort' => 'M/E Load',
            'yUnit' => '%',
            'yDecimals' => 1,
            'ratioTitle' => 'Rasio Harian M/E Load ÷ T/C RPM',
            'ratioUnit' => '% / RPM',
            'ratioFormula' => 'M/E Load ÷ T/C RPM',
            'extraType' => 'weather',
            'extraCol' => 'Cuaca / Laut',
            'infoItems' => [
                '<strong>Fungsi grafik:</strong> menilai apakah turbocharger berputar seimbang dengan beban M/E. Setiap titik mewakili satu laporan harian At Sea; titik bercincin gelap adalah 7 laporan terakhir.',
                '<strong>Pemisahan unit:</strong> T/C No. 1 dan T/C No. 2 ditampilkan terpisah (T/C No. 2 otomatis tidak tampil jika kapal hanya memiliki 1 turbocharger).',
                '<strong>Rasio harian:</strong> dihitung dari <em>M/E Load (%) ÷ T/C RPM</em> per hari; tren rasio yang naik terus-menerus menandakan putaran T/C melemah pada beban yang sama.',
            ],
        ],
        'tc-scav' => [
            'id' => 'tc-rpm-scav-press',
            'title' => 'T/C RPM vs Scavenge Air Pressure',
            'subtitle' => 'hubungan putaran turbocharger dengan tekanan udara bilas (bar) dan rasio harian Scav Air Press ÷ T/C RPM',
            'units' => array_filter([
                'tc1' => ['label' => 'T/C No. 1', 'series' => $tcScav['tc1'] ?? null],
                'tc2' => ['label' => 'T/C No. 2', 'series' => $tcScav['tc2'] ?? null],
            ], static fn (array $unit): bool => $unit['series'] !== null),
            'lead' => 'Memantau efektivitas kompresor turbocharger menghasilkan tekanan udara bilas. Normalnya makin tinggi T/C RPM, tekanan scavenge air (bar) ikut naik; jika putaran T/C tinggi tetapi tekanan udara bilas rendah (titik turun di bawah garis tren / rasio menurun), indikasi filter udara/kompresor kotor, air cooler tersumbat, atau kebocoran pipa udara.',
            'color' => '#0f766e',
            'recentColor' => '#115e59',
            'yLabel' => 'Scav Air Press (bar)',
            'yShort' => 'Scav Air Press',
            'yUnit' => 'bar',
            'yDecimals' => 2,
            'ratioTitle' => 'Rasio Harian Scav Air Press ÷ T/C RPM',
            'ratioUnit' => 'bar / RPM',
            'ratioFormula' => 'Scav Air Press ÷ T/C RPM',
            'extraType' => 'scav_temp',
            'extraCol' => 'Scav Temp (°C)',
            'infoItems' => [
                '<strong>Fungsi grafik:</strong> menilai kemampuan turbocharger memompa udara bilas (scavenge air) ke silinder M/E. Setiap titik adalah satu laporan harian At Sea; titik bercincin gelap adalah 7 laporan terakhir.',
                '<strong>Pemisahan unit:</strong> T/C No. 1 dan T/C No. 2 ditampilkan terpisah (T/C No. 2 otomatis tidak tampil jika kapal hanya memiliki 1 turbocharger).',
                '<strong>Rasio harian:</strong> dihitung dari <em>Scav Air Press (bar) ÷ T/C RPM</em> per hari; penurunan rasio secara konsisten menandakan suplai udara per putaran T/C menurun (potensi fouling kompresor/filter/air cooler).',
            ],
        ],
    ];
@endphp

@foreach($scatterCards as $cardKey => $card)
    @continue($card['units'] === [])
    <section id="{{ $card['id'] }}" aria-labelledby="{{ $card['id'] }}-title" class="rounded-lg border border-gray-200 bg-white" data-engine-chart="{{ $cardKey }}">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
            <div class="flex flex-wrap items-baseline gap-2">
                <h2 id="{{ $card['id'] }}-title" class="text-sm font-semibold text-gray-900">{{ $card['title'] }}</h2>
                <span class="text-xs text-gray-500">{{ $card['subtitle'] }}</span>
            </div>
            <div class="flex items-center gap-2 print:hidden">
                <div role="group" aria-label="Tampilan {{ $card['title'] }}" class="inline-flex gap-0.5 rounded-md border border-gray-200 bg-gray-100 p-0.5">
                    <button type="button" data-engine-toggle="grafik" aria-pressed="true" class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Grafik</button>
                    <button type="button" data-engine-toggle="tabel" aria-pressed="false" class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Tabel</button>
                </div>
                <details class="relative" data-calc="{{ $cardKey }}">
                    <summary class="{{ MVH::INFO_BTN_SUMMARY_CLASS }}" title="Info perhitungan {{ $card['title'] }}">
                        {{ MVH::infoIcon() }}<span class="sr-only">Info perhitungan {{ $card['title'] }}</span>
                    </summary>
                    <ul class="{{ MVH::POPOVER_PANEL_CLASS }} list-disc space-y-1.5 pl-6">
                        @foreach($card['infoItems'] as $item)
                            <li>{!! $item !!}</li>
                        @endforeach
                    </ul>
                </details>
            </div>
        </div>

        <div class="p-5">
            <p class="mb-4 text-xs leading-relaxed text-gray-600">{{ $card['lead'] }}</p>
            <div data-engine-view="grafik" class="space-y-8">
                @foreach($card['units'] as $unitKey => $unit)
                    @php
                        $series = $unit['series'];
                        $points = $series['points'];
                        $pointCount = count($points);
                        $recentStart = max(0, $pointCount - 7);
                        $xs = array_column($points, 'x');
                        $ys = array_column($points, 'y');
                        $ratios = array_column($points, 'ratio');
                        $dates = array_column($points, 'date');

                        $xScale = ChartScale::ticks(min($xs), max($xs), 5);
                        $yScale = ChartScale::ticks(min($ys), max($ys), 4);
                        $xTickDecimals = ChartScale::decimalsForTicks($xScale['ticks']);
                        $yTickDecimals = ChartScale::decimalsForTicks($yScale['ticks']);
                        $sx = static fn (float $value): float => round(ChartScale::share($value, $xScale['lo'], $xScale['hi']), 2);
                        $sy = static fn (float $value): float => round(100 - ChartScale::share($value, $yScale['lo'], $yScale['hi']), 2);

                        $regPath = '';
                        $reg = $series['regression'];
                        if ($reg !== null) {
                            $rx1 = min($xs);
                            $rx2 = max($xs);
                            $ry1 = max($yScale['lo'], min($yScale['hi'], $reg['slope'] * $rx1 + $reg['intercept']));
                            $ry2 = max($yScale['lo'], min($yScale['hi'], $reg['slope'] * $rx2 + $reg['intercept']));
                            $regPath = ChartScale::path([[$sx($rx1), $sy($ry1)], [$sx($rx2), $sy($ry2)]]);
                        }

                        $ratioScale = ChartScale::ticks(min($series['ratio_median'], ...$ratios), max($series['ratio_median'], ...$ratios), 4);
                        $ratioTickDecimals = ChartScale::decimalsForTicks($ratioScale['ticks'], 7);
                        $ratioDisplayDecimals = max($ratioTickDecimals, 4);
                        if ($series['ratio_median'] < 0.001) {
                            $ratioDisplayDecimals = max($ratioTickDecimals, 6);
                        }
                        $rTop = static fn (float $value): float => round(100 - ChartScale::share($value, $ratioScale['lo'], $ratioScale['hi']), 2);
                        $rLeft = static fn (int $i): float => $pointCount === 1 ? 50.0 : round(($i + 0.5) / $pointCount * 100, 2);
                        $ratioLine = ChartScale::path(array_map(
                            static fn (array $pt, int $i): array => [$rLeft($i), $rTop($pt['ratio'])],
                            $points,
                            array_keys($points)
                        ));
                        $dailyMinWidth = max(560, $pointCount * 18);
                        $maxDateLabels = min(14, max(6, intdiv($dailyMinWidth, 95)));
                        $dateTickIndices = ChartScale::dateTicks($dates, $maxDateLabels);
                    @endphp

                    <div data-tc-unit="{{ $unitKey }}" class="{{ !$loop->first ? 'border-t border-gray-200 pt-7' : '' }}">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <span class="inline-flex items-center rounded-md border border-gray-200 bg-gray-50 px-2.5 py-0.5 text-xs font-semibold text-gray-800">{{ $unit['label'] }}</span>
                            @if($reg !== null && $reg['r'] !== null)
                                <span class="text-xs text-gray-600" data-tc-corr="{{ $unitKey }}">Korelasi linear <strong class="font-semibold tabular-nums text-gray-900">r = {{ MVH::fmt($reg['r'], 2) }}</strong></span>
                            @endif
                        </div>

                        <dl class="grid grid-cols-2 gap-3 pb-4 border-b border-gray-100 sm:grid-cols-4">
                            <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                                <dt class="text-xs text-gray-500">Median {{ $unit['label'] }} RPM</dt>
                                <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-tc-rpm-median="{{ $unitKey }}">{{ MVH::fmt($series['tc_rpm_median'], 0) }} <span class="text-xs font-normal text-gray-500">RPM</span></dd>
                            </div>
                            <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                                <dt class="text-xs text-gray-500">Median {{ $card['yShort'] }}</dt>
                                <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-tc-y-median="{{ $unitKey }}">{{ MVH::fmt($series['y_median'], $card['yDecimals']) }} <span class="text-xs font-normal text-gray-500">{{ $card['yUnit'] }}</span></dd>
                            </div>
                            <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                                <dt class="text-xs text-gray-500">Median rasio ({{ $card['ratioFormula'] }})</dt>
                                <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-tc-ratio-median="{{ $unitKey }}">{{ MVH::fmt($series['ratio_median'], $ratioDisplayDecimals) }}</dd>
                            </div>
                            <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                                <dt class="text-xs text-gray-500">Laporan terpakai</dt>
                                <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-tc-reports="{{ $unitKey }}">{{ MVH::fmt($series['reports'], 0) }} <span class="text-xs font-normal text-gray-500">laporan</span></dd>
                            </div>
                        </dl>

                        {{-- Scatter Plot --}}
                        <figure class="mt-4" data-scatter-plot="{{ $cardKey }}-{{ $unitKey }}" aria-label="Scatter plot {{ $unit['label'] }} RPM vs {{ $card['yLabel'] }}">
                            <figcaption class="text-xs font-semibold text-gray-800">Scatter Plot: {{ $unit['label'] }} RPM vs {{ $card['yLabel'] }}</figcaption>
                            <ul aria-label="Keterangan scatter plot" class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600">
                                <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-2.5 rounded-full" style="background: {{ $card['color'] }}; opacity: 0.7"></span>Laporan harian At Sea</li>
                                <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-2.5 rounded-full ring-2 ring-gray-900/80" style="background: {{ $card['recentColor'] }}"></span>7 laporan terakhir</li>
                                @if($regPath !== '')
                                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="w-4 border-t-2 border-dashed border-gray-500"></span>Garis tren linear</li>
                                @endif
                            </ul>
                            <p aria-hidden="true" class="mt-2 text-[11px] font-medium text-gray-500">{{ $card['yLabel'] }}</p>
                            <div class="overflow-x-auto pb-1">
                                <div class="maritime-scatter-wrap min-w-[460px]">
                                    <div class="maritime-scatter-plot">
                                        @foreach($yScale['ticks'] as $tick)
                                            <span aria-hidden="true" class="absolute inset-x-0 h-px {{ $tick == 0 ? 'bg-gray-300' : 'bg-gray-100' }}" style="top: {{ $sy($tick) }}%"></span>
                                            <span aria-hidden="true" class="absolute right-[calc(100%+8px)] -translate-y-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="top: {{ $sy($tick) }}%">{{ MVH::fmt($tick, $yTickDecimals) }}</span>
                                        @endforeach
                                        @foreach($xScale['ticks'] as $tick)
                                            <span aria-hidden="true" class="absolute inset-y-0 w-px bg-gray-100" style="left: {{ $sx($tick) }}%"></span>
                                            <span aria-hidden="true" class="absolute top-[calc(100%+8px)] -translate-x-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="left: {{ $sx($tick) }}%">{{ MVH::fmt($tick, $xTickDecimals) }}</span>
                                        @endforeach
                                        @if($regPath !== '')
                                            <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="pointer-events-none absolute inset-0 h-full w-full overflow-visible">
                                                <path d="{{ $regPath }}" fill="none" stroke="#64748b" stroke-width="1.75" stroke-dasharray="6 4" vector-effect="non-scaling-stroke"/>
                                            </svg>
                                        @endif
                                        @foreach($points as $i => $pt)
                                            @php
                                                $isRecent = $i >= $recentStart;
                                                $extraNote = $card['extraType'] === 'scav_temp'
                                                    ? (($pt['scav_air_temp'] ?? null) !== null ? ' · Scav Temp ' . MVH::fmt($pt['scav_air_temp'], 0) . ' °C' : '')
                                                    : (($weather = $formatWeather($pt)) !== '' ? ' · ' . $weather : '');
                                            @endphp
                                            <span data-scatter-point="{{ $pt['date'] }}"
                                                  title="{{ MVH::day($pt['date']) }}: {{ $unit['label'] }} {{ MVH::fmt($pt['x'], 0) }} RPM, {{ $card['yShort'] }} {{ MVH::fmt($pt['y'], $card['yDecimals']) }} {{ $card['yUnit'] }} · Rasio {{ MVH::fmt($pt['ratio'], $ratioDisplayDecimals) }}{{ $extraNote }}"
                                                  style="left: {{ $sx($pt['x']) }}%; top: {{ $sy($pt['y']) }}%; background: {{ $isRecent ? $card['recentColor'] : $card['color'] }}; opacity: {{ $isRecent ? '1' : '0.7' }}"
                                                  class="absolute -translate-x-1/2 -translate-y-1/2 rounded-full {{ $isRecent ? 'z-10 h-2.5 w-2.5 ring-2 ring-gray-900/75' : 'h-2 w-2 ring-1 ring-white' }}"></span>
                                        @endforeach
                                        <span aria-hidden="true" class="absolute left-1/2 top-[calc(100%+28px)] -translate-x-1/2 whitespace-nowrap text-[11px] text-gray-500">{{ $unit['label'] }} (RPM)</span>
                                    </div>
                                </div>
                            </div>
                        </figure>

                        {{-- Daily Ratio Time Series directly below Scatter Plot --}}
                        <figure class="mt-5 border-t border-gray-100 pt-4" data-ratio-chart="{{ $cardKey }}-{{ $unitKey }}" aria-label="{{ $card['ratioTitle'] }} ({{ $unit['label'] }})">
                            <figcaption class="text-xs font-semibold text-gray-800">{{ $card['ratioTitle'] }} — {{ $unit['label'] }} ({{ $card['ratioUnit'] }})</figcaption>
                            <ul aria-label="Keterangan grafik rasio harian" class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600">
                                <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-0.5 w-4 rounded" style="background: {{ $card['color'] }}"></span>Rasio harian ({{ $card['ratioFormula'] }})</li>
                                <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="w-4 border-t border-dashed border-gray-500"></span>Median periode {{ MVH::fmt($series['ratio_median'], $ratioDisplayDecimals) }}</li>
                            </ul>
                            <div class="mt-2 overflow-x-auto pb-1">
                                <div class="maritime-daily-wrap" style="min-width: {{ $dailyMinWidth }}px">
                                    <div class="maritime-daily-plot">
                                        <span aria-hidden="true" class="absolute -top-7 right-[calc(100%+8px)] whitespace-nowrap text-[11px] font-medium text-gray-500">{{ $card['ratioUnit'] }}</span>
                                        <span aria-hidden="true" class="absolute right-[calc(100%+8px)] top-[calc(100%+10px)] text-[11px] leading-[15px] text-gray-500">Tanggal</span>
                                        @foreach($ratioScale['ticks'] as $tick)
                                            <span aria-hidden="true" class="absolute inset-x-0 h-px bg-gray-100" style="top: {{ $rTop($tick) }}%"></span>
                                            <span aria-hidden="true" class="absolute right-[calc(100%+8px)] -translate-y-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="top: {{ $rTop($tick) }}%">{{ MVH::fmt($tick, $ratioTickDecimals) }}</span>
                                        @endforeach
                                        <span aria-hidden="true" class="absolute inset-x-0 border-t border-dashed border-gray-400" style="top: {{ $rTop($series['ratio_median']) }}%"></span>
                                        <span aria-hidden="true" class="absolute left-[calc(100%+8px)] w-24 -translate-y-1/2 text-[11px] leading-tight text-gray-600 max-sm:hidden" style="top: {{ $rTop($series['ratio_median']) }}%">median<br><strong class="font-semibold tabular-nums text-gray-900">{{ MVH::fmt($series['ratio_median'], $ratioDisplayDecimals) }}</strong></span>
                                        @if($ratioLine !== '' && $pointCount >= 2)
                                            <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="pointer-events-none absolute inset-0 h-full w-full overflow-visible">
                                                <path d="{{ $ratioLine }}" fill="none" stroke="{{ $card['color'] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                            </svg>
                                        @endif
                                        @foreach($points as $i => $pt)
                                            <span data-ratio-point="{{ $pt['date'] }}" data-ratio-value="{{ MVH::fmt($pt['ratio'], $ratioDisplayDecimals) }}"
                                                  title="{{ MVH::day($pt['date']) }}: rasio {{ MVH::fmt($pt['ratio'], $ratioDisplayDecimals) }} ({{ MVH::fmt($pt['y'], $card['yDecimals']) }} {{ $card['yUnit'] }} ÷ {{ MVH::fmt($pt['x'], 0) }} RPM)"
                                                  style="left: {{ $rLeft($i) }}%; top: {{ $rTop($pt['ratio']) }}%; background: {{ $card['color'] }}"
                                                  class="absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white"></span>
                                        @endforeach
                                        @foreach($dateTickIndices as $idx)
                                            @php $tickDate = $points[$idx]['date']; @endphp
                                            <span aria-hidden="true" class="absolute top-[calc(100%+10px)] flex -translate-x-1/2 flex-col items-center whitespace-nowrap text-[11px] leading-[15px] text-gray-600" style="left: {{ $rLeft($idx) }}%">
                                                <span>{{ $shortDay($tickDate) }}</span>
                                                <span class="text-[10px] text-gray-400">{{ $idx === $dateTickIndices[0] || substr($tickDate, 0, 4) !== substr($points[$dateTickIndices[0]]['date'], 0, 4) ? substr($tickDate, 0, 4) : ' ' }}</span>
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </figure>
                    </div>
                @endforeach
            </div>

            <div data-engine-view="tabel" hidden class="space-y-6">
                @foreach($card['units'] as $unitKey => $unit)
                    @php
                        $series = $unit['series'];
                        $ratios = array_column($series['points'], 'ratio');
                        $ratioScale = ChartScale::ticks(min($series['ratio_median'], ...$ratios), max($series['ratio_median'], ...$ratios), 4);
                        $ratioDecimals = max(ChartScale::decimalsForTicks($ratioScale['ticks'], 7), $series['ratio_median'] < 0.001 ? 6 : 4);
                    @endphp
                    <div>
                        <h3 class="mb-2 text-xs font-semibold text-gray-700">{{ $unit['label'] }} — {{ $series['reports'] }} laporan</h3>
                        <div tabindex="0" role="region" aria-label="Tabel {{ $card['title'] }} {{ $unit['label'] }}" class="overflow-x-auto rounded-lg border border-gray-200">
                            <table class="w-full min-w-[600px] text-left text-sm tabular-nums">
                                <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600">
                                    <tr>
                                        <th class="p-2.5">Tanggal</th>
                                        <th class="p-2.5 text-right">{{ $unit['label'] }} (RPM)</th>
                                        <th class="p-2.5 text-right">{{ $card['yLabel'] }}</th>
                                        <th class="p-2.5 text-right">Rasio ({{ $card['ratioUnit'] }})</th>
                                        <th class="p-2.5 {{ $card['extraType'] === 'scav_temp' ? 'text-right' : '' }}">{{ $card['extraCol'] }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach(array_reverse($series['points']) as $pt)
                                        <tr class="hover:bg-gray-50/80">
                                            <td class="p-2.5 whitespace-nowrap">{{ MVH::day($pt['date']) }}</td>
                                            <td class="p-2.5 text-right">{{ MVH::fmt($pt['x'], 0) }}</td>
                                            <td class="p-2.5 text-right">{{ MVH::fmt($pt['y'], $card['yDecimals']) }}</td>
                                            <td class="p-2.5 text-right font-semibold text-gray-900">{{ MVH::fmt($pt['ratio'], $ratioDecimals) }}</td>
                                            <td class="p-2.5 {{ $card['extraType'] === 'scav_temp' ? 'text-right' : 'text-xs text-gray-600' }}">
                                                @if($card['extraType'] === 'scav_temp')
                                                    {{ ($pt['scav_air_temp'] ?? null) === null ? '—' : MVH::fmt($pt['scav_air_temp'], 0) }}
                                                @else
                                                    {{ $formatWeather($pt) ?: '—' }}
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endforeach

@if($exhaust !== null)
    @php
        $exPoints = $exhaust['points'];
        $exCount = count($exPoints);
        $exDates = array_column($exPoints, 'date');
        $exScale = ChartScale::ticks($exhaust['overall_min'], $exhaust['overall_max'], 4);
        $exTickDecimals = ChartScale::decimalsForTicks($exScale['ticks']);
        $exTop = static fn (float $value): float => round(100 - ChartScale::share($value, $exScale['lo'], $exScale['hi']), 2);
        $exLeft = static fn (int $i): float => $exCount === 1 ? 50.0 : round(($i + 0.5) / $exCount * 100, 2);

        $maxCoords = array_map(static fn (array $pt, int $i): array => [$exLeft($i), $exTop($pt['max'])], $exPoints, array_keys($exPoints));
        $minCoords = array_map(static fn (array $pt, int $i): array => [$exLeft($i), $exTop($pt['min'])], $exPoints, array_keys($exPoints));
        $maxLine = ChartScale::path($maxCoords);
        $minLine = ChartScale::path($minCoords);
        $bandArea = ChartScale::areaPath($maxCoords, $minCoords);

        $exMinWidth = max(560, $exCount * 18);
        $exDateTickIndices = ChartScale::dateTicks($exDates, min(14, max(6, intdiv($exMinWidth, 95))));
    @endphp
    <section id="me-exhaust-temp" aria-labelledby="me-exhaust-temp-title" class="rounded-lg border border-gray-200 bg-white" data-engine-chart="exhaust-temp">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
            <div class="flex flex-wrap items-baseline gap-2">
                <h2 id="me-exhaust-temp-title" class="text-sm font-semibold text-gray-900">Tren M/E Exhaust Temp</h2>
                <span class="text-xs text-gray-500">suhu gas buang unit M/E terendah &amp; tertinggi (°C) per hari dari laporan At Sea</span>
            </div>
            <div class="flex items-center gap-2 print:hidden">
                <div role="group" aria-label="Tampilan tren M/E Exhaust Temp" class="inline-flex gap-0.5 rounded-md border border-gray-200 bg-gray-100 p-0.5">
                    <button type="button" data-engine-toggle="grafik" aria-pressed="true" class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Grafik</button>
                    <button type="button" data-engine-toggle="tabel" aria-pressed="false" class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Tabel</button>
                </div>
                <details class="relative" data-calc="exhaust-temp">
                    <summary class="{{ MVH::INFO_BTN_SUMMARY_CLASS }}" title="Info perhitungan M/E Exhaust Temp">
                        {{ MVH::infoIcon() }}<span class="sr-only">Info perhitungan M/E Exhaust Temp</span>
                    </summary>
                    <ul class="{{ MVH::POPOVER_PANEL_CLASS }} list-disc space-y-1.5 pl-6">
                        <li>Diambil dari laporan suhu gas buang unit M/E harian (format terendah/tertinggi, misalnya 390/420 °C) pada laporan At Sea.</li>
                        <li>Garis merah adalah suhu silinder tertinggi (Max), garis biru adalah suhu terendah (Min), dan pita di antaranya menunjukkan selisih (<em>spread</em>) antar silinder.</li>
                        <li>Kenaikan tren suhu atau melebarnya selisih Max − Min dapat menandakan pembakaran tidak seimbang, beban berat, atau <em>air cooler</em> kotor.</li>
                    </ul>
                </details>
            </div>
        </div>

        <div class="p-5">
            <dl class="grid grid-cols-2 gap-3 pb-4 border-b border-gray-100 sm:grid-cols-4">
                <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                    <dt class="text-xs text-gray-500">Median Max</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-exhaust-max-median>{{ MVH::fmt($exhaust['max_median'], 0) }} <span class="text-xs font-normal text-gray-500">°C</span></dd>
                </div>
                <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                    <dt class="text-xs text-gray-500">Median Min</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-exhaust-min-median>{{ MVH::fmt($exhaust['min_median'], 0) }} <span class="text-xs font-normal text-gray-500">°C</span></dd>
                </div>
                <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                    <dt class="text-xs text-gray-500">Median spread (Max − Min)</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-exhaust-spread-median>{{ MVH::fmt($exhaust['spread_median'], 0) }} <span class="text-xs font-normal text-gray-500">°C (maks {{ MVH::fmt($exhaust['spread_max'], 0) }})</span></dd>
                </div>
                <div class="rounded-md border border-gray-200 bg-gray-50/60 px-3.5 py-2.5">
                    <dt class="text-xs text-gray-500">Laporan terpakai</dt>
                    <dd class="mt-0.5 text-lg font-bold tabular-nums text-gray-900" data-exhaust-reports>{{ MVH::fmt($exhaust['reports'], 0) }} <span class="text-xs font-normal text-gray-500">laporan</span></dd>
                </div>
            </dl>

            <div data-engine-view="grafik">
                <ul aria-label="Keterangan grafik M/E Exhaust Temp" class="mt-3.5 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-600">
                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-0.5 w-4 rounded bg-red-600"></span>Max harian (median {{ MVH::fmt($exhaust['max_median'], 0) }} °C)</li>
                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-0.5 w-4 rounded bg-sky-600"></span>Min harian (median {{ MVH::fmt($exhaust['min_median'], 0) }} °C)</li>
                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-4 rounded-sm bg-red-600/15"></span>Rentang Min–Max (spread)</li>
                </ul>
                <div class="mt-2 overflow-x-auto pb-1">
                    <div class="maritime-daily-wrap" style="min-width: {{ $exMinWidth }}px">
                        <div class="maritime-daily-plot">
                            <span aria-hidden="true" class="absolute -top-7 right-[calc(100%+8px)] whitespace-nowrap text-[11px] font-medium text-gray-500">Suhu (°C)</span>
                            <span aria-hidden="true" class="absolute right-[calc(100%+8px)] top-[calc(100%+10px)] text-[11px] leading-[15px] text-gray-500">Tanggal</span>
                            @foreach($exScale['ticks'] as $tick)
                                <span aria-hidden="true" class="absolute inset-x-0 h-px bg-gray-100" style="top: {{ $exTop($tick) }}%"></span>
                                <span aria-hidden="true" class="absolute right-[calc(100%+8px)] -translate-y-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="top: {{ $exTop($tick) }}%">{{ MVH::fmt($tick, $exTickDecimals) }}°</span>
                            @endforeach
                            <span aria-hidden="true" class="absolute inset-x-0 border-t border-dashed border-red-300" style="top: {{ $exTop($exhaust['max_median']) }}%"></span>
                            <span aria-hidden="true" class="absolute inset-x-0 border-t border-dashed border-sky-300" style="top: {{ $exTop($exhaust['min_median']) }}%"></span>
                            <span aria-hidden="true" class="absolute left-[calc(100%+8px)] w-24 -translate-y-1/2 text-[11px] leading-tight text-red-700 max-sm:hidden" style="top: {{ $exTop($exhaust['max_median']) }}%">med. max <strong class="font-semibold tabular-nums">{{ MVH::fmt($exhaust['max_median'], 0) }}°</strong></span>
                            @if(abs($exTop($exhaust['min_median']) - $exTop($exhaust['max_median'])) >= 9)
                                <span aria-hidden="true" class="absolute left-[calc(100%+8px)] w-24 -translate-y-1/2 text-[11px] leading-tight text-sky-700 max-sm:hidden" style="top: {{ $exTop($exhaust['min_median']) }}%">med. min <strong class="font-semibold tabular-nums">{{ MVH::fmt($exhaust['min_median'], 0) }}°</strong></span>
                            @endif
                            @if($exCount >= 2)
                                <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="pointer-events-none absolute inset-0 h-full w-full overflow-visible">
                                    @if($bandArea !== '')
                                        <path d="{{ $bandArea }}" fill="rgba(220,38,38,0.10)" stroke="none"/>
                                    @endif
                                    <path d="{{ $maxLine }}" fill="none" stroke="#dc2626" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                    <path d="{{ $minLine }}" fill="none" stroke="#0284c7" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                </svg>
                            @endif
                            @foreach($exPoints as $i => $pt)
                                @php
                                    $ctx = array_filter([
                                        $pt['load'] !== null ? 'M/E Load ' . MVH::fmt($pt['load'], 0) . '%' : null,
                                        $pt['tc1_rpm'] !== null ? 'T/C 1 ' . MVH::fmt($pt['tc1_rpm'], 0) . ' RPM' : null,
                                        $pt['tc2_rpm'] !== null ? 'T/C 2 ' . MVH::fmt($pt['tc2_rpm'], 0) . ' RPM' : null,
                                    ]);
                                    $tip = MVH::day($pt['date']) . ': ' . MVH::fmt($pt['min'], 0) . '–' . MVH::fmt($pt['max'], 0) . ' °C (spread ' . MVH::fmt($pt['spread'], 0) . ' °C)' . ($ctx !== [] ? ' · ' . implode(' · ', $ctx) : '');
                                @endphp
                                <span data-exhaust-max-point="{{ $pt['date'] }}" title="{{ $tip }}"
                                      style="left: {{ $exLeft($i) }}%; top: {{ $exTop($pt['max']) }}%; background: #dc2626"
                                      class="absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white"></span>
                                <span data-exhaust-min-point="{{ $pt['date'] }}" title="{{ $tip }}"
                                      style="left: {{ $exLeft($i) }}%; top: {{ $exTop($pt['min']) }}%; background: #0284c7"
                                      class="absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white"></span>
                            @endforeach
                            @foreach($exDateTickIndices as $idx)
                                @php $tickDate = $exPoints[$idx]['date']; @endphp
                                <span aria-hidden="true" class="absolute top-[calc(100%+10px)] flex -translate-x-1/2 flex-col items-center whitespace-nowrap text-[11px] leading-[15px] text-gray-600" style="left: {{ $exLeft($idx) }}%">
                                    <span>{{ $shortDay($tickDate) }}</span>
                                    <span class="text-[10px] text-gray-400">{{ $idx === $exDateTickIndices[0] || substr($tickDate, 0, 4) !== substr($exPoints[$exDateTickIndices[0]]['date'], 0, 4) ? substr($tickDate, 0, 4) : ' ' }}</span>
                                </span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div data-engine-view="tabel" hidden tabindex="0" role="region" aria-label="Tabel M/E Exhaust Temp harian" class="mt-3.5 overflow-x-auto rounded-lg border border-gray-200">
                <table class="w-full min-w-[640px] text-left text-sm tabular-nums">
                    <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="p-2.5">Tanggal</th>
                            <th class="p-2.5">Sumber</th>
                            <th class="p-2.5 text-right">Min (°C)</th>
                            <th class="p-2.5 text-right">Max (°C)</th>
                            <th class="p-2.5 text-right">Spread (°C)</th>
                            <th class="p-2.5 text-right">M/E Load (%)</th>
                            <th class="p-2.5 text-right">T/C 1 (RPM)</th>
                            @if($exhaust['has_tc2'])
                                <th class="p-2.5 text-right">T/C 2 (RPM)</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach(array_reverse($exPoints) as $pt)
                            <tr class="hover:bg-gray-50/80">
                                <td class="p-2.5 whitespace-nowrap">{{ MVH::day($pt['date']) }}</td>
                                <td class="p-2.5 font-mono text-xs text-gray-600">{{ $pt['raw'] ?? '—' }}</td>
                                <td class="p-2.5 text-right text-sky-800">{{ MVH::fmt($pt['min'], 0) }}</td>
                                <td class="p-2.5 text-right font-semibold text-red-700">{{ MVH::fmt($pt['max'], 0) }}</td>
                                <td class="p-2.5 text-right">{{ MVH::fmt($pt['spread'], 0) }}</td>
                                <td class="p-2.5 text-right">{{ $pt['load'] === null ? '—' : MVH::fmt($pt['load'], 1) }}</td>
                                <td class="p-2.5 text-right">{{ $pt['tc1_rpm'] === null ? '—' : MVH::fmt($pt['tc1_rpm'], 0) }}</td>
                                @if($exhaust['has_tc2'])
                                    <td class="p-2.5 text-right">{{ $pt['tc2_rpm'] === null ? '—' : MVH::fmt($pt['tc2_rpm'], 0) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endif
