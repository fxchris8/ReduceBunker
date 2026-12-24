@props([
    'vessel',
    'vesselId',
    'evidence',
    'start',
    'end',
    'period',
    'fleetFilter' => null,
    'hsdSources' => null,
])

@php
    use App\Services\ChartScale;
    use App\Services\FuelRates;
    use App\Services\VesselEvidence;
    use App\Support\MaritimeViewHelper as MVH;

    $h = $vessel['headline'];
    $meType = FuelRates::meFuel($h['rates']);
    $hsdVessel = MVH::isHsdOnly($h['rates']);
    $colors = MVH::fuelColors();
    $routeTest = $evidence['routes'] === null ? 'kurang' : ($evidence['routes']['p'] < 0.05 ? 'nyata' : 'belum-terbukti');
    $routePeerBenchmarks = $vessel['peer_comparison']['route_benchmarks'] ?? [];
    $peerRouteLink = static fn (string $peerId): string => route('report.analysis', ['vessel_id' => $peerId] + $period + array_filter(['fleet' => $fleetFilter]));
    $fmtSignedPct = static fn (?float $val, int $dec = 1): string => $val === null ? '—' : (($val >= 0 ? '+' : '−') . MVH::fmt(abs($val), $dec) . '%');

    $hasSelfRouteChart = (bool) ($evidence['routes'] && ($h['rates']['per_nm']['me'] ?? null));
    $peerChartRoutes = collect($vessel['routes'])
        ->map(static function (array $route) use ($routePeerBenchmarks, $hsdVessel): ?array {
            $key = ($route['origin'] ?? '') . '|' . ($route['destination'] ?? '');
            $rb = $routePeerBenchmarks[$key] ?? null;
            if ($rb === null || ($rb['peer_median'] ?? null) === null || ($rb['diff_pct'] ?? null) === null) {
                return null;
            }

            return [
                'key' => $key,
                'name' => MVH::routeName($route),
                'passages' => $route['passages'],
                'rate' => (float) $rb['self_me_nm'],
                'median' => (float) $rb['peer_median'],
                'diff' => (float) $rb['diff_pct'],
                'is_high' => !empty($rb['is_high']),
                'peer_count' => (int) $rb['peer_count'],
                'peer_ids' => $rb['peer_ids'] ?? [],
                'split' => MVH::meSplit($route['rates']['per_nm'], $hsdVessel),
            ];
        })
        ->filter()
        ->take(6)
        ->sortByDesc('diff')
        ->values();
    $hasPeerRouteChart = $peerChartRoutes->isNotEmpty();
@endphp

