@extends('layouts.app')

@section('title', 'Semua Data Laporan Maritim')

@section('content')
<div class="mx-auto max-w-7xl space-y-5 text-gray-800">
    <header class="border-b border-gray-300 pb-4">
        <a href="{{ route('report.analysis') }}" class="text-sm font-semibold text-red-700 underline">← Kembali ke Analisis Maritim</a>
        <h1 class="mt-2 text-2xl font-bold">Semua Data Laporan Maritim</h1>
        <p class="mt-1 text-sm text-gray-600">Seluruh catatan yang tersimpan, 50 baris per halaman. Flag adalah alasan untuk memeriksa sumber, bukan vonis bahwa data salah. Tidak ditandai juga bukan jaminan normal.</p>
    </header>

    <nav class="flex flex-wrap gap-2" aria-label="Jenis laporan">
        @foreach(['voyage' => 'Arrival / voyage', 'departure' => 'Departure', 'sea' => 'At Sea', 'port' => 'In Port'] as $key => $label)
            <a href="{{ route('report.analysis.data', ['type' => $key]) }}" class="rounded border px-3 py-2 text-sm font-semibold {{ $type === $key ? 'border-red-700 bg-red-700 text-white' : 'border-gray-300 bg-white hover:bg-gray-50' }}">{{ $label }} ({{ number_format($counts[$key], 0, ',', '.') }})</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('report.analysis.data') }}" class="grid gap-3 rounded border bg-white p-4 md:grid-cols-5">
        <input type="hidden" name="type" value="{{ $type }}">
        <label class="text-sm font-semibold">Kode kapal
            <input name="vessel_id" value="{{ $filters['vessel_id'] ?? '' }}" maxlength="20" class="mt-1 w-full rounded border px-3 py-2" placeholder="Contoh: VEI">
        </label>
        <label class="text-sm font-semibold">Dari tanggal
            <input type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}" class="mt-1 w-full rounded border px-3 py-2">
        </label>
        <label class="text-sm font-semibold">Sampai tanggal
            <input type="date" name="end_date" value="{{ $filters['end_date'] ?? '' }}" class="mt-1 w-full rounded border px-3 py-2">
        </label>
        @if(in_array($type, ['voyage', 'sea'], true))
            <label class="flex items-end gap-2 pb-2 text-sm"><input type="checkbox" name="flagged_only" value="1" @checked(isset($filters['flagged_only']))> Hanya yang ditandai</label>
        @else
            <p class="self-end pb-2 text-xs text-amber-800">Aturan anomali belum menilai jenis laporan ini.</p>
        @endif
        <button class="self-end rounded bg-red-700 px-4 py-2 font-semibold text-white">Terapkan</button>
    </form>

    <section class="rounded border bg-white p-4">
        <p class="mb-3 text-sm text-gray-600">Menampilkan {{ number_format($records->firstItem() ?? 0, 0, ',', '.') }}–{{ number_format($records->lastItem() ?? 0, 0, ',', '.') }} dari {{ number_format($records->total(), 0, ',', '.') }} catatan pilihan. Tanggal filter mengikuti tanggal Arrival, Departure, atau laporan harian sesuai tab.</p>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1050px] text-left text-sm">
                <thead class="border-b bg-gray-50"><tr>
                    <th class="p-2">DB ID</th><th class="p-2">Tanggal</th><th class="p-2">Kapal</th><th class="p-2">Rute / posisi</th>
                    @if($type === 'voyage')
                        <th class="p-2">Departure kandidat</th><th class="p-2 text-right">NM / jam / knot efektif</th><th class="p-2 text-right">MFO / HSD voyage (L)</th>
                    @elseif(in_array($type, ['sea', 'port'], true))
                        <th class="p-2 text-right">NM / jam / knot dilaporkan</th><th class="p-2 text-right">MFO / HSD harian (L)</th>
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
                    @endphp
                    <tr class="border-b align-top">
                        <td class="p-2 font-mono">{{ $row->id }}</td>
                        <td class="p-2">{{ $type === 'voyage' ? ($row->arrival_at ?? '—') : ($type === 'departure' ? $row->departed_at : $row->report_date) }}</td>
                        <td class="p-2">{{ $row->vessel_id }}</td>
                        <td class="p-2">{{ $type === 'voyage' ? $row->departure_port.' → '.$row->destination : ($type === 'departure' ? '→ '.$row->destination : ($row->position ?: '—')) }}</td>
                        @if($type === 'voyage')
                            <td class="p-2">{{ $row->departure_payload ? ($row->departure_at ?? '—') : 'Tidak ada laporan sumber' }}</td>
                            <td class="p-2 text-right">{{ $row->distance_nm === null ? '—' : number_format($row->distance_nm, 1, ',', '.') }} / {{ $row->departure_payload && $row->duration_hours !== null ? number_format($row->duration_hours, 1, ',', '.') : '—' }} / {{ $row->departure_payload && $row->average_speed_knots !== null ? number_format($row->average_speed_knots, 1, ',', '.') : '—' }}</td>
                            <td class="p-2 text-right">{{ number_format($row->total_mfo, 0, ',', '.') }} / {{ number_format($row->total_hsd, 0, ',', '.') }}</td>
                        @elseif(in_array($type, ['sea', 'port'], true))
                            <td class="p-2 text-right">{{ $row->steam_dist === null ? '—' : number_format($row->steam_dist, 1, ',', '.') }} / {{ $row->steam_time === null ? '—' : number_format($row->steam_time, 1, ',', '.') }} / {{ $row->ship_speed === null ? '—' : number_format($row->ship_speed, 1, ',', '.') }}</td>
                            <td class="p-2 text-right">{{ number_format($row->me_mfo + $row->ae_mfo + $row->boiler_mfo, 0, ',', '.') }} / {{ number_format($row->me_hsd + $row->ae_hsd + $row->boiler_hsd + $row->genset_consum_hsd, 0, ',', '.') }}</td>
                        @elseif($type === 'departure')
                            <td class="p-2 text-sm">{{ isset($usedDepartures[$row->vessel_id.'|'.$row->destination.'|'.$row->departed_at]) ? 'Terpakai' : 'Belum terpakai' }}</td>
                        @endif
                        <td class="p-2">
                            @if($rowFlags)
                                <span class="rounded bg-red-100 px-2 py-1 font-semibold text-red-800">{{ count($rowFlags) }} flag</span>
                                <ul class="mt-2 list-disc space-y-1 pl-4 text-xs text-red-800">@foreach($rowFlags as $flag)<li><strong>{{ $flag['type'] }}:</strong> {{ $flag['reason'] }}</li>@endforeach</ul>
                            @elseif(in_array($type, ['port', 'departure'], true))
                                <span class="text-amber-800">Belum dinilai otomatis</span>
                            @else
                                <span class="text-gray-600">Tidak ditandai</span>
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
@endsection
