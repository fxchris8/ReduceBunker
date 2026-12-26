@extends('layouts.app')

@section('title', 'Refueling Planning')

@section('content')
@php
    $fmtInt = static fn ($v): string => is_numeric($v) ? number_format((float) $v, 0, ',', '.') : '-';
    $fmtDec = static fn ($v, int $dec = 1): string => is_numeric($v) ? number_format((float) $v, $dec, ',', '.') : '-';

    $robTankerMfoVal = old('rob_tanker_mfo', request('rob_tanker_mfo', session('planning_robTankerMfo')));
    $robTankerHsdVal = old('rob_tanker_hsd', request('rob_tanker_hsd', session('planning_robTankerHsd')));
    $periodMeta = $analysisPeriodMeta ?? null;
    $hasReports = is_array($reports ?? null) && count($reports) > 0;
@endphp

<x-page-card
    id="refueling-planning-page"
    title="Refueling Planning"
    subtitle="Perencanaan kebutuhan & alokasi bunkering MFO/HSD berdasarkan Maritime Report Analysis dan ROB Tanker">
    @if($hasReports)
        <x-slot:actions>
            <form method="POST" action="{{ route('file.refueling.download') }}" data-no-loader>
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 rounded-md bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition-colors hover:bg-emerald-700">
                    <i class="fas fa-file-excel" aria-hidden="true"></i>
                    <span>Download Excel</span>
                </button>
            </form>
        </x-slot:actions>
    @endif

    <x-flash-alerts :error="$error ?? null" class="mb-4" />

    <form id="planning-form" method="GET" action="{{ route('refueling-planning.index') }}" class="mb-5">
        <input type="hidden" name="hit_api" value="1">

        <div class="flex flex-wrap items-end gap-4">
            <div>
                <label for="report_date" class="mb-1 block text-xs font-medium text-gray-700">
                    Tanggal Awal
                </label>
                <input type="date" id="report_date" name="report_date"
                       class="w-56 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                       value="{{ old('report_date', request('report_date', session('planning_report_date_input', date('Y-m-d')))) }}">
            </div>
            <div>
                <label for="next_week_date" class="mb-1 block text-xs font-medium text-gray-700">
                    Tanggal Akhir
                </label>
                <input type="date" id="next_week_date" name="next_week_date"
                       class="w-56 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                       value="{{ old('next_week_date', request('next_week_date', session('planning_next_week_date_input', date('Y-m-d', strtotime('+7 days'))))) }}">
            </div>
            <div>
                <label for="rob_tanker_mfo" class="mb-1 block text-xs font-medium text-gray-700">
                    ROB Tanker MFO (kL)
                </label>
                <input type="text" id="rob_tanker_mfo" name="rob_tanker_mfo" data-format-ribuan
                       class="w-48 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm tabular-nums focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                       value="{{ is_numeric($robTankerMfoVal) ? number_format((float) $robTankerMfoVal, 0, ',', '.') : '' }}"
                       required placeholder="0">
            </div>
            <div>
                <label for="rob_tanker_hsd" class="mb-1 block text-xs font-medium text-gray-700">
                    ROB Tanker HSD (kL)
                </label>
                <input type="text" id="rob_tanker_hsd" name="rob_tanker_hsd" data-format-ribuan
                       class="w-48 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm tabular-nums focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                       value="{{ is_numeric($robTankerHsdVal) ? number_format((float) $robTankerHsdVal, 0, ',', '.') : '' }}"
                       required placeholder="0">
            </div>
            <button type="submit" data-loading-text="Loading..."
                    class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-brand-700">
                Hit API
            </button>
        </div>
    </form>

    @if($hasReports)
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3 py-1">
            <div class="flex flex-wrap items-center gap-4">
                <span class="text-sm font-medium text-gray-500">Filter port:</span>
                <label class="flex cursor-pointer select-none items-center gap-1.5 text-sm">
                    <input type="checkbox" id="cb-all" checked class="h-4 w-4 accent-brand-600">
                    <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-800">ALL</span>
                </label>
                <label class="flex cursor-pointer select-none items-center gap-1.5 text-sm">
                    <input type="checkbox" id="cb-jkt" checked class="h-4 w-4 accent-brand-600">
                    <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-800">IDJKT</span>
                </label>
                <label class="flex cursor-pointer select-none items-center gap-1.5 text-sm">
                    <input type="checkbox" id="cb-sub" checked class="h-4 w-4 accent-brand-600">
                    <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-800">IDSUB</span>
                </label>
                <span id="port-row-count" class="text-xs text-gray-500"></span>
            </div>
        </div>

        <div class="max-h-[70vh] w-full overflow-x-auto overflow-y-auto rounded-lg border border-gray-300">
            <table class="w-full border-separate border-spacing-0 text-center text-sm tabular-nums">
                <thead class="sticky top-0 z-20 bg-gray-100 text-gray-700">
                    <tr>
                        <th class="sticky left-0 top-0 z-30 border-b border-r border-gray-300 bg-gray-100 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Vessel ID</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Voyage</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Current Voyage</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">ETB</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Next Voyage</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">DTG</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Jarak Sisa (NM)</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Jarak Next (NM)</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">ROB MFO Sblm</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">ROB HSD Sblm</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Speed (kn)</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">ME (L/NM)</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">AE (L/hari)</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Sumber</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">ROB MFO Arrival</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">ROB HSD Arrival</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Kebutuhan MFO</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Kebutuhan HSD</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Safety Stock MFO</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Safety Stock HSD</th>
                        <th class="border-b border-r border-gray-300 bg-emerald-600 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide text-white whitespace-nowrap">Isi BBM MFO</th>
                        <th class="border-b border-r border-gray-300 bg-emerald-600 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide text-white whitespace-nowrap">Isi BBM HSD</th>
                        <th class="border-b border-r border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Keterangan</th>
                        <th class="border-b border-gray-300 px-3.5 py-3 text-xs font-semibold uppercase tracking-wide whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200" id="main-table-body">
                    @foreach($reports as $row)
                        @php
                            $portFrom = \Illuminate\Support\Str::upper(trim((string) ($row['current_route'] ?? '')));
                            $isNegativeRob = (bool) ($row['is_negative_rob'] ?? false);
                            $isiMfo = $row['isi_bbm_mfo'] ?? null;
                            $isiHsd = $row['isi_bbm_hsd'] ?? null;
                            $hasNextLegs = !empty($row['detail']['next_phase']['legs'] ?? []);
                        @endphp
                        <tr class="group {{ $isNegativeRob ? 'bg-red-100 hover:bg-red-200' : 'odd:bg-white even:bg-gray-50 hover:bg-brand-50' }}"
                            data-port="{{ $portFrom }}">
                            <td class="sticky left-0 z-10 border-b border-r border-gray-200 px-3.5 py-2.5 font-semibold text-gray-900 whitespace-nowrap {{ $isNegativeRob ? 'bg-red-100 group-hover:bg-red-200' : 'group-odd:bg-white group-even:bg-gray-50 group-hover:bg-brand-50' }}">
                                {{ $row['vessel_id'] }}
                            </td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $row['voyage'] ?? '-' }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $row['current_route'] ?: '-' }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $row['etb'] ?? '-' }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $row['next_route'] ?: '-' }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">
                                {{ is_numeric($row['dtg'] ?? null) ? $fmtInt($row['dtg']) : ($row['dtg'] ?? '-') }}
                            </td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $fmtInt($row['distance_current']) }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">
                                @if($hasNextLegs)
                                    <button type="button"
                                            data-show-leg-detail
                                            data-detail-index="{{ $loop->index }}"
                                            class="font-semibold text-brand-600 underline decoration-dotted hover:text-brand-800"
                                            title="Lihat rincian konsumsi per leg (Dari → Ke)">
                                        {{ is_numeric($row['distance_next'] ?? null) ? $fmtInt($row['distance_next']) : 'Detail' }}
                                    </button>
                                @else
                                    {{ $fmtInt($row['distance_next']) }}
                                @endif
                            </td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $fmtInt($row['rob_mfo_prev']) }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $fmtInt($row['rob_hsd_prev']) }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $fmtDec($row['speed'], 1) }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $fmtDec($row['me_l_nm'], 1) }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $fmtInt($row['hsd_per_day']) }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 text-xs text-gray-600 whitespace-nowrap">{{ $row['metric_source_label'] ?? '-' }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap {{ is_numeric($row['rob_mfo_effective'] ?? null) && $row['rob_mfo_effective'] < 0 ? 'font-bold text-red-700' : '' }}">
                                {{ $fmtInt($row['rob_mfo_effective']) }}
                            </td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap {{ is_numeric($row['rob_hsd_effective'] ?? null) && $row['rob_hsd_effective'] < 0 ? 'font-bold text-red-700' : '' }}">
                                {{ $fmtInt($row['rob_hsd_effective']) }}
                            </td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $fmtInt($row['kebutuhan_mfo']) }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $fmtInt($row['kebutuhan_hsd']) }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $fmtInt($row['safety_stock_mfo']) }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap">{{ $fmtInt($row['safety_stock_hsd']) }}</td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap {{ is_numeric($isiMfo) && $isiMfo > 0 ? 'bg-emerald-50 font-bold text-emerald-800' : '' }}">
                                {{ $fmtInt($isiMfo) }}
                            </td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 whitespace-nowrap {{ is_numeric($isiHsd) && $isiHsd > 0 ? 'bg-emerald-50 font-bold text-emerald-800' : '' }}">
                                {{ $fmtInt($isiHsd) }}
                            </td>
                            <td class="border-b border-r border-gray-200 px-3.5 py-2.5 text-left text-xs whitespace-nowrap {{ !empty($row['status_error']) ? 'font-semibold text-red-700' : 'text-gray-700' }}">
                                {{ $row['keterangan'] ?: '-' }}
                            </td>
                            <td class="border-b border-gray-200 px-3.5 py-2.5 whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    <button type="button"
                                            data-show-leg-detail
                                            data-detail-index="{{ $loop->index }}"
                                            class="rounded p-1 text-brand-600 transition hover:bg-brand-50 hover:text-brand-800"
                                            title="Detail Konsumsi Per Leg (Dari → Ke)">
                                        <i class="fas fa-route text-sm" aria-hidden="true"></i>
                                    </button>
                                    <button type="button"
                                            data-show-tanker-detail
                                            data-detail-index="{{ $loop->index }}"
                                            class="rounded p-1 text-amber-600 transition hover:bg-amber-50 hover:text-amber-700"
                                            title="Detail Alokasi ROB Tanker">
                                        <i class="fas fa-eye text-sm" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <script type="application/json" id="planning-details-data">@json(array_column($reports, 'detail'))</script>
        <x-refueling-planning.detail-modal />
    @elseif($hasFetchedPlanning ?? false)
        <p class="text-sm text-gray-500">Tidak ada data tersedia.</p>
    @endif
</x-page-card>
@endsection

@push('scripts')
    <script defer src="{{ asset('js/refueling-planning.js') }}?v={{ @filemtime(public_path('js/refueling-planning.js')) }}"></script>
@endpush
