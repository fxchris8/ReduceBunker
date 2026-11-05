@extends('layouts.app')

@section('title', 'Pemeriksaan Data Laporan Maritim')

@section('content')
@php
    $fmt = static fn ($value, $decimals = 1) => $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
    $int = static fn ($value) => number_format((float) $value, 0, ',', '.');
    $popoverSummary = 'flex min-h-[32px] cursor-pointer list-none items-center gap-1.5 text-sm font-semibold text-red-700 hover:text-red-800 [&::-webkit-details-marker]:hidden';
    $popoverPanel = 'absolute right-0 z-30 mt-1 max-h-[75vh] w-[min(40rem,90vw)] overflow-auto rounded border border-gray-200 bg-white p-4 text-sm font-normal leading-relaxed text-gray-700 shadow-lg';
    // Judul bagian yang bisa dilipat: panah, judul, lalu ringkasan satu baris. Dipakai juga oleh panel angka tetap dan data yang kurang.
    $sectionSummary = 'flex cursor-pointer list-none flex-wrap items-baseline gap-x-3 gap-y-1 px-6 py-4 [&::-webkit-details-marker]:hidden';
    $chevron = '<svg aria-hidden="true" viewBox="0 0 12 12" class="route-chevron h-3 w-3 shrink-0 self-center text-gray-500 transition-transform" fill="currentColor"><path d="M4 2.5 8 6l-4 3.5z"/></svg>';
    // Ringkasan "Data yang kurang" dipakai di bilah bagian dan di judul panelnya.
    $coverageUnsynced = array_sum(array_column($coverage['unsynced'], 'days'));
    $coverageGaps = count(array_filter($coverage['vessels'], fn ($vessel) => $vessel['missing'] > 0));
    $sections = array_filter([
        'uncounted-title' => ['Resume anomali', $int($assessment['summary']['rows_with_finding'])],
        'daftar-temuan' => ['Daftar temuan', $int($findings->total())],
        'angka-kru' => ['Angka BBM tetap', count($crew['vessels']) && $resumeFilters['vessel_id'] === null ? count($crew['vessels']) : null],
        'data-coverage' => ['Data yang kurang', $coverageGaps ?: null],
        'other-documents' => ['Data pendukung', null],
        'sync-tools' => auth()->user()?->can('admin-access') ? ['Perbarui data', null] : null,
    ]);
