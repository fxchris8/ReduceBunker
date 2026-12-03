@extends('layouts.app')

@section('title', 'Refueling Planning')

@section('content')
@php
    $excludeFromMain = [
        'BL ME Static', 'BL AE Static', 'BL ME Dynamic', 'BL AE Dynamic',
        'Kebutuhan MFO Static', 'Kebutuhan MFO Dynamic', 'Kebutuhan HSD Static',
        'Kebutuhan HSD Dynamic', 'Isi BBM MFO', 'Isi BBM HSD', 'Isi BBM MFO Static',
        'Isi BBM MFO Dynamic', 'Isi BBM HSD Static', 'Isi BBM HSD Dynamic', 'Keterangan',
        '_detail', '_distance_next_detail',
    ];
@endphp

<x-page-card
    id="refueling-planning-page"
    title="Refueling Planning"
    subtitle="Perencanaan kebutuhan & strategi bunkering MFO/HSD berdasarkan ROB tanker dan saldo">
    <x-flash-alerts :error="$error ?? null" class="mb-4" />

    <form id="planning-form" method="GET" action="{{ route('refueling-planning.index') }}" class="mb-4">
        <input type="hidden" name="hit_api" value="1">
        <div class="mb-4 flex flex-wrap items-end gap-4">
            <div>
                <label for="report_date" class="mb-1 block text-xs font-medium text-gray-700">
                    Tanggal Awal
                </label>
                <input type="date" id="report_date" name="report_date"
                       class="w-64 rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                       value="{{ request('report_date', session('planning_report_date_input', date('Y-m-d'))) }}">
            </div>
            <div>
                <label for="next_week_date" class="mb-1 block text-xs font-medium text-gray-700">
                    Tanggal Akhir
                </label>
                <input type="date" id="next_week_date" name="next_week_date"
                       class="w-64 rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                       value="{{ request('next_week_date', session('planning_next_week_date_input', date('Y-m-d', strtotime('+7 days')))) }}">
            </div>
        </div>
        <div class="mb-4 flex flex-wrap items-end gap-4">
            <h2 class="w-full text-sm font-semibold text-gray-900">ROB Tanker</h2>
            <div>
                <label for="rob_tanker_mfo" class="mb-1 block text-xs font-medium text-gray-700">
                    MFO (kL)
                </label>
                <input type="text" id="rob_tanker_mfo" name="rob_tanker_mfo" data-format-ribuan
                       class="w-48 rounded-md border border-gray-300 px-3 py-2 text-sm tabular-nums focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                       value="{{ request('rob_tanker_mfo', session('planning_robTankerMfo')) ? number_format((float) request('rob_tanker_mfo', session('planning_robTankerMfo')), 0, ',', '.') : '' }}"
                       required placeholder="0">
            </div>
            <div>
                <label for="rob_tanker_hsd" class="mb-1 block text-xs font-medium text-gray-700">
                    HSD (kL)
                </label>
                <input type="text" id="rob_tanker_hsd" name="rob_tanker_hsd" data-format-ribuan
                       class="w-48 rounded-md border border-gray-300 px-3 py-2 text-sm tabular-nums focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                       value="{{ request('rob_tanker_hsd', session('planning_robTankerHsd')) ? number_format((float) request('rob_tanker_hsd', session('planning_robTankerHsd')), 0, ',', '.') : '' }}"
                       required placeholder="0">
            </div>
            <div>
                <label for="harga_mfo" class="mb-1 block text-xs font-medium text-gray-700">
                    MFO Price (per L)
                </label>
                <input type="text" id="harga_mfo" name="harga_mfo" data-format-ribuan
                       class="w-48 rounded-md border border-gray-300 px-3 py-2 text-sm tabular-nums focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                       value="{{ request('harga_mfo', session('planning_hargaMfo')) ? number_format((float) request('harga_mfo', session('planning_hargaMfo')), 0, ',', '.') : '' }}"
                       required placeholder="0">
            </div>
            <div>
                <label for="harga_hsd" class="mb-1 block text-xs font-medium text-gray-700">
                    HSD Price (per L)
                </label>
                <input type="text" id="harga_hsd" name="harga_hsd" data-format-ribuan
                       class="w-48 rounded-md border border-gray-300 px-3 py-2 text-sm tabular-nums focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                       value="{{ request('harga_hsd', session('planning_hargaHsd')) ? number_format((float) request('harga_hsd', session('planning_hargaHsd')), 0, ',', '.') : '' }}"
                       required placeholder="0">
                <input type="hidden" id="harga_hsd_raw" name="harga_hsd_raw">
            </div>
        </div>
        <div class="mb-4 flex flex-wrap items-end gap-4">
            <div>
                <label for="input_saldo_rp" class="mb-1 block text-xs font-semibold text-gray-700">
                    Input Saldo (IDR)
                </label>
                <input type="text" id="input_saldo_rp" name="input_saldo_rp" data-format-ribuan
                       class="w-48 rounded-md border border-gray-300 px-3 py-2 text-sm tabular-nums focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600"
                       value="{{ request('input_saldo_rp', session('planning_input_saldo_rp')) ? number_format((float) request('input_saldo_rp', session('planning_input_saldo_rp')), 0, ',', '.') : '' }}"
                       required placeholder="0">
            </div>
            <button type="submit" data-loading-text="Loading..."
                    class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-brand-700">
                Hit API
            </button>
        </div>
    </form>

    @if(is_array($headerRows ?? null) && count($headerRows) > 0)
        <div class="mb-3 flex flex-wrap items-center gap-4 py-2">
            <span class="text-sm font-medium text-gray-500">Filter port:</span>
            <label class="flex cursor-pointer select-none items-center gap-1.5 text-sm">
                <input type="checkbox" id="cb-all" checked class="h-4 w-4 accent-brand-600">
                <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-medium">ALL</span>
            </label>
            <label class="flex cursor-pointer select-none items-center gap-1.5 text-sm">
                <input type="checkbox" id="cb-jkt" checked class="h-4 w-4 accent-brand-600">
                <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-medium">IDJKT</span>
            </label>
            <label class="flex cursor-pointer select-none items-center gap-1.5 text-sm">
                <input type="checkbox" id="cb-sub" checked class="h-4 w-4 accent-brand-600">
                <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-medium">IDSUB</span>
            </label>
            <span id="port-row-count" class="ml-auto text-xs text-gray-400"></span>
        </div>

        <div class="max-h-[450px] w-full overflow-x-auto overflow-y-auto rounded-md shadow-sm">
            <table class="w-full table-auto divide-y divide-gray-200 rounded border text-center text-sm tabular-nums">
                <thead class="sticky top-0 z-30 bg-gray-300">
                    <tr>
                        <th class="sticky left-0 top-0 z-40 border border-black bg-gray-300 px-4 py-2 text-center">
                            Vessel ID
                        </th>
                        @foreach($headerRows as $header)
                            @if($header !== 'Vessel ID' && !in_array($header, $excludeFromMain, true))
                                <th class="sticky top-0 z-30 border border-black bg-gray-300 px-4 py-2 text-center {{ in_array($header, ['Pengisian HSD', 'Pengisian MFO'], true) ? 'bg-green-500 text-white' : '' }}">
                                    {{ ucfirst($header) }}
                                </th>
                            @endif
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200" id="main-table-body">
                    @foreach($report as $row)
                        @php
                            $portFrom = \Illuminate\Support\Str::upper(trim((string) ($row['New Current Voyage (FROM)'] ?? '')));
                            $_robMfo = $row['ROB MFO Arrival'] ?? $row['ROB MFO Sebelumnya'] ?? null;
                            $_robHsd = $row['ROB HSD Arrival'] ?? $row['ROB HSD Sebelumnya'] ?? null;
                            $isNegativeRob = (is_numeric($_robMfo) && $_robMfo < 0) || (is_numeric($_robHsd) && $_robHsd < 0);
                        @endphp
                        <tr class="text-center {{ $isNegativeRob ? 'bg-red-200' : '' }}" data-port="{{ $portFrom }}">
                            <td class="sticky left-0 z-20 border border-black bg-inherit px-4 py-2 text-center font-semibold">
                                {{ $row['Vessel ID'] }}
                            </td>
                            @foreach($headerRows as $header)
                                @if($header !== 'Vessel ID' && !in_array($header, $excludeFromMain, true))
                                    <td class="border border-black px-4 py-2 text-center">
                                        {{ is_numeric($row[$header] ?? null) ? \App\Helpers\NumberFormatter::idFormat($row[$header]) : ($row[$header] ?? '') }}
                                    </td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-8">
            <h2 class="mb-3 text-base font-semibold text-gray-900">Rekomendasi Strategi Bunkering</h2>
            <div class="max-h-[450px] w-full overflow-x-auto overflow-y-auto rounded-md shadow-sm">
                <table class="w-full table-auto divide-y divide-gray-200 rounded border text-center text-sm tabular-nums">
                    <thead class="sticky top-0 z-20 bg-gray-300">
                        <tr>
                            <th rowspan="2" class="border border-black px-4 py-2 align-middle text-center">ID Vessel</th>
                            <th rowspan="2" class="border border-black px-4 py-2 align-middle text-center">ROB MFO</th>
                            <th rowspan="2" class="border border-black px-4 py-2 align-middle text-center">ROB HSD</th>
                            <th rowspan="2" class="border border-black px-4 py-2 align-middle text-center">Distance Next Voyage</th>
                            <th colspan="6" class="border border-black px-4 py-2 text-center">Static Baseline</th>
                            <th colspan="6" class="border border-black px-4 py-2 text-center">Dynamic Baseline</th>
                            <th rowspan="2" class="border border-black px-4 py-2 align-middle text-center">Pilih Strategi</th>
                            <th rowspan="2" class="border border-black px-4 py-2 align-middle text-center">Keterangan</th>
                            <th rowspan="2" class="border border-black px-4 py-2 align-middle text-center">Aksi</th>
                        </tr>
                        <tr>
                            <th class="border border-black px-4 py-2 text-center">Baseline ME</th>
                            <th class="border border-black px-4 py-2 text-center">Baseline AE</th>
                            <th class="border border-black px-4 py-2 text-center">Kebutuhan MFO</th>
                            <th class="border border-black px-4 py-2 text-center">Kebutuhan HSD</th>
                            <th class="border border-black px-4 py-2 text-center">Isi BBM MFO</th>
                            <th class="border border-black px-4 py-2 text-center">Isi BBM HSD</th>
                            <th class="border border-black px-4 py-2 text-center">Baseline ME</th>
                            <th class="border border-black px-4 py-2 text-center">Baseline AE</th>
                            <th class="border border-black px-4 py-2 text-center">Kebutuhan MFO</th>
                            <th class="border border-black px-4 py-2 text-center">Kebutuhan HSD</th>
                            <th class="border border-black px-4 py-2 text-center">Isi BBM MFO</th>
                            <th class="border border-black px-4 py-2 text-center">Isi BBM HSD</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200" id="rekom-table-body">
                        @foreach($report as $row)
                            @php
                                $robMfo = $row['ROB MFO Arrival'] ?? $row['ROB MFO Berthing'] ?? $row['ROB MFO Sebelumnya'] ?? '';
                                $robHsd = $row['ROB HSD Arrival'] ?? $row['ROB HSD Berthing'] ?? $row['ROB HSD Sebelumnya'] ?? '';
                                $distanceNextVoyage = $row['Jarak Next Voyage'] ?? '';
                                $blMeStatic = $row['BL ME Static'] ?? '';
                                $blAeStatic = $row['BL AE Static'] ?? '';
                                $blMeDynamic = $row['BL ME Dynamic'] ?? '';
                                $blAeDynamic = $row['BL AE Dynamic'] ?? '';
                                $kebutuhanMfoStatic = $row['Kebutuhan MFO Static'] ?? '';
                                $kebutuhanMfoDynamic = $row['Kebutuhan MFO Dynamic'] ?? '';
                                $kebutuhanHsdStatic = $row['Kebutuhan HSD Static'] ?? '';
                                $kebutuhanHsdDynamic = $row['Kebutuhan HSD Dynamic'] ?? '';
                                $isiBbmMfoStatic = $row['Isi BBM MFO Static'] ?? '';
                                $isiBbmMfoDynamic = $row['Isi BBM MFO Dynamic'] ?? '';
                                $isiBbmHsdStatic = $row['Isi BBM HSD Static'] ?? '';
                                $isiBbmHsdDynamic = $row['Isi BBM HSD Dynamic'] ?? '';
                                $keterangan = $row['Keterangan'] ?? '';
                                $portFrom = \Illuminate\Support\Str::upper(trim((string) ($row['New Current Voyage (FROM)'] ?? '')));
                                $isNegativeRob = (is_numeric($robMfo) && $robMfo < 0) || (is_numeric($robHsd) && $robHsd < 0);
                            @endphp
                            <tr class="text-center {{ $isNegativeRob ? 'bg-red-200' : '' }}" data-port="{{ $portFrom }}">
                                <td class="border border-black px-4 py-2 text-center font-semibold">{{ $row['Vessel ID'] ?? '' }}</td>
                                <td class="border border-black px-4 py-2 text-center">{{ is_numeric($robMfo) ? number_format(floor($robMfo / 1000) * 1000, 0, ',', '.') : $robMfo }}</td>
                                <td class="border border-black px-4 py-2 text-center">{{ is_numeric($robHsd) ? number_format(floor($robHsd / 1000) * 1000, 0, ',', '.') : $robHsd }}</td>
                                <td class="border border-black px-4 py-2 text-center">
                                    @if(!empty($row['_distance_next_detail']) && is_numeric($distanceNextVoyage))
                                        <button type="button"
                                                data-show-distance-detail
                                                data-distance-detail="{{ json_encode($row['_distance_next_detail']) }}"
                                                data-vessel="{{ $row['Vessel ID'] ?? '' }}"
                                                data-route="{{ $row['Next Voyage (Sailing Route)'] ?? '' }}"
                                                class="font-semibold text-brand-600 underline decoration-dotted hover:text-brand-800">
                                            {{ \App\Helpers\NumberFormatter::idFormat($distanceNextVoyage) }}
                                        </button>
                                    @else
                                        {{ is_numeric($distanceNextVoyage) ? \App\Helpers\NumberFormatter::idFormat($distanceNextVoyage) : $distanceNextVoyage }}
                                    @endif
                                </td>
                                <td class="border border-black px-4 py-2 text-center">{{ is_numeric($blMeStatic) ? number_format($blMeStatic, 0, ',', '.') : $blMeStatic }}</td>
                                <td class="border border-black px-4 py-2 text-center">{{ is_numeric($blAeStatic) ? number_format($blAeStatic, 0, ',', '.') : $blAeStatic }}</td>
                                <td class="border border-black px-4 py-2 text-center {{ !empty($kebutuhanMfoStatic) && $kebutuhanMfoStatic != 0 ? 'bg-yellow-100 font-bold' : '' }}">{{ is_numeric($kebutuhanMfoStatic) ? number_format($kebutuhanMfoStatic, 0, ',', '.') : $kebutuhanMfoStatic }}</td>
                                <td class="border border-black px-4 py-2 text-center {{ !empty($kebutuhanHsdStatic) && $kebutuhanHsdStatic != 0 ? 'bg-yellow-100 font-bold' : '' }}">{{ is_numeric($kebutuhanHsdStatic) ? number_format($kebutuhanHsdStatic, 0, ',', '.') : $kebutuhanHsdStatic }}</td>
                                <td class="border border-black px-4 py-2 text-center {{ !empty($isiBbmMfoStatic) && $isiBbmMfoStatic != 0 ? 'bg-yellow-100 font-bold' : '' }}">{{ is_numeric($isiBbmMfoStatic) ? number_format($isiBbmMfoStatic, 0, ',', '.') : $isiBbmMfoStatic }}</td>
                                <td class="border border-black px-4 py-2 text-center {{ !empty($isiBbmHsdStatic) && $isiBbmHsdStatic != 0 ? 'bg-yellow-100 font-bold' : '' }}">{{ is_numeric($isiBbmHsdStatic) ? number_format($isiBbmHsdStatic, 0, ',', '.') : $isiBbmHsdStatic }}</td>
                                <td class="border border-black px-4 py-2 text-center">{{ is_numeric($blMeDynamic) ? number_format($blMeDynamic, 0, ',', '.') : $blMeDynamic }}</td>
                                <td class="border border-black px-4 py-2 text-center">{{ is_numeric($blAeDynamic) ? number_format($blAeDynamic, 0, ',', '.') : $blAeDynamic }}</td>
                                <td class="border border-black px-4 py-2 text-center {{ !empty($kebutuhanMfoDynamic) && $kebutuhanMfoDynamic != 0 ? 'bg-yellow-100 font-bold' : '' }}">{{ is_numeric($kebutuhanMfoDynamic) ? number_format($kebutuhanMfoDynamic, 0, ',', '.') : $kebutuhanMfoDynamic }}</td>
                                <td class="border border-black px-4 py-2 text-center {{ !empty($kebutuhanHsdDynamic) && $kebutuhanHsdDynamic != 0 ? 'bg-yellow-100 font-bold' : '' }}">{{ is_numeric($kebutuhanHsdDynamic) ? number_format($kebutuhanHsdDynamic, 0, ',', '.') : $kebutuhanHsdDynamic }}</td>
                                <td class="border border-black px-4 py-2 text-center {{ !empty($isiBbmMfoDynamic) && $isiBbmMfoDynamic != 0 ? 'bg-yellow-100 font-bold' : '' }}">{{ is_numeric($isiBbmMfoDynamic) ? number_format($isiBbmMfoDynamic, 0, ',', '.') : $isiBbmMfoDynamic }}</td>
                                <td class="border border-black px-4 py-2 text-center {{ !empty($isiBbmHsdDynamic) && $isiBbmHsdDynamic != 0 ? 'bg-purple-100 font-bold' : '' }}">{{ is_numeric($isiBbmHsdDynamic) ? number_format($isiBbmHsdDynamic, 0, ',', '.') : $isiBbmHsdDynamic }}</td>
                                <td class="border border-black px-4 py-2 text-center">
                                    <select name="strategies[{{ $row['Vessel ID'] ?? '' }}]" form="planning-form" data-strategy-select
                                            class="rounded border border-gray-300 bg-gray-50 px-2 py-1 text-sm font-medium focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                                        <option value="static" @selected(($row['Strategi'] ?? 'static') == 'static')>Static</option>
                                        <option value="dynamic" @selected(($row['Strategi'] ?? 'static') == 'dynamic')>Dynamic</option>
                                    </select>
                                </td>
                                <td class="border border-black px-4 py-2 text-center">{{ $keterangan }}</td>
                                <td class="border border-black px-4 py-2 text-center">
                                    @if(isset($row['_detail']))
                                        <button type="button"
                                                data-show-bunkering-detail
                                                data-bunkering-detail="{{ json_encode($row['_detail']) }}"
                                                data-vessel="{{ $row['Vessel ID'] ?? '' }}"
                                                class="rounded p-1 text-amber-500 transition hover:bg-amber-50 hover:text-amber-600"
                                                title="Detail Bunkering">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="inline h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-4 flex justify-end">
            <form method="POST" action="{{ route('file.refueling.download') }}" class="mt-4">
                @csrf
                <button type="submit"
                        class="rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-emerald-700">
                    Download
                </button>
            </form>
        </div>

        <x-refueling-planning.detail-modal />
    @elseif($hasFetchedPlanning ?? false)
        <p class="text-sm text-gray-500">Tidak ada data tersedia.</p>
    @endif
</x-page-card>
@endsection

@push('scripts')
    <script defer src="{{ asset('js/refueling-planning.js') }}?v={{ @filemtime(public_path('js/refueling-planning.js')) }}"></script>
@endpush
