@extends('layouts.app')

@section('title', 'Analisis Laporan Maritim')

@section('content')
@php
    $fmt = static fn ($value, $decimals = 1) => $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
    // Laju BBM: total tebal, rincian MFO · HSD kecil. Fungsi, bukan partial, karena dipakai ratusan kali per halaman.
    $rateCell = static fn (array $rate, int $decimals) => new \Illuminate\Support\HtmlString($rate['total'] === null ? '<span class="text-gray-400">—</span>'
        : '<strong class="tabular-nums">'.e($fmt($rate['total'], $decimals)).'</strong><span class="block text-xs text-gray-500 tabular-nums">MFO '
            .e($fmt($rate['mfo'], $decimals)).' · HSD '.e($fmt($rate['hsd'], $decimals)).'</span>');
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
        $missing = $all > $count ? '; '.($all - $count).' '.$others.' belum punya angka ini' : '';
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
@endphp
<div id="maritime-analysis" class="mx-auto max-w-7xl space-y-5 text-gray-800">
    <header class="border-b border-gray-300 pb-4">
        <h1 class="text-2xl font-bold text-gray-900">Analisis Laporan Maritim</h1>
        @unless($vesselId)<p class="mt-1 text-sm text-gray-600">Pilih fleet dan kapal untuk melihat rute, hari di laut, kecepatan, dan BBM-nya.</p>@endunless
    </header>

    @include('pages.partials.maritime_nav')

    <form method="GET" action="{{ route('report.analysis') }}" class="grid grid-cols-2 gap-4 rounded border border-gray-200 bg-white p-5 md:grid-cols-3">
        @if($vesselId)<input type="hidden" name="vessel_id" value="{{ $vesselId }}">@endif
        @if($fleetFilter)<input type="hidden" name="fleet" value="{{ $fleetFilter }}">@endif
        <label class="block text-sm font-semibold">Dari tanggal
            <input type="date" name="start_date" value="{{ $start }}" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
        </label>
        <label class="block text-sm font-semibold">Sampai tanggal
            <input type="date" name="end_date" value="{{ $end }}" required class="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base">
        </label>
        <div class="col-span-2 flex items-end md:col-span-1"><button type="submit" class="w-full rounded bg-red-700 px-4 py-2 text-base font-semibold text-white hover:bg-red-800">Tampilkan</button></div>
    </form>

    @if($errors->any())
        <p class="rounded border border-red-300 bg-white p-3 text-red-700">{{ $errors->first() }}</p>
    @endif

    <details class="rounded border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700">
        <summary class="cursor-pointer"><strong>Semua angka dari laporan siang di laut (At Sea); 1 laporan = 1 hari.</strong> <span class="text-red-700 underline">Cara membaca</span></summary>
        <ul class="mt-2 list-disc space-y-1 pl-5 leading-relaxed">
            <li>Laporan berurutan dengan rute yang sama = satu pelayaran. Bila nama asal atau tujuan ditulis berbeda di tengah jalan, tetap satu pelayaran selama sisa jarak ke tujuan menyambung.</li>
            <li>Angka yang tidak sah tetap ditandai di Pemeriksaan data, tetapi tidak dipakai untuk kecepatan dan BBM. Kapal yang kurang dari 80% laporannya punya BBM dan jarak sah diberi tanda "data sah X%".</li>
            <li>Angka per rute dan per kapal memakai nilai tengah, supaya satu isian yang keliru tidak menggeser hasil: kecepatan dari semua pelayaran, sedangkan hari, jarak, dan BBM per pelayaran dari pelayaran yang lengkap (BBM hanya dari pelayaran yang semua BBM-nya sah).</li>
            <li>BBM per NM dan per 24 jam = total BBM ÷ total jarak atau jam dari laporan yang angkanya sah; MFO dan HSD dirinci di bawahnya.</li>
            <li>Tekan tanda (i) atau Cara hitung untuk melihat rumus dan angka asalnya.</li>
        </ul>
    </details>

    @if($vessel === null)
        @php
            $fleetLabel = static fn (string $code) => $code === 'tanpa' ? 'Tanpa fleet' : 'Fleet '.$code;
            $groups = collect($fleet)->groupBy(fn ($row) => $row['fleet'] ?? 'tanpa');
            $maxDays = max(1, (int) collect($fleet)->max('sea_days'));
        @endphp
        <nav aria-label="Pilih fleet" class="flex flex-wrap items-center gap-2 text-sm">
            <span class="font-semibold text-gray-700">Fleet:</span>
            @foreach(array_merge([null], $fleetCodes) as $code)
                <a href="{{ route('report.analysis', $period + array_filter(['fleet' => $code])) }}" @if($fleetFilter === $code) aria-current="page" @endif
                   class="inline-flex min-h-[36px] items-center rounded-full border px-3 {{ $fleetFilter === $code ? 'border-red-700 bg-red-700 font-semibold text-white' : 'border-gray-300 bg-white text-gray-800 hover:border-red-700' }}">{{ $code === null ? 'Semua' : ($code === 'tanpa' ? 'Tanpa fleet' : $code) }}</a>
            @endforeach
        </nav>
        <section class="rounded border border-gray-200 bg-white p-5" aria-labelledby="fleet-title">
            <h2 id="fleet-title" class="text-lg font-bold">{{ $fleetFilter ? $fleetLabel($fleetFilter) : 'Semua kapal' }} · {{ $day($start) }} – {{ $day($end) }}</h2>
            <p class="mt-1 text-sm text-gray-600">Tekan nama kapal untuk membuka rutenya. Bukan peringkat: ukuran dan mesin kapal berbeda.</p>
            @if($fleet === [])
                <p class="mt-4 text-sm text-gray-600">{{ $fleetFilter ? 'Belum ada laporan di laut untuk fleet ini pada tanggal ini.' : 'Belum ada laporan di laut pada tanggal ini.' }}</p>
            @else
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full min-w-[900px] text-left text-sm">
                        <thead class="border-b bg-gray-50 align-bottom">
                            <tr>
                                <th class="p-2">Kapal</th>
                                <th class="p-2 text-right">Hari di laut @include('pages.partials.maritime_info', ['label' => 'hari di laut', 'text' => 'Jumlah laporan siang di laut pada tanggal yang dipilih; 1 laporan = 1 hari. Batang membandingkan dengan kapal yang hari di lautnya terbanyak di daftar ini.'])</th>
                                <th class="p-2 text-right">Pelayaran</th>
                                <th class="p-2 text-right">Kecepatan (knot) @include('pages.partials.maritime_info', ['label' => 'kecepatan', 'text' => 'Nilai tengah kecepatan semua pelayaran kapal itu. Kecepatan satu pelayaran = rata-rata speed tertulis yang lolos pemeriksaan.'])</th>
                                <th class="p-2 text-right">BBM per NM (L) @include('pages.partials.maritime_info', ['label' => 'BBM per NM', 'text' => 'Total BBM ÷ total jarak, dari laporan yang BBM dan jaraknya sah. Di bawahnya rincian MFO dan HSD.'])</th>
                                <th class="p-2 text-right">BBM per 24 jam layar (L) @include('pages.partials.maritime_info', ['label' => 'BBM per 24 jam layar', 'text' => 'Total BBM ÷ total jam layar × 24, dari laporan yang BBM dan jamnya sah.'])</th>
                                <th class="p-2 text-right">BBM per hari di laut (L) @include('pages.partials.maritime_info', ['label' => 'BBM per hari di laut', 'text' => 'Total BBM ÷ jumlah laporan (1 laporan = 1 hari). Biasanya lebih rendah dari per 24 jam karena hari pertama dan terakhir pelayaran tidak penuh.'])</th>
                            </tr>
                        </thead>
                        @foreach([...\App\Services\VesselPassages::FLEETS, 'tanpa'] as $code)
                            @continue(! isset($groups[$code]))
                            <tbody>
                                <tr class="border-b bg-gray-100"><th colspan="7" scope="colgroup" class="p-2 text-left font-bold">{{ $fleetLabel($code) }} · {{ count($groups[$code]) }} kapal</th></tr>
                                @foreach($groups[$code] as $row)
                                    @php $coverage = $row['rates']['coverage']; @endphp
                                    <tr class="border-b align-top hover:bg-gray-50">
                                        <th scope="row" class="p-2 font-normal"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis', ['vessel_id' => $row['id']] + $period + array_filter(['fleet' => $fleetFilter])) }}">{{ $row['name'] }}</a> <span class="text-gray-500">({{ $row['id'] }})</span>
                                            @unless($row['in_master'])<span class="block text-xs text-gray-500">belum ada di daftar kapal</span>@endunless
                                            @if($coverage['reports'] > 0 && $coverage['valid'] < 0.8 * $coverage['reports'])<span class="block text-xs font-semibold text-amber-800">data sah {{ round(100 * $coverage['valid'] / $coverage['reports']) }}%</span>@endif</th>
                                        <td class="p-2"><div class="flex items-center justify-end gap-2"><span aria-hidden="true" class="inline-block h-2 w-20 rounded bg-gray-100"><span class="block h-2 rounded bg-red-700" style="width: {{ round(100 * $row['sea_days'] / $maxDays) }}%"></span></span><span class="w-10 text-right font-semibold tabular-nums">{{ $fmt($row['sea_days'], 0) }}</span></div></td>
                                        <td class="p-2 text-right tabular-nums">{{ $fmt($row['passages'], 0) }}</td>
                                        <td class="p-2 text-right tabular-nums">{{ $row['speed'] === null ? '—' : $fmt($row['speed']) }}</td>
                                        <td class="p-2 text-right">{{ $rateCell($row['rates']['per_nm'], 1) }}</td>
                                        <td class="p-2 text-right">{{ $rateCell($row['rates']['per_24h'], 0) }}</td>
                                        <td class="p-2 text-right">{{ $rateCell($row['rates']['per_day'], 0) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
            @endif
        </section>
    @else
        @php
            $h = $vessel['headline'];
            $latest = $vessel['latest'];
            $whole = static fn ($value) => $value === null ? '—' : $fmt($value, $value == floor($value) ? 0 : 1);
            $coverage = $h['rates']['coverage'];
            $lowData = $coverage['reports'] > 0 && $coverage['valid'] < 0.8 * $coverage['reports'];
            $card = 'rounded border border-gray-200 bg-white p-4';
            // Tanda (i) yang sama di setiap rute cukup dirender sekali.
            $infoCache = [];
            $info = function (string $label, string $text) use (&$infoCache) {
                return $infoCache[$label."|".$text] ??= view('pages.partials.maritime_info', compact('label', 'text'))->render();
            };
        @endphp
        <section aria-labelledby="vessel-title">
            <h2 id="vessel-title" class="text-xl font-bold">{{ $vessels[$vesselId] ?? $vesselId }} ({{ $vesselId }}) · {{ $day($start) }} – {{ $day($end) }}</h2>
            <p class="mt-1 text-sm text-gray-700"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis', $period + array_filter(['fleet' => $fleetFilter])) }}">← Semua kapal</a> · {{ $vessel['fleet'] ? 'Fleet '.$vessel['fleet'] : 'Tanpa fleet' }}</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div class="{{ $card }}"><p class="text-sm text-gray-600">Pelayaran</p><p class="mt-1 text-3xl font-bold tabular-nums">{{ $fmt($h['passages'], 0) }}</p><p class="text-xs text-gray-600">di {{ $fmt($h['routes'], 0) }} rute{{ $h['complete_passages'] < $h['passages'] ? ' · '.$h['complete_passages'].' lengkap' : '' }}</p></div>
                <div class="{{ $card }}"><p class="text-sm text-gray-600">Hari di laut</p><p class="mt-1 text-3xl font-bold tabular-nums">{{ $fmt($h['sea_days'], 0) }}</p></div>
                <div class="{{ $card }}"><p class="text-sm text-gray-600">Jam berlayar {!! $info('jam berlayar', 'Jumlah jam layar (steam time) di laporan siang. Belum termasuk waktu dari laporan siang terakhir sampai tiba.') !!}</p><p class="mt-1 text-3xl font-bold tabular-nums">{{ $h['sea_hours'] === null ? '—' : $fmt($h['sea_hours']) }}</p>@if($h['sea_hours'] === null)<p class="text-xs text-gray-600">{{ 'belum bisa dijumlahkan'.($h['hours_used_rows'] ? '; yang bisa '.$fmt($h['sea_hours_known']).' jam ('.$h['hours_used_rows'].' dari '.$h['sea_days'].' laporan)' : '') }}</p>@endif</div>
                <div class="{{ $card }}"><p class="text-sm text-gray-600">Kecepatan</p><p class="mt-1 text-3xl font-bold tabular-nums">{{ $h['speed'] === null ? '—' : $fmt($h['speed']) }} @if($h['speed'] !== null)<span class="text-base font-semibold">knot</span>@endif</p><p class="text-xs text-gray-600">{{ $h['speed'] === null ? 'belum ada kecepatan sah' : 'nilai tengah dari '.count($h['speed_values']).' pelayaran' }}</p></div>
                <div class="{{ $card }}"><p class="text-sm text-gray-600">BBM per NM (L) {!! $info('BBM per NM', 'Total BBM ÷ total jarak, dari laporan yang BBM dan jaraknya sah. Di bawahnya rincian MFO dan HSD.') !!}</p><div class="mt-1 text-3xl font-bold">{{ $rateCell($h['rates']['per_nm'], 1) }}</div>@if($lowData)<p class="text-xs font-semibold text-amber-800">data sah {{ round(100 * $coverage['valid'] / $coverage['reports']) }}%</p>@endif</div>
                <div class="{{ $card }}"><p class="text-sm text-gray-600">BBM per 24 jam layar (L) {!! $info('BBM per 24 jam layar', 'Total BBM ÷ total jam layar × 24. Per hari di laut = total BBM ÷ jumlah laporan; lebih rendah karena hari pertama dan terakhir tidak penuh.') !!}</p><div class="mt-1 text-3xl font-bold">{{ $rateCell($h['rates']['per_24h'], 0) }}</div><p class="text-xs text-gray-600">per hari di laut: {{ $fmt($h['rates']['per_day']['total'], 0) }} L</p></div>
            </div>
            <details class="mt-3 rounded border border-gray-200 bg-white p-3 text-sm" data-calc="vessel">
                <summary class="cursor-pointer font-semibold text-red-700">Cara hitung angka di atas</summary>
                <ul class="mt-2 space-y-2 leading-relaxed text-gray-700">
                    <li><strong>Pelayaran {{ $fmt($h['passages'], 0) }}</strong>: laporan siang di laut yang berurutan dengan rute sama digabung menjadi satu pelayaran. {{ $h['complete_passages'] }} di antaranya lengkap (tidak terpotong tanggal kosong atau batas tanggal pilihan) dan dipakai untuk nilai tengah hari, jarak, dan BBM per pelayaran.</li>
                    <li><strong>Hari di laut {{ $fmt($h['sea_days'], 0) }}</strong> = jumlah laporan siang di laut pada tanggal yang dipilih; satu laporan dihitung satu hari.</li>
                    <li><strong>Jam berlayar</strong> = jumlah jam layar (steam time) pada laporan siang{{ $h['sea_hours'] !== null ? ': '.$fmt($h['sea_hours']).' jam dari '.$h['hours_used_rows'].' laporan.' : '. Belum bisa dijumlahkan karena '.($h['sea_days'] - $h['hours_used_rows']).' dari '.$h['sea_days'].' laporan tidak bisa dijumlahkan (jam lebih dari 25, kumulatif, kosong, negatif, atau jarak ÷ jam mustahil); alasannya ada di "Cara hitung" tiap pelayaran.' }}</li>
                    <li>@if($h['speed_values'] === [])
                            <strong>Kecepatan</strong> belum tersedia karena belum ada pelayaran yang punya kecepatan sah.
                        @else
                            <strong>Kecepatan {{ $fmt($h['speed'], 2) }} knot</strong> = nilai tengah kecepatan {{ count($h['speed_values']) }} pelayaran: {{ $middle($h['speed_values']) }}{{ $h['passages'] > count($h['speed_values']) ? '; '.($h['passages'] - count($h['speed_values'])).' pelayaran lain belum punya kecepatan sah' : '' }}.
                        @endif
                        Kecepatan tiap pelayaran = rata-rata speed yang ditulis kru pada laporan yang lolos pemeriksaan.
                        Jam dan jarak tiap pelayaran ada di tabel rute di bawah: buka rutenya, lalu Cara hitung pada pelayaran itu.</li>
                    @include('pages.partials.maritime_rate_calc', ['rates' => $h['rates']])
                </ul>
            </details>
            @if($latest !== [])
                <p class="mt-3 text-sm text-gray-700">Laporan terakhir <strong>{{ $day($latest[0]->report_date) }}</strong>:
                    @foreach($latest as $report)
                        {{ $report->session_type === 'sea' ? 'di laut, '.$report->departure.' → '.$report->destination : 'di pelabuhan'.($report->position ? ', '.$report->position : '') }}
                        (sisa stok MFO {{ $fmt($report->rob_mfo, 0) }} L · HSD {{ $fmt($report->rob_hsd, 0) }} L){{ $loop->last ? '.' : ';' }}
                    @endforeach
                    @if(count($latest) > 1)<span class="block text-xs text-gray-500">Dua laporan bertanggal sama; jam pembuatannya tidak tercatat, jadi urutannya tidak diketahui.</span>@endif
                </p>
            @endif
            @if($h['incomplete'] > 0)
                <p class="mt-2 text-sm text-gray-700">{{ $fmt($h['incomplete'], 0) }} pelayaran terpotong (ada tanggal tanpa laporan atau melewati batas tanggal pilihan): tidak ikut nilai tengah hari, jarak, dan BBM per pelayaran.</p>
            @endif
            @if($h['noted_rows'] > 0)
                <p class="mt-2 text-sm text-gray-700">{{ $fmt($h['noted_rows'], 0) }} laporan harian punya catatan{{ $h['excluded_rows'] ? '; '.$fmt($h['excluded_rows'], 0).' tidak ikut rata-rata kecepatan' : '' }}. <a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vesselId] + $period) }}">Lihat resume anomali</a></p>
            @endif
        </section>

        <section id="rute" class="rounded border border-gray-200 bg-white p-5" aria-labelledby="routes-title">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="routes-title" class="text-lg font-bold">Rute yang dilayari</h2>
                    <p class="mt-1 text-sm text-gray-600">Tekan rute untuk melihat rinciannya.</p>
                </div>
                <form method="GET" action="{{ route('report.analysis') }}#rute" class="flex flex-wrap items-end gap-2" aria-label="Simulasi kecepatan">
                    <input type="hidden" name="vessel_id" value="{{ $vesselId }}">
                    <input type="hidden" name="start_date" value="{{ $start }}">
                    <input type="hidden" name="end_date" value="{{ $end }}">
                    @if($fleetFilter)<input type="hidden" name="fleet" value="{{ $fleetFilter }}">@endif
                    <label class="text-sm font-semibold">Simulasi kecepatan (knot)
                        <input type="number" name="sim_speed" step="0.1" min="1" max="25" required value="{{ $sim['sim_speed'] ?? '' }}"
                            placeholder="{{ $simNormal ? 'normal '.$fmt($simNormal['speed']) : '' }}" class="mt-1 block w-36 rounded border border-gray-300 px-3 py-2 text-base">
                    </label>
                    <button type="submit" class="rounded bg-red-700 px-4 py-2 text-base font-semibold text-white hover:bg-red-800">Hitung</button>
                    {!! $info('simulasi kecepatan', 'Perkiraan dengan rumus baling-baling: BBM mesin utama normal kapal ini dikali (kecepatan ÷ kecepatan normal)³, BBM mesin lain tetap. Titik normal dari laporan berlayar penuh yang sah pada tanggal yang dipilih (minimal 5). Hari yang kebetulan cepat tidak dipakai sebagai patokan, karena di laporan mesin banyak kapal ditulis pada setelan tetap dan kecepatannya naik karena arus.') !!}
                </form>
            </div>
            @if($simulation)
                <div class="mt-3 rounded border border-gray-200 bg-gray-50 p-3 text-sm" data-simulation="{{ $simulation['status'] }}">
                    @if($simulation['status'] === 'none')
                        <p>Riwayat belum cukup untuk simulasi: {{ $simulation['steady_reports'] }} laporan berlayar penuh yang sah, perlu {{ \App\Services\SpeedFuelSimulation::MIN_REPORTS }}. Perlebar tanggal untuk menambah riwayat.</p>
                    @else
                        @php $normal = $simulation['normal']; $meNormal = $normal['me_mfo'] + $normal['me_hsd']; $otherNormal = $normal['other_mfo'] + $normal['other_hsd']; @endphp
                        <p><strong>Perkiraan pada {{ $fmt($simulation['speed']) }} knot:</strong> {{ $fmt($simulation['per_hour']['total'], 0) }} L/jam
                            ({{ $fmt($simulation['per_24h']['total'], 0) }} L per 24 jam · MFO {{ $fmt($simulation['per_24h']['mfo'], 0) }} · HSD {{ $fmt($simulation['per_24h']['hsd'], 0) }}) · {{ $fmt($simulation['per_nm']['total']) }} L per NM.
                            <span class="text-gray-600">Titik normal: normal {{ $fmt($normal['speed']) }} knot, {{ $fmt($meNormal + $otherNormal, 0) }} L/jam, dari {{ $normal['reports'] }} laporan.</span></p>
                        @if($simulation['far'])<p class="mt-1 font-semibold text-amber-800">Kecepatan ini jauh dari kecepatan normal ({{ $fmt($normal['speed']) }} knot); perkiraan kurang bisa dipercaya.</p>@endif
                        <details class="mt-1 text-xs text-gray-700" data-calc="simulation">
                            <summary class="cursor-pointer font-semibold text-red-700">Cara hitung perkiraan</summary>
                            <ul class="mt-1 list-disc space-y-1 pl-5">
                                <li>BBM mesin utama: {{ $fmt($meNormal, 1) }} L/jam pada {{ $fmt($normal['speed']) }} knot × ({{ $fmt($simulation['speed']) }} ÷ {{ $fmt($normal['speed']) }})³ = {{ $fmt($meNormal * $simulation['factor'], 1) }} L/jam.</li>
                                <li>BBM mesin bantu, boiler, dan genset tetap {{ $fmt($otherNormal, 1) }} L/jam. Total {{ $fmt($simulation['per_hour']['total'], 1) }} L/jam.</li>
                                <li>Tiap rute: lama = jarak per pelayaran ÷ {{ $fmt($simulation['speed']) }} knot; BBM = BBM per jam × lama.</li>
                                <li>Ini perkiraan rumus, bukan hasil ukur. Makin jauh dari kecepatan normal, makin kurang pasti.</li>
                                <li>Uji pada data Okt 2025–Okt 2026: bila titik normal diambil dari bulan lain, perkiraan pada 1 knot di atas normal bergeser sekitar 11% (1 dari 10 kapal sampai 37%), karena speed laporan ikut naik-turun oleh arus dan musim walau BBM per jamnya hampir sama. Pakai sebagai kisaran, bukan angka pasti.</li>
                            </ul>
                        </details>
                    @endif
                </div>
            @endif
            @if($vessel['routes'] === [])
                <p class="mt-4 text-sm text-gray-600">Belum ada pelayaran dari laporan di laut pada tanggal tersebut.{{ $h['short_trips'] ? ' Ada '.$h['short_trips'].' perjalanan pendek tanpa laporan siang di bagian "Data pendukung" di bawah.' : '' }}</p>
            @else
                @php $columns = 'grid grid-cols-[minmax(11rem,2fr)_repeat(9,minmax(5.25rem,1fr))] items-baseline gap-3'; @endphp
                <div class="mt-4 overflow-x-auto"><div class="min-w-[1180px]">
                    <div class="{{ $columns }} border-b bg-gray-50 p-2 text-sm font-semibold">
                        <span>Rute</span><span class="text-right">Pelayaran</span><span class="text-right">Total hari di laut</span>
                        <span class="text-right">Hari per pelayaran* {!! $info('kolom bertanda bintang', 'Kolom bertanda * adalah nilai tengah. Hari, jarak, dan BBM per pelayaran dari pelayaran lengkap (BBM hanya dari pelayaran yang semua BBM-nya sah); total hari di laut menjumlahkan semua pelayaran.') !!}</span>
                        <span class="text-right">Kecepatan* (knot) {!! $info('kecepatan rute', 'Nilai tengah kecepatan semua pelayaran rute ini, termasuk yang terpotong. Angka kecil: pelayaran paling lambat–paling cepat.') !!}</span>
                        <span class="text-right">Jarak per pelayaran* (NM)</span><span class="text-right">BBM per pelayaran* (L)</span>
                        <span class="text-right">BBM per NM (L) {!! $info('BBM per NM rute', 'Total BBM ÷ total jarak semua pelayaran rute ini, dari laporan yang BBM dan jaraknya sah.') !!}</span>
                        <span class="text-right">BBM per 24 jam layar (L) {!! $info('BBM per 24 jam layar rute', 'Total BBM ÷ total jam layar × 24, dari laporan yang BBM dan jamnya sah.') !!}</span>
                        <span class="text-right">BBM per hari di laut (L) {!! $info('BBM per hari di laut rute', 'Total BBM ÷ jumlah laporan (1 laporan = 1 hari).') !!}</span>
                    </div>
                    @foreach($vessel['routes'] as $route)
                        @php $eligible = collect($route['items'])->where('median_eligible', true); @endphp
                        <details class="border-b" data-route="{{ $route['origin'] }}|{{ $route['destination'] }}">
                            <summary class="{{ $columns }} cursor-pointer p-2 text-sm tabular-nums hover:bg-gray-50">
                                <span class="font-semibold text-red-700">{{ $route['origin'] ?: 'asal tidak tertulis' }} → {{ $route['destination'] ?: 'tujuan tidak tertulis' }}</span>
                                <span class="text-right">{{ $fmt($route['passages'], 0) }}@if($route['complete_passages'] < $route['passages'])<span class="block text-xs text-gray-500">{{ $route['complete_passages'] }} lengkap</span>@endif</span>
                                <span class="text-right font-semibold">{{ $fmt($route['sea_days'], 0) }}</span>
                                <span class="text-right">{{ $whole($route['days_median']) }}</span>
                                <span class="text-right"><strong>{{ $route['speed_median'] === null ? '—' : $fmt($route['speed_median']) }}</strong>@if($route['speed_min'] !== null && $route['speed_min'] !== $route['speed_max'])<span class="block text-xs text-gray-500">{{ $fmt($route['speed_min']) }}–{{ $fmt($route['speed_max']) }}</span>@endif</span>
                                <span class="text-right">{{ $fmt($route['distance_median'], 0) }}</span>
                                <span class="text-right">{{ $fmt($route['fuel_median'], 0) }}</span>
                                <span class="text-right">{{ $rateCell($route['rates']['per_nm'], 1) }}</span>
                                <span class="text-right">{{ $rateCell($route['rates']['per_24h'], 0) }}</span>
                                <span class="text-right">{{ $rateCell($route['rates']['per_day'], 0) }}</span>
                                @if($simulation && $simulation['status'] === 'ok')
                                    @php $trip = $simulation['routes'][$route['origin'].'|'.$route['destination']] ?? null; @endphp
                                    <span class="col-span-full text-xs font-normal text-gray-700" data-simulation-route>↳ {{ $fmt($simulation['speed']) }} knot:
                                        @if($trip){{ $fmt($trip['nm'], 0) }} NM → {{ $fmt($trip['hours']) }} jam ({{ $fmt($trip['days']) }} hari) · BBM ±{{ $fmt($trip['total'], 0) }} L (MFO {{ $fmt($trip['mfo'], 0) }} · HSD {{ $fmt($trip['hsd'], 0) }})
                                        @else jarak belum ada (belum ada pelayaran lengkap)@endif</span>
                                @endif
                            </summary>
                            <div class="bg-gray-50 p-3">
                                <details class="mb-3 rounded border border-gray-200 bg-white p-3 text-xs" data-calc="route">
                                    <summary class="cursor-pointer font-semibold text-red-700">Cara hitung rute ini</summary>
                                    <ul class="mt-2 space-y-2 leading-relaxed text-gray-700">
                                        <li><strong>Total hari di laut {{ $fmt($route['sea_days'], 0) }}</strong> = {{ count($route['items']) <= 8 ? $terms(array_column($route['items'], 'days'), 0).' (hari di laut tiap pelayaran pada rute ini)' : 'hari di laut '.count($route['items']).' pelayaran pada rute ini dijumlahkan (angkanya di tabel di bawah)' }}.</li>
                                        <li><strong>Kecepatan*</strong> = nilai tengah kecepatan semua pelayaran rute ini, termasuk yang terpotong: {{ $middle(array_column($route['items'], 'speed'), 2, 'pelayaran lain') }}.</li>
                                        <li>@if($route['complete_passages'] === 0)
                                                <strong>Belum ada pelayaran lengkap pada rute ini</strong>, jadi hari, jarak, dan BBM per pelayaran kosong (—).
                                            @elseif($route['complete_passages'] === 1)
                                                Hanya ada 1 pelayaran lengkap, jadi {{ $eligible->where('fuel_ok', true)->isEmpty() ? 'hari dan jarak' : 'hari, jarak, dan BBM' }} per pelayaran sama dengan angka pelayaran itu.
                                            @else
                                                <strong>Hari, jarak, dan BBM per pelayaran*</strong> adalah nilai tengah dari {{ $route['complete_passages'] }} pelayaran lengkap, supaya satu isian yang keliru tidak menggeser hasil:
                                                hari: {{ $middle($eligible->pluck('days')->all(), 0) }};
                                                jarak (NM): {{ $middle($eligible->pluck('distance')->all(), 1) }};
                                                BBM (L): {{ $middle($eligible->where('fuel_ok', true)->pluck('fuel')->all(), 0) }}.
                                                Tiap kolom diambil nilai tengahnya sendiri-sendiri, jadi angka dalam satu baris bisa berasal dari pelayaran yang berbeda.
                                            @endif</li>
                                        @if($route['complete_passages'] < $route['passages'])
                                            <li><strong>Tidak dipakai untuk nilai tengah hari, jarak, dan BBM:</strong>
                                                {{ collect($route['items'])->reject(fn ($passage) => $passage['median_eligible'])->map(fn ($passage) => $day($passage['start']).' ('.($passage['incomplete'] ? 'terpotong' : 'sisa jarak ke tujuan naik di tengah pelayaran').')')->implode(', ') }}.
                                                Hari di lautnya tetap masuk total hari di laut, dan kecepatannya tetap dipakai.</li>
                                        @endif
                                        @if($eligible->contains('fuel_ok', false))
                                            <li><strong>Tidak dipakai untuk nilai tengah BBM:</strong> {{ $eligible->reject(fn ($passage) => $passage['fuel_ok'])->map(fn ($passage) => $day($passage['start']))->implode(', ') }}, karena ada laporan yang BBM-nya tidak sah (lihat catatan laporannya). Hari dan jaraknya tetap dipakai.</li>
                                        @endif
                                        @include('pages.partials.maritime_rate_calc', ['rates' => $route['rates']])
                                    </ul>
                                </details>
                                <p class="mb-3 text-xs"><a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vesselId] + $period + ['route_key' => $route['origin'].'|'.$route['destination']]) }}">Lihat anomali rute ini</a></p>
                                <table class="w-full text-left text-sm">
                                    <thead class="border-b text-xs text-gray-600">
                                        <tr><th class="p-2">Pelayaran {!! $info('status pelayaran', 'lengkap = dipakai untuk semua nilai tengah. terpotong = ada tanggal tanpa laporan atau melewati batas tanggal pilihan; sisa jarak naik = mungkin dua pelayaran dengan nama rute sama. Keduanya tidak ikut nilai tengah hari, jarak, dan BBM, tetapi kecepatannya tetap dipakai. BBM tidak sah = ada laporan yang BBM-nya tidak sah; pelayaran itu hanya tidak ikut nilai tengah BBM.') !!}</th><th class="p-2 text-right">Hari di laut</th><th class="p-2 text-right">Jam berlayar</th><th class="p-2 text-right">Jarak (NM)</th><th class="p-2 text-right">Kecepatan (knot)</th><th class="p-2 text-right">BBM (L)</th></tr>
                                    </thead>
                                    <tbody>
                                        @foreach($route['items'] as $passage)
                                            <tr class="border-b bg-white align-top tabular-nums">
                                                <td class="p-2">{{ $day($passage['start']) }}@if($passage['end'] !== $passage['start']) – {{ $day($passage['end']) }}@endif
                                                    @if($passage['median_eligible'])<span data-passage-status="lengkap" class="ml-1 rounded bg-green-50 px-1.5 text-xs text-green-800">lengkap</span>@endif
                                                    @if($passage['incomplete'])<span data-passage-status="terpotong" class="ml-1 rounded bg-amber-50 px-1.5 text-xs text-amber-800">terpotong{{ $passage['missing_days'] ? ' · '.$passage['missing_days'].' tanggal kosong' : '' }}</span>@endif
                                                    @if($passage['distance_rise'])<span data-passage-status="sisa-jarak-naik" class="ml-1 rounded bg-amber-50 px-1.5 text-xs text-amber-800">sisa jarak naik</span>@endif
                                                    @unless($passage['fuel_ok'])<span data-passage-status="bbm-tidak-sah" class="ml-1 rounded bg-amber-50 px-1.5 text-xs text-amber-800">BBM tidak sah</span>@endunless</td>
                                                <td class="p-2 text-right font-semibold">{{ $passage['days'] }}</td>
                                                <td class="p-2 text-right">@if($passage['hours'] === null)<span class="text-xs text-gray-500">Belum bisa dijumlahkan{{ $passage['hours_used_rows'] ? '; yang bisa '.$fmt($passage['hours_known']).' ('.$passage['hours_used_rows'].' dari '.$passage['days'].' laporan)' : '' }}</span>@else{{ $fmt($passage['hours']) }}@endif</td>
                                                <td class="p-2 text-right">@if($passage['distance'] === null)<span class="text-xs text-gray-500">Belum bisa dijumlahkan{{ $passage['distance_used_rows'] ? '; yang bisa '.$fmt($passage['distance_known'], 0).' ('.$passage['distance_used_rows'].' dari '.$passage['days'].' laporan)' : '' }}</span>@else{{ $fmt($passage['distance'], 0) }}@endif</td>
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
            @endif
        </section>

        <details class="rounded border border-gray-200 bg-white p-5" data-support="vessel">
            <summary class="cursor-pointer text-lg font-bold">Data pendukung (bukan At Sea)</summary>
            <p class="mt-2 text-sm text-gray-600">Angka di atas hanya dari laporan siang di laut. Bagian ini dari dokumen lain (In Port dan laporan tiba) sebagai pembanding, dan tidak ditambahkan ke angka di atas.</p>
            <ul class="mt-3 space-y-2 text-sm text-gray-700">
                <li><strong>Hari di pelabuhan {{ $fmt($h['port_days'], 0) }}</strong> = jumlah tanggal yang punya laporan harian di pelabuhan (In Port).{{ $h['both_days'] > 0 ? ' '.$h['both_days'].' tanggal punya laporan di laut dan di pelabuhan, jadi terhitung di kedua tempat.' : '' }}</li>
                <li><strong>Laporan tiba:</strong> {{ $fmt($h['without_arrival'], 0) }} pelayaran belum punya laporan tiba di data.
                    @if($h['arrivals_not_shown'] > 0) {{ $fmt($h['arrivals_not_shown'], 0) }} laporan tiba belum bisa disambungkan ke pelayaran mana pun; <a class="font-semibold text-red-700 underline" href="{{ route('report.analysis.data', ['type' => 'voyage', 'vessel_id' => $vesselId] + $period) }}">lihat di data sumber</a>.@endif</li>
            </ul>
            @if($vessel['short_trips'] !== [])
                <h3 class="mt-4 font-bold">Perjalanan pendek tanpa laporan siang ({{ count($vessel['short_trips']) }})</h3>
                <p class="mt-1 text-xs text-gray-600">Tiba sebelum laporan siang pertama, jadi tidak ada laporan di laut di antara berangkat dan tiba (laporan siang dianggap pukul 12.00). Angkanya dari laporan berangkat dan tiba, tidak ikut jumlah pelayaran, hari di laut, atau nilai tengah.</p>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-sm tabular-nums">
                        <thead class="border-b text-xs text-gray-600"><tr><th class="p-2">Rute</th><th class="p-2">Berangkat – tiba</th><th class="p-2 text-right">Lama (jam)</th><th class="p-2 text-right">Jarak (NM)</th><th class="p-2 text-right">BBM laporan tiba (L)</th></tr></thead>
                        <tbody>
                            @foreach($vessel['short_trips'] as $trip)
                                <tr class="border-b"><td class="p-2">{{ $trip['origin'] }} → {{ $trip['destination'] }}</td>
                                    <td class="p-2">{{ $day($trip['start']) }} – <a class="text-red-700 underline" href="{{ route('report.analysis.voyage', $trip['arrival_id']) }}">{{ $day($trip['arrival_at']) }}</a></td>
                                    <td class="p-2 text-right">{{ $fmt($trip['arrival_hours']) }}</td>
                                    <td class="p-2 text-right">{{ $fmt($trip['arrival_distance'], 0) }}</td>
                                    <td class="p-2 text-right">{{ $fmt($trip['fuel_arrival'], 0) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </details>
    @endif
</div>
@include('pages.partials.maritime_page_styles')
@endsection
