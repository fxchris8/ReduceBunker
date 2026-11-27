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
    <div class="rounded-lg border border-gray-200 bg-white">
        <div class="border-b border-gray-200 bg-gray-50 px-6 py-4">
            <h1 class="text-lg font-semibold text-gray-900">Dashboard Konsumsi Bulanan</h1>
            <p class="mt-1 text-xs text-gray-500">Pemantauan konsumsi MFO &amp; HSD armada · {{ $reportMonthLabel }}</p>
        </div>

        <div class="p-6">
            @if(session('success'))
                <div class="mb-4 rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-700 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-check-circle text-green-600 text-base"></i>
                        <span class="font-medium">{{ session('success') }}</span>
                    </div>
                </div>
            @endif

            @if(session('error'))
                <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-exclamation-circle text-red-600 text-base"></i>
                        <span class="font-medium">{{ session('error') }}</span>
                    </div>
                </div>
            @endif

            {{-- 1. Filter Header, Download & Sync Data --}}
            @include('dashboard.partials.header_filters')

            {{-- 2. Navigasi Tab Utama (Ringkasan Bulanan vs Analisis Sister Ship) --}}
            @include('dashboard.partials.tab_navigation')

            {{-- 3. Tab 1: Ringkasan Bulanan --}}
            <div x-show="activeTab === 'monthly'">
                @include('dashboard.partials.tab_monthly')
            </div>

            {{-- 4. Tab 2: Analisis Sister Ship --}}
            <div x-show="activeTab === 'sister'" x-cloak class="mt-6 space-y-6">
                @include('dashboard.partials.tab_sister')
            </div>
        </div>
    </div>

    {{-- Modals --}}
    @include('dashboard.partials.modal_daily_detail')
    @include('dashboard.partials.modal_all_vessels')
    @include('dashboard.partials.modal_ytd_vessels')
</div>

{{-- Scripts (Alpine.js component & Chart.js) --}}
@include('dashboard.partials.scripts')
@endsection
