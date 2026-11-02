{{-- Kapal yang BBM M/E-nya tetap di satu angka walaupun kecepatannya berubah (CrewNumbers, aturan VesselEvidence::patterns yang sama dengan halaman kapal).
     Tanpa kapal terpilih: daftar kapal. Dengan kapal: apa yang janggal, cara mencocokkan, sumber data, dan setiap laporan yang dicek. --}}
@php
    $crewDay = static fn (string $date) => \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('j M Y');
    $crewMonth = static fn (string $month) => \Carbon\Carbon::parse($month.'-01')->locale('id')->translatedFormat('M Y');
    $crewNum = static fn (float $value, int $decimals = 0) => number_format($value, $decimals, ',', '.');
    // Angka per NM adalah nilai tengah, jadi ditulis dua desimal: hasil kalkulator mentor sama dengan kolom rumus.
    $crewConstant = static fn (array $pattern) => $crewNum($pattern['value'], $pattern['code'] === 'per_nm' ? 2 : (fmod($pattern['value'], 1) != 0 ? 1 : 0));
    $crewRule = static fn (array $pattern) => match ($pattern['code']) {
        'per_jam' => $crewConstant($pattern).' L per jam layar', 'per_hari' => $crewConstant($pattern).' L per hari', default => 'sekitar '.$crewConstant($pattern).' L per NM' };
    // Kisaran speed di laporan yang cocok dengan angka tetap: pembanding yang membuat angka tetap itu janggal.
    $crewSpeed = static fn (array $speed) => $crewNum($speed['low'], 1) === $crewNum($speed['high'], 1)
        ? $crewNum($speed['low'], 1).' knot' : $crewNum($speed['low'], 1).'–'.$crewNum($speed['high'], 1).' knot';
    $crewNow = now('Asia/Jakarta');
    $crewSynced = static function (?string $synced) use ($crewNow): ?string {
        $age = \App\Services\CrewNumbers::age($synced, $crewNow);

        return $age === null ? null : $age['at']->locale('id')->translatedFormat('j M Y, H.i').' WIB'.($age['ago'] ? ' ('.$age['ago'].')' : '');
    };
    $crewPeriod = $crewDay($start).' – '.$crewDay($end);
    $crewMonths = collect(\Carbon\CarbonPeriod::create(\Carbon\Carbon::parse($start)->startOfMonth(), '1 month', \Carbon\Carbon::parse($end)->startOfMonth()))
        ->map(fn ($date) => $date->format('Y-m'))->all();
    $crewColor = ['mfo' => '#2a78d6', 'hsd' => '#eb6834'];
    $crewVessel = $vesselId === null ? null : ($crew['vessels'][0] ?? null);
    $crewMin = \App\Services\VesselEvidence::MIN_FULL_DAYS;
    $crewSummary = match (true) {
        $vesselId === null && $crew['checkable'] === 0 => 'Belum ada kapal dengan cukup laporan berlayar 20–25 jam',
        $vesselId === null => count($crew['vessels']).' dari '.$crew['checkable'].' kapal yang bisa diperiksa'.($crew['short'] > 0 ? ' · '.$crew['short'].' kapal belum cukup laporan' : ''),
        $crewVessel === null => $vesselId.' tidak punya laporan At Sea pada periode ini',
        $crewVessel['pattern'] !== null => $vesselId.' tetap '.$crewRule($crewVessel['pattern']),
        $crewVessel['checked'] < $crewMin => $vesselId.' belum cukup laporan',
        default => $vesselId.' tidak punya angka tetap',
    };
    $crewTaken = $crewSynced($vesselId === null ? $crew['synced'] : ($crewVessel['synced'] ?? null));
