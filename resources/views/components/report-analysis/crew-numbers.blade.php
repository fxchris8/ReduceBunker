@props([
    'crew',
    'start',
    'end',
    'vesselId' => null,
    'fleet' => null,
])

@php
    use App\Services\CrewNumbers;
    use App\Services\VesselEvidence;
    use App\Support\MaritimeViewHelper as MVH;

    $crewConstant = static fn (array $pattern): string => MVH::fmt(
        $pattern['value'],
        $pattern['code'] === 'per_nm' ? 2 : (fmod((float) $pattern['value'], 1) != 0 ? 1 : 0)
    );
    $crewRule = static fn (array $pattern): string => match ($pattern['code']) {
        'per_jam' => $crewConstant($pattern) . ' L per jam layar',
        'per_hari' => $crewConstant($pattern) . ' L per hari',
        default => 'sekitar ' . $crewConstant($pattern) . ' L per NM',
    };
    $crewSpeed = static fn (array $speed): string => MVH::fmt($speed['low'], 1) === MVH::fmt($speed['high'], 1)
        ? MVH::fmt($speed['low'], 1) . ' knot'
        : MVH::fmt($speed['low'], 1) . '–' . MVH::fmt($speed['high'], 1) . ' knot';
    $crewNow = now('Asia/Jakarta');
    $crewSynced = static function (?string $synced) use ($crewNow): ?string {
        $age = CrewNumbers::age($synced, $crewNow);

        return $age === null
            ? null
            : $age['at']->locale('id')->translatedFormat('j M Y, H.i') . ' WIB' . ($age['ago'] ? ' (' . $age['ago'] . ')' : '');
    };
    $crewPeriod = MVH::day($start) . ' – ' . MVH::day($end);
    $crewMonths = collect(\Carbon\CarbonPeriod::create(\Carbon\Carbon::parse($start)->startOfMonth(), '1 month', \Carbon\Carbon::parse($end)->startOfMonth()))
        ->map(static fn ($date): string => $date->format('Y-m'))
        ->all();
    $crewColor = ['mfo' => '#0284c7', 'hsd' => '#f59e0b'];
    $crewVessel = $vesselId === null ? null : ($crew['vessels'][0] ?? null);
    $crewMin = VesselEvidence::MIN_FULL_DAYS;
    $crewSummary = match (true) {
        $vesselId === null && $crew['checkable'] === 0 => 'Belum ada kapal dengan cukup laporan berlayar 20–25 jam',
        $vesselId === null => count($crew['vessels']) . ' dari ' . $crew['checkable'] . ' kapal yang bisa diperiksa' . ($crew['short'] > 0 ? ' · ' . $crew['short'] . ' kapal belum cukup laporan' : ''),
        $crewVessel === null => $vesselId . ' tidak punya laporan At Sea pada periode ini',
        $crewVessel['pattern'] !== null => $vesselId . ' tetap ' . $crewRule($crewVessel['pattern']),
        $crewVessel['checked'] < $crewMin => $vesselId . ' belum cukup laporan',
        default => $vesselId . ' tidak punya angka tetap',
    };
    $crewTaken = $crewSynced($vesselId === null ? $crew['synced'] : ($crewVessel['synced'] ?? null));
@endphp

