@extends('layouts.app')

@section('title', 'Baseline Management')

@section('content')
@php
    $sortLabels = [
        'updated_at' => 'Last Updated',
        'vessel_id' => 'Vessel Code',
        'vessel_name' => 'Vessel Name',
    ];
@endphp

<x-page-card
    id="fuel-baselines-page"
    :data-index-url="route('fuel-baseline.index')"
    :data-preview-url="route('fuel-baseline.preview-maritime')"
    title="Baseline Management"
    subtitle="Pengelolaan Static & Dynamic Fuel Baseline per kapal">
    @can('admin-access')
        <x-slot:actions>
            <button type="button"
                    data-open-pull-maritime
                    class="inline-flex items-center gap-1.5 rounded-md bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition-colors hover:bg-emerald-700">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                <span>Tarik dari Maritime Analysis</span>
            </button>
            <a href="{{ route('fuel-baseline.create') }}"
               class="inline-flex items-center rounded-md bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition-colors hover:bg-brand-700">
                + Add Fuel Baseline
            </a>
        </x-slot:actions>
    @endcan

    <x-flash-alerts :error="(isset($apiError) && $apiError) ? 'Gagal mengambil data dari API Vessel. Tidak dapat membandingkan data vessel saat ini.' : null" />

    @if(!(isset($apiError) && $apiError) && isset($missingVessels) && count($missingVessels) > 0)
        <div class="mb-4 flex flex-col gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-800 shadow-sm md:flex-row md:items-center md:justify-between">
            <div>
                <p class="text-sm font-bold">Warning!</p>
                <p class="text-xs">Terdapat <span class="font-bold">{{ count($missingVessels) }} vessel</span> belum terdaftar di baseline.</p>
            </div>
            <button
                type="button"
                command="show-modal"
                commandfor="missingVesselsModal"
                class="w-full rounded-md bg-amber-500 px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-amber-600 md:w-auto">
                Lihat Detail
            </button>
        </div>
    @endif

    <form method="GET" action="{{ route('fuel-baseline.index') }}" id="filterForm" class="relative z-30">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <input type="hidden" name="sort_by" id="sortByInput" value="{{ $sortBy }}">
        <input type="hidden" name="sort_dir" id="sortDirInput" value="{{ $sortDir }}">

        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-gray-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                    </span>
                    <input type="text"
                           name="search"
                           id="searchInput"
                           value="{{ $search }}"
                           placeholder="Search vessel code / name..."
                           class="w-64 rounded-lg border border-gray-300 py-1.5 pl-9 pr-8 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                    @if($search)
                        <a href="{{ route('fuel-baseline.index', array_filter(['per_page' => $perPage, 'sort_by' => $sortBy, 'sort_dir' => $sortDir])) }}"
                           aria-label="Hapus pencarian"
                           class="absolute inset-y-0 right-2 flex items-center text-gray-400 transition hover:text-gray-600">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                            </svg>
                        </a>
                    @endif
                </div>
                <div class="h-5 w-px bg-gray-300"></div>
                <div class="relative z-40">
                    <button type="button" data-toggle-filter-dropdown
                            class="flex items-center gap-2 rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-600 transition hover:bg-gray-100">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-gray-500" viewBox="0 0 24 24"
                             fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
                        </svg>
                        <span id="sortLabel">{{ $sortLabels[$sortBy] ?? 'Last Updated' }}</span>
                        <span data-toggle-sort-dir
                              role="button"
                              tabindex="0"
                              title="Toggle sort direction"
                              class="flex items-center text-brand-600 transition hover:text-brand-700">
                            <svg data-sort-icon="asc" xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 {{ $sortDir === 'asc' ? '' : 'hidden' }}" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/>
                            </svg>
                            <svg data-sort-icon="desc" xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 {{ $sortDir === 'asc' ? 'hidden' : '' }}" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/>
                            </svg>
                        </span>
                    </button>
                    <div id="filterDropdown"
                         class="absolute left-0 top-10 z-50 hidden w-52 rounded-lg border border-gray-200 bg-white py-1 shadow-xl">
                        <div class="flex items-center justify-between border-b border-gray-100 px-3 py-2">
                            <span class="text-xs font-semibold uppercase tracking-wide text-gray-500">Sort By</span>
                            <button type="button" data-close-filter-dropdown aria-label="Tutup menu urutkan"
                                    class="text-gray-400 transition hover:text-gray-600">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                                </svg>
                            </button>
                        </div>
                        @foreach($sortLabels as $value => $label)
                            <button type="button"
                                    data-select-sort="{{ $value }}"
                                    data-sort-label="{{ $label }}"
                                    class="flex w-full items-center justify-between px-4 py-2 text-sm transition hover:bg-brand-50 hover:text-brand-700 {{ $sortBy === $value ? 'bg-brand-50 font-semibold text-brand-700' : 'text-gray-700' }}">
                                <span>{{ $label }}</span>
                                @if($sortBy === $value)
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none"
                                         stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <polyline points="20 6 9 17 4 12"/>
                                    </svg>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="flex items-center gap-3 text-sm text-gray-500">
                <div class="flex items-center gap-2">
                    <span>Show</span>
                    <select name="per_page"
                            aria-label="Jumlah baris per halaman"
                            class="rounded border border-gray-300 px-2 py-1 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                        @foreach(['10', '25', '50', 'all'] as $option)
                            <option value="{{ $option }}" @selected($perPage == $option)>
                                {{ $option === 'all' ? 'All' : $option }}
                            </option>
                        @endforeach
                    </select>
                    <span>entries</span>
                </div>
                <div class="h-4 w-px bg-gray-300"></div>
                <span id="dataInfo">
                    @if($isPaginated)
                        Showing {{ $fuelBaselines->firstItem() }}–{{ $fuelBaselines->lastItem() }} of {{ $fuelBaselines->total() }} entries
                    @else
                        Showing {{ $fuelBaselines->count() }} entries
                    @endif
                </span>
            </div>
        </div>
    </form>

    <div class="max-h-[80vh] overflow-x-auto overflow-y-auto" id="tableWrapper">
        <table id="baselineTable" class="w-full border-separate border-spacing-0 rounded border-l border-t border-gray-300 text-center text-sm">
            <thead class="sticky top-0 z-20 bg-gray-100 text-gray-700">
                <tr>
                    <th rowspan="2" class="sticky left-0 z-30 border-b border-r border-gray-300 bg-gray-100 px-4 py-3 align-middle text-xs uppercase tracking-wide">Vessel Code</th>
                    <th rowspan="2" class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 align-middle text-xs uppercase tracking-wide">Vessel Name</th>
                    <th rowspan="2" class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 align-middle text-xs uppercase tracking-wide">ME Fuel Type</th>
                    <th rowspan="2" class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 align-middle text-xs uppercase tracking-wide">AE Fuel Type</th>
                    <th colspan="7" class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 text-center text-xs uppercase tracking-wide">Static Baseline</th>
                    <th colspan="2" class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 text-center text-xs uppercase tracking-wide">Dynamic Baseline</th>
                    <th rowspan="2" class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 align-middle text-xs uppercase tracking-wide">Density</th>
                    <th rowspan="2" class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 align-middle text-xs uppercase tracking-wide">Speed (Knot)</th>
                    <th rowspan="2" class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 align-middle text-xs uppercase tracking-wide">Last Updated</th>
                    @can('admin-access')
                        <th rowspan="2" class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 align-middle text-xs uppercase tracking-wide">Actions</th>
                    @endcan
                </tr>
                <tr>
                    <th class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 text-xs uppercase tracking-wide">ME (L/Hours)</th>
                    <th class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 text-xs uppercase tracking-wide">AE (L/Hours)</th>
                    <th class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 text-xs uppercase tracking-wide">BL 1 AE Reefer</th>
                    <th class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 text-xs uppercase tracking-wide">BL 2 AE Reefer (Parallel)</th>
                    <th class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 text-xs uppercase tracking-wide">BL L/Nm</th>
                    <th class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 text-xs uppercase tracking-wide">Safety Stock ME/Day</th>
                    <th class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 text-xs uppercase tracking-wide">Safety Stock AE/Day</th>
                    <th class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 text-xs uppercase tracking-wide">ME (L/Hours)</th>
                    <th class="border-b border-r border-gray-300 bg-gray-100 px-4 py-3 text-xs uppercase tracking-wide">Safety Stock ME/Day</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200 tabular-nums">
                @forelse($fuelBaselines as $baseline)
                    <tr class="odd:bg-white even:bg-gray-50 hover:bg-brand-50/70">
                        <td class="sticky left-0 z-10 border-b border-r border-gray-200 bg-inherit px-4 py-3 font-semibold">{{ $baseline->vessel->vessel_id }}</td>
                        <td class="border-b border-r border-gray-200 px-4 py-3 text-left">{{ $baseline->vessel->vessel_name }}</td>
                        <td class="border-b border-r border-gray-200 px-4 py-3">{{ $baseline->me_fuel_type ?? '-' }}</td>
                        <td class="border-b border-r border-gray-200 px-4 py-3">{{ $baseline->ae_fuel_type ?? '-' }}</td>

                        {{-- Static Baseline --}}
                        <td class="border-b border-r border-gray-200 px-4 py-3">{{ $baseline->static_bl_me }}</td>
                        <td class="border-b border-r border-gray-200 px-4 py-3">{{ $baseline->static_bl_ae }}</td>
                        <td class="border-b border-r border-gray-200 px-4 py-3">{{ $baseline->bl_ae_1_reffer ?? '-' }}</td>
                        <td class="border-b border-r border-gray-200 px-4 py-3">{{ $baseline->ae_parallel_2 ?? '-' }}</td>
                        <td class="border-b border-r border-gray-200 px-4 py-3">{{ $baseline->bl_l_nm ?? '-' }}</td>
                        <td class="border-b border-r border-gray-200 px-4 py-3 font-semibold">
                            {{ $baseline->ss_me }}
                            <span class="text-xs font-normal text-gray-400">({{ $baseline->ss_multiplier_me }}x)</span>
                        </td>
                        <td class="border-b border-r border-gray-200 px-4 py-3 font-semibold">
                            {{ $baseline->ss_ae }}
                            <span class="text-xs font-normal text-gray-400">({{ $baseline->ss_multiplier_ae }}x)</span>
                        </td>

                        {{-- Dynamic Baseline --}}
                        <td class="border-b border-r border-gray-200 px-4 py-3">{{ $baseline->dynamic_bl_me }}</td>
                        <td class="border-b border-r border-gray-200 px-4 py-3 font-semibold">
                            {{ $baseline->ss_bl_me_dynamic }}
                            <span class="text-xs font-normal text-gray-400">({{ $baseline->ss_multiplier_me_dynamic }}x)</span>
                        </td>

                        {{-- Other --}}
                        <td class="border-b border-r border-gray-200 px-4 py-3">{{ $baseline->density }}</td>
                        <td class="border-b border-r border-gray-200 px-4 py-3">{{ $baseline->speed }}</td>
                        <td class="border-b border-r border-gray-200 px-4 py-3 text-xs text-gray-500">
                            {{ ($baseline->updated_at ?? $baseline->created_at)?->format('d M Y H:i') ?? '-' }}
                        </td>
                        @can('admin-access')
                            <td class="border-b border-r border-gray-200 px-4 py-3">
                                <div class="flex justify-center gap-2">
                                    <a href="{{ route('fuel-baseline.edit', $baseline) }}"
                                       class="rounded p-1 text-amber-500 transition hover:bg-amber-50 hover:text-amber-600"
                                       title="Edit">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none"
                                             stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                        </svg>
                                    </a>

                                    <form action="{{ route('fuel-baseline.destroy', $baseline) }}"
                                          method="POST"
                                          data-confirm="Are you sure you want to delete the baseline for vessel {{ $baseline->vessel->vessel_id }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="rounded p-1 text-red-500 transition hover:bg-red-50 hover:text-red-600"
                                                title="Delete">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none"
                                                 stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <polyline points="3 6 5 6 21 6"/>
                                                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                                                <path d="M10 11v6M14 11v6"/>
                                                <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                                            </svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        @endcan
                    </tr>
                @empty
                    <tr>
                        <td colspan="17" class="px-4 py-8 text-center text-gray-400">
                            No fuel baseline data available.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div id="paginationWrapper" class="mt-4 flex flex-col items-center gap-2">
        @if($isPaginated && $fuelBaselines->hasPages())
            {{ $fuelBaselines->links() }}
        @endif
    </div>
</x-page-card>

@if(!(isset($apiError) && $apiError) && isset($missingVessels) && count($missingVessels) > 0)
    <x-fuel-baselines.missing-vessels-modal :missing-vessels="$missingVessels" />
@endif

@can('admin-access')
    <x-fuel-baselines.pull-maritime-modal
        :default-start-date="$defaultStartDate"
        :default-end-date="$defaultEndDate" />
@endcan
@endsection

@push('scripts')
    <script defer src="{{ asset('js/fuel-baselines.js') }}?v={{ @filemtime(public_path('js/fuel-baselines.js')) }}"></script>
@endpush
