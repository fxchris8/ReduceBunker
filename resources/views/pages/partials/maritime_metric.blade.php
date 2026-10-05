@php
    $number = fn ($value, $decimals = 2) => $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
    $params = request()->except('page', 'dataset');
    $h = $detail['headline'];
    $raw = $detail['raw'];
    $values = match ($detail['metric']) {
        'journeys' => ['Perjalanan yang dihitung' => $number($raw['journeys'], 0)],
        'distance' => ['Total jarak (NM)' => $number($raw['distance_nm'])],
        'average_distance' => ['Total jarak (NM)' => $number($raw['distance_nm']), 'Jumlah perjalanan' => $number($raw['journeys'], 0), 'Rata-rata (NM/perjalanan)' => $number($h['avg_distance_nm'])],
        'speed' => ['Total jarak (NM)' => $number($raw['distance_nm']), 'Jam yang dipakai untuk menghitung kecepatan' => $number($raw['speed_hours']), 'Kecepatan dari total jarak ÷ total jam (knot)' => $number($h['avg_speed_knots'], 1), 'Perjalanan yang memakai waktu berangkat–tiba' => $number($h['speed_fallback_legs'], 0)],
        'fuel' => ['Total konsumsi perjalanan (L)' => $number($raw['fuel_l'])],
        'consumption' => ['Total konsumsi (L)' => $number($raw['fuel_l']), 'Total jarak (NM)' => $number($raw['distance_nm']), 'BBM per mil laut, dari total BBM ÷ total jarak' => $number($h['avg_l_per_nm'])],
        'time' => ['Total jam berangkat–tiba' => $number($detail['time_split']['voyage_hours']), 'Total jam tiba–berangkat berikutnya' => $number($detail['time_split']['port_hours']), 'Jeda pelabuhan yang bisa dihitung' => $number($detail['time_split']['port_calls'], 0), 'Bagian waktu berangkat–tiba (%)' => $number($detail['time_split']['voyage_pct'], 1)],
        'fuel_split' => ['Konsumsi At Sea (L)' => $number($detail['fuel_split']['at_sea']['total']), 'Konsumsi In Port (L)' => $number($detail['fuel_split']['in_port']['total']), 'Porsi At Sea (%)' => $number($detail['fuel_split']['sea_pct'], 1)],
        'trend' => ['Periode ini (L/NM)' => $number($detail['trend']['l_per_nm_now']), 'Periode sebelumnya (L/NM)' => $number($detail['trend']['l_per_nm_previous']), 'Perjalanan periode ini / sebelumnya' => $number($detail['trend']['voyages_now'], 0).' / '.$number($detail['trend']['voyages_previous'], 0), 'Perubahan (%)' => $number($detail['trend']['change_pct'], 1)],
    };
