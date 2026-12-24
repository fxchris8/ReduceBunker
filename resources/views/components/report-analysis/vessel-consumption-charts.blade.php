@props([
    'vessel',
    'vesselId',
    'evidence',
    'start',
    'end',
    'fleetFilter' => null,
    'hsdSources' => null,
    'sim' => [],
])

@php
    use App\Services\ChartScale;
    use App\Services\FuelRates;
    use App\Services\VesselEvidence;
    use App\Support\MaritimeViewHelper as MVH;

    $h = $vessel['headline'];
    $meType = FuelRates::meFuel($h['rates']);
    $noMfo = $h['rates']['per_24h']['reports'] > 0 && $h['rates']['per_24h']['mfo_l'] < 1;
    $hsdVessel = MVH::isHsdOnly($h['rates']);
    $colors = MVH::fuelColors();
    $washes = MVH::fuelWashes();
    $carbonMonth = static fn (string $month) => \Carbon\Carbon::parse($month . '-01')->locale('id');
    $monthRates = collect($vessel['months'])->keyBy('month');
    $reefersByMonth = collect($vessel['sea_rows'])
        ->filter(static fn (array $row): bool => $row['fuel_ok'] && ($row['hsd_ok'] ?? true) && ($row['reefer_ok'] ?? true))
        ->groupBy(static fn (array $row): string => substr($row['date'], 0, 7))
        ->map(static fn ($rows): array => ['avg' => $rows->avg('reefers'), 'max' => $rows->max('reefers')]);

    $hsdChosen = $hsdSources ?? array_keys(FuelRates::HSD_SOURCES);
    $hsdParts = static fn (array $parts): array => array_intersect_key($parts, array_flip($hsdChosen));
    $hsdLeftOut = array_values(array_diff_key(FuelRates::HSD_SOURCES, array_flip($hsdChosen)));
    $hsdSplit = match (true) {
        $hsdSources === null => MVH::engineParts($h['rates']['per_day']['parts']),
        $hsdSources === [] => 'Pilih sedikitnya satu sumber HSD',
        default => implode(' + ', array_map(
            static fn (string $source): string => FuelRates::HSD_SOURCES[$source] . ' ' . MVH::fmt($h['rates']['per_day']['parts'][$source] ?? 0, 0),
            $hsdChosen
        )) . ' · ' . implode(' dan ', $hsdLeftOut) . ' tidak dihitung',
    };

    $metrics = [
        'me_nm' => [
            'label' => 'BBM M/E per NM',
            'unit' => 'L/NM',
            'decimals' => VesselEvidence::DECIMALS['me_nm'],
            'fuel' => $meType,
            'chart' => $evidence['months']['me_nm'],
            'value' => MVH::meNm($h['rates']),
            'split' => MVH::meSplit($h['rates']['per_nm'], $hsdVessel),
            'help' => 'Konsumsi BBM mesin utama (MFO + HSD) dibagi jarak tempuh dari laporan sah.',
        ],
        'mfo_24h' => [
            'label' => 'MFO per 24 jam layar',
            'unit' => 'L',
            'decimals' => VesselEvidence::DECIMALS['mfo_24h'],
            'fuel' => 'mfo',
            'chart' => $noMfo ? null : $evidence['months']['mfo_24h'],
            'value' => MVH::rateNum($h['rates']['per_24h']['mfo'], 'mfo-24h'),
            'split' => MVH::engineParts($h['rates']['per_24h']['parts']),
            'help' => 'MFO yang terpakai per 24 jam berlayar (M/E, A/E, boiler) dari laporan sah.',
        ],
        'hsd_day' => [
            'label' => 'HSD per hari',
            'unit' => $hsdSources === [] ? '' : 'L',
            'decimals' => VesselEvidence::DECIMALS['hsd_day'],
            'fuel' => 'hsd',
            'chart' => $evidence['months']['hsd_day'],
            'value' => MVH::rateNum($hsdSources === [] ? null : FuelRates::hsdDay($h['rates']['per_day'], $hsdSources), 'hsd-day'),
            'split' => $hsdSplit,
            'help' => 'Rata-rata konsumsi HSD mesin bantu (A/E, boiler, genset) per hari pelaporan.',
        ],
    ];
    if ($hsdVessel) {
        unset($metrics['mfo_24h']);
    }

    $plot = static function (array $chart): array {
        $values = array_values(array_filter(array_column($chart['points'], 'value'), static fn ($value): bool => $value !== null));
        $scale = ChartScale::ticks(max(0.0, min($chart['lower'], ...$values)), max($chart['upper'], ...$values));
        $top = static fn (float $value): float => round(100 - ChartScale::share($value, $scale['lo'], $scale['hi']), 2);
        $left = static fn (int $i): float => round(($i + 0.5) / count($chart['points']) * 100, 2);
        $line = ChartScale::path(array_map(
            static fn (array $point, int $i): ?array => $point['value'] === null ? null : [$left($i), $top($point['value'])],
            $chart['points'],
            array_keys($chart['points'])
        ));

        return $scale + compact('top', 'left', 'line');
    };

    $meaningOf = static fn (string $key, string $month, string $side): array => $evidence['meanings'][$key][$month] ?? ['kind' => 'sedikit', 'pct' => null, 'text' => 'di ' . $side . ' kisaran normal'];
    $kindShort = ['boros' => 'lebih boros', 'hemat' => 'lebih hemat', 'reefer' => 'reefer'];
    $signalParts = static function (string $key, array $chart, bool $long) use ($carbonMonth, $meaningOf, $evidence): array {
        $name = static fn (string $month, string $format = 'M Y'): string => $carbonMonth($month)->translatedFormat($long ? str_replace('M', 'F', $format) : $format);
        $groups = [];
        foreach ($chart['outside'] as $month => $side) {
            $meaning = $meaningOf($key, $month, $side);
            $previous = $groups === [] ? null : end($groups[array_key_last($groups)]);
            if (
                $previous
                && $previous[2]['kind'] === $meaning['kind']
                && $previous[1] === $side
                && $carbonMonth($previous[0])->addMonthNoOverflow()->format('Y-m') === $month
            ) {
                $groups[array_key_last($groups)][] = [$month, $side, $meaning];
            } else {
                $groups[] = [[$month, $side, $meaning]];
            }
        }
        $parts = [];
        foreach ($groups as $group) {
            [$first, $last] = [$group[0], end($group)];
            $months = $first === $last
                ? $name($first[0])
                : (substr($first[0], 0, 4) === substr($last[0], 0, 4) ? $name($first[0], 'M') : $name($first[0])) . '–' . $name($last[0]);
            $value = $first === $last ? (collect($chart['points'])->firstWhere('month', $first[0])['value'] ?? null) : null;
            $subject = $last[2]['kind'] !== 'kecepatan' ? '' : ($value === null ? 'angkanya '
                : 'kapal memakai ' . MVH::fmt($value, $key === 'me_nm' ? 1 : 0) . ' ' . ['me_nm' => 'L/NM', 'mfo_24h' => 'L MFO per 24 jam', 'hsd_day' => 'L HSD per hari'][$key] . ', ');
            $parts[] = ['side' => $last[1], 'kind' => $last[2]['kind'], 'text' => 'Pada ' . $months . ', ' . $subject . $last[2]['text']];
        }
        foreach (array_unique(array_column(array_filter($evidence['meanings'][$key] ?? [], static fn (array $meaning): bool => $meaning['kind'] === 'geser'), 'text')) as $text) {
            $parts[] = ['side' => str_ends_with($text, 'naik') ? 'atas' : 'bawah', 'kind' => 'geser', 'text' => $text];
        }

        return $parts;
    };

    $withChart = array_filter($metrics, static fn (array $metric): bool => $metric['chart'] !== null);
    $selected = $hsdSources !== null
        ? 'hsd_day'
        : (array_key_first(array_filter($withChart, static fn (array $metric): bool => $metric['chart']['signals'] !== [])) ?? array_key_first($withChart) ?? 'me_nm');
    $rateAll = $h['rates'];
    $sameEachMonth = ' Titik bulanan memakai rumus yang sama, hanya dari laporan bulan itu.';
    $centerExplain = [
        'me_nm' => 'Rata-rata periode ' . MVH::fmt($rateAll['per_nm']['me']) . ' L/NM = angka di kartu: (' . MVH::fmt($rateAll['per_nm']['me_mfo_l'], 0) . ' L MFO + '
            . MVH::fmt($rateAll['per_nm']['me_hsd_l'], 0) . ' L HSD mesin utama) ÷ ' . MVH::fmt($rateAll['per_nm']['me_miles']) . ' NM dari ' . $rateAll['per_nm']['me_reports'] . ' laporan.' . $sameEachMonth,
        'mfo_24h' => 'Rata-rata periode ' . MVH::fmt($rateAll['per_24h']['mfo'], 0) . ' L = angka di kartu: ' . MVH::fmt($rateAll['per_24h']['mfo_l'], 0) . ' L MFO ÷ '
            . MVH::fmt($rateAll['per_24h']['hours']) . ' jam layar × 24, dari ' . $rateAll['per_24h']['reports'] . ' laporan.' . $sameEachMonth,
        'hsd_day' => 'Rata-rata periode ' . MVH::fmt(FuelRates::hsdDay($rateAll['per_day'], $hsdSources), 0) . ' L = angka di kartu: '
            . MVH::fmt($hsdSources === null ? $rateAll['per_day']['hsd_l'] : array_sum($hsdParts($rateAll['per_day']['parts_l'])), 0)
            . ' L HSD ' . ($hsdSources === null ? 'mesin bantu' : implode(' dan ', array_map(static fn (string $source): string => FuelRates::HSD_SOURCES[$source], $hsdChosen))) . ' ÷ '
            . $rateAll['per_day']['reports'] . ' laporan (satu laporan dihitung satu hari).' . $sameEachMonth,
    ];
    $enough = static fn (array $block): bool => $block['reports'] >= VesselEvidence::MIN_MONTH_REPORTS;
    $monthValue = static fn (string $metric, array $rates): ?float => match ($metric) {
        'me_nm' => $rates['per_nm']['me_reports'] >= VesselEvidence::MIN_MONTH_REPORTS ? $rates['per_nm']['me'] : null,
        'mfo_24h' => $enough($rates['per_24h']) ? $rates['per_24h']['mfo'] : null,
        default => $enough($rates['per_day']) && $hsdSources !== [] ? FuelRates::hsdDay($rates['per_day'], $hsdSources) : null,
    };
    $arrow = ['atas' => 'M12 5l8 13H4z', 'bawah' => 'M12 19l8-13H4z'];
    $eligible = static fn (string $metric, array $rates): int => match ($metric) {
        'me_nm' => $rates['per_nm']['me_reports'],
        'mfo_24h' => $rates['per_24h']['reports'],
        default => $rates['per_day']['reports'],
    };
    $emptyMonths = MVH::emptyMonths($start, $end, $vessel['months']);
