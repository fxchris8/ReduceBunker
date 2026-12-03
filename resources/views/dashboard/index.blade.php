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

<div x-data="dashboardComponent()">
    <x-page-card
        title="Dashboard Konsumsi Bulanan"
        :subtitle="'Pemantauan konsumsi MFO & HSD armada · ' . $reportMonthLabel">
        <x-flash-alerts class="mb-4" />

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
    </x-page-card>

    {{-- Modals (Alpine + Chart.js managed) --}}
    @include('dashboard.partials.modal_daily_detail')
    @include('dashboard.partials.modal_all_vessels')
    @include('dashboard.partials.modal_ytd_vessels')
</div>
@endsection

@push('scripts')
    @include('dashboard.partials.scripts')
@endpush