@endphp
<details id="angka-kru" data-crew class="rounded border border-gray-200 bg-white" @if($vesselId !== null) open @endif>
    <summary class="flex cursor-pointer list-none flex-wrap items-baseline gap-x-3 gap-y-1 px-6 py-4 [&::-webkit-details-marker]:hidden"><svg aria-hidden="true" viewBox="0 0 12 12" class="route-chevron h-3 w-3 shrink-0 self-center text-gray-500 transition-transform" fill="currentColor"><path d="M4 2.5 8 6l-4 3.5z"/></svg><h2 class="text-base font-semibold text-gray-900">BBM M/E dengan angka tetap</h2><span class="text-sm text-gray-600">{{ $crewSummary }}@if($crewTaken) · data diambil {{ $crewTaken }}@endif</span></summary>
    <div class="space-y-3 border-t border-gray-200 px-6 pb-5 pt-4 text-sm">
        @if($vesselId === null)
            <p class="max-w-[92ch] text-gray-600">Pemakaian BBM mesin utama biasanya naik kalau kapal lebih cepat. Di kapal-kapal ini, BBM M/E di sedikitnya separuh laporan berlayar 20–25 jam sama dengan satu angka tetap per jam layar, per hari, atau per NM. Kolom Kecepatan menunjukkan kisaran kecepatan di laporan-laporan itu. Karena itu, naik-turun BBM M/E kapal ini per bulan atau per rute hanya mengikuti jam dan jarak yang ditulis. Buka satu kapal untuk mencocokkan laporan aslinya dengan kalkulator.</p>
        @endif
        <details class="text-xs text-gray-600" data-crew-calc>
            <summary class="cursor-pointer">Cara hitung</summary>
            <ul class="mt-2 max-w-[100ch] list-disc space-y-1 pl-5">
                <li><strong>Laporan yang dicek</strong> adalah laporan At Sea berlayar 20–25 jam yang BBM dan jamnya sah, dan mesin utamanya terutama memakai jenis BBM itu. Kapal baru diperiksa kalau laporan seperti ini ada sedikitnya {{ $crewMin }}. Kapal dengan laporan lebih sedikit dihitung sebagai belum cukup laporan.</li>
                <li><strong>Per jam layar:</strong> BBM M/E dibagi jam layar. Angka tetapnya angka per jam yang paling sering muncul, sampai 0,1 L. Laporan cocok kalau selisihnya paling banyak {{ $crewNum(\App\Services\VesselEvidence::PATTERN_HOUR_TOLERANCE, 1) }} L per jam.</li>
                <li><strong>Per hari:</strong> BBM M/E yang ditulis sama persis, dalam liter, di banyak laporan.</li>
                <li><strong>Per NM:</strong> BBM M/E dibagi jarak. Laporan cocok kalau berselisih paling banyak {{ round(100 * \App\Services\VesselEvidence::PATTERN_NM_TOLERANCE) }}% dari nilai tengahnya.</li>
                <li>Kapal masuk daftar kalau sedikitnya separuh laporan yang dicek cocok. Kalau lebih dari satu cara cocok, yang ditampilkan cara dengan laporan cocok terbanyak. Halaman kapal memakai aturan yang sama.</li>
                <li><strong>Kecepatan</strong> adalah kisaran speed di laporan yang cocok, hanya dari speed yang lolos pemeriksaan. Kecepatan tidak dipakai untuk mencari angka tetap. Kecepatan hanya menjadi pembanding, karena pemakaian BBM mesin utama berubah mengikuti kecepatan.</li>
                <li><strong>Sumber:</strong> laporan At Sea dari API SPIL (<code>get-bunker-analysis</code>, <code>report_id {{ config('services.bunker_api.sea_report_id') }}</code>), disimpan di tabel <code>vessel_consumption_daily</code>. BBM yang ditulis dalam m³ atau dengan titik ribuan sudah dikali 1.000. Angka aslinya ada di Data sumber.</li>
                <li><strong>Waktu:</strong> jam pengambilan data dari API ditulis dalam WIB. Laporan yang diambil sebelum batas revisi 15.00 WIB di tanggalnya diberi catatan, karena laporannya masih bisa diubah.</li>
            </ul>
        </details>

        @if($vesselId === null)
            @if($crew['vessels'] === [])
                <p class="text-gray-700">Tidak ada kapal yang menulis BBM M/E dengan angka tetap pada {{ $crewPeriod }}.</p>
            @else
                <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Kapal yang menulis BBM M/E dengan angka tetap">
                    <table class="w-full min-w-[840px] text-left text-sm tabular-nums">
                        <thead class="border-b border-gray-300 text-xs font-semibold text-gray-600">
                            <tr><th class="p-2">Kapal</th><th class="p-2">Angka tetap</th><th class="p-2 text-right">Laporan cocok</th><th class="p-2">Kecepatan di laporan cocok</th>
                                <th class="p-2">Tiap bulan, {{ $crewMonth(reset($crewMonths)) }} – {{ $crewMonth(end($crewMonths)) }}</th><th class="p-2">Terakhir cocok</th></tr>
                        </thead>
                        <tbody>
                            @foreach($crew['vessels'] as $vessel)
                                @php $pattern = $vessel['pattern']; @endphp
                                <tr class="border-b border-gray-100" data-crew-vessel="{{ $vessel['id'] }}">
                                    <td class="p-2"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vessel['id'], 'start_date' => $start, 'end_date' => $end]) }}#angka-kru">{{ $vessel['id'] }}</a> <span class="text-gray-600">{{ $vessel['name'] }}</span></td>
                                    <td class="p-2">{{ $crewRule($pattern) }}</td>
                                    <td class="whitespace-nowrap p-2 text-right">{{ $pattern['matched'] }} dari {{ $pattern['days'] }} <span class="text-gray-500">({{ round(100 * $pattern['share']) }}%)</span></td>
                                    <td class="whitespace-nowrap p-2">@if($pattern['speed']){{ $crewSpeed($pattern['speed']) }}@else<span class="text-gray-500" title="Tidak ada speed yang lolos pemeriksaan di laporan-laporan ini.">—</span>@endif</td>
                                    {{-- Tinggi isi = bagian laporan yang cocok bulan itu. Bulan tanpa laporan yang dicek hanya garis dasar. --}}
                                    <td class="p-2"><span class="inline-flex h-[22px] items-end gap-[3px] align-middle" role="img" aria-label="Laporan cocok per bulan: {{ implode(', ', array_map(fn ($month) => $crewMonth($month).' '.$vessel['months'][$month][0].' dari '.$vessel['months'][$month][1], array_keys($vessel['months']))) }}">
                                        @foreach($crewMonths as $month)
                                            @if(isset($vessel['months'][$month]))
                                                <span class="relative block h-[22px] w-[9px] overflow-hidden rounded-sm bg-gray-100" title="{{ $crewMonth($month) }}: {{ $vessel['months'][$month][0] }} dari {{ $vessel['months'][$month][1] }} laporan cocok"><span class="absolute inset-x-0 bottom-0 block" style="height: {{ round(100 * $vessel['months'][$month][0] / $vessel['months'][$month][1]) }}%; background: {{ $crewColor[$vessel['fuel']] }}"></span></span>
                                            @else
                                                <span class="block h-[22px] w-[9px] border-b-2 border-gray-300" title="{{ $crewMonth($month) }}: tidak ada laporan yang dicek"></span>
                                            @endif
                                        @endforeach
                                    </span></td>
                                    <td class="whitespace-nowrap p-2">{{ $vessel['last'] ? $crewDay($vessel['last']) : '—' }}</td>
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
                <p class="text-gray-700"><span data-crew-status="kurang" class="mr-1 rounded bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-700">Belum cukup laporan</span> Belum bisa diperiksa, karena laporan berlayar 20–25 jam dengan mesin utama memakai {{ strtoupper($crewVessel['fuel']) }} baru {{ $crewVessel['checked'] }} (perlu {{ $crewMin }}). Pilih periode yang lebih panjang.</p>
            @else
                <p class="text-gray-700"><span data-crew-status="tidak" class="mr-1 rounded bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-700">Tidak ada angka tetap</span> BBM M/E {{ strtoupper($crewVessel['fuel']) }} tidak tetap di satu angka pada {{ $crewPeriod }}. Yang dicek {{ $crewVessel['checked'] }} laporan berlayar 20–25 jam: per jam layar, per hari, dan per NM.</p>
            @endif
            <p class="text-gray-600">Data diambil {{ $crewTaken ?? 'pada jam yang tidak tercatat' }}.</p>
        @else
            @php
                $pattern = $crewVessel['pattern'];
                $fuelName = strtoupper($crewVessel['fuel']);
                $reports = $crewVessel['reports'];
                $example = collect($reports)->firstWhere('match', true);
                $hoursText = static fn (float $hours) => $crewNum($hours, fmod($hours, 1) != 0 ? 1 : 0);
                $formula = match ($pattern['code']) {
                    'per_jam' => $crewConstant($pattern).' L × jam layar', 'per_hari' => $crewConstant($pattern).' L setiap laporan, berapa pun jam layarnya', default => $crewConstant($pattern).' L × jarak (NM)' };
                $exampleText = $example === null ? null : 'Contoh '.$crewDay($example['date']).': '.match ($pattern['code']) {
                    'per_jam' => $crewConstant($pattern).' × '.$hoursText($example['hours']).' jam = '.$crewNum($example['expected'], fmod($example['expected'], 1) != 0 ? 1 : 0).' L. Laporan menulis '.$crewNum($example['fuel']).' L.',
                    'per_hari' => 'laporan menulis '.$crewNum($example['fuel']).' L untuk '.$hoursText($example['hours']).' jam layar.',
                    default => $crewConstant($pattern).' × '.$crewNum($example['nm'], 1).' NM = '.$crewNum($example['expected']).' L. Laporan menulis '.$crewNum($example['fuel']).' L.' };
                $skipped = array_filter([
                    $crewVessel['skipped']['hours'] ? [$crewVessel['skipped']['hours'], 'jam layarnya di luar 20–25 jam atau angkanya tidak sah'] : null,
                    $crewVessel['skipped']['fuel'] ? [$crewVessel['skipped']['fuel'], 'mesin utama terutama memakai '.($crewVessel['fuel'] === 'mfo' ? 'HSD' : 'MFO')] : null,
                    $crewVessel['skipped']['distance'] ? [$crewVessel['skipped']['distance'], 'jaraknya tidak sah'] : null]);
                $skippedText = match (count($skipped)) {
                    0 => '',
                    1 => ' Ada '.reset($skipped)[0].' laporan At Sea lain yang tidak dicek, karena '.reset($skipped)[1].'.',
                    default => ' Ada '.array_sum(array_column($skipped, 0)).' laporan At Sea lain yang tidak dicek: '.implode(', ', array_map(fn ($part) => $part[0].' karena '.$part[1], $skipped)).'.',
                };
                $majority = $crewVessel['majority'];
                $firstCounted = array_key_first($crewVessel['months']);
                $majorityText = $majority === null ? 'Belum ada bulan yang sedikitnya separuh laporannya cocok.'
                    : 'Sedikitnya separuh laporan cocok pada '.($majority['from'] === $majority['to'] ? $crewMonth($majority['from']) : (substr($majority['from'], 0, 4) === substr($majority['to'], 0, 4)
                        ? \Carbon\Carbon::parse($majority['from'].'-01')->locale('id')->translatedFormat('M') : $crewMonth($majority['from'])).' – '.$crewMonth($majority['to']))
                    .($majority['to_end'] ? ', sampai bulan terakhir yang punya laporan.' : '. Sesudahnya kurang dari separuh laporan yang cocok.')
                    .($majority['from'] === $firstCounted ? ' Deret ini sudah ada sejak awal periode. Pilih periode yang lebih panjang untuk melihat awalnya.' : '');
                $columns = ['me_'.$crewVessel['fuel'], 'steam_time', ...($pattern['code'] === 'per_nm' ? ['steam_dist'] : [])];
                $corrected = collect($reports)->contains(fn ($report) => $report['fuel_written'] !== null || $report['hours_written'] !== null || $report['nm_written'] !== null);
                // Yang janggal: angka BBM tetap, sedangkan kecepatan di laporan yang sama berubah. Tanpa speed sah, pembandingnya tidak ada.
                $speed = $pattern['speed'];
                $perDecimals = $pattern['code'] === 'per_hari' ? 0 : 2;
                // Semua laporan sama setelah dibulatkan: tulis tanpa nol di belakang koma (170 L, bukan 170,00 L).
                $perRange = $crewNum($pattern['low'], $perDecimals) === $crewNum($pattern['high'], $perDecimals)
                    ? 'selalu '.($perDecimals ? rtrim(rtrim($crewNum($pattern['low'], $perDecimals), '0'), ',') : $crewNum($pattern['low'])).' L'
                    : $crewNum($pattern['low'], $perDecimals).'–'.$crewNum($pattern['high'], $perDecimals).' L';
                $whyText = match (true) {
                    $speed === null => 'Speed di laporan-laporan ini tidak ada yang lolos pemeriksaan, jadi angka tetap ini belum bisa dibandingkan dengan kecepatan.',
                    $crewNum($speed['low'], 1) === $crewNum($speed['high'], 1) => 'Kecepatan di laporan-laporan ini sama, '.$crewSpeed($speed).'. Pada kecepatan yang sama, BBM yang sama masih bisa terjadi.',
                    default => 'Pemakaian BBM mesin utama biasanya naik kalau kapal lebih cepat. Di laporan-laporan ini kecepatannya berubah, tetapi BBM M/E-nya tetap di satu angka.',
                };
            @endphp
            <p class="flex flex-wrap items-center gap-2"><span data-crew-status="tetap" class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Angka tetap</span><span class="text-[15px] font-semibold text-gray-900">BBM M/E {{ $fuelName }} tetap {{ $crewRule($pattern) }} di {{ $pattern['matched'] }} dari {{ $pattern['days'] }} laporan ({{ round(100 * $pattern['share']) }}%)</span></p>
            <p class="max-w-[92ch] text-gray-700">{{ $whyText }}</p>
            <ul class="max-w-[112ch] list-disc space-y-0.5 pl-5 text-gray-700" data-crew-facts>
                @if($speed)<li>Kecepatan: {{ $crewSpeed($speed) }}@if($speed['reports'] < $pattern['matched']) (speed lolos pemeriksaan di {{ $speed['reports'] }} dari {{ $pattern['matched'] }} laporan)@endif</li>@endif
                <li>{{ ['per_jam' => 'BBM per jam', 'per_hari' => 'BBM per laporan', 'per_nm' => 'BBM per NM'][$pattern['code']] }}: {{ $perRange }}</li>
                <li>Waktu: pertama {{ $crewDay($crewVessel['first']) }}, terakhir {{ $crewDay($crewVessel['last']) }}. {{ $majorityText }}</li>
            </ul>
            <p class="max-w-[92ch] text-gray-700">Karena itu, naik-turun BBM M/E kapal ini per bulan atau per rute hanya mengikuti jam dan jarak yang ditulis.</p>
            <p class="max-w-[112ch] text-gray-700">Cara mencocokkan: BBM M/E {{ $fuelName }} = {{ $formula }}.@if($exampleText) {{ $exampleText }}@endif</p>
            <dl class="grid max-w-[112ch] gap-x-5 gap-y-1.5 sm:grid-cols-[max-content_minmax(0,1fr)]">
                <dt class="text-gray-600">Laporan yang dicek</dt><dd>{{ $crewVessel['checked'] }} laporan berlayar 20–25 jam dengan mesin utama memakai {{ $fuelName }}, {{ $crewPeriod }}.{{ $skippedText }}</dd>
                <dt class="text-gray-600">Sumber data</dt><dd>Laporan At Sea dari API SPIL (<code>get-bunker-analysis</code>, <code>report_id {{ config('services.bunker_api.sea_report_id') }}</code>), disimpan di tabel <code>vessel_consumption_daily</code>, kolom {!! implode(', ', array_map(fn ($column) => '<code>'.e($column).'</code>', $columns)) !!}.@if($corrected) Angka yang ditulis dalam m³, dengan titik ribuan, atau kumulatif sudah dibetulkan. Angka tertulisnya ada di tabel.@endif</dd>
                <dt class="text-gray-600">Data diambil</dt><dd>{{ $crewTaken ?? 'Jamnya tidak tercatat' }}. Angka di panel ini dihitung ulang setiap halaman dibuka.</dd>
            </dl>
            @if($crewVessel['stale'])
                <p class="max-w-[112ch] rounded bg-amber-50 px-3 py-2 text-amber-900" data-crew-stale>Laporan {{ $crewDay($crewVessel['latest_report']) }} diambil pukul {{ str_replace(':', '.', substr($crewVessel['latest_synced'], 11, 5)) }} WIB, sebelum batas revisi 15.00. Isinya mungkin masih berubah sampai diambil ulang.</p>
            @endif
            <ul class="flex flex-wrap gap-1.5 text-xs" aria-label="Laporan cocok per bulan">
                @foreach($crewVessel['months'] as $month => [$matched, $checked])
                    <li class="rounded border px-2 py-0.5 {{ $matched / $checked < \App\Services\VesselEvidence::FIXED_SHARE ? 'border-amber-300 bg-amber-50 text-amber-900' : 'border-gray-200 bg-white text-gray-700' }}"><span class="font-semibold">{{ $crewMonth($month) }}</span> · {{ $matched }} dari {{ $checked }}</li>
                @endforeach
            </ul>
            <div class="max-h-[22rem] overflow-auto rounded border border-gray-200" tabindex="0" role="region" aria-label="Laporan asli {{ $vesselId }}">
                <table class="w-full min-w-[760px] text-left text-sm tabular-nums">
                    <thead class="sticky top-0 bg-white text-xs font-semibold text-gray-600">
                        <tr class="border-b border-gray-300">
                            <th class="p-2">Tanggal</th><th class="p-2 text-right">Jam layar</th><th class="p-2 text-right">Jarak (NM)</th><th class="p-2 text-right">BBM M/E {{ $fuelName }} tertulis (L)</th>
                            @if($pattern['code'] === 'per_jam')
                                <th class="p-2 text-right">Per jam (L/jam)</th><th class="p-2 text-right">{{ $crewConstant($pattern) }} × jam (L)</th><th class="p-2 text-right">Selisih (L)</th>
                            @elseif($pattern['code'] === 'per_hari')
                                <th class="p-2 text-right">Selisih dari {{ $crewConstant($pattern) }} (L)</th>
                            @else
                                <th class="p-2 text-right">Per NM (L/NM)</th><th class="p-2 text-right">Selisih dari {{ $crewConstant($pattern) }} (%)</th>
                            @endif
                            <th class="p-2">Cocok</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($reports as $report)
                            <tr data-crew-report class="border-b border-gray-100 {{ $report['match'] ? '' : 'bg-amber-50' }}">
                                <td class="whitespace-nowrap p-2"><a class="text-red-700 underline" href="{{ route('report.analysis.data', ['type' => 'sea', 'vessel_id' => $vesselId, 'start_date' => $report['date'], 'end_date' => $report['date']]) }}" title="Buka laporan ini di Data sumber">{{ $crewDay($report['date']) }}</a></td>
                                <td class="p-2 text-right">{{ $hoursText($report['hours']) }}@if($report['hours_written'] !== null)<span class="block text-xs text-gray-500">tertulis {{ $hoursText($report['hours_written']) }}</span>@endif</td>
                                <td class="p-2 text-right">{{ $crewNum($report['nm'], 1) }}@if($report['nm_written'] !== null)<span class="block text-xs text-gray-500">tertulis {{ $crewNum($report['nm_written'], 1) }}</span>@endif</td>
                                <td class="p-2 text-right">{{ $crewNum($report['fuel']) }}@if($report['fuel_written'] !== null)<span class="block text-xs text-gray-500">tertulis {{ rtrim(rtrim($crewNum($report['fuel_written'], 3), '0'), ',') }}</span>@endif</td>
                                @if($pattern['code'] === 'per_jam')
                                    <td class="p-2 text-right">{{ $crewNum($report['per'], 2) }}</td><td class="p-2 text-right">{{ $crewNum($report['expected'], 1) }}</td><td class="p-2 text-right">{{ $crewNum($report['diff'], 1) }}</td>
                                @elseif($pattern['code'] === 'per_hari')
                                    <td class="p-2 text-right">{{ $crewNum($report['diff']) }}</td>
                                @else
                                    <td class="p-2 text-right">{{ $crewNum($report['per'], 2) }}</td><td class="p-2 text-right">{{ $crewNum(100 * ($report['per'] / $pattern['value'] - 1), 1) }}</td>
                                @endif
                                <td class="p-2 {{ $report['match'] ? 'text-emerald-700' : 'font-semibold text-amber-800' }}">{{ $report['match'] ? 'ya' : 'tidak' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="max-w-[112ch] text-xs text-gray-600">{{ match ($pattern['code']) {
                'per_jam' => 'Cocok kalau per jamnya berselisih paling banyak '.$crewNum(\App\Services\VesselEvidence::PATTERN_HOUR_TOLERANCE, 1).' L dari '.$crewConstant($pattern).' L, yaitu '.$crewNum(24 * \App\Services\VesselEvidence::PATTERN_HOUR_TOLERANCE).' L untuk 24 jam.',
                'per_hari' => 'Cocok kalau BBM tertulis sama persis dengan '.$crewConstant($pattern).' L.',
                default => 'Cocok kalau per NM-nya berselisih paling banyak '.round(100 * \App\Services\VesselEvidence::PATTERN_NM_TOLERANCE).'% dari '.$crewConstant($pattern).' L.' } }} Angka di tabel dibulatkan. Pencocokan memakai angka lengkap.</p>
        @endif
        @if($vesselId !== null)
            <p><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.checks', array_filter(['start_date' => $start, 'end_date' => $end, 'fleet' => $fleet])) }}#angka-kru">Lihat semua kapal</a></p>
        @endif
    </div>
</details>
