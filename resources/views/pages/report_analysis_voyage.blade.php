@extends('layouts.app')

@section('title', 'Detail Voyage')

@section('content')
@php
    $v = $detail['voyage'];
    $engine = $detail['engine'];
@endphp
<div class="mx-auto max-w-7xl space-y-5 text-gray-800">
    <header class="border-b border-gray-300 pb-4">
        <h1 class="text-2xl font-bold text-gray-900">Detail Voyage #{{ $v->id }}</h1>
        <p class="mt-1 text-sm text-gray-600">{{ $detail['vessel_name'] }} ({{ $v->vessel_id }}) · {{ $v->departure_port }} → {{ $v->destination }}</p>
        <a href="{{ route('report.analysis') }}" class="mt-3 inline-block rounded bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">Kembali ke analisis</a>
    </header>

    @if($detail['future_arrival'])
        <p class="rounded border border-red-300 bg-red-50 p-4 text-red-800">Arrival <strong>{{ $v->arrival_at }}</strong> berada di masa depan. Data ini di-flag sebagai anomali dan <strong>tidak dihitung</strong> dalam ringkasan maupun model; verifikasi tanggal laporan sumber.</p>
    @elseif(!$detail['verified'])
        <p class="rounded border border-amber-300 bg-amber-50 p-4 text-amber-800">Waktu voyage <strong>belum terverifikasi</strong> — laporan Departure sumber tidak ditemukan atau Arrival tidak sesudah Departure. Durasi dan speed tidak dihitung; konsumsi di bawah ini apa adanya dari payload.</p>
    @endif

    <section class="grid gap-4 rounded border border-gray-200 bg-white p-5 md:grid-cols-4">
        <div><p class="text-sm text-gray-500">Berangkat</p><p class="text-base font-semibold">{{ $v->departure_at ?? '—' }}</p></div>
        <div><p class="text-sm text-gray-500">Tiba</p><p class="text-base font-semibold">{{ $v->arrival_at ?? '—' }}</p></div>
        <div><p class="text-sm text-gray-500">Jarak</p><p class="text-base font-semibold">{{ number_format((float) $v->distance_nm, 1, ',', '.') }} NM</p></div>
        <div><p class="text-sm text-gray-500">Durasi / Speed</p><p class="text-base font-semibold">{{ $detail['hours'] === null ? '—' : number_format($detail['hours'], 1, ',', '.').' jam · '.number_format($detail['speed_knots'], 1, ',', '.').' knot' }}</p></div>
        @if($detail['reported_duration_hours'] !== null)<div><p class="text-sm text-gray-500">Durasi terlaporkan (Arrival)</p><p class="text-base font-semibold">{{ number_format($detail['reported_duration_hours'], 1, ',', '.') }} jam</p>@if($detail['hours'] !== null)<p class="text-xs text-gray-600">Hitungan kami {{ number_format($detail['hours'], 1, ',', '.') }} jam — selisih bisa berarti waktu tunggu/operasi atau salah pasang Departure.</p>@endif</div>@endif
        <div><p class="text-sm text-gray-500">Sumber</p><p class="text-base font-semibold">{{ $v->source ?? 'tidak tercatat' }}</p></div>
        <div><p class="text-sm text-gray-500">ROB saat tiba</p><p class="text-base font-semibold">MFO {{ $v->rob_mfo === null ? '—' : number_format($v->rob_mfo, 0, ',', '.').' L' }} · HSD {{ $v->rob_hsd === null ? '—' : number_format($v->rob_hsd, 0, ',', '.').' L' }}</p></div>
    </section>

    <section class="rounded border border-gray-200 bg-white p-5">
        <h2 class="text-xl font-bold">Konsumsi per engine</h2>
        <p class="mt-1 text-sm text-gray-600">ME = mesin induk (pendorong), AE = mesin bantu (listrik), Lainnya = boiler + genset. ROB adalah sisa stok, bukan konsumsi.</p>
        <table class="mt-3 w-full text-left text-base">
            <thead><tr class="border-b border-gray-200 text-sm text-gray-500"><th class="py-2">Engine</th><th class="py-2 text-right">Liter</th></tr></thead>
            <tbody>
                <tr class="border-b border-gray-100"><td class="py-2">ME (induk)</td><td class="py-2 text-right font-semibold">{{ number_format($engine['me'], 0, ',', '.') }}</td></tr>
                <tr class="border-b border-gray-100"><td class="py-2">AE (bantu)</td><td class="py-2 text-right font-semibold">{{ number_format($engine['ae'], 0, ',', '.') }}</td></tr>
                <tr class="border-b border-gray-100"><td class="py-2">Lainnya (boiler + genset)</td><td class="py-2 text-right font-semibold">{{ number_format($engine['other'], 0, ',', '.') }}</td></tr>
                <tr><td class="py-2 font-semibold">Total terhitung</td><td class="py-2 text-right font-semibold">{{ number_format($engine['me'] + $engine['ae'] + $engine['other'], 0, ',', '.') }}</td></tr>
            </tbody>
        </table>
        <p class="mt-2 text-sm text-gray-600">Total kolom voyage: MFO {{ number_format((float) $v->total_mfo, 0, ',', '.') }} L · HSD {{ number_format((float) $v->total_hsd, 0, ',', '.') }} L.</p>
    </section>

    @if(!empty($reconciliation))
    <section class="rounded border border-gray-200 bg-white p-5">
        <h2 class="text-xl font-bold">Voyage vs laporan harian</h2>
        <p class="mt-1 text-sm text-gray-600">Perbandingan angka voyage (dilaporkan) dengan jumlah laporan harian dalam rentang voyage. Harian mencakup {{ $reconciliation['daily']['days'] }} hari dari {{ count($detail['daily']) }} laporan.</p>
        <table class="mt-3 w-full text-left text-base">
            <thead><tr class="border-b border-gray-200 text-sm text-gray-500"><th class="py-2">Jenis</th><th class="py-2 text-right">Dilaporkan (voyage)</th><th class="py-2 text-right">Jumlah harian</th></tr></thead>
            <tbody>
                <tr class="border-b border-gray-100"><td class="py-2">MFO</td><td class="py-2 text-right font-semibold">{{ number_format((float) $reconciliation['reported']['mfo'], 0, ',', '.') }} L</td><td class="py-2 text-right font-semibold">{{ number_format((float) $reconciliation['daily']['mfo'], 0, ',', '.') }} L</td></tr>
                <tr class="border-b border-gray-100"><td class="py-2">HSD</td><td class="py-2 text-right font-semibold">{{ number_format((float) $reconciliation['reported']['hsd'], 0, ',', '.') }} L</td><td class="py-2 text-right font-semibold">{{ number_format((float) $reconciliation['daily']['hsd'], 0, ',', '.') }} L</td></tr>
                <tr class="border-b border-gray-100"><td class="py-2">ME (induk)</td><td class="py-2 text-right font-semibold">{{ number_format((float) $reconciliation['reported']['me'], 0, ',', '.') }} L</td><td class="py-2 text-right font-semibold">{{ number_format((float) $reconciliation['daily']['me'], 0, ',', '.') }} L</td></tr>
                <tr><td class="py-2">AE (bantu)</td><td class="py-2 text-right font-semibold">{{ number_format((float) $reconciliation['reported']['ae'], 0, ',', '.') }} L</td><td class="py-2 text-right font-semibold">{{ number_format((float) $reconciliation['daily']['ae'], 0, ',', '.') }} L</td></tr>
            </tbody>
        </table>
        <p class="mt-2 text-sm text-gray-600">Cakupan laporan harian: <strong>{{ $reconciliation['coverage'] === 'full' ? 'penuh' : ($reconciliation['coverage'] === 'partial' ? 'sebagian' : 'tidak ada') }}</strong>@if(count($reconciliation['gap_days'])) — tanggal tanpa laporan: {{ implode(', ', $reconciliation['gap_days']) }}@endif.</p>
        <p class="mt-2 text-base">
            @if($reconciliation['verdict'] === 'selaras')
                <span class="inline-block rounded bg-green-100 px-3 py-1 text-sm font-bold text-green-800">Selaras</span>
                <span class="text-sm text-gray-700">Angka voyage cocok dengan jumlah laporan harian (±30%).</span>
            @elseif($reconciliation['verdict'] === 'perlu ditinjau')
                <span class="inline-block rounded bg-amber-100 px-3 py-1 text-sm font-bold text-amber-800">Perlu ditinjau</span>
                <span class="text-sm text-gray-700">Selisih voyage dan harian cukup besar; cek batas tanggal dan jendela laporan.</span>
            @elseif($reconciliation['verdict'] === 'data harian tidak lengkap')
                <span class="inline-block rounded bg-blue-100 px-3 py-1 text-sm font-bold text-blue-800">Data harian tidak lengkap</span>
                <span class="text-sm text-gray-700">Hanya sebagian hari voyage yang punya laporan harian, sehingga voyage tidak dapat dinyatakan selaras maupun perlu ditinjau.</span>
            @else
                <span class="inline-block rounded bg-gray-200 px-3 py-1 text-sm font-bold text-gray-700">Tak dapat dibandingkan</span>
                <span class="text-sm text-gray-700">Tidak ada laporan harian dalam rentang voyage ini.</span>
            @endif
        </p>
    </section>
    @endif

    @if(count($detail['daily']))
    <section class="rounded border border-gray-200 bg-white p-5">
        <h2 class="text-xl font-bold">Laporan harian dalam rentang voyage ({{ count($detail['daily']) }})</h2>
        <table class="mt-3 w-full text-left text-sm">
             <thead><tr class="border-b border-gray-200 text-gray-500"><th class="py-2">Tanggal</th><th class="py-2">Sesi</th><th class="py-2 text-right">Jarak (NM)</th><th class="py-2 text-right">Jam</th><th class="py-2 text-right">Speed</th><th class="py-2 text-right">ME</th><th class="py-2 text-right">AE</th><th class="py-2 text-right">Lainnya</th><th class="py-2 text-right">Manuver (jam)</th><th class="py-2">Posisi</th></tr></thead>
             <tbody>
                 @foreach($detail['daily'] as $d)
                 @php
                     $meFuel = $d->me_mfo === null && $d->me_hsd === null
                         ? null
                         : (float) ($d->me_mfo ?? 0) + (float) ($d->me_hsd ?? 0);
                     $aeFuel = $d->ae_mfo === null && $d->ae_hsd === null
                         ? null
                         : (float) ($d->ae_mfo ?? 0) + (float) ($d->ae_hsd ?? 0);
                     $otherFuel = $d->boiler_mfo === null && $d->boiler_hsd === null && $d->genset_consum_hsd === null
                         ? null
                         : (float) ($d->boiler_mfo ?? 0) + (float) ($d->boiler_hsd ?? 0) + (float) ($d->genset_consum_hsd ?? 0);
                 @endphp
                 <tr class="border-b border-gray-100">
                     <td class="py-2">{{ $d->report_date }}</td>
                     <td class="py-2">{{ $d->session_type === 'sea' ? 'At Sea' : 'In Port' }}</td>
                     <td class="py-2 text-right">{{ $d->steam_dist === null ? '—' : number_format($d->steam_dist, 1, ',', '.') }}</td>
                     <td class="py-2 text-right">{{ $d->steam_time === null ? '—' : number_format($d->steam_time, 1, ',', '.') }}</td>
                     <td class="py-2 text-right">{{ $d->ship_speed === null ? '—' : number_format($d->ship_speed, 1, ',', '.') }}</td>
                     <td class="py-2 text-right">{{ $meFuel === null ? '—' : number_format($meFuel, 0, ',', '.') }}</td>
                     <td class="py-2 text-right">{{ $aeFuel === null ? '—' : number_format($aeFuel, 0, ',', '.') }}</td>
                     <td class="py-2 text-right">{{ $otherFuel === null ? '—' : number_format($otherFuel, 0, ',', '.') }}</td>
                     <td class="py-2 text-right">{{ $d->duration_manuev === null || $d->duration_manuev == 0 ? '—' : number_format($d->duration_manuev, 1, ',', '.') }}</td>
                     <td class="py-2">{{ $d->position ?? '—' }}</td>
                 </tr>
                 @endforeach
             </tbody>
        </table>
    </section>
    @endif
</div>
@endsection
