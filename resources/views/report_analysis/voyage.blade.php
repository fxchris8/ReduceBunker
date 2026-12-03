@extends('layouts.app')

@section('title', 'Detail Perjalanan Antarpelabuhan')

@section('content')
@php
    use App\Support\MaritimeViewHelper as MVH;

    $v = $detail['voyage'];
    $engine = $detail['engine'];
@endphp

<x-page-card
    id="maritime-analysis"
    :data-maritime-base="route('report.analysis')"
    :title="'Detail Perjalanan #' . $v->id"
    :subtitle="$detail['vessel_name'] . ' (' . $v->vessel_id . ') · ' . $v->departure_port . ' → ' . $v->destination"
    body-class="p-6 space-y-6">
    <x-slot:actions>
        <a href="{{ route('report.analysis') }}"
           class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3.5 py-2 text-xs font-semibold text-gray-700 shadow-sm hover:bg-gray-50 hover:text-brand-700 transition-colors">
            &larr; Kembali ke Analisis Kapal
        </a>
    </x-slot:actions>

    @if($detail['future_arrival'])
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            Tanggal tiba <strong>{{ $v->arrival_at }}</strong> belum terjadi, sehingga perjalanan ini belum masuk hitungan.
        </div>
    @elseif(!$detail['verified'])
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm text-gray-700">
            Waktu perjalanan belum bisa dihitung (laporan berangkat belum tersedia atau format waktu tidak lengkap). Angka BBM tetap ditampilkan sesuai laporan sumber.
        </div>
    @endif

    <section class="grid gap-4 rounded-lg border border-gray-200 bg-gray-50/60 p-4 md:grid-cols-4">
        <div>
            <p class="text-xs font-medium text-gray-500">Berangkat</p>
            <p class="mt-0.5 text-sm font-semibold text-gray-900">{{ $v->departure_at ?? '—' }}</p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500">Tiba</p>
            <p class="mt-0.5 text-sm font-semibold text-gray-900">{{ $v->arrival_at ?? '—' }}</p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500">Jarak</p>
            <p class="mt-0.5 text-sm font-semibold text-gray-900">{{ $v->distance_nm === null ? 'Belum tersedia' : MVH::fmt($v->distance_nm, 1) . ' NM' }}</p>
        </div>
        <div>
            <p class="text-xs font-medium text-gray-500">Lama &amp; Kecepatan Terhitung</p>
            <p class="mt-0.5 text-sm font-semibold text-gray-900">
                {{ $detail['hours'] === null ? '—' : MVH::fmt($detail['hours'], 1) . ' jam · ' . MVH::fmt($detail['speed_knots'], 1) . ' knot' }}
            </p>
        </div>
        @if($detail['reported_duration_hours'] !== null)
            <div>
                <p class="text-xs font-medium text-gray-500">Jam Layar di Laporan Tiba</p>
                <p class="mt-0.5 text-sm font-semibold text-gray-900">{{ MVH::fmt($detail['reported_duration_hours'], 1) }} jam</p>
            </div>
        @endif
        <div>
            <p class="text-xs font-medium text-gray-500">Sumber</p>
            <p class="mt-0.5 text-sm font-semibold text-gray-900">{{ $v->source ?? 'tidak tercatat' }}</p>
        </div>
        <div class="md:col-span-2">
            <p class="text-xs font-medium text-gray-500">Sisa Stok BBM (ROB) saat Tiba</p>
            <p class="mt-0.5 text-sm font-semibold text-gray-900">
                MFO {{ $v->rob_mfo === null ? '—' : MVH::int($v->rob_mfo) . ' L' }} ·
                HSD {{ $v->rob_hsd === null ? '—' : MVH::int($v->rob_hsd) . ' L' }}
            </p>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50/70 px-5 py-3">
            <h2 class="text-sm font-semibold text-gray-900">Rincian Pemakaian BBM per Mesin</h2>
        </div>
        <div class="p-5">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-xs font-semibold uppercase text-gray-500">
                        <th class="py-2">Mesin</th>
                        <th class="py-2 text-right">Liter</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 tabular-nums">
                    <tr>
                        <td class="py-2">ME (Induk)</td>
                        <td class="py-2 text-right font-semibold">{{ MVH::int($engine['me']) }}</td>
                    </tr>
                    <tr>
                        <td class="py-2">AE (Bantu)</td>
                        <td class="py-2 text-right font-semibold">{{ MVH::int($engine['ae']) }}</td>
                    </tr>
                    <tr>
                        <td class="py-2">Lainnya (Boiler + Genset)</td>
                        <td class="py-2 text-right font-semibold">{{ MVH::int($engine['other']) }}</td>
                    </tr>
                    <tr class="bg-gray-50">
                        <td class="py-2 font-semibold">Total Terhitung</td>
                        <td class="py-2 text-right font-bold">{{ MVH::int($engine['me'] + $engine['ae'] + $engine['other']) }}</td>
                    </tr>
                </tbody>
            </table>
            <p class="mt-3 text-xs text-gray-500">
                BBM di laporan tiba + manuver berangkat: MFO {{ MVH::int($v->total_mfo) }} L · HSD {{ MVH::int($v->total_hsd) }} L.
            </p>
        </div>
    </section>

    @if(!empty($reconciliation))
        <section class="rounded-lg border border-gray-200 bg-white overflow-hidden">
            <div class="border-b border-gray-200 bg-gray-50/70 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-900">Perbandingan Laporan Tiba dan Laporan At Sea</h2>
            </div>
            <div class="p-5">
                @if($reconciliation['daily']['rows'] > 0)
                    @php
                        $fuelDifference = $reconciliation['daily']['mfo'] + $reconciliation['daily']['hsd']
                            - $reconciliation['reported']['mfo'] - $reconciliation['reported']['hsd'];
                    @endphp
                    <p data-voyage-reading class="mb-3 rounded-md border border-gray-200 bg-gray-50 p-3 text-xs text-gray-700">
                        Total harian ({{ $reconciliation['daily']['rows'] }} laporan pada {{ $reconciliation['daily']['days'] }} tanggal)
                        {{ $fuelDifference === 0.0 ? 'sama dengan angka laporan tiba' : ($fuelDifference > 0 ? 'lebih besar' : 'lebih kecil') }}@if($fuelDifference !== 0.0) sebesar <strong>{{ MVH::int(abs($fuelDifference)) }} liter</strong>@endif.
                    </p>
                @endif
                <table class="w-full text-left text-sm tabular-nums">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs font-semibold uppercase text-gray-500">
                            <th class="py-2">Jenis</th>
                            <th class="py-2 text-right">Laporan Tiba + Manuver</th>
                            <th class="py-2 text-right">Jumlah Laporan At Sea</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr>
                            <td class="py-2">MFO</td>
                            <td class="py-2 text-right font-semibold">{{ MVH::int($reconciliation['reported']['mfo']) }} L</td>
                            <td class="py-2 text-right font-semibold">{{ MVH::int($reconciliation['daily']['mfo']) }} L</td>
                        </tr>
                        <tr>
                            <td class="py-2">HSD</td>
                            <td class="py-2 text-right font-semibold">{{ MVH::int($reconciliation['reported']['hsd']) }} L</td>
                            <td class="py-2 text-right font-semibold">{{ MVH::int($reconciliation['daily']['hsd']) }} L</td>
                        </tr>
                        <tr>
                            <td class="py-2">ME (Induk)</td>
                            <td class="py-2 text-right font-semibold">{{ MVH::int($reconciliation['reported']['me']) }} L</td>
                            <td class="py-2 text-right font-semibold">{{ MVH::int($reconciliation['daily']['me']) }} L</td>
                        </tr>
                        <tr>
                            <td class="py-2">AE (Bantu)</td>
                            <td class="py-2 text-right font-semibold">{{ MVH::int($reconciliation['reported']['ae']) }} L</td>
                            <td class="py-2 text-right font-semibold">{{ MVH::int($reconciliation['daily']['ae']) }} L</td>
                        </tr>
                    </tbody>
                </table>
                <p class="mt-3 text-xs text-gray-500">
                    Cakupan laporan harian:
                    <strong>{{ $reconciliation['coverage'] === 'full' ? 'penuh' : ($reconciliation['coverage'] === 'partial' ? 'sebagian' : 'tidak ada') }}</strong>@if(count($reconciliation['gap_days'])); tanggal tanpa laporan: {{ implode(', ', $reconciliation['gap_days']) }}@endif.
                </p>
            </div>
        </section>
    @endif

    @if(count($detail['daily']))
        <section class="rounded-lg border border-gray-200 bg-white overflow-hidden">
            <div class="border-b border-gray-200 bg-gray-50/70 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-900">Laporan Harian pada Tanggal Perjalanan ({{ count($detail['daily']) }})</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] text-left text-sm tabular-nums">
                    <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600">
                        <tr>
                            <th class="px-4 py-2.5">Tanggal</th>
                            <th class="px-3 py-2.5">Sesi</th>
                            <th class="px-3 py-2.5 text-right">Jarak (NM)</th>
                            <th class="px-3 py-2.5 text-right">Jam</th>
                            <th class="px-3 py-2.5 text-right">Kecepatan (knot)</th>
                            <th class="px-3 py-2.5 text-right">Mesin Utama (L)</th>
                            <th class="px-3 py-2.5 text-right">Mesin Bantu (L)</th>
                            <th class="px-3 py-2.5 text-right">Lainnya (L)</th>
                            <th class="px-3 py-2.5 text-right">Manuver (jam)</th>
                            <th class="px-4 py-2.5">Posisi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($detail['daily'] as $d)
                            @php
                                $meFuel = ($d->me_mfo === null && $d->me_hsd === null) ? null : (float) ($d->me_mfo ?? 0) + (float) ($d->me_hsd ?? 0);
                                $aeFuel = ($d->ae_mfo === null && $d->ae_hsd === null) ? null : (float) ($d->ae_mfo ?? 0) + (float) ($d->ae_hsd ?? 0);
                                $otherFuel = ($d->boiler_mfo === null && $d->boiler_hsd === null && $d->genset_consum_hsd === null)
                                    ? null
                                    : (float) ($d->boiler_mfo ?? 0) + (float) ($d->boiler_hsd ?? 0) + (float) ($d->genset_consum_hsd ?? 0);
                            @endphp
                            <tr class="hover:bg-gray-50/80">
                                <td class="px-4 py-2">{{ $d->report_date }}</td>
                                <td class="px-3 py-2">{{ $d->session_type === 'sea' ? 'At Sea' : 'In Port' }}</td>
                                <td class="px-3 py-2 text-right">{{ MVH::fmt($d->steam_dist, 1) }}</td>
                                <td class="px-3 py-2 text-right">{{ MVH::fmt($d->steam_time, 1) }}</td>
                                <td class="px-3 py-2 text-right">{{ MVH::fmt($d->ship_speed, 1) }}</td>
                                <td class="px-3 py-2 text-right">{{ MVH::fmt($meFuel, 0) }}</td>
                                <td class="px-3 py-2 text-right">{{ MVH::fmt($aeFuel, 0) }}</td>
                                <td class="px-3 py-2 text-right">{{ MVH::fmt($otherFuel, 0) }}</td>
                                <td class="px-3 py-2 text-right">{{ ($d->duration_manuev === null || $d->duration_manuev == 0) ? '—' : MVH::fmt($d->duration_manuev, 1) }}</td>
                                <td class="px-4 py-2">{{ $d->position ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-page-card>
@endsection

@push('scripts')
    <script defer src="{{ asset('js/report-analysis.js') }}?v={{ filemtime(public_path('js/report-analysis.js')) }}"></script>
@endpush