{{-- 7. Rute yang Dilayari --}}
<section id="rute" class="rounded-lg border border-gray-200 bg-white" aria-labelledby="routes-title">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
        <div class="flex flex-wrap items-baseline gap-2">
            <h2 id="routes-title" class="text-sm font-semibold text-gray-900">Rute yang dilayari</h2>
            <span class="text-xs text-gray-500">{{ MVH::fmt($h['routes'], 0) }} rute · {{ MVH::fmt($h['passages'], 0) }} pelayaran @if(count($vessel['routes']) > 10)<span class="hidden print:inline" data-routes-print-note> · menampilkan 10 rute teratas</span>@endif</span>
        </div>
        <details class="relative print:hidden" data-calc="routes">
            <summary class="{{ MVH::INFO_BTN_SUMMARY_CLASS }}" title="Metodologi perhitungan dan perbandingan rute">{{ MVH::infoIcon() }}<span class="sr-only">Metodologi perhitungan dan perbandingan rute</span></summary>
            <ul class="{{ MVH::POPOVER_PANEL_CLASS }} list-disc space-y-2 pl-6">
                <li><strong>Median per pelayaran:</strong> Dihitung hanya dari pelayaran utuh yang tidak terpotong batas periode maupun jeda laporan.</li>
                <li data-route-test="{{ $routeTest }}">@if($routeTest === 'kurang')
                        <strong>Perbandingan antar-rute (internal):</strong> Rute belum bisa dibandingkan. Perlu sedikitnya 2 rute yang masing-masing punya 2 pelayaran ≥ 6 jam dengan BBM dan jarak yang sah.
                    @else
                        <strong>Perbandingan terhadap rata-rata kapal:</strong> Membandingkan konsumsi BBM M/E per NM setiap rute terhadap rata-rata keseluruhan kapal ini. Rentang antara rute tertinggi dan terendah sebesar {{ MVH::fmt($evidence['routes']['spread_pct'], 0) }}% {{ $routeTest === 'nyata' ? 'terbukti signifikan secara statistik dibandingkan' : 'masih berada dalam rentang' }} variasi naik-turun antar-pelayaran pada rute yang sama.
                    @endif</li>
                <li><strong>Perbandingan terhadap kapal spesifikasi serupa:</strong> Membandingkan BBM M/E per NM kapal ini dengan median kapal lain berdaya mesin (kW) dan DWT dalam rentang ±10% serta jenis bahan bakar utama sama pada <em>rute yang sama</em>. Memerlukan minimal {{ VesselEvidence::MIN_PEER_ROUTE_REPORTS }} laporan sah per kapal pada rute tersebut; ditandai peringatan bila lebih boros ≥ +{{ (int) VesselEvidence::FLEET_SEA_MARGIN_PCT }}%.</li>
            </ul>
        </details>
    </div>

    @if($hasSelfRouteChart || $hasPeerRouteChart)
        @php
            $chartCols = 'grid grid-cols-[12rem_minmax(0,1fr)_9.5rem] gap-x-5';
        @endphp
        <figure class="mx-5 mt-4 overflow-hidden rounded-lg border border-gray-200 bg-gray-50/40 p-4">
            @if($hasSelfRouteChart && $hasPeerRouteChart)
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-gray-200/80 pb-2.5 print:hidden">
                    <span class="text-xs font-medium text-gray-600">Acuan perbandingan BBM M/E per NM:</span>
                    <div role="group" aria-label="Mode perbandingan rute" class="inline-flex gap-0.5 rounded-md border border-gray-200 bg-gray-100 p-0.5">
                        <button type="button" data-route-compare-toggle="self" aria-pressed="true"
                                title="Bandingkan konsumsi BBM M/E per NM tiap rute terhadap rata-rata keseluruhan kapal ini"
                                class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Rata-rata kapal ini</button>
                        <button type="button" data-route-compare-toggle="peer" aria-pressed="false"
                                title="Bandingkan konsumsi BBM M/E per NM tiap rute terhadap median kapal spesifikasi serupa (kW &amp; DWT ±10%) pada rute yang sama"
                                class="min-h-[30px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Kapal serupa ({{ $peerChartRoutes->count() }} rute)</button>
                    </div>
                </div>
            @endif

            @if($hasSelfRouteChart)
                @php
                    $vesselRate = $h['rates']['per_nm']['me'];
                    $tested = collect($evidence['routes']['routes'])->keyBy('route');
                    $picked = collect($vessel['routes'])->filter(static fn (array $route): bool => $tested->has(MVH::routeName($route)))->take(6);
                    $skipped = collect($vessel['routes'])->take($picked->keys()->last() + 1)->map([MVH::class, 'routeName'])->reject(static fn (string $name): bool => $tested->has($name));
                    $chartRoutes = $picked->map(static fn (array $route): array => [
                        'name' => MVH::routeName($route),
                        'passages' => $route['passages'],
                        'rate' => $route['rates']['per_nm']['me'],
                        'split' => MVH::meSplit($route['rates']['per_nm'], $hsdVessel),
                        'each' => $tested[MVH::routeName($route)]['rates'],
                        'diff' => 100 * ($route['rates']['per_nm']['me'] / $vesselRate - 1),
                    ])->sortByDesc('rate')->values();
                    [$top, $bottom] = [$chartRoutes->first(), $chartRoutes->last()];
                    $diffSpan = max(10, 1.4 * $chartRoutes->max(static fn (array $route): float => abs($route['diff'])));
                    $diffScale = ChartScale::ticks(-$diffSpan, $diffSpan);
                    $diffX = static fn (float $diff): float => round(ChartScale::share($diff, $diffScale['lo'], $diffScale['hi']), 2);
                @endphp
                <div data-route-compare-panel="self">
                    <figcaption class="space-y-1">
                        <span class="block text-sm font-semibold text-gray-900">BBM M/E per NM per rute, dibanding rata-rata kapal · {{ $chartRoutes->count() }} rute{{ $tested->count() > $chartRoutes->count() ? ' tersering' : '' }}</span>
                        <span class="block text-xs text-gray-600" data-route-caption>@if($routeTest === 'nyata')
                                <strong>{{ $top['name'] }}</strong> paling boros ({{ MVH::fmt($top['rate']) }} L/NM) dan <strong>{{ $bottom['name'] }}</strong> paling hemat ({{ MVH::fmt($bottom['rate']) }} L/NM).
                            @elseif($top['rate'] / $bottom['rate'] - 1 < 0.05)
                                {{ [2 => 'Kedua', 3 => 'Ketiga', 4 => 'Keempat', 5 => 'Kelima', 6 => 'Keenam'][$chartRoutes->count()] }} rute hampir sama, {{ MVH::fmt($bottom['rate']) === MVH::fmt($top['rate']) ? 'sekitar ' . MVH::fmt($top['rate']) : MVH::fmt($bottom['rate']) . '–' . MVH::fmt($top['rate']) }} L/NM.
                            @else
                                <strong>{{ $top['name'] }}</strong> paling boros ({{ MVH::fmt($top['rate']) }} L/NM) dan <strong>{{ $bottom['name'] }}</strong> paling hemat ({{ MVH::fmt($bottom['rate']) }} L/NM). Selisih ini masih sebesar naik-turun antarpelayaran di rute yang sama.
                            @endif</span>
                    </figcaption>
                    <div class="mt-2 overflow-x-auto" tabindex="0" role="region" aria-label="Grafik BBM M/E per NM tiap rute dibanding rata-rata kapal {{ MVH::fmt($vesselRate) }} L/NM"><div class="min-w-[640px] pr-2">
                        <div class="{{ $chartCols }} h-7 text-[11px] text-gray-500" aria-hidden="true">
                            <span data-axis="route-y" class="self-end pb-1.5 text-right font-medium">Rute</span>
                            <span class="relative block">
                                <span class="absolute bottom-1.5 left-0">← lebih hemat</span>
                                <span class="absolute bottom-1.5 right-0">lebih boros →</span>
                                <span class="absolute bottom-0 left-1/2 h-1.5 w-0.5 -translate-x-1/2 bg-gray-600"></span>
                                <span class="absolute bottom-1.5 left-1/2 -translate-x-1/2 whitespace-nowrap rounded bg-white px-2 font-semibold text-gray-900">Rata-rata kapal {{ MVH::fmt($vesselRate) }} L/NM</span>
                            </span>
                            <span></span>
                        </div>
                        @foreach($chartRoutes as $route)
                            @php
                                $x = $diffX($route['diff']);
                                $left = $route['diff'] <= -0.05;
                                $said = abs($route['diff']) < 0.05 ? 'sama dengan rata-rata kapal' : MVH::fmt(abs($route['diff'])) . '% lebih ' . ($route['diff'] > 0 ? 'boros' : 'hemat') . ' dari rata-rata kapal';
                                $splitSuffix = $route['split'] !== '' ? ' (' . $route['split'] . ')' : '';
                                $selfTooltip = $route['name']
                                    . "\nKonsumsi M/E: " . MVH::fmt($route['rate']) . ' L/NM' . $splitSuffix
                                    . "\nPerbandingan: " . ucfirst($said) . ' (' . MVH::fmt($vesselRate) . ' L/NM)'
                                    . "\nSampel: " . $route['passages'] . ' pelayaran (satu pelayaran terendah ' . MVH::fmt(min($route['each'])) . ', tertinggi ' . MVH::fmt(max($route['each'])) . ' L/NM)';
                            @endphp
                            <div class="{{ $chartCols }} h-[44px] items-center" data-route-row="{{ $route['name'] }}"
                                 title="{{ $selfTooltip }}">
                                <span class="min-w-0 text-right leading-tight"><span class="block truncate text-xs font-medium text-gray-800">{{ $route['name'] }}</span><span class="block text-[11px] text-gray-500">{{ $route['passages'] }} pelayaran</span></span>
                                <span class="relative block h-full" aria-hidden="true">
                                    @foreach($diffScale['ticks'] as $tick)<span class="absolute inset-y-0 {{ $tick == 0 ? 'w-0.5 -translate-x-1/2 bg-gray-600' : 'w-px bg-gray-200/70' }}" style="left: {{ $diffX($tick) }}%"></span>@endforeach
                                    <span class="absolute top-1/2 h-0.5 -translate-y-1/2 bg-sky-600/70" style="left: {{ min($x, 50) }}%; width: {{ abs($x - 50) }}%"></span>
                                    <span class="absolute top-1/2 h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-sky-700 ring-[3px] ring-white" style="left: {{ $x }}%"></span>
                                    <span class="absolute top-1/2 -translate-y-1/2 {{ $left ? '-translate-x-full' : '' }} whitespace-nowrap text-xs font-semibold tabular-nums text-gray-900" style="left: calc({{ $x }}% {{ $left ? '-' : '+' }} 12px)">{{ abs($route['diff']) < 0.05 ? 'sama' : ($route['diff'] > 0 ? '+' : '−') . MVH::fmt(abs($route['diff'])) . '%' }}</span>
                                </span>
                                <span class="whitespace-nowrap leading-tight"><span class="block text-xs text-gray-900"><strong class="font-semibold tabular-nums">{{ MVH::fmt($route['rate']) }}</strong> L/NM</span><span class="block text-[11px] text-gray-500" data-route-split>{{ $route['split'] }}</span><span class="sr-only">{{ $said }}</span></span>
                            </div>
                        @endforeach
                        <div class="{{ $chartCols }} h-[24px]" aria-hidden="true">
                            <span></span>
                            <span class="relative block">@foreach($diffScale['ticks'] as $tick)<span class="absolute top-1 -translate-x-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="left: {{ $diffX($tick) }}%">{{ $tick == 0 ? '0' : ($tick > 0 ? '+' : '−') . MVH::fmt(abs($tick), 0) . '%' }}</span>@endforeach</span>
                            <span></span>
                        </div>
                        <div class="{{ $chartCols }} h-5" aria-hidden="true">
                            <span></span>
                            <span data-axis="route-x" class="text-center text-[11px] text-gray-500">Selisih BBM M/E per NM dari rata-rata kapal (%)</span>
                            <span></span>
                        </div>
                    </div></div>
                    @if($skipped->isNotEmpty())<p class="mt-1.5 text-xs text-gray-500" data-route-skipped>{{ $skipped->implode(', ') }} tidak digambar karena belum punya 2 pelayaran ≥ 6 jam dengan BBM dan jarak yang sah.</p>@endif
                </div>
            @endif

            @if($hasPeerRouteChart)
                @php
                    $peerDiffSpan = max(10, 1.4 * $peerChartRoutes->max(static fn (array $route): float => abs($route['diff'])));
                    $peerDiffScale = ChartScale::ticks(-$peerDiffSpan, $peerDiffSpan);
                    $peerDiffX = static fn (float $diff): float => round(ChartScale::share($diff, $peerDiffScale['lo'], $peerDiffScale['hi']), 2);
                    $peerTop = $peerChartRoutes->first();
                    $peerBottom = $peerChartRoutes->last();
                @endphp
                <div data-route-compare-panel="peer" @if($hasSelfRouteChart) hidden @endif>
                    <figcaption class="space-y-1">
                        <span class="block text-sm font-semibold text-gray-900">BBM M/E per NM per rute, dibanding kapal spesifikasi serupa · {{ $peerChartRoutes->count() }} rute</span>
                        <span class="block text-xs text-gray-600" data-route-peer-caption>
                            Acuan: median kapal spesifikasi serupa (kW &amp; DWT ±10%, bahan bakar utama {{ strtoupper($meType) }}) pada rute yang sama.
                            @if($peerChartRoutes->count() >= 2)
                                Deviasi tertinggi pada <strong>{{ $peerTop['name'] }}</strong> ({{ $fmtSignedPct($peerTop['diff'], 1) }} vs median {{ MVH::fmt($peerTop['median'], 1) }} L/NM) dan terendah pada <strong>{{ $peerBottom['name'] }}</strong> ({{ $fmtSignedPct($peerBottom['diff'], 1) }} vs median {{ MVH::fmt($peerBottom['median'], 1) }} L/NM).
                            @else
                                @php
                                    $peerDir = abs($peerTop['diff']) < 0.05 ? 'setara dengan' : ($peerTop['diff'] > 0 ? 'lebih boros dari' : 'lebih hemat dari');
                                @endphp
                                Pada <strong>{{ $peerTop['name'] }}</strong>, konsumsi kapal ini sebesar <strong>{{ MVH::fmt($peerTop['rate'], 1) }} L/NM</strong> ({{ $fmtSignedPct($peerTop['diff'], 1) }}, {{ $peerDir }} median {{ MVH::fmt($peerTop['median'], 1) }} L/NM).
                            @endif
                        </span>
                    </figcaption>
                    <div class="mt-2 overflow-x-auto" tabindex="0" role="region" aria-label="Grafik BBM M/E per NM tiap rute dibanding median kapal spesifikasi serupa pada rute yang sama"><div class="min-w-[640px] pr-2">
                        <div class="{{ $chartCols }} h-7 text-[11px] text-gray-500" aria-hidden="true">
                            <span class="self-end pb-1.5 text-right font-medium">Rute</span>
                            <span class="relative block">
                                <span class="absolute bottom-1.5 left-0">← lebih hemat</span>
                                <span class="absolute bottom-1.5 right-0">lebih boros →</span>
                                <span class="absolute bottom-0 left-1/2 h-1.5 w-0.5 -translate-x-1/2 bg-gray-600"></span>
                                <span class="absolute bottom-1.5 left-1/2 -translate-x-1/2 whitespace-nowrap rounded bg-white px-2 font-semibold text-gray-900">Median kapal serupa (rute sama)</span>
                            </span>
                            <span></span>
                        </div>
                        @foreach($peerChartRoutes as $route)
                            @php
                                $px = $peerDiffX($route['diff']);
                                $pLeft = $route['diff'] <= -0.05;
                                $pSaid = abs($route['diff']) < 0.05 ? 'setara dengan median kapal serupa' : MVH::fmt(abs($route['diff'])) . '% lebih ' . ($route['diff'] > 0 ? 'boros' : 'hemat') . ' dari median kapal serupa';
                                $pBarClass = $route['is_high'] ? 'bg-orange-500/80' : 'bg-sky-600/70';
                                $pDotClass = $route['is_high'] ? 'bg-orange-600' : 'bg-sky-700';
                                $pTextClass = $route['is_high'] ? 'text-orange-800' : 'text-gray-900';
                                $peerTooltip = $route['name']
                                    . "\nKapal ini: " . MVH::fmt($route['rate'], 1) . ' L/NM · Median serupa: ' . MVH::fmt($route['median'], 1) . ' L/NM'
                                    . "\nSelisih: " . (abs($route['diff']) < 0.05 ? 'Setara dengan median kapal serupa' : $fmtSignedPct($route['diff'], 1) . ' (' . $pSaid . ')')
                                    . "\nKelompok median: " . $route['peer_count'] . ' kapal (pembanding lain: ' . implode(', ', $route['peer_ids']) . ')'
                                    . ($route['is_high'] ? "\nPeringatan: Melebihi ambang batas ≥ +" . (int) VesselEvidence::FLEET_SEA_MARGIN_PCT . '% dari median' : '');
                            @endphp
                            <div class="{{ $chartCols }} h-[44px] items-center" data-route-peer-row="{{ $route['name'] }}"
                                 title="{{ $peerTooltip }}">
                                <span class="min-w-0 text-right leading-tight">
                                    <span class="block truncate text-xs font-medium text-gray-800">{{ $route['name'] }}</span>
                                    <span class="block truncate text-[11px] text-gray-500">Pembanding: <span class="font-mono">{{ implode(', ', $route['peer_ids']) }}</span></span>
                                </span>
                                <span class="relative block h-full" aria-hidden="true">
                                    @foreach($peerDiffScale['ticks'] as $tick)<span class="absolute inset-y-0 {{ $tick == 0 ? 'w-0.5 -translate-x-1/2 bg-gray-600' : 'w-px bg-gray-200/70' }}" style="left: {{ $peerDiffX($tick) }}%"></span>@endforeach
                                    <span class="absolute top-1/2 h-0.5 -translate-y-1/2 {{ $pBarClass }}" style="left: {{ min($px, 50) }}%; width: {{ abs($px - 50) }}%"></span>
                                    <span class="absolute top-1/2 h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full {{ $pDotClass }} ring-[3px] ring-white" style="left: {{ $px }}%"></span>
                                    <span class="absolute top-1/2 -translate-y-1/2 {{ $pLeft ? '-translate-x-full' : '' }} whitespace-nowrap text-xs font-semibold tabular-nums {{ $pTextClass }}" style="left: calc({{ $px }}% {{ $pLeft ? '-' : '+' }} 12px)">{{ abs($route['diff']) < 0.05 ? 'sama' : ($route['diff'] > 0 ? '+' : '−') . MVH::fmt(abs($route['diff'])) . '%' }}</span>
                                </span>
                                <span class="whitespace-nowrap leading-tight">
                                    <span class="block text-xs text-gray-900"><strong class="font-semibold tabular-nums">{{ MVH::fmt($route['rate'], 1) }}</strong> L/NM</span>
                                    <span class="block text-[11px] text-gray-500 tabular-nums">Median {{ MVH::fmt($route['median'], 1) }} L/NM</span>
                                    <span class="sr-only">{{ $pSaid }}</span>
                                </span>
                            </div>
                        @endforeach
                        <div class="{{ $chartCols }} h-[24px]" aria-hidden="true">
                            <span></span>
                            <span class="relative block">@foreach($peerDiffScale['ticks'] as $tick)<span class="absolute top-1 -translate-x-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="left: {{ $peerDiffX($tick) }}%">{{ $tick == 0 ? '0' : ($tick > 0 ? '+' : '−') . MVH::fmt(abs($tick), 0) . '%' }}</span>@endforeach</span>
                            <span></span>
                        </div>
                        <div class="{{ $chartCols }} h-5" aria-hidden="true">
                            <span></span>
                            <span class="text-center text-[11px] text-gray-500">Selisih BBM M/E per NM terhadap median kapal serupa pada rute yang sama (%)</span>
                            <span></span>
                        </div>
                    </div></div>
                </div>
            @endif
        </figure>
    @endif

    @if($vessel['routes'] === [])
        <p class="px-5 py-6 text-sm text-gray-500">Belum ada pelayaran dari laporan At Sea pada tanggal yang dipilih.{{ $h['short_trips'] ? ' Ada ' . $h['short_trips'] . ' perjalanan pendek di bagian Data pendukung di bawah.' : '' }}</p>
    @else
        @php
            $columns = 'grid items-center gap-x-2.5 grid-cols-[minmax(13rem,2.3fr)_repeat(3,minmax(4.75rem,1fr))_repeat(5,minmax(3.75rem,0.85fr))]';
            $dot = static fn (string $fuel): string => '<span aria-hidden="true" class="mr-1 inline-block h-2 w-2 rounded-full align-middle" style="background: ' . $colors[$fuel] . '"></span>';
            $shownRoutes = 10;
        @endphp
        <div class="mt-4 overflow-x-auto px-5 pb-4 print:hidden"><div class="min-w-[840px] overflow-hidden rounded-lg border border-gray-200">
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
                @php
                    $routeKey = ($route['origin'] ?? '') . '|' . ($route['destination'] ?? '');
                    $routePeer = $routePeerBenchmarks[$routeKey] ?? null;
                @endphp
                <details class="border-b border-gray-100 last:border-b-0" data-route="{{ $route['origin'] }}|{{ $route['destination'] }}" @if($routeIndex >= $shownRoutes) data-extra-route @endif>
                    <summary class="{{ $columns }} cursor-pointer list-none px-3 py-2.5 text-sm tabular-nums transition-colors hover:bg-gray-50/80 [&::-webkit-details-marker]:hidden">
                        <span class="flex min-w-0 items-start gap-1.5">
                            <svg aria-hidden="true" viewBox="0 0 24 24" class="route-chevron mt-0.5 h-4 w-4 shrink-0 text-gray-400 transition-transform print:hidden" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
                            <span class="min-w-0"><span class="block font-semibold text-gray-900">{{ MVH::routeName($route) }}</span>
                                <span class="block text-xs text-gray-500">{{ MVH::fmt($route['passages'], 0) }} pelayaran{{ $route['complete_passages'] < $route['passages'] ? ' · ' . $route['complete_passages'] . ' lengkap' : '' }} · {{ MVH::fmt($route['sea_days'], 0) }} hari di laut</span></span>
                        </span>
                        <span class="text-right">
                            {{ MVH::meNm($route['rates']) }}
                            @if(MVH::meSplit($route['rates']['per_nm'], $hsdVessel) !== '')<span class="block whitespace-nowrap text-xs text-gray-500" data-me-split>{{ MVH::meSplit($route['rates']['per_nm'], $hsdVessel) }}</span>@endif
                            @if($routePeer !== null && ($routePeer['peer_median'] ?? null) !== null && ($routePeer['diff_pct'] ?? null) !== null)
                                @php
                                    $badgeDir = abs((float) $routePeer['diff_pct']) < 0.05
                                        ? 'setara dengan median'
                                        : MVH::fmt(abs((float) $routePeer['diff_pct']), 1) . '% lebih ' . ($routePeer['diff_pct'] > 0 ? 'boros' : 'hemat') . ' dari median';
                                    $badgeTooltip = 'Perbandingan rute ' . MVH::routeName($route)
                                        . "\nKapal ini: " . MVH::fmt($routePeer['self_me_nm'], 1) . ' L/NM · Median serupa: ' . MVH::fmt($routePeer['peer_median'], 1) . ' L/NM'
                                        . "\nSelisih: " . $fmtSignedPct($routePeer['diff_pct'], 1) . ' (' . $badgeDir . ')'
                                        . "\nKelompok median: " . $routePeer['peer_count'] . ' kapal (pembanding lain: ' . implode(', ', $routePeer['peer_ids'] ?? []) . ')'
                                        . (!empty($routePeer['is_high']) ? "\nPeringatan: Melebihi ambang batas ≥ +" . (int) VesselEvidence::FLEET_SEA_MARGIN_PCT . '%' : '');
                                @endphp
                                <span class="block cursor-help whitespace-nowrap text-[11px] {{ !empty($routePeer['is_high']) ? 'font-semibold text-orange-700' : 'text-gray-500' }}"
                                      data-route-peer-badge
                                      title="{{ $badgeTooltip }}">
                                    Serupa {{ MVH::fmt($routePeer['peer_median'], 1) }} ({{ $fmtSignedPct($routePeer['diff_pct'], 0) }})
                                </span>
                            @endif
                        </span>
                        <span class="text-right">@if($hsdVessel){{ MVH::noMfoCell() }}@else{{ MVH::rateNum($route['rates']['per_24h']['mfo'], 'mfo-24h') }}@if(MVH::engineParts($route['rates']['per_24h']['parts']) !== '')<span class="block whitespace-nowrap text-xs text-gray-500" data-mfo-split>{{ MVH::engineParts($route['rates']['per_24h']['parts']) }}</span>@endif @endif</span>
                        <span class="text-right">{{ MVH::rateNum($route['rates']['per_day']['hsd'], 'hsd-day') }}@if(MVH::engineParts($route['rates']['per_day']['parts']) !== '')<span class="block whitespace-nowrap text-xs text-gray-500" data-hsd-split>{{ MVH::engineParts($route['rates']['per_day']['parts']) }}</span>@endif</span>
                        <span class="text-right">{{ MVH::whole($route['days_median']) }}</span>
                        <span class="text-right">{{ MVH::fmt($route['distance_median'], 0) }}</span>
                        <span class="text-right">{{ $route['speed_median'] === null ? '—' : MVH::fmt($route['speed_median']) }}@if($route['speed_min'] !== null && $route['speed_min'] !== $route['speed_max'])<span class="block text-xs text-gray-500">{{ MVH::fmt($route['speed_min']) }}–{{ MVH::fmt($route['speed_max']) }}</span>@endif</span>
                        <span class="text-right" data-passage-fuel="mfo">@if($hsdVessel){{ MVH::noMfoCell() }}@else{{ MVH::fmt($route['fuel_mfo_median'], 0) }}@endif</span>
                        <span class="text-right" data-passage-fuel="hsd">{{ MVH::fmt($route['fuel_hsd_median'], 0) }}</span>
                    </summary>
                    <div class="space-y-3 border-t border-gray-200 bg-gray-50/70 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <a class="text-xs font-semibold text-brand-700 hover:underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vesselId] + $period + ['route_key' => $route['origin'] . '|' . $route['destination']]) }}">Lihat anomali rute ini &rarr;</a>
                            <details class="relative" data-calc="route">
                                <summary class="inline-flex cursor-pointer list-none items-center gap-1 text-xs font-medium text-brand-700 hover:underline [&::-webkit-details-marker]:hidden"><i class="fas fa-circle-info" aria-hidden="true"></i> Ringkasan rumus rute</summary>
                                <ul class="{{ MVH::POPOVER_PANEL_CLASS }} space-y-1.5">
                                    <x-report-analysis.rate-calc :rates="$route['rates']" :me-type="$meType" :hsd-sources="null" />
                                </ul>
                            </details>
                        </div>
                        @if($routePeer !== null && count($routePeer['vessels'] ?? []) >= 2)
                            @php
                                $peerTableCaptionId = 'route-peer-caption-' . $routeIndex;
                            @endphp
                            <div class="rounded-lg border border-gray-200 bg-white">
                                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 bg-gray-50/70 px-3 py-2">
                                    <div class="inline-flex items-center gap-1.5">
                                        <span id="{{ $peerTableCaptionId }}" class="text-xs font-semibold text-gray-800">Perbandingan kapal spesifikasi serupa pada rute ini</span>
                                        <x-report-analysis.info
                                            label="perbandingan kapal serupa pada rute ini"
                                            :text="'Membandingkan konsumsi BBM M/E per NM seluruh kapal berdaya mesin (kW) dan DWT dalam rentang ±10% yang melayari rute ini pada periode terpilih. Median dihitung dari kapal berbahan bakar utama ' . strtoupper($meType) . ' dengan minimal ' . VesselEvidence::MIN_PEER_ROUTE_REPORTS . ' laporan sah pada rute ini.'" />
                                    </div>
                                    @if(($routePeer['peer_median'] ?? null) !== null)
                                        <span class="text-xs font-semibold tabular-nums {{ !empty($routePeer['is_high']) ? 'text-orange-800' : 'text-gray-600' }}">
                                            Median rute: {{ MVH::fmt($routePeer['peer_median'], 1) }} L/NM · {{ $routePeer['peer_count'] }} kapal
                                        </span>
                                    @endif
                                </div>
                                <div tabindex="0" role="region" aria-labelledby="{{ $peerTableCaptionId }}" class="overflow-x-auto">
                                    <table class="w-full min-w-[560px] text-left text-xs tabular-nums" data-route-peer-table="{{ $routeKey }}">
                                        <thead class="border-b border-gray-200 bg-gray-50 text-[11px] font-semibold uppercase tracking-wider text-gray-600">
                                            <tr>
                                                <th scope="col" class="px-3 py-2">Kapal</th>
                                                <th scope="col" class="px-3 py-2 text-right">Pelayaran</th>
                                                <th scope="col" class="px-3 py-2 text-right">Kecepatan (knot)</th>
                                                <th scope="col" class="px-3 py-2 text-right">BBM M/E per NM (L)</th>
                                                <th scope="col" class="px-3 py-2 text-right">Selisih vs Median</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100">
                                            @foreach($routePeer['vessels'] as $pv)
                                                <tr class="{{ $pv['is_self'] ? 'bg-brand-50/50 font-medium' : 'hover:bg-gray-50/80' }}" data-route-peer-vessel="{{ $pv['id'] }}">
                                                    <th scope="row" class="px-3 py-2 font-normal text-left">
                                                        <div class="flex flex-wrap items-center gap-1.5">
                                                            @if($pv['is_self'])
                                                                <span class="font-semibold text-gray-900">{{ $pv['name'] }}</span>
                                                                <span class="rounded border border-brand-200 bg-brand-50 px-1.5 py-0.5 text-[10px] font-semibold text-brand-700">Kapal ini</span>
                                                            @else
                                                                <a href="{{ $peerRouteLink($pv['id']) }}" class="font-semibold text-brand-700 hover:underline">{{ $pv['name'] }}</a>
                                                            @endif
                                                        </div>
                                                        <span class="mt-0.5 block text-[11px] text-gray-500">
                                                            <span class="font-mono">{{ $pv['id'] }}</span>
                                                            · {{ $pv['fleet'] ? 'Fleet ' . $pv['fleet'] : 'Tanpa fleet' }}
                                                            @if(strtoupper($pv['me_fuel']) !== strtoupper($meType))
                                                                · <span class="text-amber-700">BBM {{ strtoupper($pv['me_fuel']) }}</span>
                                                            @endif
                                                        </span>
                                                    </th>
                                                    <td class="px-3 py-2 text-right">
                                                        <span class="font-semibold text-gray-900">{{ MVH::fmt($pv['passages'], 0) }}</span>
                                                        <span class="block text-[11px] text-gray-500">{{ $pv['me_reports'] }} laporan</span>
                                                    </td>
                                                    <td class="px-3 py-2 text-right text-gray-700">
                                                        {{ $pv['speed_median'] === null ? '—' : MVH::fmt($pv['speed_median']) }}
                                                    </td>
                                                    <td class="px-3 py-2 text-right">
                                                        @if($pv['me_nm'] !== null)
                                                            <span class="font-semibold {{ $pv['in_benchmark'] ? 'text-gray-900' : 'text-gray-400' }}">{{ MVH::fmt($pv['me_nm'], 1) }}</span>
                                                            @unless($pv['in_benchmark'])
                                                                <span class="block text-[11px] text-gray-400">
                                                                    {{ strtoupper($pv['me_fuel']) !== strtoupper($meType) ? 'Bahan bakar berbeda' : ($pv['me_reports'] < VesselEvidence::MIN_PEER_ROUTE_REPORTS ? 'Belum cukup data (' . $pv['me_reports'] . '/' . VesselEvidence::MIN_PEER_ROUTE_REPORTS . ' laporan)' : 'Tidak masuk median') }}
                                                                </span>
                                                            @endunless
                                                        @else
                                                            <span class="text-gray-400">—</span>
                                                        @endif
                                                    </td>
                                                    <td class="px-3 py-2 text-right">
                                                        @if($pv['in_benchmark'] && $pv['diff_pct'] !== null)
                                                            <span class="font-semibold {{ $pv['diff_pct'] >= VesselEvidence::FLEET_SEA_MARGIN_PCT ? 'text-orange-800' : 'text-gray-800' }}">
                                                                {{ abs($pv['diff_pct']) < 0.05 ? 'sama' : $fmtSignedPct($pv['diff_pct'], 1) }}
                                                            </span>
                                                        @else
                                                            <span class="text-gray-400">—</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                        @if(($routePeer['peer_median'] ?? null) !== null)
                                            <tfoot class="border-t border-gray-200 bg-gray-50 font-semibold text-gray-800">
                                                <tr>
                                                    <td colspan="3" class="px-3 py-1.5">Median Kapal Serupa (Rute Ini)</td>
                                                    <td class="px-3 py-1.5 text-right">{{ MVH::fmt($routePeer['peer_median'], 1) }} L/NM</td>
                                                    <td class="px-3 py-1.5 text-right">0%</td>
                                                </tr>
                                            </tfoot>
                                        @endif
                                    </table>
                                </div>
                            </div>
                        @endif
                        <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
                            <table class="w-full text-left text-sm">
                                <thead class="border-b border-gray-200 bg-gray-50 align-middle text-xs font-semibold uppercase text-gray-600">
                                    <tr>
                                        <th class="whitespace-nowrap p-2.5"><div class="inline-flex items-center gap-1 whitespace-nowrap"><span>Pelayaran</span><x-report-analysis.info label="status pelayaran" text="Status &quot;lengkap&quot; menandakan pelayaran utuh dengan data BBM sah sehingga dihitung dalam seluruh nilai tengah (median). Pelayaran yang terpotong batas periode atau memiliki data BBM perlu dicek dikecualikan dari perhitungan terkait." /></div></th>
                                        <th class="whitespace-nowrap p-2.5 text-right">Hari</th>
                                        <th class="whitespace-nowrap p-2.5 text-right">Jam layar</th>
                                        <th class="whitespace-nowrap p-2.5 text-right">Jarak (NM)</th>
                                        <th class="whitespace-nowrap p-2.5 text-right">Kecepatan (knot)</th>
                                        <th class="whitespace-nowrap p-2.5 text-right">BBM (L)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 tabular-nums">
                                    @foreach($route['items'] as $passage)
                                        <tr class="align-top">
                                            <td class="p-2.5">{{ MVH::day($passage['start']) }}@if($passage['end'] !== $passage['start']) – {{ MVH::day($passage['end']) }}@endif
                                                @if($passage['median_eligible'])<span data-passage-status="lengkap" class="ml-1 rounded bg-emerald-50 px-1.5 py-0.5 text-[11px] font-medium text-emerald-700">lengkap</span>@endif
                                                @if($passage['incomplete'])<span data-passage-status="terpotong" class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-[11px] text-amber-800">{{ $passage['missing_days'] ? $passage['missing_days'] . ' hari kosong' : 'tidak lengkap' }}</span>@endif
                                                @if($passage['distance_rise'])<span data-passage-status="sisa-jarak-naik" class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-[11px] text-amber-800">mungkin 2 pelayaran</span>@endif
                                                @unless($passage['fuel_ok'])<span data-passage-status="bbm-tidak-sah" class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-[11px] text-amber-800">BBM perlu dicek</span>@endunless</td>
                                            <td class="p-2.5 text-right font-semibold">{{ $passage['days'] }}</td>
                                            <td class="p-2.5 text-right">@if($passage['hours'] === null)<span class="text-xs text-gray-400">{{ $passage['hours_used_rows'] ? MVH::fmt($passage['hours_known']) . ' (' . $passage['hours_used_rows'] . '/' . $passage['days'] . ')' : '—' }}</span>@else{{ MVH::fmt($passage['hours']) }}@endif</td>
                                            <td class="p-2.5 text-right">@if($passage['distance'] === null)<span class="text-xs text-gray-400">{{ $passage['distance_used_rows'] ? MVH::fmt($passage['distance_known'], 0) . ' (' . $passage['distance_used_rows'] . '/' . $passage['days'] . ')' : '—' }}</span>@else{{ MVH::fmt($passage['distance'], 0) }}@endif</td>
                                            <td class="p-2.5 text-right font-semibold">{{ $passage['speed'] === null ? '—' : MVH::fmt($passage['speed']) }}</td>
                                            <td class="p-2.5 text-right">{{ MVH::fmt($passage['fuel_noon'], 0) }}</td>
                                        </tr>
                                        <tr class="bg-gray-50/40"><td colspan="6" class="px-3 py-2">
                                            <details>
                                                <summary class="cursor-pointer text-xs font-medium text-brand-700 hover:underline">Rincian · {{ count($passage['rows']) }} laporan harian{{ $passage['noted_rows'] ? ' · ' . $passage['noted_rows'] . ' dengan catatan' : '' }}</summary>
                                                <x-report-analysis.passage-calc :passage="$passage" />
                                                <table class="mt-2.5 w-full text-xs tabular-nums">
                                                    <thead class="border-b border-gray-200 text-gray-500"><tr><th class="p-1.5 text-left">Tanggal</th><th class="p-1.5 text-right">Jam</th><th class="p-1.5 text-right">NM</th><th class="p-1.5 text-right">Speed</th><th class="p-1.5 text-right">Jarak ÷ jam</th><th class="p-1.5 text-right">BBM (L)</th><th class="p-1.5 text-left">Catatan</th></tr></thead>
                                                    <tbody class="divide-y divide-gray-100">
                                                        @foreach($passage['rows'] as $row)
                                                            <tr class="align-top">
                                                                <td class="p-1.5"><a class="font-medium text-brand-700 hover:underline" href="{{ route('report.analysis.data', ['type' => 'sea', 'vessel_id' => $vesselId, 'start_date' => $row['date'], 'end_date' => $row['date'], 'assessment_start_date' => $start, 'assessment_end_date' => $end]) }}">{{ MVH::day($row['date']) }}</a>@if($row['departure'] !== $passage['origin'] || $row['destination'] !== $passage['destination'] || strtoupper(trim((string) $row['source_departure'])) !== $row['departure'] || strtoupper(trim((string) $row['source_destination'])) !== $row['destination'])<span class="block text-gray-400">{{ $row['source_departure'] ?: '(kosong)' }} → {{ $row['source_destination'] ?: '(kosong)' }}</span>@endif</td>
                                                                <td class="p-1.5 text-right">{{ MVH::fmt($row['hours']) }}</td>
                                                                <td class="p-1.5 text-right">{{ MVH::fmt($row['nm']) }}</td>
                                                                <td class="p-1.5 text-right">@if($row['counted']){{ MVH::fmt($row['speed'], 2) }}@else<span class="text-gray-400">{{ MVH::fmt($row['speed'], 2) }}</span>@endif</td>
                                                                <td class="p-1.5 text-right">{{ MVH::fmt($row['derived_speed'], 2) }}</td>
                                                                <td class="p-1.5 text-right">{{ MVH::fmt($row['fuel'], 0) }}</td>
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
            <div class="flex justify-center px-5 pb-4 pt-1 print:hidden">
                <button type="button" data-more-routes aria-expanded="true" data-closed-label="Tampilkan {{ count($vessel['routes']) - $shownRoutes }} rute lainnya" data-open-label="Tampilkan {{ $shownRoutes }} rute teratas saja"
                        class="min-h-[36px] rounded-md border border-gray-300 bg-white px-4 text-xs font-semibold text-gray-700 hover:bg-gray-50">Tampilkan {{ $shownRoutes }} rute teratas saja</button>
            </div>
        @endif

        <div class="hidden print:block px-4 pb-3 pt-2">
            <table data-routes-print-table class="w-full border-collapse rounded-lg border border-gray-200 text-left text-[10.5px] leading-snug text-gray-900">
                <thead class="bg-gray-50 text-gray-600">
                    <tr class="border-b border-gray-200 text-[9px] font-semibold uppercase tracking-normal text-gray-500">
                        <th class="px-2 py-1"></th>
                        <th colspan="3" class="border-l border-gray-200 px-2 py-1 text-center">Laju BBM (L)</th>
                        <th colspan="5" class="border-l border-gray-200 px-2 py-1 text-center">Satu pelayaran · nilai tengah</th>
                    </tr>
                    <tr class="border-b border-gray-200 text-[9.5px] font-semibold text-gray-700">
                        <th class="w-[24%] px-2 py-1.5 text-left">Rute</th>
                        <th class="w-[13%] border-l border-gray-200 px-1.5 py-1.5 text-right">{!! $dot($meType) !!}M/E / NM</th>
                        <th class="w-[13%] px-1.5 py-1.5 text-right">{!! $dot('mfo') !!}MFO / 24j</th>
                        <th class="w-[12%] px-1.5 py-1.5 text-right">{!! $dot('hsd') !!}HSD / hari</th>
                        <th class="w-[5.5%] border-l border-gray-200 px-1.5 py-1.5 text-right">Hari</th>
                        <th class="w-[8%] px-1.5 py-1.5 text-right">Jarak</th>
                        <th class="w-[8.5%] px-1.5 py-1.5 text-right">Speed</th>
                        <th class="w-[8.5%] px-1.5 py-1.5 text-right">{!! $dot('mfo') !!}MFO (L)</th>
                        <th class="w-[7.5%] px-1.5 py-1.5 text-right">{!! $dot('hsd') !!}HSD (L)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach(array_slice($vessel['routes'], 0, $shownRoutes) as $route)
                        @php
                            $meVal = $route['rates']['per_nm']['me'] ?? null;
                            $mfoVal = $route['rates']['per_24h']['mfo'] ?? null;
                            $hsdVal = $route['rates']['per_day']['hsd'] ?? null;
                            $meSplitText = MVH::meSplit($route['rates']['per_nm'], $hsdVessel);
                            $mfoSplitText = MVH::engineParts($route['rates']['per_24h']['parts']);
                            $hsdSplitText = MVH::engineParts($route['rates']['per_day']['parts']);
                        @endphp
                        <tr class="align-top">
                            <td class="px-2 py-1.5">
                                <div class="font-semibold text-gray-900">{{ MVH::routeName($route) }}</div>
                                <div class="text-[9px] text-gray-500">{{ MVH::fmt($route['passages'], 0) }} pelayaran{{ $route['complete_passages'] < $route['passages'] ? ' · ' . $route['complete_passages'] . ' lengkap' : '' }} · {{ MVH::fmt($route['sea_days'], 0) }} hari di laut</div>
                            </td>
                            <td class="border-l border-gray-100 px-1.5 py-1.5 text-right">
                                <div class="font-semibold">{{ $meVal === null ? '—' : MVH::fmt($meVal, 1) }}</div>
                                @if($meSplitText !== '')<div class="text-[8.5px] leading-tight text-gray-500">{{ $meSplitText }}</div>@endif
                            </td>
                            <td class="px-1.5 py-1.5 text-right">
                                @if($hsdVessel)
                                    <span class="text-gray-400">—</span>
                                @else
                                    <div class="font-semibold">{{ $mfoVal === null ? '—' : MVH::fmt($mfoVal, 0) }}</div>
                                    @if($mfoSplitText !== '')<div class="text-[8.5px] leading-tight text-gray-500">{{ $mfoSplitText }}</div>@endif
                                @endif
                            </td>
                            <td class="px-1.5 py-1.5 text-right">
                                <div class="font-semibold">{{ $hsdVal === null ? '—' : MVH::fmt($hsdVal, 0) }}</div>
                                @if($hsdSplitText !== '')<div class="text-[8.5px] leading-tight text-gray-500">{{ $hsdSplitText }}</div>@endif
                            </td>
                            <td class="border-l border-gray-100 px-1.5 py-1.5 text-right">{{ MVH::whole($route['days_median']) }}</td>
                            <td class="px-1.5 py-1.5 text-right">{{ MVH::fmt($route['distance_median'], 0) }}</td>
                            <td class="px-1.5 py-1.5 text-right">
                                <div>{{ $route['speed_median'] === null ? '—' : MVH::fmt($route['speed_median']) }}</div>
                                @if($route['speed_min'] !== null && $route['speed_min'] !== $route['speed_max'])<div class="text-[8.5px] leading-tight text-gray-500">{{ MVH::fmt($route['speed_min']) }}–{{ MVH::fmt($route['speed_max']) }}</div>@endif
                            </td>
                            <td class="px-1.5 py-1.5 text-right">@if($hsdVessel)<span class="text-gray-400">—</span>@else{{ MVH::fmt($route['fuel_mfo_median'], 0) }}@endif</td>
                            <td class="px-1.5 py-1.5 text-right">{{ MVH::fmt($route['fuel_hsd_median'], 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

{{-- 8. Data Pendukung --}}
<details class="rounded-lg border border-gray-200 bg-white" data-support="vessel">
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 rounded-t-lg bg-gray-50/70 px-5 py-3.5 [&::-webkit-details-marker]:hidden">
        <span class="space-y-0.5">
            <span class="block text-sm font-semibold text-gray-900">Data pendukung (bukan At Sea)@if($vessel['short_trips'] !== []) <span class="font-normal text-gray-500">· {{ count($vessel['short_trips']) }} perjalanan pendek</span>@endif</span>
            <span class="block text-xs text-gray-500">Laporan In Port, laporan tiba, dan perjalanan pendek.</span>
        </span>
        <svg aria-hidden="true" viewBox="0 0 24 24" class="route-chevron h-4 w-4 shrink-0 text-gray-500 transition-transform" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
    </summary>
    <div class="border-t border-gray-200 px-5 pb-5 pt-4">
        <ul class="space-y-1.5 text-sm text-gray-700">
            <li><strong>Hari di pelabuhan:</strong> {{ MVH::fmt($h['port_days'], 0) }} hari (laporan In Port).{{ $h['both_days'] > 0 ? ' ' . $h['both_days'] . ' tanggal memiliki laporan At Sea dan In Port sekaligus.' : '' }}</li>
            <li><strong>Laporan tiba:</strong> {{ MVH::fmt($h['without_arrival'], 0) }} pelayaran belum punya laporan tiba.
                @if($h['arrivals_not_shown'] > 0) {{ MVH::fmt($h['arrivals_not_shown'], 0) }} laporan tiba belum tersambung ke pelayaran. <a class="font-semibold text-brand-700 hover:underline" href="{{ route('report.analysis.data', ['type' => 'voyage', 'vessel_id' => $vesselId] + $period) }}">Lihat di Data sumber</a>.@endif</li>
        </ul>
        @if($vessel['short_trips'] !== [])
            <h3 class="mt-4 text-sm font-semibold text-gray-900">Perjalanan pendek tanpa laporan At Sea ({{ count($vessel['short_trips']) }})</h3>
            <div class="mt-2 overflow-x-auto rounded-lg border border-gray-200">
                <table class="w-full min-w-[640px] text-left text-sm tabular-nums">
                    <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase text-gray-600"><tr><th class="p-2.5">Rute</th><th class="p-2.5">Berangkat – tiba</th><th class="p-2.5 text-right">Lama (jam)</th><th class="p-2.5 text-right">Jarak (NM)</th><th class="p-2.5 text-right">BBM laporan tiba (L)</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($vessel['short_trips'] as $trip)
                            <tr class="hover:bg-gray-50/80">
                                <td class="p-2.5">{{ $trip['origin'] }} → {{ $trip['destination'] }}</td>
                                <td class="p-2.5">{{ MVH::day($trip['start']) }} – <a class="font-medium text-brand-700 hover:underline" href="{{ route('report.analysis.voyage', $trip['arrival_id']) }}">{{ MVH::day($trip['arrival_at']) }}</a></td>
                                <td class="p-2.5 text-right">{{ MVH::fmt($trip['arrival_hours']) }}</td>
                                <td class="p-2.5 text-right">{{ MVH::fmt($trip['arrival_distance'], 0) }}</td>
                                <td class="p-2.5 text-right">{{ MVH::fmt($trip['fuel_arrival'], 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</details>
