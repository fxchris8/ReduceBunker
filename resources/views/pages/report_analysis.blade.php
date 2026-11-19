@extends('layouts.app')

@section('title', 'Analisis Laporan Maritim')

@section('content')
@php
    $fmt = static fn ($value, $decimals = 1) => $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
    // Tiga angka BBM: M/E per NM, MFO per 24 jam layar, HSD per hari. Fungsi, bukan partial, karena dipakai ratusan kali per halaman.
    $rateNum = static fn (?float $value, string $key, int $decimals = 0) => new \Illuminate\Support\HtmlString($value === null
        ? '<span class="text-gray-400">—</span>' : '<span class="font-semibold" data-rate="'.$key.'">'.e($fmt($value, $decimals)).'</span>');
    // BBM M/E per NM = MFO + HSD mesin utama ÷ jarak; rinciannya per jenis dua desimal, dibulatkan sendiri-sendiri. Jenis yang tidak dipakai = 0.
    $meNm = static fn (array $rates) => $rateNum($rates['per_nm']['me'], 'me-nm', 1);
    $meSplit = static fn (array $block, bool $hsdOnly = false) => $block['me_mfo'] === null ? '' : ($hsdOnly ? 'semua HSD' : 'MFO '.($block['me_mfo'] > 0 ? $fmt($block['me_mfo'], 2) : '0')
        .' + HSD '.($block['me_hsd'] > 0 ? $fmt($block['me_hsd'], 2) : '0'));
    // Kapal HSD: tidak ada MFO sama sekali di laporan sah pada tanggal ini, jadi angka MFO-nya selalu 0.
    $hsdOnly = static fn (array $rates) => $rates['total']['reports'] > 0 && $rates['total']['mfo_l'] < 1 && $rates['total']['hsd_l'] > 0;
    $noMfoCell = new \Illuminate\Support\HtmlString('<span class="text-gray-400" title="Kapal HSD: tidak memakai MFO">—</span>');
    // Rincian per mesin (MFO per 24 jam: M/E, A/E, boiler; HSD per hari: A/E, boiler, genset): bagian yang ada saja, dibulatkan
    // sendiri-sendiri; bila hanya satu mesin, ditulis "semua M/E" supaya tidak terbaca sebagai rincian yang terpotong.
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
    // Rumus "Cara hitung": angka ditulis satu per satu bila sedikit; bila banyak cukup jumlah laporannya.
    $terms = static fn (array $values, int $decimals = 1) => count($values) <= 8
        ? implode(' + ', array_map(fn ($value) => $fmt($value, $decimals), $values))
        : 'jumlah '.count($values).' laporan (lihat tabel laporan harian)';
    // Nilai tengah ditulis dengan semua nilainya dan cara mengambil angka tengahnya; pelayaran tanpa angka itu disebut jumlahnya.
    $middle = static function (array $values, int $decimals = 2, string $others = 'pelayaran lengkap lain') use ($fmt): string {
        $all = count($values);
        $values = array_values(array_filter($values, fn ($value) => $value !== null));
        sort($values);
        $count = count($values);
        $missing = $all > $count ? '. Sebanyak '.($all - $count).' '.$others.' belum punya angka ini' : '';
        if ($count === 0) {
            return 'belum ada pelayaran lengkap yang punya angka ini';
        }
        $list = $count <= 15 ? implode(' · ', array_map(fn ($value) => $fmt($value, $decimals), $values))
            : 'terendah '.$fmt($values[0], $decimals).', tertinggi '.$fmt($values[$count - 1], $decimals);
        $how = match (true) {
            $count === 1 => 'hanya satu pelayaran',
            $count % 2 === 1 => 'angka ke-'.(intdiv($count, 2) + 1).' dari '.$count.' angka yang diurutkan',
            default => 'rata-rata dua angka tengah ('.$fmt($values[$count / 2 - 1], $decimals).' dan '.$fmt($values[$count / 2], $decimals).')',
        };

        return $list.' → '.$how.$missing;
    };
    // "Cara hitung" sebagai panel yang dibuka dengan klik, supaya penjelasan tidak memenuhi halaman.
    $popoverSummary = 'flex min-h-[32px] cursor-pointer list-none items-center text-sm font-semibold text-red-700 hover:text-red-800 [&::-webkit-details-marker]:hidden';
    $popoverPanel = 'absolute right-0 z-30 mt-1 w-[min(36rem,90vw)] rounded border border-gray-200 bg-white p-4 text-sm font-normal leading-relaxed text-gray-700 shadow-lg';