@endphp
<div id="maritime-analysis" class="mx-auto max-w-7xl space-y-5 text-gray-800">
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-300 pb-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Pemeriksaan Data Laporan Maritim</h1>
            <p class="mt-1 text-sm text-gray-600">Laporan mana yang dipakai dalam perhitungan, mana yang perlu dicek, dan tanggal mana yang belum punya laporan.</p>
            @if($syncRun && $syncRun->active_key)<p class="mt-2 text-sm font-semibold text-red-700">Pengambilan data sedang berjalan. <a href="#sync-tools" class="underline">Lihat progres</a></p>@endif
        </div>
        <details class="relative" id="cara-membaca">
            <summary class="{{ $popoverSummary }}">
                <svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4h6a4 4 0 0 1 4 4v12a3 3 0 0 0-3-3H2z"/><path d="M22 4h-6a4 4 0 0 0-4 4v12a3 3 0 0 1 3-3h7z"/></svg>
                Cara membaca
            </summary>
            <div class="{{ $popoverPanel }}">
                <p class="font-semibold text-gray-900">Semua pemeriksaan di bagian atas memakai laporan At Sea, sama dengan halaman Kapal.</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    <li>Resume anomali mengelompokkan catatan menurut akibatnya pada hitungan. Tekan nama jenis atau kode kapal untuk menyaring daftar temuan.</li>
                    <li>Daftar temuan bisa dicari dan diurutkan. Tekan Rincian untuk melihat laporan terkait, lalu tekan tanggalnya untuk membuka laporan itu di Data sumber.</li>
                    <li>Data pendukung berisi pemeriksaan di luar analisis At Sea: stok BBM, laporan tiba, laporan berangkat, dan catatan kru.</li>
                </ul>
                <p class="mt-4 font-semibold text-gray-900">Arti istilah</p>
                <dl id="analysis-glossary" class="mt-2 space-y-2">
                    @foreach([
                        'Pelayaran' => 'Satu kali kapal berlayar dari satu pelabuhan ke pelabuhan berikutnya, misalnya Surabaya → Makassar. Disusun dari laporan At Sea yang berurutan dengan rute sama. Kalau nama asal atau tujuan ditulis berbeda di tengah jalan, laporannya tetap satu pelayaran selama sisa jarak ke tujuan menyambung.',
                        'Hari di laut' => 'Jumlah laporan At Sea dalam satu pelayaran. Satu laporan dihitung satu hari, walaupun hari pertama dan terakhir biasanya tidak penuh 24 jam.',
                        'Jam laporan At Sea' => 'Jumlah steam time yang sah dari laporan dalam periode. Waktu sampai Arrival tidak ditambahkan, jadi ini bukan total jam perjalanan.',
                        'Nilai tengah (median)' => 'Angka di tengah setelah semua angka diurutkan. Contoh 10, 11, 100: rata-ratanya 40, nilai tengahnya 11. Nilai tengah tidak ikut terseret satu angka yang sangat besar.',
                        'NM / mil laut' => 'Satuan jarak pelayaran. 1 NM = 1,852 km.',
                        'Knot' => 'Satuan kecepatan: 1 knot = 1 NM per jam. Misalnya 240 NM dalam 24 jam = 10 knot.',
                        'Empat jenis laporan' => 'Departure dibuat saat berangkat, At Sea setiap siang selama di laut, Arrival saat tiba, dan In Port setiap siang selama di pelabuhan. Isi keempatnya saling bersambung, jadi tidak bisa dijumlahkan begitu saja.',
                        'ROB / sisa stok' => 'BBM yang masih ada di kapal saat diukur. ROB bukan BBM yang sudah dipakai, dan bukan catatan pembelian.',
                        'MFO dan HSD' => 'Dua jenis BBM yang dicatat terpisah. HSD adalah solar. MFO nol bisa wajar, tergantung mesin kapalnya.',
                        'M/E dan A/E' => 'M/E adalah mesin utama penggerak kapal. A/E adalah mesin bantu, misalnya pembangkit listrik.',
                        'Manuver' => 'Gerakan kapal saat berangkat, mendekat pelabuhan, atau bersandar.',
                        'Versi terbaru' => 'Isian terakhir untuk kapal, tanggal, dan kondisi yang sama menggantikan versi sebelumnya. Versi lama tetap tersimpan, tetapi tidak dijumlahkan.',
                    ] as $term => $meaning)
                        <div><dt class="font-semibold text-gray-900">{{ $term }}</dt><dd class="text-gray-600">{{ $meaning }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </details>
    </header>

    @if(session('success'))
        <p class="rounded border border-green-300 bg-green-50 p-3 text-sm text-green-800" role="status">{{ session('success') }}</p>
    @endif

    <div class="flex flex-wrap items-end justify-between gap-4">
        @include('pages.partials.maritime_nav')
        <form method="GET" action="{{ route('report.analysis.checks') }}" class="flex flex-wrap items-end justify-end gap-2" aria-label="Periode">
            @include('pages.partials.period_presets', ['route' => 'report.analysis.checks', 'start' => $analysis['start_date'], 'end' => $analysis['end_date'],
                'keep' => array_intersect_key($resumeFilters, array_flip(['vessel_id', 'route_key', 'finding_code', 'fleet']))])
            @foreach(['vessel_id', 'route_key', 'finding_code', 'fleet'] as $key)
                @if($resumeFilters[$key] !== null)<input type="hidden" name="{{ $key }}" value="{{ $resumeFilters[$key] }}">@endif
            @endforeach
            <label class="flex flex-col gap-1 text-xs font-semibold text-gray-700">Dari tanggal
                <input type="date" name="start_date" value="{{ $analysis['start_date'] }}" max="{{ today()->toDateString() }}" required class="h-11 rounded border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900">
            </label>
            <label class="flex flex-col gap-1 text-xs font-semibold text-gray-700">Sampai tanggal
                <input type="date" name="end_date" value="{{ $analysis['end_date'] }}" max="{{ today()->toDateString() }}" required class="h-11 rounded border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900">
            </label>
            <button type="submit" class="h-11 rounded bg-red-700 px-5 text-sm font-semibold text-white hover:bg-red-800">Tampilkan</button>
        </form>
    </div>
    @php
        // Jenis dan rute dipasang dengan mengklik tabel; yang aktif bisa dihapus di sini. Kapal dipilih lewat pemilih di bawah.
        $activeFilters = array_filter([
            'finding_code' => $resumeFilters['finding_code'] === null ? null : 'Jenis: '.$assessment['rules'][$resumeFilters['finding_code']]['label'],
            'route_key' => $resumeFilters['route_key'] === null ? null : 'Rute: '.($resumeRoutes[$resumeFilters['route_key']] ?? $resumeFilters['route_key']),
        ]);
    @endphp
    @include('pages.partials.maritime_vessel_picker', ['pickerVessels' => $pickerVessels, 'pickerVessel' => $resumeFilters['vessel_id'],
        'pickerFleet' => $resumeFilters['fleet'], 'pickerRoute' => 'report.analysis.checks',
        'pickerQuery' => array_filter(['start_date' => $resumeFilters['start_date'], 'end_date' => $resumeFilters['end_date'],
            'route_key' => $resumeFilters['route_key'], 'finding_code' => $resumeFilters['finding_code']], fn ($value) => $value !== null)])
    @if($activeFilters !== [])
        <nav aria-label="Filter aktif" class="flex flex-wrap items-center gap-2 text-sm">
            <span class="font-semibold text-gray-700">Filter:</span>
            @foreach($activeFilters as $key => $label)
                <a href="{{ route('report.analysis.checks', array_filter(array_diff_key($resumeFilters, [$key => true]), fn ($value) => $value !== null)) }}" aria-label="Hapus filter {{ $label }}"
                   class="inline-flex min-h-[36px] items-center gap-1 rounded-full border border-gray-900 bg-white px-3.5 font-semibold text-gray-900 hover:bg-gray-50">{{ $label }} <span aria-hidden="true">×</span></a>
            @endforeach
        </nav>
    @endif

    @if($errors->any())
        <p class="rounded border border-red-300 bg-white p-3 text-sm text-red-700" role="alert">{{ $errors->first() }}</p>
    @endif

    {{-- Bilah bagian: tetap terlihat saat digulir, dengan jumlah tiap bagian. Bagian yang terlipat terbuka saat dituju. --}}
    <nav aria-label="Bagian halaman" data-section-nav class="sticky top-0 z-20 -mx-1 flex gap-1 overflow-x-auto border-b border-gray-200 bg-gray-100/95 px-1 py-2 backdrop-blur">
        @foreach($sections as $id => [$label, $count])
            <a href="#{{ $id }}" class="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 whitespace-nowrap rounded px-3 text-sm font-semibold text-gray-700 hover:bg-white hover:text-gray-900">{{ $label }}@if($count !== null)<span class="rounded bg-white px-1.5 py-0.5 text-xs tabular-nums text-gray-700 ring-1 ring-gray-200">{{ $count }}</span>@endif</a>
        @endforeach
    </nav>

    @include('pages.partials.maritime_anomaly_resume')

    @include('pages.partials.maritime_crew_numbers', ['crew' => $crew, 'start' => $analysis['start_date'], 'end' => $analysis['end_date'],
        'vesselId' => $resumeFilters['vessel_id'], 'fleet' => $resumeFilters['fleet']])

    @php
        // Rentang tanggal ditulis ringkas: "5 Jun 2026", "11–12 Jun 2026", "30 Sep – 13 Okt 2026".
        $coverageRange = static function (array $run): string {
            [$from, $to] = [\Carbon\Carbon::parse($run['from'])->locale('id'), \Carbon\Carbon::parse($run['to'])->locale('id')];

            return match (true) {
                $run['days'] === 1 => $from->translatedFormat('j M Y'),
                $from->format('Y-m') === $to->format('Y-m') => $from->format('j').'–'.$to->translatedFormat('j M Y'),
                $from->year === $to->year => $from->translatedFormat('j M').' – '.$to->translatedFormat('j M Y'),
                default => $from->translatedFormat('j M Y').' – '.$to->translatedFormat('j M Y'),
            };
        };
        $coverageStart = \Carbon\Carbon::parse($analysis['start_date']);
        $coverageSpan = static fn (array $run) => 'left:'.round(100 * $coverageStart->diffInDays(\Carbon\Carbon::parse($run['from'])) / $coverage['days'], 2).'%;width:'.round(100 * $run['days'] / $coverage['days'], 2).'%';
    @endphp
    <details id="data-coverage" data-coverage class="rounded border border-gray-200 bg-white">
        {{-- Ratusan rentang kosong: gayanya satu aturan bersama supaya markup tiap rentang pendek. --}}
        <style>.coverage-bar i{position:absolute;top:0;bottom:0;min-width:2px;background:#dc2626}.coverage-bar i.unsynced{background:#fcd34d}</style>
        <summary class="{{ $sectionSummary }}">{!! $chevron !!}<h2 class="text-base font-semibold text-gray-900">Data yang kurang</h2><span class="text-sm text-gray-600">{{ $coverageGaps }} dari {{ count($coverage['vessels']) }} kapal punya tanggal tanpa laporan{{ $coverageUnsynced ? ' · '.$coverageUnsynced.' hari belum di-sync' : '' }}</span></summary>
        <div class="border-t border-gray-200 px-6 pb-5 pt-4">
        <p class="text-sm text-gray-600">Tanggal tanpa laporan At Sea maupun In Port, {{ $coverageRange(['from' => $analysis['start_date'], 'to' => $analysis['end_date'], 'days' => $coverage['days']]) }}. Kapal dengan tanggal kosong terbanyak ada di atas.</p>
        @if($coverage['unsynced'] !== [])
            <div class="mt-3 rounded bg-amber-50 px-3 py-2 text-sm text-amber-900">
                <p>Belum di-sync: {{ implode(', ', array_map(fn ($run) => $coverageRange($run).' ('.$run['days'].' hari)', $coverage['unsynced'])) }}. Pada tanggal ini tidak ada laporan dari kapal mana pun di data lokal.</p>
                @can('admin-access')
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach($coverage['unsynced'] as $run)
                            @if($run['days'] <= 30)
                                <form method="POST" action="{{ route('report.analysis.sync-all') }}">@csrf<input type="hidden" name="from" value="{{ $run['from'] }}"><input type="hidden" name="to" value="{{ $run['to'] }}">
                                    <button @disabled($syncRun && $syncRun->active_key) class="rounded border border-amber-300 bg-white px-2.5 py-1 text-xs font-semibold text-amber-900 hover:border-amber-500 disabled:opacity-50">Sync {{ $coverageRange($run) }}</button></form>
                            @endif
                        @endforeach
                    </div>
                @endcan
            </div>
        @endif
        <p class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-600" aria-hidden="true">
            <span class="flex items-center gap-1.5"><span class="inline-block h-2.5 w-4 rounded-sm bg-gray-200"></span>Ada laporan</span>
            <span class="flex items-center gap-1.5"><span class="inline-block h-2.5 w-4 rounded-sm" style="background:#dc2626"></span>Tanpa laporan</span>
            @if($coverage['unsynced'] !== [])<span class="flex items-center gap-1.5"><span class="inline-block h-2.5 w-4 rounded-sm" style="background:#fcd34d"></span>Belum di-sync</span>@endif
        </p>
        <div class="mt-2 space-y-1">
            @foreach($coverage['vessels'] as $vessel)
                <div class="grid grid-cols-[minmax(8rem,14rem)_minmax(0,1fr)_7rem] items-center gap-x-3 text-sm" data-coverage-vessel="{{ $vessel['id'] }}" data-missing="{{ $vessel['missing'] }}">
                    <span class="truncate"><span class="font-semibold text-gray-900">{{ $vessel['id'] }}</span> <span class="text-gray-600">{{ $vessel['name'] }}</span></span>
                    <span class="coverage-bar relative block h-3 rounded-sm bg-gray-200">@foreach($coverage['unsynced'] as $run)<i class="unsynced" style="{{ $coverageSpan($run) }}"></i>@endforeach @foreach($vessel['runs'] as $run)<i title="{{ $coverageRange($run) }} ({{ $run['days'] }} hari)" style="{{ $coverageSpan($run) }}"></i>@endforeach</span>
                    <span class="text-right tabular-nums {{ $vessel['missing'] ? 'text-gray-900' : 'text-gray-500' }}">{{ $vessel['missing'] ? $vessel['missing'].' hari kosong' : 'Lengkap' }}</span>
                </div>
            @endforeach
        </div>
        </div>
    </details>

    @php
        $stockDay = static fn ($date) => \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('j M Y');
        $stockLink = static fn (array $row, string $date) => route('report.analysis.data', ['type' => in_array('sea', $row['sessions'], true) ? 'sea' : 'port',
            'vessel_id' => $row['vessel_id'], 'start_date' => $date, 'end_date' => $date]);
        $liters = static fn ($value) => number_format(abs((float) $value), 0, ',', '.');
        $subTitle = 'text-[15px] font-semibold text-gray-900';
        $statLabel = 'text-sm text-gray-600';
        $statValue = 'text-2xl font-semibold leading-[30px] tabular-nums text-gray-900';
    @endphp
    <details id="other-documents" class="rounded border border-gray-200 bg-white">
        <summary class="{{ $sectionSummary }}">{!! $chevron !!}<h2 class="text-base font-semibold text-gray-900">Data pendukung (bukan At Sea): stok BBM, laporan tiba, berangkat, dan catatan kru</h2></summary>
        <div class="divide-y divide-gray-200 border-t border-gray-200">
            <div class="px-6 py-4 text-sm text-gray-600">
                <p class="max-w-[110ch]">Pemeriksaan ini di luar analisis At Sea. Stok BBM dibandingkan antara laporan At Sea dan In Port, sedangkan laporan tiba, laporan berangkat, dan catatan kru diperiksa sebagai dokumen tersendiri. Analisis kapal tidak memakai angka laporan tiba. Laporan tiba hanya menjadi pembanding.</p>
                @if($resumeFilters['fleet'] !== null && $resumeFilters['vessel_id'] === null)
                    <p class="mt-2 font-semibold text-amber-800">Bagian ini masih berisi semua kapal. Pilih satu kapal untuk menyaringnya.</p>
                @endif
            </div>

            <section class="px-6 py-4" aria-labelledby="inventory-title">
                <h3 id="inventory-title" class="{{ $subTitle }}">Apakah sisa stok BBM sesuai pemakaian?</h3>
                <p class="mt-1 max-w-[110ch] text-sm text-gray-600">Bagian ini membandingkan sisa BBM yang dilaporkan (ROB) dengan sisa yang seharusnya, yaitu sisa sebelumnya dikurangi BBM yang dipakai. Selisih bisa muncul karena pengisian, koreksi, salah ketik, atau waktu ukur yang berbeda. Kemungkinan itu perlu dicek dulu sebelum menyimpulkan ada BBM yang hilang.</p>
                <details class="mt-1 text-xs text-gray-600"><summary class="cursor-pointer">Asumsi perhitungan stok</summary><p class="mt-2 max-w-[110ch]">{{ $inventory['note'] }}</p></details>

                @if ($inventory['comparisons'] === 0)
                    <p class="mt-3 rounded bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        Sisa stok belum bisa dibandingkan. Belum ada dua laporan berurutan yang sama-sama mencatat sisa stok untuk kapal dan jenis BBM yang sama
                        ({{ $inventory['distinct_dates'] }} tanggal laporan pada pilihan ini).
                    </p>
                @else
                    <p class="mt-3 text-sm text-gray-700">
                        <strong class="tabular-nums">{{ round(100 * $inventory['exact'] / $inventory['comparisons']) }}%</strong> sisa stok cocok dengan pemakaiannya, dengan selisih paling banyak {{ $inventory['noise_threshold_l'] }} L.
                        Angka ini berasal dari <strong class="tabular-nums">{{ $int($inventory['comparisons']) }}</strong> perbandingan hari berurutan pada {{ $inventory['vessels_with_data'] }} kapal.
                        {{ $int($inventory['skipped']) }} perbandingan lain dilewati, karena ada tanggal tanpa laporan sehingga pemakaiannya tidak tercatat.
                    </p>
                    <div class="mt-4 grid gap-y-4 lg:grid-cols-3 lg:divide-x lg:divide-gray-200">
                        <div class="lg:pr-5">
                            <h4 class="text-sm font-semibold text-gray-900">Turun lebih banyak dari pemakaian tercatat</h4>
                            <ul class="mt-2 max-h-72 space-y-2 overflow-auto text-sm tabular-nums">
                                @forelse ($inventory['decreases'] as $row)
                                    <li><a class="font-semibold text-red-700 hover:underline" href="{{ $stockLink($row, $row['largest_date']) }}">{{ $row['vessel_id'] }} ({{ $row['fuel'] }}): {{ $liters($row['total_l']) }} L dari {{ $row['count'] }} perbandingan</a>
                                        <span class="block text-xs text-gray-600">terbesar {{ $stockDay($row['largest_date']) }}: {{ $liters($row['largest_l']) }} L</span></li>
                                @empty
                                    <li class="text-gray-600">Tidak ada penurunan di atas {{ $inventory['noise_threshold_l'] }} L.</li>
                                @endforelse
                            </ul>
                        </div>
                        <div class="lg:px-5">
                            <h4 class="text-sm font-semibold text-gray-900">Naik di luar pemakaian <span class="font-normal text-gray-600">(kemungkinan pengisian BBM atau koreksi)</span></h4>
                            <ul class="mt-2 max-h-72 space-y-2 overflow-auto text-sm tabular-nums">
                                @forelse ($inventory['increases'] as $row)
                                    <li><a class="font-semibold text-red-700 hover:underline" href="{{ $stockLink($row, $row['largest_date']) }}">{{ $row['vessel_id'] }} ({{ $row['fuel'] }}): {{ $liters($row['total_l']) }} L dari {{ $row['count'] }} perbandingan</a>
                                        <span class="block text-xs text-gray-600">terbesar {{ $stockDay($row['largest_date']) }}: {{ $liters($row['largest_l']) }} L</span></li>
                                @empty
                                    <li class="text-gray-600">Tidak ada kenaikan di atas {{ $inventory['noise_threshold_l'] }} L.</li>
                                @endforelse
                            </ul>
                        </div>
                        <div class="lg:pl-5">
                            <h4 class="text-sm font-semibold text-gray-900">Selisih yang kembali normal di laporan berikutnya <span class="font-normal text-gray-600">({{ $int($inventory['typo_count']) }})</span></h4>
                            <p class="mt-1 text-xs text-gray-600">Biasanya karena ROB salah ketik, ROB belum diperbarui, atau pemakaian tercatat di hari lain. Selisih ini tidak ikut dijumlahkan.</p>
                            <ul class="mt-2 max-h-72 space-y-2 overflow-auto text-sm tabular-nums">
                                @forelse ($inventory['typos'] as $row)
                                    <li><a class="font-semibold text-red-700 hover:underline" href="{{ $stockLink($row, $row['date']) }}">{{ $row['vessel_id'] }} ({{ $row['fuel'] }}) · {{ $stockDay($row['date']) }}</a>
                                        <span class="block text-xs text-gray-600">sisa stok {{ $liters($row['before']) }} → {{ $liters($row['value']) }} → {{ $liters($row['after']) }} L</span></li>
                                @empty
                                    <li class="text-gray-600">Tidak ada lonjakan yang kembali normal di laporan berikutnya.</li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                @endif
            </section>

            <section class="px-6 py-4" aria-labelledby="arrival-completeness-title">
                <h3 id="arrival-completeness-title" class="{{ $subTitle }}">Kelengkapan laporan tiba (Arrival)</h3>
                @if (($management['quality']['total'] ?? 0) > 0)
                    <p class="mt-1 text-sm text-gray-700">
                        <strong class="tabular-nums">{{ $int($management['quality']['used']) }}</strong> dari <strong class="tabular-nums">{{ $int($management['quality']['total']) }}</strong> laporan tiba ({{ $management['quality']['used_pct'] }}%) sudah lengkap menurut aturan pemeriksaan.
                        Sisanya perlu dicek, dengan alasan seperti di bawah.
                    </p>
                    <table class="mt-2 w-full max-w-xl text-sm">
                        <tbody>
                            @foreach ($management['quality']['reasons'] as $reason)
                                <tr class="border-b border-gray-100"><td class="py-1.5 pr-3 text-gray-700">{{ $reason['label'] }}</td><td class="py-1.5 text-right font-semibold tabular-nums text-gray-900">{{ $int($reason['count']) }} laporan</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="mt-2 text-xs text-gray-600">Sumber data: @foreach ($management['quality']['sources'] as $source => $count) {{ $source }} ({{ $int($count) }})@if (!$loop->last), @endif @endforeach</p>
                @else
                    <p class="mt-1 text-sm text-gray-600">Belum ada laporan tiba pada pilihan ini.</p>
                @endif
                <p class="mt-2 text-sm text-gray-700">Laporan berangkat bertanggal setelah hari ini: {{ $futureDepartures }}{{ $futureDepartures ? '. Angka ini dihitung dari seluruh data kapal pilihan, karena tanggal seperti ini tidak pernah masuk periode. Biasanya salah ketik.' : '.' }}</p>
                <p class="mt-2 text-sm"><a class="font-semibold text-red-700 hover:underline" href="{{ route('report.analysis.data', array_filter(['type' => 'voyage', 'flagged_only' => 1, 'vessel_id' => $resumeFilters['vessel_id'], 'start_date' => $resumeFilters['start_date'], 'end_date' => $resumeFilters['end_date']])) }}">Lihat laporan tiba yang perlu dicek di Data sumber</a></p>
            </section>

            <section class="px-6 py-4" aria-labelledby="pairing-title">
                <h3 id="pairing-title" class="{{ $subTitle }}">Apakah laporan berangkat dan tiba sudah tersambung?</h3>
                <p class="mt-1 max-w-[110ch] text-sm text-gray-600">
                    Untuk setiap laporan tiba, sistem mencari laporan berangkat kapal yang sama berdasarkan waktu dan rute.
                    "Cocok" berarti pasangannya lolos aturan pencarian. Pasangan ini belum dikonfirmasi mentor.
                </p>
                <dl class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(min(12rem,100%),1fr))] rounded border border-gray-200">
                    @foreach ($management['pairing']['groups'] as $group)
                        <div class="flex flex-col gap-0.5 border-r border-gray-100 px-4 py-3 last:border-r-0">
                            <dt class="{{ $statLabel }}">{{ $group['label'] }}</dt>
                            <dd class="{{ $statValue }}">{{ $int($group['count']) }}</dd>
                            @if ($group['note'] && $group['status'] !== 'terverifikasi')
                                <dd><details class="text-xs text-gray-600"><summary class="cursor-pointer">Contoh catatan pencarian pasangan</summary><p class="mt-1">{{ $group['note'] }}</p></details></dd>
                            @endif
                        </div>
                    @endforeach
                </dl>
                <p class="mt-3 text-sm text-gray-700">
                    <strong class="tabular-nums">{{ $management['pairing']['verified'] }}</strong> dari
                    {{ $int($management['pairing']['total']) }} perjalanan antarpelabuhan punya pasangan yang cocok.
                </p>
                @if ($management['pairing']['voyage_numbers'] !== [])
                    <details class="mt-3">
                        <summary class="cursor-pointer text-sm font-semibold text-gray-700">Nomor voyage yang terbaca ({{ count($management['pairing']['voyage_numbers']) }})</summary>
                        <div class="mt-2 max-h-72 overflow-auto rounded border border-gray-200">
                            <table class="min-w-full text-sm">
                                <thead class="sticky top-0 bg-gray-50 text-xs font-semibold text-gray-600"><tr class="text-left"><th class="px-3 py-2">Nomor yang ditulis di laporan</th><th class="px-3 py-2">Urutan</th><th class="px-3 py-2">Tahun</th></tr></thead>
                                <tbody>
                                    @foreach ($management['pairing']['voyage_numbers'] as $vn)
                                        <tr class="border-t border-gray-100"><td class="px-3 py-1.5 font-mono">{{ $vn['raw'] }}</td><td class="px-3 py-1.5 tabular-nums">{{ $vn['seq'] ?? '—' }}</td><td class="px-3 py-1.5 tabular-nums">{{ $vn['year'] ?? '—' }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="mt-2 text-xs text-gray-600">{{ $management['pairing']['voyage_number_note'] }}</p>
                    </details>
                @endif
            </section>

            <section class="px-6 py-4" aria-labelledby="port-observations-title">
                <h3 id="port-observations-title" class="{{ $subTitle }}">Pengamatan laporan harian di pelabuhan (In Port)</h3>
                <p class="mt-1 max-w-[110ch] text-sm text-gray-600">Hal-hal berikut dicatat, tetapi tidak dianggap masalah: {{ $dailyAnomalies['observations']['stationary_reports'] }} laporan At Sea dengan speed dan jarak nol,
                    {{ $dailyAnomalies['observations']['zero_fuel_reports'] }} laporan dengan total konsumsi nol atau kosong, dan
                    {{ $dailyAnomalies['observations']['missing_port_position'] }} laporan In Port tanpa posisi. Slip dan catatan kru tidak ditandai otomatis.</p>
                @php $portFindings = array_values(array_filter($dailyAnomalies['findings'], fn ($finding) => $finding['session'] === 'port')); @endphp
                @if($portFindings !== [])
                    <div class="mt-3 max-h-72 overflow-auto rounded border border-gray-200">
                        <table class="min-w-full text-sm">
                            <tbody>
                                @foreach($portFindings as $finding)
                                    <tr class="border-b border-gray-100 align-top"><td class="whitespace-nowrap px-3 py-1.5"><a class="font-semibold text-red-700 hover:underline" href="{{ route('report.analysis.data', ['type' => 'port', 'vessel_id' => $finding['vessel_id'], 'start_date' => $finding['date'], 'end_date' => $finding['date']]) }}">{{ $finding['vessel_id'] }} · {{ $stockDay($finding['date']) }}</a></td><td class="px-3 py-1.5 text-gray-700">{{ $finding['message'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="px-6 py-4" aria-labelledby="remarks-title">
                <h3 id="remarks-title" class="{{ $subTitle }}">Catatan kru (REMARKS)</h3>
                <p class="mt-1 max-w-[110ch] text-sm text-gray-600">
                    Catatan kru membantu menjelaskan kegiatan kapal.
                    Ringkasan ini hanya mengambil bagian yang bisa dikenali. Catatan lengkapnya ada di laporan sumber.
                </p>
                <dl class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(min(12rem,100%),1fr))] rounded border border-gray-200">
                    @foreach([
                        ['Tahap labuh yang terbaca', $int($management['remarks']['legs_with_events']), 'dari '.$int($management['remarks']['legs_with_remarks']).' perjalanan yang punya catatan'],
                        ['Koreksi ROB manual', count($management['remarks']['rob_revisions']), 'Catatan kru tentang perubahan stok. Catatan ini belum mengubah hitungan stok secara otomatis.'],
                        ['Pengisian oli mesin tercatat', $int($management['remarks']['oil_topups_l']), 'liter oli, dari catatan "tambah LO".'],
                        ['Pemeriksaan suhu bantalan', count($management['remarks']['bearing_temperatures']), 'catatan yang berisi suhu main bearing.'],
                    ] as [$label, $value, $sub])
                        <div class="flex flex-col gap-0.5 border-r border-gray-100 px-4 py-3 last:border-r-0">
                            <dt class="{{ $statLabel }}">{{ $label }}</dt>
                            <dd class="{{ $statValue }}">{{ $value }}</dd>
                            <dd class="text-xs text-gray-600">{{ $sub }}</dd>
                        </div>
                    @endforeach
                </dl>

                @if ($management['remarks']['phases'] !== [])
                    <div class="mt-4">
                        <p class="text-sm font-semibold text-gray-900">Tahap labuh yang berhasil dibaca</p>
                        <ul class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($management['remarks']['phases'] as $phase)
                                <li class="inline-flex h-6 items-center rounded bg-gray-100 px-2 text-xs text-gray-800">{{ $phase['label'] }}: <strong class="ml-1 tabular-nums">{{ $phase['count'] }}</strong></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($management['remarks']['rob_revisions'] !== [])
                    <div class="mt-4">
                        <p class="text-sm font-semibold text-gray-900">Koreksi ROB yang dicatat manual</p>
                        <div class="mt-2 max-h-72 overflow-auto rounded border border-gray-200">
                            <table class="min-w-full text-sm">
                                <thead class="sticky top-0 bg-gray-50 text-xs font-semibold text-gray-600"><tr class="text-left"><th class="px-3 py-2">Kapal</th><th class="px-3 py-2">Rute</th><th class="px-3 py-2">Jenis</th><th class="px-3 py-2">Tanggal acuan</th><th class="px-3 py-2 text-right">Nilai</th></tr></thead>
                                <tbody>
                                    @foreach ($management['remarks']['rob_revisions'] as $revision)
                                        <tr class="border-t border-gray-100">
                                            <td class="px-3 py-1.5 font-semibold">{{ $revision['vessel_id'] }}</td>
                                            <td class="px-3 py-1.5">{{ $revision['route'] }}</td>
                                            <td class="px-3 py-1.5">{{ $revision['fuel'] }}</td>
                                            <td class="px-3 py-1.5">{{ $revision['date'] ?? 'tidak dicatat' }}</td>
                                            <td class="px-3 py-1.5 text-right tabular-nums">{{ $int($revision['value']) }} L</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if ($management['remarks']['bearing_temperatures'] !== [])
                    <div class="mt-4">
                        <p class="text-sm font-semibold text-gray-900">Suhu bantalan mesin tercatat</p>
                        <ul class="mt-2 space-y-1 text-sm text-gray-700">
                            @foreach ($management['remarks']['bearing_temperatures'] as $bearing)
                                <li>{{ $bearing['vessel_id'] }} · {{ $bearing['route'] }} · {{ implode(', ', $bearing['values']) }} °C (tertinggi {{ $fmt($bearing['max'], 0) }} °C)</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($management['remarks']['unknown_codes'] !== [])
                    <div class="mt-4" data-crew-notes="information">
                        <p class="text-sm font-semibold text-gray-900">Singkatan kru yang belum dikenali</p>
                        <p class="mt-1 text-xs text-gray-700">{{ $management['remarks']['note'] }}</p>
                        <ul class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($management['remarks']['unknown_codes'] as $unknown)
                                <li class="inline-flex h-6 items-center rounded bg-gray-100 px-2 text-xs text-gray-800">{{ $unknown['code'] }}: <strong class="ml-1 tabular-nums">{{ $unknown['count'] }}</strong></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>
        </div>
    </details>

    @can('admin-access')
        <details id="sync-tools" class="rounded border border-gray-200 bg-white" @if($syncRun && $syncRun->active_key) open @endif>
            <summary class="{{ $sectionSummary }}">{!! $chevron !!}<h2 class="text-base font-semibold text-gray-900">Perbarui Data Laporan</h2><span class="text-sm text-gray-600">Menarik laporan tiba, berangkat, At Sea, dan In Port dari server SPIL</span></summary>
            <div class="border-t border-gray-200 px-6 pb-5 pt-4">
            <p class="text-sm text-gray-600">Menarik empat jenis laporan sekaligus: kedatangan, keberangkatan, At Sea, dan In Port. Perlu koneksi ke server SPIL.</p>
            <form method="POST" action="{{ route('report.analysis.sync-all') }}" class="mt-3 flex flex-wrap items-end gap-2">
                @csrf
                <label class="flex flex-col gap-1 text-xs font-semibold text-gray-700">Periode
                    <select id="sync-period" class="h-11 rounded border border-gray-300 bg-white px-2.5 pr-8 text-sm font-normal text-gray-900">
                        <option value="7">7 hari terakhir</option>
                        <option value="14">14 hari terakhir</option>
                        <option value="30">30 hari terakhir</option>
                        <option value="custom">Tanggal pilihan</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-xs font-semibold text-gray-700">Dari
                    <input type="date" id="sync-from" name="from" value="{{ today('Asia/Jakarta')->subDays(6)->toDateString() }}" required class="h-11 rounded border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900">
                </label>
                <label class="flex flex-col gap-1 text-xs font-semibold text-gray-700">Sampai
                    <input type="date" id="sync-to" name="to" value="{{ today('Asia/Jakarta')->toDateString() }}" required class="h-11 rounded border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900">
                </label>
                <button id="sync-submit" @disabled($syncRun && $syncRun->active_key) class="h-11 rounded bg-red-700 px-5 text-sm font-semibold text-white hover:bg-red-800 disabled:opacity-50">Perbarui Semua Data</button>
            </form>
            <p class="mt-2 flex items-center gap-1.5 text-xs text-gray-600">
                <span id="api-status-dot" class="inline-block h-2 w-2 rounded-full bg-gray-400"></span>
                <span id="api-status-text">Memeriksa koneksi ke server SPIL…</span>
            </p>
            <p class="mt-1 text-xs text-gray-600">Paling banyak 30 hari sekali tekan. Untuk rentang lebih panjang, tekan beberapa kali atau hubungi administrator.</p>
            @if($syncRun)
                <div id="sync-run" data-url="{{ route('report.analysis.sync-status', $syncRun->id) }}" data-active="{{ $syncRun->active_key ? '1' : '0' }}" class="mt-3 rounded border border-gray-200 bg-gray-50 p-3 text-sm" role="status" aria-live="polite">
                    <p>Pengambilan {{ $syncRun->from_date }} s/d {{ $syncRun->to_date }} · <span id="sync-state">{{ ['queued' => 'Menunggu giliran', 'running' => 'Sedang mengambil data', 'done' => 'Selesai', 'partial' => 'Selesai, sebagian belum berhasil', 'failed' => 'Berhenti, lihat keterangan'][$syncRun->status] ?? $syncRun->status }}</span></p>
                    <p id="sync-message" class="mt-1">{{ $syncRun->message }}</p>
                    <progress id="sync-progress" class="mt-2 w-full" value="{{ $syncRun->processed_documents }}" max="{{ (\Carbon\Carbon::parse($syncRun->from_date)->diffInDays(\Carbon\Carbon::parse($syncRun->to_date)) + 1) * 4 }}"></progress>
                    <p class="mt-1 text-xs text-gray-600">Progres menghitung laporan yang sudah diperiksa, termasuk yang gagal. Hasil di bawah memisahkan yang berhasil dan yang gagal. Kalau statusnya lama menunggu, worker mungkin sedang tidak berjalan.</p>
                </div>
            @endif
            </div>
        </details>
    @endcan

    @php $sr = $syncRun && !$syncRun->active_key ? json_decode($syncRun->result ?? 'null', true) : null; @endphp
    @if($sr)
        <details id="sync-results" class="rounded border border-gray-200 bg-white" @if($syncRun->status === 'failed' || $sr['total_failed'] > 0) open @endif>
            <summary id="sync-result-title" class="{{ $sectionSummary }}">{!! $chevron !!}<h2 class="text-base font-semibold text-gray-900">Hasil Pengambilan Data</h2><span class="text-sm text-gray-600">{{ $sr['total_new'] }} baru · {{ $sr['total_failed'] }} gagal · {{ \Carbon\Carbon::parse($sr['from'])->locale('id')->translatedFormat('j M Y') }} – {{ \Carbon\Carbon::parse($sr['to'])->locale('id')->translatedFormat('j M Y') }}</span></summary>
            <div class="border-t border-gray-200 px-6 pb-5 pt-4">
            <p class="text-sm text-gray-600">
                Periode {{ \Carbon\Carbon::parse($sr['from'])->locale('id')->translatedFormat('d M Y') }} – {{ \Carbon\Carbon::parse($sr['to'])->locale('id')->translatedFormat('d M Y') }} ({{ $sr['days'] }} hari).
                @if($sr['total_failed'] > 0)<span class="font-semibold text-red-700">Sebagian gagal ({{ $sr['total_failed'] }}).</span>@endif
            </p>
            @if($syncRun->status === 'failed')<p class="mt-2 text-sm text-red-700">Proses berhenti sebelum seluruh rentang selesai. Hasil ini hanya mencakup {{ $syncRun->completed_days }} hari yang sudah selesai diperiksa. Laporan yang sempat tersimpan di hari berikutnya belum masuk hitungan ini.</p>@endif
            <div class="mt-3 overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm tabular-nums">
                    <thead class="border-b border-gray-300 text-xs font-semibold text-gray-600">
                        <tr><th class="py-2 pr-3">Jenis Laporan</th><th class="py-2 pr-3 text-right">Data Ditarik</th><th class="py-2 pr-3 text-right">Baru</th><th class="py-2 pr-3 text-right">Diperbarui</th><th class="py-2 pr-3 text-right">Tetap Sama</th><th class="py-2 pr-3 text-right">Dilewati @include('pages.partials.maritime_info', ['label' => 'dilewati', 'text' => 'Laporan dari server yang tidak disimpan sebagai baris tersendiri. Laporan harian: dikirim lebih dari sekali untuk kapal dan tanggal yang sama (yang dipakai versi terbaru, versi lain tetap tersimpan di data mentah), atau tidak punya kode kapal. Laporan tiba dan berangkat: isian wajib (kode kapal, pelabuhan, atau tanggal dan jam) kosong atau tidak terbaca.'])</th><th class="py-2">Keterangan</th></tr>
                    </thead>
                    <tbody>
                        @foreach($sr['documents'] as $doc)
                            <tr class="border-b border-gray-100">
                                <td class="py-2 pr-3 font-semibold">{{ $doc['label'] }}</td>
                                <td class="py-2 pr-3 text-right">{{ $int($doc['fetched']) }}</td>
                                <td class="py-2 pr-3 text-right font-semibold text-green-700">{{ $int($doc['new']) }}</td>
                                <td class="py-2 pr-3 text-right">{{ $int($doc['updated']) }}</td>
                                <td class="py-2 pr-3 text-right">{{ $int($doc['unchanged']) }}</td>
                                <td class="py-2 pr-3 text-right">{{ $int($doc['skipped']) }}</td>
                                <td class="py-2 text-sm text-gray-600">{{ $doc['error'] ?? 'Berhasil' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-2 border-gray-300 font-semibold">
                        <tr><td class="py-2 pr-3">Total</td><td class="py-2 pr-3 text-right">{{ $int($sr['total_fetched']) }}</td><td class="py-2 pr-3 text-right">{{ $int($sr['total_new']) }}</td><td class="py-2 pr-3 text-right">{{ $int($sr['total_updated']) }}</td><td class="py-2 pr-3 text-right">{{ $int($sr['total_unchanged']) }}</td><td class="py-2 pr-3 text-right">{{ $int($sr['total_skipped']) }}</td><td></td></tr>
                    </tfoot>
                </table>
            </div>
            <p class="mt-2 text-xs text-gray-600">"Baru": data yang belum pernah tersimpan. "Diperbarui": isi laporan direvisi. "Tetap sama": tidak ada perubahan. "Dilewati": laporan harian yang dikirim lebih dari sekali untuk kapal dan tanggal yang sama (yang dipakai versi terbaru, versi lain tetap tersimpan di data mentah), laporan tanpa kode kapal, atau laporan tiba dan berangkat yang isian wajibnya (kode kapal, pelabuhan, tanggal dan jam) kosong.</p>
            </div>
        </details>
    @endif
</div>
<style>
    #maritime-analysis [data-source-table] [hidden] { display: none !important; }
    #maritime-analysis [data-source-toggle][aria-expanded="true"] { border-color: #111827; color: #111827; }
    #maritime-analysis [data-source-toggle][aria-expanded="true"] svg { transform: rotate(180deg); }
    /* Bilah bagian menempel di atas: judul bagian yang dituju tidak tertutup bilah. */
    #maritime-analysis [id] { scroll-margin-top: 4.5rem; }
</style>
@include('pages.partials.maritime_page_styles')
@include('pages.partials.maritime_table_script')
<script>
(function () {
    var dot = document.getElementById('api-status-dot');
    var text = document.getElementById('api-status-text');
    if (dot && text) {
        function check() {
            axios.get('{{ route('report.analysis.api-status') }}', { timeout: 15000 }).then(function (res) {
                var d = res.data || {};
                var colors = { ok: 'bg-green-600', slow: 'bg-amber-500', degraded: 'bg-amber-500', offline: 'bg-gray-400' };
                dot.className = 'inline-block h-2 w-2 rounded-full ' + (colors[d.state] || 'bg-gray-400');
                text.textContent = d.message || 'Status koneksi tidak diketahui.';
            }).catch(function () {
                dot.className = 'inline-block h-2 w-2 rounded-full bg-gray-400';
                text.textContent = 'Status koneksi tidak bisa diperiksa. Cek Wi-Fi atau VPN kantor.';
            });
        }
        check();
        // Berhenti sendiri setelah pindah halaman tanpa muat ulang (elemen statusnya sudah diganti).
        var timer = setInterval(function () {
            if (!document.body.contains(dot)) { clearInterval(timer); return; }
            check();
        }, 60000);
    }

    // Choosing dates never starts an import; only one explicit submit action.
    var fromInput = document.getElementById('sync-from');
    var toInput = document.getElementById('sync-to');
    var period = document.getElementById('sync-period');
    if (period) {
        period.addEventListener('change', function () {
            if (period.value === 'custom') return;
            var to = '{{ today('Asia/Jakarta')->toDateString() }}';
            var from = new Date(to + 'T12:00:00Z');
            from.setUTCDate(from.getUTCDate() - (Number(period.value) - 1));
            fromInput.value = from.toISOString().slice(0, 10);
            toInput.value = to;
        });
        [fromInput, toInput].forEach(function (input) {
            input.addEventListener('change', function () { period.value = 'custom'; });
        });
        fromInput.form.addEventListener('submit', function () {
            document.getElementById('sync-submit').disabled = true;
        });
    }
    var run = document.getElementById('sync-run');
    if (run && run.dataset.active === '1') {
        var poll = function () {
            if (!document.body.contains(run)) { return; }
            axios.get(run.dataset.url, {timeout: 10000}).then(function (response) {
                var status = response.data;
                var stateLabels = {queued: 'Menunggu giliran', running: 'Sedang mengambil data', done: 'Selesai', partial: 'Selesai, sebagian belum berhasil', failed: 'Berhenti, lihat keterangan'};
                document.getElementById('sync-state').textContent = stateLabels[status.status] || status.status;
                document.getElementById('sync-message').textContent = status.message;
                document.getElementById('sync-progress').value = status.processed;
                if (['done', 'partial', 'failed'].includes(status.status)) {
                    window.location.reload();
                } else {
                    setTimeout(poll, 4000);
                }
            }).catch(function () {
                document.getElementById('sync-message').textContent = 'Progres belum bisa diperiksa. Sistem mencoba lagi, jadi jangan kirim ulang dulu.';
                setTimeout(poll, 10000);
            });
        };
        poll();
    }
})();
</script>
@include('pages.partials.maritime_soft_nav')
@endsection