@endphp
<h2 id="metric-detail-title" class="text-lg font-bold">{{ $detail['title'] }}</h2>
<p class="mt-1 text-sm text-gray-600">{{ $detail['scope'] }} · {{ $detail['start'] }} s/d {{ $detail['end'] }} (berdasarkan tanggal Arrival untuk perjalanan).</p>
<div data-metric-reading class="mt-3 rounded border border-gray-200 bg-gray-50 p-4 text-sm leading-relaxed">
    @if($detail['metric'] === 'consumption')
        @if($h['avg_l_per_nm'] !== null)
            Pemakaian yang tercatat setara <strong>{{ $number($h['avg_l_per_nm'] * 100, 0) }} liter untuk setiap 100 mil laut</strong>. Ini ringkasan perjalanan yang sudah terjadi, bukan kebutuhan pasti untuk rencana perjalanan.
        @else
            Belum ada perjalanan yang bisa dipakai untuk menghitung BBM per jarak.
        @endif
    @elseif($detail['metric'] === 'speed')
        @if($h['avg_speed_knots'] !== null)
            Dari jarak dan waktu yang tersedia, kapal menempuh sekitar <strong>{{ $number($h['avg_speed_knots'], 1) }} mil laut per jam</strong>. Ini kecepatan hasil hitung, bukan angka kecepatan yang ditulis kru. {{ $h['speed_fallback_legs'] }} perjalanan memakai waktu berangkat–tiba karena jam layar belum bisa dipakai; waktu itu dapat termasuk menunggu.
        @else
            Belum cukup jarak dan waktu untuk menghitung kecepatan.
        @endif
    @elseif($detail['metric'] === 'time')
        @if($detail['time_split']['voyage_pct'] !== null)
            Dari setiap 100 jam yang bisa dibandingkan, sekitar <strong>{{ $number($detail['time_split']['voyage_pct'], 1) }} jam</strong> berada antara berangkat dan tiba, dan <strong>{{ $number(100 - $detail['time_split']['voyage_pct'], 1) }} jam</strong> antara tiba dan keberangkatan berikutnya. Ini tidak menunjukkan berapa jam mesin menyala atau mati.
        @else
            Belum ada jeda pelabuhan yang bisa dibandingkan. Itu tidak berarti kapal selalu berlayar.
        @endif
    @elseif($detail['metric'] === 'fuel_split')
        @if($detail['fuel_split']['sea_pct'] !== null)
            Dari setiap 100 liter pada laporan harian, sekitar <strong>{{ $number($detail['fuel_split']['sea_pct'], 1) }} liter</strong> tercatat saat di laut dan <strong>{{ $number(100 - $detail['fuel_split']['sea_pct'], 1) }} liter</strong> saat di pelabuhan. Angka harian ini tidak ditambahkan lagi ke total BBM perjalanan.
        @else
            Belum ada pemakaian BBM harian yang bisa dibandingkan.
        @endif
    @elseif($detail['metric'] === 'trend')
        @if($detail['trend']['change_pct'] !== null)
            Untuk setiap 100 mil laut, pemakaian tercatat setara <strong>{{ $number($detail['trend']['l_per_nm_now'] * 100, 0) }} liter</strong>, sebelumnya <strong>{{ $number($detail['trend']['l_per_nm_previous'] * 100, 0) }} liter</strong>. Yang dibandingkan adalah BBM per jarak, bukan total BBM. Kapal dan rute di dua periode ini mungkin berbeda.
        @else
            Perjalanan periode sebelumnya belum cukup untuk membandingkan perubahan pemakaian BBM. Belum bisa disimpulkan naik atau turun.
        @endif
    @elseif($detail['metric'] === 'fuel')
        Ada <strong>{{ $number($raw['fuel_l'], 0) }} liter</strong> BBM yang tercatat dipakai pada {{ $number($raw['journeys'], 0) }} perjalanan pilihan Anda, termasuk manuver keberangkatan. Ini bukan sisa stok atau jumlah BBM yang dibeli.
    @elseif($detail['metric'] === 'journeys')
        Ada <strong>{{ $number($raw['journeys'], 0) }} perjalanan</strong> yang masuk hitungan. Satu perjalanan berarti satu asal → tujuan. Laporan tiba yang belum punya pasangan berangkat tidak ikut angka ini.
    @else
        @if($raw['journeys'] > 0)
            {{ $number($raw['distance_nm'], 1) }} mil laut tercatat pada {{ $number($raw['journeys'], 0) }} perjalanan: rata-ratanya <strong>{{ $number($h['avg_distance_nm'], 1) }} mil laut per perjalanan</strong>. Perjalanan pendek dan panjang bisa tercampur; lihat rentangnya di bawah.
        @else
            Belum ada perjalanan yang bisa dipakai untuk menghitung jarak.
        @endif
    @endif
