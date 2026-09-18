@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
@php
    $columns = [
        'me_mfo' => 'ME MFO',
        'me_hsd' => 'ME HSD',
        'ae_mfo' => 'AE MFO',
        'ae_hsd' => 'AE HSD',
        'boiler_hsd' => 'Boiler HSD',
        'boiler_mfo' => 'Boiler MFO',
        'genset_consum_hsd' => 'Genset Consumption',
    ];
@endphp

<style>
    [x-cloak] { display: none !important; }
</style>

<div class="container mx-auto px-4 py-6" x-data="dashboardComponent()">
    <div class="rounded-lg bg-white shadow-md">
        <div class="border-b bg-gray-50 px-4 py-4">
            <h1 class="text-xl font-bold">Dashboard Konsumsi Bulanan</h1>
        </div>

        <div class="p-6">
            @if(session('success'))
                <div class="mb-4 rounded-md bg-green-50 p-4 text-sm text-green-700 border border-green-200 flex items-center justify-between shadow-sm">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-check-circle text-green-600 text-base"></i>
                        <span class="font-medium">{{ session('success') }}</span>
                    </div>
                </div>
            @endif

            @if(session('error'))
                <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-700 border border-red-200 flex items-center justify-between shadow-sm">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-exclamation-circle text-red-600 text-base"></i>
                        <span class="font-medium">{{ session('error') }}</span>
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap items-end justify-between gap-3">
                <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-end gap-3">
                    <div>
                        <label for="report_month" class="mb-1 block text-sm font-medium text-gray-700">
                            Bulan Laporan
                        </label>
                        <input type="month" id="report_month" name="report_month"
                            value="{{ $reportMonth }}"
                            class="w-64 rounded-md border border-gray-300 px-4 py-2">
                        @error('report_month')
                            <p class="mt-1 text-sm text-red-600">Format bulan tidak valid.</p>
                        @enderror
                    </div>
                    <button type="submit" class="rounded-md bg-blue-600 px-4 py-2 text-white hover:bg-blue-700">
                        Tampilkan
                    </button>
                    <a href="{{ route('dashboard.export', ['report_month' => $reportMonth]) }}"
                       target="_blank"
                       class="rounded-md bg-green-600 px-4 py-2 text-white hover:bg-green-700 inline-flex items-center gap-1.5 shadow-sm transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Download</span>
                    </a>
                </form>

                @if(!empty($missingDates))
                    <div x-data="{ syncModalOpen: false, selectedDate: '{{ end($missingDates) }}', submitting: false }">
                        <button type="button"
                            @click="syncModalOpen = true"
                            class="rounded-md bg-amber-500 hover:bg-amber-600 px-4 py-2 text-white font-medium inline-flex items-center gap-2 shadow-sm transition-all">
                            <i class="fas fa-arrows-rotate"></i>
                            <span>Sync Data ({{ count($missingDates) }})</span>
                        </button>

                        <!-- Modal Sync -->
                        <div x-show="syncModalOpen" x-cloak @keydown.escape.window="if (!submitting) syncModalOpen = false" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                            <!-- Backdrop -->
                            <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity" @click="if (!submitting) syncModalOpen = false"></div>

                            <!-- Modal Content -->
                            <div class="relative bg-white rounded-lg shadow-xl w-full max-w-md overflow-hidden z-10" @click.stop>
                                <div class="bg-gray-800 px-4 py-3 flex items-center justify-between text-white">
                                    <h3 class="font-semibold text-sm flex items-center gap-2">
                                        <i class="fas fa-arrows-rotate text-amber-400"></i>
                                        <span>Sinkronisasi Data Bunker</span>
                                    </h3>
                                    <button type="button" @click="if (!submitting) syncModalOpen = false" class="text-gray-400 hover:text-white">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>

                                <form method="POST" action="{{ route('dashboard.sync-date') }}" @submit="submitting = true" class="p-5 space-y-4">
                                    @csrf
                                    <div>
                                        <p class="text-xs text-gray-500 mb-2">Ditemukan data yang belum tersinkronisasi di bulan ini:</p>
                                        <label for="sync_date" class="block text-sm font-medium text-gray-700 mb-1">
                                            Pilih Tanggal:
                                        </label>
                                        <select id="sync_date" name="date" x-model="selectedDate" class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none">
                                            @foreach($missingDates as $mDate)
                                                <option value="{{ $mDate }}">
                                                    {{ \Carbon\Carbon::parse($mDate)->locale('id')->translatedFormat('l, d F Y') }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="flex items-center justify-end gap-2 pt-3 border-t">
                                        <button type="button"
                                            @click="syncModalOpen = false"
                                            :disabled="submitting"
                                            class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-md">
                                            Batal
                                        </button>
                                        <button type="submit"
                                            :disabled="submitting"
                                            class="rounded-md bg-amber-500 hover:bg-amber-600 px-4 py-2 text-white text-sm font-medium inline-flex items-center gap-2 shadow-sm transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                                            <i class="fas fa-arrows-rotate" :class="{ 'fa-spin': submitting }"></i>
                                            <span x-text="submitting ? 'Menyinkronkan...' : 'Mulai Sinkronisasi'">Mulai Sinkronisasi</span>
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            <!-- Top Dashboard Overview Grid: Left (MFO & HSD Doughnuts) vs Right (YTD & Top 10) -->
            <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <!-- SISI KIRI: Doughnut MFO & HSD Bersebelahan -->
                <div class="grid h-full grid-cols-1 gap-4 sm:grid-cols-2">
                    <!-- Kolom MFO -->
                    <div class="flex h-full flex-col gap-3">
                        <!-- Total Konsumsi MFO Card -->
                        <div class="rounded-lg bg-amber-500 px-4 py-3 text-white shadow-sm">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-100">Total Konsumsi MFO</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums">
                                <span x-text="formatNumber(mainSummary.total_mfo)"></span> <span class="text-xl font-semibold text-white">L</span>
                            </p>
                        </div>

                        <!-- Doughnut MFO Box -->
                        <div class="flex flex-1 flex-col items-center justify-between rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                            <div class="w-full flex items-center justify-between border-b border-gray-100 pb-2 mb-2">
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-700">Proporsi MFO</h4>
                                <span class="text-[10px] text-gray-400">Bulanan</span>
                            </div>
                            <div class="relative h-44 w-44 my-1 flex-shrink-0 flex items-center justify-center">
                                <canvas id="mainMfoChart"></canvas>
                            </div>
                            <!-- Tabel Detail Breakdown MFO di Bawah Chart -->
                            <div class="w-full mt-3 overflow-x-auto border-t border-gray-100 pt-2">
                                <table class="w-full text-xs">
                                    <thead>
                                        <tr class="border-b border-gray-100 text-[10px] text-gray-400 uppercase tracking-wider">
                                            <th class="pb-1 text-left font-medium">Jenis</th>
                                            <th class="pb-1 text-right font-medium">Konsumsi</th>
                                            <th class="pb-1 text-right font-medium">Porsi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 text-gray-700">
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#F59E0B] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">Boiler</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.mfo_breakdown.boiler)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-amber-600 whitespace-nowrap" x-text="getPercentage(mainSummary.mfo_breakdown.boiler, mainSummary.total_mfo)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#2563EB] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">ME</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.mfo_breakdown.me)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-blue-600 whitespace-nowrap" x-text="getPercentage(mainSummary.mfo_breakdown.me, mainSummary.total_mfo)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#10B981] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">AE</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.mfo_breakdown.ae)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-emerald-600 whitespace-nowrap" x-text="getPercentage(mainSummary.mfo_breakdown.ae, mainSummary.total_mfo)"></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Kolom HSD -->
                    <div class="flex h-full flex-col gap-3">
                        <!-- Total Konsumsi HSD Card -->
                        <div class="rounded-lg bg-blue-600 px-4 py-3 text-white shadow-sm">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-blue-100">Total Konsumsi HSD</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums">
                                <span x-text="formatNumber(mainSummary.total_hsd)"></span> <span class="text-xl font-semibold text-white">L</span>
                            </p>
                        </div>

                        <!-- Doughnut HSD Box -->
                        <div class="flex flex-1 flex-col items-center justify-between rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                            <div class="w-full flex items-center justify-between border-b border-gray-100 pb-2 mb-2">
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-700">Proporsi HSD</h4>
                                <span class="text-[10px] text-gray-400">Bulanan</span>
                            </div>
                            <div class="relative h-44 w-44 my-1 flex-shrink-0 flex items-center justify-center">
                                <canvas id="mainHsdChart"></canvas>
                            </div>
                            <!-- Tabel Detail Breakdown HSD di Bawah Chart -->
                            <div class="w-full mt-3 overflow-x-auto border-t border-gray-100 pt-2">
                                <table class="w-full text-xs">
                                    <thead>
                                        <tr class="border-b border-gray-100 text-[10px] text-gray-400 uppercase tracking-wider">
                                            <th class="pb-1 text-left font-medium">Jenis</th>
                                            <th class="pb-1 text-right font-medium">Konsumsi</th>
                                            <th class="pb-1 text-right font-medium">Porsi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 text-gray-700">
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#EA580C] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">Boiler</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.boiler)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-orange-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.boiler, mainSummary.total_hsd)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#2563EB] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">ME</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.me)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-blue-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.me, mainSummary.total_hsd)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#10B981] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">AE</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.ae)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-emerald-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.ae, mainSummary.total_hsd)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#7C3AED] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">Genset</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.genset)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-purple-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.genset, mainSummary.total_hsd)"></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SISI KANAN: Bar Chart YTD & Top 10 Vessel Horizontal Bar Chart -->
                <div class="flex h-full flex-col gap-4">
                    <!-- Card 1: YTD Bar Chart -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                            <div>
                                <h4 class="text-sm font-semibold text-gray-800">Tren Konsumsi {{ $reportYear }}</h4>
                                <p class="text-[11px] text-gray-500">Januari – {{ $reportMonthLabel }}</p>
                            </div>
                            <div class="flex items-center gap-3 text-xs">
                                <span class="inline-flex items-center gap-1 text-gray-600">
                                    <span class="h-2.5 w-2.5 rounded-sm bg-[#F59E0B]"></span> MFO
                                </span>
                                <span class="inline-flex items-center gap-1 text-gray-600">
                                    <span class="h-2.5 w-2.5 rounded-sm bg-[#2563EB]"></span> HSD
                                </span>
                            </div>
                        </div>
                        <div class="relative h-48 w-full mt-3">
                            <canvas id="mainYtdBarChart"></canvas>
                        </div>
                    </div>

                    <!-- Card 2: Top 5 Vessel Horizontal Bar Chart -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm hover:border-gray-300 transition-colors cursor-pointer"
                         @click="openAllVesselsModal()">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                            <div>
                                <h4 class="text-sm font-semibold text-gray-800">Top 5 Vessel</h4>
                                <p class="text-[11px] text-gray-500">Konsumsi {{ $reportMonthLabel }}</p>
                            </div>
                            <!-- Toggle Button MFO / HSD -->
                            <div class="inline-flex rounded-md shadow-sm p-0.5 bg-gray-100" role="group" @click.stop>
                                <button type="button"
                                        @click.stop="setTopVesselFuel('mfo')"
                                        :class="topVesselFuel === 'mfo' ? 'bg-amber-500 text-white font-bold shadow-sm' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                        class="px-3 py-1 text-xs rounded transition-colors duration-150">
                                    MFO
                                </button>
                                <button type="button"
                                        @click.stop="setTopVesselFuel('hsd')"
                                        :class="topVesselFuel === 'hsd' ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                        class="px-3 py-1 text-xs rounded transition-colors duration-150">
                                    HSD
                                </button>
                            </div>
                        </div>
                        <div class="relative mt-2 h-40 w-full">
                            <canvas id="mainTopVesselChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div>
                <div class="mt-6 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-xl font-semibold">Konsumsi {{ $reportMonthLabel }}</h2>
                        <p class="mt-1 text-sm text-gray-600">{{ $consumptions->count() }} vessel tercatat.</p>
                    </div>
                    <div class="flex flex-col items-end gap-2">
                        @if($lastSyncedAt)
                            <p class="text-sm text-gray-500">
                                Data terakhir disinkronkan: {{ $lastSyncedAt->format('d M Y H:i') }} WIB
                            </p>
                        @endif
                        <input type="text" x-model="search" placeholder="Filter Vessel ID..." class="border border-gray-300 rounded-md px-3 py-2 text-sm font-normal focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-blue-600">
                    </div>
                </div>

                @if($consumptions->isEmpty())
                    <p class="mt-6 rounded-md bg-gray-50 p-4 text-gray-500">
                        Belum ada data konsumsi untuk bulan yang dipilih.
                    </p>
                @else
                    <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">
                                <tr>
                                    <th scope="col" class="whitespace-nowrap px-4 py-3">Vessel ID</th>
                                    @foreach($columns as $label)
                                        <th scope="col" class="whitespace-nowrap px-4 py-3 text-right">{{ $label }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white text-gray-700">
                                @foreach($consumptions as $consumption)
                                    <tr x-show="search === '' || '{{ strtolower(addslashes($consumption->vessel_id)) }}'.includes(search.toLowerCase())" class="hover:bg-gray-50">
                                        <td class="whitespace-nowrap px-4 py-3 font-semibold text-gray-900 cursor-pointer hover:text-blue-600 hover:underline"
                                            @click="openDailyModal('{{ $consumption->vessel_id }}')">
                                            {{ $consumption->vessel_id }}
                                        </td>
                                        @foreach($columns as $column => $label)
                                            <td id="cell-{{ $consumption->vessel_id }}-{{ $column }}"
                                                @click="openDailyModal('{{ $consumption->vessel_id }}')"
                                                class="whitespace-nowrap px-4 py-3 text-right cursor-pointer hover:bg-blue-100 hover:text-blue-700 font-medium transition-colors">
                                                <span x-text="formatNumber(@js($consumption->{$column}))"></span>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-blue-50 font-semibold text-gray-800">
                                <tr>
                                    <th scope="row" class="whitespace-nowrap px-4 py-3 text-left">Total</th>
                                    @foreach($columns as $column => $label)
                                        <td id="footer-total-{{ $column }}" class="whitespace-nowrap px-4 py-3 text-right">
                                            <span x-text="formatNumber(@js($totalConsumption[$column]))"></span>
                                        </td>
                                    @endforeach
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- MODAL DETAIL KONSUMSI HARIAN -->
    <div x-show="modalOpen"
         x-cloak
         @keydown.escape.window="closeDailyModal()"
         class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <!-- Backdrop -->
        <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity"
             @click="closeDailyModal()"></div>

        <!-- Modal Dialog -->
        <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-7xl overflow-hidden max-h-[90vh] flex flex-col z-10"
             @click.stop>
            <!-- Header -->
            <div class="bg-gray-800 text-white px-6 py-4 flex justify-between items-center">
                <div>
                    <p class="text-xs text-gray-400 uppercase tracking-widest mb-0.5">Detail Konsumsi Harian</p>
                    <div class="flex items-center gap-2">
                        <h3 class="font-bold text-lg" x-text="vesselId"></h3>
                        <span class="text-gray-400">&bull;</span>
                        <span class="text-sm font-medium text-gray-300" x-text="reportMonthLabel || '{{ $reportMonthLabel }}'"></span>
                    </div>
                </div>
                <button type="button" @click="closeDailyModal()"
                        class="text-gray-400 hover:text-white transition-colors p-1.5 rounded-lg focus:outline-none"
                        aria-label="Tutup modal">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="p-6 overflow-y-auto overflow-x-hidden flex-1 relative" x-ref="modalBody" @scroll="handleModalScroll($event)">
                <!-- Loading State -->
                <div x-show="loading" class="py-12 flex flex-col items-center justify-center text-gray-500">
                    <div class="w-10 h-10 border-4 border-gray-200 border-t-blue-600 rounded-full animate-spin"></div>
                    <p class="mt-3 text-sm font-medium">Memuat data konsumsi...</p>
                </div>

                <!-- Error State -->
                <div x-show="!loading && error" class="bg-red-50 border border-red-200 rounded-lg p-4 text-center">
                    <p class="text-sm text-red-600" x-text="error"></p>
                    <button type="button"
                            @click="openDailyModal(vesselId)"
                            class="mt-2 inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded bg-red-600 text-white hover:bg-red-700">
                        Coba Lagi
                    </button>
                </div>

                <!-- Content State -->
                <div x-show="!loading && !error">
                    <!-- Success Toast Message -->
                    <div x-show="successMessage" x-cloak
                         class="mb-4 p-3 bg-green-50 border border-green-200 text-green-800 text-xs rounded-lg flex items-center justify-between shadow-sm">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-check-circle text-green-600 text-sm"></i>
                            <span x-text="successMessage" class="font-medium"></span>
                        </div>
                        <button type="button" @click="successMessage = ''" class="text-green-600 hover:text-green-800 font-bold px-1 text-base leading-none">&times;</button>
                    </div>

                    <!-- Empty State -->
                    <div x-show="dailyRows.length === 0" class="py-8 text-center text-gray-500 bg-gray-50 rounded-lg border border-dashed border-gray-300">
                        <p class="text-sm">Tidak ada data konsumsi harian untuk kapal ini pada bulan yang dipilih.</p>
                    </div>

                    <!-- 3-Column Top Overview Grid in Modal -->
                    <div x-show="dailyRows.length > 0" class="mb-6 grid grid-cols-1 gap-4 lg:grid-cols-12">
                        <!-- Kolom 1: MFO -->
                        <div class="flex flex-col gap-3 lg:col-span-3">
                            <!-- Total MFO Card -->
                            <div class="rounded-lg bg-amber-500 px-4 py-3 text-white shadow-sm">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-100">Total Konsumsi MFO</p>
                                <p class="mt-1 text-xl font-bold tabular-nums">
                                    <span x-text="formatNumber(modalSummary.total_mfo)"></span> <span class="text-base font-semibold text-amber-100">L</span>
                                </p>
                            </div>

                            <!-- Doughnut MFO Box -->
                            <div class="flex flex-1 flex-col items-center justify-between rounded-lg border border-gray-200 bg-white p-3 shadow-sm">
                                <div class="w-full flex items-center justify-between border-b border-gray-100 pb-1.5 mb-1.5">
                                    <h5 class="text-xs font-semibold text-gray-700">Proporsi MFO</h5>
                                    <span class="text-[10px] text-gray-400">Akumulasi harian</span>
                                </div>
                                <div class="relative h-36 w-36 my-1 flex-shrink-0 flex items-center justify-center">
                                    <canvas id="modalMfoChart"></canvas>
                                </div>
                                <!-- Breakdown Table di Bawah Chart -->
                                <div class="w-full mt-2 overflow-x-auto border-t border-gray-100 pt-2">
                                    <table class="w-full text-xs">
                                        <thead>
                                            <tr class="border-b border-gray-100 text-[10px] text-gray-400 uppercase tracking-wider">
                                                <th class="pb-1 text-left font-medium">Jenis</th>
                                                <th class="pb-1 text-right font-medium">Konsumsi</th>
                                                <th class="pb-1 text-right font-medium">Porsi</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-50 text-gray-700">
                                            <tr>
                                                <td class="py-1 flex items-center gap-1.5 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#F59E0B] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">Boiler</span>
                                                </td>
                                                <td class="py-1 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.mfo_breakdown.boiler)"></span> L
                                                </td>
                                                <td class="py-1 text-right font-bold text-amber-600 whitespace-nowrap" x-text="getPercentage(modalSummary.mfo_breakdown.boiler, modalSummary.total_mfo)"></td>
                                            </tr>
                                            <tr>
                                                <td class="py-1 flex items-center gap-1.5 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#2563EB] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">ME</span>
                                                </td>
                                                <td class="py-1 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.mfo_breakdown.me)"></span> L
                                                </td>
                                                <td class="py-1 text-right font-bold text-blue-600 whitespace-nowrap" x-text="getPercentage(modalSummary.mfo_breakdown.me, modalSummary.total_mfo)"></td>
                                            </tr>
                                            <tr>
                                                <td class="py-1 flex items-center gap-1.5 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#10B981] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">AE</span>
                                                </td>
                                                <td class="py-1 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.mfo_breakdown.ae)"></span> L
                                                </td>
                                                <td class="py-1 text-right font-bold text-emerald-600 whitespace-nowrap" x-text="getPercentage(modalSummary.mfo_breakdown.ae, modalSummary.total_mfo)"></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Kolom 2: HSD -->
                        <div class="flex flex-col gap-3 lg:col-span-3">
                            <!-- Total HSD Card -->
                            <div class="rounded-lg bg-blue-600 px-4 py-3 text-white shadow-sm">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-blue-100">Total Konsumsi HSD</p>
                                <p class="mt-1 text-xl font-bold tabular-nums">
                                    <span x-text="formatNumber(modalSummary.total_hsd)"></span> <span class="text-base font-semibold text-blue-100">L</span>
                                </p>
                            </div>

                            <!-- Doughnut HSD Box -->
                            <div class="flex flex-1 flex-col items-center justify-between rounded-lg border border-gray-200 bg-white p-3 shadow-sm">
                                <div class="w-full flex items-center justify-between border-b border-gray-100 pb-1.5 mb-1.5">
                                    <h5 class="text-xs font-semibold text-gray-700">Proporsi HSD</h5>
                                    <span class="text-[10px] text-gray-400">Akumulasi harian</span>
                                </div>
                                <div class="relative h-36 w-36 my-1 flex-shrink-0 flex items-center justify-center">
                                    <canvas id="modalHsdChart"></canvas>
                                </div>
                                <!-- Breakdown Table di Bawah Chart -->
                                <div class="w-full mt-2 overflow-x-auto border-t border-gray-100 pt-2">
                                    <table class="w-full text-xs">
                                        <thead>
                                            <tr class="border-b border-gray-100 text-[10px] text-gray-400 uppercase tracking-wider">
                                                <th class="pb-1 text-left font-medium">Peralatan</th>
                                                <th class="pb-1 text-right font-medium">Konsumsi</th>
                                                <th class="pb-1 text-right font-medium">Porsi</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-50 text-gray-700">
                                            <tr>
                                                <td class="py-1 flex items-center gap-1.5 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#EA580C] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">Boiler</span>
                                                </td>
                                                <td class="py-1 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.hsd_breakdown.boiler)"></span> L
                                                </td>
                                                <td class="py-1 text-right font-bold text-orange-600 whitespace-nowrap" x-text="getPercentage(modalSummary.hsd_breakdown.boiler, modalSummary.total_hsd)"></td>
                                            </tr>
                                            <tr>
                                                <td class="py-1 flex items-center gap-1.5 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#2563EB] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">ME</span>
                                                </td>
                                                <td class="py-1 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.hsd_breakdown.me)"></span> L
                                                </td>
                                                <td class="py-1 text-right font-bold text-blue-600 whitespace-nowrap" x-text="getPercentage(modalSummary.hsd_breakdown.me, modalSummary.total_hsd)"></td>
                                            </tr>
                                            <tr>
                                                <td class="py-1 flex items-center gap-1.5 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#10B981] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">AE</span>
                                                </td>
                                                <td class="py-1 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.hsd_breakdown.ae)"></span> L
                                                </td>
                                                <td class="py-1 text-right font-bold text-emerald-600 whitespace-nowrap" x-text="getPercentage(modalSummary.hsd_breakdown.ae, modalSummary.total_hsd)"></td>
                                            </tr>
                                            <tr>
                                                <td class="py-1 flex items-center gap-1.5 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#7C3AED] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">Genset</span>
                                                </td>
                                                <td class="py-1 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.hsd_breakdown.genset)"></span> L
                                                </td>
                                                <td class="py-1 text-right font-bold text-purple-600 whitespace-nowrap" x-text="getPercentage(modalSummary.hsd_breakdown.genset, modalSummary.total_hsd)"></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Kolom 3: Line Chart YTD & Card Avg -->
                        <div class="flex flex-col gap-3 lg:col-span-6">
                            <!-- Card Line Chart Tren Konsumsi YTD Kapal -->
                            <div class="flex-1 rounded-lg border border-gray-200 bg-white p-3.5 shadow-sm flex flex-col justify-between">
                                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2.5">
                                    <div>
                                        <h5 class="text-xs font-semibold text-gray-800">Tren Konsumsi <span x-text="modalVesselYtd?.year || ''"></span></h5>
                                        <p class="text-[10px] text-gray-400">Januari – <span x-text="reportMonthLabel || ''"></span></p>
                                    </div>

                                    <!-- Filter Metrik: mfo, hsd, me_mfo, ae_mfo, me_hsd, ae_hsd -->
                                    <div class="inline-flex flex-wrap rounded-md bg-gray-100 p-0.5 shadow-sm" role="group">
                                        <button type="button"
                                                @click="setModalLineMetric('mfo')"
                                                :class="modalLineMetric === 'mfo' ? 'bg-amber-500 text-white font-bold shadow-sm' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors duration-150">
                                            Total MFO
                                        </button>
                                        <button type="button"
                                                @click="setModalLineMetric('hsd')"
                                                :class="modalLineMetric === 'hsd' ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors duration-150">
                                            Total HSD
                                        </button>
                                        <button type="button"
                                                @click="setModalLineMetric('me_mfo')"
                                                :class="modalLineMetric === 'me_mfo' ? 'bg-amber-600 text-white font-bold shadow-sm' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors duration-150">
                                            ME MFO
                                        </button>
                                        <button type="button"
                                                @click="setModalLineMetric('ae_mfo')"
                                                :class="modalLineMetric === 'ae_mfo' ? 'bg-emerald-600 text-white font-bold shadow-sm' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors duration-150">
                                            AE MFO
                                        </button>
                                        <button type="button"
                                                @click="setModalLineMetric('me_hsd')"
                                                :class="modalLineMetric === 'me_hsd' ? 'bg-blue-700 text-white font-bold shadow-sm' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors duration-150">
                                            ME HSD
                                        </button>
                                        <button type="button"
                                                @click="setModalLineMetric('ae_hsd')"
                                                :class="modalLineMetric === 'ae_hsd' ? 'bg-teal-600 text-white font-bold shadow-sm' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors duration-150">
                                            AE HSD
                                        </button>
                                    </div>
                                </div>

                                <div class="relative h-44 w-full mt-2">
                                    <canvas id="modalYtdLineChart"></canvas>
                                </div>
                            </div>

                            <!-- 4 Card Avg di bawah Line Chart -->
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                <div class="rounded-lg bg-indigo-600 px-3 py-2.5 text-white shadow-sm">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-indigo-100">Avg ME (L / Jam)</p>
                                    <p class="mt-0.5 text-lg font-bold tabular-nums">
                                        <span x-text="formatNumber(modalAverages.avg_me_per_hour)"></span> <span class="text-xs font-semibold text-indigo-100">L/hr</span>
                                    </p>
                                    <p class="mt-0.5 text-[10px] text-indigo-200 truncate">
                                        Eff. Steam: <span class="font-medium text-white" x-text="formatNumber(modalAverages.total_steam_time)"></span> Jam
                                    </p>
                                </div>

                                <div class="rounded-lg bg-purple-600 px-3 py-2.5 text-white shadow-sm">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-purple-100">Avg ME (L / Hari)</p>
                                    <p class="mt-0.5 text-lg font-bold tabular-nums">
                                        <span x-text="formatNumber(modalAverages.avg_me_per_day)"></span> <span class="text-xs font-semibold text-purple-100">L/day</span>
                                    </p>
                                    <p class="mt-0.5 text-[10px] text-purple-200 truncate">
                                        Total ME: <span class="font-medium text-white" x-text="formatNumber(modalAverages.total_me)"></span> L
                                    </p>
                                </div>

                                <div class="rounded-lg bg-emerald-600 px-3 py-2.5 text-white shadow-sm">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-emerald-100">Avg AE + Genset</p>
                                    <p class="mt-0.5 text-lg font-bold tabular-nums">
                                        <span x-text="formatNumber(modalAverages.avg_ae_per_day)"></span> <span class="text-xs font-semibold text-emerald-100">L/day</span>
                                    </p>
                                    <p class="mt-0.5 text-[10px] text-emerald-200 truncate">
                                        Total AE: <span class="font-medium text-white" x-text="formatNumber(modalAverages.total_ae)"></span> L
                                    </p>
                                </div>

                                <div class="rounded-lg bg-teal-600 px-3 py-2.5 text-white shadow-sm">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-teal-100">Avg L / NM</p>
                                    <p class="mt-0.5 text-lg font-bold tabular-nums">
                                        <span x-text="formatNumber(modalAverages.avg_l_nm)"></span> <span class="text-xs font-semibold text-teal-100">L/NM</span>
                                    </p>
                                    <p class="mt-0.5 text-[10px] text-teal-200 truncate">
                                        Dist: <span class="font-medium text-white" x-text="formatNumber(modalAverages.total_steam_dist)"></span> NM
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Daily Breakdown Table (Unified All Fuels + Work Logs) -->
                    <div x-show="dailyRows.length > 0" x-ref="tableWrapper" class="overflow-x-auto rounded-lg border border-gray-200 shadow-sm bg-white">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead :style="tableHeaderTranslateY > 0 ? 'transform: translateY(' + tableHeaderTranslateY + 'px); z-index: 20; position: relative;' : ''"
                                   :class="tableHeaderTranslateY > 0 ? 'shadow-md' : ''"
                                   class="bg-gray-100 font-semibold uppercase tracking-wider text-gray-700 text-[12px]">
                                <tr class="border-b border-gray-300">
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-center w-10 border-b border-gray-300">No</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-left whitespace-nowrap border-b border-gray-300">Tanggal</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-center whitespace-nowrap border-b border-gray-300">Posisi</th>
                                    <th scope="col" class="bg-indigo-100 px-3 py-3 text-right whitespace-nowrap text-indigo-950 font-bold border-b border-indigo-200">Steam Time (hr)</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">ME MFO</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">ME HSD</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">AE MFO</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">AE HSD</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">Boiler HSD</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">Boiler MFO</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">Genset Consump.</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-left min-w-[180px] max-w-xs whitespace-normal border-b border-gray-300">Remarks</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-left min-w-[200px] max-w-sm whitespace-normal border-b border-gray-300">Engine Daily Work</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-left min-w-[200px] max-w-sm whitespace-normal border-b border-gray-300">Deck Daily Work</th>
                                    <template x-if="canEdit">
                                        <th scope="col" class="bg-gray-100 px-3 py-3 text-center w-24 whitespace-nowrap border-b border-gray-300">Aksi</th>
                                    </template>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white text-gray-700">
                                <template x-for="(row, idx) in dailyRows" :key="getRowKey(row)">
                                    <tr class="hover:bg-gray-50 transition-colors" :class="editingRowKey === getRowKey(row) ? 'bg-amber-50/70 ring-1 ring-amber-300' : ''">
                                        <td class="px-3 py-2 text-center text-gray-400 text-[11px]" x-text="idx + 1"></td>
                                        <td class="px-3 py-2 font-medium whitespace-nowrap text-gray-900" x-text="row.date_label"></td>
                                        <td class="px-3 py-2 text-center whitespace-nowrap">
                                            <span :class="row.session_type === 'port' ? 'bg-green-100 text-green-800 border border-green-200' : 'bg-blue-100 text-blue-800 border border-blue-200'"
                                                  class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider inline-block"
                                                  x-text="row.position_label"></span>
                                        </td>

                                        <!-- Steam Time (Read-only, At Sea only) -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium text-indigo-950 bg-indigo-50/20">
                                            <span x-text="row.session_type === 'sea' ? formatNumber(row.steam_time) : '-'"></span>
                                        </td>

                                        <!-- ME MFO -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.me_mfo)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.me_mfo"
                                                       class="w-20 text-right px-1.5 py-1 text-xs border border-gray-300 rounded focus:ring-1 focus:ring-blue-500 bg-white">
                                            </template>
                                        </td>

                                        <!-- ME HSD -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.me_hsd)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.me_hsd"
                                                       class="w-20 text-right px-1.5 py-1 text-xs border border-gray-300 rounded focus:ring-1 focus:ring-blue-500 bg-white">
                                            </template>
                                        </td>

                                        <!-- AE MFO -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.ae_mfo)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.ae_mfo"
                                                       class="w-20 text-right px-1.5 py-1 text-xs border border-gray-300 rounded focus:ring-1 focus:ring-blue-500 bg-white">
                                            </template>
                                        </td>

                                        <!-- AE HSD -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.ae_hsd)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.ae_hsd"
                                                       class="w-20 text-right px-1.5 py-1 text-xs border border-gray-300 rounded focus:ring-1 focus:ring-blue-500 bg-white">
                                            </template>
                                        </td>

                                        <!-- Boiler HSD -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.boiler_hsd)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.boiler_hsd"
                                                       class="w-20 text-right px-1.5 py-1 text-xs border border-gray-300 rounded focus:ring-1 focus:ring-blue-500 bg-white">
                                            </template>
                                        </td>

                                        <!-- Boiler MFO -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.boiler_mfo)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.boiler_mfo"
                                                       class="w-20 text-right px-1.5 py-1 text-xs border border-gray-300 rounded focus:ring-1 focus:ring-blue-500 bg-white">
                                            </template>
                                        </td>

                                        <!-- Genset Consumption -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.genset_consum_hsd)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.genset_consum_hsd"
                                                       class="w-20 text-right px-1.5 py-1 text-xs border border-gray-300 rounded focus:ring-1 focus:ring-blue-500 bg-white">
                                            </template>
                                        </td>

                                        <!-- Remarks -->
                                        <td class="px-3 py-2 text-left text-gray-600 min-w-[180px] max-w-xs whitespace-pre-line text-[11px]">
                                            <span x-text="row.remarks"></span>
                                        </td>

                                        <!-- Engine Daily Work -->
                                        <td class="px-3 py-2 text-left text-gray-600 min-w-[200px] max-w-sm whitespace-pre-line text-[11px]">
                                            <span x-text="row.engine_daily_work"></span>
                                        </td>

                                        <!-- Deck Daily Work -->
                                        <td class="px-3 py-2 text-left text-gray-600 min-w-[200px] max-w-sm whitespace-pre-line text-[11px]">
                                            <span x-text="row.deck_daily_work"></span>
                                        </td>

                                        <!-- Action Column (Admin Only) -->
                                        <template x-if="canEdit">
                                            <td class="px-3 py-2 text-center whitespace-nowrap">
                                                <template x-if="editingRowKey !== getRowKey(row)">
                                                    <button type="button" @click="startEdit(row)"
                                                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-gray-600 hover:text-blue-600 hover:bg-blue-50 rounded transition-colors"
                                                            title="Edit baris">
                                                        <i class="fas fa-edit"></i>
                                                        <span>Edit</span>
                                                    </button>
                                                </template>
                                                <template x-if="editingRowKey === getRowKey(row)">
                                                    <div class="inline-flex items-center gap-1.5">
                                                        <button type="button" @click="saveRow(row)" :disabled="editRowForm.saving"
                                                                class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded bg-green-600 text-white hover:bg-green-700 disabled:opacity-50 transition-colors shadow-sm"
                                                                title="Simpan perubahan">
                                                            <template x-if="!editRowForm.saving">
                                                                <span class="flex items-center gap-1"><i class="fas fa-check"></i> Simpan</span>
                                                            </template>
                                                            <template x-if="editRowForm.saving">
                                                                <span class="flex items-center gap-1"><i class="fas fa-spinner fa-spin"></i></span>
                                                            </template>
                                                        </button>
                                                        <button type="button" @click="cancelEdit()" :disabled="editRowForm.saving"
                                                                class="inline-flex items-center px-2 py-1 text-xs font-medium rounded bg-gray-200 text-gray-700 hover:bg-gray-300 disabled:opacity-50 transition-colors"
                                                                title="Batal">
                                                            <i class="fas fa-times"></i>
                                                        </button>
                                                    </div>
                                                </template>
                                            </td>
                                        </template>
                                    </tr>
                                </template>
                            </tbody>
                            <tfoot class="bg-blue-50 font-semibold text-gray-800 border-t-2 border-blue-200">
                                <tr>
                                    <th scope="row" colspan="3" class="px-3 py-3 text-left">Total Akumulasi</th>
                                    <td class="px-3 py-3 text-right text-indigo-950 font-bold bg-indigo-50/40" x-text="formatNumber(totals.steam_time ? totals.steam_time.total : 0)"></td>
                                    <td class="px-3 py-3 text-right text-blue-950 font-bold" x-text="formatNumber(totals.me_mfo ? totals.me_mfo.total : 0)"></td>
                                    <td class="px-3 py-3 text-right text-blue-950 font-bold" x-text="formatNumber(totals.me_hsd ? totals.me_hsd.total : 0)"></td>
                                    <td class="px-3 py-3 text-right text-blue-950 font-bold" x-text="formatNumber(totals.ae_mfo ? totals.ae_mfo.total : 0)"></td>
                                    <td class="px-3 py-3 text-right text-blue-950 font-bold" x-text="formatNumber(totals.ae_hsd ? totals.ae_hsd.total : 0)"></td>
                                    <td class="px-3 py-3 text-right text-blue-950 font-bold" x-text="formatNumber(totals.boiler_hsd ? totals.boiler_hsd.total : 0)"></td>
                                    <td class="px-3 py-3 text-right text-blue-950 font-bold" x-text="formatNumber(totals.boiler_mfo ? totals.boiler_mfo.total : 0)"></td>
                                    <td class="px-3 py-3 text-right text-blue-950 font-bold" x-text="formatNumber(totals.genset_consum_hsd ? totals.genset_consum_hsd.total : 0)"></td>
                                    <td colspan="3" class="px-3 py-3"></td>
                                    <template x-if="canEdit">
                                        <td class="px-3 py-3"></td>
                                    </template>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="bg-gray-50 px-6 py-3 border-t border-gray-200 flex justify-end gap-3">
                <a :href="`{{ route('dashboard.daily-detail.export') }}?vessel_id=${encodeURIComponent(vesselId)}&report_month=${encodeURIComponent('{{ $reportMonth }}')}`"
                    target="_blank"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md bg-green-600 text-white hover:bg-green-700 transition-colors shadow-sm"
                    download>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span>Download</span>
                </a> 
                <button type="button" @click="closeDailyModal()"
                        class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:ay-100 transition-colors">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- All Vessels Modal-->
    <div x-show="allVesselsModalOpen" x-cloak @keydown.escape.window="closeAllVesselsModal()" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <!-- Backdrop -->
        <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity"
             @click="closeAllVesselsModal()"></div>

        <!-- Modal Dialog -->
        <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-4xl overflow-hidden max-h-[90vh] flex flex-col z-10"
             @click.stop>
            <!-- Header -->
            <div class="bg-gray-800 flex items-center justify-between border-b border-gray-100 p-4">
                <div>
                    <h3 class="text-sm font-semibold text-white">Konsumsi {{ $reportMonthLabel }} &bull; <span x-text="getAllVesselsList().length"></span> vessel</h3>
                </div>
                <div class="flex items-center gap-3">
                    <!-- Toggle Button MFO / HSD -->
                    <div class="inline-flex rounded-md shadow-sm p-0.5 bg-gray-500" role="group">
                        <button type="button"
                                @click="setTopVesselFuel('mfo')"
                                :class="topVesselFuel === 'mfo' ? 'bg-amber-500 text-white font-bold shadow-sm' : 'text-white hover:text-gray-300 font-medium'"
                                class="px-3 py-1 text-xs rounded transition-colors duration-150">
                            MFO
                        </button>
                        <button type="button"
                                @click="setTopVesselFuel('hsd')"
                                :class="topVesselFuel === 'hsd' ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-white hover:text-gray-300 font-medium'"
                                class="px-3 py-1 text-xs rounded transition-colors duration-150">
                            HSD
                        </button>
                    </div>
                    <button type="button" @click="closeAllVesselsModal()"
                            class="text-gray-400 hover:text-gray-700 transition-colors p-1 rounded-lg focus:outline-none"
                            aria-label="Tutup modal">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Body: Horizontal Bar Chart of All Vessels -->
            <div class="p-4 overflow-y-auto flex-1 bg-white">
                <div class="relative w-full" :style="{ height: (getAllVesselsList().length * 24 + 40) + 'px' }">
                    <canvas id="allVesselsChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const _charts = {
        mainMfo: null,
        mainHsd: null,
        mainYtd: null,
        mainTopVessel: null,
        allVessels: null,
        modalMfo: null,
        modalHsd: null,
        modalLine: null,
    };

    function dashboardComponent() {
        return {
            search: '',
            modalOpen: false,
            loading: false,
            error: null,
            vesselId: '',
            canEdit: {{ auth()->check() && auth()->user()->can('admin-access') ? 'true' : 'false' }},
            editingRowKey: null,
            editRowForm: {},
            successMessage: '',
            fuelColumns: {
                'me_mfo': 'ME MFO',
                'me_hsd': 'ME HSD',
                'ae_mfo': 'AE MFO',
                'ae_hsd': 'AE HSD',
                'boiler_hsd': 'Boiler HSD',
                'boiler_mfo': 'Boiler MFO',
                'genset_consum_hsd': 'Genset Consumption'
            },
            dailyRows: [],
            totals: {},
            reportMonthLabel: '',

            // Main and Modal Summaries
            mainSummary: {
                total_mfo: @js($totalMfo),
                total_hsd: @js($totalHsd),
                mfo_breakdown: @js($mfoBreakdown),
                hsd_breakdown: @js($hsdBreakdown)
            },
            modalSummary: {
                total_mfo: 0,
                total_hsd: 0,
                mfo_breakdown: { boiler: 0, me: 0, ae: 0 },
                hsd_breakdown: { boiler: 0, me: 0, ae: 0, genset: 0 }
            },
            modalAverages: {
                total_steam_time: 0,
                total_steam_dist: 0,
                total_days: 0,
                total_me: 0,
                total_ae: 0,
                avg_me_per_hour: 0,
                avg_me_per_day: 0,
                avg_ae_per_day: 0,
                avg_l_nm: 0
            },

            // YTD and Top 5 Vessel Data
            ytdChartData: @js($ytdChartData),
            topVesselData: @js($topVesselData),
            topVesselFuel: 'mfo',
            allVesselsModalOpen: false,
            allVesselsSearch: '',

            modalVesselYtd: null,
            modalLineMetric: 'mfo',
            tableHeaderTranslateY: 0,

            init() {
                this.$nextTick(() => {
                    this.renderMainCharts();
                });
            },

            handleModalScroll(e) {
                if (!this.$refs.tableWrapper) return;
                const tableTop = this.$refs.tableWrapper.offsetTop;
                const maxTranslate = Math.max(0, this.$refs.tableWrapper.offsetHeight - 55);
                const st = e.target.scrollTop;
                if (st > tableTop) {
                    this.tableHeaderTranslateY = Math.min(st - tableTop, maxTranslate);
                } else {
                    this.tableHeaderTranslateY = 0;
                }
            },

            openDailyModal(vessel) {
                this.vesselId = vessel;
                this.modalOpen = true;
                this.tableHeaderTranslateY = 0;
                if (this.$refs.modalBody) this.$refs.modalBody.scrollTop = 0;
                this.loading = true;
                this.error = null;
                this.editingRowKey = null;
                this.editRowForm = {};
                this.successMessage = '';
                this.dailyRows = [];
                this.totals = {};
                this.modalSummary = {
                    total_mfo: 0,
                    total_hsd: 0,
                    mfo_breakdown: { boiler: 0, me: 0, ae: 0 },
                    hsd_breakdown: { boiler: 0, me: 0, ae: 0, genset: 0 }
                };
                this.modalAverages = {
                    total_steam_time: 0,
                    total_steam_dist: 0,
                    total_days: 0,
                    total_me: 0,
                    total_ae: 0,
                    avg_me_per_hour: 0,
                    avg_me_per_day: 0,
                    avg_ae_per_day: 0,
                    avg_l_nm: 0
                };
                this.modalVesselYtd = null;
                this.modalLineMetric = 'mfo';

                const reportMonth = '{{ $reportMonth }}';
                axios.get('{{ route("dashboard.daily-detail") }}', {
                    params: {
                        vessel_id: vessel,
                        report_month: reportMonth
                    }
                })
                .then(res => {
                    this.dailyRows = res.data.daily_rows || [];
                    this.totals = res.data.totals || {};
                    if (res.data.summary) {
                        this.modalSummary = res.data.summary;
                    }
                    if (res.data.averages) {
                        this.modalAverages = res.data.averages;
                    }
                    if (res.data.vessel_ytd) {
                        this.modalVesselYtd = res.data.vessel_ytd;
                    }
                    this.reportMonthLabel = res.data.report_month_label || '';
                    this.loading = false;
                    this.$nextTick(() => {
                        this.renderModalCharts();
                    });
                })
                .catch(err => {
                    console.error('Gagal mengambil detail konsumsi harian:', err);
                    this.error = 'Gagal memuat data konsumsi harian. Silakan coba lagi.';
                    this.loading = false;
                });
            },

            closeDailyModal() {
                if (_charts.modalMfo) {
                    _charts.modalMfo.destroy();
                    _charts.modalMfo = null;
                }
                if (_charts.modalHsd) {
                    _charts.modalHsd.destroy();
                    _charts.modalHsd = null;
                }
                if (_charts.modalLine) {
                    _charts.modalLine.destroy();
                    _charts.modalLine = null;
                }

                this.modalOpen = false;
                this.tableHeaderTranslateY = 0;
                this.editingRowKey = null;
                this.editRowForm = {};
                this.successMessage = '';
                this.dailyRows = [];
            },

            getRowKey(row) {
                return row.id ? String(row.id) : (row.date + '-' + row.session_type);
            },

            startEdit(row) {
                this.editingRowKey = this.getRowKey(row);
                this.editRowForm = {
                    me_mfo: row.me_mfo ?? 0,
                    me_hsd: row.me_hsd ?? 0,
                    ae_mfo: row.ae_mfo ?? 0,
                    ae_hsd: row.ae_hsd ?? 0,
                    boiler_hsd: row.boiler_hsd ?? 0,
                    boiler_mfo: row.boiler_mfo ?? 0,
                    genset_consum_hsd: row.genset_consum_hsd ?? 0,
                    saving: false
                };
                this.successMessage = '';
            },

            cancelEdit() {
                this.editingRowKey = null;
                this.editRowForm = {};
            },

            saveRow(row) {
                const fuelKeys = ['me_mfo', 'me_hsd', 'ae_mfo', 'ae_hsd', 'boiler_hsd', 'boiler_mfo', 'genset_consum_hsd'];
                for (const k of fuelKeys) {
                    if (this.editRowForm[k] < 0) {
                        alert('Nilai konsumsi tidak boleh negatif.');
                        return;
                    }
                }

                this.editRowForm.saving = true;
                const reportMonth = '{{ $reportMonth }}';

                const payload = {
                    vessel_id: this.vesselId,
                    report_date: row.date,
                    session_type: row.session_type,
                    report_month: reportMonth,
                    me_mfo: this.editRowForm.me_mfo,
                    me_hsd: this.editRowForm.me_hsd,
                    ae_mfo: this.editRowForm.ae_mfo,
                    ae_hsd: this.editRowForm.ae_hsd,
                    boiler_hsd: this.editRowForm.boiler_hsd,
                    boiler_mfo: this.editRowForm.boiler_mfo,
                    genset_consum_hsd: this.editRowForm.genset_consum_hsd,
                };

                axios.post('{{ route("dashboard.daily-detail.update") }}', payload)
                .then(res => {
                    for (const k of fuelKeys) {
                        row[k] = Number(this.editRowForm[k]) || 0;
                    }

                    if (res.data.totals) {
                        this.totals = res.data.totals;
                    }

                    if (res.data.averages) {
                        this.modalAverages = res.data.averages;
                    }

                    if (res.data.vessel_ytd) {
                        this.modalVesselYtd = res.data.vessel_ytd;
                    }

                    if (res.data.summary || res.data.vessel_ytd) {
                        this.renderModalCharts();
                    }

                    if (res.data.dashboard_vessel_totals) {
                        for (const k of fuelKeys) {
                            const cell = document.getElementById(`cell-${this.vesselId}-${k}`);
                            if (cell) {
                                const span = cell.querySelector('span') || cell;
                                span.textContent = this.formatNumber(res.data.dashboard_vessel_totals[k]);
                            }
                        }
                    }

                    if (res.data.dashboard_grand_totals) {
                        for (const k of fuelKeys) {
                            const footer = document.getElementById(`footer-total-${k}`);
                            if (footer) {
                                const span = footer.querySelector('span') || footer;
                                span.textContent = this.formatNumber(res.data.dashboard_grand_totals[k]);
                            }
                        }
                    }

                    if (res.data.dashboard_grand_summary) {
                        this.mainSummary = res.data.dashboard_grand_summary;
                        this.renderMainCharts();
                    }

                    this.successMessage = `Data konsumsi tanggal ${row.date_label} (${row.position_label}) berhasil disimpan.`;
                    this.editingRowKey = null;
                    this.editRowForm = {};

                    setTimeout(() => {
                        this.successMessage = '';
                    }, 4000);
                })
                .catch(err => {
                    console.error('Gagal menyimpan konsumsi harian:', err);
                    const msg = err.response?.data?.message || 'Terjadi kesalahan saat menyimpan data.';
                    alert(msg);
                    this.editRowForm.saving = false;
                });
            },

            formatNumber(val) {
                if (val === null || val === undefined || isNaN(val)) return '0';
                return Number(val).toLocaleString('id-ID', {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 2
                });
            },

            getPercentage(val, total) {
                if (!total || Number(total) <= 0.00001) return '0%';
                const pct = ((Number(val || 0) / Number(total)) * 100).toFixed(1);
                return pct + '%';
            },

            buildDoughnutChart(canvas, labels, data, colors) {
                const ctx = canvas.getContext('2d');
                if (!ctx) return null;

                const total = data.reduce((acc, curr) => acc + (Number(curr) || 0), 0);
                const isZero = total <= 0.00001;
                const chartData = isZero ? [1] : data;
                const chartLabels = isZero ? ['Tidak ada konsumsi'] : labels;
                const chartColors = isZero ? ['#E5E7EB'] : colors;

                return new Chart(ctx, {
                    type: 'doughnut',
                    data: {
                        labels: chartLabels,
                        datasets: [{
                            data: chartData,
                            backgroundColor: chartColors,
                            borderWidth: 2,
                            borderColor: '#ffffff',
                            hoverOffset: isZero ? 0 : 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '65%',
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                enabled: !isZero,
                                callbacks: {
                                    label: (context) => {
                                        const val = Number(context.raw || 0);
                                        const pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0';
                                        return ` ${context.label}: ${this.formatNumber(val)} L (${pct}%)`;
                                    }
                                }
                            }
                        }
                    }
                });
            },

            renderMainCharts() {
                this.$nextTick(() => {
                    const mfoCanvas = document.getElementById('mainMfoChart');
                    if (mfoCanvas) {
                        const mfoData = [
                            this.mainSummary.mfo_breakdown.boiler || 0,
                            this.mainSummary.mfo_breakdown.me || 0,
                            this.mainSummary.mfo_breakdown.ae || 0
                        ];

                        if (_charts.mainMfo) {
                            _charts.mainMfo.data.datasets[0].data = mfoData;
                            _charts.mainMfo.update();
                        } else {
                            const mfoLabels = ['Boiler MFO', 'ME MFO', 'AE MFO'];
                            const mfoColors = ['#F59E0B', '#2563EB', '#10B981'];
                            _charts.mainMfo = this.buildDoughnutChart(mfoCanvas, mfoLabels, mfoData, mfoColors);
                        }
                    }

                    const hsdCanvas = document.getElementById('mainHsdChart');
                    if (hsdCanvas) {
                        const hsdData = [
                            this.mainSummary.hsd_breakdown.boiler || 0,
                            this.mainSummary.hsd_breakdown.me || 0,
                            this.mainSummary.hsd_breakdown.ae || 0,
                            this.mainSummary.hsd_breakdown.genset || 0
                        ];

                        if (_charts.mainHsd) {
                            _charts.mainHsd.data.datasets[0].data = hsdData;
                            _charts.mainHsd.update();
                        } else {
                            const hsdLabels = ['Boiler HSD', 'ME HSD', 'AE HSD', 'Genset Consumption'];
                            const hsdColors = ['#EA580C', '#2563EB', '#10B981', '#7C3AED'];
                            _charts.mainHsd = this.buildDoughnutChart(hsdCanvas, hsdLabels, hsdData, hsdColors);
                        }
                    }

                    this.renderYtdBarChart();
                    this.renderTopVesselChart();
                });
            },

            renderYtdBarChart() {
                const canvas = document.getElementById('mainYtdBarChart');
                if (!canvas || !this.ytdChartData) return;

                const labels = this.ytdChartData.labels || [];
                const mfoData = this.ytdChartData.mfo || [];
                const hsdData = this.ytdChartData.hsd || [];

                // Update data in-place if chart exists
                if (_charts.mainYtd) {
                    _charts.mainYtd.data.labels = labels;
                    _charts.mainYtd.data.datasets[0].data = mfoData;
                    _charts.mainYtd.data.datasets[1].data = hsdData;
                    _charts.mainYtd.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.mainYtd = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [
                            {
                                label: 'MFO',
                                data: mfoData,
                                backgroundColor: '#F59E0B',
                                borderRadius: 4,
                                maxBarThickness: 28,
                            },
                            {
                                label: 'HSD',
                                data: hsdData,
                                backgroundColor: '#2563EB',
                                borderRadius: 4,
                                maxBarThickness: 28,
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            intersect: false,
                            mode: 'index',
                        },
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => ` ${ctx.dataset.label}: ${this.formatNumber(ctx.raw)} L`
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    font: { size: 11 }
                                }
                            },
                            y: {
                                beginAtZero: true,
                                grid: {
                                    color: '#F3F4F6'
                                },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M L';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k L';
                                        return val + ' L';
                                    }
                                }
                            }
                        }
                    }
                });
            },

            renderTopVesselChart() {
                const canvas = document.getElementById('mainTopVesselChart');
                if (!canvas || !this.topVesselData) return;

                const fuel = this.topVesselFuel;
                const items = (this.topVesselData && this.topVesselData[fuel]) ? this.topVesselData[fuel] : [];
                const sorted = [...items];
                const labels = sorted.map(i => i.vessel_id);
                const data = sorted.map(i => i.total);
                const barColor = fuel === 'mfo' ? '#F59E0B' : '#2563EB';

                // Update data in-place if chart exists to avoid animation frame race
                if (_charts.mainTopVessel) {
                    _charts.mainTopVessel.data.labels = labels;
                    _charts.mainTopVessel.data.datasets[0].data = data;
                    _charts.mainTopVessel.data.datasets[0].backgroundColor = barColor;
                    _charts.mainTopVessel.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.mainTopVessel = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: data,
                            backgroundColor: barColor,
                            borderRadius: 4,
                            maxBarThickness: 18,
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => ` ${this.topVesselFuel.toUpperCase()}: ${this.formatNumber(ctx.raw)} L`
                                }
                            }
                        },
                        scales: {
                            y: {
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    font: { size: 11, weight: '600' }
                                }
                            },
                            x: {
                                beginAtZero: true,
                                grid: {
                                    color: '#F3F4F6'
                                },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M L';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k L';
                                        return val + ' L';
                                    }
                                }
                            }
                        }
                    }
                });
            },

            setTopVesselFuel(fuel) {
                this.topVesselFuel = fuel;
                this.renderTopVesselChart();
                if (this.allVesselsModalOpen) {
                    this.renderAllVesselsChart();
                }
            },

            renderModalCharts() {
                this.$nextTick(() => {
                    const mfoCanvas = document.getElementById('modalMfoChart');
                    if (mfoCanvas) {
                        const mfoData = [
                            this.modalSummary.mfo_breakdown.boiler || 0,
                            this.modalSummary.mfo_breakdown.me || 0,
                            this.modalSummary.mfo_breakdown.ae || 0
                        ];

                        if (_charts.modalMfo) {
                            _charts.modalMfo.data.datasets[0].data = mfoData;
                            _charts.modalMfo.update();
                        } else {
                            const mfoLabels = ['Boiler MFO', 'ME MFO', 'AE MFO'];
                            const mfoColors = ['#F59E0B', '#2563EB', '#10B981'];
                            _charts.modalMfo = this.buildDoughnutChart(mfoCanvas, mfoLabels, mfoData, mfoColors);
                        }
                    }

                    const hsdCanvas = document.getElementById('modalHsdChart');
                    if (hsdCanvas) {
                        const hsdData = [
                            this.modalSummary.hsd_breakdown.boiler || 0,
                            this.modalSummary.hsd_breakdown.me || 0,
                            this.modalSummary.hsd_breakdown.ae || 0,
                            this.modalSummary.hsd_breakdown.genset || 0
                        ];

                        if (_charts.modalHsd) {
                            _charts.modalHsd.data.datasets[0].data = hsdData;
                            _charts.modalHsd.update();
                        } else {
                            const hsdLabels = ['Boiler HSD', 'ME HSD', 'AE HSD', 'Genset Consumption'];
                            const hsdColors = ['#EA580C', '#2563EB', '#10B981', '#7C3AED'];
                            _charts.modalHsd = this.buildDoughnutChart(hsdCanvas, hsdLabels, hsdData, hsdColors);
                        }
                    }

                    this.renderModalLineChart();
                });
            },

            setModalLineMetric(metric) {
                this.modalLineMetric = metric;
                this.$nextTick(() => {
                    this.renderModalLineChart();
                });
            },

            renderModalLineChart() {
                const canvas = document.getElementById('modalYtdLineChart');
                if (!canvas || !this.modalVesselYtd) return;

                const metric = this.modalLineMetric;
                const metricConfigs = {
                    mfo: { label: 'Total MFO', color: '#F59E0B', bg: 'rgba(245, 158, 11, 0.12)' },
                    hsd: { label: 'Total HSD', color: '#2563EB', bg: 'rgba(37, 99, 235, 0.12)' },
                    me_mfo: { label: 'ME MFO', color: '#D97706', bg: 'rgba(217, 119, 6, 0.12)' },
                    ae_mfo: { label: 'AE MFO', color: '#059669', bg: 'rgba(5, 150, 105, 0.12)' },
                    me_hsd: { label: 'ME HSD', color: '#1D4ED8', bg: 'rgba(29, 78, 216, 0.12)' },
                    ae_hsd: { label: 'AE HSD', color: '#0D9488', bg: 'rgba(13, 148, 136, 0.12)' },
                };

                const cfg = metricConfigs[metric] || metricConfigs.mfo;
                const labels = this.modalVesselYtd.labels || [];
                const data = (this.modalVesselYtd.metrics && this.modalVesselYtd.metrics[metric]) ? this.modalVesselYtd.metrics[metric] : [];

                // If chart already exists, update data in-place instead of destroy/recreate.
                // Destroying while an animation frame is pending causes "t is null" crash.
                if (_charts.modalLine) {
                    const ds = _charts.modalLine.data.datasets[0];
                    _charts.modalLine.data.labels = labels;
                    ds.label = cfg.label;
                    ds.data = data;
                    ds.borderColor = cfg.color;
                    ds.backgroundColor = cfg.bg;
                    ds.pointBackgroundColor = cfg.color;
                    _charts.modalLine.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.modalLine = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: cfg.label,
                            data: data,
                            borderColor: cfg.color,
                            backgroundColor: cfg.bg,
                            fill: true,
                            tension: 0.3,
                            pointBackgroundColor: cfg.color,
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 1.5,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            borderWidth: 2.5
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            intersect: false,
                            mode: 'index',
                        },
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: (context) => {
                                        const val = context.parsed.y !== null ? context.parsed.y : 0;
                                        return `${context.dataset.label}: ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(val)} L`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    font: { size: 10 }
                                }
                            },
                            y: {
                                beginAtZero: true,
                                grid: {
                                    color: 'rgba(0, 0, 0, 0.05)'
                                },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k';
                                        return val;
                                    }
                                }
                            }
                        }
                    }
                });
            },

            openAllVesselsModal() {
                this.allVesselsModalOpen = true;
                this.$nextTick(() => {
                    this.renderAllVesselsChart();
                });
            },

            closeAllVesselsModal() {
                // Destroy chart BEFORE hiding the modal
                if (_charts.allVessels) {
                    _charts.allVessels.stop();
                    _charts.allVessels.destroy();
                    _charts.allVessels = null;
                }
                this.allVesselsModalOpen = false;
            },

            getAllVesselsList() {
                const key = this.topVesselFuel === 'mfo' ? 'all_mfo' : 'all_hsd';
                return (this.topVesselData && this.topVesselData[key]) ? this.topVesselData[key] : [];
            },

            renderAllVesselsChart() {
                const canvas = document.getElementById('allVesselsChart');
                if (!canvas || !this.topVesselData) return;

                const fuel = this.topVesselFuel;
                const key = fuel === 'mfo' ? 'all_mfo' : 'all_hsd';
                const items = (this.topVesselData && this.topVesselData[key]) ? this.topVesselData[key] : [];
                const sorted = [...items];
                const labels = sorted.map(i => i.vessel_id);
                const data = sorted.map(i => i.total);
                const barColor = fuel === 'mfo' ? '#F59E0B' : '#2563EB';

                // Update data in-place if chart exists to avoid animation frame race
                if (_charts.allVessels) {
                    _charts.allVessels.data.labels = labels;
                    _charts.allVessels.data.datasets[0].data = data;
                    _charts.allVessels.data.datasets[0].backgroundColor = barColor;
                    _charts.allVessels.update();
                    return;
                }

                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                _charts.allVessels = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: data,
                            backgroundColor: barColor,
                            borderRadius: 4,
                            maxBarThickness: 18,
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: false,
                        onClick: (e, elements, chart) => {
                            if (elements && elements.length > 0) {
                                const index = elements[0].index;
                                const vesselId = chart.data.labels[index];
                                if (vesselId) {
                                    this.closeAllVesselsModal();
                                    this.openDailyModal(vesselId);
                                }
                            }
                        },
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => ` ${this.topVesselFuel.toUpperCase()}: ${this.formatNumber(ctx.raw)} L (Klik untuk detail)`
                                }
                            },
                            dataLabels: {
                                anchor: 'end',
                                align: 'end',
                                color: '#000',
                                font: { size: 11, weight: '600' },
                                formatter: (value) => `${this.formatNumber(value)} L`
                            }
                        },
                        scales: {
                            y: {
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    font: { size: 11, weight: '600' }
                                }
                            },
                            x: {
                                beginAtZero: true,
                                grid: {
                                    color: '#F3F4F6'
                                },
                                ticks: {
                                    font: { size: 10 },
                                    callback: (val) => {
                                        if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M L';
                                        if (val >= 1000) return (val / 1000).toFixed(0) + 'k L';
                                        return val + ' L';
                                    }
                                }
                            }
                        }
                    }
                });
            }
        };
    }
</script>
@endsection
