@extends('layouts.app')

@section('title', 'Maritime Report Analysis - ' . ($analysis['vessel_name'] ?? 'Armada'))

@section('content')
<div class="mx-auto max-w-7xl space-y-6">
    <!-- Page Header -->
    <!-- Page Header with Official SPIL Branding -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-gray-200 pb-4 bg-white p-6 rounded-xl border border-gray-200 shadow-sm">
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl bg-red-50 border border-red-100 flex items-center justify-center p-2 shrink-0 shadow-sm">
                <img src="{{ asset('images/spil_logo.svg') }}" alt="Logo SPIL" class="w-10 h-10 object-contain">
            </div>
            <div>
                <div class="flex items-center gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-red-700 bg-red-50 px-2.5 py-0.5 rounded border border-red-200">PT Salam Pacific Indonesia Lines</span>
                    <span class="text-xs text-slate-500 font-mono">Fleet Operations &amp; Fuel Intelligence</span>
                </div>
                <h1 class="text-2xl font-bold text-slate-900 mt-1 tracking-tight">
                    Maritime Report Analysis
                </h1>
                <p class="text-sm text-slate-600 mt-0.5">
                    Integrasi 4 Dokumen Siklus Kapal: <strong>Departure</strong> (Keberangkatan), <strong>At Sea</strong> (Layar), <strong>Arrival</strong> (Kedatangan), dan <strong>At Port</strong> (Sandar).
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <form action="{{ route('report.analysis.reload') }}" method="POST" onsubmit="showLoader()">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 transition" title="Kalkulasi ulang data dari file Excel mentah">
                    <i class="fas fa-sync-alt text-slate-500"></i>
                    <span>Perbarui Data Excel</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Flash Notifications -->
    @if(session('success'))
        <div class="rounded-lg bg-green-50 border border-green-200 p-4 text-sm text-green-800 flex items-center justify-between shadow-sm">
            <div class="flex items-center gap-2">
                <i class="fas fa-check-circle text-green-600"></i>
                <span class="font-medium">{{ session('success') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-green-600 hover:text-green-800 text-base">&times;</button>
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-lg bg-red-50 border border-red-200 p-4 text-sm text-red-800 flex items-center justify-between shadow-sm">
            <div class="flex items-center gap-2">
                <i class="fas fa-exclamation-circle text-red-600"></i>
                <span class="font-medium">{{ session('error') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-red-600 hover:text-red-800 text-base">&times;</button>
        </div>
    @endif

    <!-- Filter Control Card -->
    <div class="rounded-lg bg-white p-6 shadow-sm border border-gray-200">
        <form method="GET" action="{{ route('report.analysis') }}" id="filterForm" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <!-- Dropdown Kapal -->
                <div class="md:col-span-2">
                    <label for="vessel_id" class="block text-sm font-semibold text-gray-700 mb-1">
                        Pilih Kapal / Cakupan Armada
                    </label>
                    <select name="vessel_id" id="vessel_id" class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-900 shadow-sm focus:border-red-500 focus:outline-none focus:ring-1 focus:ring-red-500">
                        <option value="ALL" {{ $currentVesselId === 'ALL' ? 'selected' : '' }}>
                            Seluruh Armada (Overview 61 Kapal)
                        </option>
                        <optgroup label="Daftar Kapal Tersedia (61 Kapal)">
                            @foreach($vessels as $v)
                                <option value="{{ $v['vessel_id'] }}" {{ $currentVesselId === $v['vessel_id'] ? 'selected' : '' }}>
                                    [{{ $v['vessel_id'] }}] {{ $v['vessel_name'] }} ({{ $v['total_voyages'] }} voyage)
                                </option>
                            @endforeach
                        </optgroup>
                    </select>
                </div>

                <!-- Tanggal Mulai -->
                <div>
                    <label for="start_date" class="block text-sm font-semibold text-gray-700 mb-1">
                        Tanggal Mulai
                    </label>
                    <input type="date" name="start_date" id="start_date" value="{{ $startDate }}"
                           class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 shadow-sm focus:border-red-500 focus:outline-none focus:ring-1 focus:ring-red-500">
                </div>

                <!-- Tanggal Selesai -->
                <div>
                    <label for="end_date" class="block text-sm font-semibold text-gray-700 mb-1">
                        Tanggal Selesai
                    </label>
                    <input type="date" name="end_date" id="end_date" value="{{ $endDate }}"
                           class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 shadow-sm focus:border-red-500 focus:outline-none focus:ring-1 focus:ring-red-500">
                </div>
            </div>

            <!-- Preset Buttons & Submit -->
            <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-gray-100">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-semibold uppercase text-gray-500">Preset:</span>
                    <button type="button" onclick="setDateRange('2025-09-01', '2026-09-22')" class="rounded border border-gray-300 bg-gray-50 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-100 transition">
                        1 Tahun Penuh (Sep 2025 - Sep 2026)
                    </button>
                    <button type="button" onclick="setDateRange('2025-09-22', '2026-09-22')" class="rounded border border-gray-300 bg-gray-50 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-100 transition">
                        22/09/25 - 22/09/26 (Uji Pemotongan)
                    </button>
                    <button type="button" onclick="setDateRange('2026-01-01', '2026-06-30')" class="rounded border border-gray-300 bg-gray-50 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-100 transition">
                        Semester 1 2026
                    </button>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('report.analysis') }}" class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 transition">
                        Reset
                    </a>
                    <button type="submit" onclick="showLoader()" class="inline-flex items-center gap-2 rounded-md bg-red-600 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 transition">
                        <i class="fas fa-filter text-xs"></i>
                        <span>Terapkan Analisis</span>
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Professional Boundary Clipping Alert -->
    @if($analysis['clipping_info']['is_clipped'])
        <div class="rounded-lg bg-amber-50 border border-amber-300 p-4 text-amber-900 shadow-sm flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="flex items-start gap-3">
                <i class="fas fa-cut text-amber-600 text-lg mt-0.5"></i>
                <div class="space-y-1">
                    <h3 class="text-sm font-bold text-amber-950">
                        Penyesuaian Batas Tanggal (Boundary Clipping)
                    </h3>
                    <p class="text-sm text-amber-800 leading-relaxed">
                        {{ $analysis['clipping_info']['message'] }}
                    </p>
                    @if(!empty($analysis['clipping_info']['clipped_items']))
                        <div class="pt-1 text-xs text-amber-900">
                            <span class="font-semibold">Voyage Terpotong:</span>
                            @foreach($analysis['clipping_info']['clipped_items'] as $cItem)
                                <span class="font-mono bg-white/70 px-1.5 py-0.5 rounded border border-amber-200">#{{ $cItem['voyage_number'] }} ({{ $cItem['origin_port'] }} &rarr; {{ $cItem['destination_port'] }})</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-2 text-xs font-mono shrink-0 self-start md:self-center">
                <span class="rounded border border-amber-300 bg-white px-2.5 py-1 text-gray-700 font-sans">
                    Permintaan: <strong class="font-mono text-gray-900">{{ $analysis['clipping_info']['filter_requested'] }}</strong>
                </span>
                <span class="rounded border border-amber-400 bg-amber-100 px-2.5 py-1 text-amber-950 font-sans">
                    Efektif: <strong class="font-mono text-amber-950">{{ $analysis['clipping_info']['effective_range'] }}</strong>
                </span>
            </div>
        </div>
    @else
        <div class="rounded-lg bg-gray-50 border border-gray-200 p-3 text-xs text-gray-600 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i class="fas fa-check-circle text-green-600"></i>
                <span>{{ $analysis['clipping_info']['message'] }}</span>
            </div>
            <div class="font-mono text-gray-700">
                Periode Efektif: <strong>{{ $analysis['clipping_info']['effective_range'] }}</strong>
            </div>
        </div>
    @endif

    <!-- High-Contrast Senior-Friendly KPI Cards (Clean SPIL Corporate Palette) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        <!-- KPI 1: Total MFO -->
        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 border-l-4 border-l-red-600">
            <div class="flex items-center justify-between text-slate-500 mb-1">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Total BBM MFO</span>
                <i class="fas fa-gas-pump text-red-600"></i>
            </div>
            <div class="text-2xl font-bold text-slate-900 font-mono">
                {{ number_format($analysis['kpi']['total_mfo_liters'], 0, ',', '.') }} <span class="text-xs font-semibold text-slate-500 font-sans">L</span>
            </div>
            <div class="text-xs text-slate-500 mt-1 font-mono">
                &approx; {{ number_format($analysis['kpi']['total_mfo_mt'], 1, ',', '.') }} MT
            </div>
        </div>

        <!-- KPI 2: Total HSD -->
        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 border-l-4 border-l-amber-500">
            <div class="flex items-center justify-between text-slate-500 mb-1">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Total Solar HSD</span>
                <i class="fas fa-oil-can text-amber-600"></i>
            </div>
            <div class="text-2xl font-bold text-slate-900 font-mono">
                {{ number_format($analysis['kpi']['total_hsd_liters'], 0, ',', '.') }} <span class="text-xs font-semibold text-slate-500 font-sans">L</span>
            </div>
            <div class="text-xs text-slate-500 mt-1 font-mono">
                &approx; {{ number_format($analysis['kpi']['total_hsd_mt'], 1, ',', '.') }} MT
            </div>
        </div>

        <!-- KPI 3: Total Distance -->
        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 border-l-4 border-l-slate-700">
            <div class="flex items-center justify-between text-slate-500 mb-1">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Total Jarak Tempuh</span>
                <i class="fas fa-compass text-slate-700"></i>
            </div>
            <div class="text-2xl font-bold text-slate-900 font-mono">
                {{ number_format($analysis['kpi']['total_distance_nm'], 1, ',', '.') }} <span class="text-xs font-semibold text-slate-500 font-sans">NM</span>
            </div>
            <div class="text-xs text-slate-600 mt-1">
                {{ $analysis['kpi']['total_voyages'] }} Voyage Dianalisis
            </div>
        </div>

        <!-- KPI 4: Speed -->
        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 border-l-4 border-l-slate-600">
            <div class="flex items-center justify-between text-slate-500 mb-1">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Kecepatan Rata-rata</span>
                <i class="fas fa-tachometer-alt text-slate-600"></i>
            </div>
            <div class="text-2xl font-bold text-slate-900 font-mono">
                {{ number_format($analysis['kpi']['avg_speed_knots'], 1, ',', '.') }} <span class="text-xs font-semibold text-slate-500 font-sans">Knot</span>
            </div>
            <div class="text-xs text-slate-600 mt-1">
                Total Layar: {{ number_format($analysis['kpi']['total_sea_days'], 1, ',', '.') }} Hari
            </div>
        </div>

        <!-- KPI 5: Operating Ratio -->
        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 border-l-4 border-l-slate-500">
            <div class="flex items-center justify-between text-slate-500 mb-1">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Rasio Layar / Sandar</span>
                <i class="fas fa-clock text-slate-600"></i>
            </div>
            <div class="text-xl font-bold text-slate-900 font-mono">
                <span>{{ $analysis['kpi']['sea_ratio_pct'] }}%</span> / 
                <span>{{ $analysis['kpi']['port_ratio_pct'] }}%</span>
            </div>
            <div class="text-xs text-slate-600 mt-1">
                Layar {{ $analysis['kpi']['total_sea_days'] }}h | Sandar {{ $analysis['kpi']['total_port_days'] }}h
            </div>
        </div>

        <!-- KPI 6: Fuel Efficiency -->
        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200 border-l-4 border-l-slate-700">
            <div class="flex items-center justify-between text-slate-500 mb-1">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Efisiensi Rata-rata</span>
                <i class="fas fa-chart-line text-slate-700"></i>
            </div>
            <div class="text-2xl font-bold text-slate-900 font-mono">
                {{ number_format($analysis['kpi']['avg_efficiency_l_nm'], 2, ',', '.') }} <span class="text-xs font-semibold text-slate-500 font-sans">L/NM</span>
            </div>
            <div class="text-xs text-slate-600 mt-1">
                Konsumsi per Mil Laut
            </div>
        </div>
    </div>

    <!-- Secondary Operational Parameters: Cargo, Freshwater, ROB -->
    <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600 mb-3 flex items-center gap-2">
            <i class="fas fa-boxes text-slate-400"></i>
            Status Logistik, Muatan Pendingin (Reefer), dan Sisa Pelumas Terakhir
        </h3>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 text-center">
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                <span class="block text-xs text-slate-500 uppercase font-semibold">Total Reefer</span>
                <span class="text-lg font-bold text-slate-900 font-mono">{{ $analysis['kpi']['total_reefer_teus'] }} TEU</span>
                <span class="block text-xs text-slate-500">20": {{ $analysis['kpi']['total_reefer_20'] }} | 40": {{ $analysis['kpi']['total_reefer_40'] }}</span>
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                <span class="block text-xs text-slate-500 uppercase font-semibold">Air Tawar (FW)</span>
                <span class="text-lg font-bold text-slate-900 font-mono">{{ number_format($analysis['kpi']['total_fresh_water_ton'], 1, ',', '.') }} Ton</span>
                <span class="block text-xs text-slate-500">Fresh Water</span>
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                <span class="block text-xs text-slate-500 uppercase font-semibold">Water Ballast (WBT)</span>
                <span class="text-lg font-bold text-slate-900 font-mono">{{ number_format($analysis['kpi']['total_wbt_ton'], 1, ',', '.') }} Ton</span>
                <span class="block text-xs text-slate-500">Ballast Tank</span>
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                <span class="block text-xs text-slate-500 uppercase font-semibold">ROB MFO Terakhir</span>
                <span class="text-lg font-bold text-red-700 font-mono">
                    {{ isset($analysis['kpi']['latest_rob']['mfo']) ? number_format($analysis['kpi']['latest_rob']['mfo'], 0, ',', '.') : '-' }} L
                </span>
                <span class="block text-xs text-slate-500">Remaining on Board</span>
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                <span class="block text-xs text-slate-500 uppercase font-semibold">ROB Solar Terakhir</span>
                <span class="text-lg font-bold text-amber-700 font-mono">
                    {{ isset($analysis['kpi']['latest_rob']['hsd']) ? number_format($analysis['kpi']['latest_rob']['hsd'], 0, ',', '.') : '-' }} L
                </span>
                <span class="block text-xs text-slate-500">Remaining on Board</span>
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                <span class="block text-xs text-slate-500 uppercase font-semibold">Pelumas M/E LO</span>
                <span class="text-lg font-bold text-slate-900 font-mono">
                    {{ isset($analysis['kpi']['latest_rob']['me_lo']) ? number_format($analysis['kpi']['latest_rob']['me_lo'], 0, ',', '.') : '-' }} L
                </span>
                <span class="block text-xs text-slate-500">
                    Sumptank: {{ $analysis['kpi']['latest_rob']['sumptank_liters'] ?? '-' }} L
                </span>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div x-data="{ activeTab: 'executive' }" class="space-y-4">
        <div class="border-b border-gray-200 bg-white rounded-t-lg px-4 flex gap-6 overflow-x-auto">
            <button @click="activeTab = 'executive'"
                    :class="activeTab === 'executive' ? 'border-red-600 text-red-600 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 font-medium'"
                    class="py-4 px-1 border-b-2 text-sm flex items-center gap-2 whitespace-nowrap transition">
                <i class="fas fa-lightbulb text-amber-500"></i>
                <span>Executive Insights & Rekomendasi</span>
            </button>
            <button @click="activeTab = 'voyages'"
                    :class="activeTab === 'voyages' ? 'border-red-600 text-red-600 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 font-medium'"
                    class="py-4 px-1 border-b-2 text-sm flex items-center gap-2 whitespace-nowrap transition">
                <i class="fas fa-route"></i>
                <span>Siklus Pelayaran ({{ count($analysis['voyages']) }})</span>
            </button>
            <button @click="activeTab = 'chart'"
                    :class="activeTab === 'chart' ? 'border-red-600 text-red-600 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 font-medium'"
                    class="py-4 px-1 border-b-2 text-sm flex items-center gap-2 whitespace-nowrap transition">
                <i class="fas fa-chart-bar"></i>
                <span>Tren Bulanan</span>
            </button>
            <button @click="activeTab = 'sea_logs'"
                    :class="activeTab === 'sea_logs' ? 'border-red-600 text-red-600 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 font-medium'"
                    class="py-4 px-1 border-b-2 text-sm flex items-center gap-2 whitespace-nowrap transition">
                <i class="fas fa-water"></i>
                <span>Log Harian di Laut ({{ count($analysis['sea_logs']) }})</span>
            </button>
            <button @click="activeTab = 'port_logs'"
                    :class="activeTab === 'port_logs' ? 'border-red-600 text-red-600 font-bold' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 font-medium'"
                    class="py-4 px-1 border-b-2 text-sm flex items-center gap-2 whitespace-nowrap transition">
                <i class="fas fa-anchor"></i>
                <span>Log Harian di Pelabuhan ({{ count($analysis['port_logs']) }})</span>
            </button>
        </div>

        <!-- TAB EXECUTIVE: EXECUTIVE INSIGHTS (MENTOR EDITION) -->
        <div x-show="activeTab === 'executive'" class="space-y-6">
            @php
                $ex = $analysis['executive_insights'] ?? [];
                $fin = $ex['financial_summary'] ?? [];
                $sav = $ex['savings_potential'] ?? [];
            @endphp

            <!-- Financial Scale & Annual Savings Callout (Clean SPIL Corporate Executive Styling) -->
            <div class="rounded-xl bg-white border-2 border-slate-200 p-6 shadow-sm">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                    <div class="space-y-3">
                        <div class="inline-flex items-center gap-2 rounded-md bg-red-50 border border-red-200 px-3 py-1 text-xs font-bold text-red-800">
                            <i class="fas fa-chart-line text-red-600"></i>
                            <span>BUNKER INTELLIGENCE &amp; COST AUDIT SPIL FLEET</span>
                        </div>
                        <h2 class="text-2xl font-bold tracking-tight text-slate-900">
                            Estimasi Total Belanja BBM Armada: <span class="text-red-700">{{ $fin['total_fuel_bill_formatted'] ?? 'Rp 2,14 Triliun' }}</span>
                        </h2>
                        <p class="text-sm text-slate-700 max-w-3xl leading-relaxed">
                            Total konsumsi energi armada SPIL terbagi atas <strong class="text-slate-900">{{ $fin['sea_cost_pct'] ?? '63.9' }}% saat berlayar di laut</strong> dan <strong class="text-amber-800">{{ $fin['port_cost_pct'] ?? '36.1' }}% saat kapal sandar di pelabuhan</strong> untuk aktivitas genset bantu (Auxiliary Engine) &amp; boiler.
                        </p>
                    </div>

                    <!-- Annual Savings Potential Badge -->
                    <div class="rounded-xl bg-emerald-50 border-2 border-emerald-300 p-5 text-center shrink-0 min-w-[280px]">
                        <span class="block text-xs uppercase tracking-wider font-bold text-emerald-900">Potensi Penghematan Tahunan</span>
                        <div class="text-3xl font-black text-emerald-800 mt-1 font-mono">
                            {{ $sav['total_annual_savings_formatted'] ?? 'Rp 74,42 Milyar / Tahun' }}
                        </div>
                        <span class="block text-xs text-emerald-700 font-medium mt-1">Slow Steaming (5%) + Efisiensi Genset Sandar (10%)</span>
                    </div>
                </div>

                <!-- Breakdown of Savings Potential -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-6 pt-6 border-t border-slate-200">
                    <div class="rounded-lg bg-slate-50 p-4 border border-slate-200">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-bold text-slate-900 flex items-center gap-2">
                                <i class="fas fa-ship text-slate-700"></i>
                                Optimasi Kecepatan Layar (Slow Steaming 5%)
                            </span>
                            <span class="text-sm font-bold text-emerald-800 font-mono">{{ $sav['slow_steaming_formatted'] ?? 'Rp 52,45 Milyar' }}</span>
                        </div>
                        <p class="text-xs text-slate-600 mt-2 leading-relaxed">
                            Mengurangi kecepatan dinamis sebesar 5% pada koridor pelayaran non-urgent menurunkan konsumsi MFO mesin induk hingga 14% (mengikuti Hukum Kubik Tenaga Propulsi Kapal: P &prop; V&sup3;).
                        </p>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-4 border border-slate-200">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-bold text-slate-900 flex items-center gap-2">
                                <i class="fas fa-plug text-amber-700"></i>
                                Efisiensi Pembangkit Listrik Sandar (10%)
                            </span>
                            <span class="text-sm font-bold text-emerald-800 font-mono">{{ $sav['port_aux_savings_formatted'] ?? 'Rp 21,97 Milyar' }}</span>
                        </div>
                        <p class="text-xs text-slate-600 mt-2 leading-relaxed">
                            Mengurangi running genset bantu paralel yang tidak perlu dan menekan waktu idle di dermaga menghemat ~1,12 Juta Liter Solar HSD per tahun.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Sister Ship Anomaly Benchmark -->
            <div class="rounded-lg bg-white p-6 shadow-sm border border-gray-200">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <i class="fas fa-clone text-red-600"></i>
                            Sister Ship Anomaly Detection (Komparasi Kapal Kembar)
                        </h2>
                        <p class="text-xs text-gray-500">
                            Membandingkan performa kapal-kapal yang memiliki desain lambung dan kapasitas mesin identik untuk mendeteksi inefisiensi mekanis.
                        </p>
                    </div>
                </div>

                <div class="space-y-4">
                    @foreach($ex['sister_ships'] ?? [] as $sGroup)
                        <div class="rounded-lg border border-gray-200 p-4 bg-gray-50/50">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-gray-200 pb-3 mb-3">
                                <h3 class="font-bold text-gray-900 text-sm flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full {{ $sGroup['variance_pct'] > 30 ? 'bg-red-600' : 'bg-green-600' }}"></span>
                                    {{ $sGroup['class_name'] }}
                                </h3>
                                <span class="text-xs font-mono font-bold px-2 py-0.5 rounded {{ $sGroup['variance_pct'] > 30 ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' }}">
                                    Deviasi Efisiensi: {{ $sGroup['variance_pct'] }}%
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mb-3">
                                @foreach($sGroup['ships'] as $sh)
                                    <div class="rounded bg-white p-3 border border-gray-200 text-xs">
                                        <div class="font-bold text-gray-900 text-sm mb-1">{{ $sh['name'] }} ({{ $sh['vessel_id'] }})</div>
                                        <div class="flex justify-between text-gray-600 mb-0.5">
                                            <span>Jarak Tempuh:</span>
                                            <span class="font-mono font-semibold">{{ number_format($sh['dist_nm']) }} NM</span>
                                        </div>
                                        <div class="flex justify-between text-gray-600 mb-0.5">
                                            <span>Rata-rata L/NM:</span>
                                            <span class="font-mono font-bold text-gray-900">{{ number_format($sh['efficiency_l_nm'], 2) }} L/NM</span>
                                        </div>
                                        <div class="flex justify-between text-gray-600">
                                            <span>Kecepatan Rata-rata:</span>
                                            <span class="font-mono font-semibold">{{ $sh['speed_kn'] }} Knot</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="bg-white p-3 rounded border border-gray-200 text-xs space-y-1">
                                <div class="text-gray-800 font-semibold flex items-center gap-1.5">
                                    <i class="fas fa-search text-gray-500"></i>
                                    <span>Temuan: {{ $sGroup['finding'] }}</span>
                                </div>
                                <div class="text-gray-600 leading-relaxed">
                                    <strong class="text-red-700">Diagnosis Teknik:</strong> {{ $sGroup['engineering_diagnosis'] }}
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Top Operational Corridors (Hub & Spoke Analysis) -->
            <div class="rounded-lg bg-white p-6 shadow-sm border border-gray-200">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <i class="fas fa-map-marked-alt text-blue-600"></i>
                            Analisis 10 Koridor Rute Terbesar di Indonesia (Bunker Hotspots)
                        </h2>
                        <p class="text-xs text-gray-500">Pemetaan rute dengan frekuensi pelayaran dan konsumsi bahan bakar kumulatif tertinggi.</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left border-collapse">
                        <thead class="bg-gray-50 text-gray-700 border-b text-xs font-semibold uppercase">
                            <tr>
                                <th class="px-3 py-2.5">Koridor Pelayaran</th>
                                <th class="px-3 py-2.5 text-center">Frekuensi Trip</th>
                                <th class="px-3 py-2.5 text-right">Jarak Rata-rata (NM)</th>
                                <th class="px-3 py-2.5 text-right">Durasi Rata-rata (Jam)</th>
                                <th class="px-3 py-2.5 text-right">Total MFO (L)</th>
                                <th class="px-3 py-2.5 text-right">Total HSD (L)</th>
                                <th class="px-3 py-2.5 text-right">Biaya BBM (Rp Milyar)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-xs font-mono">
                            @foreach($ex['top_corridors'] ?? [] as $r)
                                <tr class="hover:bg-gray-50/75">
                                    <td class="px-3 py-2.5 font-sans font-bold text-gray-900 flex items-center gap-1.5">
                                        {!! $r['route'] !!}
                                    </td>
                                    <td class="px-3 py-2.5 text-center font-bold text-blue-700">{{ $r['trips'] }}</td>
                                    <td class="px-3 py-2.5 text-right text-gray-700">{{ number_format($r['distance_nm'], 1) }}</td>
                                    <td class="px-3 py-2.5 text-right text-gray-700">{{ number_format($r['duration_h'], 1) }} h</td>
                                    <td class="px-3 py-2.5 text-right font-bold text-red-700">{{ number_format($r['total_mfo_l'], 0, ',', '.') }}</td>
                                    <td class="px-3 py-2.5 text-right font-bold text-amber-700">{{ number_format($r['total_hsd_l'], 0, ',', '.') }}</td>
                                    <td class="px-3 py-2.5 text-right font-bold text-gray-900 font-sans">Rp {{ number_format($r['fuel_cost_m'], 2) }} M</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Fleet Efficiency Ranking (Top 5 Best vs Top 5 Worst) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Top 5 Efficient -->
                <div class="rounded-lg bg-white p-6 shadow-sm border border-gray-200">
                    <h2 class="text-base font-bold text-gray-900 mb-1 flex items-center gap-2">
                        <i class="fas fa-medal text-emerald-600"></i>
                        Top 5 Kapal Paling Efisien (Lowest L/NM)
                    </h2>
                    <p class="text-xs text-gray-500 mb-4">Kapal dengan konsumsi bahan bakar terendah per mil laut.</p>

                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left border-collapse">
                            <thead class="bg-emerald-50 text-emerald-900 border-b font-semibold uppercase">
                                <tr>
                                    <th class="px-3 py-2">Kapal</th>
                                    <th class="px-3 py-2 text-center">Voyage</th>
                                    <th class="px-3 py-2 text-right">Jarak (NM)</th>
                                    <th class="px-3 py-2 text-center">Kecepatan</th>
                                    <th class="px-3 py-2 text-right">Efisiensi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 font-mono">
                                @foreach($ex['fleet_ranking']['top_efficient'] ?? [] as $sh)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-3 py-2 font-sans font-bold text-gray-900">{{ $sh['name'] }}</td>
                                        <td class="px-3 py-2 text-center font-bold text-blue-700">{{ $sh['voyages'] }}</td>
                                        <td class="px-3 py-2 text-right text-gray-700">{{ number_format($sh['distance_nm']) }}</td>
                                        <td class="px-3 py-2 text-center text-gray-700">{{ $sh['speed_kn'] }} kn</td>
                                        <td class="px-3 py-2 text-right font-bold text-emerald-700 font-sans">{{ number_format($sh['efficiency_l_nm'], 2) }} L/NM</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Top 5 Highest Burners -->
                <div class="rounded-lg bg-white p-6 shadow-sm border border-gray-200">
                    <h2 class="text-base font-bold text-gray-900 mb-1 flex items-center gap-2">
                        <i class="fas fa-exclamation-triangle text-red-600"></i>
                        Top 5 Kapal Konsumsi Tertinggi (Highest L/NM)
                    </h2>
                    <p class="text-xs text-gray-500 mb-4">Kapal dengan konsumsi bahan bakar tertinggi per mil laut (kandidat utama audit teknis).</p>

                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left border-collapse">
                            <thead class="bg-red-50 text-red-900 border-b font-semibold uppercase">
                                <tr>
                                    <th class="px-3 py-2">Kapal</th>
                                    <th class="px-3 py-2 text-center">Voyage</th>
                                    <th class="px-3 py-2 text-right">Jarak (NM)</th>
                                    <th class="px-3 py-2 text-center">Kecepatan</th>
                                    <th class="px-3 py-2 text-right">Efisiensi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 font-mono">
                                @foreach($ex['fleet_ranking']['top_heavy'] ?? [] as $sh)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-3 py-2 font-sans font-bold text-gray-900">{{ $sh['name'] }}</td>
                                        <td class="px-3 py-2 text-center font-bold text-blue-700">{{ $sh['voyages'] }}</td>
                                        <td class="px-3 py-2 text-right text-gray-700">{{ number_format($sh['distance_nm']) }}</td>
                                        <td class="px-3 py-2 text-center text-gray-700">{{ $sh['speed_kn'] }} kn</td>
                                        <td class="px-3 py-2 text-right font-bold text-red-700 font-sans">{{ number_format($sh['efficiency_l_nm'], 2) }} L/NM</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Strategic Actionable Recommendations for Executive Mentors -->
            <div class="rounded-lg bg-white p-6 shadow-sm border border-gray-200">
                <h2 class="text-lg font-bold text-gray-900 mb-1 flex items-center gap-2">
                    <i class="fas fa-clipboard-check text-red-600"></i>
                    4 Rekomendasi Strategis Berdampak Finansial untuk Manajemen SPIL
                </h2>
                <p class="text-xs text-gray-500 mb-4">Inisiatif operasional berbasis data empiris untuk menekan biaya bunker tahunan.</p>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($ex['strategic_recommendations'] ?? [] as $idx => $rec)
                        <div class="rounded-lg border border-gray-200 p-4 bg-gray-50/50 flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <span class="text-xs font-bold font-mono px-2 py-0.5 rounded bg-gray-200 text-gray-800">Inisiatif #{{ $idx + 1 }}</span>
                                    <span class="text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded">{{ $rec['potential_impact'] }}</span>
                                </div>
                                <h3 class="font-bold text-gray-900 text-sm mb-2">{{ $rec['title'] }}</h3>
                                <p class="text-xs text-gray-600 leading-relaxed">{{ $rec['detail'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- TAB 1: SIKLUS LENGKAP VOYAGE -->
        <div x-show="activeTab === 'voyages'" class="rounded-b-lg bg-white p-6 shadow-sm border border-gray-200">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="text-lg font-bold text-gray-900">Rincian Siklus Pelayaran 4-Fase</h2>
                    <p class="text-xs text-gray-500">Mengkonsolidasikan data keberangkatan, layar, kedatangan, dan sandar.</p>
                </div>
                <div class="text-xs text-gray-500">
                    Menampilkan {{ count($analysis['voyages']) }} pelayaran
                </div>
            </div>

            @if(empty($analysis['voyages']))
                <div class="rounded-lg border border-dashed border-gray-300 p-8 text-center text-gray-500 text-sm">
                    <i class="fas fa-ship text-gray-300 text-3xl mb-2"></i>
                    <p>Tidak ada data pelayaran dalam rentang tanggal yang dipilih.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left border-collapse">
                        <thead class="bg-gray-50 text-gray-700 border-b text-xs font-semibold uppercase">
                            <tr>
                                <th class="px-3 py-2.5">No / Voyage</th>
                                <th class="px-3 py-2.5">Rute Pelayaran</th>
                                <th class="px-3 py-2.5">Jadwal (Dep &rarr; Arr)</th>
                                <th class="px-3 py-2.5 text-center">Jarak (NM)</th>
                                <th class="px-3 py-2.5 text-center">Durasi Layar</th>
                                <th class="px-3 py-2.5 text-center">Kecepatan</th>
                                <th class="px-3 py-2.5 text-right">MFO (L)</th>
                                <th class="px-3 py-2.5 text-right">HSD (L)</th>
                                <th class="px-3 py-2.5 text-center">L/NM</th>
                                <th class="px-3 py-2.5 text-center">Reefer</th>
                                <th class="px-3 py-2.5">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($analysis['voyages'] as $index => $v)
                                <tr class="hover:bg-gray-50/75 transition">
                                    <td class="px-3 py-2.5 whitespace-nowrap font-medium text-gray-900">
                                        <div class="flex items-center gap-1.5">
                                            <span class="rounded bg-gray-100 px-1.5 py-0.5 text-xs font-mono text-gray-600">#{{ $index + 1 }}</span>
                                            <span class="font-mono text-xs">{{ $v['voyage_number'] }}</span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <div class="font-semibold text-gray-900 flex items-center gap-1.5 text-xs">
                                            <span>{{ $v['origin_port'] }}</span>
                                            <i class="fas fa-arrow-right text-gray-400 text-xs"></i>
                                            <span>{{ $v['destination_port'] }}</span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-xs text-gray-600">
                                        <div><span class="text-blue-700 font-semibold">Dep:</span> {{ date('d/m/y H:i', strtotime($v['departure_date'])) }}</div>
                                        <div><span class="text-emerald-700 font-semibold">Arr:</span> {{ date('d/m/y H:i', strtotime($v['arrival_date'])) }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-center font-bold text-gray-900 font-mono text-xs">
                                        {{ number_format($v['distance_nm'], 1, ',', '.') }}
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-center text-xs text-gray-700 font-mono">
                                        {{ number_format($v['sea_duration_hours'], 1, ',', '.') }} h
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-center font-semibold text-blue-700 font-mono text-xs">
                                        {{ number_format($v['average_speed_knots'], 1, ',', '.') }} kn
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-right font-mono font-bold text-red-700 text-xs">
                                        {{ number_format($v['me_mfo_sea'] + $v['ae_mfo_sea'] + $v['boiler_mfo_sea'] + $v['me_mfo_man'], 0, ',', '.') }}
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-right font-mono font-bold text-amber-700 text-xs">
                                        {{ number_format($v['me_hsd_sea'] + $v['ae_hsd_sea'] + $v['boiler_hsd_sea'] + $v['me_hsd_man'] + $v['ae_hsd_man'], 0, ',', '.') }}
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-center">
                                        <span class="rounded px-2 py-0.5 text-xs font-mono font-semibold {{ $v['fuel_efficiency_l_nm'] > 60 ? 'bg-red-50 text-red-700' : 'bg-green-50 text-green-700' }}">
                                            {{ number_format($v['fuel_efficiency_l_nm'], 2, ',', '.') }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-center text-xs">
                                        @if($v['reefer_20'] > 0 || $v['reefer_40'] > 0)
                                            <span class="rounded bg-blue-50 px-1.5 py-0.5 font-bold text-blue-800">
                                                {{ $v['reefer_20'] + ($v['reefer_40'] * 2) }} T
                                            </span>
                                        @else
                                            <span class="text-gray-300">-</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 text-xs text-gray-500 max-w-xs truncate" title="{{ $v['remarks'] }}">
                                        {{ $v['remarks'] ?: '-' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <!-- TAB 2: TREN BULANAN -->
        <div x-show="activeTab === 'chart'" class="rounded-b-lg bg-white p-6 shadow-sm border border-gray-200">
            <h2 class="text-lg font-bold text-gray-900 mb-1">Rekapitulasi dan Tren Bulanan</h2>
            <p class="text-xs text-gray-500 mb-6">Distribusi konsumsi MFO, solar HSD, dan jarak pelayaran per bulan.</p>

            @if(empty($analysis['monthly_trend']))
                <div class="rounded-lg border border-dashed border-gray-300 p-8 text-center text-gray-500 text-sm">
                    <p>Tidak ada data tren bulanan untuk periode ini.</p>
                </div>
            @else
                <div class="overflow-x-auto mb-6">
                    <table class="w-full text-sm text-left border-collapse">
                        <thead class="bg-gray-50 text-gray-700 border-b text-xs font-semibold uppercase">
                            <tr>
                                <th class="px-4 py-2.5">Bulan</th>
                                <th class="px-4 py-2.5 text-center">Voyage</th>
                                <th class="px-4 py-2.5 text-right">Jarak (NM)</th>
                                <th class="px-4 py-2.5 text-right">MFO (Liter)</th>
                                <th class="px-4 py-2.5 text-right">HSD (Liter)</th>
                                <th class="px-4 py-2.5 text-right">Total BBM (Liter)</th>
                                <th class="px-4 py-2.5 text-center">Rata-rata L/NM</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($analysis['monthly_trend'] as $m)
                                @php
                                    $totFuel = $m['mfo'] + $m['hsd'];
                                    $eff = $m['distance'] > 0 ? round($totFuel / $m['distance'], 2) : 0;
                                @endphp
                                <tr class="hover:bg-gray-50/75">
                                    <td class="px-4 py-2.5 font-semibold text-gray-900">{{ $m['month'] }}</td>
                                    <td class="px-4 py-2.5 text-center font-bold text-blue-700 font-mono">{{ $m['voyages'] }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-semibold text-gray-800">{{ number_format($m['distance'], 1, ',', '.') }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-bold text-red-700">{{ number_format($m['mfo'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-bold text-amber-700">{{ number_format($m['hsd'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-bold text-gray-900">{{ number_format($totFuel, 0, ',', '.') }}</td>
                                    <td class="px-4 py-2.5 text-center font-mono font-semibold">{{ number_format($eff, 2, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Clean CSS Bar Comparison -->
                <div class="space-y-3 pt-4 border-t border-gray-100">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-gray-600">Perbandingan Konsumsi: MFO (Merah) vs Solar HSD (Kuning)</h3>
                    @php
                        $maxFuel = 1;
                        foreach($analysis['monthly_trend'] as $m) {
                            $f = $m['mfo'] + $m['hsd'];
                            if ($f > $maxFuel) $maxFuel = $f;
                        }
                    @endphp
                    @foreach($analysis['monthly_trend'] as $m)
                        @php
                            $mfoPct = round(($m['mfo'] / $maxFuel) * 100, 1);
                            $hsdPct = round(($m['hsd'] / $maxFuel) * 100, 1);
                        @endphp
                        <div class="space-y-1">
                            <div class="flex justify-between text-xs font-medium text-gray-700">
                                <span>{{ $m['month'] }} ({{ $m['voyages'] }} voyage)</span>
                                <span class="font-mono">MFO: {{ number_format($m['mfo'], 0, ',', '.') }} L | HSD: {{ number_format($m['hsd'], 0, ',', '.') }} L</span>
                            </div>
                            <div class="h-4 w-full bg-gray-100 rounded flex overflow-hidden">
                                <div style="width: {{ $mfoPct }}%" class="bg-red-600 h-full" title="MFO: {{ number_format($m['mfo'], 0) }} L"></div>
                                <div style="width: {{ $hsdPct }}%" class="bg-amber-500 h-full" title="HSD: {{ number_format($m['hsd'], 0) }} L"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <!-- TAB 3: LOG HARIAN DI LAUT -->
        <div x-show="activeTab === 'sea_logs'" class="rounded-b-lg bg-white p-6 shadow-sm border border-gray-200">
            <h2 class="text-lg font-bold text-gray-900 mb-1">Log Harian di Laut (At Sea)</h2>
            <p class="text-xs text-gray-500 mb-4">Catatan harian konsumsi mesin utama, mesin bantu, boiler, dan jarak tempuh saat berlayar.</p>

            <div class="overflow-x-auto max-h-96">
                <table class="w-full text-xs text-left border-collapse">
                    <thead class="bg-gray-50 text-gray-700 border-b font-semibold uppercase sticky top-0">
                        <tr>
                            <th class="px-3 py-2">Tanggal</th>
                            <th class="px-3 py-2 text-right">M/E MFO</th>
                            <th class="px-3 py-2 text-right">M/E HSD</th>
                            <th class="px-3 py-2 text-right">A/E MFO</th>
                            <th class="px-3 py-2 text-right">A/E HSD</th>
                            <th class="px-3 py-2 text-right">Boiler MFO</th>
                            <th class="px-3 py-2 text-right">Boiler HSD</th>
                            <th class="px-3 py-2 text-center">Steam Time (h)</th>
                            <th class="px-3 py-2 text-center">Steam Dist (NM)</th>
                            <th class="px-3 py-2">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 font-mono">
                        @forelse($analysis['sea_logs'] as $s)
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2 font-sans font-semibold text-gray-900">{{ $s['report_date'] }}</td>
                                <td class="px-3 py-2 text-right text-red-700 font-bold">{{ number_format($s['me_mfo'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right text-amber-700 font-bold">{{ number_format($s['me_hsd'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right text-gray-700">{{ number_format($s['ae_mfo'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right text-amber-600 font-semibold">{{ number_format($s['ae_hsd'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right text-gray-500">{{ number_format($s['boiler_mfo'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-right text-gray-500">{{ number_format($s['boiler_hsd'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2 text-center font-sans">{{ $s['steam_time'] }}</td>
                                <td class="px-3 py-2 text-center font-sans font-semibold text-blue-700">{{ $s['steam_dist'] }}</td>
                                <td class="px-3 py-2 font-sans text-gray-500 truncate max-w-xs">{{ $s['remarks'] ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center py-4 font-sans text-gray-500">Tidak ada log harian di laut pada periode ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 4: LOG HARIAN DI PELABUHAN -->
        <div x-show="activeTab === 'port_logs'" class="rounded-b-lg bg-white p-6 shadow-sm border border-gray-200">
            <h2 class="text-lg font-bold text-gray-900 mb-1">Log Harian di Pelabuhan (At Port)</h2>
            <p class="text-xs text-gray-500 mb-4">Catatan harian konsumsi saat kapal sandar di pelabuhan untuk aktivitas bongkar muat dan kelistrikan.</p>

            <div class="overflow-x-auto max-h-96">
                <table class="w-full text-xs text-left border-collapse">
                    <thead class="bg-gray-50 text-gray-700 border-b font-semibold uppercase sticky top-0">
                        <tr>
                            <th class="px-4 py-2">Tanggal</th>
                            <th class="px-4 py-2 text-right">M/E MFO</th>
                            <th class="px-4 py-2 text-right">M/E HSD</th>
                            <th class="px-4 py-2 text-right">A/E MFO</th>
                            <th class="px-4 py-2 text-right">A/E HSD</th>
                            <th class="px-4 py-2 text-right">Boiler HSD</th>
                            <th class="px-4 py-2 text-right">Genset HSD</th>
                            <th class="px-4 py-2 text-center">Durasi Olah Gerak (h)</th>
                            <th class="px-4 py-2 text-center">Durasi Paralel A/E (h)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 font-mono">
                        @forelse($analysis['port_logs'] as $p)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2 font-sans font-semibold text-gray-900">{{ $p['report_date'] }}</td>
                                <td class="px-4 py-2 text-right text-red-700 font-bold">{{ number_format($p['me_mfo'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2 text-right text-amber-700 font-bold">{{ number_format($p['me_hsd'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2 text-right text-gray-700">{{ number_format($p['ae_mfo'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2 text-right text-amber-600 font-semibold">{{ number_format($p['ae_hsd'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2 text-right text-gray-500">{{ number_format($p['boiler_hsd'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2 text-right text-gray-800 font-semibold">{{ number_format($p['genset_hsd'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2 text-center font-sans">{{ $p['duration_manuev'] }}</td>
                                <td class="px-4 py-2 text-center font-sans font-semibold text-slate-800">{{ $p['ae_paralel_duration'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-4 font-sans text-gray-500">Tidak ada log harian di pelabuhan pada periode ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function setDateRange(start, end) {
    document.getElementById('start_date').value = start;
    document.getElementById('end_date').value = end;
    showLoader();
    document.getElementById('filterForm').submit();
}
</script>
@endsection