</div>
<p class="mt-3 text-sm text-gray-600">Berikut angka yang dipakai untuk menghitungnya. Di bagian bawah, Anda bisa membuka setiap laporan sumber.</p>
<details class="mt-3 rounded border border-gray-200 bg-gray-50 p-3 text-sm"><summary class="cursor-pointer font-semibold">Rumus dan aturan hitungan</summary><p class="mt-2">{{ $detail['formula'] }}</p></details>
<dl class="mt-4 grid gap-x-5 gap-y-2 text-sm sm:grid-cols-2">
    @foreach($values as $label => $value)
        <div class="flex justify-between gap-3 border-b border-gray-100 py-2"><dt class="text-gray-600">{{ $label }}</dt><dd class="font-semibold">{{ $value }}</dd></div>
    @endforeach
</dl>
@if($detail['metric'] !== 'fuel_split')
    <details class="mt-4" open>
        <summary class="cursor-pointer text-sm font-semibold">Apakah perjalanan yang satu mirip dengan yang lain?</summary>
        <p class="mt-2 text-sm text-gray-600">Angka ringkasan bisa menutupi perbedaan antarperjalanan. Berikut gambaran seluruh perjalanan pada pilihan kapal, rute, dan tanggal ini. Rute, muatan, dan cuaca yang berbeda bisa membuat angkanya berbeda—bukan otomatis kesalahan atau pemborosan.</p>
        @php
            $focusLabel = match ($detail['metric']) {
                'fuel' => 'Konsumsi perjalanan (L)', 'consumption', 'trend' => 'Intensitas per perjalanan (L/NM)',
                'time' => 'Durasi kalender (jam)', 'speed' => 'Kecepatan turunan (knot)', default => 'Jarak (NM)',
            };
        @endphp
        <div class="mt-3">
            @foreach($detail['advanced']['distributions'] as $distribution)
                @if($distribution['label'] === $focusLabel)
                    @include('pages.partials.maritime_distribution', ['distribution' => $distribution])
                @endif
            @endforeach
        </div>
        <details class="mt-3 text-sm"><summary class="cursor-pointer font-semibold text-red-700">Lihat juga perbedaan jarak, waktu, BBM, dan kecepatan</summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                @foreach($detail['advanced']['distributions'] as $distribution)
                    @if($distribution['label'] !== $focusLabel)
                        @include('pages.partials.maritime_distribution', ['distribution' => $distribution])
                    @endif
                @endforeach
            </div>
        </details>
        @if($detail['histogram'])
            <div class="mt-3 h-56"><canvas data-stat-chart="{{ json_encode($detail['histogram']) }}" aria-label="Histogram {{ $detail['histogram']['unit'] }}" role="img"></canvas></div>
            <p class="mt-2 text-sm text-gray-600">Setiap batang menghitung perjalanan pada rentang yang tertulis. Batang paling tinggi berarti rentang itu paling banyak ditemui, bukan pemakaian BBM paling besar.</p>
            <details class="mt-2 text-xs"><summary class="cursor-pointer text-red-700">Lihat jumlah perjalanan di setiap batang</summary>
                <ul class="mt-2">@foreach($detail['histogram']['labels'] as $i => $label)<li>{{ $label }}: {{ $detail['histogram']['counts'][$i] }} perjalanan</li>@endforeach</ul>
            </details>
        @endif
        <details data-technical-statistics class="mt-3 text-sm"><summary class="cursor-pointer font-semibold text-red-700">Angka statistik lengkap (opsional)</summary>
        <p class="mt-2 text-xs text-gray-600">Bagian ini untuk memeriksa hitungan lebih lanjut. Tidak perlu memakai CV sebagai nilai boros/hemat; makna praktis perbedaannya sudah ditunjukkan lewat rentang angka di atas.</p>
        <div class="mt-3 overflow-auto"><table class="w-full min-w-[850px] text-right text-xs">
            <thead class="border-b bg-gray-50"><tr><th class="p-2 text-left">Yang diukur</th><th class="p-2">Jumlah data</th><th class="p-2">Rata-rata</th><th class="p-2">Median / tengah</th><th class="p-2">P10</th><th class="p-2">P90</th><th class="p-2">IQR</th><th class="p-2">SD sampel</th><th class="p-2">CV (%)</th><th class="p-2">Terkecil–terbesar</th></tr></thead>
            <tbody>@foreach($detail['advanced']['distributions'] as $distribution)
                <tr class="border-b"><td class="p-2 text-left">{{ $distribution['label'] }}</td><td class="p-2">{{ $distribution['n'] }}</td><td class="p-2">{{ $number($distribution['mean']) }}</td><td class="p-2">{{ $number($distribution['median']) }}</td><td class="p-2">{{ $number($distribution['p10']) }}</td><td class="p-2">{{ $number($distribution['p90']) }}</td><td class="p-2">{{ $number($distribution['iqr']) }}</td><td class="p-2">{{ $number($distribution['sd']) }}</td><td class="p-2">{{ $number($distribution['cv_pct']) }}</td><td class="p-2 whitespace-nowrap">{{ $number($distribution['min']) }}–{{ $number($distribution['max']) }}</td></tr>
            @endforeach</tbody>
        </table></div>
        <p class="mt-2 text-xs text-gray-600">Nilai tengah (median) membagi data menjadi dua bagian. Rentang tengah memakai batas P10 dan P90 yang dihitung dari data terurut; pada data sedikit, jumlah perjalanan di dalamnya tidak persis 80%. IQR = P75 − P25; CV = SD ÷ rata-rata ×100%. CV bukan persen BBM terbuang, peluang salah, atau tambahan BBM untuk pembelian. Grafik memakai 5–20 rentang dengan rumus Sturges, atau satu rentang bila semua nilai sama.</p>
        <p class="mt-2 text-xs text-gray-600">Rata-rata L/NM di tabel memberi bobot sama pada tiap perjalanan. Kartu utama membagi total BBM dengan total jarak; perjalanan yang jauh lebih besar pengaruhnya. Karena itu, kedua angka bisa berbeda.</p>
        </details>
        @php $matched = $detail['advanced']['matched']; @endphp
        @include('pages.partials.maritime_matched', ['matched' => $matched])
        @if($matched['groups'])
            <details class="mt-2 text-xs"><summary class="cursor-pointer text-red-700">Kelompok penyusun pembanding</summary>
                <div class="mt-2 max-h-64 overflow-auto"><table class="w-full min-w-[650px] text-left">
                    <thead class="border-b bg-gray-50"><tr><th class="p-2">Kapal / rute</th><th class="p-2">n kini / sebelumnya</th><th class="p-2">NM kini (bobot)</th><th class="p-2">L/NM kini</th><th class="p-2">L/NM sebelumnya</th></tr></thead>
                    <tbody>@foreach($matched['groups'] as $group)<tr class="border-b"><td class="p-2">{{ $group['vessel'] }} · {{ $group['origin'] }} → {{ $group['destination'] }}</td><td class="p-2">{{ $group['current_n'] }} / {{ $group['previous_n'] }}</td><td class="p-2">{{ $number($group['nm']) }}</td><td class="p-2">{{ $number($group['current_lnm']) }}</td><td class="p-2">{{ $number($group['previous_lnm']) }}</td></tr>@endforeach</tbody>
                </table></div>
            </details>
        @endif
    </details>