@endphp

<section aria-labelledby="bbm-title" class="rounded-lg border border-gray-200 bg-white" data-fuel-card>
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50/70 px-5 py-3.5">
        <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
            <h2 id="bbm-title" class="text-sm font-semibold text-gray-900">Konsumsi BBM</h2>
            @if($h['rates']['total']['reports'] > 0)
                <p class="flex flex-wrap items-baseline gap-x-3 text-xs text-gray-600" title="Akumulasi konsumsi BBM dari {{ $h['rates']['total']['reports'] }} laporan At Sea yang sah.">
                    Total di laut:
                    @foreach(($hsdVessel ? ['hsd' => 'HSD'] : ['mfo' => 'MFO', 'hsd' => 'HSD']) as $fuel => $fuelName)
                        <span class="inline-flex items-baseline gap-1">
                            <span aria-hidden="true" class="h-2 w-2 self-center rounded-sm" style="background: {{ $colors[$fuel] }}"></span>
                            {{ $fuelName }} <strong class="font-semibold tabular-nums text-gray-900" data-total="{{ $fuel }}">{{ MVH::fmt($h['rates']['total'][$fuel . '_l'], 0) }}</strong> L
                        </span>
                    @endforeach
                </p>
            @endif
            @if($h['rates']['total']['switched'] > 0)
                @php
                    $otherFuel = $meType === 'mfo' ? 'HSD' : 'MFO';
                    $switchDays = collect($vessel['sea_rows'])->where('fuel_ok', true)->where('me_switched', true)->map(static fn (array $row): string => MVH::day($row['date']))->implode(', ');
                @endphp
                <span data-switched="{{ $h['rates']['total']['switched'] }}"
                      class="rounded border border-gray-200 bg-white px-2 py-0.5 text-xs font-medium text-gray-700"
                      title="Pada {{ $switchDays }}, mesin utama terutama memakai {{ $otherFuel }}. Konsumsi hari tersebut tetap masuk total di laut dan BBM M/E per NM.">
                    Mesin utama pakai {{ $otherFuel }} di {{ $h['rates']['total']['switched'] }} laporan
                </span>
            @endif
        </div>
        <div class="flex items-center gap-2 print:hidden">
            @can('admin-access')
                <button type="button" command="show-modal" commandfor="applyBaselineModal"
                        class="inline-flex items-center gap-1.5 rounded-md bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-brand-700 transition-colors"
                        title="Terapkan hasil analisis kecepatan dan konsumsi BBM ke Static Baseline kapal ini">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M7.707 10.293a1 1 0 10-1.414 1.414l3 3a1 1 0 001.414 0l3-3a1 1 0 00-1.414-1.414L11 11.586V6a1 1 0 10-2 0v5.586l-1.293-1.293z" />
                        <path d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1z" />
                    </svg>
                    <span>Terapkan ke Baseline Management</span>
                </button>
            @endcan
            <details class="relative" data-calc="fuel">
                <summary class="{{ MVH::INFO_BTN_SUMMARY_CLASS }}" title="Metodologi perhitungan konsumsi BBM">
                    {{ MVH::infoIcon() }}<span class="sr-only">Metodologi perhitungan konsumsi BBM</span>
                </summary>
                <ul class="{{ MVH::POPOVER_PANEL_CLASS }} list-disc space-y-2 pl-6">
                    <x-report-analysis.rate-calc :rates="$h['rates']" :me-type="$meType" :hsd-sources="$hsdSources" />
                    <li><strong>Kisaran normal:</strong> Rentang variasi bulanan wajar kapal ini (memerlukan minimal {{ VesselEvidence::MIN_MONTHS }} bulan laporan sah). Bulan di luar kisaran dibandingkan dengan hari operasi lain pada kecepatan atau muatan reefer yang setara.</li>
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
                $parts = array_values(array_merge(
                    array_slice(array_filter($parts, static fn (array $part): bool => $part['kind'] !== 'geser'), -1),
                    array_filter($parts, static fn (array $part): bool => $part['kind'] === 'geser')
                ));
                $tone = ['boros' => 'bg-amber-100 text-amber-800', 'sedikit' => 'bg-amber-100 text-amber-800', 'geser' => 'bg-amber-100 text-amber-800', 'hemat' => 'bg-teal-100 text-teal-800'][$parts[0]['kind'] ?? ''] ?? 'bg-gray-100 text-gray-700';
                $lastIndex = $chart ? array_key_last(array_filter($chart['points'], static fn (array $point): bool => $point['value'] !== null)) : null;
            @endphp
            <button type="button" data-tile="{{ $key }}" aria-pressed="{{ $key === $selected ? 'true' : 'false' }}" title="{{ $metric['help'] }}"
                    class="flex flex-col gap-2 rounded-lg border border-gray-200 px-4 pb-3.5 pt-3.5 text-left text-gray-900 overflow-hidden">
                <span class="flex items-center gap-2 text-xs font-semibold text-gray-700">
                    <span aria-hidden="true" class="h-1 w-3 rounded" style="background: {{ $colors[$metric['fuel']] }}"></span>
                    {{ $metric['label'] }}
                    @if($key === 'hsd_day')<span class="font-normal text-gray-500" data-hsd-day-scope>(semua laporan di laut)</span>@endif
                </span>
                <span class="flex items-baseline gap-1.5">
                    <span class="text-2xl font-bold leading-8 tracking-tight tabular-nums">{{ $metric['value'] }}</span>
                    <span class="text-xs font-medium text-gray-500">{{ $metric['unit'] }}</span>
                </span>
                @if(!empty($metric['split']))
                    <span class="-mt-1 text-xs text-gray-500" {{ ['me_nm' => 'data-me-split', 'mfo_24h' => 'data-mfo-split', 'hsd_day' => 'data-hsd-split'][$key] }}>{{ $metric['split'] }}</span>
                @endif
                @if($geo)
                    <span class="relative my-0.5 block w-full" style="height: 36px" data-sparkline>
                        <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible">
                            <path d="{{ $geo['line'] }}" fill="none" stroke="#94a3b8" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                        </svg>
                        @foreach($chart['points'] as $i => $point)
                            @if($point['value'] !== null && (isset($chart['outside'][$point['month']]) || $i === $lastIndex))
                                <span aria-hidden="true" class="absolute h-[7px] w-[7px] -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white"
                                      style="left: {{ ($geo['left'])($i) }}%; top: {{ max(10, min(90, ($geo['top'])($point['value']))) }}%; background: {{ isset($chart['outside'][$point['month']]) ? '#b45309' : $colors[$metric['fuel']] }}"></span>
                            @endif
                        @endforeach
                    </span>
                @endif
                <span class="flex flex-wrap gap-1.5">
                    @if($key === 'mfo_24h' && $noMfo)
                        <span data-tile-status="none" class="text-xs leading-5 text-gray-500">Tidak ada MFO di laporan berlayar sah</span>
                    @elseif($key === 'hsd_day' && $hsdSources === [])
                    @elseif($chart === null)
                        <span data-tile-status="few" class="text-xs leading-5 text-gray-500" title="Perhitungan kisaran normal memerlukan minimal {{ VesselEvidence::MIN_MONTHS }} bulan laporan sah.">Belum cukup bulan untuk dibandingkan</span>
                    @elseif($parts !== [])
                        <span data-tile-status="signal" data-meaning="{{ $parts[0]['kind'] }}" class="inline-flex items-center gap-1.5 rounded {{ $tone }} px-2 py-0.5 text-xs font-semibold print:hidden">
                            @if(in_array($parts[0]['kind'], ['boros', 'hemat', 'sedikit', 'geser'], true))
                                <svg aria-hidden="true" viewBox="0 0 24 24" class="h-2.5 w-2.5 shrink-0" fill="currentColor"><path d="{{ $arrow[$parts[0]['side']] }}"/></svg>
                            @endif
                            <span>{{ implode('. ', array_column($parts, 'text')) }}</span>
                        </span>
                        <span class="hidden print:inline-flex items-center gap-1 rounded {{ $tone }} px-1.5 py-0.5 text-[10px] font-semibold">
                            <span>Di luar kisaran normal (lihat grafik)</span>
                        </span>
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
                            <p class="text-xs text-gray-600" data-month-insight>
                                {{ $long === [] ? 'Semua bulan dalam kisaran normal.' : implode('. ', array_map(static fn (string $text, int $i): string => $i > 0 && str_starts_with($text, 'Pada ') ? 'Kemudian, p' . substr($text, 1) : $text, array_column($long, 'text'), array_keys($long))) . '.' }}
                            </p>
                        @endif
                    </div>
                    <div role="group" aria-label="Tampilan angka per bulan" class="inline-flex gap-0.5 rounded-md border border-gray-200 bg-gray-100 p-0.5 print:hidden">
                        <button type="button" data-view-toggle="grafik" aria-pressed="true" class="min-h-[32px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Grafik</button>
                        <button type="button" data-view-toggle="tabel" aria-pressed="false" class="min-h-[32px] rounded px-3 text-xs font-semibold text-gray-700 transition-colors">Tabel</button>
                    </div>
                </div>

                @if($key === 'hsd_day')
                    <form method="GET" action="{{ route('report.analysis') }}" class="mt-3 flex flex-wrap items-center gap-1.5 print:hidden" aria-label="Sumber HSD per hari" data-hsd-filter>
                        @foreach(array_filter(['vessel_id' => $vesselId, 'start_date' => $start, 'end_date' => $end, 'fleet' => $fleetFilter, 'sim_speed' => $sim['sim_speed'] ?? null, 'sim_route' => $sim['sim_route'] ?? null]) as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <span class="mr-1 text-xs font-semibold text-gray-600">Sumber HSD:</span>
                        @foreach(FuelRates::HSD_SOURCES as $source => $sourceName)
                            @php
                                $on = in_array($source, $hsdChosen, true);
                                $next = $on ? array_values(array_diff($hsdChosen, [$source])) : array_values(array_intersect(array_keys(FuelRates::HSD_SOURCES), [...$hsdChosen, $source]));
                                $sourceLitres = MVH::fmt($h['rates']['per_day']['parts'][$source] ?? 0, 0);
                            @endphp
                            <button type="submit" name="hsd" value="{{ $next === [] ? 'none' : implode(',', $next) }}" aria-pressed="{{ $on ? 'true' : 'false' }}" data-hsd-source="{{ $source }}"
                                    title="{{ ucfirst($sourceName) }}: {{ $sourceLitres }} L HSD per hari."
                                    class="inline-flex min-h-[30px] items-center gap-1.5 rounded-md border px-2.5 text-xs font-semibold transition-colors {{ $on ? 'border-brand-600 bg-brand-600 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-brand-500' }}">
                                @if($on)<i class="fas fa-check text-[10px]" aria-hidden="true"></i>@endif
                                {{ ucfirst($sourceName) }} <span class="font-normal tabular-nums {{ $on ? 'text-brand-100' : 'text-gray-500' }}">{{ $sourceLitres }} L</span>
                            </button>
                        @endforeach
                        @if(count($hsdChosen) < count(FuelRates::HSD_SOURCES))
                            <a href="{{ route('report.analysis', array_filter(['vessel_id' => $vesselId, 'start_date' => $start, 'end_date' => $end, 'fleet' => $fleetFilter, 'sim_speed' => $sim['sim_speed'] ?? null, 'sim_route' => $sim['sim_route'] ?? null])) }}"
                               data-hsd-all class="ml-1 text-xs font-semibold text-brand-700 hover:underline">Pilih semua</a>
                        @endif
                        @if($hsdChosen !== [])
                            <button type="submit" name="hsd" value="none" class="ml-1 text-xs font-semibold text-gray-500 hover:text-red-700 hover:underline">Kosongkan</button>
                        @endif
                    </form>
                    @if($hsdSources !== null)
                        <p class="hidden print:block mt-2 text-xs text-gray-600">
                            Sumber HSD dihitung:
                            <strong>{{ $hsdChosen === [] ? 'Tidak ada sumber dipilih' : implode(', ', array_map(static fn (string $source): string => ucfirst(FuelRates::HSD_SOURCES[$source]), $hsdChosen)) }}</strong>
                        </p>
                    @endif
                @endif

                <div data-view="grafik">
                    @if($chart)
                        @php
                            $geo = $plot($chart);
                            $lastOutside = array_key_last($chart['outside']);
                            $calloutIndex = $lastOutside === null ? null : array_search($lastOutside, array_column($chart['points'], 'month'), true);
                            $thin = collect($vessel['months'])
                                ->filter(static fn (array $month): bool => $monthValue($key, $month['rates']) === null)
                                ->map(static fn (array $month): string => MVH::monthName($month['month']) . ' (' . $month['rates']['coverage']['reports'] . ' laporan)')
                                ->implode(', ');
                            $bandTop = ($geo['top'])(min($chart['upper'], $geo['hi']));
                            $bandBottom = ($geo['top'])(max($chart['lower'], $geo['lo']));
                            $chartMinWidth = max(560, count($chart['points']) * 56);
                        @endphp
                        <ul aria-label="Keterangan grafik" class="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-600" data-center-explain title="{{ $centerExplain[$key] }}">
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-0.5 w-4 rounded" style="background: {{ $color }}"></span>Per bulan</li>
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="w-4 border-t border-gray-500"></span>Rata-rata periode {{ MVH::fmt($chart['center'], $metric['decimals']) }} {{ $metric['unit'] }}</li>
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-4 rounded-sm" style="background: {{ $washes[$metric['fuel']] }}"></span>Kisaran normal {{ MVH::fmt(max(0, $chart['lower']), $metric['decimals']) }}–{{ MVH::fmt($chart['upper'], $metric['decimals']) }} {{ $metric['unit'] }}</li>
                            @if($chart['outside'])
                                <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-2.5 rounded-full" style="background: #b45309"></span>Bulan di luar kisaran normal</li>
                            @endif
                        </ul>
                        <div class="mt-2 overflow-x-auto pb-1">
                            <div class="maritime-chart-wrap" style="height: 344px; min-width: {{ $chartMinWidth }}px">
                                <div class="maritime-chart-plot">
                                    <span aria-hidden="true" data-axis="{{ $key }}-y" class="absolute -top-9 right-[calc(100%+8px)] whitespace-nowrap text-[11px] font-medium text-gray-500">{{ ['me_nm' => 'L/NM', 'mfo_24h' => 'L per 24 jam', 'hsd_day' => 'L per hari'][$key] }}</span>
                                    <span aria-hidden="true" data-axis="{{ $key }}-x" class="absolute right-[calc(100%+8px)] top-[calc(100%+10px)] text-[11px] leading-[15px] text-gray-500">Bulan</span>
                                    @foreach($geo['ticks'] as $tick)
                                        <span aria-hidden="true" class="absolute inset-x-0 h-px bg-gray-100" style="top: {{ ($geo['top'])($tick) }}%"></span>
                                        <span aria-hidden="true" class="absolute right-[calc(100%+8px)] -translate-y-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-500" style="top: {{ ($geo['top'])($tick) }}%">{{ MVH::fmt($tick, $tick == floor($tick) ? 0 : 1) }}</span>
                                    @endforeach
                                    <span aria-hidden="true" data-band style="top: {{ $bandTop }}%; height: {{ round($bandBottom - $bandTop, 2) }}%; background: {{ $washes[$metric['fuel']] }}" class="absolute inset-x-0"></span>
                                    <span aria-hidden="true" class="absolute inset-x-0 border-t border-dashed border-gray-400" style="top: {{ ($geo['top'])($chart['center']) }}%"></span>
                                    <span aria-hidden="true" class="absolute left-[calc(100%+8px)] w-24 -translate-y-1/2 text-[11px] leading-tight text-gray-600 max-sm:hidden" style="top: {{ ($geo['top'])($chart['center']) }}%">rata-rata<br><strong class="font-semibold text-gray-900">{{ MVH::fmt($chart['center'], $metric['decimals']) }} {{ $metric['unit'] }}</strong></span>
                                    <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible">
                                        <path d="{{ $geo['line'] }}" fill="none" stroke="{{ $color }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                    </svg>
                                    @foreach($chart['points'] as $i => $point)
                                        @continue($point['value'] === null)
                                        @php
                                            $signal = $chart['outside'][$point['month']] ?? null;
                                            $thinPoint = isset($monthRates[$point['month']]) && $eligible($key, $monthRates[$point['month']]['rates']) < 5;
                                        @endphp
                                        <span data-point="{{ $point['month'] }}" data-value="{{ MVH::fmt($point['value'], $metric['decimals'] + 1) }}"@if($thinPoint) data-thin @endif @if($signal) data-outside="{{ $signal }}" @endif
                                              title="{{ MVH::monthName($point['month']) }}: {{ MVH::fmt($point['value'], $metric['decimals']) }} {{ $metric['unit'] }}{{ $key === 'me_nm' && isset($monthRates[$point['month']]) ? ' (' . MVH::meSplit($monthRates[$point['month']]['rates']['per_nm'], $hsdVessel) . ')' : '' }}{{ $key !== 'me_nm' && isset($monthRates[$point['month']]) && ($pointParts = MVH::engineParts($key === 'mfo_24h' ? $monthRates[$point['month']]['rates']['per_24h']['parts'] : $hsdParts($monthRates[$point['month']]['rates']['per_day']['parts']))) !== '' ? ' (' . $pointParts . ')' : '' }}{{ isset($monthRates[$point['month']]) ? ' · dari ' . $eligible($key, $monthRates[$point['month']]['rates']) . ' laporan' : '' }}{{ $signal ? ' · ' . $meaningOf($key, $point['month'], $signal)['text'] : '' }}{{ $key === 'hsd_day' && isset($reefersByMonth[$point['month']]) ? ($reefersByMonth[$point['month']]['max'] > 0 ? ' · reefer rata-rata ' . MVH::fmt($reefersByMonth[$point['month']]['avg'], 0) . ', paling banyak ' . $reefersByMonth[$point['month']]['max'] : ' · tanpa reefer') : '' }}"
                                              style="left: {{ ($geo['left'])($i) }}%; top: {{ ($geo['top'])($point['value']) }}%; {{ $thinPoint ? 'background: #fff; box-shadow: inset 0 0 0 2px ' . ($signal ? '#b45309' : $color) : 'background: ' . ($signal ? '#b45309' : $color) }}"
                                              class="absolute -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white {{ $signal ? 'h-3 w-3 z-10' : 'h-[9px] w-[9px]' }}"></span>
                                    @endforeach
                                    @if($calloutIndex !== false && $calloutIndex !== null)
                                        @php
                                            $calloutPoint = $chart['points'][$calloutIndex];
                                            $calloutSide = $chart['outside'][$lastOutside];
                                            [$calloutLeft, $calloutTop] = [($geo['left'])($calloutIndex), ($geo['top'])($calloutPoint['value'])];
                                            $calloutX = $calloutLeft <= 22 ? '0%' : ($calloutLeft >= 78 ? '-100%' : '-50%');
                                            $calloutY = (($calloutSide === 'atas' && $calloutTop >= 22) || ($calloutSide === 'bawah' && $calloutTop > 72)) ? 'calc(-100% - 12px)' : '12px';
                                            $calloutShift = $calloutX . ', ' . $calloutY;
                                            $calloutMeaning = $meaningOf($key, $lastOutside, $calloutSide);
                                        @endphp
                                        <span class="absolute z-20 flex max-w-[14rem] flex-col items-center rounded-md border border-amber-300 bg-white/95 px-2.5 py-1 text-center shadow-sm sm:max-w-[17rem]"
                                              style="left: {{ $calloutLeft }}%; top: {{ $calloutTop }}%; transform: translate({{ $calloutShift }})">
                                            <strong class="text-xs font-semibold leading-4 tabular-nums text-gray-900">{{ MVH::fmt($calloutPoint['value'], $metric['decimals']) }} {{ $metric['unit'] }}</strong>
                                            <span class="text-[11px] font-medium leading-tight text-amber-800 break-words" data-callout>{{ MVH::monthName($lastOutside) }} · {{ $calloutMeaning['kind'] === 'kecepatan' ? 'kapal lebih ' . (str_contains($calloutMeaning['text'], 'lebih lambat') ? 'lambat' : 'cepat') : $calloutMeaning['text'] }}</span>
                                        </span>
                                    @endif
                                    @foreach($chart['points'] as $i => $point)
                                        <span aria-hidden="true" class="absolute top-[calc(100%+10px)] flex -translate-x-1/2 flex-col items-center whitespace-nowrap text-[11px] leading-[15px] {{ $point['value'] === null ? 'text-gray-400' : 'text-gray-600' }}" style="left: {{ ($geo['left'])($i) }}%">
                                            <span class="max-sm:hidden">{{ $carbonMonth($point['month'])->translatedFormat('M') }}</span><span class="sm:hidden">{{ mb_substr($carbonMonth($point['month'])->translatedFormat('M'), 0, 1) }}</span>
                                            <span class="text-[10px] text-gray-400">{{ $i === 0 || str_ends_with($point['month'], '-01') ? substr($point['month'], 0, 4) : ' ' }}</span>
                                            <span class="pt-0.5 text-xs font-semibold tabular-nums text-gray-900" data-month-value="{{ $point['month'] }}">{{ MVH::fmt($point['value'], $metric['decimals']) }}</span>@if($point['value'] !== null && isset($monthRates[$point['month']]) && $eligible($key, $monthRates[$point['month']]['rates']) < 5)<span class="text-[10px] text-gray-500" data-month-thin>{{ $eligible($key, $monthRates[$point['month']]['rates']) }} laporan</span>@endif
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        @if($thin !== '' || $emptyMonths !== [])
                            <p class="mt-1.5 text-xs text-gray-500">
                                @if($thin !== '')Tidak ada titik untuk {{ $thin }}, karena laporannya tidak punya angka yang sah.@endif
                                @if($emptyMonths !== [])Tidak ada titik untuk {{ implode(', ', $emptyMonths) }}, karena tidak ada laporan At Sea di bulan itu.@endif
                            </p>
                        @endif
                    @elseif($key === 'mfo_24h' && $noMfo)
                        <p class="mt-3 text-sm text-gray-500">Grafik MFO tidak ditampilkan karena kapal ini tidak memakai MFO.</p>
                    @elseif($key === 'hsd_day' && $hsdSources === [])
                        <p class="mt-3 text-sm text-gray-500">Tidak ada sumber HSD yang dipilih. Pilih A/E, boiler, atau genset untuk menghitung HSD per hari.</p>
                    @else
                        <p class="mt-3 text-sm text-gray-500">Grafik bulanan membutuhkan minimal {{ VesselEvidence::MIN_MONTHS }} bulan laporan sah. Perlebar rentang tanggal, atau lihat angkanya pada tampilan Tabel.</p>
                    @endif
                </div>
            </div>
        @endforeach

        <div data-view="tabel" hidden tabindex="0" role="region" aria-label="Tabel angka BBM per bulan" class="mt-3.5 overflow-x-auto rounded-lg border border-gray-200">
            <table class="w-full min-w-[600px] text-left text-sm tabular-nums">
                <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600">
                    <tr>
                        <th class="p-2.5">Bulan</th>
                        <th class="p-2.5 text-right">Laporan sah</th>
                        @foreach($metrics as $metric)
                            <th class="p-2.5 text-right">{{ $metric['label'] }} ({{ $metric['unit'] }})</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($vessel['months'] as $month)
                        <tr class="border-b border-gray-100 hover:bg-gray-50/80"><td class="p-2">{{ MVH::monthName($month['month']) }}</td>
                            <td class="p-2 text-right">{{ $month['rates']['per_nm']['reports'] }}</td>
                            @foreach($metrics as $key => $metric)
                                @php
                                    $value = $monthValue($key, $month['rates']);
                                    $signal = $metric['chart']['outside'][$month['month']] ?? null;
                                    $meaning = $signal ? $meaningOf($key, $month['month'], $signal) : null;
                                @endphp
                                <td class="p-2 text-right">
                                    @if($signal && $meaning['kind'] !== 'kecepatan')
                                        <span class="mr-1.5 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-800">{{ $kindShort[$meaning['kind']] ?? $meaning['text'] }}</span>
                                    @endif
                                    @if($value === null)
                                        <span class="text-xs text-gray-400">kurang data</span>
                                    @else
                                        {{ MVH::fmt($value, $metric['decimals']) }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>