<details id="angka-kru" data-crew class="modern-accordion rounded-lg border border-gray-200 bg-white" @if($vesselId !== null) open @endif>
    <summary class="{{ MVH::SECTION_SUMMARY_CLASS }}">
        {{ MVH::chevron() }}
        <h2 class="text-sm font-semibold text-gray-900">BBM M/E dengan angka tetap</h2>
        <span class="text-xs text-gray-500">{{ $crewSummary }}@if($crewTaken) · diperbarui {{ $crewTaken }}@endif</span>
    </summary>

    <div class="space-y-3 border-t border-gray-200 px-5 pb-5 pt-4 text-sm">
        @if($vesselId === null)
            <p class="max-w-[92ch] text-xs text-gray-600">Pemakaian BBM mesin utama biasanya naik kalau kapal lebih cepat. Daftar ini mencatat kapal yang BBM M/E-nya tetap di satu angka pada sedikitnya separuh laporan berlayar 20–25 jam.</p>
        @endif

        <details class="text-xs text-gray-600" data-crew-calc>
            <summary class="inline-flex cursor-pointer items-center gap-1 font-medium text-brand-700 hover:underline">
                <i class="fas fa-info-circle text-[11px]" aria-hidden="true"></i> Kriteria pemeriksaan
            </summary>
            <ul class="mt-2 max-w-[100ch] list-disc space-y-1 pl-5 text-gray-600">
                <li>Memeriksa laporan At Sea berlayar 20–25 jam yang BBM dan jamnya sah (minimal {{ $crewMin }} laporan).</li>
                <li><strong>Per jam layar:</strong> selisih maksimal {{ MVH::fmt(VesselEvidence::PATTERN_HOUR_TOLERANCE, 1) }} L/jam dari nilai paling sering muncul.</li>
                <li><strong>Per hari:</strong> nilai liter BBM M/E yang sama persis di banyak laporan.</li>
                <li><strong>Per NM:</strong> selisih maksimal {{ round(100 * VesselEvidence::PATTERN_NM_TOLERANCE) }}% dari nilai tengah L/NM.</li>
                <li>Data berasal dari laporan harian At Sea yang telah tersinkronisasi (satuan m³ otomatis dikonversi ke liter).</li>
            </ul>
        </details>

        @if($vesselId === null)
            @if($crew['vessels'] === [])
                <p class="text-sm text-gray-600">Tidak ada kapal yang menulis BBM M/E dengan angka tetap pada {{ $crewPeriod }}.</p>
            @else
                <div class="overflow-x-auto rounded-lg border border-gray-200" tabindex="0" role="region" aria-label="Kapal yang menulis BBM M/E dengan angka tetap">
                    <table class="w-full min-w-[840px] text-left text-sm tabular-nums">
                        <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600">
                            <tr>
                                <th class="p-2.5">Kapal</th>
                                <th class="p-2.5">Angka tetap</th>
                                <th class="p-2.5 text-right">Laporan cocok</th>
                                <th class="p-2.5">Kecepatan di laporan cocok</th>
                                <th class="p-2.5">Tiap bulan, {{ MVH::monthName(reset($crewMonths)) }} – {{ MVH::monthName(end($crewMonths)) }}</th>
                                <th class="p-2.5">Terakhir cocok</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($crew['vessels'] as $vessel)
                                @php $pattern = $vessel['pattern']; @endphp
                                <tr class="hover:bg-gray-50/80" data-crew-vessel="{{ $vessel['id'] }}">
                                    <td class="p-2.5">
                                        <a class="font-semibold text-brand-700 hover:underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vessel['id'], 'start_date' => $start, 'end_date' => $end]) }}#angka-kru">{{ $vessel['id'] }}</a>
                                        <span class="text-gray-600">{{ $vessel['name'] }}</span>
                                    </td>
                                    <td class="p-2.5">{{ $crewRule($pattern) }}</td>
                                    <td class="whitespace-nowrap p-2.5 text-right">{{ $pattern['matched'] }} dari {{ $pattern['days'] }} <span class="text-gray-500">({{ round(100 * $pattern['share']) }}%)</span></td>
                                    <td class="whitespace-nowrap p-2.5">
                                        @if($pattern['speed'])
                                            {{ $crewSpeed($pattern['speed']) }}
                                        @else
                                            <span class="text-gray-400" title="Tidak ada speed yang lolos pemeriksaan di laporan-laporan ini.">—</span>
                                        @endif
                                    </td>
                                    <td class="p-2.5">
                                        <span class="inline-flex h-[22px] items-end gap-[3px] align-middle"
                                              role="img"
                                              aria-label="Laporan cocok per bulan: {{ implode(', ', array_map(static fn (string $month): string => MVH::monthName($month) . ' ' . $vessel['months'][$month][0] . ' dari ' . $vessel['months'][$month][1], array_keys($vessel['months']))) }}">
                                            @foreach($crewMonths as $month)
                                                @if(isset($vessel['months'][$month]))
                                                    <span class="relative block h-[22px] w-[9px] overflow-hidden rounded-sm bg-gray-100"
                                                          title="{{ MVH::monthName($month) }}: {{ $vessel['months'][$month][0] }} dari {{ $vessel['months'][$month][1] }} laporan cocok">
                                                        <span class="absolute inset-x-0 bottom-0 block" style="height: {{ round(100 * $vessel['months'][$month][0] / $vessel['months'][$month][1]) }}%; background: {{ $crewColor[$vessel['fuel']] }}"></span>
                                                    </span>
                                                @else
                                                    <span class="block h-[22px] w-[9px] border-b-2 border-gray-300" title="{{ MVH::monthName($month) }}: tidak ada laporan yang dicek"></span>
                                                @endif
                                            @endforeach
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap p-2.5">{{ $vessel['last'] ? MVH::day($vessel['last']) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @elseif($crewVessel === null)
            <p class="text-gray-700">Tidak ada laporan At Sea untuk {{ $vesselId }} pada {{ $crewPeriod }}.</p>
        @elseif($crewVessel['pattern'] === null)
            @if($crewVessel['checked'] < $crewMin)
                <p class="text-gray-700">
                    <span data-crew-status="kurang" class="mr-1 rounded bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-700">Belum cukup laporan</span>
                    Belum bisa diperiksa, karena laporan berlayar 20–25 jam dengan mesin utama memakai {{ strtoupper($crewVessel['fuel']) }} baru {{ $crewVessel['checked'] }} (perlu {{ $crewMin }}). Pilih periode yang lebih panjang.
                </p>
            @else
                <p class="text-gray-700">
                    <span data-crew-status="tidak" class="mr-1 rounded bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">Tidak ada angka tetap</span>
                    BBM M/E {{ strtoupper($crewVessel['fuel']) }} tidak tetap di satu angka pada {{ $crewPeriod }}. Yang dicek {{ $crewVessel['checked'] }} laporan berlayar 20–25 jam: per jam layar, per hari, dan per NM.
                </p>
            @endif
            <p class="text-xs text-gray-500">Data diambil {{ $crewTaken ?? 'pada jam yang tidak tercatat' }}.</p>
        @else
            @php
                $pattern = $crewVessel['pattern'];
                $fuelName = strtoupper($crewVessel['fuel']);
                $reports = $crewVessel['reports'];
                $example = collect($reports)->firstWhere('match', true);
                $hoursText = static fn (float $hours): string => MVH::fmt($hours, fmod($hours, 1) != 0 ? 1 : 0);
                $formula = match ($pattern['code']) {
                    'per_jam' => $crewConstant($pattern) . ' L × jam layar',
                    'per_hari' => $crewConstant($pattern) . ' L setiap laporan, berapa pun jam layarnya',
                    default => $crewConstant($pattern) . ' L × jarak (NM)',
                };
                $exampleText = $example === null ? null : 'Contoh ' . MVH::day($example['date']) . ': ' . match ($pattern['code']) {
                    'per_jam' => $crewConstant($pattern) . ' × ' . $hoursText($example['hours']) . ' jam = ' . MVH::fmt($example['expected'], fmod($example['expected'], 1) != 0 ? 1 : 0) . ' L. Laporan menulis ' . MVH::fmt($example['fuel'], 0) . ' L.',
                    'per_hari' => 'laporan menulis ' . MVH::fmt($example['fuel'], 0) . ' L untuk ' . $hoursText($example['hours']) . ' jam layar.',
                    default => $crewConstant($pattern) . ' × ' . MVH::fmt($example['nm'], 1) . ' NM = ' . MVH::fmt($example['expected'], 0) . ' L. Laporan menulis ' . MVH::fmt($example['fuel'], 0) . ' L.',
                };
                $skipped = array_filter([
                    $crewVessel['skipped']['hours'] ? [$crewVessel['skipped']['hours'], 'jam layarnya di luar 20–25 jam atau angkanya tidak sah'] : null,
                    $crewVessel['skipped']['fuel'] ? [$crewVessel['skipped']['fuel'], 'mesin utama terutama memakai ' . ($crewVessel['fuel'] === 'mfo' ? 'HSD' : 'MFO')] : null,
                    $crewVessel['skipped']['distance'] ? [$crewVessel['skipped']['distance'], 'jaraknya tidak sah'] : null,
                ]);
                $skippedText = match (count($skipped)) {
                    0 => '',
                    1 => ' Ada ' . reset($skipped)[0] . ' laporan At Sea lain yang tidak dicek, karena ' . reset($skipped)[1] . '.',
                    default => ' Ada ' . array_sum(array_column($skipped, 0)) . ' laporan At Sea lain yang tidak dicek: ' . implode(', ', array_map(static fn (array $part): string => $part[0] . ' karena ' . $part[1], $skipped)) . '.',
                };
                $majority = $crewVessel['majority'];
                $firstCounted = array_key_first($crewVessel['months']);
                $majorityText = $majority === null
                    ? 'Belum ada bulan yang sedikitnya separuh laporannya cocok.'
                    : 'Sedikitnya separuh laporan cocok pada ' . ($majority['from'] === $majority['to']
                        ? MVH::monthName($majority['from'])
                        : (substr($majority['from'], 0, 4) === substr($majority['to'], 0, 4)
                            ? \Carbon\Carbon::parse($majority['from'] . '-01')->locale('id')->translatedFormat('M')
                            : MVH::monthName($majority['from'])) . ' – ' . MVH::monthName($majority['to']))
                        . ($majority['to_end'] ? ', sampai bulan terakhir yang punya laporan.' : '. Sesudahnya kurang dari separuh laporan yang cocok.')
                        . ($majority['from'] === $firstCounted ? ' Deret ini sudah ada sejak awal periode. Pilih periode yang lebih panjang untuk melihat awalnya.' : '');
                $speed = $pattern['speed'];
                $perDecimals = $pattern['code'] === 'per_hari' ? 0 : 2;
                $perRange = MVH::fmt($pattern['low'], $perDecimals) === MVH::fmt($pattern['high'], $perDecimals)
                    ? 'selalu ' . ($perDecimals ? rtrim(rtrim(MVH::fmt($pattern['low'], $perDecimals), '0'), ',') : MVH::fmt($pattern['low'], 0)) . ' L'
                    : MVH::fmt($pattern['low'], $perDecimals) . '–' . MVH::fmt($pattern['high'], $perDecimals) . ' L';
                $whyText = match (true) {
                    $speed === null => 'Speed di laporan-laporan ini tidak ada yang lolos pemeriksaan, jadi angka tetap ini belum bisa dibandingkan dengan kecepatan.',
                    MVH::fmt($speed['low'], 1) === MVH::fmt($speed['high'], 1) => 'Kecepatan di laporan-laporan ini sama, ' . $crewSpeed($speed) . '. Pada kecepatan yang sama, BBM yang sama masih bisa terjadi.',
                    default => 'Pemakaian BBM mesin utama biasanya naik kalau kapal lebih cepat. Di laporan-laporan ini kecepatannya berubah, tetapi BBM M/E-nya tetap di satu angka.',
                };
            @endphp

            <p class="flex flex-wrap items-center gap-2">
                <span data-crew-status="tetap" class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Angka tetap</span>
                <span class="text-sm font-semibold text-gray-900">BBM M/E {{ $fuelName }} tetap {{ $crewRule($pattern) }} di {{ $pattern['matched'] }} dari {{ $pattern['days'] }} laporan ({{ round(100 * $pattern['share']) }}%)</span>
            </p>
            <p class="max-w-[92ch] text-gray-700">{{ $whyText }}</p>
            <ul class="max-w-[112ch] list-disc space-y-0.5 pl-5 text-xs text-gray-700" data-crew-facts>
                @if($speed)
                    <li>Kecepatan: {{ $crewSpeed($speed) }}@if($speed['reports'] < $pattern['matched']) (speed lolos pemeriksaan di {{ $speed['reports'] }} dari {{ $pattern['matched'] }} laporan)@endif</li>
                @endif
                <li>{{ ['per_jam' => 'BBM per jam', 'per_hari' => 'BBM per laporan', 'per_nm' => 'BBM per NM'][$pattern['code']] }}: {{ $perRange }}</li>
                <li>Waktu: pertama {{ MVH::day($crewVessel['first']) }}, terakhir {{ MVH::day($crewVessel['last']) }}. {{ $majorityText }}</li>
            </ul>
            <p class="max-w-[112ch] text-xs text-gray-700">Cara mencocokkan: BBM M/E {{ $fuelName }} = {{ $formula }}.@if($exampleText) {{ $exampleText }}@endif</p>
            <dl class="grid max-w-[112ch] gap-x-5 gap-y-1 text-xs sm:grid-cols-[max-content_minmax(0,1fr)]">
                <dt class="font-medium text-gray-500">Laporan dicek</dt>
                <dd class="text-gray-700">{{ $crewVessel['checked'] }} laporan berlayar 20–25 jam dengan mesin utama memakai {{ $fuelName }}, {{ $crewPeriod }}.{{ $skippedText }}</dd>
                <dt class="font-medium text-gray-500">Data diambil</dt>
                <dd class="text-gray-700">{{ $crewTaken ?? 'Jamnya tidak tercatat' }}.</dd>
            </dl>

            @if($crewVessel['stale'])
                <p class="max-w-[112ch] rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900" data-crew-stale>
                    Laporan {{ MVH::day($crewVessel['latest_report']) }} diambil pukul {{ str_replace(':', '.', substr($crewVessel['latest_synced'], 11, 5)) }} WIB, sebelum batas revisi 15.00. Isinya mungkin masih berubah sampai diambil ulang.
                </p>
            @endif

            <ul class="flex flex-wrap gap-1.5 text-xs" aria-label="Laporan cocok per bulan">
                @foreach($crewVessel['months'] as $month => [$matched, $checked])
                    <li class="rounded-md border px-2 py-0.5 {{ $matched / $checked < VesselEvidence::FIXED_SHARE ? 'border-amber-300 bg-amber-50 text-amber-900' : 'border-gray-200 bg-gray-50 text-gray-700' }}">
                        <span class="font-semibold">{{ MVH::monthName($month) }}</span> · {{ $matched }} dari {{ $checked }}
                    </li>
                @endforeach
            </ul>

            <div class="max-h-[22rem] overflow-auto rounded-lg border border-gray-200" tabindex="0" role="region" aria-label="Laporan asli {{ $vesselId }}">
                <table class="w-full min-w-[760px] text-left text-sm tabular-nums">
                    <thead class="sticky top-0 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600 shadow-[inset_0_-1px_0_#e5e7eb]">
                        <tr>
                            <th class="p-2.5">Tanggal</th>
                            <th class="p-2.5 text-right">Jam layar</th>
                            <th class="p-2.5 text-right">Jarak (NM)</th>
                            <th class="p-2.5 text-right">BBM M/E {{ $fuelName }} tertulis (L)</th>
                            @if($pattern['code'] === 'per_jam')
                                <th class="p-2.5 text-right">Per jam (L/jam)</th>
                                <th class="p-2.5 text-right">{{ $crewConstant($pattern) }} × jam (L)</th>
                                <th class="p-2.5 text-right">Selisih (L)</th>
                            @elseif($pattern['code'] === 'per_hari')
                                <th class="p-2.5 text-right">Selisih dari {{ $crewConstant($pattern) }} (L)</th>
                            @else
                                <th class="p-2.5 text-right">Per NM (L/NM)</th>
                                <th class="p-2.5 text-right">Selisih dari {{ $crewConstant($pattern) }} (%)</th>
                            @endif
                            <th class="p-2.5">Cocok</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($reports as $report)
                            <tr data-crew-report class="{{ $report['match'] ? 'hover:bg-gray-50/80' : 'bg-amber-50/70' }}">
                                <td class="whitespace-nowrap p-2">
                                    <a class="font-medium text-brand-700 hover:underline"
                                       href="{{ route('report.analysis.data', ['type' => 'sea', 'vessel_id' => $vesselId, 'start_date' => $report['date'], 'end_date' => $report['date']]) }}"
                                       title="Buka laporan ini di Data sumber">{{ MVH::day($report['date']) }}</a>
                                </td>
                                <td class="p-2 text-right">{{ $hoursText($report['hours']) }}@if($report['hours_written'] !== null)<span class="block text-xs text-gray-500">tertulis {{ $hoursText($report['hours_written']) }}</span>@endif</td>
                                <td class="p-2 text-right">{{ MVH::fmt($report['nm'], 1) }}@if($report['nm_written'] !== null)<span class="block text-xs text-gray-500">tertulis {{ MVH::fmt($report['nm_written'], 1) }}</span>@endif</td>
                                <td class="p-2 text-right">{{ MVH::fmt($report['fuel'], 0) }}@if($report['fuel_written'] !== null)<span class="block text-xs text-gray-500">tertulis {{ rtrim(rtrim(MVH::fmt($report['fuel_written'], 3), '0'), ',') }}</span>@endif</td>
                                @if($pattern['code'] === 'per_jam')
                                    <td class="p-2 text-right">{{ MVH::fmt($report['per'], 2) }}</td>
                                    <td class="p-2 text-right">{{ MVH::fmt($report['expected'], 1) }}</td>
                                    <td class="p-2 text-right">{{ MVH::fmt($report['diff'], 1) }}</td>
                                @elseif($pattern['code'] === 'per_hari')
                                    <td class="p-2 text-right">{{ MVH::fmt($report['diff'], 0) }}</td>
                                @else
                                    <td class="p-2 text-right">{{ MVH::fmt($report['per'], 2) }}</td>
                                    <td class="p-2 text-right">{{ MVH::fmt(100 * ($report['per'] / $pattern['value'] - 1), 1) }}</td>
                                @endif
                                <td class="p-2 {{ $report['match'] ? 'text-emerald-700 font-medium' : 'font-semibold text-amber-800' }}">{{ $report['match'] ? 'ya' : 'tidak' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if($vesselId !== null)
            <p>
                <a class="text-xs font-semibold text-brand-700 hover:underline"
                   href="{{ route('report.analysis.checks', array_filter(['start_date' => $start, 'end_date' => $end, 'fleet' => $fleet])) }}#angka-kru">&larr; Lihat semua kapal</a>
            </p>
        @endif
    </div>
</details>
