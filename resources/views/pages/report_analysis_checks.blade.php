@extends('layouts.app')

@section('title', 'Pemeriksaan Data Laporan Maritim')

@section('content')
@php
    $fmt = static fn ($value, $decimals = 1) => $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
@endphp
<div id="maritime-analysis" class="mx-auto max-w-7xl space-y-5 text-gray-800">
    <header class="border-b border-gray-300 pb-4">
        <h1 class="text-2xl font-bold text-gray-900">Pemeriksaan Data Laporan Maritim</h1>
        <p class="mt-1 text-sm text-gray-600">Laporan mana yang dipakai, mana yang perlu dilihat lagi, dan tempat menarik data baru. Penanda di halaman ini bukan bukti kapal bermasalah.</p>
        @if($syncRun && $syncRun->active_key)<p class="mt-2 text-sm text-red-700">Pengambilan data sedang berjalan. <a href="#sync-tools" class="font-semibold underline">Lihat progres</a></p>@endif
        @if(count($dailyAnomalies['revisions'] ?? []) > 0)
            <details data-report-revision="information" class="mt-3 rounded border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700">
                <summary class="cursor-pointer font-semibold">{{ count($dailyAnomalies['revisions']) }} laporan memiliki versi sebelumnya · versi terbaru sudah dipakai</summary>
                <p class="mt-2">Ini riwayat perubahan, bukan kesalahan data. Versi tidak dijumlahkan. Buka sumber bila ingin membandingkan isian lama dan terbaru.</p>
                @php
                    $lateReports = collect($assessment['findings'] ?? [])->where('code', 'laporan_telat')->count();
                @endphp
                @if($lateReports > 0)<p class="mt-2">{{ $lateReports }} di antaranya laporan hari sebelumnya yang dikirim telat; sudah dikembalikan ke tanggalnya (lihat "Dibetulkan otomatis").</p>@endif
                <ul class="mt-2 space-y-1">@foreach($dailyAnomalies['revisions'] as $revision)
                    <li><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.data', ['type' => $revision['session'], 'vessel_id' => $revision['vessel_id'], 'start_date' => $revision['date'], 'end_date' => $revision['date']]) }}">{{ $revision['vessel_id'] }} · {{ $revision['date'] }} · {{ $revision['session'] === 'sea' ? 'Di laut' : 'Di pelabuhan' }}</a>: perubahan pada {{ implode(', ', array_map(fn ($field) => ['rob_hsd' => 'sisa stok HSD (rob_hsd)', 'rob_mfo' => 'sisa stok MFO (rob_mfo)'][$field] ?? 'kolom sumber '.$field, $revision['changed_fields'])) }}.</li>
                @endforeach</ul>
            </details>
        @endif
    </header>

    @if(session('success'))
        <p class="rounded border border-green-300 bg-green-50 p-3 text-sm text-green-800">{{ session('success') }}</p>
    @endif

    <div class="flex flex-wrap items-end justify-between gap-4">
        @include('pages.partials.maritime_nav')
        <form method="GET" action="{{ route('report.analysis.checks') }}" class="flex flex-wrap items-end gap-2" aria-label="Periode">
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
        <p class="rounded border border-red-300 bg-white p-3 text-red-700">{{ $errors->first() }}</p>
    @endif

    @include('pages.partials.maritime_anomaly_resume')

    <details id="other-documents" class="rounded border border-gray-200 bg-white p-5">
        <summary class="cursor-pointer text-lg font-bold">Data pendukung (bukan At Sea): stok BBM, laporan tiba, berangkat, dan catatan kru</summary>
        <p class="mt-2 text-sm text-gray-600">Pemeriksaan di luar analisis At Sea utama. Stok BBM dibandingkan dari laporan harian di laut dan di pelabuhan; laporan tiba, laporan berangkat, dan catatan kru diperiksa sebagai dokumen terpisah. Analisis kapal tidak memakai angka laporan tiba untuk hitungan; laporan tiba hanya pembanding.</p>
        @if($resumeFilters['fleet'] !== null && $resumeFilters['vessel_id'] === null)
            <p class="mt-2 text-sm font-semibold text-amber-800">Bagian ini masih untuk semua kapal; pilih satu kapal untuk menyaringnya.</p>
        @endif

    <section class="mt-5 border-t pt-4" aria-labelledby="inventory-title">
        @php
            $stockDay = static fn ($date) => \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('j M Y');
            $stockLink = static fn (array $row, string $date) => route('report.analysis.data', ['type' => in_array('sea', $row['sessions'], true) ? 'sea' : 'port',
                'vessel_id' => $row['vessel_id'], 'start_date' => $date, 'end_date' => $date]);
            $liters = static fn ($value) => number_format(abs((float) $value), 0, ',', '.');
        @endphp
        <h3 id="inventory-title" class="font-bold">Apakah sisa stok BBM sesuai pemakaian?</h3>
        <p class="mt-1 text-sm text-gray-600">Sisa yang diharapkan = sisa sebelumnya − BBM yang dipakai, lalu dibandingkan dengan sisa yang dilaporkan (ROB). Selisih bisa karena pengisian, koreksi, salah ketik, atau waktu ukur yang berbeda; bukan bukti kehilangan BBM.</p>
        <details class="mt-2 text-xs text-gray-600"><summary class="cursor-pointer">Asumsi perhitungan stok</summary><p class="mt-2">{{ $inventory['note'] }}</p></details>

        @if ($inventory['comparisons'] === 0)
            <p class="mt-3 rounded border border-amber-300 bg-amber-50 p-3 text-sm text-gray-700">
                Belum bisa dihitung: belum ada dua laporan berurutan yang sama-sama mencatat sisa stok pada kapal dan jenis BBM yang sama
                ({{ $inventory['distinct_dates'] }} tanggal laporan pada pilihan ini).
            </p>
        @else
            <p class="mt-3 text-sm text-gray-700">
                Dari <strong class="tabular-nums">{{ number_format($inventory['comparisons'], 0, ',', '.') }}</strong> perbandingan hari berurutan pada {{ $inventory['vessels_with_data'] }} kapal,
                <strong class="tabular-nums">{{ round(100 * $inventory['exact'] / $inventory['comparisons']) }}%</strong> cocok (selisih paling banyak {{ $inventory['noise_threshold_l'] }} L).
                {{ number_format($inventory['skipped'], 0, ',', '.') }} perbandingan dilewati karena ada tanggal tanpa laporan, sehingga pemakaiannya tidak tercatat.
            </p>
            <div class="mt-4 grid gap-3 lg:grid-cols-3">
                <div class="rounded border border-gray-200 p-3">
                    <h4 class="text-sm font-semibold">Turun lebih dari pemakaian tercatat</h4>
                    <ul class="mt-2 space-y-2 text-sm tabular-nums">
                        @forelse ($inventory['decreases'] as $row)
                            <li><a class="font-semibold text-red-700 underline" href="{{ $stockLink($row, $row['largest_date']) }}">{{ $row['vessel_id'] }} ({{ $row['fuel'] }}): {{ $liters($row['total_l']) }} L dari {{ $row['count'] }} perbandingan</a>
                                <span class="block text-xs text-gray-600">terbesar {{ $stockDay($row['largest_date']) }}: {{ $liters($row['largest_l']) }} L</span></li>
                        @empty
                            <li class="text-gray-600">Tidak ada penurunan di atas {{ $inventory['noise_threshold_l'] }} L.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="rounded border border-gray-200 p-3">
                    <h4 class="text-sm font-semibold">Naik di luar pemakaian <span class="font-normal text-gray-600">(kemungkinan pengisian BBM atau koreksi)</span></h4>
                    <ul class="mt-2 space-y-2 text-sm tabular-nums">
                        @forelse ($inventory['increases'] as $row)
                            <li><a class="font-semibold text-red-700 underline" href="{{ $stockLink($row, $row['largest_date']) }}">{{ $row['vessel_id'] }} ({{ $row['fuel'] }}): {{ $liters($row['total_l']) }} L dari {{ $row['count'] }} perbandingan</a>
                                <span class="block text-xs text-gray-600">terbesar {{ $stockDay($row['largest_date']) }}: {{ $liters($row['largest_l']) }} L</span></li>
                        @empty
                            <li class="text-gray-600">Tidak ada kenaikan di atas {{ $inventory['noise_threshold_l'] }} L.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="rounded border border-gray-200 p-3">
                    <h4 class="text-sm font-semibold">Selisih yang kembali pada laporan berikutnya <span class="font-normal text-gray-600">({{ number_format($inventory['typo_count'], 0, ',', '.') }})</span></h4>
                    <p class="mt-1 text-xs text-gray-600">Biasanya salah ketik ROB, ROB belum diperbarui, atau pemakaian tercatat di hari lain. Tidak ikut dijumlahkan.</p>
                    <ul class="mt-2 space-y-2 text-sm tabular-nums">
                        @forelse ($inventory['typos'] as $row)
                            <li><a class="font-semibold text-red-700 underline" href="{{ $stockLink($row, $row['date']) }}">{{ $row['vessel_id'] }} ({{ $row['fuel'] }}) · {{ $stockDay($row['date']) }}</a>
                                <span class="block text-xs text-gray-600">sisa stok {{ $liters($row['before']) }} → {{ $liters($row['value']) }} → {{ $liters($row['after']) }} L</span></li>
                        @empty
                            <li class="text-gray-600">Tidak ada lonjakan yang kembali pada laporan berikutnya.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        @endif
    </section>

        <section class="mt-5 border-t pt-4" aria-labelledby="arrival-completeness-title">
            <h3 id="arrival-completeness-title" class="font-bold">Kelengkapan laporan tiba (Arrival)</h3>
            @if (($management['quality']['total'] ?? 0) > 0)
                <p class="mt-1 text-sm text-gray-700">
                    Dari <strong>{{ number_format($management['quality']['total'], 0, ',', '.') }}</strong> laporan tiba pada pilihan ini,
                    <strong>{{ number_format($management['quality']['used'], 0, ',', '.') }}</strong> ({{ $management['quality']['used_pct'] }}%) lengkap menurut aturan pemeriksaan laporan tiba.
                    Sisanya perlu dicek dengan alasan di bawah; bukan berarti laporannya salah.
                </p>
                <ul class="mt-2 space-y-1 text-sm text-gray-700">
                    @foreach ($management['quality']['reasons'] as $reason)
                        <li>• {{ $reason['label'] }}: <strong>{{ number_format($reason['count'], 0, ',', '.') }}</strong> laporan</li>
                    @endforeach
                </ul>
                <p class="mt-2 text-xs text-gray-600">Sumber data: @foreach ($management['quality']['sources'] as $source => $count) {{ $source }} ({{ number_format($count, 0, ',', '.') }})@if (!$loop->last), @endif @endforeach</p>
            @else
                <p class="mt-1 text-sm text-gray-600">Belum ada laporan tiba pada pilihan ini.</p>
            @endif
            <p class="mt-2 text-sm text-gray-700">Laporan berangkat bertanggal setelah hari ini: {{ $futureDepartures }}{{ $futureDepartures ? '. Dihitung dari seluruh data kapal pilihan, karena tanggal seperti ini tidak pernah masuk periode; biasanya salah ketik.' : '.' }}</p>
            <p class="mt-2 text-sm"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.data', array_filter(['type' => 'voyage', 'flagged_only' => 1, 'vessel_id' => $resumeFilters['vessel_id'], 'start_date' => $resumeFilters['start_date'], 'end_date' => $resumeFilters['end_date']])) }}">Lihat laporan tiba yang perlu dicek di Data sumber</a></p>
        </section>

    <section class="mt-5 border-t pt-4" aria-labelledby="pairing-title">
        <h3 id="pairing-title" class="font-bold">Apakah laporan berangkat dan tiba sudah tersambung?</h3>
        <p class="mt-1 text-sm text-gray-600">
            Untuk setiap laporan tiba, sistem mencari laporan berangkat kapal yang sama berdasarkan waktu dan rute.
            “Cocok” berarti memenuhi aturan pencarian, belum berarti perjalanan sudah dikonfirmasi mentor.
        </p>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($management['pairing']['groups'] as $group)
                <div class="rounded border border-gray-200 p-3">
                    <p class="text-sm text-gray-600">{{ $group['label'] }}</p>
                    <p class="mt-1 text-2xl font-bold">{{ number_format($group['count'], 0, ',', '.') }}</p>
                    @if ($group['note'] && $group['status'] !== 'terverifikasi')
                        <details class="mt-1 text-xs text-gray-600"><summary class="cursor-pointer">Contoh catatan pencarian pasangan</summary><p class="mt-1">{{ $group['note'] }}</p></details>
                    @endif
                </div>
            @endforeach
        </div>

        <p class="mt-3 text-sm text-gray-700">
            <strong>{{ $management['pairing']['verified'] }}</strong> dari
            {{ number_format($management['pairing']['total'], 0, ',', '.') }} perjalanan antarpelabuhan memiliki kandidat cocok menurut aturan; bukan verifikasi mentor.
        </p>

        @if ($management['pairing']['voyage_numbers'] !== [])
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-semibold text-gray-700">
                    Nomor voyage yang terbaca ({{ count($management['pairing']['voyage_numbers']) }})
                </summary>
                <table class="mt-2 min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left">
                            <th class="py-2 pr-3">Nomor yang ditulis pada laporan</th>
                            <th class="py-2 pr-3">Urutan</th>
                            <th class="py-2">Tahun</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($management['pairing']['voyage_numbers'] as $vn)
                            <tr class="border-b">
                                <td class="py-2 pr-3 font-mono">{{ $vn['raw'] }}</td>
                                <td class="py-2 pr-3">{{ $vn['seq'] ?? '—' }}</td>
                                <td class="py-2">{{ $vn['year'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="mt-2 text-xs text-gray-600">{{ $management['pairing']['voyage_number_note'] }}</p>
            </details>
        @endif
    </section>

        <section class="mt-5 border-t pt-4" aria-labelledby="port-observations-title">
            <h3 id="port-observations-title" class="font-bold">Pengamatan laporan harian di pelabuhan (In Port)</h3>
        <p class="mt-1 text-sm text-gray-600">Catatan biasa: {{ $dailyAnomalies['observations']['stationary_reports'] }} laporan At Sea dengan speed dan jarak nol;
            {{ $dailyAnomalies['observations']['zero_fuel_reports'] }} total konsumsi nol/tidak tersedia;
            {{ $dailyAnomalies['observations']['missing_port_position'] }} In Port tanpa posisi. Slip dan catatan kru tidak otomatis ditandai.</p>
        @foreach($dailyAnomalies['findings'] as $finding)
            @if($finding['session'] === 'port')
                <p class="mt-2 text-sm"><a class="text-red-700 underline" href="{{ route('report.analysis.data', ['type' => 'port', 'vessel_id' => $finding['vessel_id'], 'start_date' => $finding['date'], 'end_date' => $finding['date']]) }}">{{ $finding['vessel_id'] }} · {{ $finding['date'] }}</a>: {{ $finding['message'] }}</p>
            @endif
        @endforeach
        </section>

    <section class="mt-5 border-t pt-4" aria-labelledby="remarks-title">
        <h3 id="remarks-title" class="font-bold">Catatan kru (REMARKS)</h3>
        <p class="mt-1 text-sm text-gray-600">
            Catatan kru membantu menjelaskan kegiatan kapal. Catatan itu sendiri bukan tanda kapal bermasalah.
            Ringkasan hanya mengambil bagian yang bisa dikenali. Catatan lengkap bisa dibaca pada laporan sumber.
        </p>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Tahap labuh yang terbaca</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['remarks']['legs_with_events'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">dari {{ number_format($management['remarks']['legs_with_remarks'], 0, ',', '.') }} perjalanan yang punya catatan</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Koreksi ROB manual</p>
                <p class="mt-1 text-2xl font-bold">{{ count($management['remarks']['rob_revisions']) }}</p>
                <p class="text-xs text-gray-600">Catatan kru tentang perubahan stok; belum otomatis mengubah hitungan stok.</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Pengisian oli mesin tercatat</p>
                <p class="mt-1 text-2xl font-bold">{{ number_format($management['remarks']['oil_topups_l'], 0, ',', '.') }}</p>
                <p class="text-xs text-gray-600">liter oli dari catatan "tambah LO".</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-sm text-gray-600">Pemeriksaan suhu bantalan</p>
                <p class="mt-1 text-2xl font-bold">{{ count($management['remarks']['bearing_temperatures']) }}</p>
                <p class="text-xs text-gray-600">catatan yang memuat suhu main bearing.</p>
            </div>
        </div>

        @if ($management['remarks']['phases'] !== [])
            <div class="mt-4">
                <p class="text-sm font-semibold">Tahap labuh yang berhasil dibaca</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($management['remarks']['phases'] as $phase)
                        <span class="rounded border border-gray-300 bg-gray-50 px-3 py-1 text-xs">
                            {{ $phase['label'] }}: <strong>{{ $phase['count'] }}</strong>
                        </span>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($management['remarks']['rob_revisions'] !== [])
            <div class="mt-4 overflow-x-auto">
                <p class="text-sm font-semibold">Koreksi ROB yang dicatat manual</p>
                <table class="mt-2 min-w-full text-sm">
                    <thead>
                        <tr class="border-b text-left">
                            <th class="py-2 pr-3">Kapal</th>
                            <th class="py-2 pr-3">Rute</th>
                            <th class="py-2 pr-3">Jenis</th>
                            <th class="py-2 pr-3">Tanggal acuan</th>
                            <th class="py-2">Nilai</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($management['remarks']['rob_revisions'] as $revision)
                            <tr class="border-b">
                                <td class="py-2 pr-3 font-medium">{{ $revision['vessel_id'] }}</td>
                                <td class="py-2 pr-3">{{ $revision['route'] }}</td>
                                <td class="py-2 pr-3">{{ $revision['fuel'] }}</td>
                                <td class="py-2 pr-3">{{ $revision['date'] ?? 'tidak dicatat' }}</td>
                                <td class="py-2">{{ number_format($revision['value'], 0, ',', '.') }} L</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($management['remarks']['bearing_temperatures'] !== [])
            <div class="mt-4">
                <p class="text-sm font-semibold">Suhu bantalan mesin tercatat</p>
                <ul class="mt-2 space-y-1 text-sm text-gray-700">
                    @foreach ($management['remarks']['bearing_temperatures'] as $bearing)
                        <li>
                            {{ $bearing['vessel_id'] }} · {{ $bearing['route'] }} ·
                            {{ implode(', ', $bearing['values']) }} °C
                            (tertinggi {{ $fmt($bearing['max'], 0) }} °C)
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($management['remarks']['unknown_codes'] !== [])
            <div class="mt-4 rounded border border-gray-200 bg-gray-50 p-3" data-crew-notes="information">
                <p class="text-sm font-semibold">Singkatan kru yang belum dikenali — bukan penanda kesalahan</p>
                <p class="mt-1 text-xs text-gray-700">{{ $management['remarks']['note'] }}</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($management['remarks']['unknown_codes'] as $unknown)
                        <span class="rounded border border-gray-300 bg-white px-2 py-1 text-xs">
                            {{ $unknown['code'] }}: <strong>{{ $unknown['count'] }}</strong>
                        </span>
                    @endforeach
                </div>
            </div>
        @endif
    </section>
    </details>

    @can('admin-access')
        <details id="sync-tools" class="rounded border border-gray-200 bg-white p-5" @if($syncRun && $syncRun->active_key) open @endif>
            <summary class="cursor-pointer text-lg font-bold">Perbarui Data Laporan</summary>
            <p class="mt-1 text-sm text-gray-600">Tarik keempat laporan sekaligus: kedatangan, keberangkatan, laporan harian di laut, dan laporan harian di pelabuhan. Butuh koneksi ke server SPIL.</p>
            <form method="POST" action="{{ route('report.analysis.sync-all') }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf
                <label class="block text-sm font-semibold">Periode
                    <select id="sync-period" class="mt-1 rounded border border-gray-300 px-3 py-2 text-base">
                        <option value="7">7 hari terakhir</option>
                        <option value="14">14 hari terakhir</option>
                        <option value="30">30 hari terakhir</option>
                        <option value="custom">Tanggal pilihan</option>
                    </select>
                </label>
                <label class="block text-sm font-semibold">Dari
                    <input type="date" id="sync-from" name="from" value="{{ today('Asia/Jakarta')->subDays(6)->toDateString() }}" required class="mt-1 rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <label class="block text-sm font-semibold">Sampai
                    <input type="date" id="sync-to" name="to" value="{{ today('Asia/Jakarta')->toDateString() }}" required class="mt-1 rounded border border-gray-300 px-3 py-2 text-base">
                </label>
                <button id="sync-submit" @disabled($syncRun && $syncRun->active_key) class="rounded bg-red-700 px-5 py-2 font-semibold text-white hover:bg-red-800 disabled:opacity-50">Perbarui Semua Data</button>
            </form>
                    <p class="mt-2 flex items-center gap-1 text-xs text-gray-600">
            <span id="api-status-dot" class="inline-block h-2 w-2 rounded-full bg-gray-400"></span>
            <span id="api-status-text">Memeriksa koneksi ke server SPIL…</span>
        </p>
            <p class="mt-2 text-xs text-gray-600">Maksimal 30 hari setiap kali menekan tombol. Untuk lebih panjang, tekan berulang atau hubungi administrator.</p>
            @if($syncRun)
                <div id="sync-run" data-url="{{ route('report.analysis.sync-status', $syncRun->id) }}" data-active="{{ $syncRun->active_key ? '1' : '0' }}" class="mt-3 rounded border border-gray-200 bg-gray-50 p-3 text-sm" role="status" aria-live="polite">
                    <p>Pengambilan {{ $syncRun->from_date }} s/d {{ $syncRun->to_date }} · <span id="sync-state">{{ ['queued' => 'Menunggu giliran', 'running' => 'Sedang mengambil data', 'done' => 'Selesai', 'partial' => 'Selesai, sebagian belum berhasil', 'failed' => 'Berhenti; periksa keterangan'][$syncRun->status] ?? $syncRun->status }}</span></p>
                    <p id="sync-message" class="mt-1">{{ $syncRun->message }}</p>
                    <progress id="sync-progress" class="mt-2 w-full" value="{{ $syncRun->processed_documents }}" max="{{ (\Carbon\Carbon::parse($syncRun->from_date)->diffInDays(\Carbon\Carbon::parse($syncRun->to_date)) + 1) * 4 }}"></progress>
                    <p class="mt-1 text-xs text-gray-600">Progres menghitung laporan yang diperiksa, termasuk yang gagal. Hasil di bawah membedakan berhasil/gagal. Bila masih menunggu, worker mungkin sedang tidak berjalan.</p>
                </div>
            @endif
        </details>
    @endcan

    @php $sr = $syncRun && !$syncRun->active_key ? json_decode($syncRun->result ?? 'null', true) : null; @endphp
    @if($sr)
        <details id="sync-results" class="rounded border border-green-300 bg-white p-5" @if($syncRun->status === 'failed' || $sr['total_failed'] > 0) open @endif>
            <summary id="sync-result-title" class="cursor-pointer text-lg font-bold">Hasil Pengambilan Data · {{ $sr['total_new'] }} baru · {{ $sr['total_failed'] }} gagal</summary>
            <p class="mt-1 text-sm text-gray-600">
                Periode {{ \Carbon\Carbon::parse($sr['from'])->translatedFormat('d M Y') }} – {{ \Carbon\Carbon::parse($sr['to'])->translatedFormat('d M Y') }} ({{ $sr['days'] }} hari).
                @if($sr['total_failed'] > 0)<span class="font-semibold text-red-700">Sebagian gagal ({{ $sr['total_failed'] }}).</span>@endif
            </p>
            @if($syncRun->status === 'failed')<p class="mt-2 text-sm text-red-700">Proses berhenti sebelum seluruh rentang selesai. Hasil ini hanya mencakup {{ $syncRun->completed_days }} hari yang selesai diperiksa; laporan yang sempat tersimpan pada hari berikutnya belum tercakup dalam penghitung ini.</p>@endif
            <div class="mt-3 overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="border-b bg-gray-50">
                        <tr><th class="p-2">Jenis Laporan</th><th class="p-2 text-right">Data Ditarik</th><th class="p-2 text-right">Baru</th><th class="p-2 text-right">Diperbarui</th><th class="p-2 text-right">Tetap Sama</th><th class="p-2 text-right">Dilewati @include('pages.partials.maritime_info', ['label' => 'dilewati', 'text' => 'Laporan dari server yang tidak disimpan sebagai baris sendiri. Laporan harian: dikirim lebih dari sekali untuk kapal dan tanggal yang sama (yang dipakai versi terbaru; versi lain tetap tersimpan di data mentahnya), atau tanpa kode kapal. Laporan tiba/berangkat: isian wajib (kode kapal, pelabuhan, atau tanggal/jam) kosong atau tidak terbaca.'])</th><th class="p-2">Keterangan</th></tr>
                    </thead>
                    <tbody>
                        @foreach($sr['documents'] as $doc)
                            <tr class="border-b">
                                <td class="p-2 font-semibold">{{ $doc['label'] }}</td>
                                <td class="p-2 text-right">{{ number_format($doc['fetched'], 0, ',', '.') }}</td>
                                <td class="p-2 text-right font-semibold text-green-700">{{ number_format($doc['new'], 0, ',', '.') }}</td>
                                <td class="p-2 text-right">{{ number_format($doc['updated'], 0, ',', '.') }}</td>
                                <td class="p-2 text-right">{{ number_format($doc['unchanged'], 0, ',', '.') }}</td>
                                <td class="p-2 text-right">{{ number_format($doc['skipped'], 0, ',', '.') }}</td>
                                <td class="p-2 text-sm text-gray-600">{{ $doc['error'] ?? 'Berhasil' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-2 bg-gray-50 font-semibold">
                        <tr><td class="p-2">Total</td><td class="p-2 text-right">{{ number_format($sr['total_fetched'], 0, ',', '.') }}</td><td class="p-2 text-right">{{ number_format($sr['total_new'], 0, ',', '.') }}</td><td class="p-2 text-right">{{ number_format($sr['total_updated'], 0, ',', '.') }}</td><td class="p-2 text-right">{{ number_format($sr['total_unchanged'], 0, ',', '.') }}</td><td class="p-2 text-right">{{ number_format($sr['total_skipped'], 0, ',', '.') }}</td><td></td></tr>
                    </tfoot>
                </table>
            </div>
            <p class="mt-2 text-xs text-gray-600">"Baru" = data yang belum pernah tersimpan. "Diperbarui" = isi laporan direvisi. "Tetap sama" = data sudah sesuai, tidak ada perubahan. "Dilewati" = laporan harian yang dikirim lebih dari sekali untuk kapal dan tanggal yang sama (yang dipakai versi terbaru; versi lain tetap tersimpan di data mentahnya), laporan tanpa kode kapal, atau laporan tiba/berangkat yang isian wajibnya (kode kapal, pelabuhan, tanggal/jam) kosong.</p>
        </details>
    @endif

    <details id="analysis-glossary" class="rounded border border-gray-200 bg-white p-5">
        <summary class="cursor-pointer text-lg font-bold">Arti istilah</summary>
        <dl class="mt-4 grid gap-4 text-sm md:grid-cols-2">
            @foreach([
                'Pelayaran' => 'Satu kali kapal berlayar dari satu pelabuhan ke pelabuhan berikutnya, misalnya Surabaya → Makassar. Disusun dari laporan siang di laut yang berurutan dengan rute yang sama. Bila nama asal atau tujuan ditulis berbeda di tengah jalan, laporannya tetap satu pelayaran selama sisa jarak ke tujuan menyambung.',
                'Hari di laut' => 'Jumlah laporan siang di laut (At Sea) pada satu pelayaran. Satu laporan dihitung satu hari, walaupun hari pertama dan terakhir biasanya tidak penuh 24 jam.',
                'Jam laporan At Sea' => 'Jumlah steam_time yang layak dari laporan dalam periode. Tidak ditambah asumsi jam laporan atau waktu sampai Arrival; bukan total jam perjalanan.',
                'Nilai tengah (median)' => 'Angka di tengah setelah semua pelayaran diurutkan. Contoh 10, 11, 100: rata-ratanya 40, nilai tengahnya 11. Nilai tengah tidak ikut terseret satu angka yang sangat besar.',
                'NM / mil laut' => 'Satuan jarak pelayaran. 1 NM = 1,852 km.',
                'Knot' => 'Satuan kecepatan: 1 knot = 1 NM per jam. Misalnya 240 NM dalam 24 jam = 10 knot.',
                'Empat jenis laporan' => 'Departure dibuat saat berangkat, At Sea setiap siang selama di laut, Arrival saat tiba, In Port setiap siang selama di pelabuhan. Keempatnya bersambung dan tidak boleh dijumlahkan begitu saja.',
                'ROB / sisa stok' => 'Bahan bakar yang masih ada di kapal saat diukur. Bukan BBM yang sudah dipakai dan bukan catatan pembelian.',
                'MFO dan HSD' => 'Dua jenis bahan bakar yang dicatat terpisah. HSD adalah solar. MFO nol bisa wajar, tergantung mesin kapal.',
                'M/E dan A/E' => 'M/E adalah mesin utama penggerak kapal. A/E adalah mesin bantu, misalnya pembangkit listrik.',
                'Manuver' => 'Gerakan kapal saat berangkat, mendekat pelabuhan, atau bersandar.',
                'Versi terbaru' => 'Isian terakhir untuk kapal, tanggal, dan kondisi yang sama menggantikan versi sebelumnya. Versi lama tetap tersimpan dan tidak dijumlahkan.',
            ] as $term => $meaning)
                <div class="rounded border border-gray-200 p-3"><dt class="font-semibold">{{ $term }}</dt><dd class="mt-1 leading-relaxed text-gray-600">{{ $meaning }}</dd></div>
            @endforeach
        </dl>
    </details>
</div>
@include('pages.partials.maritime_page_styles')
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
                text.textContent = 'Status koneksi tidak dapat diperiksa. Periksa wifi atau VPN perusahaan.';
            });
        }
        check();
        setInterval(check, 60000);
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
            axios.get(run.dataset.url, {timeout: 10000}).then(function (response) {
                var status = response.data;
                var stateLabels = {queued: 'Menunggu giliran', running: 'Sedang mengambil data', done: 'Selesai', partial: 'Selesai, sebagian belum berhasil', failed: 'Berhenti; periksa keterangan'};
                document.getElementById('sync-state').textContent = stateLabels[status.status] || status.status;
                document.getElementById('sync-message').textContent = status.message;
                document.getElementById('sync-progress').value = status.processed;
                if (['done', 'partial', 'failed'].includes(status.status)) {
                    window.location.reload();
                } else {
                    setTimeout(poll, 4000);
                }
            }).catch(function () {
                document.getElementById('sync-message').textContent = 'Progres belum dapat diperiksa. Mencoba lagi; jangan kirim ulang dulu.';
                setTimeout(poll, 10000);
            });
        };
        poll();
    }
})();
</script>
@endsection
