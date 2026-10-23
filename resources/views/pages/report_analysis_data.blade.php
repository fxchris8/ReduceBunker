@extends('layouts.app')

@section('title', 'Semua Data Laporan Maritim')

@section('content')
<div id="maritime-analysis" class="mx-auto max-w-7xl space-y-5 text-gray-800">
    <header class="border-b border-gray-300 pb-4">
        <h1 class="text-2xl font-bold">Semua Data Laporan Maritim</h1>
        <p class="mt-1 text-sm text-gray-600">Di sini Anda bisa melihat laporan yang tersimpan, termasuk yang belum masuk hitungan. Ada 50 baris per halaman. Penanda hanya membantu memilih isian yang perlu dicek; bukan memastikan datanya salah.</p>
    </header>

    <div class="flex flex-wrap items-end justify-between gap-4">
        @include('pages.partials.maritime_nav')
        <form method="GET" action="{{ route('report.analysis.data') }}" class="flex flex-wrap items-end gap-2" aria-label="Periode">
            <input type="hidden" name="type" value="{{ $type }}">
            @foreach(['vessel_id', 'fleet'] as $key)
                @isset($filters[$key])<input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">@endisset
            @endforeach
            <label class="flex flex-col gap-1 text-xs font-semibold text-gray-700">Dari tanggal
                <input type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}" class="h-11 rounded border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900">
            </label>
            <label class="flex flex-col gap-1 text-xs font-semibold text-gray-700">Sampai tanggal
                <input type="date" name="end_date" value="{{ $filters['end_date'] ?? '' }}" class="h-11 rounded border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900">
            </label>
            @if(in_array($type, ['voyage', 'sea', 'port'], true))
                <label class="flex h-11 items-center gap-2 px-1 text-sm text-gray-800"><input type="checkbox" name="flagged_only" value="1" @checked(isset($filters['flagged_only']))> Hanya yang ditandai</label>
            @endif
            <button class="h-11 rounded bg-red-700 px-5 text-sm font-semibold text-white hover:bg-red-800">Terapkan</button>
        </form>
    </div>

    <nav class="flex flex-wrap gap-2" aria-label="Jenis laporan">
        @foreach(['voyage' => 'Saat tiba (Arrival)', 'departure' => 'Saat berangkat (Departure)', 'sea' => 'Harian di laut (At Sea)', 'port' => 'Harian di pelabuhan (In Port)'] as $key => $label)
            <a href="{{ route('report.analysis.data', array_merge($filters, ['type' => $key])) }}" @if($type === $key) aria-current="page" @endif class="inline-flex min-h-[36px] items-center rounded-full border px-3.5 text-sm font-semibold {{ $type === $key ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-gray-500' }}">{{ $label }} ({{ number_format($counts[$key], 0, ',', '.') }})</a>
        @endforeach
    </nav>
    <p class="text-xs text-gray-600">Jumlah pada tab adalah seluruh laporan yang tersimpan. Filter kapal dan tanggal di bawah membatasi isi tabel, bukan jumlah pada tab. Saat mengganti tab, filter Anda tetap dipakai.</p>

    @if($type === 'sea' && isset($filters['assessment_start_date'], $filters['assessment_end_date']))
        <p class="rounded border bg-white p-3 text-sm text-gray-700">Penanda mempertahankan konteks pemeriksaan {{ $filters['assessment_start_date'] }} sampai {{ $filters['assessment_end_date'] }}. Tabel menampilkan laporan pada tanggal pilihan. Terapkan filter baru untuk menilai periode pilihan tersebut.</p>
    @endif

    @unless(in_array($type, ['voyage', 'sea', 'port'], true))<p class="text-xs text-amber-800">Aturan anomali belum menilai jenis laporan ini.</p>@endunless
    @include('pages.partials.maritime_vessel_picker', ['pickerVessels' => $pickerVessels, 'pickerVessel' => $pickerVessel,
        'pickerFleet' => $filters['fleet'] ?? null, 'pickerRoute' => 'report.analysis.data',
        'pickerQuery' => array_filter(['type' => $type, 'start_date' => $filters['start_date'] ?? null, 'end_date' => $filters['end_date'] ?? null,
            'flagged_only' => $filters['flagged_only'] ?? null, 'assessment_start_date' => $filters['assessment_start_date'] ?? null,
            'assessment_end_date' => $filters['assessment_end_date'] ?? null], fn ($value) => $value !== null)])

    <section class="rounded border bg-white p-4">
        <p class="mb-3 text-sm text-gray-600">Menampilkan {{ number_format($records->firstItem() ?? 0, 0, ',', '.') }}–{{ number_format($records->lastItem() ?? 0, 0, ',', '.') }} dari {{ number_format($records->total(), 0, ',', '.') }} catatan pilihan. Tanggal filter mengikuti tanggal Arrival, Departure, atau laporan harian sesuai tab.</p>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1050px] text-left text-sm">
                <thead class="border-b bg-gray-50"><tr>
                    <th class="p-2">Nomor data aplikasi</th><th class="p-2">Tanggal</th><th class="p-2">Kapal</th><th class="p-2">Rute / posisi</th>
                    @if($type === 'voyage')
                        <th class="p-2">Laporan berangkat yang dipasangkan</th><th class="p-2 text-right">Jarak, waktu, dan kecepatan hasil hitung</th><th class="p-2 text-right">BBM perjalanan</th>
                    @elseif(in_array($type, ['sea', 'port'], true))
                        <th class="p-2 text-right">Jarak, jam layar, dan kecepatan yang dilaporkan</th><th class="p-2 text-right">BBM laporan harian</th>
                    @elseif($type === 'departure')
                        <th class="p-2">Status pakai</th>
                    @endif
                    <th class="p-2">Status kualitas</th><th class="p-2">Semua kolom sumber</th>
                </tr></thead>
                <tbody>
                @forelse($records as $row)
                    @php
                        $rowFlags = $flags[$row->id] ?? [];
                        $payloads = $type === 'voyage'
                            ? ['Arrival' => $row->arrival_payload, 'Departure kandidat' => $row->departure_payload]
                            : [$type === 'departure' ? 'Departure' : ($type === 'sea' ? 'At Sea' : 'In Port') => $type === 'departure' ? $row->payload : $row->raw_payload];
                        $dailySource = in_array($type, ['sea', 'port'], true) ? json_decode($row->raw_payload ?? 'null', true) : null;
                    @endphp
                    <tr class="border-b align-top">
                        <td class="p-2 font-mono">{{ $row->id }}</td>
                        <td class="p-2">{{ $type === 'voyage' ? ($row->arrival_at ?? '—') : ($type === 'departure' ? $row->departed_at : $row->report_date) }}</td>
                        <td class="p-2">{{ $row->vessel_id }}</td>
                        <td class="p-2">{{ $type === 'voyage' ? $row->departure_port.' → '.$row->destination : ($type === 'departure' ? '→ '.$row->destination : ($type === 'sea' ? ($sourceAssessment[$row->id]['source_departure'] ?? $row->departure).' → '.($sourceAssessment[$row->id]['source_destination'] ?? $row->destination) : ($row->position ?: '—'))) }}</td>
                        @if($type === 'voyage')
                            <td class="p-2">{{ $row->departure_payload ? ($row->departure_at ?? '—') : 'Tidak ada laporan sumber' }}</td>
                            <td class="p-2 text-right"><p>Jarak: {{ $row->distance_nm === null ? '—' : number_format($row->distance_nm, 1, ',', '.').' NM' }}</p><p>Berangkat–tiba: {{ $row->departure_payload && $row->duration_hours !== null ? number_format($row->duration_hours, 1, ',', '.').' jam' : 'belum bisa dihitung' }}</p><p>Kecepatan hasil hitung: {{ $row->departure_payload && $row->average_speed_knots !== null ? number_format($row->average_speed_knots, 1, ',', '.').' knot' : 'belum bisa dihitung' }}</p></td>
                            <td class="p-2 text-right"><p>MFO: {{ number_format($row->total_mfo, 0, ',', '.') }} L</p><p>HSD: {{ number_format($row->total_hsd, 0, ',', '.') }} L</p></td>
                        @elseif(in_array($type, ['sea', 'port'], true))
                            @php($checked = $sourceAssessment[$row->id] ?? null)
                            <td class="p-2 text-right"><p>Jarak: {{ ($checked ? $checked['nm'] : $row->steam_dist) === null ? '—' : number_format($checked ? $checked['nm'] : $row->steam_dist, 1, ',', '.').' NM' }}</p><p>Jam laporan: {{ ($checked ? $checked['hours'] : $row->steam_time) === null ? '—' : number_format($checked ? $checked['hours'] : $row->steam_time, 1, ',', '.').' jam' }}</p><p>Kecepatan asli: {{ ($checked ? $checked['speed'] : $row->ship_speed) === null ? '—' : number_format($checked ? $checked['speed'] : $row->ship_speed, 1, ',', '.').' knot' }}</p>
                                @if($checked)<p class="mt-1 text-xs text-gray-600">Jarak ÷ jam: {{ $checked['derived_speed'] === null ? '—' : number_format($checked['derived_speed'], 2, ',', '.') }} knot · {{ $checked['usage'] ?: 'Semua dipakai di hitungan.' }}</p>@endif</td>
                            <td class="p-2 text-right"><p>MFO: {{ number_format($row->me_mfo + $row->ae_mfo + $row->boiler_mfo, 0, ',', '.') }} L</p><p>HSD: {{ number_format($row->me_hsd + $row->ae_hsd + $row->boiler_hsd + $row->genset_consum_hsd, 0, ',', '.') }} L</p></td>
                        @elseif($type === 'departure')
                            <td class="p-2 text-sm">{{ isset($usedDepartures[$row->vessel_id.'|'.$row->destination.'|'.$row->departed_at]) ? 'Terpakai' : 'Belum terpakai' }}</td>
                        @endif
                        <td class="p-2">
                            @if(!empty($dailySource['_selection']['conflicting']))
                                <p data-report-revision="information" class="mb-2 text-xs text-gray-600">{{ count($dailySource['_source_reports'] ?? []) }} versi tersimpan · versi terbaru dipakai. Ini informasi revisi, bukan penanda kesalahan.</p>
                            @endif
                            @if($rowFlags)
                                <span class="rounded bg-amber-100 px-2 py-1 font-semibold text-amber-900">{{ count($rowFlags) }} isian perlu dicek</span>
                                <ul class="mt-2 list-disc space-y-1 pl-4 text-xs text-gray-700">@foreach($rowFlags as $flag)<li><strong>{{ $flag['label'] ?? ['nilai_negatif' => 'Angka bertanda minus'][$flag['type']] ?? $flag['type'] }}:</strong> {{ $flag['reason'] }}</li>@endforeach</ul>
                            @elseif($type === 'departure')
                                <span class="text-amber-800">Belum dinilai otomatis</span>
                            @else
                                <span class="text-gray-600">Tidak ada penanda dari aturan saat ini; bukan jaminan semua isian sudah benar.</span>
                            @endif
                        </td>
                        <td class="p-2">
                            @foreach($payloads as $label => $raw)
                                <details class="mb-1"><summary class="cursor-pointer font-semibold text-red-700">{{ $label }}</summary>
                                    <pre class="mt-1 max-h-80 max-w-[30rem] overflow-auto whitespace-pre-wrap break-all rounded bg-gray-50 p-2 text-xs">{{ $raw ? json_encode(json_decode($raw, true) ?? $raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : 'Tidak ada payload sumber' }}</pre>
                                </details>
                            @endforeach
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="p-5 text-center text-gray-600">Tidak ada catatan untuk filter ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $records->links() }}</div>
    </section>
    <p class="text-sm text-gray-600">Arrival merangkum pelayaran sampai tiba; Departure mencatat keberangkatan dan manuver awal; At Sea adalah potret harian saat berlayar; In Port adalah potret harian saat di pelabuhan. Kolom BBM yang mirip menunjuk fase berbeda dan dapat beririsan—jangan jumlahkan empat tab. ROB adalah sisa stok, bukan konsumsi. Detail lengkap ada di dokumen audit.</p>
</div>
@include('pages.partials.maritime_page_styles')
@endsection