@endif
@if($detail['metric'] === 'time')
    @if($detail['time_split']['port_calls'] === 0)<p class="mt-3 text-sm text-gray-600">Belum ada interval pelabuhan teramati untuk perbandingan; tidak ditampilkan sebagai 100% waktu perjalanan.</p>@endif
    <nav class="mt-4 flex gap-3 text-sm" aria-label="Data perhitungan waktu">
        <a data-metric-page href="{{ route('report.analysis.metric', $params + ['dataset' => 'voyages']) }}" class="font-semibold text-red-700 underline">Perjalanan</a>
        <a data-metric-page href="{{ route('report.analysis.metric', $params + ['dataset' => 'port']) }}" class="font-semibold text-red-700 underline">Interval pelabuhan</a>
    </nav>
@elseif($detail['metric'] === 'trend')
    <nav class="mt-4 flex flex-wrap gap-3 text-sm" aria-label="Periode perbandingan">
        <a data-metric-page href="{{ route('report.analysis.metric', $params + ['dataset' => 'voyages']) }}" class="font-semibold text-red-700 underline">Periode ini</a>
        <a data-metric-page href="{{ route('report.analysis.metric', $params + ['dataset' => 'previous']) }}" class="font-semibold text-red-700 underline">Periode sebelumnya ({{ $detail['previous_start'] }} s/d {{ $detail['previous_end'] }})</a>
    </nav>
    <p class="mt-2 text-xs text-gray-600">{{ $detail['trend']['note'] ?? 'Syarat jumlah sampel terpenuhi, tetapi kesetaraan operasi belum terbukti.' }}</p>