@endphp
<div id="maritime-analysis" class="mx-auto max-w-7xl space-y-5 text-gray-800">
    @if(session('success'))
        <div class="rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-800 flex items-center justify-between" role="alert">
            <div class="flex items-center gap-2">
                <svg class="h-5 w-5 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                </svg>
                <span>{{ session('success') }}</span>
            </div>
            <a href="{{ route('fuel-baseline.index') }}" class="font-semibold text-emerald-800 underline hover:text-emerald-900 ml-4 whitespace-nowrap">
                Lihat di Baseline Management &rarr;
            </a>
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800 flex items-center gap-2" role="alert">
            <svg class="h-5 w-5 text-red-600 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.586l1.293 1.293a1 1 0 001.414-1.414L11.586 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
            </svg>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-300 pb-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Analisis Laporan Maritim</h1>
            @unless($vesselId)<p class="mt-1 text-sm text-gray-600">Pilih fleet, lalu pilih kapal untuk melihat rute, hari di laut, kecepatan, dan pemakaian BBM-nya.</p>@endunless
        </div>
        <details class="relative" id="cara-membaca">
            <summary class="{{ $popoverSummary }} gap-1.5">
                <svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4h6a4 4 0 0 1 4 4v12a3 3 0 0 0-3-3H2z"/><path d="M22 4h-6a4 4 0 0 0-4 4v12a3 3 0 0 1 3-3h7z"/></svg>
                Cara membaca
            </summary>
            <div class="{{ $popoverPanel }}">
                <p class="font-semibold text-gray-900">Semua angka di halaman ini berasal dari laporan At Sea. Satu laporan dihitung satu hari.</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    <li>Laporan At Sea yang berurutan dengan rute yang sama dihitung sebagai satu pelayaran. Kalau nama pelabuhan ditulis berbeda di tengah jalan, laporannya tetap satu pelayaran selama sisa jarak ke tujuan terus berkurang.</li>
                    <li>Angka yang tidak sah tidak dipakai untuk menghitung kecepatan dan BBM. Angka itu tetap bisa dilihat di Pemeriksaan data. Kapal diberi tanda "Hanya X% laporan terpakai" kalau kurang dari 80% laporannya punya BBM dan jarak yang sah.</li>
                    <li>Angka per rute dan per kapal memakai nilai tengah (median), supaya satu isian yang keliru tidak menggeser hasil. Hari, jarak, dan BBM per pelayaran hanya diambil dari pelayaran yang lengkap. Kecepatan diambil dari semua pelayaran.</li>
                    <li><strong>BBM M/E per NM</strong> adalah BBM mesin utama (MFO dan HSD) dibagi jarak tempuh. Rincian MFO dan HSD-nya tertulis di bawah angka.</li>
                    <li><strong>MFO per 24 jam layar</strong> adalah MFO yang terpakai selama 24 jam berlayar, dirinci per mesin (M/E, A/E, boiler). Hari ketika mesin utama berganti BBM tidak ikut dihitung, tetapi BBM hari itu tetap masuk total di laut.</li>
                    <li><strong>HSD per hari</strong> adalah HSD mesin bantu (A/E, boiler, genset) dibagi jumlah laporan. Mesin bantu menyala terus, jadi dihitung per hari. HSD mesin utama tidak ikut, karena sudah masuk BBM M/E per NM.</li>
                    <li>Beberapa salah tulis dibetulkan otomatis. BBM yang ditulis dalam m³ atau dengan titik ribuan dikali 1.000. Jam dan jarak yang ditulis kumulatif diambil selisih hariannya. Laporan yang terlambat dikirim dikembalikan ke tanggalnya. Angka aslinya tetap tampil di laporan harian.</li>
                    <li>Label hanya muncul kalau ada temuan. Isinya langsung menyebut artinya, misalnya "lebih boros dari hari lain kapal ini pada kecepatan sama". Rumus dan angka asalnya ada di tanda (i) dan Cara hitung.</li>
                </ul>
            </div>
        </details>
    </header>

    <div class="flex flex-wrap items-end justify-between gap-4">
        @include('pages.partials.maritime_nav')
        <form method="GET" action="{{ route('report.analysis') }}" class="flex flex-wrap items-end justify-end gap-2" aria-label="Periode">
            @include('pages.partials.period_presets', ['route' => 'report.analysis', 'keep' => ['vessel_id' => $vesselId, 'fleet' => $fleetFilter]])
            @if($vesselId)<input type="hidden" name="vessel_id" value="{{ $vesselId }}">@endif
            @if($fleetFilter)<input type="hidden" name="fleet" value="{{ $fleetFilter }}">@endif
            @if($hsdParam)<input type="hidden" name="hsd" value="{{ $hsdParam }}">@endif
            <label class="flex flex-col gap-1 text-xs font-semibold text-gray-700">Dari tanggal
                <input type="date" name="start_date" value="{{ $start }}" max="{{ today()->toDateString() }}" required class="h-11 rounded border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900">
            </label>
            <label class="flex flex-col gap-1 text-xs font-semibold text-gray-700">Sampai tanggal
                <input type="date" name="end_date" value="{{ $end }}" max="{{ today()->toDateString() }}" required class="h-11 rounded border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900">
            </label>
            <button type="submit" class="h-11 rounded bg-red-700 px-5 text-sm font-semibold text-white hover:bg-red-800">Tampilkan</button>
        </form>
    </div>

    @if($errors->any())
        <p class="rounded border border-red-300 bg-white p-3 text-red-700">{{ $errors->first() }}</p>
    @endif

    @if($vessel === null)
        @php
            $fleetLabel = static fn (string $code) => $code === 'tanpa' ? 'Tanpa fleet' : 'Fleet '.$code;
            $groups = collect($fleet)->groupBy(fn ($row) => $row['fleet'] ?? 'tanpa');
            $maxDays = max(1, (int) collect($fleet)->max('sea_days'));
        @endphp
        <div class="space-y-3">
            <div class="flex flex-wrap items-baseline gap-x-3.5 gap-y-1">
                <h2 id="fleet-title" class="text-[28px] font-bold leading-[34px] tracking-tight text-gray-900">{{ $fleetFilter ? $fleetLabel($fleetFilter) : 'Semua kapal' }}</h2>
                <span class="text-sm text-gray-600">{{ $day($start) }} – {{ $day($end) }}@if($fleet !== []) · {{ count($fleet) }} kapal · tekan nama kapal untuk melihat rutenya. Urutannya bukan peringkat, karena ukuran dan mesin tiap kapal berbeda. @endif</span>
            </div>
            <nav aria-label="Pilih fleet" class="flex flex-wrap gap-1.5 text-sm">
                @foreach(array_merge([null], $fleetCodes) as $code)
                    <a href="{{ route('report.analysis', $period + array_filter(['fleet' => $code])) }}" @if($fleetFilter === $code) aria-current="page" @endif
                       class="inline-flex min-h-[36px] items-center rounded-full border px-3.5 font-semibold {{ $fleetFilter === $code ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-gray-500' }}">{{ $code === null ? 'Semua' : $fleetLabel($code) }}</a>
                @endforeach
            </nav>
        </div>
        @if($fleet === [])
            <p class="rounded border border-gray-200 bg-white p-5 text-sm text-gray-600">{{ $fleetFilter ? 'Fleet ini belum punya laporan At Sea pada tanggal yang dipilih.' : 'Belum ada laporan At Sea pada tanggal yang dipilih.' }}</p>
        @else
            @php
                // Ringkas armada: jumlah ÷ jumlah semua kapal di daftar ini.
                $summary = \App\Services\FuelRates::combine(array_column($fleet, 'rates'));
                $validPct = static fn (array $row) => round(100 * $row['rates']['coverage']['valid'] / $row['rates']['coverage']['reports']);
                $isLowValid = static fn (array $row) => $row['rates']['coverage']['reports'] > 0 && $row['rates']['coverage']['valid'] < 0.8 * $row['rates']['coverage']['reports'];
                $metricShort = ['me_nm' => 'BBM M/E per NM', 'mfo_24h' => 'MFO per 24 jam', 'hsd_day' => 'HSD mesin bantu'];
                $monthName = static fn (string $month) => \Carbon\Carbon::parse($month.'-01')->locale('id')->translatedFormat('M Y');
                // Perubahan bulan terakhir yang nyata pada kecepatan (atau jumlah reefer) yang sama; satu angka terpenting per kapal.
                $change = static function (array $row) use ($monthName, $metricShort) {
                    $order = array_keys($metricShort);
                    $signals = array_values(array_filter($row['recent_signals'], fn ($signal) => in_array($signal['meaning']['kind'] ?? null, ['boros', 'hemat'], true)));
                    if ($signals === []) {
                        return null;
                    }
                    usort($signals, fn ($a, $b) => [array_search($a['metric'], $order), $a['month']] <=> [array_search($b['metric'], $order), $b['month']]);
                    $same = array_values(array_filter($signals, fn ($signal) => $signal['metric'] === $signals[0]['metric'] && $signal['meaning']['kind'] === $signals[0]['meaning']['kind']));
                    $last = end($same);
                    $pct = ($last['meaning']['pct'] > 0 ? '+' : '−').round(abs($last['meaning']['pct'])).'%';

                    return ['kind' => $last['meaning']['kind'], 'pct' => $pct, 'text' => $metricShort[$last['metric']].' '.round(abs($last['meaning']['pct'])).'% lebih '
                        .$last['meaning']['kind'].' '.(count($same) > 1 ? 'sejak '.$monthName($same[0]['month']) : '('.$monthName($last['month']).')')];
                };
                $vesselLink = fn (array $row) => route('report.analysis', ['vessel_id' => $row['id']] + $period + array_filter(['fleet' => $fleetFilter]));
                $issues = array_filter([
                    'change' => ['attention' => 'changes', 'label' => 'Lebih boros atau hemat dari hari lain kapal itu pada kecepatan sama',
                        'rows' => array_filter($fleet, fn ($row) => $change($row) !== null), 'icon' => 'M7 17 17 7M8 7h9v9', 'tone' => 'bg-amber-100 text-amber-800',
                        'chip' => fn ($row) => $row['id'].' '.$change($row)['pct'], 'title' => fn ($row) => $row['name'].' · '.$change($row)['text']],
                    'valid' => ['attention' => 'valid', 'label' => 'Kurang dari 80% laporan terpakai',
                        'rows' => array_filter($fleet, $isLowValid), 'icon' => 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zM4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3', 'tone' => 'bg-rose-50 text-rose-800',
                        'chip' => fn ($row) => $row['id'].' '.$validPct($row).'%', 'title' => fn ($row) => $row['name'].' · '.$validPct($row).'% laporan terpakai'],
                ], fn ($issue) => $issue['rows'] !== []);
                $total = static fn (string $key) => $fmt(array_sum(array_map(fn ($row) => $row['rates']['total'][$key], $fleet)), 0);
                // Baris atas: berapa banyak (kapal, hari, BBM); baris bawah: laju BBM dan mutu data.
                $stats = [
                    ['label' => 'Kapal', 'key' => 'vessels', 'value' => count($fleet), 'unit' => '', 'sub' => ''],
                    ['label' => 'Hari di laut', 'key' => 'days', 'value' => $fmt(array_sum(array_column($fleet, 'sea_days')), 0), 'unit' => '', 'sub' => ''],
                    ['label' => 'MFO di laut', 'key' => 'mfo-total', 'value' => $total('mfo_l'), 'unit' => 'L', 'sub' => 'dari laporan yang BBM-nya sah'],
                    ['label' => 'HSD di laut', 'key' => 'hsd-total', 'value' => $total('hsd_l'), 'unit' => 'L', 'sub' => 'dari laporan yang BBM-nya sah'],
                    ['label' => 'BBM M/E per NM', 'key' => 'me-nm', 'value' => $fmt($summary['me_nm']), 'unit' => 'L', 'sub' => $meSplit($summary)],
                    ['label' => 'MFO per 24 jam layar', 'key' => 'mfo-24h', 'value' => $fmt($summary['mfo_24h'], 0), 'unit' => 'L', 'sub' => $engineParts($summary['mfo_parts'])],
                    ['label' => 'HSD per hari', 'key' => 'hsd-day', 'value' => $fmt($summary['hsd_day'], 0), 'unit' => 'L', 'sub' => $engineParts($summary['hsd_parts'])],
                    ['label' => 'Laporan terpakai', 'key' => 'valid', 'value' => ($summary['reports'] > 0 ? round(100 * $summary['valid'] / $summary['reports']) : 0).'%', 'unit' => '',
                        'sub' => isset($issues['valid']) ? count($issues['valid']['rows']).' kapal di bawah 80%' : ''],
                ];
            @endphp
            <section aria-labelledby="gabungan-title" class="rounded border border-gray-200 bg-white" data-fleet-summary>
                <h3 id="gabungan-title" class="px-6 pt-3.5 text-sm font-semibold text-gray-900" title="Angka gabungan semua kapal di daftar ini: total liter dibagi total NM, jam, atau hari. Angka per kapal ada di tabel.">Gabungan {{ $fleetFilter ? 'kapal '.$fleetLabel($fleetFilter) : 'semua kapal' }}</h3>
                <dl class="grid grid-cols-2 py-1.5 sm:grid-cols-4">
                    @foreach($stats as $stat)
                        <div class="flex flex-col gap-0.5 border-gray-100 px-6 pb-3.5 pt-2 sm:border-r sm:[&:nth-child(4n)]:border-r-0">
                            <dt class="text-sm text-gray-600">{{ $stat['label'] }}</dt>
                            <dd class="flex items-baseline gap-1.5"><span class="text-2xl font-semibold leading-[30px] text-gray-900" data-summary="{{ $stat['key'] }}">{{ $stat['value'] }}</span>@if($stat['unit'])<span class="text-sm text-gray-600">{{ $stat['unit'] }}</span>@endif</dd>
                            @if($stat['sub'])<dd class="text-xs text-gray-600">{{ $stat['sub'] }}</dd>@endif
                        </div>
                    @endforeach
                </dl>
            </section>

            @if($issues !== [])
                <section aria-labelledby="cek-title" class="space-y-2.5" data-attention>
                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <h3 id="cek-title" class="text-base font-semibold text-gray-900">Perlu dicek</h3>
                        <span class="text-sm text-gray-600">Tekan "Saring tabel" untuk menampilkan kapal-kapal itu saja.</span>
                    </div>
                    <div class="grid grid-cols-[repeat(auto-fit,minmax(min(300px,100%),1fr))] gap-3">
                        @foreach($issues as $key => $issue)
                            <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4" data-attention="{{ $issue['attention'] }}">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0 space-y-1">
                                        <div class="flex items-center gap-2.5">
                                            <span class="flex h-[30px] w-[30px] shrink-0 items-center justify-center rounded-md {{ $issue['tone'] }}"><svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $issue['icon'] }}"/></svg></span>
                                            <span class="text-2xl font-semibold leading-[30px] text-gray-900">{{ count($issue['rows']) }}</span>
                                            <span class="text-sm text-gray-600">kapal</span>
                                        </div>
                                        <p class="text-sm text-gray-700">{{ $issue['label'] }}</p>
                                    </div>
                                    <button type="button" data-issue-filter="{{ $key }}" aria-pressed="false" class="min-h-[36px] shrink-0 rounded border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-700 hover:bg-gray-50">Saring tabel</button>
                                </div>
                                <ul class="flex flex-wrap gap-1.5" aria-label="{{ $issue['label'] }}">
                                    @foreach($issue['rows'] as $row)<li><a href="{{ $vesselLink($row) }}" title="{{ ($issue['title'])($row) }}" class="inline-flex h-[26px] items-center rounded bg-gray-100 px-2 text-xs font-semibold tabular-nums text-gray-800 hover:bg-gray-200">{{ ($issue['chip'])($row) }}</a></li>@endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <section aria-labelledby="per-kapal-title" class="rounded border border-gray-200 bg-white" data-fleet-table>
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2 px-6 pb-2.5 pt-4">
                    <div class="flex flex-wrap items-baseline gap-2.5">
                        <h3 id="per-kapal-title" class="text-base font-semibold text-gray-900">Per kapal</h3>
                        <span class="text-sm text-gray-600" data-table-note data-total="{{ count($fleet) }}">{{ count($fleet) }} kapal per fleet, diurutkan menurut hari di laut</span>
                    </div>
                    <button type="button" data-issue-clear hidden class="min-h-[36px] rounded border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-700 hover:bg-gray-50">Hapus saringan</button>
                </div>
                <div class="overflow-x-auto px-6 pb-2.5">
                    <table class="w-full min-w-[1000px] text-left text-sm">
                        <thead class="border-b border-gray-300 align-bottom text-xs font-semibold text-gray-600">
                            <tr>
                                <th class="py-2 pr-3">Kapal</th>
                                <th class="py-2 pr-3">Catatan</th>
                                <th class="py-2 pr-3">Hari di laut @include('pages.partials.maritime_info', ['label' => 'hari di laut', 'text' => 'Jumlah laporan At Sea pada tanggal yang dipilih. Satu laporan dihitung satu hari. Batang terpanjang adalah kapal yang paling lama di laut di daftar ini.'])</th>
                                <th class="py-2 pr-3 text-right">Pelayaran</th>
                                <th class="py-2 pr-3 text-right">Kecepatan (knot) @include('pages.partials.maritime_info', ['label' => 'kecepatan', 'text' => 'Kecepatan jelajah kapal, yaitu nilai tengah speed dari laporan berlayar 20–25 jam. Angka ini juga dipakai sebagai kecepatan normal di simulasi.'])</th>
                                <th class="py-2 pr-3 text-right">BBM M/E per NM (L) @include('pages.partials.maritime_info', ['label' => 'BBM M/E per NM', 'text' => 'BBM mesin utama (MFO dan HSD) dibagi jarak, dari laporan yang BBM dan jaraknya sah. Angka kecil di bawahnya adalah rincian MFO dan HSD.'])</th>
                                <th class="py-2 pr-3 text-right">MFO per 24 jam layar (L) @include('pages.partials.maritime_info', ['label' => 'MFO per 24 jam layar', 'text' => 'MFO yang terpakai per 24 jam berlayar, dari laporan yang BBM dan jamnya sah. Hari ketika mesin utama berganti BBM tidak dihitung. Angka kecil di bawahnya adalah rincian per mesin: M/E (mesin utama), A/E (mesin bantu), dan boiler.'])</th>
                                <th class="py-2 text-right">HSD per hari (L) @include('pages.partials.maritime_info', ['label' => 'HSD per hari', 'text' => 'HSD mesin bantu dibagi jumlah laporan. A/E, boiler, dan genset menyala terus, jadi dihitung per hari. HSD mesin utama tidak ikut, karena sudah masuk BBM M/E per NM. Angka kecil di bawahnya adalah rincian per mesin: A/E, boiler, dan genset.'])</th>
                            </tr>
                        </thead>
                        @foreach([...\App\Services\VesselPassages::FLEETS, 'tanpa'] as $code)
                            @continue(! isset($groups[$code]))
                            <tbody>
                                <tr class="border-b border-gray-200"><th colspan="8" scope="colgroup" class="pb-1.5 pt-3 text-left text-sm font-semibold text-gray-900" data-group-label="{{ $fleetLabel($code) }}" data-group-count="{{ count($groups[$code]) }}">{{ $fleetLabel($code) }} · {{ count($groups[$code]) }} kapal</th></tr>
                                @foreach($groups[$code] as $row)
                                    @php
                                        $rowChange = $change($row);
                                        $rowIssues = array_keys(array_filter(['change' => $rowChange !== null, 'valid' => $isLowValid($row)]));
                                    @endphp
                                    <tr class="border-b border-gray-100 hover:bg-gray-50" data-issues="{{ implode(' ', $rowIssues) }}">
                                        <th scope="row" class="py-2 pr-3 font-normal">
                                            <a class="font-semibold text-red-700 hover:underline" href="{{ $vesselLink($row) }}">{{ $row['name'] }}</a>
                                            <span class="block text-xs text-gray-600">{{ $row['id'] }}@unless($row['in_master']) · belum ada di daftar kapal @endunless @if($hsdOnly($row['rates']))· <span data-hsd-vessel>Kapal HSD</span>@endif</span>
                                        </th>
                                        <td class="py-2 pr-3"><div class="flex flex-wrap gap-1">
                                            @if($rowChange)<span data-change="{{ $rowChange['kind'] }}" title="Pembandingnya hari lain kapal ini pada kecepatan yang sama. Untuk HSD, pembandingnya hari dengan jumlah reefer yang sama." class="rounded {{ $rowChange['kind'] === 'boros' ? 'bg-amber-100 text-amber-800' : 'bg-teal-100 text-teal-800' }} px-1.5 py-0.5 text-xs font-semibold">{{ $rowChange['text'] }}</span>@endif
                                            @if(($row['fixes']['bbm_satuan'] ?? 0) >= 3)<span title="BBM mesin utama di laporan ini ditulis dalam m³ atau dengan titik ribuan. Angkanya sudah dikali 1.000 supaya terbaca dalam liter. Angka aslinya tetap ada di laporan harian." class="rounded bg-blue-50 px-1.5 py-0.5 text-xs font-semibold text-blue-800">{{ $row['fixes']['bbm_satuan'] }} laporan ditulis dalam m³, sudah diubah ke liter</span>@endif
                                            @if(($row['fixes']['dugaan_kumulatif'] ?? 0) >= 3)<span title="Jam dan jarak ditulis sebagai total berjalan. Yang dipakai adalah selisihnya dengan laporan sebelumnya." class="rounded bg-blue-50 px-1.5 py-0.5 text-xs font-semibold text-blue-800">Jam dan jarak ditulis kumulatif, sudah dihitung per hari</span>@endif
                                            @if($isLowValid($row))<span title="Angka BBM kapal ini kurang mewakili, karena kurang dari 80% laporannya punya BBM dan jarak yang sah. Rinciannya ada di Pemeriksaan data." class="rounded bg-rose-50 px-1.5 py-0.5 text-xs font-semibold text-rose-800">Hanya {{ $validPct($row) }}% laporan terpakai</span>@endif
                                        </div></td>
                                        <td class="py-2 pr-3"><div class="flex items-center gap-2.5"><span aria-hidden="true" class="relative h-1.5 w-24 shrink-0 rounded-full bg-slate-100"><span class="absolute inset-y-0 left-0 rounded-full bg-slate-500" style="width: {{ round(100 * $row['sea_days'] / $maxDays) }}%"></span></span><span class="w-9 text-right font-semibold tabular-nums">{{ $fmt($row['sea_days'], 0) }}</span></div></td>
                                        <td class="py-2 pr-3 text-right tabular-nums">{{ $fmt($row['passages'], 0) }}</td>
                                        <td class="py-2 pr-3 text-right tabular-nums">{{ $row['speed'] === null ? '—' : $fmt($row['speed']) }}</td>
                                        <td class="py-2 pr-3 text-right tabular-nums">{{ $meNm($row['rates']) }}@if($meSplit($row['rates']['per_nm'], $hsdOnly($row['rates'])) !== '')<span class="block whitespace-nowrap text-xs text-gray-600" data-me-split>{{ $meSplit($row['rates']['per_nm'], $hsdOnly($row['rates'])) }}</span>@endif</td>
                                        <td class="py-2 pr-3 text-right tabular-nums">@if($hsdOnly($row['rates'])){{ $noMfoCell }}@else{{ $rateNum($row['rates']['per_24h']['mfo'], 'mfo-24h') }}@if($engineParts($row['rates']['per_24h']['parts']) !== '')<span class="block whitespace-nowrap text-xs text-gray-600" data-mfo-split>{{ $engineParts($row['rates']['per_24h']['parts']) }}</span>@endif @endif</td>
                                        <td class="py-2 text-right tabular-nums">{{ $rateNum($row['rates']['per_day']['hsd'], 'hsd-day') }}@if($engineParts($row['rates']['per_day']['parts']) !== '')<span class="block whitespace-nowrap text-xs text-gray-600" data-hsd-split>{{ $engineParts($row['rates']['per_day']['parts']) }}</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
            </section>
            <script>
                // Saring tabel menurut kartu "Perlu dicek"; jumlah kapal per fleet ikut menyesuaikan.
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
                            button.textContent = on ? 'Tampilkan semua' : 'Saring tabel';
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
            // Jenis BBM mesin utama kapal ini dipakai sama di kartu, rute, dan Cara hitung.
            $meType = \App\Services\FuelRates::meFuel($h['rates']);
            // Bukti di balik angka: pola angka tetap, variasi bulanan (XmR), beda rute, reefer → HSD, eksponen kecepatan.
            $ev = $evidence;
            $carbonMonth = static fn (string $month) => \Carbon\Carbon::parse($month.'-01')->locale('id');
            $monthName = static fn (string $month) => $carbonMonth($month)->translatedFormat('M Y');
            $noMfo = $h['rates']['per_24h']['reports'] > 0 && $h['rates']['per_24h']['mfo_l'] < 1;
            $hsdVessel = $hsdOnly($h['rates']);
            $colors = ['mfo' => '#2a78d6', 'hsd' => '#eb6834'];
            $washes = ['mfo' => 'rgba(42,120,214,0.10)', 'hsd' => 'rgba(235,104,52,0.11)'];
            $pValue = static fn (float $p) => $p < 0.001 ? '< 0,001' : '= '.number_format($p, 3, ',', '.');
            // Tanda (i) yang sama di setiap rute cukup dirender sekali.
            $infoCache = [];
            $info = function (string $label, string $text) use (&$infoCache) {
                return $infoCache[$label."|".$text] ??= view('pages.partials.maritime_info', compact('label', 'text'))->render();
            };
            $pattern = $ev['patterns'][0] ?? null;
            // Reefer yang dibawa tiap bulan (laporan yang ikut HSD per hari), untuk keterangan titik grafik HSD.
            $monthRates = collect($vessel['months'])->keyBy('month');
            $reefersByMonth = collect($vessel['sea_rows'])->filter(fn ($row) => $row['fuel_ok'] && ($row['hsd_ok'] ?? true) && ($row['reefer_ok'] ?? true))
                ->groupBy(fn ($row) => substr($row['date'], 0, 7))->map(fn ($rows) => ['avg' => $rows->avg('reefers'), 'max' => $rows->max('reefers')]);
            // Yang janggal dari angka tetap: BBM tidak berubah walaupun kecepatan di laporan yang sama berubah (VesselEvidence::patterns, speed).
            $patternSpeed = $pattern['speed'] ?? null;
            $patternText = $pattern === null ? null : 'BBM M/E '.strtoupper($ev['me_fuel']).' tetap '.match ($pattern['code']) {
                // Desimal sama dengan panel Pemeriksaan data (337,5 L per jam, 71,99 L per NM), supaya kedua halaman menulis angka yang sama.
                'per_jam' => $fmt($pattern['value'], fmod($pattern['value'], 1) != 0 ? 1 : 0).' L per jam',
                'per_hari' => $fmt($pattern['value'], 0).' L per hari',
                default => 'sekitar '.$fmt($pattern['value'], 2).' L per NM',
            }.' di '.round(100 * $pattern['share']).'% dari '.$pattern['days'].' laporan berlayar 20–25 jam'.match (true) {
                $patternSpeed === null => '',
                $fmt($patternSpeed['low'], 1) === $fmt($patternSpeed['high'], 1) => ', pada kecepatan yang sama, '.$fmt($patternSpeed['low'], 1).' knot',
                default => ', padahal kecepatannya berubah antara '.$fmt($patternSpeed['low'], 1).' dan '.$fmt($patternSpeed['high'], 1).' knot',
            }.'. Karena itu, naik-turunnya per bulan atau per rute hanya mengikuti jam dan jarak yang ditulis.';
            // Filter sumber HSD (?hsd=, ReportAnalysisController::hsdSources): hanya kartu, grafik, dan tabel HSD per hari yang ikut.
            // Total di laut, A/E dan reefer, rute, armada, dan baseline tetap memakai semua sumber.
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
                    'help' => 'BBM mesin utama (MFO dan HSD) dibagi jarak, dari laporan yang BBM dan jaraknya sah. Rinciannya tertulis di bawah angka.'],
                'mfo_24h' => ['label' => 'MFO per 24 jam layar', 'unit' => 'L', 'decimals' => \App\Services\VesselEvidence::DECIMALS['mfo_24h'], 'fuel' => 'mfo', 'chart' => $noMfo ? null : $ev['months']['mfo_24h'],
                    'value' => $rateNum($h['rates']['per_24h']['mfo'], 'mfo-24h'), 'split' => $engineParts($h['rates']['per_24h']['parts']),
                    'help' => 'MFO yang terpakai per 24 jam berlayar, dari laporan yang BBM dan jamnya sah. Hari ketika mesin utama berganti BBM tidak dihitung. Rincian per mesin (M/E, A/E, boiler) tertulis di bawah angka.'],
                'hsd_day' => ['label' => 'HSD per hari', 'unit' => $hsdSources === [] ? '' : 'L', 'decimals' => \App\Services\VesselEvidence::DECIMALS['hsd_day'], 'fuel' => 'hsd', 'chart' => $ev['months']['hsd_day'],
                    'value' => $rateNum($hsdSources === [] ? null : \App\Services\FuelRates::hsdDay($h['rates']['per_day'], $hsdSources), 'hsd-day'), 'split' => $hsdSplit,
                    'help' => 'HSD mesin bantu (A/E, boiler, genset) dibagi jumlah laporan. Mesin bantu menyala terus, jadi dihitung per hari. HSD mesin utama tidak ikut, karena sudah masuk BBM M/E per NM. Sumber yang dihitung bisa dipilih di atas grafik HSD per hari.'],
            ];
            if ($hsdVessel) {
                unset($metrics['mfo_24h']);
            }
            // Skala grafik bulanan dipakai sama oleh grafik kecil di kartu dan grafik besar; batas bawah tidak di bawah nol.
            $plot = static function (array $chart) {
                $values = array_values(array_filter(array_column($chart['points'], 'value'), fn ($value) => $value !== null));
                $scale = \App\Services\ChartScale::ticks(max(0.0, min($chart['lower'], ...$values)), max($chart['upper'], ...$values));
                $top = fn (float $value) => round(100 - \App\Services\ChartScale::share($value, $scale['lo'], $scale['hi']), 2);
                $left = fn (int $i) => round(($i + 0.5) / count($chart['points']) * 100, 2);
                $line = \App\Services\ChartScale::path(array_map(fn ($point, $i) => $point['value'] === null ? null : [$left($i), $top($point['value'])],
                    $chart['points'], array_keys($chart['points'])));

                return $scale + compact('top', 'left', 'line');
            };
            // Arti sinyal (VesselEvidence::meanings): bulan di luar kisaran dikelompokkan per arti, deret 8 bulan sebagai "naik/turun sejak".
            $meaningOf = static fn (string $key, string $month, string $side) => $ev['meanings'][$key][$month] ?? ['kind' => 'sedikit', 'pct' => null, 'text' => 'angkanya di '.$side.' kisaran normal'];
            $kindShort = ['boros' => 'lebih boros', 'hemat' => 'lebih hemat', 'reefer' => 'reefer'];
            $signalParts = static function (string $key, array $chart, bool $long) use ($carbonMonth, $meaningOf, $ev, $fmt) {
                $name = fn (string $month, string $format = 'M Y') => $carbonMonth($month)->translatedFormat($long ? str_replace('M', 'F', $format) : $format);
                // Bulan berurutan dengan arti yang sama digabung ("Agt–Sep 2026"); bulan yang tidak berurutan tetap terpisah.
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
                    // Kalimat "Pada <bulan>, …". Bulan yang hanya dijelaskan kecepatan menyebut angkanya: "kapal memakai 40,3 L/NM, di atas …".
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
            // Arti garis rata-rata tiap grafik: angka kartu, jumlah ÷ jumlah sepanjang periode, bukan rata-rata angka bulanan.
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
            // Tabel per bulan: aturan yang sama dengan grafik (bulan tanpa laporan sah tidak dihitung).
            $enough = static fn (array $block) => $block['reports'] >= \App\Services\VesselEvidence::MIN_MONTH_REPORTS;
            $monthValue = static fn (string $metric, array $rates) => match ($metric) {
                'me_nm' => $rates['per_nm']['me_reports'] >= \App\Services\VesselEvidence::MIN_MONTH_REPORTS ? $rates['per_nm']['me'] : null,
                'mfo_24h' => $enough($rates['per_24h']) ? $rates['per_24h']['mfo'] : null,
                default => $enough($rates['per_day']) && $hsdSources !== [] ? \App\Services\FuelRates::hsdDay($rates['per_day'], $hsdSources) : null,
            };
            $arrow = ['atas' => 'M12 5l8 13H4z', 'bawah' => 'M12 19l8-13H4z'];
            // Bulan yang tidak dihitung: kurang laporan sah (berapa dari berapa), atau tidak ada laporan di laut sama sekali.
            $eligible = static fn (string $metric, array $rates) => match ($metric) {
                'me_nm' => $rates['per_nm']['me_reports'], 'mfo_24h' => $rates['per_24h']['reports'], default => $rates['per_day']['reports'],
            };
            $emptyMonths = collect(\Carbon\CarbonPeriod::create(\Carbon\Carbon::parse($start)->startOfMonth(), '1 month', \Carbon\Carbon::parse($end)->startOfMonth()))
                ->map(fn ($date) => $date->format('Y-m'))->diff(array_column($vessel['months'], 'month'))->map($monthName)->values()->all();
        @endphp

        <section aria-labelledby="vessel-title" class="rounded border border-gray-200 bg-white" data-vessel-header>
            <div class="space-y-2.5 px-6 pb-4 pt-5">
                <div class="flex items-center justify-between gap-3">
                    <nav aria-label="Jejak halaman" class="flex items-center gap-1.5 text-sm text-gray-600">
                        <a class="font-medium text-red-700 hover:underline" href="{{ route('report.analysis', $period + array_filter(['fleet' => $fleetFilter])) }}">Semua kapal</a>
                        <span aria-hidden="true">/</span>
                        <span>{{ $vessel['fleet'] ? 'Fleet '.$vessel['fleet'] : 'Tanpa fleet' }}</span>
                    </nav>
                    <details class="relative" data-calc="vessel">
                        <summary class="{{ $popoverSummary }}">Cara hitung</summary>
                        <ul class="{{ $popoverPanel }} space-y-2">
                            <li><strong>Pelayaran {{ $fmt($h['passages'], 0) }}</strong>. Laporan At Sea yang berurutan dengan rute sama dihitung sebagai satu pelayaran. {{ $h['complete_passages'] }} di antaranya lengkap, artinya tidak terpotong tanggal kosong atau batas tanggal pilihan. Nilai tengah hari, jarak, dan BBM per pelayaran hanya memakai pelayaran yang lengkap.</li>
                            <li><strong>Hari di laut {{ $fmt($h['sea_days'], 0) }}</strong>. Ini jumlah laporan At Sea pada tanggal yang dipilih, karena satu laporan dihitung satu hari.</li>
                            <li><strong>Jam berlayar</strong>. Ini jumlah jam layar (steam time) di laporan At Sea{{ $h['sea_hours'] !== null ? ': '.$fmt($h['sea_hours']).' jam dari '.$h['hours_used_rows'].' laporan.' : '. Belum bisa dijumlahkan karena jam di '.($h['sea_days'] - $h['hours_used_rows']).' dari '.$h['sea_days'].' laporan tidak terpakai (lebih dari 25 jam, kosong, negatif, atau tidak masuk akal dibanding jaraknya). Alasannya ada di "Cara hitung" tiap pelayaran.' }}</li>
                            <li>@if($h['speed_values'] === [])
                                    <strong>Kecepatan</strong> belum tersedia, karena belum ada laporan berlayar 20–25 jam yang sah.
                                @else
                                    <strong>Kecepatan {{ $fmt($h['speed'], 2) }} knot</strong>. Ini kecepatan jelajah, yaitu nilai tengah speed dari {{ count($h['speed_values']) }} laporan berlayar 20–25 jam: {{ $middle($h['speed_values']) }}.
                                @endif
                                Hari berangkat dan tiba tidak dihitung, karena laporannya pendek dan kapal masih bermanuver. Angka ini juga dipakai sebagai kecepatan normal di simulasi. Kecepatan tiap pelayaran ada di tabel rute.</li>
                            <li data-pattern-check><strong>Angka BBM M/E tetap:</strong> @if($pattern)
                                    {{ $patternText }} <a class="font-medium text-red-700 underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vesselId] + $period) }}#angka-kru">Lihat laporan aslinya di Pemeriksaan data</a>
                                @elseif($ev['full_days'] < \App\Services\VesselEvidence::MIN_FULL_DAYS)
                                    Belum bisa diperiksa, karena laporan berlayar 20–25 jam baru {{ $ev['full_days'] }} (perlu {{ \App\Services\VesselEvidence::MIN_FULL_DAYS }}).
                                @else
                                    Tidak ditemukan. Yang diperiksa {{ $ev['full_days'] }} laporan berlayar 20–25 jam, per jam, per hari, dan per NM.
                                @endif</li>
                        </ul>
                    </details>
                </div>
                <div class="flex flex-wrap items-center gap-x-3.5 gap-y-2">
                    <h2 id="vessel-title" class="text-[28px] font-bold leading-[34px] tracking-tight text-gray-900">{{ $vessels[$vesselId] ?? $vesselId }}</h2>
                    <span class="rounded border border-gray-300 px-2 py-0.5 text-xs font-semibold tracking-wider text-gray-700">{{ $vesselId }}</span>
                    @if($hsdVessel)<span data-hsd-vessel title="Kapal ini hanya memakai HSD pada periode ini. Karena itu, angka dan grafik MFO tidak ditampilkan." class="rounded bg-orange-50 px-2 py-0.5 text-xs font-semibold text-orange-800">Kapal HSD</span>@endif
                    <span class="text-sm text-gray-600">{{ $day($start) }} – {{ $day($end) }}</span>
                </div>
                <ul aria-label="Kualitas data" class="flex flex-wrap gap-2 text-sm">
                    <li data-quality="valid" class="inline-flex h-7 items-center gap-1.5 rounded-full px-2.5 {{ $lowData ? 'bg-amber-100 font-semibold text-amber-800' : 'bg-gray-100 text-gray-700' }}"
                        title="{{ $lowData ? 'Angka BBM kapal ini kurang mewakili, karena kurang dari 80% laporannya punya BBM dan jarak yang sah. Rinciannya ada di Pemeriksaan data.' : 'Persentase laporan yang BBM dan jaraknya sah.' }}">
                        @unless($lowData)<svg aria-hidden="true" viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="#047857" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>@endunless
                        {{ $lowData ? 'Hanya '.$validPct.'% laporan terpakai' : $validPct.'% laporan terpakai' }}
                    </li>
                    @if($h['incomplete'] > 0)
                        <li data-quality="incomplete" class="inline-flex h-7 items-center rounded-full bg-gray-100 px-2.5 text-gray-700" title="Pelayaran ini terpotong oleh tanggal tanpa laporan atau oleh batas tanggal pilihan. Karena itu, pelayaran ini tidak ikut nilai tengah hari, jarak, dan BBM per pelayaran.">{{ $fmt($h['incomplete'], 0) }} pelayaran tidak lengkap</li>
                    @endif
                    @if($h['noted_rows'] > 0)
                        <li><a data-quality="notes" href="{{ route('report.analysis.checks', ['vessel_id' => $vesselId] + $period) }}" class="inline-flex h-7 items-center gap-1.5 rounded-full bg-gray-100 px-2.5 font-medium text-red-700 hover:bg-gray-200"
                               title="Laporan harian yang punya catatan pemeriksaan{{ $h['excluded_rows'] ? '. Sebanyak '.$fmt($h['excluded_rows'], 0).' di antaranya tidak ikut rata-rata kecepatan' : '' }}. Tekan untuk membuka resume anomali.">{{ $fmt($h['noted_rows'], 0) }} laporan bercatatan
                            <svg aria-hidden="true" viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a></li>
                    @endif
                </ul>
            </div>
            <dl class="grid grid-cols-[repeat(auto-fit,minmax(min(210px,100%),1fr))] border-t border-gray-200 xl:grid-cols-[repeat(4,minmax(0,1fr))_minmax(0,1.4fr)]">
                <div class="flex flex-col gap-0.5 border-r border-gray-100 px-6 py-4">
                    <dt class="text-sm text-gray-600">Pelayaran</dt>
                    <dd class="text-2xl font-semibold leading-[30px] text-gray-900">{{ $fmt($h['passages'], 0) }}</dd>
                    <dd class="text-sm text-gray-600">di {{ $fmt($h['routes'], 0) }} rute{{ $h['complete_passages'] < $h['passages'] ? ' · '.$h['complete_passages'].' lengkap' : '' }}</dd>
                </div>
                <div class="flex flex-col gap-0.5 border-r border-gray-100 px-6 py-4" title="Jumlah jam layar (steam time) di laporan At Sea. Waktu dari laporan At Sea terakhir sampai kapal tiba belum termasuk.">
                    <dt class="text-sm text-gray-600">Hari di laut</dt>
                    <dd class="text-2xl font-semibold leading-[30px] text-gray-900">{{ $fmt($h['sea_days'], 0) }}</dd>
                    <dd class="text-sm text-gray-600">{{ $h['sea_hours'] !== null ? $fmt($h['sea_hours']).' jam berlayar' : 'jam berlayar belum bisa dijumlahkan'.($h['hours_used_rows'] ? '. Yang terbaca '.$fmt($h['sea_hours_known']).' jam ('.$h['hours_used_rows'].' dari '.$h['sea_days'].' laporan)' : '') }}</dd>
                </div>
                <div class="flex flex-col gap-0.5 border-r border-gray-100 px-6 py-4">
                    <dt class="text-sm text-gray-600">Jarak</dt>
                    @if($h['distance_used_rows'] === 0)
                        <dd class="text-2xl font-semibold leading-[30px] text-gray-900">—</dd>
                        <dd class="text-sm text-gray-600">belum ada jarak yang sah</dd>
                    @else
                        <dd class="text-2xl font-semibold leading-[30px] text-gray-900"><span data-total="nm">{{ $fmt($h['sea_nm_known'], 0) }}</span> <span class="text-sm font-medium text-gray-600">NM</span></dd>
                        <dd class="text-sm text-gray-600">{{ $h['distance_used_rows'] < $h['sea_days'] ? $h['distance_used_rows'].' dari '.$h['sea_days'].' laporan jaraknya sah' : 'jumlah jarak laporan At Sea' }}</dd>
                    @endif
                </div>
                <div class="flex flex-col gap-0.5 border-r border-gray-100 px-6 py-4">
                    <dt class="text-sm text-gray-600">Kecepatan</dt>
                    <dd class="text-2xl font-semibold leading-[30px] text-gray-900">{{ $h['speed'] === null ? '—' : $fmt($h['speed']) }} @if($h['speed'] !== null)<span class="text-sm font-medium text-gray-600">knot</span>@endif</dd>
                    <dd class="text-sm text-gray-600">{{ $h['speed'] === null ? 'belum ada kecepatan sah' : 'nilai tengah dari '.count($h['speed_values']).' laporan berlayar 20–25 jam' }}</dd>
                </div>
                <div class="flex flex-col gap-0.5 px-6 py-4">
                    @if($latest === [])
                        <dt class="text-sm text-gray-600">Laporan terakhir</dt>
                        <dd class="text-sm leading-[30px] text-gray-600">belum ada laporan</dd>
                    @else
                        <dt class="text-sm text-gray-600">Laporan terakhir · {{ $day($latest[0]->report_date) }}</dt>
                        @foreach($latest as $report)
                            <dd class="pt-1 text-[15px] font-semibold leading-snug text-gray-900">{{ $report->session_type === 'sea' ? 'Di laut, '.$report->departure.' → '.$report->destination : 'Di pelabuhan'.($report->position ? ', '.$report->position : '') }}</dd>
                            <dd class="flex flex-wrap gap-x-3.5 gap-y-1 text-sm text-gray-700">
                                @foreach(($hsdVessel && (float) $report->rob_mfo <= 0 ? ['hsd' => 'Sisa HSD'] : ['mfo' => 'Sisa MFO', 'hsd' => 'HSD']) as $fuel => $label)
                                    {{-- Titik ribuan atau m³ dibaca liter bila masuk akal; sisa jauh di bawah kebiasaan yang tetap tidak masuk akal ditulis tanpa "L". --}}
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap"><span aria-hidden="true" class="h-2 w-2 rounded-sm" style="background: {{ $colors[$fuel] }}"></span>@if($report->{'rob_'.$fuel.'_odd'}){{ $label }} {{ $fmt($report->{'rob_'.$fuel}) }} <span class="rounded bg-amber-100 px-1.5 text-xs font-semibold text-amber-800" title="Angka ini kemungkinan salah isi. Nilainya jauh di bawah sisa {{ strtoupper($fuel) }} kapal ini (nilai tengah {{ $fmt($vessel['rob_usual'][$fuel], 0) }} L pada tanggal yang dipilih), dan dikali 1.000 pun tidak cocok.">tidak wajar</span>@else{{ $label }} {{ $fmt($report->{'rob_'.$fuel}, 0) }} L @if($report->{'rob_'.$fuel.'_thousands'})<span class="rounded bg-blue-50 px-1.5 text-xs font-semibold text-blue-800" title="Tertulis {{ $fmt($report->{'rob_'.$fuel.'_written'}) }}, kemungkinan dengan titik ribuan atau dalam m³. Setelah dikali 1.000, angkanya cocok dengan sisa {{ strtoupper($fuel) }} kapal ini ({{ $fmt($vessel['rob_usual'][$fuel], 0) }} L).">dibaca ×1.000</span>@endif @endif</span>
                                @endforeach
                            </dd>
                        @endforeach
                        @if(count($latest) > 1)<dd class="text-xs text-gray-600">Ada dua laporan bertanggal sama. Jam pembuatannya tidak tercatat, jadi urutannya tidak diketahui.</dd>@endif
                    @endif
                </div>
            </dl>
        </section>

        <section aria-labelledby="bbm-title" class="rounded border border-gray-200 bg-white" data-fuel-card>
            <div class="flex items-center justify-between gap-3 px-6 pt-4">
                <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                    <h2 id="bbm-title" class="text-base font-semibold text-gray-900">Konsumsi BBM</h2>
                    @if($h['rates']['total']['reports'] > 0)
                        <p class="flex flex-wrap items-baseline gap-x-3 text-sm text-gray-600" title="Jumlah BBM dari {{ $h['rates']['total']['reports'] }} laporan At Sea yang BBM-nya sah pada tanggal yang dipilih.">Total di laut
                            @foreach(($hsdVessel ? ['hsd' => 'HSD'] : ['mfo' => 'MFO', 'hsd' => 'HSD']) as $fuel => $fuelName)
                                <span class="inline-flex items-baseline gap-1.5"><span aria-hidden="true" class="h-2 w-2 self-center rounded-sm" style="background: {{ $colors[$fuel] }}"></span>{{ $fuelName }} <strong class="font-semibold tabular-nums text-gray-900" data-total="{{ $fuel }}">{{ $fmt($h['rates']['total'][$fuel.'_l'], 0) }}</strong> L</span>
                            @endforeach
                        </p>
                    @endif
                    @if($h['rates']['total']['switched'] > 0)
                        @php
                            $otherFuel = $meType === 'mfo' ? 'HSD' : 'MFO';
                            $switchDays = collect($vessel['sea_rows'])->where('fuel_ok', true)->where('me_switched', true)->map(fn ($row) => $day($row['date']))->implode(', ');
                        @endphp
                        <span data-switched="{{ $h['rates']['total']['switched'] }}" class="rounded bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-700"
                              title="Pada {{ $switchDays }}, mesin utama terutama memakai {{ $otherFuel }}. BBM hari itu tetap masuk total di laut dan BBM M/E per NM. Hari itu tidak ikut MFO per 24 jam, karena MFO-nya turun akibat pergantian BBM.">Mesin utama pakai {{ $otherFuel }} di {{ $h['rates']['total']['switched'] }} laporan</span>
                    @endif
                </div>
                <div class="flex items-center gap-2.5">
                    @can('admin-access')
                        <button type="button" onclick="openApplyBaselineModal()"
                                class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-blue-700 transition"
                                title="Terapkan hasil analisis kecepatan dan konsumsi BBM ke Static Baseline kapal ini">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                                <path d="M7.707 10.293a1 1 0 10-1.414 1.414l3 3a1 1 0 001.414 0l3-3a1 1 0 00-1.414-1.414L11 11.586V6a1 1 0 10-2 0v5.586l-1.293-1.293z" />
                                <path d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1z" />
                            </svg>
                            Terapkan ke Baseline Management
                        </button>
                    @endcan
                    <details class="relative" data-calc="fuel">
                        <summary class="{{ $popoverSummary }}">Cara hitung</summary>
                        <ul class="{{ $popoverPanel }} space-y-2">
                            @include('pages.partials.maritime_rate_calc', ['rates' => $h['rates'], 'meType' => $meType, 'hsdSources' => $hsdSources])
                            <li><strong>Kisaran normal</strong> adalah pita di grafik yang menunjukkan naik-turun yang masih wajar bagi kapal ini. Batasnya rata-rata periode (angka di kartu) ± 2,66 × rata-rata selisih antarbulan (process behaviour chart). Bulan yang keluar dari pita diberi titik oranye. Angka yang sama dengan batas pita, setelah dibulatkan seperti yang tampil, masih termasuk kisaran normal. Kalau 8 bulan berturut-turut ada di satu sisi rata-rata, kalimat di atas grafik menyebut sejak kapan angkanya naik atau turun. Titik bulan-bulan itu tetap berwarna biasa, karena angkanya masih di dalam pita. Semua bulan yang punya laporan sah ikut dihitung, walaupun hanya 1 laporan. Pita baru bisa dibuat kalau ada sedikitnya {{ \App\Services\VesselEvidence::MIN_MONTHS }} bulan.</li>
                            <li><strong>Arti bulan di luar kisaran.</strong> Setiap laporan berlayar 20–25 jam di bulan itu dibandingkan dengan hari kapal ini di bulan lain yang kecepatannya hampir sama (selisih paling banyak 0,5 knot, sedikitnya 3 hari pembanding). Kalau bedanya di bawah 5%, perubahan itu wajar karena kecepatannya. Kalau lebih, bulan itu disebut lebih boros atau lebih hemat. Untuk HSD per hari, pembandingnya hari dengan jumlah reefer yang sama. Kapal yang BBM M/E-nya bernilai tetap dihitung dengan cara yang sama. Angka tetapnya disebut di Cara hitung bagian atas.</li>
                        </ul>
                    </details>
                </div>
            </div>
            <div class="grid grid-cols-[repeat(auto-fit,minmax(min(260px,100%),1fr))] gap-3 px-6 pt-3.5">
                @foreach($metrics as $key => $metric)
                    @php
                        $chart = $metric['chart'];
                        $geo = $chart ? $plot($chart) : null;
                        $parts = $chart ? $signalParts($key, $chart, false) : [];
                        // Kartu cukup bulan terakhir yang menyimpang (dan pergeseran bila ada); daftar lengkapnya di kalimat grafik.
                        $parts = array_values(array_merge(array_slice(array_filter($parts, fn ($part) => $part['kind'] !== 'geser'), -1),
                            array_filter($parts, fn ($part) => $part['kind'] === 'geser')));
                        $tone =['boros' => 'bg-amber-100 text-amber-800', 'sedikit' => 'bg-amber-100 text-amber-800', 'geser' => 'bg-amber-100 text-amber-800',
                            'hemat' => 'bg-teal-100 text-teal-800'][$parts[0]['kind'] ?? ''] ?? 'bg-gray-100 text-gray-700';
                        $lastIndex = $chart ? array_key_last(array_filter($chart['points'], fn ($point) => $point['value'] !== null)) : null;
                    @endphp
                    <button type="button" data-tile="{{ $key }}" aria-pressed="{{ $key === $selected ? 'true' : 'false' }}" title="{{ $metric['help'] }}"
                            class="flex flex-col gap-2 rounded border border-gray-200 px-4 pb-3 pt-3.5 text-left text-gray-900">
                        <span class="flex items-center gap-2 text-sm font-medium text-gray-700"><span aria-hidden="true" class="h-[3px] w-3 rounded" style="background: {{ $colors[$metric['fuel']] }}"></span>{{ $metric['label'] }}@if($key === 'hsd_day')<span class="font-normal text-gray-500" data-hsd-day-scope>(semua laporan di laut)</span>@endif</span>
                        <span class="flex items-baseline gap-1.5"><span class="text-[28px] leading-8 tracking-tight">{{ $metric['value'] }}</span><span class="text-sm text-gray-600">{{ $metric['unit'] }}</span></span>
                        @if(! empty($metric['split']))<span class="-mt-1 text-xs text-gray-600" {{ ['me_nm' => 'data-me-split', 'mfo_24h' => 'data-mfo-split', 'hsd_day' => 'data-hsd-split'][$key] }}>{{ $metric['split'] }}</span>@endif
                        @if($geo)
                            <span class="relative block h-9 w-full" data-sparkline>
                                <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible"><path d="{{ $geo['line'] }}" fill="none" stroke="#9ca3af" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/></svg>
                                @foreach($chart['points'] as $i => $point)
                                    @if($point['value'] !== null && (isset($chart['outside'][$point['month']]) || $i === $lastIndex))
                                        <span aria-hidden="true" class="absolute h-[7px] w-[7px] -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white" style="left: {{ ($geo['left'])($i) }}%; top: {{ ($geo['top'])($point['value']) }}%; background: {{ isset($chart['outside'][$point['month']]) ? '#b45309' : $colors[$metric['fuel']] }}"></span>
                                    @endif
                                @endforeach
                            </span>
                        @endif
                        <span class="flex flex-wrap gap-1.5">
                            @if($key === 'mfo_24h' && $noMfo)
                                <span data-tile-status="none" class="text-xs leading-5 text-gray-600">Tidak ada MFO di laporan berlayar yang sah</span>
                            @elseif($key === 'hsd_day' && $hsdSources === [])
                                {{-- Rincian kartu sudah meminta memilih sumber; baris status tidak mengulanginya. --}}
                            @elseif($chart === null)
                                <span data-tile-status="few" class="text-xs leading-5 text-gray-600" title="Kisaran normal baru bisa dibuat kalau ada sedikitnya {{ \App\Services\VesselEvidence::MIN_MONTHS }} bulan yang punya laporan sah.">Belum cukup bulan untuk dibandingkan</span>
                            @elseif($parts !== [])
                                <span data-tile-status="signal" data-meaning="{{ $parts[0]['kind'] }}" class="inline-flex items-center gap-1.5 rounded {{ $tone }} px-2 py-0.5 text-xs font-semibold">
                                    @if(in_array($parts[0]['kind'], ['boros', 'hemat', 'sedikit', 'geser'], true))<svg aria-hidden="true" viewBox="0 0 24 24" class="h-2.5 w-2.5" fill="currentColor"><path d="{{ $arrow[$parts[0]['side']] }}"/></svg>@endif{{ implode('. ', array_column($parts, 'text')) }}</span>
                            @else
                                <span data-tile-status="calm" class="text-xs leading-5 text-gray-600">Semua bulan dalam kisaran normal</span>
                            @endif
                        </span>
                    </button>
                @endforeach
            </div>
            <div class="px-6 pb-5 pt-5">
                @foreach($metrics as $key => $metric)
                    @php
                        $chart = $metric['chart'];
                        $color = $colors[$metric['fuel']];
                    @endphp
                    <div data-month-chart="{{ $key }}" @if($key !== $selected) hidden @endif>
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 space-y-1">
                                <h3 class="text-[15px] font-semibold text-gray-900">{{ $metric['label'] }}, rata-rata tiap bulan ({{ ['me_nm' => 'L/NM', 'mfo_24h' => 'L per 24 jam', 'hsd_day' => 'L per hari'][$key] }})</h3>
                                @if($chart)
                                    @php
                                        $long = $signalParts($key, $chart, true);
                                    @endphp
                                    <p class="text-sm text-gray-700" data-month-insight>{{ $long === [] ? 'Semua bulan dalam kisaran normal.' : implode('. ', array_map(fn ($text, $i) => $i > 0 && str_starts_with($text, 'Pada ') ? 'Kemudian, p'.substr($text, 1) : $text, array_column($long, 'text'), array_keys($long))).'.' }}</p>
                                @endif
                            </div>
                            <div role="group" aria-label="Tampilan angka per bulan" class="inline-flex gap-0.5 rounded-md bg-gray-100 p-0.5">
                                <button type="button" data-view-toggle="grafik" aria-pressed="true" class="min-h-[36px] rounded px-3.5 text-sm font-semibold text-gray-900">Grafik</button>
                                <button type="button" data-view-toggle="tabel" aria-pressed="false" class="min-h-[36px] rounded px-3.5 text-sm font-semibold text-gray-900">Tabel</button>
                            </div>
                        </div>
                        @if($key === 'hsd_day')
                            {{-- Sumber yang dihitung: setiap tombol mengirim pilihan baru (?hsd=), lalu kartu, grafik, kisaran, arti bulan, dan tabel HSD dihitung ulang di server. --}}
                            <form method="GET" action="{{ route('report.analysis') }}" class="mt-3 flex flex-wrap items-center gap-1.5" aria-label="Sumber HSD per hari" data-hsd-filter>
                                @foreach(array_filter(['vessel_id' => $vesselId, 'start_date' => $start, 'end_date' => $end, 'fleet' => $fleetFilter, 'sim_speed' => $sim['sim_speed'] ?? null, 'sim_route' => $sim['sim_route'] ?? null]) as $name => $value)
                                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                @endforeach
                                <span class="mr-1 text-xs font-semibold text-gray-600">Sumber yang dihitung</span>
                                @foreach(\App\Services\FuelRates::HSD_SOURCES as $source => $sourceName)
                                    @php
                                        $on = in_array($source, $hsdChosen, true);
                                        $next = $on ? array_values(array_diff($hsdChosen, [$source])) : array_values(array_intersect(array_keys(\App\Services\FuelRates::HSD_SOURCES), [...$hsdChosen, $source]));
                                        $sourceLitres = $fmt($h['rates']['per_day']['parts'][$source] ?? 0, 0);
                                    @endphp
                                    <button type="submit" name="hsd" value="{{ $next === [] ? 'none' : implode(',', $next) }}" aria-pressed="{{ $on ? 'true' : 'false' }}" data-hsd-source="{{ $source }}"
                                            title="{{ ucfirst($sourceName) }}: {{ $sourceLitres }} L HSD per hari pada periode ini. {{ $on ? 'Tekan untuk tidak menghitungnya.' : 'Tekan untuk ikut menghitungnya.' }}"
                                            class="inline-flex min-h-[32px] items-center gap-1.5 rounded-full border px-3 text-sm font-semibold {{ $on ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-gray-500' }}">
                                        @if($on)<svg aria-hidden="true" viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>@endif
                                        {{ ucfirst($sourceName) }} <span class="font-normal tabular-nums {{ $on ? 'text-gray-300' : 'text-gray-500' }}">{{ $sourceLitres }} L</span>
                                    </button>
                                @endforeach
                                @if(count($hsdChosen) < count(\App\Services\FuelRates::HSD_SOURCES))<a href="{{ route('report.analysis', array_filter(['vessel_id' => $vesselId, 'start_date' => $start, 'end_date' => $end, 'fleet' => $fleetFilter, 'sim_speed' => $sim['sim_speed'] ?? null, 'sim_route' => $sim['sim_route'] ?? null])) }}" data-hsd-all class="ml-1 text-sm font-semibold text-red-700 hover:underline">Pilih semua</a>@endif
                                @if($hsdChosen !== [])<button type="submit" name="hsd" value="none" class="ml-1 text-sm font-semibold text-red-700 hover:underline">Kosongkan</button>@endif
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
                                @endphp
                                <ul aria-label="Keterangan grafik" class="mt-3.5 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-700">
                                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-0.5 w-4 rounded" style="background: {{ $color }}"></span>Per bulan</li>
                                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="w-4 border-t border-gray-500"></span>Rata-rata periode {{ $fmt($chart['center'], $metric['decimals']) }} {{ $metric['unit'] }}</li>
                                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-4 rounded-sm" style="background: {{ $washes[$metric['fuel']] }}"></span>Kisaran normal kapal ini {{ $fmt(max(0, $chart['lower']), $metric['decimals']) }}–{{ $fmt($chart['upper'], $metric['decimals']) }} {{ $metric['unit'] }}</li>
                                    @if($chart['outside'])<li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2.5 w-2.5 rounded-full" style="background: #b45309"></span>Bulan di luar kisaran normal</li>@endif
                                </ul>
                                <p class="mt-1.5 text-xs text-gray-600" data-center-explain title="{{ $centerExplain[$key] }}">Garis tengah adalah rata-rata seluruh periode, sama dengan angka di kartu. Setiap titik dihitung dengan cara yang sama, hanya dari laporan bulan itu.</p>
                                <div class="relative mt-1.5 h-[312px]">
                                    <div class="absolute bottom-[4.5rem] left-16 right-3 top-10 sm:right-[6.5rem]">
                                        <span aria-hidden="true" data-axis="{{ $key }}-y" class="absolute -top-8 right-[calc(100%+10px)] whitespace-nowrap text-xs text-gray-600">{{ ['me_nm' => 'L/NM', 'mfo_24h' => 'L per 24 jam', 'hsd_day' => 'L per hari'][$key] }}</span>
                                        <span aria-hidden="true" data-axis="{{ $key }}-x" class="absolute right-[calc(100%+10px)] top-[calc(100%+10px)] text-xs leading-[15px] text-gray-600">Bulan</span>
                                        @foreach($geo['ticks'] as $tick)
                                            <span aria-hidden="true" class="absolute inset-x-0 h-px bg-gray-100" style="top: {{ ($geo['top'])($tick) }}%"></span>
                                            <span aria-hidden="true" class="absolute right-[calc(100%+10px)] -translate-y-1/2 whitespace-nowrap text-xs tabular-nums text-gray-600" style="top: {{ ($geo['top'])($tick) }}%">{{ $fmt($tick, $tick == floor($tick) ? 0 : 1) }}</span>
                                        @endforeach
                                        <span aria-hidden="true" data-band style="top: {{ $bandTop }}%; height: {{ round($bandBottom - $bandTop, 2) }}%; background: {{ $washes[$metric['fuel']] }}" class="absolute inset-x-0"></span>
                                        <span aria-hidden="true" class="absolute inset-x-0 border-t border-gray-500" style="top: {{ ($geo['top'])($chart['center']) }}%"></span>
                                        <span aria-hidden="true" class="absolute left-[calc(100%+10px)] -translate-y-1/2 whitespace-nowrap text-xs leading-[15px] text-gray-700 max-sm:hidden" style="top: {{ ($geo['top'])($chart['center']) }}%">rata-rata periode<br><strong class="font-semibold text-gray-900">{{ $fmt($chart['center'], $metric['decimals']) }} {{ $metric['unit'] }}</strong></span>
                                        <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible"><path d="{{ $geo['line'] }}" fill="none" stroke="{{ $color }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/></svg>
                                        @foreach($chart['points'] as $i => $point)
                                            @continue($point['value'] === null)
                                            @php
                                                // Hanya bulan di luar pita (VesselEvidence::xmr outside). Deret 8 bulan di satu sisi diceritakan di kalimat grafik, titiknya tetap biasa.
                                                $signal = $chart['outside'][$point['month']] ?? null;
                                                // Bulan dengan kurang dari 5 laporan: titik kosong, supaya tidak terbaca setara bulan penuh.
                                                $thinPoint = isset($monthRates[$point['month']]) && $eligible($key, $monthRates[$point['month']]['rates']) < 5;
                                            @endphp
                                            <span data-point="{{ $point['month'] }}" data-value="{{ $fmt($point['value'], $metric['decimals'] + 1) }}"@if($thinPoint) data-thin @endif @if($signal) data-outside="{{ $signal }}" @endif
                                                  title="{{ $monthName($point['month']) }}: {{ $fmt($point['value'], $metric['decimals']) }} {{ $metric['unit'] }}{{ $key === 'me_nm' && isset($monthRates[$point['month']]) ? ' ('.$meSplit($monthRates[$point['month']]['rates']['per_nm'], $hsdVessel).')' : '' }}{{ $key !== 'me_nm' && isset($monthRates[$point['month']]) && ($pointParts = $engineParts($key === 'mfo_24h' ? $monthRates[$point['month']]['rates']['per_24h']['parts'] : $hsdParts($monthRates[$point['month']]['rates']['per_day']['parts']))) !== '' ? ' ('.$pointParts.')' : '' }}{{ isset($monthRates[$point['month']]) ? ' · dari '.$eligible($key, $monthRates[$point['month']]['rates']).' laporan' : '' }}{{ $signal ? ' · '.$meaningOf($key, $point['month'], $signal)['text'] : '' }}{{ $key === 'hsd_day' && isset($reefersByMonth[$point['month']]) ? ($reefersByMonth[$point['month']]['max'] > 0 ? ' · reefer rata-rata '.$fmt($reefersByMonth[$point['month']]['avg'], 0).', paling banyak '.$reefersByMonth[$point['month']]['max'] : ' · tanpa reefer') : '' }}"
                                                  style="left: {{ ($geo['left'])($i) }}%; top: {{ ($geo['top'])($point['value']) }}%; {{ $thinPoint ? 'background: #fff; box-shadow: inset 0 0 0 2px '.($signal ? '#b45309' : $color) : 'background: '.($signal ? '#b45309' : $color) }}"
                                                  class="absolute -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white {{ $signal ? 'h-3 w-3' : 'h-[9px] w-[9px]' }}"></span>
                                        @endforeach
                                        @if($calloutIndex !== false && $calloutIndex !== null)
                                            @php
                                                $calloutPoint = $chart['points'][$calloutIndex];
                                                $calloutSide = $chart['outside'][$lastOutside];
                                                [$calloutLeft, $calloutTop] = [($geo['left'])($calloutIndex), ($geo['top'])($calloutPoint['value'])];
                                                // Label di atas titik "atas" dan di bawah titik "bawah"; bila ruangnya tidak cukup (bidang 200 px, label ±56 px),
                                                // di samping titik, tempat yang biasanya kosong karena bulan lain ada di sisi rata-rata.
                                                $calloutShift = ($calloutSide === 'atas' ? $calloutTop >= 8 : $calloutTop <= 72)
                                                    ? ($calloutLeft > 80 ? 'calc(-100% + 12px)' : ($calloutLeft < 20 ? '-12px' : '-50%')).', '.($calloutSide === 'atas' ? 'calc(-100% - 14px)' : '14px')
                                                    : ($calloutLeft > 60 ? 'calc(-100% - 14px)' : '14px').', -50%';
                                            @endphp
                                            <span class="absolute flex flex-col items-center whitespace-nowrap rounded border border-amber-300 bg-white px-2.5 py-1 shadow-sm"
                                                  style="left: {{ $calloutLeft }}%; top: {{ $calloutTop }}%; transform: translate({{ $calloutShift }})">
                                                <strong class="text-[13px] font-semibold leading-4 tabular-nums text-gray-900">{{ $fmt($calloutPoint['value'], $metric['decimals']) }} {{ $metric['unit'] }}</strong>
                                                <span class="text-[11px] font-semibold leading-[14px] text-amber-800" data-callout>{{ $monthName($lastOutside) }} · {{ ($calloutMeaning = $meaningOf($key, $lastOutside, $calloutSide))['kind'] === 'kecepatan' ? 'kapal lebih '.(str_contains($calloutMeaning['text'], 'lebih lambat') ? 'lambat' : 'cepat') : $calloutMeaning['text'] }}</span>
                                            </span>
                                        @endif
                                        @foreach($chart['points'] as $i => $point)
                                            <span aria-hidden="true" class="absolute top-[calc(100%+10px)] flex -translate-x-1/2 flex-col items-center whitespace-nowrap text-xs leading-[15px] {{ $point['value'] === null ? 'text-gray-500' : 'text-gray-700' }}" style="left: {{ ($geo['left'])($i) }}%"><span class="max-sm:hidden">{{ $carbonMonth($point['month'])->translatedFormat('M') }}</span><span class="sm:hidden">{{ mb_substr($carbonMonth($point['month'])->translatedFormat('M'), 0, 1) }}</span><span class="text-[11px] text-gray-500">{{ $i === 0 || str_ends_with($point['month'], '-01') ? substr($point['month'], 0, 4) : ' ' }}</span>{{-- Grafik dan angka: nilai bulan itu di bawah namanya. --}}<span class="pt-0.5 text-xs font-semibold tabular-nums text-gray-900" data-month-value="{{ $point['month'] }}">{{ $fmt($point['value'], $metric['decimals']) }}</span>{{-- Bulan dengan kurang dari 5 laporan diberi jumlah laporannya, supaya tidak terbaca sebagai bulan penuh. --}}@if($point['value'] !== null && isset($monthRates[$point['month']]) && $eligible($key, $monthRates[$point['month']]['rates']) < 5)<span class="text-[11px] text-gray-500" data-month-thin>{{ $eligible($key, $monthRates[$point['month']]['rates']) }} laporan</span>@endif</span>
                                        @endforeach
                                    </div>
                                </div>
                                @if($thin !== '' || $emptyMonths !== [])
                                    <p class="mt-2 text-xs text-gray-600">@if($thin !== '')Tidak ada titik untuk {{ $thin }}, karena laporannya tidak punya angka yang sah.@endif @if($emptyMonths !== [])Tidak ada titik untuk {{ implode(', ', $emptyMonths) }}, karena tidak ada laporan At Sea di bulan itu.@endif</p>
                                @endif
                            @elseif($key === 'mfo_24h' && $noMfo)
                                <p class="mt-3 text-sm text-gray-600">Grafik MFO tidak ditampilkan, karena laporan berlayar kapal ini tidak berisi MFO.</p>
                            @elseif($key === 'hsd_day' && $hsdSources === [])
                                <p class="mt-3 text-sm text-gray-600">Tidak ada sumber HSD yang dipilih. Pilih A/E, boiler, atau genset untuk menghitung HSD per hari.</p>
                            @else
                                <p class="mt-3 text-sm text-gray-600">Grafik bulanan belum bisa dibuat. Kisaran normal butuh sedikitnya {{ \App\Services\VesselEvidence::MIN_MONTHS }} bulan yang punya laporan sah. Perlebar rentang tanggal, atau lihat angkanya di Tabel.</p>
                            @endif
                        </div>
                    </div>
                @endforeach
                <div data-view="tabel" hidden tabindex="0" role="region" aria-label="Tabel angka BBM per bulan" class="mt-3.5 overflow-x-auto">
                    <table class="w-full min-w-[640px] max-w-4xl text-left text-sm tabular-nums">
                        <thead class="border-b border-gray-300 text-xs font-semibold text-gray-600"><tr><th class="p-2">Bulan</th><th class="p-2 text-right">Laporan sah</th>@foreach($metrics as $metric)<th class="p-2 text-right">{{ $metric['label'] }} ({{ $metric['unit'] }})</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach($vessel['months'] as $month)
                                <tr class="border-b border-gray-100"><td class="p-2">{{ $monthName($month['month']) }}</td><td class="p-2 text-right">{{ $month['rates']['per_nm']['reports'] }}</td>
                                    @foreach($metrics as $key => $metric)
                                        @php
                                            $value = $monthValue($key, $month['rates']);
                                            $signal = $metric['chart']['outside'][$month['month']] ?? null;
                                            $meaning = $signal ? $meaningOf($key, $month['month'], $signal) : null;
                                        @endphp
                                        <td class="p-2 text-right">@if($signal && $meaning['kind'] !== 'kecepatan')<span class="mr-1.5 rounded bg-amber-100 px-1.5 text-xs font-semibold text-amber-800">{{ $kindShort[$meaning['kind']] ?? $meaning['text'] }}</span>@endif{!! $value === null ? '<span class="text-xs text-gray-500">kurang data</span>' : e($fmt($value, $metric['decimals'])) !!}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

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
            <section aria-labelledby="reefer-title" class="rounded border border-gray-200 bg-white px-6 py-5" data-reefer>
                <div class="grid gap-8 lg:grid-cols-[20rem_minmax(0,1fr)]">
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <h2 id="reefer-title" class="text-base font-semibold text-gray-900">A/E dan reefer</h2>
                            <details class="relative" data-calc="reefer">
                                <summary class="{{ $popoverSummary }}">Cara hitung</summary>
                                <div class="{{ $popoverPanel }} space-y-2">
                                    @if($reefer)<p>Grafik sebar ini hanya memakai HSD A/E (tanpa boiler dan genset) dari laporan berlayar 20–25 jam. Laporan pendek tidak dipakai, karena hanya berisi HSD sebagian hari. Setiap titik adalah satu laporan: jumlah reefer dan HSD A/E hari itu. Titik penuh berarti 2 A/E menyala paralel, titik kosong berarti 1 A/E. Garis gelap adalah rata-rata tiap kelompok 5 reefer (0, 1–5, 6–10, …).@if($reefer['slope'] !== null) Setiap reefer tambahan menaikkan HSD A/E sekitar {{ $fmt($reefer['slope'], 1) }} L per reefer per hari. Angka ini berasal dari garis lurus {{ $reefer['line_days'] }} laporan ({{ $reefer['reefer_days'] }} di antaranya membawa reefer). Uji permutasi (jumlah reefer diacak {{ \App\Services\VesselEvidence::PERMUTATIONS }} kali) memberi p {{ $pValue($reefer['p']) }}. Angka di bawah 0,05 dianggap terbukti. {{ $reefer['excluded'] }} laporan dengan HSD A/E jauh di atas kebiasaan (di atas Q3 + 3 × IQR) tidak ikut garis lurus, tetapi tetap tampil sebagai titik.@endif</p>@endif
                                    @if($aeReefer)<p>Jumlah reefer terbanyak diambil dari semua laporan At Sea yang mengisi jumlah A/E, {{ $day($start) }} – {{ $day($end) }}. Laporan 2 A/E dihitung paralel, berapa pun jam paralelnya. Kalau beberapa hari sama banyaknya, yang ditulis tanggal terakhir. Rentang tanggal lain bisa memberi angka lain.</p>
                                        <p>Batang 1 A/E dan 2 A/E adalah rata-rata HSD A/E (tanpa boiler dan genset) dari laporan berlayar 20–25 jam. Batang 2 A/E memuat semua laporan paralel, berapa pun jam paralelnya, dan rata-rata jam paralelnya ditulis di sampingnya. Laporan pendek dan laporan dengan HSD A/E 0 L tidak dihitung, karena yang pertama hanya berisi sebagian hari dan yang kedua tidak tercatat. Angka per reefer adalah seluruh HSD A/E dibagi jumlah reefer, jadi ikut memuat listrik kapal di luar reefer.</p>
                                        <p>Kotak 2 A/E di bawah batang menghitung hari ketika 2 A/E menyala bersamaan sedikitnya {{ \App\Services\VesselEvidence::FULL_PARALLEL_HOURS }} jam, padahal reefernya tidak lebih banyak dari yang pernah dibawa 1 A/E saja. Hari yang paralel hanya beberapa jam, misalnya saat manuver, tidak dihitung. Di armada, hari seperti itu memakai HSD A/E sekitar 1,1 kali hari 1 A/E, sedangkan paralel 20–25 jam sekitar 1,7 kali. Pembandingnya hari 1 A/E di kelompok reefer yang sama (0 | 1–5 | 6–10 …, sedikitnya {{ \App\Services\VesselEvidence::MIN_SAME_LOAD_DAYS }} hari), karena reefer ikut menaikkan HSD A/E. Selisih di bawah 10% dianggap hampir sama. Paralel kadang memang perlu, misalnya untuk crane, cuaca buruk, atau perawatan, jadi cek dulu alasannya sebelum menyebutnya pemborosan.</p>@endif
                                </div>
                            </details>
                        </div>
                        @if($reeferProven)
                            <p class="flex flex-wrap items-baseline gap-x-2"><span class="text-4xl font-semibold tracking-tight text-gray-900" data-reefer-slope>+{{ $fmt($reefer['slope'], 0) }} L</span><span class="text-sm text-gray-700">HSD A/E per hari untuk setiap reefer tambahan</span></p>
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
                            @if($aeReefer['typos'] !== [])<p class="text-xs text-gray-600" data-ae-typo>Jumlah reefer yang janggal tidak dipakai: {{ implode(', ', array_map(fn ($typo) => $typo['reefers'].' reefer ('.$day($typo['date']).')', $aeReefer['typos'])) }}. Angka ini jauh di atas semua laporan lain kapal ini.</p>@endif
                        @endif
                        @if($reefer)
                            <div>
                                <p class="text-xs font-semibold text-gray-600">A/E yang jalan (semua laporan)</p>
                                <ul class="mt-1 space-y-0.5 text-sm text-gray-800">
                                    @foreach($reefer['ae'] as $engines)
                                        <li data-ae-running="{{ $engines['running'] ?? 'none' }}">{{ $runningName($engines['running']) }}: {{ $engines['reports'] }} laporan{{ $engines['parallel_hours'] !== null ? ', rata-rata '.$fmt($engines['parallel_hours']).' jam paralel' : '' }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                    @if($reefer === null)
                        <p class="self-center text-sm text-gray-600">Grafik HSD A/E per reefer tidak ditampilkan, karena A/E kapal ini tidak memakai HSD pada periode ini.</p>
                    @elseif(count($reeferValues) >= 2)
                        @php
                            $reeferX = \App\Services\ChartScale::ticks(0, max(5, max($reeferValues)), 8);
                            // Sumbu HSD dari nilai terkecil sampai terbesar (bukan dari 0): grafik sebar, bukan batang, jadi sebaran titiknya yang perlu terlihat.
                            $reeferY = \App\Services\ChartScale::ticks(min(array_column($reefer['points'], 'y')), max(array_column($reefer['points'], 'y')));
                            // Sumbu X diberi ruang setengah reefer di kedua ujung supaya titik 0 reefer tidak menempel di sumbu.
                            $rx = fn (float $value) => round(($value + 0.6) / ($reeferX['hi'] + 1.2) * 100, 2);
                            $ry = fn (float $value) => round(100 - \App\Services\ChartScale::share($value, $reeferY['lo'], $reeferY['hi']), 2);
                            $hsdColor = $colors['hsd'];
                        @endphp
                        <figure class="min-w-0" data-reefer-chart aria-label="Sebaran HSD A/E per hari menurut jumlah reefer, satu titik per laporan">
                            <figcaption class="text-sm font-semibold text-gray-900">HSD A/E per hari menurut jumlah reefer, laporan berlayar 20–25 jam (L)</figcaption>
                            <ul aria-label="Keterangan grafik reefer" class="mt-2 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-700">
                                @foreach($reefer['ae'] as $engines)
                                    <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2 w-2 rounded-full" style="{{ $engines['running'] === null ? 'border: 1.5px solid #9ca3af' : ($engines['running'] >= 2 ? 'background: '.$hsdColor : 'border: 1.5px solid '.$hsdColor) }}"></span>{{ $runningName($engines['running']) }}</li>
                                @endforeach
                                <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-[3px] w-4 rounded bg-gray-900"></span>Rata-rata tiap kelompok 5 reefer</li>
                            </ul>
                            <p aria-hidden="true" data-axis="reefer-y" class="mt-2 text-xs text-gray-600">HSD A/E (L per hari)</p>
                            <div class="relative h-[300px]">
                                <div class="absolute bottom-14 left-14 right-4 top-7">
                                    @foreach($reeferY['ticks'] as $tick)
                                        <span aria-hidden="true" class="absolute inset-x-0 h-px {{ $tick == 0 ? 'bg-gray-400' : 'bg-gray-100' }}" style="top: {{ $ry($tick) }}%"></span>
                                        <span aria-hidden="true" data-reefer-ytick="{{ $tick }}" class="absolute right-[calc(100%+10px)] -translate-y-1/2 text-xs tabular-nums text-gray-600" style="top: {{ $ry($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                    @endforeach
                                    @foreach($reefer['points'] as $i => $point)
                                        @php $jitter = ((($i * 7919) % 9) - 4) * 0.05; @endphp
                                        <span data-reefer-point aria-hidden="true" title="{{ $day($point['date']) }}: {{ $point['x'] }} reefer, HSD A/E {{ $fmt($point['y'], 0) }} L{{ $point['ae'] !== null ? ', '.$runningName($point['ae']).($point['ae'] >= 2 && $point['parallel'] !== null ? ' '.$fmt($point['parallel']).' jam' : '') : '' }}"
                                              class="absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full" style="left: {{ $rx($point['x'] + $jitter) }}%; top: {{ $ry($point['y']) }}%; {{ $point['ae'] === null ? 'border: 1.5px solid #9ca3af; background: #fff' : ($point['ae'] >= 2 ? 'background: '.$hsdColor.'; opacity: .7' : 'border: 1.5px solid '.$hsdColor.'; background: #fff') }}"></span>
                                    @endforeach
                                    @foreach($reefer['bins'] as $bin)
                                        <span data-reefer-bin="{{ $bin['label'] }}" data-mean="{{ round($bin['mean']) }}" title="{{ $bin['label'] }} reefer: rata-rata {{ $fmt($bin['mean'], 0) }} L per hari dari {{ $bin['days'] }} laporan"
                                              class="absolute h-[3px] -translate-y-1/2 rounded bg-gray-900" style="left: {{ $rx($bin['from'] - 0.45) }}%; width: {{ round($rx($bin['to'] + 0.45) - $rx($bin['from'] - 0.45), 2) }}%; top: {{ $ry($bin['mean']) }}%"></span>
                                        <span aria-hidden="true" class="absolute -translate-x-1/2 -translate-y-[calc(100%+5px)] whitespace-nowrap rounded bg-white/90 px-1 text-xs font-semibold tabular-nums text-gray-900" style="left: {{ $rx(($bin['from'] + $bin['to']) / 2) }}%; top: {{ $ry($bin['mean']) }}%">{{ $fmt($bin['mean'], 0) }}</span>
                                    @endforeach
                                    @foreach($reeferX['ticks'] as $tick)
                                        <span aria-hidden="true" class="absolute top-[calc(100%+8px)] -translate-x-1/2 text-xs tabular-nums text-gray-600" style="left: {{ $rx($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                    @endforeach
                                    <span aria-hidden="true" data-axis="reefer-x" class="absolute left-1/2 top-[calc(100%+28px)] -translate-x-1/2 whitespace-nowrap text-xs text-gray-600">Jumlah reefer per laporan</span>
                                </div>
                            </div>
                            <table class="sr-only">
                                <caption>Rata-rata HSD A/E per hari tiap kelompok jumlah reefer</caption>
                                <thead><tr><th>Reefer</th><th>HSD A/E per hari (L)</th><th>Laporan</th></tr></thead>
                                <tbody>@foreach($reefer['bins'] as $bin)<tr><td>{{ $bin['label'] }}</td><td>{{ $fmt($bin['mean'], 0) }}</td><td>{{ $bin['days'] }}</td></tr>@endforeach</tbody>
                            </table>
                        </figure>
                    @else
                        <p class="self-center text-sm text-gray-600">{{ reset($reeferValues) === 0 ? 'Pengaruh reefer belum bisa dilihat. Kapal tidak membawa reefer pada periode ini.' : 'Pengaruh reefer belum bisa dilihat. Jumlah reefernya sama di semua laporan ('.reset($reeferValues).').' }}</p>
                    @endif
                </div>
                @if($aeReefer && count(array_unique(array_column($aeReefer['points'], 'x'))) >= 2)
                    @php
                        // Semua laporan yang mengisi A/E, bukan hanya 20–25 jam: jumlah reefer dan A/E tidak tergantung jam layar.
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
                    <figure class="mt-6 border-t border-gray-100 pt-5" data-ae-lanes aria-label="Jumlah reefer per laporan, menurut A/E yang jalan">
                        <figcaption class="text-sm font-semibold text-gray-900">Jumlah reefer per laporan, menurut A/E yang jalan</figcaption>
                        <p class="text-xs text-gray-600">Setiap titik adalah laporan satu hari. Makin ke kanan, makin banyak reefer yang dibawa. Datanya semua laporan {{ $day($start) }} – {{ $day($end) }} yang mengisi jumlah A/E.</p>
                        <div class="mt-8 grid grid-cols-[11rem_minmax(0,1fr)] gap-x-4">
                            @foreach($lanes as $lane => $laneInfo)
                                @php $laneMax = $lane === 1 ? $single : $aeReefer['double']; @endphp
                                <div class="flex flex-col justify-center pb-7">
                                    <span class="text-sm font-semibold text-gray-900">{{ $laneInfo['name'] }}</span>
                                    <span class="text-xs text-gray-600">{{ $laneInfo['note'] }}</span>
                                </div>
                                <div class="relative mb-7 rounded bg-gray-50 px-16 py-2">
                                    {{-- Laporan dengan jumlah reefer yang sama ditumpuk dalam satu kotak (lebar ≤ 0,9 jarak antar-reefer), jadi setiap laporan tetap terlihat.
                                         Tumpukan 0 reefer boleh melebar ke ruang kosong di kiri sumbu (kolom kanannya tetap di 0), supaya tidak menjadi satu kolom yang sangat tinggi. --}}
                                    <div class="grid min-h-8 items-center">
                                        @foreach($laneStacks[$lane] ?? [] as $x => $stack)
                                            <div class="col-start-1 row-start-1 flex flex-wrap content-center gap-px {{ $x === 0 ? 'justify-end' : 'justify-center' }}" style="{{ $x === 0
                                                ? 'width: calc(3.75rem + 4px); margin-left: -3.75rem'
                                                : 'width: min('.round(0.9 * $laneUnit, 2).'%, 7.5rem); margin-left: calc('.$lx($x).'% - min('.round(0.45 * $laneUnit, 2).'%, 3.75rem))' }}">
                                                @foreach($stack as $point)
                                                    @php $isMax = $point['x'] === $laneMax['max'] && $point['date'] === $laneMax['max_date']; @endphp
                                                    <span data-ae-dot="{{ $lane }}" data-x="{{ $point['x'] }}" title="{{ $day($point['date']) }}: {{ $point['x'] }} reefer, {{ $runningName($point['ae']) }}{{ $point['ae'] >= 2 && $point['parallel'] !== null ? ' '.$fmt($point['parallel']).' jam' : '' }}"
                                                          class="h-2 w-2 shrink-0 rounded-full" style="{{ $lane === 2 ? 'background: '.$colors['hsd'].'; opacity: .6' : 'border: 1.5px solid '.$colors['hsd'].'; background: #fff' }}{{ $isMax ? '; outline: 2px solid #111827; outline-offset: 2px; opacity: 1' : '' }}"></span>
                                                @endforeach
                                            </div>
                                        @endforeach
                                    </div>
                                    @if($laneMax['max'] > 0)
                                        @php $nearEnd = $lx($laneMax['max']) > 75; @endphp
                                        <span {{ $lane === 1 ? 'data-ae-max' : 'data-ae-max2' }} class="absolute {{ $lane === 1 ? '-top-5' : 'top-[calc(100%+6px)]' }} whitespace-nowrap text-xs font-semibold text-gray-900 {{ $nearEnd ? '-translate-x-full' : '' }}" style="left: calc(4rem + (100% - 8rem) * {{ $lx($laneMax['max']) / 100 }})">Paling banyak {{ $lane === 1 ? 'tanpa paralel' : 'saat paralel' }}: {{ $laneMax['max'] }} reefer ({{ $day($laneMax['max_date']) }})</span>
                                    @endif
                                </div>
                            @endforeach
                            <div></div>
                            <div class="px-16"><div class="relative h-9">
                                {{-- Reefer selalu bilangan bulat: tick 0,5 tidak ditulis (dulu tampil "0 1 1 2 2"). --}}
                                @foreach(array_filter($laneX['ticks'], fn ($tick) => fmod($tick, 1) == 0) as $tick)
                                    <span aria-hidden="true" class="absolute top-1 -translate-x-1/2 text-xs tabular-nums text-gray-600" style="left: {{ $lx($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                @endforeach
                                <span aria-hidden="true" data-axis="lanes-x" class="absolute left-1/2 top-5 -translate-x-1/2 whitespace-nowrap text-xs text-gray-600">Jumlah reefer per laporan</span>
                            </div></div>
                        </div>
                        <table class="sr-only">
                            <caption>A/E yang jalan per kelompok jumlah reefer</caption>
                            <thead><tr><th>Reefer</th><th>Laporan</th><th>1 A/E</th><th>2 A/E</th><th>Rata-rata jam paralel</th></tr></thead>
                            <tbody>@foreach($aeReefer['groups'] as $group)<tr><td>{{ $group['label'] }}</td><td>{{ $group['reports'] }}</td><td>{{ $group['single'] }}</td><td>{{ $group['double'] }}</td><td>{{ $group['parallel_hours'] === null ? '—' : $fmt($group['parallel_hours']) }}</td></tr>@endforeach</tbody>
                        </table>
                    </figure>
                @endif
                {{-- Tanpa reefer sama sekali, kartu persentil 95 hanya akan berisi "0 reefer". --}}
                @if($ev['ae_p95'] && max($ev['ae_p95']['single']['max'] ?? 0, $ev['ae_p95']['double']['max'] ?? 0) > 0)
                    @php
                        $p95Cards = [1 => ['name' => '1 A/E', 'info' => $ev['ae_p95']['single']], 2 => ['name' => '2 A/E paralel', 'info' => $ev['ae_p95']['double']]];
                    @endphp
                    <div class="mt-6 border-t border-gray-100 pt-5" role="group" aria-labelledby="ae-p95-title" data-ae-p95>
                        <h3 id="ae-p95-title" class="text-sm font-semibold text-gray-900">Reefer pada 95% laporan (persentil 95)</h3>
                        <p class="text-xs text-gray-600">Dari setiap 100 laporan, 95 membawa reefer sebanyak angka ini atau kurang. Satu hari dengan muatan jauh lebih banyak tidak menggeser angkanya. Angka ini hanya menggambarkan muatan reefer. Kapasitas A/E tidak dihitung di sini. Datanya semua laporan At Sea yang mengisi jumlah A/E, {{ $day($start) }} – {{ $day($end) }}.</p>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2">
                            @foreach($p95Cards as $engines => $card)
                                <div class="rounded border border-gray-200 px-4 py-3" data-ae-p95-card="{{ $engines }}">
                                    <p class="text-sm font-semibold text-gray-900">{{ $card['name'] }}</p>
                                    @if($card['info']['p95'] === null)
                                        <p class="mt-1 text-sm text-gray-600">Tidak ada laporan {{ $card['name'] }}.</p>
                                    @else
                                        <p class="mt-1"><span class="text-3xl font-semibold tracking-tight tabular-nums text-gray-900" data-ae-p95-value>{{ $card['info']['p95'] }}</span> <span class="text-sm text-gray-700">reefer</span></p>
                                        <p class="text-xs text-gray-600">Dari {{ $card['info']['reports'] }} laporan, 95% membawa {{ $card['info']['p95'] }} reefer atau kurang. Muatan terbanyak {{ $card['info']['max'] }} reefer.</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if($aeReefer && ($aeReefer['fuel']['hsd_share'] ?? 1) < 0.9)
                    <p class="mt-6 border-t border-gray-100 pt-5 text-sm text-gray-700" data-ae-mfo>Perbandingan 1 A/E dan 2 A/E tidak ditampilkan. A/E kapal ini juga memakai MFO ({{ $fmt(100 * (1 - $aeReefer['fuel']['hsd_share']), 0) }}% dari BBM A/E di laporan berlayar 20–25 jam), jadi HSD saja tidak mewakili pemakaian A/E.</p>
                @elseif($aeReefer && $aeReefer['fuel'][1]['reports'] + $aeReefer['fuel'][2]['reports'] > 0)
                    @php
                        $aeFuel = $aeReefer['fuel'];
                        $bars = array_filter([1 => $aeFuel[1], 2 => $aeFuel[2]], fn ($bar) => $bar['reports'] > 0);
                        // Batang mulai dari 0 supaya panjangnya sebanding dengan liter.
                        $barScale = \App\Services\ChartScale::ticks(0, max(array_column($bars, 'mean')));
                        $bx = fn (float $value) => round(\App\Services\ChartScale::share($value, 0, $barScale['hi']), 2);
                        $extra = $aeFuel['extra'];
                    @endphp
                    <figure class="mt-6 border-t border-gray-100 pt-5" data-ae-fuel aria-label="HSD A/E per hari, 1 A/E dibanding 2 A/E paralel">
                        <figcaption class="text-sm font-semibold text-gray-900">HSD A/E per hari (laporan 20–25 jam): 1 A/E dibanding 2 A/E paralel</figcaption>
                        <p class="text-xs text-gray-600">Rata-rata dari laporan berlayar 20–25 jam, {{ $day($start) }} – {{ $day($end) }}. A/E memasok listrik seluruh kapal, termasuk reefer.</p>
                        <div class="mt-4 max-w-4xl space-y-3">
                            @foreach($bars as $engines => $bar)
                                <div class="grid grid-cols-[11rem_minmax(0,1fr)_14rem] items-center gap-x-4" data-ae-bar="{{ $engines }}" data-mean="{{ round($bar['mean']) }}" data-reports="{{ $bar['reports'] }}">
                                    <span class="leading-tight"><span class="block text-sm font-semibold text-gray-900">{{ $engines === 1 ? '1 A/E' : '2 A/E paralel' }}</span><span class="block text-xs text-gray-600">{{ $bar['reports'] }} laporan{{ $bar['parallel_hours'] !== null ? ' · paralel rata-rata '.$fmt($bar['parallel_hours']).' jam' : '' }}</span></span>
                                    <span class="relative block h-8 rounded-sm bg-gray-50"><span aria-hidden="true" class="absolute inset-y-0 left-0 rounded-sm" style="width: {{ $bx($bar['mean']) }}%; background: {{ $colors['hsd'] }}; opacity: {{ $engines === 1 ? '.55' : '1' }}"></span></span>
                                    <span class="leading-tight"><span class="block text-sm"><strong class="font-semibold tabular-nums text-gray-900">{{ $fmt($bar['mean'], 0) }} L</strong> per hari</span><span class="block text-xs text-gray-600" data-ae-per-reefer="{{ $engines }}">{{ $bar['per_reefer'] === null ? 'tidak membawa reefer' : $fmt($bar['per_reefer'], 0).' L per reefer (HSD A/E ÷ rata-rata '.$fmt($bar['reefers'], 1).' reefer)' }}</span></span>
                                </div>
                            @endforeach
                            <div class="grid grid-cols-[11rem_minmax(0,1fr)_14rem] gap-x-4" aria-hidden="true">
                                <span></span>
                                <span class="relative block h-9">
                                    @foreach($barScale['ticks'] as $tick)
                                        <span class="absolute top-0 -translate-x-1/2 text-xs tabular-nums text-gray-600" style="left: {{ $bx($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                    @endforeach
                                    <span data-axis="aefuel-x" class="absolute left-1/2 top-5 -translate-x-1/2 whitespace-nowrap text-xs text-gray-600">HSD A/E per hari (L)</span>
                                </span>
                                <span></span>
                            </div>
                        </div>
                        @if($extra && $extra['long'] > 0)
                            @php
                                // Hari paralel seharian dengan reefer yang pernah ditangani 1 A/E, dibanding hari 1 A/E dengan reefer setara (VesselEvidence::parallelExtra).
                                $verdict = $extra['reports'] === 0 ? 'tanpa-pembanding' : ($extra['pct'] >= 10 ? 'lebih' : ($extra['pct'] <= -10 ? 'kurang' : 'sama'));
                                $hours = \App\Services\VesselEvidence::FULL_PARALLEL_HOURS;
                                $reeferText = $extra['reports'] === 0 ? null : ($extra['reefers_max'] === 0 ? 'tidak membawa reefer'
                                    : 'membawa '.($extra['reefers_min'] === $extra['reefers_max'] ? $extra['reefers_max'] : $extra['reefers_min'].'–'.$extra['reefers_max']).' reefer');
                                $title = ['tanpa-pembanding' => null,
                                    'lebih' => '2 A/E menghabiskan '.$fmt($extra['per_day'], 0).' L HSD lebih banyak per hari',
                                    'kurang' => '2 A/E menghabiskan HSD lebih sedikit per hari',
                                    'sama' => '2 A/E menghabiskan HSD hampir sama dengan 1 A/E'][$verdict];
                                $uncompared = $extra['long'] - $extra['reports'];
                                $skipped = array_filter([
                                    $extra['short'] ? $extra['short'].' hari lainnya tidak dihitung karena 2 A/E menyala bersamaan kurang dari '.$hours.' jam.' : null,
                                    $verdict !== 'tanpa-pembanding' && $uncompared > 0 ? ($extra['short'] ? 'Ada juga ' : '').$uncompared.' hari yang tidak dihitung karena tidak ditemukan hari pembanding saat 1 A/E digunakan dengan jumlah reefer yang relatif sama.' : null]);
                            @endphp
                            <div class="mt-2 max-w-4xl space-y-1 rounded px-3 py-2 text-sm {{ $verdict === 'lebih' ? 'bg-amber-50 text-amber-900' : 'bg-gray-50 text-gray-800' }}" data-ae-extra="{{ $verdict }}">
                                @if($verdict === 'tanpa-pembanding')
                                    <p>Ada {{ $extra['long'] }} hari ketika 2 A/E beroperasi sepanjang hari. Namun, belum cukup data untuk membandingkannya dengan hari ketika hanya 1 A/E beroperasi dan jumlah reefer yang dibawa relatif sama.</p>
                                @else
                                    <p class="font-semibold">{{ $title }}</p>
                                    <p>{{ $extra['date'] !== null ? 'Pada '.$day($extra['date']).', kapal menggunakan 2 A/E secara bersamaan selama '.$fmt($extra['parallel_hours'], fmod($extra['parallel_hours'], 1) == 0 ? 0 : 1).' jam' : 'Dalam '.$extra['reports'].' hari, kapal menggunakan 2 A/E secara bersamaan selama minimal '.$hours.' jam' }} saat {{ $reeferText }}. Sebagai perbandingan, {{ $extra['limit'] > 0 ? 'kapal pernah membawa '.$extra['limit'].' reefer hanya dengan 1 A/E' : 'kapal juga pernah berlayar tanpa reefer hanya dengan 1 A/E' }}.</p>
                                    <ul class="list-disc pl-5">
                                        <li>2 A/E: {{ $fmt($extra['fuel'], 0) }} L HSD per hari</li>
                                        <li>1 A/E, jumlah reefer relatif sama: {{ $fmt($extra['base'], 0) }} L HSD per hari</li>
                                        <li>Selisih: {{ $fmt(abs($extra['per_day']), 0) }} L {{ $extra['per_day'] >= 0 ? 'lebih banyak' : 'lebih sedikit' }} per hari saat 2 A/E digunakan{{ $extra['reports'] > 1 ? ', total ±'.$fmt(abs($extra['total']), 0).' L dalam '.$extra['reports'].' hari' : '' }}.</li>
                                    </ul>
                                @endif
                                @if($skipped !== [])<p class="text-xs text-gray-600">{{ implode(' ', $skipped) }}</p>@endif
                            </div>
                        @endif
                    </figure>
                @endif
            </section>
        @endif

        @php $speedShare = $ev['speed_share']; @endphp
        @if($speedShare !== [])
            @php
                $topShare = max(array_column($speedShare, 'share'));
                $topBins = array_values(array_filter($speedShare, fn ($bin) => abs($bin['share'] - $topShare) < 1e-9));
                $shareText = static fn (float $share) => $share > 0 && $share < 0.5 ? '<1%' : $fmt($share, 0).'%';
                // Batas tiap kolom ditulis jelas: 9,50–10,49 (speed dibulatkan ke knot terdekat), ujung gabungan "< 9,50" atau "≥ 14,50".
                $knotRange = static fn (array $bin) => $bin['low'] === null ? '< '.$fmt($bin['high'], 2)
                    : ($bin['high'] === null ? '≥ '.$fmt($bin['low'], 2) : $fmt($bin['low'], 2).'–'.$fmt($bin['high'] - 0.01, 2));
                // Kecepatan normal simulasi: garis di dalam kolom knot-nya (geser sesuai pecahan knot); tidak digambar bila kolomnya digabung.
                $normalSpeed = $simNormal['speed'] ?? null;
                $normalColumn = $normalSpeed === null ? false : array_search((string) (int) round($normalSpeed), array_column($speedShare, 'label'), true);
                $normalAt = $normalColumn === false ? null : round(($normalColumn + 0.5 + $normalSpeed - round($normalSpeed)) / count($speedShare) * 100, 2);
            @endphp
            <section aria-labelledby="speed-share-title" class="rounded border border-gray-200 bg-white px-6 py-5" data-speed-share>
                <div class="flex items-center justify-between gap-3">
                    <div class="flex flex-wrap items-baseline gap-2.5">
                        <h2 id="speed-share-title" class="text-base font-semibold text-gray-900">Kecepatan berlayar</h2>
                        <span class="text-sm text-gray-600">persen jam layar di tiap kecepatan, dibulatkan ke knot terdekat</span>
                    </div>
                    <details class="relative" data-calc="speed-share">
                        <summary class="{{ $popoverSummary }}">Cara hitung</summary>
                        <div class="{{ $popoverPanel }} space-y-2">
                            <p>Setiap batang menunjukkan bagian jam layar di satu kecepatan. Jam layarnya diambil dari laporan yang speed dan jamnya sah ({{ $fmt(array_sum(array_column($speedShare, 'hours'))) }} jam), lalu dikelompokkan menurut speed yang dibulatkan ke knot terdekat. Contohnya, batang 9,50–10,49 berisi speed 9,50 sampai di bawah 10,50 knot, jadi 9,9 knot masuk batang itu. Knot di ujung yang masing-masing di bawah 1% digabung.</p>
                            @if($normalAt !== null)<p data-speed-normal-calc>Garis hitam adalah kecepatan normal {{ $fmt($normalSpeed, 2) }} knot, yaitu nilai tengah (median) speed dari {{ $simNormal['reports'] }} laporan berlayar 20–25 jam. Separuh hari itu lebih lambat dan separuh lebih cepat. Angka ini juga dipakai di kepala halaman dan sebagai titik awal simulasi. Rata-ratanya {{ $fmt($simNormal['speed_mean'], 2) }} knot, tetapi nilai tengah lebih tahan terhadap hari yang sangat lambat atau sangat cepat karena cuaca, arus, atau menunggu. Garis memakai skala knot yang sama dengan batang, jadi {{ $fmt($normalSpeed) }} knot jatuh di batang {{ $knotRange($speedShare[$normalColumn]) }}.</p>@endif
                        </div>
                    </details>
                </div>
                <p class="mt-1 text-sm text-gray-700" data-speed-lead>Kapal paling sering berlayar di {{ implode(' dan ', array_map($knotRange, $topBins)) }} knot, yaitu {{ count($topBins) > 1 ? 'masing-masing ' : '' }}{{ $shareText($topShare) }} dari jam layar.@if($normalAt !== null) Garis hitam adalah kecepatan normal ({{ $fmt($normalSpeed) }} knot), yang juga menjadi titik awal simulasi di bawah.@endif</p>
                <p aria-hidden="true" data-axis="speed-y" class="mt-2 text-xs text-gray-600">Persen jam layar</p>
                <div class="relative h-[236px] max-w-3xl" role="img" aria-label="Persen jam layar per rentang kecepatan: {{ implode(', ', array_map(fn ($bin) => $knotRange($bin).' knot '.$shareText($bin['share']), $speedShare)) }}">
                    {{-- Histogram: tiap batang selebar rentang knot-nya, tanpa celah, supaya garis normal jatuh di dalam batang yang memuat angkanya. --}}
                    <div class="absolute bottom-12 left-1 right-1 top-10 flex border-b border-gray-300">
                        @if($normalAt !== null)
                            <span aria-hidden="true" data-speed-normal title="Kecepatan normal {{ $fmt($normalSpeed) }} knot" class="absolute -top-6 bottom-0 z-10 w-0.5 -translate-x-1/2 bg-gray-900" style="left: {{ $normalAt }}%"></span>
                            <span aria-hidden="true" data-speed-normal-label class="absolute -top-10 z-10 whitespace-nowrap text-xs font-semibold text-gray-900 {{ $normalAt > 60 ? '-translate-x-full pr-1.5' : 'pl-1.5' }}" style="left: {{ $normalAt }}%">normal {{ $fmt($normalSpeed) }} knot</span>
                        @endif
                        @foreach($speedShare as $bin)
                            @php $barHeight = round($bin['share'] / $topShare * 100, 2); @endphp
                            <div class="relative h-full flex-1" data-speed-bin="{{ $bin['label'] }}" data-share="{{ round($bin['share']) }}" title="{{ $knotRange($bin) }} knot: {{ $fmt($bin['hours']) }} jam layar ({{ $shareText($bin['share']) }})">
                                <span aria-hidden="true" data-speed-bar class="absolute inset-x-0 bottom-0 rounded-t-sm border-x border-white bg-slate-500" style="height: {{ $barHeight }}%"></span>
                                <span aria-hidden="true" class="absolute left-1/2 -translate-x-1/2 whitespace-nowrap text-xs font-semibold tabular-nums text-gray-900" style="bottom: calc({{ $barHeight }}% + 4px)">{{ $shareText($bin['share']) }}</span>
                                <span aria-hidden="true" class="absolute left-1/2 top-[calc(100%+6px)] -translate-x-1/2 whitespace-nowrap text-[11px] tabular-nums text-gray-600">{{ $knotRange($bin) }}</span>
                            </div>
                        @endforeach
                        <span aria-hidden="true" data-axis="speed-x" class="absolute left-1/2 top-[calc(100%+26px)] -translate-x-1/2 whitespace-nowrap text-xs text-gray-600">Kecepatan (knot, dibulatkan ke knot terdekat)</span>
                    </div>
                </div>
            </section>
        @endif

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
            @endphp
            <section id="propeller-slip" aria-labelledby="prop-slip-title" class="rounded border border-gray-200 bg-white px-6 py-5" data-prop-slip>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-baseline gap-2.5">
                            <h2 id="prop-slip-title" class="text-base font-semibold text-gray-900">Tren Propeller Slip</h2>
                            <span class="text-sm text-gray-600">nilai tengah propeller slip (%) tiap bulan dari laporan At Sea</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <div role="group" aria-label="Tampilan propeller slip per bulan" class="inline-flex gap-0.5 rounded-md bg-gray-100 p-0.5">
                            <button type="button" data-slip-toggle="grafik" aria-pressed="true" class="min-h-[36px] rounded px-3.5 text-sm font-semibold text-gray-900">Grafik</button>
                            <button type="button" data-slip-toggle="tabel" aria-pressed="false" class="min-h-[36px] rounded px-3.5 text-sm font-semibold text-gray-900">Tabel</button>
                        </div>
                        <details class="relative" data-calc="prop-slip">
                            <summary class="{{ $popoverSummary }}">Cara hitung</summary>
                            <ul class="{{ $popoverPanel }} list-disc space-y-1.5 pl-8">
                                <li><strong>Data yang dipakai.</strong> Hanya laporan At Sea yang speed (1–25 knot) dan jam layarnya sah. Laporan saat kapal berhenti (speed 0 / slip 100%), isian kosong, hasil gagal hitung (<code>NaN</code>), serta nilai ekstrem di luar −100% sampai 100% tidak ikut dihitung.</li>
                                <li><strong>Nilai tengah bulanan dan periode.</strong> Setiap titik grafik adalah nilai tengah (median) <em>propeller slip</em> pada bulan itu, dan garis tengah adalah nilai tengah seluruh periode ({{ $fmt($propSlip['median'], 1) }}% dari {{ $fmt($propSlip['reports'], 0) }} laporan). Nilai tengah dipakai supaya satu salah ketik RPM harian tidak menggeser tren.</li>
                                <li><strong>Slip negatif maupun positif.</strong> Nilai positif umumnya menandakan hambatan arus/ombak atau <em>hull fouling</em>, sedangkan nilai negatif dapat terjadi saat kapal terdorong arus searah.</li>
                            </ul>
                        </details>
                    </div>
                </div>
                <dl class="mt-3.5 grid grid-cols-2 gap-3 border-y border-gray-100 py-3 sm:grid-cols-4">
                    <div>
                        <dt class="text-xs text-gray-600">Nilai tengah periode</dt>
                        <dd class="text-xl font-semibold tabular-nums text-gray-900" data-slip-median>{{ $fmt($propSlip['median'], 1) }}%</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-600">Rata-rata periode</dt>
                        <dd class="text-xl font-semibold tabular-nums text-gray-900" data-slip-mean>{{ $fmt($propSlip['mean'], 1) }}%</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-600">Rentang harian</dt>
                        <dd class="text-xl font-semibold tabular-nums text-gray-900">{{ $fmt($propSlip['min'], 1) }}% – {{ $fmt($propSlip['max'], 1) }}%</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-600">Laporan terpakai</dt>
                        <dd class="text-xl font-semibold tabular-nums text-gray-900" data-slip-reports>{{ $fmt($propSlip['reports'], 0) }} <span class="text-xs font-normal text-gray-600">laporan</span></dd>
                    </div>
                </dl>
                <div data-slip-view="grafik">
                    <ul aria-label="Keterangan grafik propeller slip" class="mt-3.5 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-700">
                        <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-0.5 w-4 rounded" style="background: {{ $slipColor }}"></span>Nilai tengah per bulan</li>
                        <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="w-4 border-t border-gray-500"></span>Nilai tengah periode {{ $fmt($propSlip['median'], 1) }}%</li>
                    </ul>
                    <div class="relative mt-2 h-[312px]">
                        <div class="absolute bottom-[4.5rem] left-16 right-3 top-10 sm:right-[7rem]">
                            <span aria-hidden="true" data-axis="slip-y" class="absolute -top-8 right-[calc(100%+10px)] whitespace-nowrap text-xs text-gray-600">Slip (%)</span>
                            <span aria-hidden="true" data-axis="slip-x" class="absolute right-[calc(100%+10px)] top-[calc(100%+10px)] text-xs leading-[15px] text-gray-600">Bulan</span>
                            @foreach($slipScale['ticks'] as $tick)
                                <span aria-hidden="true" class="absolute inset-x-0 h-px {{ $tick == 0 ? 'bg-gray-300' : 'bg-gray-100' }}" style="top: {{ $slipTop($tick) }}%"></span>
                                <span aria-hidden="true" class="absolute right-[calc(100%+10px)] -translate-y-1/2 whitespace-nowrap text-xs tabular-nums text-gray-600" style="top: {{ $slipTop($tick) }}%">{{ $fmt($tick, $tick == floor($tick) ? 0 : 1) }}%</span>
                            @endforeach
                            @if($slipScale['lo'] < 0 && $slipScale['hi'] > 0 && ! in_array(0.0, $slipScale['ticks'], true))
                                <span aria-hidden="true" class="absolute inset-x-0 border-t border-dashed border-gray-300" style="top: {{ $slipTop(0.0) }}%"></span>
                            @endif
                            <span aria-hidden="true" class="absolute inset-x-0 border-t border-gray-500" style="top: {{ $slipTop($propSlip['median']) }}%"></span>
                            <span aria-hidden="true" class="absolute left-[calc(100%+10px)] -translate-y-1/2 whitespace-nowrap text-xs leading-[15px] text-gray-700 max-sm:hidden" style="top: {{ $slipTop($propSlip['median']) }}%">nilai tengah periode<br><strong class="font-semibold text-gray-900">{{ $fmt($propSlip['median'], 1) }}%</strong></span>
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
                                <span aria-hidden="true" class="absolute top-[calc(100%+10px)] flex -translate-x-1/2 flex-col items-center whitespace-nowrap text-xs leading-[15px] {{ $point['value'] === null ? 'text-gray-500' : 'text-gray-700' }}" style="left: {{ $slipLeft($i) }}%">
                                    <span class="max-sm:hidden">{{ $carbonMonth($point['month'])->translatedFormat('M') }}</span>
                                    <span class="sm:hidden">{{ mb_substr($carbonMonth($point['month'])->translatedFormat('M'), 0, 1) }}</span>
                                    <span class="text-[11px] text-gray-500">{{ $i === 0 || str_ends_with($point['month'], '-01') ? substr($point['month'], 0, 4) : ' ' }}</span>
                                    <span class="pt-0.5 text-xs font-semibold tabular-nums text-gray-900" data-slip-month-value="{{ $point['month'] }}">{{ $point['value'] === null ? '—' : $fmt($point['value'], 1).'%' }}</span>
                                    @if($point['value'] !== null && $point['reports'] < 5)<span class="text-[11px] text-gray-500" data-slip-month-thin>{{ $point['reports'] }} laporan</span>@endif
                                </span>
                            @endforeach
                        </div>
                    </div>
                    @if($slipMissingMonths !== '' || $emptyMonths !== [])
                        <p class="mt-2 text-xs text-gray-600">@if($slipMissingMonths !== '')Tidak ada titik untuk {{ $slipMissingMonths }}, karena belum ada laporan propeller slip yang sah.@endif @if($emptyMonths !== [])Tidak ada titik untuk {{ implode(', ', $emptyMonths) }}, karena tidak ada laporan At Sea di bulan itu.@endif</p>
                    @endif
                </div>
                <div data-slip-view="tabel" hidden tabindex="0" role="region" aria-label="Tabel propeller slip per bulan" class="mt-3.5 overflow-x-auto">
                    <table class="w-full min-w-[600px] max-w-4xl text-left text-sm tabular-nums">
                        <thead class="border-b border-gray-300 text-xs font-semibold text-gray-600">
                            <tr>
                                <th class="p-2">Bulan</th>
                                <th class="p-2 text-right">Laporan sah</th>
                                <th class="p-2 text-right">Nilai tengah (%)</th>
                                <th class="p-2 text-right">Rata-rata (%)</th>
                                <th class="p-2 text-right">Terendah – Tertinggi (%)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($slipPoints as $point)
                                <tr class="border-b border-gray-100">
                                    <td class="p-2">{{ $monthName($point['month']) }}</td>
                                    <td class="p-2 text-right">{{ $point['reports'] }}</td>
                                    <td class="p-2 text-right">{!! $point['value'] === null ? '<span class="text-xs text-gray-500">kurang data</span>' : e($fmt($point['value'], 1)).'%' !!}</td>
                                    <td class="p-2 text-right">{{ $point['mean'] === null ? '—' : $fmt($point['mean'], 1).'%' }}</td>
                                    <td class="p-2 text-right">{{ $point['min'] === null ? '—' : $fmt($point['min'], 1).'% – '.$fmt($point['max'], 1).'%' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @php
            $simService = app(\App\Services\SpeedFuelSimulation::class);
            $typed = $simulation && $simulation['status'] === 'ok' ? $simulation['speed'] : null;
            $simOn = $typed !== null;
            $speedValue = static fn (float $speed) => rtrim(rtrim(sprintf('%.2F', $speed), '0'), '.');
            $routeName = static fn (array $route) => ($route['origin'] ?: 'asal tidak tertulis').' → '.($route['destination'] ?: 'tujuan tidak tertulis');
            $routeKey = static fn (array $route) => $route['origin'].'|'.$route['destination'];
        @endphp
        <section id="simulasi" aria-labelledby="sim-title" class="rounded border border-gray-200 bg-white px-6 py-5" data-simulation-card>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h2 id="sim-title" class="text-base font-semibold text-gray-900">Simulasi kecepatan</h2>
                </div>
                @if($simNormal)
                    @php
                        $normal = $simNormal;
                        $current = $simService->at($normal, $simOn ? $typed : $normal['speed']);
                        $ratio = $simOn ? '('.$fmt($typed).' ÷ '.$fmt($normal['speed']).')³' : '(kecepatan ÷ '.$fmt($normal['speed']).')³';
                    @endphp
                    <details class="relative" data-calc="simulation">
                        <summary class="{{ $popoverSummary }}">Cara hitung</summary>
                        <ul class="{{ $popoverPanel }} list-disc space-y-1.5 pl-8">
                            <li>Titik awal simulasi adalah kecepatan normal {{ $fmt($normal['speed']) }} knot. Angka ini diambil dari {{ $normal['reports'] }} laporan berlayar 20–25 jam yang sah pada tanggal yang dipilih. Hari yang kebetulan cepat tidak dijadikan patokan, karena banyak kapal berlayar dengan setelan mesin tetap dan kecepatannya naik karena arus.</li>
                            <li>MFO mesin utama: {{ $fmt($normal['me_mfo'], 1) }} L/jam pada {{ $fmt($normal['speed']) }} knot × {{ $ratio }}@if($simOn) = {{ $fmt($normal['me_mfo'] * $current['factor'], 1) }} L/jam @endif. MFO mesin bantu dan boiler tetap {{ $fmt($normal['other_mfo'], 1) }} L/jam.</li>
                            <li>HSD mesin bantu, boiler, dan genset menyala terus, jadi tetap {{ $fmt($normal['other_hsd'], 1) }} L/jam.@if($normal['me_hsd'] > 0) HSD mesin utama {{ $fmt($normal['me_hsd'], 1) }} L/jam ikut dikali {{ $ratio }}@if($simOn) = {{ $fmt($normal['me_hsd'] * $current['factor'], 1) }} L/jam @endif.@endif</li>
                            @if($simRoute)
                                <li>Untuk satu pelayaran {{ $routeName($simRoute) }} pada kecepatan normal, lamanya {{ $simRoute['hours_median'] !== null ? 'diambil dari nilai tengah pelayaran lengkap rute ini ('.$fmt($simRoute['hours_median']).' jam)' : 'dihitung dari '.$fmt($simRoute['distance_median'], 0).' NM ÷ '.$fmt($normal['speed']).' knot' }}. MFO dan HSD-nya juga nilai tengah pelayaran lengkap rute ini ({{ $fmt($simRoute['fuel_mfo_median'], 0) }} L dan {{ $fmt($simRoute['fuel_hsd_median'], 0) }} L, sama dengan tabel rute), karena pelayaran yang tercatat juga berisi hari berangkat dan tiba. Untuk kecepatan lain, lamanya dikali {{ $fmt($normal['speed']) }} ÷ kecepatan, lalu BBM-nya ditambah selisih BBM per jam dikali lama pelayaran. Makin lambat, MFO turun, tetapi HSD naik karena perjalanan lebih lama.</li>
                                <li>Titik abu-abu di grafik adalah pelayaran lengkap rute ini yang BBM-nya sah. Jam dan BBM-nya disesuaikan ke jarak {{ $fmt($simRoute['distance_median'], 0) }} NM supaya bisa dibandingkan. Pelayaran yang jaraknya kurang dari separuh jarak itu tidak digambar.</li>
                            @endif
                            @if($ev['speed'])
                                @php $exponent = $ev['speed']['exponent']; @endphp
                                <li data-speed-data>Di laporan kapal ini, BBM M/E per jam {{ $exponent >= 2 ? 'ikut kecepatan yang ditulis, mendekati rumus' : ($exponent >= 0.5 ? 'hanya sebagian ikut kecepatan yang ditulis' : 'hampir tidak ikut kecepatan yang ditulis') }} (eksponen {{ $fmt($exponent, 2) }} dari {{ $ev['speed']['days'] }} laporan berlayar 20–25 jam, sedangkan rumus simulasi memakai 3).@if($exponent < 2) Artinya, efek mengubah kecepatan belum bisa dibuktikan dari data ini. Speed di laporan naik-turun karena arus dan cuaca, sementara setelan mesinnya tetap.@endif</li>
                            @endif
                            <li>Uji pada data Okt 2025–Okt 2026: kalau titik normal diambil dari bulan lain, perkiraan pada 1 knot di atas normal bergeser sekitar 11% (1 dari 10 kapal sampai 37%). Speed di laporan ikut naik-turun karena arus dan musim, walaupun BBM per jamnya hampir sama. Jadi anggap hasilnya sebagai kisaran.</li>
                        </ul>
                    </details>
                @endif
            </div>
            @if(! $simNormal)
                <p class="mt-2 text-sm text-gray-700" data-simulation="none">Simulasi belum bisa dihitung. {{ $simulation ? 'Baru ada '.$simulation['steady_reports'].' laporan berlayar 20–25 jam yang sah, sedangkan simulasi butuh '.\App\Services\SpeedFuelSimulation::MIN_REPORTS : 'Simulasi butuh sedikitnya '.\App\Services\SpeedFuelSimulation::MIN_REPORTS.' laporan berlayar 20–25 jam yang sah' }}. Perlebar rentang tanggal untuk menambah data.</p>
            @elseif(! $simRoute)
                <p class="mt-2 text-sm text-gray-700" data-simulation="no-route">Lama dan BBM per pelayaran belum bisa dihitung. Belum ada pelayaran lengkap yang jarak dan BBM-nya sah. Perlebar rentang tanggal untuk menambah data.</p>
            @else
                @php
                    // Kecepatan pilihan: normal apa adanya, lainnya dibulatkan ke 0,1 knot supaya kecepatan yang tertulis sama dengan yang dihitung.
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
                    // Jenis BBM yang hampir tidak dipakai pada pelayaran rute ini (kurang dari 1 L) tidak ditampilkan.
                    $fuels = array_filter(['mfo' => 'MFO', 'hsd' => 'HSD'], fn ($fuel) => $base[$fuel] >= 1, ARRAY_FILTER_USE_KEY);
                    $tiles = ['hours' => ['label' => 'Lama pelayaran', 'unit' => 'jam', 'decimals' => 1]]
                        + array_map(fn ($name) => ['label' => $name.' per pelayaran', 'unit' => 'L', 'decimals' => 0], $fuels);
                    // Grafik: BBM mesin utama per pelayaran terhadap lama pelayaran. Garis = perkiraan tiap 0,5 knot dalam ±3 knot dari normal;
                    // titik abu-abu = pelayaran lengkap ber-BBM sah, dihitung untuk jarak rute; yang jaraknya di bawah separuh jarak rute tidak dipakai.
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
                <div class="mt-4 space-y-2">
                    <div class="flex items-start gap-2" role="group" aria-label="Pilih rute">
                        <span class="w-32 shrink-0 text-xs font-semibold leading-10 text-gray-600">Rute</span>
                        <div class="flex flex-wrap items-center gap-2">
                            @foreach(array_slice($simRoutes, 0, 4) as $route)
                                <a href="{{ $simLink(array_filter(['sim_route' => $routeKey($route), 'sim_speed' => $simOn ? $speedValue($typed) : null])) }}" data-sim-route-chip="{{ $routeKey($route) }}" aria-current="{{ $routeKey($route) === $selectedKey ? 'true' : 'false' }}"
                                   class="inline-flex min-h-[40px] items-center rounded-full border px-3.5 text-sm font-semibold {{ $routeKey($route) === $selectedKey ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-gray-500' }}">{{ $routeName($route) }}</a>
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
                                    <select id="sim-route" name="sim_route" required class="h-10 max-w-[26rem] rounded border border-gray-300 bg-white px-2 text-sm text-gray-800">
                                        <option value="" disabled @selected(! in_array($selectedKey, array_map($routeKey, array_slice($simRoutes, 4)), true))>Rute lain…</option>
                                        @foreach(array_slice($simRoutes, 4) as $route)
                                            <option value="{{ $routeKey($route) }}" data-sim-route-option="{{ $routeKey($route) }}" @selected($routeKey($route) === $selectedKey)>{{ $routeName($route) }} · {{ $route['passages'] }} pelayaran</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="h-10 rounded border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-800 hover:bg-gray-50">Pilih rute lain</button>
                                </form>
                            @endif
                        </div>
                    </div>
                    <p class="pl-[8.5rem] text-sm text-gray-600" data-sim-route-info>Jarak {{ $fmt($distance, 0) }} NM per pelayaran · kecepatan normal {{ $fmt($normal['speed']) }} knot</p>
                    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Pilih kecepatan dalam knot">
                        <span class="w-32 shrink-0 text-xs font-semibold text-gray-600">Kecepatan (knot)</span>
                        @foreach($presets as $speed)
                            <a href="{{ $simLink(['sim_route' => $selectedKey, 'sim_speed' => $speedValue($speed)]) }}" data-speed-preset="{{ $speedValue($speed) }}" aria-current="{{ $isCurrent($speed) ? 'true' : 'false' }}"
                               class="inline-flex min-h-[40px] min-w-[4.75rem] items-center justify-center rounded border px-3 text-sm font-semibold tabular-nums {{ $isCurrent($speed) ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 bg-white text-gray-800 hover:border-gray-500' }}">{{ $fmt($speed) }}{{ $isNormal($speed) ? ' normal' : '' }}</a>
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
                                   class="h-10 w-20 rounded border border-gray-300 px-2 text-sm">
                            <button type="submit" class="h-10 rounded border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-800 hover:bg-gray-50">Hitung</button>
                        </form>
                    </div>
                    @if($simOn && $simulation['far'])<p class="pl-[8.5rem] text-sm font-semibold text-amber-800" data-sim-far>Perkiraan ini kurang akurat, karena kecepatannya jauh dari kecepatan normal kapal ({{ $fmt($normal['speed']) }} knot).</p>@endif
                </div>
                <div class="mt-5 grid grid-cols-[repeat(auto-fit,minmax(min(420px,100%),1fr))] gap-x-9 gap-y-6">
                    <div class="min-w-0 space-y-4">
                        <dl class="grid grid-cols-[repeat(auto-fit,minmax(min(130px,100%),1fr))] gap-2.5">
                            @foreach($tiles as $key => $tile)
                                @php $change = $now[$key] - $base[$key]; @endphp
                                <div class="flex flex-col gap-0.5 rounded border border-gray-200 px-3.5 py-3">
                                    <dt class="text-xs text-gray-600">{{ $tile['label'] }}</dt>
                                    <dd class="flex items-baseline gap-1"><span class="text-[22px] font-semibold leading-7 text-gray-900" data-sim-result="{{ $key }}">{{ $fmt($now[$key], $tile['decimals']) }}</span><span class="text-xs text-gray-600">{{ $tile['unit'] }}</span></dd>
                                    <dd class="text-xs font-semibold {{ $atNormal || abs($change) < 0.005 * $base[$key] ? 'text-gray-600' : ($change > 0 ? 'text-red-700' : 'text-emerald-700') }}">
                                        @if($atNormal)kecepatan normal @elseif($key === 'hours'){{ $fmt(abs($change)) }} jam {{ $change < 0 ? 'lebih cepat' : 'lebih lama' }} @else{{ $signed($change, 0) }} L @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                        @if(count($fuels) < 2)
                            <p class="text-xs text-gray-600">{{ implode(' dan ', array_diff(['MFO', 'HSD'], $fuels)) }} tidak ditampilkan, karena pemakaiannya di rute ini kurang dari 1 L per pelayaran.</p>
                        @endif
                        <table class="w-full text-left text-sm tabular-nums">
                            <caption class="pb-1.5 text-left text-xs text-gray-600">Satu pelayaran {{ $routeName($simRoute) }} ({{ $fmt($distance, 0) }} NM). Angka kecil = selisih dari kecepatan normal.</caption>
                            <thead class="border-b border-gray-300 text-xs font-semibold text-gray-600"><tr><th class="px-2.5 py-2">Kecepatan</th><th class="px-2.5 py-2 text-right">Lama (jam)</th>@foreach($fuels as $fuelName)<th class="px-2.5 py-2 text-right">{{ $fuelName }} (L)</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach($presets as $speed)
                                    @php $point = $trip($speed); @endphp
                                    <tr class="border-b border-gray-100 {{ $isCurrent($speed) ? 'bg-blue-50 font-semibold' : '' }}">
                                        <td class="px-2.5 py-2">{{ $fmt($speed) }} knot{{ $isNormal($speed) ? ' · normal' : '' }}</td>
                                        <td class="px-2.5 py-2 text-right">{{ $fmt($point['hours']) }}@unless($isNormal($speed)) <span class="text-xs font-normal text-gray-600">{{ $signed($point['hours'] - $base['hours'], 1) }}</span>@endunless</td>
                                        @foreach($fuels as $fuel => $fuelName)
                                            <td class="px-2.5 py-2 text-right">{{ $fmt($point[$fuel], 0) }}@unless($isNormal($speed)) <span class="text-xs font-normal text-gray-600">{{ $signed($point[$fuel] - $base[$fuel], 0) }}</span>@endunless</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <figure class="min-w-0 space-y-2.5" data-trip-chart>
                        <figcaption class="space-y-1">
                            <span class="block text-sm font-semibold text-gray-900">{{ $fuels[$chartFuel] }} per pelayaran dan lama pelayaran</span>
                        </figcaption>
                        <ul aria-label="Keterangan grafik" class="flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-700">
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-0.5 w-4 rounded" style="background: {{ $colors[$chartFuel] }}"></span>Perkiraan. Titik = kecepatan di tabel</li>
                            <li class="inline-flex items-center gap-1.5"><span aria-hidden="true" class="h-2 w-2 rounded-full bg-gray-400"></span>Pelayaran tercatat di rute ini ({{ $drawn->count() }}), dihitung untuk jarak {{ $fmt($distance, 0) }} NM</li>
                        </ul>
                        <p aria-hidden="true" data-axis="trip-y" class="text-xs text-gray-600">{{ $fuels[$chartFuel] }} per pelayaran (L)</p>
                        <div class="relative h-[290px]">
                            <div class="absolute bottom-12 left-16 right-5 top-5">
                                @foreach($yScale['ticks'] as $tick)
                                    <span aria-hidden="true" class="absolute inset-x-0 h-px bg-gray-100" style="top: {{ $sy($tick) }}%"></span>
                                    <span aria-hidden="true" class="absolute right-[calc(100%+8px)] -translate-y-1/2 whitespace-nowrap text-xs tabular-nums text-gray-600" style="top: {{ $sy($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                @endforeach
                                @foreach($drawn as $passage)
                                    <span data-passage-dot="{{ $passage['start'] }}" title="Berangkat {{ $day($passage['start']) }} · {{ $fmt($passage['knots']) }} knot: {{ $fmt($passage['hours']) }} jam, {{ $fmt($passage['fuel'], 0) }} L {{ $fuels[$chartFuel] }}"
                                          class="absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-gray-400/75" style="left: {{ $sx($passage['hours']) }}%; top: {{ $sy($passage['fuel']) }}%"></span>
                                @endforeach
                                <svg aria-hidden="true" viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible">
                                    <path d="{{ \App\Services\ChartScale::path(array_map(fn ($point) => [$sx($point['hours']), $sy($point[$chartFuel])], $curveTrips)) }}" fill="none" stroke="{{ $colors[$chartFuel] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                </svg>
                                @foreach($presets as $speed)
                                    @php $point = $trip($speed); @endphp
                                    @continue($point['hours'] < $xLo || $point['hours'] > $xHi)
                                    <span data-trip-speed="{{ $speedValue($speed) }}" title="{{ $fmt($speed) }} knot: {{ $fmt($point['hours']) }} jam, {{ $fmt($point[$chartFuel], 0) }} L {{ $fuels[$chartFuel] }}"
                                          class="absolute h-[11px] w-[11px] -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 {{ $isCurrent($speed) ? 'ring-gray-900' : 'ring-white' }}" style="left: {{ $sx($point['hours']) }}%; top: {{ $sy($point[$chartFuel]) }}%; background: {{ $colors[$chartFuel] }}"></span>
                                    <span aria-hidden="true" class="absolute -translate-x-1/2 -translate-y-[calc(100%+9px)] whitespace-nowrap rounded bg-white/90 px-1 text-[11px] font-semibold tabular-nums text-gray-900" style="left: {{ $sx($point['hours']) }}%; top: {{ $sy($point[$chartFuel]) }}%">{{ $fmt($speed) }}{{ $isNormal($speed) ? ' normal' : '' }}</span>
                                @endforeach
                                @foreach($xScale['ticks'] as $tick)
                                    <span aria-hidden="true" class="absolute top-[calc(100%+6px)] -translate-x-1/2 text-xs tabular-nums text-gray-600" style="left: {{ $sx($tick) }}%">{{ $fmt($tick, 0) }}</span>
                                @endforeach
                                <span aria-hidden="true" data-axis="trip-x" class="absolute left-1/2 top-[calc(100%+26px)] -translate-x-1/2 whitespace-nowrap text-xs text-gray-600">Lama pelayaran (jam)</span>
                            </div>
                        </div>
                        <p class="text-xs text-gray-600">Makin ke kiri, makin cepat pelayarannya.@if($passages->count() > $drawn->count()) {{ $passages->count() - $drawn->count() }} pelayaran tidak digambar, karena kecepatannya berbeda lebih dari 3 knot dari kecepatan normal.@endif</p>
                    </figure>
                </div>
            @endif
        </section>

        <section id="rute" class="rounded border border-gray-200 bg-white" aria-labelledby="routes-title">
            @php
                $routeTest = $ev['routes'] === null ? 'kurang' : ($ev['routes']['p'] < 0.05 ? 'nyata' : 'belum-terbukti');
            @endphp
            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2 px-6 pt-4">
                <div class="flex flex-wrap items-baseline gap-2.5">
                    <h2 id="routes-title" class="text-base font-semibold text-gray-900">Rute yang dilayari</h2>
                    <span class="text-sm text-gray-600">{{ $fmt($h['routes'], 0) }} rute · {{ $fmt($h['passages'], 0) }} pelayaran · tekan rute untuk melihat rinciannya</span>
                </div>
                <details class="relative" data-calc="routes">
                    <summary class="{{ $popoverSummary }}">Cara hitung</summary>
                    <ul class="{{ $popoverPanel }} list-disc space-y-1.5 pl-8">
                        <li><strong>Satu pelayaran, nilai tengah.</strong> Angkanya diambil dari pelayaran lengkap, yaitu yang tidak terpotong tanggal kosong atau batas tanggal pilihan. BBM hanya diambil dari pelayaran yang semua BBM-nya sah. Kecepatan diambil dari semua pelayaran, dan angka kecil di bawahnya adalah pelayaran paling lambat sampai paling cepat. BBM dihitung dari laporan At Sea pertama sampai terakhir, jadi perjalanan sesudah laporan At Sea terakhir sampai kapal tiba belum masuk.</li>
                        <li data-route-test="{{ $routeTest }}">@if($routeTest === 'kurang')
                                Rute belum bisa dibandingkan. Perlu sedikitnya 2 rute yang masing-masing punya 2 pelayaran ≥ 6 jam dengan BBM dan jarak yang sah.
                            @else
                                <strong>Beda antar-rute.</strong> Grafik membandingkan BBM M/E per NM tiap rute (angka tabel) dengan rata-rata kapal. Titik ke kanan berarti lebih boros, ke kiri lebih hemat. Rute disebut hampir sama kalau angka tertinggi dan terendah berselisih kurang dari 5%. Untuk menguji bedanya, label rute diacak antarpelayaran {{ \App\Services\VesselEvidence::PERMUTATIONS }} kali, memakai BBM M/E dibagi jarak dari laporan yang BBM dan jaraknya sah. Selisih tertinggi dan terendah {{ $fmt($ev['routes']['spread_pct'], 0) }}% {{ $routeTest === 'nyata' ? 'lebih besar dari' : 'masih sebesar' }} naik-turun antar-pelayaran di rute yang sama (p {{ $pValue($ev['routes']['p']) }}, dan angka di bawah 0,05 dianggap terbukti).
                            @endif</li>
                    </ul>
                </details>
            </div>
            @if($ev['routes'] && $h['rates']['per_nm']['me'])
                @php
                    $vesselRate = $h['rates']['per_nm']['me'];
                    $tested = collect($ev['routes']['routes'])->keyBy('route');
                    // 6 rute teratas tabel (tersering) yang ikut diuji; angkanya sama dengan tabel, dibanding rata-rata kapal.
                    $picked = collect($vessel['routes'])->filter(fn ($route) => $tested->has($routeName($route)))->take(6);
                    // Rute yang lebih sering tetapi tidak ikut diuji (biasanya pelayaran pendek) disebut namanya di bawah grafik.
                    $skipped = collect($vessel['routes'])->take($picked->keys()->last() + 1)->map($routeName)->reject(fn ($name) => $tested->has($name));
                    $chartRoutes = $picked->map(fn ($route) => ['name' => $routeName($route), 'passages' => $route['passages'], 'rate' => $route['rates']['per_nm']['me'],
                            'split' => $meSplit($route['rates']['per_nm'], $hsdVessel), 'each' => $tested[$routeName($route)]['rates'],
                            'diff' => 100 * ($route['rates']['per_nm']['me'] / $vesselRate - 1)])
                        ->sortByDesc('rate')->values();
                    [$top, $bottom] = [$chartRoutes->first(), $chartRoutes->last()];
                    // Skala simetris sedikitnya ±10% supaya selisih kecil tetap tampak kecil; × 1,4 menyisakan tempat label persen di ujung.
                    $diffSpan = max(10, 1.4 * $chartRoutes->max(fn ($route) => abs($route['diff'])));
                    $diffScale = \App\Services\ChartScale::ticks(-$diffSpan, $diffSpan);
                    $diffX = fn (float $diff) => round(\App\Services\ChartScale::share($diff, $diffScale['lo'], $diffScale['hi']), 2);
                    $chartCols = 'grid grid-cols-[12rem_minmax(0,1fr)_9rem] gap-x-5';
                @endphp
                <figure class="mx-6 mt-3.5">
                    <figcaption class="space-y-1">
                        <span class="block text-sm font-semibold text-gray-900">BBM M/E per NM per rute, dibanding rata-rata kapal · {{ $chartRoutes->count() }} rute{{ $tested->count() > $chartRoutes->count() ? ' tersering' : '' }}</span>
                        <span class="block text-sm text-gray-700" data-route-caption>@if($routeTest === 'nyata')
                                <strong>{{ $top['name'] }}</strong> paling boros ({{ $fmt($top['rate']) }} L/NM) dan <strong>{{ $bottom['name'] }}</strong> paling hemat ({{ $fmt($bottom['rate']) }} L/NM).
                            @elseif($top['rate'] / $bottom['rate'] - 1 < 0.05)
                                {{ [2 => 'Kedua', 3 => 'Ketiga', 4 => 'Keempat', 5 => 'Kelima', 6 => 'Keenam'][$chartRoutes->count()] }} rute hampir sama, {{ $fmt($bottom['rate']) === $fmt($top['rate']) ? 'sekitar '.$fmt($top['rate']) : $fmt($bottom['rate']).'–'.$fmt($top['rate']) }} L/NM.
                            @else
                                <strong>{{ $top['name'] }}</strong> paling boros ({{ $fmt($top['rate']) }} L/NM) dan <strong>{{ $bottom['name'] }}</strong> paling hemat ({{ $fmt($bottom['rate']) }} L/NM). Selisih ini masih sebesar naik-turun antarpelayaran di rute yang sama.
                            @endif</span>
                    </figcaption>
                    <div class="mt-2 overflow-x-auto" tabindex="0" role="region" aria-label="Grafik BBM M/E per NM tiap rute dibanding rata-rata kapal {{ $fmt($vesselRate) }} L/NM; geser ke samping bila terpotong"><div class="min-w-[640px]">
                        <div class="{{ $chartCols }} h-7 text-xs text-gray-600" aria-hidden="true">
                            <span data-axis="route-y" class="self-end pb-1.5 text-right">Rute</span>
                            <span class="relative block">
                                <span class="absolute bottom-1.5 left-0">← lebih hemat</span>
                                <span class="absolute bottom-1.5 right-0">lebih boros →</span>
                                <span class="absolute bottom-0 left-1/2 h-1.5 w-0.5 -translate-x-1/2 bg-gray-700"></span>
                                <span class="absolute bottom-1.5 left-1/2 -translate-x-1/2 whitespace-nowrap bg-white px-2 font-semibold text-gray-900">Rata-rata kapal {{ $fmt($vesselRate) }} L/NM</span>
                            </span>
                            <span></span>
                        </div>
                        @foreach($chartRoutes as $route)
                            @php
                                $x = $diffX($route['diff']);
                                $left = $route['diff'] <= -0.05;
                                $said = abs($route['diff']) < 0.05 ? 'sama dengan rata-rata kapal' : $fmt(abs($route['diff'])).'% lebih '.($route['diff'] > 0 ? 'boros' : 'hemat').' dari rata-rata kapal';
                            @endphp
                            <div class="{{ $chartCols }} h-[46px] items-center" data-route-row="{{ $route['name'] }}"
                                 title="{{ $route['name'] }}: {{ $fmt($route['rate']) }} L/NM = {{ $route['split'] }}, {{ $said }} · {{ $route['passages'] }} pelayaran, satu pelayaran terendah {{ $fmt(min($route['each'])) }}, tertinggi {{ $fmt(max($route['each'])) }} L/NM">
                                <span class="min-w-0 text-right leading-tight"><span class="block truncate text-sm text-gray-800">{{ $route['name'] }}</span><span class="block text-xs text-gray-500">{{ $route['passages'] }} pelayaran</span></span>
                                <span class="relative block h-full" aria-hidden="true">
                                    @foreach($diffScale['ticks'] as $tick)<span class="absolute inset-y-0 {{ $tick == 0 ? 'w-0.5 -translate-x-1/2 bg-gray-700' : 'w-px bg-gray-100' }}" style="left: {{ $diffX($tick) }}%"></span>@endforeach
                                    <span class="absolute top-1/2 h-0.5 -translate-y-1/2 bg-gray-500" style="left: {{ min($x, 50) }}%; width: {{ abs($x - 50) }}%"></span>
                                    <span class="absolute top-1/2 h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-gray-900 ring-[3px] ring-white" style="left: {{ $x }}%"></span>
                                    <span class="absolute top-1/2 -translate-y-1/2 {{ $left ? '-translate-x-full' : '' }} whitespace-nowrap text-[13px] font-semibold tabular-nums text-gray-900" style="left: calc({{ $x }}% {{ $left ? '-' : '+' }} 14px)">{{ abs($route['diff']) < 0.05 ? 'sama' : ($route['diff'] > 0 ? '+' : '−').$fmt(abs($route['diff'])).'%' }}</span>
                                </span>
                                <span class="whitespace-nowrap leading-tight"><span class="block text-sm text-gray-900"><strong class="font-semibold tabular-nums">{{ $fmt($route['rate']) }}</strong> L/NM</span><span class="block text-xs text-gray-600" data-route-split>{{ $route['split'] }}</span><span class="sr-only">{{ $said }}</span></span>
                            </div>
                        @endforeach
                        <div class="{{ $chartCols }} h-[26px]" aria-hidden="true">
                            <span></span>
                            <span class="relative block">@foreach($diffScale['ticks'] as $tick)<span class="absolute top-1.5 -translate-x-1/2 whitespace-nowrap text-xs tabular-nums text-gray-600" style="left: {{ $diffX($tick) }}%">{{ $tick == 0 ? '0' : ($tick > 0 ? '+' : '−').$fmt(abs($tick), 0).'%' }}</span>@endforeach</span>
                            <span></span>
                        </div>
                        <div class="{{ $chartCols }} h-5" aria-hidden="true">
                            <span></span>
                            <span data-axis="route-x" class="text-center text-xs text-gray-600">Selisih BBM M/E per NM dari rata-rata kapal (%)</span>
                            <span></span>
                        </div>
                    </div></div>
                    @if($skipped->isNotEmpty())<p class="mt-1 text-xs text-gray-600" data-route-skipped>{{ $skipped->implode(', ') }} tidak digambar karena belum punya 2 pelayaran ≥ 6 jam dengan BBM dan jarak yang sah.</p>@endif
                </figure>
            @endif
            @if($vessel['routes'] === [])
                <p class="px-6 pb-5 pt-4 text-sm text-gray-600">Belum ada pelayaran dari laporan At Sea pada tanggal yang dipilih.{{ $h['short_trips'] ? ' Ada '.$h['short_trips'].' perjalanan pendek tanpa laporan At Sea di bagian "Data pendukung" di bawah.' : '' }}</p>
            @else
                @php
                    // Kolom rute sedikitnya 13rem supaya nama seperti "MAKASSAR → MANOKWARI" tidak terlipat.
                    $columns = 'grid items-center gap-x-2.5 grid-cols-[minmax(13rem,2.3fr)_repeat(3,minmax(4.75rem,1fr))_repeat(5,minmax(3.75rem,0.85fr))]';
                    $dot = fn (string $fuel) => '<span aria-hidden="true" class="mr-1 inline-block h-2 w-2 rounded-full align-middle" style="background: '.$colors[$fuel].'"></span>';
                    $shownRoutes = 10;
                @endphp
                <div class="mt-4 overflow-x-auto px-6 pb-3"><div class="min-w-[840px]">
                    <div class="{{ $columns }} pt-1 text-xs font-semibold text-gray-600">
                        <span></span>
                        <span class="col-span-3 border-b border-gray-300 pb-1.5 text-center">Laju BBM (L)</span>
                        <span class="col-span-5 border-b border-gray-300 pb-1.5 text-center">Satu pelayaran · nilai tengah</span>
                    </div>
                    <div class="{{ $columns }} border-b border-gray-300 px-2 py-2 text-xs font-semibold leading-4 text-gray-600">
                        <span>Rute</span>
                        <span class="text-right">{!! $dot($meType) !!}M/E per NM</span>
                        <span class="text-right">{!! $dot('mfo') !!}MFO per 24 jam layar</span>
                        <span class="text-right">{!! $dot('hsd') !!}HSD per hari @if($hsdSources !== null)<span class="block font-normal" data-route-hsd-all title="Pilihan sumber HSD hanya berlaku untuk kartu dan grafik HSD per hari.">semua sumber</span>@endif</span>
                        <span class="text-right">Hari</span>
                        <span class="text-right">Jarak (NM)</span>
                        <span class="text-right">Kecepatan (knot)</span>
                        <span class="text-right">{!! $dot('mfo') !!}MFO (L)</span>
                        <span class="text-right">{!! $dot('hsd') !!}HSD (L)</span>
                    </div>
                    @foreach($vessel['routes'] as $routeIndex => $route)
                        @php $eligible = collect($route['items'])->where('median_eligible', true); @endphp
                        <details class="border-b border-gray-100" data-route="{{ $route['origin'] }}|{{ $route['destination'] }}" @if($routeIndex >= $shownRoutes) data-extra-route @endif>
                            <summary class="{{ $columns }} cursor-pointer list-none px-2 py-2.5 text-sm tabular-nums hover:bg-gray-50 [&::-webkit-details-marker]:hidden">
                                <span class="flex min-w-0 items-start gap-1.5">
                                    <svg aria-hidden="true" viewBox="0 0 24 24" class="route-chevron mt-0.5 h-4 w-4 shrink-0 text-gray-500 transition-transform" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
                                    <span class="min-w-0"><span class="block font-semibold text-gray-900">{{ $routeName($route) }}</span>
                                        <span class="block text-xs text-gray-600">{{ $fmt($route['passages'], 0) }} pelayaran{{ $route['complete_passages'] < $route['passages'] ? ' · '.$route['complete_passages'].' lengkap' : '' }} · {{ $fmt($route['sea_days'], 0) }} hari di laut</span></span>
                                </span>
                                <span class="text-right">{{ $meNm($route['rates']) }}@if($meSplit($route['rates']['per_nm'], $hsdVessel) !== '')<span class="block whitespace-nowrap text-xs text-gray-600" data-me-split>{{ $meSplit($route['rates']['per_nm'], $hsdVessel) }}</span>@endif</span>
                                <span class="text-right">@if($hsdVessel){{ $noMfoCell }}@else{{ $rateNum($route['rates']['per_24h']['mfo'], 'mfo-24h') }}@if($engineParts($route['rates']['per_24h']['parts']) !== '')<span class="block whitespace-nowrap text-xs text-gray-600" data-mfo-split>{{ $engineParts($route['rates']['per_24h']['parts']) }}</span>@endif @endif</span>
                                <span class="text-right">{{ $rateNum($route['rates']['per_day']['hsd'], 'hsd-day') }}@if($engineParts($route['rates']['per_day']['parts']) !== '')<span class="block whitespace-nowrap text-xs text-gray-600" data-hsd-split>{{ $engineParts($route['rates']['per_day']['parts']) }}</span>@endif</span>
                                <span class="text-right">{{ $whole($route['days_median']) }}</span>
                                <span class="text-right">{{ $fmt($route['distance_median'], 0) }}</span>
                                <span class="text-right">{{ $route['speed_median'] === null ? '—' : $fmt($route['speed_median']) }}@if($route['speed_min'] !== null && $route['speed_min'] !== $route['speed_max'])<span class="block text-xs text-gray-600">{{ $fmt($route['speed_min']) }}–{{ $fmt($route['speed_max']) }}</span>@endif</span>
                                <span class="text-right" data-passage-fuel="mfo">@if($hsdVessel){{ $noMfoCell }}@else{{ $fmt($route['fuel_mfo_median'], 0) }}@endif</span>
                                <span class="text-right" data-passage-fuel="hsd">{{ $fmt($route['fuel_hsd_median'], 0) }}</span>
                            </summary>
                            <div class="bg-gray-50 p-3">
                                <details class="mb-3 rounded border border-gray-200 bg-white p-3 text-xs" data-calc="route">
                                    <summary class="cursor-pointer font-semibold text-red-700">Cara hitung rute ini</summary>
                                    <ul class="mt-2 space-y-2 leading-relaxed text-gray-700">
                                        <li><strong>Total hari di laut {{ $fmt($route['sea_days'], 0) }}</strong>. Ini jumlah hari di laut dari {{ count($route['items']) }} pelayaran di rute ini{{ count($route['items']) <= 8 ? ': '.$terms(array_column($route['items'], 'days'), 0) : '. Angkanya ada di tabel di bawah' }}.</li>
                                        <li><strong>Kecepatan</strong>. Ini nilai tengah kecepatan semua pelayaran di rute ini, termasuk yang terpotong: {{ $middle(array_column($route['items'], 'speed'), 2, 'pelayaran lain') }}.</li>
                                        <li>@if($route['complete_passages'] === 0)
                                                <strong>Hari, jarak, dan BBM per pelayaran masih kosong (—)</strong>, karena rute ini belum punya pelayaran lengkap.
                                            @elseif($route['complete_passages'] === 1)
                                                Hanya ada 1 pelayaran lengkap, jadi {{ $eligible->where('fuel_ok', true)->isEmpty() ? 'hari dan jarak' : 'hari, jarak, dan BBM' }} per pelayaran sama dengan angka pelayaran itu.
                                            @else
                                                <strong>Hari, jarak, MFO, dan HSD satu pelayaran</strong> adalah nilai tengah dari {{ $route['complete_passages'] }} pelayaran lengkap, supaya satu isian yang keliru tidak menggeser hasil:
                                                Hari: {{ $middle($eligible->pluck('days')->all(), 0) }}.
                                                Jarak (NM): {{ $middle($eligible->pluck('distance')->all(), 1) }}.
                                                MFO (L): {{ $middle($eligible->where('fuel_ok', true)->pluck('fuel_mfo')->all(), 0) }}. HSD (L): {{ $middle($eligible->where('fuel_ok', true)->pluck('fuel_hsd')->all(), 0) }}.
                                                Nilai tengah tiap kolom diambil sendiri-sendiri, jadi angka dalam satu baris bisa berasal dari pelayaran yang berbeda.
                                            @endif</li>
                                        @if($route['complete_passages'] < $route['passages'])
                                            <li><strong>Tidak dipakai untuk nilai tengah hari, jarak, dan BBM:</strong>
                                                {{ collect($route['items'])->reject(fn ($passage) => $passage['median_eligible'])->map(fn ($passage) => $day($passage['start']).' ('.($passage['incomplete'] ? ($passage['missing_days'] ? $passage['missing_days'].' hari tanpa laporan' : 'tidak lengkap') : 'mungkin 2 pelayaran: sisa jarak ke tujuan naik').')')->implode(', ') }}.
                                                Hari di lautnya tetap masuk total hari di laut, dan kecepatannya tetap dipakai.</li>
                                        @endif
                                        @if($eligible->contains('fuel_ok', false))
                                            <li><strong>Tidak dipakai untuk nilai tengah BBM:</strong> {{ $eligible->reject(fn ($passage) => $passage['fuel_ok'])->map(fn ($passage) => $day($passage['start']))->implode(', ') }}, karena ada laporan yang BBM-nya tidak sah (lihat catatan laporannya). Hari dan jaraknya tetap dipakai.</li>
                                        @endif
                                        @include('pages.partials.maritime_rate_calc', ['rates' => $route['rates'], 'meType' => $meType, 'hsdSources' => null])
                                    </ul>
                                </details>
                                <p class="mb-3 text-xs"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vesselId] + $period + ['route_key' => $route['origin'].'|'.$route['destination']]) }}">Lihat anomali rute ini</a></p>
                                <table class="w-full text-left text-sm">
                                    <thead class="border-b text-xs text-gray-600">
                                        <tr><th class="p-2">Pelayaran {!! $info('status pelayaran', '"lengkap" berarti pelayaran ini dipakai untuk semua nilai tengah. "N hari tanpa laporan" atau "tidak lengkap" berarti ada tanggal tanpa laporan, atau pelayarannya melewati batas tanggal pilihan. "mungkin 2 pelayaran" berarti sisa jarak ke tujuan naik di tengah jalan, jadi bisa jadi ada dua pelayaran dengan nama rute yang sama. Kedua jenis ini tidak ikut nilai tengah hari, jarak, dan BBM, tetapi kecepatannya tetap dipakai. "BBM salah isi" berarti ada laporan yang BBM-nya tidak sah, jadi pelayaran itu hanya tidak ikut nilai tengah BBM.') !!}</th><th class="p-2 text-right">Hari di laut</th><th class="p-2 text-right">Jam berlayar</th><th class="p-2 text-right">Jarak (NM)</th><th class="p-2 text-right">Kecepatan (knot)</th><th class="p-2 text-right">BBM (L)</th></tr>
                                    </thead>
                                    <tbody>
                                        @foreach($route['items'] as $passage)
                                            <tr class="border-b bg-white align-top tabular-nums">
                                                <td class="p-2">{{ $day($passage['start']) }}@if($passage['end'] !== $passage['start']) – {{ $day($passage['end']) }}@endif
                                                    @if($passage['median_eligible'])<span data-passage-status="lengkap" class="ml-1 rounded bg-gray-100 px-1.5 text-xs text-gray-700">lengkap</span>@endif
                                                    @if($passage['incomplete'])<span data-passage-status="terpotong" class="ml-1 rounded bg-amber-50 px-1.5 text-xs text-amber-800">{{ $passage['missing_days'] ? $passage['missing_days'].' hari tanpa laporan' : 'tidak lengkap' }}</span>@endif
                                                    @if($passage['distance_rise'])<span data-passage-status="sisa-jarak-naik" class="ml-1 rounded bg-amber-50 px-1.5 text-xs text-amber-800">mungkin 2 pelayaran</span>@endif
                                                    @unless($passage['fuel_ok'])<span data-passage-status="bbm-tidak-sah" class="ml-1 rounded bg-amber-50 px-1.5 text-xs text-amber-800">BBM salah isi, tidak dipakai</span>@endunless</td>
                                                <td class="p-2 text-right font-semibold">{{ $passage['days'] }}</td>
                                                <td class="p-2 text-right">@if($passage['hours'] === null)<span class="text-xs text-gray-500">Belum bisa dijumlahkan{{ $passage['hours_used_rows'] ? '. Yang terbaca '.$fmt($passage['hours_known']).' ('.$passage['hours_used_rows'].' dari '.$passage['days'].' laporan)' : '' }}</span>@else{{ $fmt($passage['hours']) }}@endif</td>
                                                <td class="p-2 text-right">@if($passage['distance'] === null)<span class="text-xs text-gray-500">Belum bisa dijumlahkan{{ $passage['distance_used_rows'] ? '. Yang terbaca '.$fmt($passage['distance_known'], 0).' ('.$passage['distance_used_rows'].' dari '.$passage['days'].' laporan)' : '' }}</span>@else{{ $fmt($passage['distance'], 0) }}@endif</td>
                                                <td class="p-2 text-right font-semibold">{{ $passage['speed'] === null ? '—' : $fmt($passage['speed']) }}</td>
                                                <td class="p-2 text-right">{{ $fmt($passage['fuel_noon'], 0) }}</td>
                                            </tr>
                                            <tr class="border-b bg-white"><td colspan="6" class="px-2 pb-2">
                                                <details>
                                                    <summary class="cursor-pointer text-xs font-semibold text-red-700">Cara hitung · {{ count($passage['rows']) }} laporan harian{{ $passage['noted_rows'] ? ' · '.$passage['noted_rows'].' dengan catatan' : '' }}</summary>
                                                    @include('pages.partials.maritime_passage_calc', ['passage' => $passage])
                                                    <table class="mt-3 w-full text-xs tabular-nums">
                                                        <thead class="text-gray-600"><tr><th class="p-1 text-left">Tanggal laporan</th><th class="p-1 text-right">Jam</th><th class="p-1 text-right">NM</th><th class="p-1 text-right">Speed tertulis</th><th class="p-1 text-right">Jarak ÷ jam</th><th class="p-1 text-right">BBM (L)</th><th class="p-1 text-left">Catatan</th></tr></thead>
                                                        <tbody>
                                                            @foreach($passage['rows'] as $row)
                                                                <tr class="border-t align-top">
                                                                    <td class="p-1"><a class="text-red-700 underline" href="{{ route('report.analysis.data', ['type' => 'sea', 'vessel_id' => $vesselId, 'start_date' => $row['date'], 'end_date' => $row['date'], 'assessment_start_date' => $start, 'assessment_end_date' => $end]) }}">{{ $day($row['date']) }}</a>@if($row['departure'] !== $passage['origin'] || $row['destination'] !== $passage['destination'] || strtoupper(trim((string) $row['source_departure'])) !== $row['departure'] || strtoupper(trim((string) $row['source_destination'])) !== $row['destination'])<span class="block text-gray-500">tertulis {{ $row['source_departure'] ?: '(kosong)' }} → {{ $row['source_destination'] ?: '(kosong)' }}</span>@endif</td>
                                                                    <td class="p-1 text-right">{{ $fmt($row['hours']) }}</td>
                                                                    <td class="p-1 text-right">{{ $fmt($row['nm']) }}</td>
                                                                    <td class="p-1 text-right">@if($row['counted']){{ $fmt($row['speed'], 2) }}@else<span class="text-gray-400">{{ $fmt($row['speed'], 2) }}</span>@endif</td>
                                                                    <td class="p-1 text-right">{{ $fmt($row['derived_speed'], 2) }}</td>
                                                                    <td class="p-1 text-right">{{ $fmt($row['fuel'], 0) }}</td>
                                                                    <td class="p-1 text-gray-600">{{ $row['note'] }}</td>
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
                        </details>
                    @endforeach
                </div></div>
                @if(count($vessel['routes']) > $shownRoutes)
                    <div class="flex justify-center px-6 pb-4 pt-1">
                        <button type="button" data-more-routes aria-expanded="true" data-closed-label="Tampilkan {{ count($vessel['routes']) - $shownRoutes }} rute lainnya" data-open-label="Tampilkan {{ $shownRoutes }} rute teratas saja"
                                class="min-h-[40px] rounded border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-700 hover:bg-gray-50">Tampilkan {{ $shownRoutes }} rute teratas saja</button>
                    </div>
                @endif
            @endif
        </section>

        <details class="rounded border border-gray-200 bg-white" data-support="vessel">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-6 py-4 [&::-webkit-details-marker]:hidden">
                <span class="space-y-0.5">
                    <span class="block text-[15px] font-semibold text-gray-900">Data pendukung (bukan At Sea)@if($vessel['short_trips'] !== []) <span class="font-medium text-gray-600">· {{ count($vessel['short_trips']) }} perjalanan pendek</span>@endif</span>
                    <span class="block text-sm text-gray-600">Hari di pelabuhan, laporan tiba, dan perjalanan pendek yang tidak punya laporan At Sea. Angka di bagian ini tidak ditambahkan ke angka di atas.</span>
                </span>
                <svg aria-hidden="true" viewBox="0 0 24 24" class="route-chevron h-4 w-4 shrink-0 text-gray-600 transition-transform" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
            </summary>
            <div class="px-6 pb-5">
                <ul class="space-y-2 text-sm text-gray-700">
                    <li><strong>Hari di pelabuhan {{ $fmt($h['port_days'], 0) }}</strong>. Ini jumlah tanggal yang punya laporan In Port.{{ $h['both_days'] > 0 ? ' '.$h['both_days'].' tanggal punya laporan At Sea dan In Port sekaligus, jadi terhitung di keduanya.' : '' }}</li>
                    <li><strong>Laporan tiba:</strong> {{ $fmt($h['without_arrival'], 0) }} pelayaran belum punya laporan tiba.
                        @if($h['arrivals_not_shown'] > 0) {{ $fmt($h['arrivals_not_shown'], 0) }} laporan tiba belum bisa disambungkan ke pelayaran mana pun. <a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.data', ['type' => 'voyage', 'vessel_id' => $vesselId] + $period) }}">Lihat di Data sumber</a>.@endif</li>
                </ul>
                @if($vessel['short_trips'] !== [])
                    <h3 class="mt-4 font-semibold text-gray-900">Perjalanan pendek tanpa laporan At Sea ({{ count($vessel['short_trips']) }})</h3>
                    <p class="mt-1 text-xs text-gray-600">Perjalanan ini tidak punya laporan At Sea, karena kapal sudah tiba sebelum laporan At Sea pertama dibuat (dianggap pukul 12.00). Angkanya diambil dari laporan berangkat dan tiba, dan tidak ikut jumlah pelayaran, hari di laut, atau nilai tengah.</p>
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full min-w-[640px] text-left text-sm tabular-nums">
                            <thead class="border-b border-gray-300 text-xs text-gray-600"><tr><th class="p-2">Rute</th><th class="p-2">Berangkat – tiba</th><th class="p-2 text-right">Lama (jam)</th><th class="p-2 text-right">Jarak (NM)</th><th class="p-2 text-right">BBM laporan tiba (L)</th></tr></thead>
                            <tbody>
                                @foreach($vessel['short_trips'] as $trip)
                                    <tr class="border-b border-gray-100"><td class="p-2">{{ $trip['origin'] }} → {{ $trip['destination'] }}</td>
                                        <td class="p-2">{{ $day($trip['start']) }} – <a class="text-red-700 underline" href="{{ route('report.analysis.voyage', $trip['arrival_id']) }}">{{ $day($trip['arrival_at']) }}</a></td>
                                        <td class="p-2 text-right">{{ $fmt($trip['arrival_hours']) }}</td>
                                        <td class="p-2 text-right">{{ $fmt($trip['arrival_distance'], 0) }}</td>
                                        <td class="p-2 text-right">{{ $fmt($trip['fuel_arrival'], 0) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </details>
        <script>
            // Kartu BBM memilih grafik; Grafik/Tabel; rute di luar 10 teratas dilipat.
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
                // Pilihan tampilan dan posisi gulir diingat per kapal dan tanggal (tab ini saja), supaya kembali dari halaman lain
                // tidak mulai dari awal. Hanya pilihan tampilan: angkanya tetap dari server.
                var params = new URLSearchParams(location.search);
                // Ganti sumber HSD tetap di kartu dan posisi gulir yang sama.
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
                // Disimpan saat meninggalkan halaman: lewat pagehide, atau oleh navigasi tanpa muat ulang (maritime_soft_nav) sebelum isi
                // halaman diganti. Kunci dari URL saat disimpan; satu pendengar pagehide saja walau skrip ini dijalankan ulang.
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
                    } catch (e) { /* penyimpanan browser mati: halaman tetap jalan tanpa mengingat */ }
                };
                if (!window.maritimeSaveBound) {
                    window.maritimeSaveBound = true;
                    window.addEventListener('pagehide', function () { if (window.maritimeSaveView) { window.maritimeSaveView(); } });
                }
            })();

            function openApplyBaselineModal() {
                var modal = document.getElementById('applyBaselineModal');
                if (modal) {
                    modal.classList.remove('hidden');
                }
            }
            function closeApplyBaselineModal() {
                var modal = document.getElementById('applyBaselineModal');
                if (modal) {
                    modal.classList.add('hidden');
                }
            }
            if (!window.maritimeEscapeBound) {
                window.maritimeEscapeBound = true;
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') {
                        closeApplyBaselineModal();
                    }
                });
            }
        </script>

        @can('admin-access')
            <div id="applyBaselineModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
                <div class="flex min-h-screen items-center justify-center p-4 text-center sm:p-0">
                    <div class="fixed inset-0 bg-gray-900/50 transition-opacity" onclick="closeApplyBaselineModal()"></div>

                    <div class="relative transform overflow-hidden rounded-lg bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-xl">
                        <form method="POST" action="{{ route('report.analysis.apply-baseline') }}">
                            @csrf
                            <input type="hidden" name="vessel_id" value="{{ $vesselId }}">
                            <input type="hidden" name="start_date" value="{{ $start }}">
                            <input type="hidden" name="end_date" value="{{ $end }}">

                            <div class="bg-white px-6 pt-5 pb-4">
                                <div class="flex items-start justify-between border-b border-gray-200 pb-3">
                                    <div>
                                        <h3 class="text-lg font-semibold text-gray-900" id="modal-title">
                                            Terapkan ke Baseline Management
                                        </h3>
                                        <p class="text-xs text-gray-500 mt-0.5">
                                            Kapal: <span class="font-semibold text-gray-700">{{ $vesselId }} ({{ $vessels[$vesselId]->vessel_name ?? $vesselId }})</span> · Periode {{ $start }} s/d {{ $end }}
                                        </p>
                                    </div>
                                    <button type="button" onclick="closeApplyBaselineModal()" class="text-gray-400 hover:text-gray-600 rounded-md p-1 focus:outline-none">
                                        <span class="sr-only">Tutup</span>
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                        </svg>
                                    </button>
                                </div>

                                <div class="mt-4">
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
                                                    <th class="px-4 py-2.5 text-center text-blue-700 bg-blue-50/50">Nilai Baru</th>
                                                    <th class="px-4 py-2.5 text-right text-gray-500">Satuan</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-100 bg-white">
                                                <tr>
                                                    <td class="px-4 py-2.5 font-medium text-gray-900">ME (Main Engine)</td>
                                                    <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->static_bl_me ?? '—' }}</td>
                                                    <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                    <td class="px-3 py-2.5 text-center bg-blue-50/50">
                                                        <input type="number" name="static_bl_me" value="{{ $recommendedBaseline['mePerHour'] ?? '' }}" min="0"
                                                               class="w-24 text-center font-bold text-blue-700 bg-white border border-blue-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-blue-500" required>
                                                    </td>
                                                    <td class="px-4 py-2.5 text-right text-xs text-gray-500">L/hours</td>
                                                </tr>
                                                <tr>
                                                    <td class="px-4 py-2.5 font-medium text-gray-900">AE (Auxiliary Engine)</td>
                                                    <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->static_bl_ae ?? '—' }}</td>
                                                    <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                    <td class="px-3 py-2.5 text-center bg-blue-50/50">
                                                        <input type="number" name="static_bl_ae" value="{{ $recommendedBaseline['aePerHour'] ?? '' }}" min="0"
                                                               class="w-24 text-center font-bold text-blue-700 bg-white border border-blue-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-blue-500" required>
                                                    </td>
                                                    <td class="px-4 py-2.5 text-right text-xs text-gray-500">L/hours</td>
                                                </tr>
                                                <tr>
                                                    <td class="px-4 py-2.5 font-medium text-gray-900">BL L/Nm</td>
                                                    <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->bl_l_nm ?? '—' }}</td>
                                                    <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                    <td class="px-3 py-2.5 text-center bg-blue-50/50">
                                                        <input type="number" name="bl_l_nm" value="{{ $recommendedBaseline['blNm'] ?? '' }}" min="0"
                                                               class="w-24 text-center font-bold text-blue-700 bg-white border border-blue-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-blue-500" required>
                                                    </td>
                                                    <td class="px-4 py-2.5 text-right text-xs text-gray-500">L/Nm</td>
                                                </tr>
                                                <tr>
                                                    <td class="px-4 py-2.5 font-medium text-gray-900">Speed (Kecepatan)</td>
                                                    <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->speed ?? '—' }}</td>
                                                    <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                    <td class="px-3 py-2.5 text-center bg-blue-50/50">
                                                        <input type="number" name="speed" value="{{ $recommendedBaseline['speed'] ?? '' }}" min="0"
                                                               class="w-24 text-center font-bold text-blue-700 bg-white border border-blue-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-blue-500" required>
                                                    </td>
                                                    <td class="px-4 py-2.5 text-right text-xs text-gray-500">Knot</td>
                                                </tr>
                                                <tr>
                                                    <td class="px-4 py-2.5 font-medium text-gray-900">AE 1 Reefer (Max 1 AE)</td>
                                                    <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->bl_ae_1_reffer ?? '—' }}</td>
                                                    <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                    <td class="px-3 py-2.5 text-center bg-blue-50/50">
                                                        <input type="number" name="bl_ae_1_reffer" value="{{ $recommendedBaseline['blAe1Reefer'] ?? '' }}" min="0" placeholder="—"
                                                               class="w-24 text-center font-bold text-blue-700 bg-white border border-blue-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-blue-500">
                                                    </td>
                                                    <td class="px-4 py-2.5 text-right text-xs text-gray-500">Reefer</td>
                                                </tr>
                                                <tr>
                                                    <td class="px-4 py-2.5 font-medium text-gray-900">AE 2 Reefer (Parallel)</td>
                                                    <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums">{{ $currentBaseline?->ae_parallel_2 ?? '—' }}</td>
                                                    <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                    <td class="px-3 py-2.5 text-center bg-blue-50/50">
                                                        <input type="number" name="ae_parallel_2" value="{{ $recommendedBaseline['aeParallel2'] ?? '' }}" min="0" placeholder="—"
                                                               class="w-24 text-center font-bold text-blue-700 bg-white border border-blue-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-blue-500">
                                                    </td>
                                                    <td class="px-4 py-2.5 text-right text-xs text-gray-500">Reefer</td>
                                                </tr>
                                                <tr>
                                                    <td class="px-4 py-2.5 font-medium text-gray-900">Tipe BBM ME</td>
                                                    <td class="px-4 py-2.5 text-center text-gray-500">{{ $currentBaseline?->me_fuel_type ?? '-' }}</td>
                                                    <td class="px-2 py-2.5 text-center text-gray-400">➔</td>
                                                    <td class="px-3 py-2.5 text-center bg-blue-50/50">
                                                        <select name="me_fuel_type" class="w-24 text-center font-bold text-blue-700 bg-white border border-blue-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-blue-500">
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
                                                    <td class="px-3 py-2.5 text-center bg-blue-50/50">
                                                        <select name="ae_fuel_type" class="w-24 text-center font-bold text-blue-700 bg-white border border-blue-300 rounded px-2 py-1 text-sm focus:ring-1 focus:ring-blue-500">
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
                            </div>

                            <div class="bg-gray-50 px-6 py-3 flex items-center justify-end gap-3 rounded-b-lg border-t border-gray-200">
                                <button type="button" onclick="closeApplyBaselineModal()"
                                        class="rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-medium text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none">
                                    Batal
                                </button>
                                <button type="submit"
                                        class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-blue-700 focus:outline-none">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                    </svg>
                                    Konfirmasi & Terapkan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endcan
    @endif
</div>
@include('pages.partials.maritime_page_styles')
@include('pages.partials.maritime_soft_nav')
@endsection