@endif
<p class="mt-4 text-sm font-semibold">Semua baris penyusun · {{ $number($detail['rows']->total(), 0) }} {{ $detail['dataset'] === 'daily' ? 'laporan harian' : ($detail['dataset'] === 'port' ? 'jeda tiba–berangkat berikutnya' : 'perjalanan') }}</p>
<div class="mt-2 max-h-[50vh] overflow-auto" tabindex="0" aria-label="Tabel sumber perhitungan">
    <table class="w-full min-w-[900px] text-left text-xs">
        @if($detail['dataset'] === 'daily')
            <thead class="sticky top-0 border-b bg-gray-50"><tr><th class="p-2">ID</th><th class="p-2">Tanggal</th><th class="p-2">Kapal</th><th class="p-2">Kondisi kapal</th><th class="p-2">Rute yang tertulis pada laporan</th><th class="p-2 text-right">MFO (L)</th><th class="p-2 text-right">HSD (L)</th><th class="p-2">Payload</th></tr></thead>
            <tbody>@forelse($detail['rows'] as $row)
                @php $mfo = $row->me_mfo + $row->ae_mfo + $row->boiler_mfo; $hsd = $row->me_hsd + $row->ae_hsd + $row->boiler_hsd + $row->genset_consum_hsd; @endphp
                <tr class="border-b align-top"><td class="p-2">{{ $row->id }}</td><td class="p-2 whitespace-nowrap">{{ $row->report_date }}</td><td class="p-2">{{ $row->vessel_id }}</td><td class="p-2">{{ $row->session_type === 'sea' ? 'At Sea' : 'In Port' }}</td><td class="p-2">{{ $row->departure ?? '—' }} → {{ $row->destination ?? '—' }}</td><td class="p-2 text-right">{{ $number($mfo) }}</td><td class="p-2 text-right">{{ $number($hsd) }}</td><td class="p-2"><details><summary class="cursor-pointer font-semibold text-red-700">JSON asli</summary><pre class="mt-2 max-w-sm overflow-auto whitespace-pre-wrap">{{ json_encode(json_decode($row->raw_payload ?? 'null', true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details></td></tr>
            @empty<tr><td colspan="8" class="p-4">Belum ada laporan harian pada pilihan ini.</td></tr>@endforelse</tbody>
        @elseif($detail['metric'] === 'time' && $detail['dataset'] === 'port')
            <thead class="sticky top-0 border-b bg-gray-50"><tr><th class="p-2">Kapal</th><th class="p-2">Pelabuhan</th><th class="p-2">Arrival</th><th class="p-2">Departure berikutnya</th><th class="p-2 text-right">Jeda (jam)</th><th class="p-2">Pasangan sumber</th></tr></thead>
            <tbody>@forelse($detail['rows'] as $row)
                <tr class="border-b"><td class="p-2">{{ $row['vessel_id'] }}</td><td class="p-2">{{ $row['port'] }}</td><td class="p-2 whitespace-nowrap">{{ $row['arrival_at'] }}</td><td class="p-2 whitespace-nowrap">{{ $row['next_departure_at'] }}</td><td class="p-2 text-right">{{ $number($row['hours']) }}</td><td class="p-2"><a href="{{ route('report.analysis.voyage', $row['arrival_id']) }}" class="text-red-700 underline">Arrival #{{ $row['arrival_id'] }}</a> · <a href="{{ route('report.analysis.voyage', $row['next_id']) }}" class="text-red-700 underline">Berikutnya #{{ $row['next_id'] }}</a></td></tr>
            @empty<tr><td colspan="6" class="p-4">Belum ada interval pelabuhan yang memenuhi aturan.</td></tr>@endforelse</tbody>
        @else
            <thead class="sticky top-0 border-b bg-gray-50"><tr><th class="p-2">Sumber</th><th class="p-2">Kapal / rute</th><th class="p-2">Berangkat / tiba (WIB)</th><th class="p-2 text-right">Jarak (NM)</th><th class="p-2 text-right">Berangkat–tiba (jam)</th><th class="p-2 text-right">Jam untuk hitung kecepatan</th><th class="p-2 text-right">Kecepatan hasil hitung (knot)</th><th class="p-2 text-right">MFO / HSD (L)</th><th class="p-2 text-right">L/NM</th></tr></thead>
            <tbody>@forelse($detail['rows'] as $row)
                <tr class="border-b align-top"><td class="p-2"><a href="{{ route('report.analysis.voyage', $row->id) }}" class="font-semibold text-red-700 underline">#{{ $row->id }}</a><p>{{ $row->source }}</p></td><td class="p-2"><strong>{{ $row->vessel_id }}</strong><p>{{ $row->departure_port }} → {{ $row->destination }}</p></td><td class="p-2 whitespace-nowrap">{{ $row->departure_at }}<br>{{ $row->arrival_at }}</td><td class="p-2 text-right">{{ $number($row->distance_nm) }}</td><td class="p-2 text-right">{{ $number($row->calendar_hours) }}</td><td class="p-2 text-right">{{ $number($row->speed_hours) }}<p class="text-gray-600">{{ $row->speed_basis }}</p></td><td class="p-2 text-right">{{ $number($row->average_speed_knots) }}</td><td class="p-2 text-right whitespace-nowrap">{{ $number($row->total_mfo) }}<br>{{ $number($row->total_hsd) }}</td><td class="p-2 text-right">{{ $number(($row->total_mfo + $row->total_hsd) / $row->distance_nm) }}</td></tr>
            @empty<tr><td colspan="9" class="p-4">Tidak ada perjalanan yang memenuhi aturan pada pilihan ini.</td></tr>@endforelse</tbody>
        @endif
    </table>
</div>
<nav class="mt-4 flex items-center justify-between gap-3 text-sm" aria-label="Halaman rincian">
    @if($detail['rows']->previousPageUrl())<a data-metric-page href="{{ $detail['rows']->previousPageUrl() }}" class="font-semibold text-red-700 underline">← Sebelumnya</a>@else<span></span>@endif
    <span>Halaman {{ $detail['rows']->currentPage() }} / {{ $detail['rows']->lastPage() }}</span>
    @if($detail['rows']->nextPageUrl())<a data-metric-page href="{{ $detail['rows']->nextPageUrl() }}" class="font-semibold text-red-700 underline">Berikutnya →</a>@else<span></span>@endif
</nav>
<p class="mt-3 text-xs text-gray-600">Angka tampilan dibulatkan; perhitungan memakai nilai sebelum pembulatan. Detail menggunakan seluruh data, bukan hanya 50 perjalanan terbaru. Kandidat Departure belum merupakan verifikasi mentor; keputusan pembelian tetap membutuhkan validasi.</p>
