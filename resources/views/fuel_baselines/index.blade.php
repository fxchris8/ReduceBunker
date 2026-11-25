@extends('layouts.app')

@section('title', 'Baseline Management')

@section('content')
<div class="container mx-auto py-6 px-4">
    @if (isset($apiError) && $apiError)
        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-4 rounded shadow-sm">
            <p class="font-bold">Error!</p>
            <p>Gagal mengambil data dari API Vessel. Tidak dapat membandingkan data vessel saat ini.</p>
        </div>
    @elseif(isset($missingVessels) && count($missingVessels) > 0)
        <div class="bg-yellow-50 border border-yellow-300 text-yellow-800 p-4 mb-4 rounded-lg shadow-sm flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <p class="font-bold">Warning!</p>
                <p class="text-sm">Terdapat <span class="font-bold">{{ count($missingVessels) }} vessel</span> belum terdaftar di baseline.</p>
            </div>
            <button
                type="button"
                onclick="openMissingVesselsModal()"
                class="bg-yellow-500 hover:bg-yellow-600 text-white font-semibold py-2 px-4 rounded text-sm w-full md:w-auto">
                Lihat Detail
            </button>
        </div>

        <div id="missingVesselsModal" class="hidden fixed inset-0 z-50">
            <div class="absolute inset-0 bg-gray-900/50" onclick="closeMissingVesselsModal()"></div>

            <div class="relative flex min-h-full items-center justify-center p-4" onclick="closeMissingVesselsModal()">
                <div class="w-full max-w-3xl rounded-lg bg-white shadow-xl" onclick="event.stopPropagation()">
                    <div class="flex items-center justify-between px-5 py-4 border-b">
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900">Vessel Tidak Terdaftar di Baseline</h3>
                            <p class="text-sm text-gray-500">Total: {{ count($missingVessels) }} vessel</p>
                        </div>
                        <button
                            type="button"
                            onclick="closeMissingVesselsModal()"
                            class="text-gray-400 hover:text-gray-600 p-1 rounded"
                            aria-label="Tutup modal">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="18" y1="6" x2="6" y2="18"/>
                                <line x1="6" y1="6" x2="18" y2="18"/>
                            </svg>
                        </button>
                    </div>

                    <div class="px-5 py-4">
                        <div class="border rounded-lg overflow-hidden">
                            <div class="max-h-[60vh] overflow-auto">
                                <table class="w-full text-sm text-left border-collapse">
                                    <thead class="bg-gray-100 text-gray-700 sticky top-0 z-10">
                                        <tr>
                                            <th class="px-4 py-2 border-b w-16">No</th>
                                            <th class="px-4 py-2 border-b w-32">Vessel ID</th>
                                            <th class="px-4 py-2 border-b">Vessel Name</th>
                                            @can('admin-access')
                                            <th class="px-4 py-2 border-b">Action</th>
                                            @endcan
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($missingVessels as $vessel)
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-4 py-2 border-b text-gray-500">{{ $loop->iteration }}</td>
                                            <td class="px-4 py-2 border-b font-medium">{{ data_get($vessel, 'vessel_id') }}</td>
                                            <td class="px-4 py-2 border-b">{{ data_get($vessel, 'vessel_name') }}</td>
                                            @can('admin-access')
                                            <td class="px-4 py-2 border-b">
                                                <a href="{{ route('fuel-baseline.create', [
                                                    'vessel_id' => data_get($vessel, 'vessel_id'),
                                                    'vessel_name' => data_get($vessel, 'vessel_name'),
                                                ]) }}" class="text-blue-500 hover:underline">+ Add Baseline</a>
                                            </td>
                                            @endcan
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="px-5 py-4 border-t flex justify-end">
                        <button
                            type="button"
                            onclick="closeMissingVesselsModal()"
                            class="px-4 py-2 bg-gray-600 text-white text-sm font-medium rounded-md hover:bg-gray-700">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
    <div class="bg-white rounded-lg shadow-md">
        <div class="bg-gray-50 px-4 py-4 border-b flex items-center justify-between">
            <h1 class="text-xl font-bold">Baseline Management</h1>
            @can('admin-access')
            <div class="flex items-center gap-2">
                <button type="button"
                        onclick="openPullMaritimeModal()"
                        class="bg-emerald-600 hover:bg-emerald-700 text-white px-3.5 py-2 rounded-md text-sm font-semibold shadow-sm transition inline-flex items-center gap-1.5">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                    Tarik dari Maritime Analysis
                </button>
                <a href="{{ route('fuel-baseline.create') }}"
                   class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 text-sm font-semibold">
                    + Add Fuel Baseline
                </a>
            </div>
            @endcan
        </div>

        <div class="p-6">
            @if(session('success'))
                <div class="bg-green-100 text-green-700 px-4 py-3 rounded mb-4">
                    {{ session('success') }}
                </div>
            @endif

            <form method="GET" action="{{ route('fuel-baseline.index') }}" id="filterForm" class="relative z-30">
                <input type="hidden" name="per_page"  value="{{ $perPage }}">
                <input type="hidden" name="sort_by"   id="sortByInput"  value="{{ $sortBy }}">
                <input type="hidden" name="sort_dir"  id="sortDirInput" value="{{ $sortDir }}">

                <div class="flex items-center justify-between mb-4 gap-3">
                    <div class="flex items-center gap-2 text-sm">
                        <div class="relative">
                            <span class="absolute inset-y-0 left-3 flex items-center text-gray-400 pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                                </svg>
                            </span>
                            <input type="text"
                                name="search"
                                id="searchInput"
                                value="{{ $search }}"
                                placeholder="Search vessel code / name..."
                                class="w-64 pl-9 pr-8 py-1.5 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-blue-400">
                            @if($search)
                                <a href="{{ route('fuel-baseline.index', array_filter(['per_page' => $perPage, 'sort_by' => $sortBy, 'sort_dir' => $sortDir])) }}"
                                class="absolute inset-y-0 right-2 flex items-center text-gray-400 hover:text-gray-600 transition">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                                    </svg>
                                </a>
                            @endif
                        </div>
                        <div class="w-px h-5 bg-gray-300"></div>
                        <div class="relative z-40">
                            <button type="button" onclick="toggleFilterDropdown()"
                                    class="flex items-center gap-2 border border-gray-300 rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 transition">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-gray-500" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
                                </svg>
                                <span id="sortLabel">
                                    @php
                                        $sortLabels = ['updated_at' => 'Last Updated', 'vessel_id' => 'Vessel Code', 'vessel_name' => 'Vessel Name'];
                                    @endphp
                                    {{ $sortLabels[$sortBy] ?? 'Last Updated' }}
                                </span>
                                <span onclick="event.stopPropagation(); toggleSortDir()"
                                    title="Toggle sort direction"
                                    class="flex items-center text-blue-500 hover:text-blue-700 transition">
                                    @if($sortDir === 'asc')
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/>
                                        </svg>
                                    @else
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/>
                                        </svg>
                                    @endif
                                </span>
                            </button>
                            <div id="filterDropdown"
                                class="hidden absolute top-10 left-0 z-50 bg-white border border-gray-200 rounded-lg shadow-xl w-52 py-1">
                                <div class="flex items-center justify-between px-3 py-2 border-b border-gray-100">
                                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Sort By</span>
                                    <button type="button" onclick="closeFilterDropdown()"
                                            class="text-gray-400 hover:text-gray-600 transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                                        </svg>
                                    </button>
                                </div>
                                @foreach(['updated_at' => 'Last Updated', 'vessel_id' => 'Vessel Code', 'vessel_name' => 'Vessel Name'] as $value => $label)
                                    <button type="button"
                                            onclick="selectSort('{{ $value }}', '{{ $label }}')"
                                            class="w-full flex items-center justify-between px-4 py-2 text-sm hover:bg-blue-50 hover:text-blue-600 transition
                                                {{ $sortBy === $value ? 'text-blue-600 font-semibold bg-blue-50' : 'text-gray-700' }}">
                                        <span>{{ $label }}</span>
                                        @if($sortBy === $value)
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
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
                            <select name="per_page" onchange="document.getElementById('filterForm').submit()"
                                    class="border border-gray-300 rounded px-2 py-1 text-sm focus:outline-none focus:ring-1 focus:ring-blue-400">
                                @foreach(['10', '25', '50', 'all'] as $option)
                                    <option value="{{ $option }}" {{ $perPage == $option ? 'selected' : '' }}>
                                        {{ $option === 'all' ? 'All' : $option }}
                                    </option>
                                @endforeach
                            </select>
                            <span>entries</span>
                        </div>
                        <div class="w-px h-4 bg-gray-300"></div>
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

            <div class="overflow-x-auto overflow-y-auto max-h-[80vh]" id="tableWrapper">
                <table id="baselineTable" class="border-separate border-spacing-0 border-t border-l border-gray-300 w-full text-sm text-center rounded">
                    <thead class="bg-gray-100 text-gray-700 sticky top-0 z-20">
                        <tr>
                            <th rowspan="2" class="sticky left-0 z-30 bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs align-middle">Vessel Code</th>
                            <th rowspan="2" class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs align-middle">Vessel Name</th>
                            <th rowspan="2" class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs align-middle">ME Fuel Type</th>
                            <th rowspan="2" class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs align-middle">AE Fuel Type</th>
                            <th colspan="7" class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs text-center">Static Baseline</th>
                            <th colspan="2" class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs text-center">Dynamic Baseline</th>
                            <th rowspan="2" class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs align-middle">Density</th>
                            <th rowspan="2" class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs align-middle">Speed (Knot)</th>
                            <th rowspan="2" class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs align-middle">Last Updated</th>
                            @can('admin-access')
                            <th rowspan="2" class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs align-middle">Actions</th>
                            @endcan
                        </tr>
                        <tr>
                            <th class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs">ME (L/Hours)</th>
                            <th class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs">AE (L/Hours)</th>
                            <th class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs">BL 1 AE Reefer</th>
                            <th class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs">BL 2 AE Reefer (Parallel)</th>
                            <th class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs">BL L/Nm</th>
                            <th class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs">Safety Stock ME/Day</th>
                            <th class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs">Safety Stock AE/Day</th>
                            <th class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs">ME (L/Hours)</th>
                            <th class="bg-gray-100 border-r border-b border-gray-300 px-4 py-3 uppercase tracking-wide text-xs">Safety Stock ME/Day</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-200">
                        @forelse($fuelBaselines as $baseline)
                            <tr class="odd:bg-white even:bg-gray-50 hover:bg-blue-50">
                                <td class="sticky left-0 z-10 bg-inherit border-r border-b border-gray-200 px-4 py-3 font-semibold">
                                    {{ $baseline->vessel->vessel_id }}
                                </td>
                                <td class="border-r border-b border-gray-200 px-4 py-3 text-left">
                                    {{ $baseline->vessel->vessel_name }}
                                </td>
                                <td class="border-r border-b border-gray-200 px-4 py-3">
                                    {{ $baseline->me_fuel_type ?? '-' }}
                                </td>
                                <td class="border-r border-b border-gray-200 px-4 py-3">
                                    {{ $baseline->ae_fuel_type ?? '-' }}
                                </td>

                                {{-- Static Baseline --}}
                                <td class="border-r border-b border-gray-200 px-4 py-3">
                                    {{ $baseline->static_bl_me }}
                                </td>
                                <td class="border-r border-b border-gray-200 px-4 py-3">
                                    {{ $baseline->static_bl_ae }}
                                </td>
                                <td class="border-r border-b border-gray-200 px-4 py-3">
                                    {{ $baseline->bl_ae_1_reffer ?? '-' }}
                                </td>
                                <td class="border-r border-b border-gray-200 px-4 py-3">
                                    {{ $baseline->ae_parallel_2 ?? '-' }}
                                </td>
                                <td class="border-r border-b border-gray-200 px-4 py-3">
                                    {{ $baseline->bl_l_nm ?? '-' }}
                                </td>
                                 <td class="border-r border-b border-gray-200 px-4 py-3 font-semibold">
                                    {{ $baseline->ss_me }}
                                    <span class="text-xs text-gray-400 font-normal">
                                        ({{ $baseline->ss_multiplier_me }}x)
                                    </span>
                                </td>
                                <td class="border-r border-b border-gray-200 px-4 py-3 font-semibold">
                                    {{ $baseline->ss_ae }}
                                    <span class="text-xs text-gray-400 font-normal">
                                        ({{ $baseline->ss_multiplier_ae }}x)
                                    </span>
                                </td>

                                {{-- Dynamic Baseline --}}
                                <td class="border-r border-b border-gray-200 px-4 py-3">
                                    {{ $baseline->dynamic_bl_me }}
                                </td>
                                <td class="border-r border-b border-gray-200 px-4 py-3 font-semibold">
                                    {{ $baseline->ss_bl_me_dynamic }}
                                    <span class="text-xs text-gray-400 font-normal">
                                        ({{ $baseline->ss_multiplier_me_dynamic }}x)
                                    </span>
                                </td>

                                {{-- Other --}}
                                <td class="border-r border-b border-gray-200 px-4 py-3">
                                    {{ $baseline->density }}
                                </td>
                                <td class="border-r border-b border-gray-200 px-4 py-3">
                                    {{ $baseline->speed }}
                                </td>
                                <td class="border-r border-b border-gray-200 px-4 py-3 text-gray-500 text-xs">
                                    {{ ($baseline->updated_at ?? $baseline->created_at)?->format('d M Y H:i') ?? '-' }}
                                </td>
                                @can('admin-access')
                                <td class="border-r border-b border-gray-200 px-4 py-3">
                                    <div class="flex justify-center gap-2">
                                        <a href="{{ route('fuel-baseline.edit', $baseline) }}"
                                           class="text-yellow-500 hover:text-yellow-600 p-1 rounded hover:bg-yellow-50 transition"
                                           title="Edit">
                                            <svg xmlns="http://www.w3.org/2000/svg"
                                                 class="w-5 h-5"
                                                 viewBox="0 0 24 24"
                                                 fill="none"
                                                 stroke="currentColor"
                                                 stroke-width="2"
                                                 stroke-linecap="round"
                                                 stroke-linejoin="round">
                                                <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                                                <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                            </svg>
                                        </a>

                                        <form
                                            action="{{ route('fuel-baseline.destroy', $baseline) }}"
                                            method="POST"
                                            onsubmit="return confirm('Are you sure you want to delete the baseline for vessel {{ $baseline->vessel->vessel_id }}?')"
                                        >
                                            @csrf
                                            @method('DELETE')

                                            <button
                                                type="submit"
                                                class="text-red-500 hover:text-red-600 p-1 rounded hover:bg-red-50 transition"
                                                title="Delete"
                                            >
                                                <svg xmlns="http://www.w3.org/2000/svg"
                                                     class="w-5 h-5"
                                                     viewBox="0 0 24 24"
                                                     fill="none"
                                                     stroke="currentColor"
                                                     stroke-width="2"
                                                     stroke-linecap="round"
                                                     stroke-linejoin="round">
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
                                <td colspan="13" class="px-4 py-8 text-gray-400 text-center">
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
        </div>
    </div>
</div>

@can('admin-access')
{{-- Modal Tarik Baseline dari Maritime Analysis (Untuk Semua Kapal) --}}
<div id="pullMaritimeModal" class="hidden fixed inset-0 z-50 overflow-y-auto" aria-labelledby="maritime-modal-title" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-gray-900/50" onclick="closePullMaritimeModal()"></div>

    <div class="relative flex min-h-full items-center justify-center p-4" onclick="closePullMaritimeModal()">
        <div class="w-full max-w-5xl rounded-lg bg-white shadow-xl" onclick="event.stopPropagation()">

            {{-- Modal Header --}}
            <div class="flex items-center justify-between px-5 py-4 border-b">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900" id="maritime-modal-title">Tarik Baseline dari Maritime Report Analysis</h3>
                    <p class="text-sm text-gray-500">Memperbarui rekomendasi Static Baseline (ME, AE, BL, Speed, Reefer) untuk seluruh armada kapal.</p>
                </div>
                <button type="button" onclick="closePullMaritimeModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded" aria-label="Tutup modal">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="6" x2="6" y2="18"/>
                        <line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>

            <div class="px-5 py-4">
                {{-- Periode Tanggal Analisis (Untuk Seluruh Kapal) --}}
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 mb-4">
                    <div class="flex items-center">
                        <div class="flex items-center gap-2 w-full sm:w-auto">
                            <div class="flex items-center gap-1.5 text-xs text-slate-600">
                                <label for="maritimeStartDate" class="font-medium">Mulai:</label>
                                <input type="date" id="maritimeStartDate" value="{{ $defaultStartDate }}" max="{{ today('Asia/Jakarta')->toDateString() }}"
                                       class="border border-gray-300 rounded-lg px-2.5 py-1 text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                            </div>
                            <div class="flex items-center gap-1.5 text-xs text-slate-600">
                                <label for="maritimeEndDate" class="font-medium">S/D:</label>
                                <input type="date" id="maritimeEndDate" value="{{ $defaultEndDate }}" max="{{ today('Asia/Jakarta')->toDateString() }}"
                                       class="border border-gray-300 rounded-lg px-2.5 py-1 text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                            </div>
                            <button type="button" onclick="fetchMaritimePreview()"
                                    class="bg-emerald-600 hover:bg-emerald-700 text-white font-semibold px-3 py-1.5 rounded-lg text-xs shadow-sm transition inline-flex items-center gap-1">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                </svg>
                                <span>Muat Ulang</span>
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Loading State --}}
                <div id="maritimeLoadingState" class="py-12 text-center">
                    <div class="inline-block w-9 h-9 border-3 border-emerald-600 border-t-transparent rounded-full animate-spin mb-3"></div>
                    <p class="text-sm font-semibold text-gray-700">Menganalisis data pelayaran seluruh armada kapal...</p>
                    <p class="text-xs text-gray-400 mt-1">Menghitung kecepatan, laju ME, laju AE, dan reefer untuk seluruh kapal...</p>
                </div>

                {{-- Error State --}}
                <div id="maritimeErrorState" class="hidden mb-4 rounded-lg bg-red-50 border border-red-200 p-4 text-xs text-red-800">
                    <div class="flex items-center gap-2 font-bold text-red-900 mb-1">
                        <svg class="h-4 w-4 text-red-600 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.586l1.293 1.293a1 1 0 001.414-1.414L11.586 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                        </svg>
                        <span>Gagal Memuat Data</span>
                    </div>
                    <p id="maritimeErrorMessage">Terjadi kesalahan saat mengambil data analisis.</p>
                </div>

                {{-- Form Konten Hasil Preview --}}
                <form method="POST" action="{{ route('fuel-baseline.pull-maritime') }}" id="pullMaritimeForm" class="hidden">
                    @csrf
                    <input type="hidden" name="start_date" id="hiddenStartDate">
                    <input type="hidden" name="end_date" id="hiddenEndDate">


                    {{-- Warning Alert Box (> 15% tolerance) --}}
                    <div id="maritimeToleranceAlert" class="hidden mb-4 rounded-xl border-2 border-amber-400 bg-amber-50 p-4 text-amber-950 shadow-sm">
                        <div class="flex items-center gap-2 font-bold text-amber-900 text-sm">
                            <svg class="h-5 w-5 text-amber-600 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                            </svg>
                            <span>Peringatan: Terdapat <span id="warningVesselCountText">0</span> Kapal yang Melebihi Batas Toleransi 15%</span>
                        </div>
                        <p class="text-xs text-amber-800 mt-1">
                            Kapal-kapal berikut sudah terdaftar di Baseline Management, namun memiliki deviasi hasil analisis maritim melebihi <strong>15%</strong> dibanding baseline saat ini:
                        </p>
                        <div class="overflow-y-auto mt-2 pr-1" style="max-height: 72px;">
                            <ul id="maritimeWarningList" class="list-disc list-inside text-xs text-amber-900 space-y-0.5 font-semibold"></ul>
                        </div>
                    </div>

                    {{-- Filter Tabs & Search Bar --}}
                    <div class="flex flex-col sm:flex-row items-center justify-between gap-2.5 mb-3">
                        <div class="flex items-center gap-1.5 overflow-x-auto w-full sm:w-auto pb-1 sm:pb-0 text-xs">
                            <button type="button" onclick="setFleetFilter('all')" id="tabBtn_all"
                                    class="px-3 py-1.5 rounded-lg font-semibold bg-emerald-600 text-white transition">
                                Semua (<span id="tabCount_all">0</span>)
                            </button>
                            <button type="button" onclick="setFleetFilter('warning')" id="tabBtn_warning"
                                    class="px-3 py-1.5 rounded-lg font-medium bg-gray-100 text-gray-700 hover:bg-gray-200 transition">
                                ⚠️ Peringatan >15% (<span id="tabCount_warning">0</span>)
                            </button>
                            <button type="button" onclick="setFleetFilter('normal')" id="tabBtn_normal"
                                    class="px-3 py-1.5 rounded-lg font-medium bg-gray-100 text-gray-700 hover:bg-gray-200 transition">
                                ✓ Normal (<span id="tabCount_normal">0</span>)
                            </button>
                            <button type="button" onclick="setFleetFilter('new')" id="tabBtn_new"
                                    class="px-3 py-1.5 rounded-lg font-medium bg-gray-100 text-gray-700 hover:bg-gray-200 transition">
                                Baru (<span id="tabCount_new">0</span>)
                            </button>
                        </div>
                        <div class="w-full sm:w-60">
                            <input type="text" id="fleetSearchInput" oninput="filterFleetTable()" placeholder="Cari kode / nama kapal..."
                                   class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-xs focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        </div>
                    </div>

                    {{-- Tabel Seluruh Armada Kapal --}}
                    <div class="border rounded-lg overflow-hidden mb-4">
                      <div class="overflow-auto" style="max-height: calc(100vh - 620px); min-height: 180px;">
                        <table class="min-w-full divide-y divide-gray-200 text-xs text-center border-collapse">
                            <thead class="bg-gray-100 text-[11px] font-semibold uppercase text-gray-600 tracking-wider sticky top-0 z-10">
                                <tr>
                                    <th class="px-3 py-2.5 text-left border-r border-gray-200">Kapal</th>
                                    <th class="px-3 py-2.5 border-r border-gray-200">Status</th>
                                    <th class="px-3 py-2.5 border-r border-gray-200">ME (L/h)</th>
                                    <th class="px-3 py-2.5 border-r border-gray-200">AE (L/h)</th>
                                    <th class="px-3 py-2.5 border-r border-gray-200">BL L/Nm</th>
                                    <th class="px-3 py-2.5 border-r border-gray-200">Speed (Kn)</th>
                                    <th class="px-3 py-2.5 border-r border-gray-200">Reefer 1 / 2</th>
                                    <th class="px-3 py-2.5">BBM</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white" id="fleetTableBody">
                                {{-- Baris armada kapal di-generate via JavaScript --}}
                            </tbody>
                        </table>
                      </div>
                    </div>

                    {{-- Konfirmasi Toleransi Checkbox --}}
                    <div id="toleranceConfirmContainer" class="hidden mb-4 p-3.5 rounded-xl bg-amber-50 border border-amber-300">
                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" id="confirmToleranceCheckbox" onchange="updateConfirmButtonState()"
                                   class="mt-0.5 h-4 w-4 rounded border-amber-400 text-amber-600 focus:ring-amber-500">
                            <span class="text-xs font-semibold text-amber-900 leading-snug">
                                Saya telah memeriksa daftar perubahan dan menyetujui penerapan baseline untuk seluruh kapal, termasuk kapal dengan perubahan yang melebihi batas toleransi 15%.
                            </span>
                        </label>
                    </div>

                    {{-- Footer Buttons --}}
                    <div class="pt-4 border-t flex items-center justify-end gap-2">
                        <button type="button" onclick="closePullMaritimeModal()"
                                class="px-4 py-2 bg-gray-600 text-white text-sm font-medium rounded-md hover:bg-gray-700">
                            Batal
                        </button>
                        <button type="submit" id="pullMaritimeSubmitBtn"
                                class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-white bg-emerald-600 hover:bg-emerald-700 rounded-md disabled:opacity-50 disabled:cursor-not-allowed">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                            </svg>
                            <span id="submitBtnText">Terapkan Baseline untuk Semua Kapal</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endcan
@endsection

<script>
document.addEventListener('DOMContentLoaded', function () {
    let debounceTimer;

    function getParams(page) {
        const params = new URLSearchParams();
        params.set('search',   document.getElementById('searchInput').value);
        params.set('sort_by',  document.getElementById('sortByInput').value);
        params.set('sort_dir', document.getElementById('sortDirInput').value);
        params.set('per_page', document.querySelector('select[name="per_page"]').value);
        if (page) params.set('page', page);
        return params;
    }

    function fetchTable(page) {
        const params = getParams(page);
        const url    = `{{ route('fuel-baseline.index') }}?${params.toString()}`;

        document.getElementById('tableWrapper').style.opacity = '0.4';

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(res => res.text())
            .then(html => {
                const doc      = new DOMParser().parseFromString(html, 'text/html');
                const newTable = doc.getElementById('tableWrapper');

                if (newTable) {
                    document.getElementById('tableWrapper').innerHTML = newTable.innerHTML;
                    document.getElementById('tableWrapper').style.opacity = '1';
                }

                const newInfo = doc.getElementById('dataInfo');
                const oldInfo = document.getElementById('dataInfo');
                if (newInfo && oldInfo) oldInfo.innerHTML = newInfo.innerHTML;

                window.history.replaceState(null, '', url);
                bindPaginationLinks();
            })
            .catch(err => {
                console.error('Fetch error:', err);
                document.getElementById('tableWrapper').style.opacity = '1';
            });
    }

    function bindPaginationLinks() {
        document.querySelectorAll('#paginationWrapper a').forEach(link => {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                const page = new URL(this.href).searchParams.get('page');
                if (page) fetchTable(page);
            });
        });
    }

    document.getElementById('searchInput').addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => fetchTable(), 350);
    });

    document.querySelector('select[name="per_page"]').addEventListener('change', function () {
        fetchTable();
    });

    document.addEventListener('click', function (e) {
        const dropdown = document.getElementById('filterDropdown');
        if (dropdown && !dropdown.closest('.relative').contains(e.target)) {
            closeFilterDropdown();
        }
    });

    bindPaginationLinks();

    window._fetchTable = fetchTable;
});

function toggleFilterDropdown() {
    document.getElementById('filterDropdown').classList.toggle('hidden');
}

function closeFilterDropdown() {
    document.getElementById('filterDropdown').classList.add('hidden');
}

function selectSort(value, label) {
    document.getElementById('sortByInput').value     = value;
    document.getElementById('sortLabel').textContent = label;
    closeFilterDropdown();
    window._fetchTable();
}

function toggleSortDir() {
    const input = document.getElementById('sortDirInput');
    input.value = input.value === 'asc' ? 'desc' : 'asc';

    const span = document.querySelector('[onclick*="toggleSortDir"]');
    span.innerHTML = input.value === 'asc'
        ? `<svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/></svg>`
        : `<svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/></svg>`;

    window._fetchTable();
}

function openMissingVesselsModal() {
    const modal = document.getElementById('missingVesselsModal');
    if (!modal) return;

    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}

function closeMissingVesselsModal() {
    const modal = document.getElementById('missingVesselsModal');
    if (!modal) return;

    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

// Maritime Preview & Pull Modal (Semua Kapal)
let allMaritimeFleetData = null;
let currentFleetFilter = 'all';

function openPullMaritimeModal() {
    const modal = document.getElementById('pullMaritimeModal');
    if (!modal) return;

    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');

    if (!allMaritimeFleetData) {
        fetchMaritimePreview();
    }
}

function closePullMaritimeModal() {
    const modal = document.getElementById('pullMaritimeModal');
    if (!modal) return;

    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}

function fetchMaritimePreview() {
    const startDateInput = document.getElementById('maritimeStartDate');
    const endDateInput = document.getElementById('maritimeEndDate');
    if (!startDateInput || !endDateInput) return;

    const startDate = startDateInput.value;
    const endDate = endDateInput.value;

    const loadingState = document.getElementById('maritimeLoadingState');
    const errorState = document.getElementById('maritimeErrorState');
    const form = document.getElementById('pullMaritimeForm');

    if (errorState) errorState.classList.add('hidden');
    if (form) form.classList.add('hidden');
    if (loadingState) loadingState.classList.remove('hidden');

    const params = new URLSearchParams({
        start_date: startDate,
        end_date: endDate,
    });

    fetch(`{{ route('fuel-baseline.preview-maritime') }}?${params.toString()}`, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
        }
    })
    .then(res => {
        if (!res.ok) throw new Error('Gagal memuat data analisis maritim armada.');
        return res.json();
    })
    .then(data => {
        if (loadingState) loadingState.classList.add('hidden');

        if (!data.success) {
            document.getElementById('maritimeErrorMessage').textContent = data.message || 'Terjadi kesalahan saat memuat data armada.';
            if (errorState) errorState.classList.remove('hidden');
            return;
        }

        allMaritimeFleetData = data;
        renderMaritimeFleetPreview(data);
    })
    .catch(err => {
        if (loadingState) loadingState.classList.add('hidden');
        const errorMsg = document.getElementById('maritimeErrorMessage');
        if (errorMsg) errorMsg.textContent = err.message || 'Terjadi gangguan jaringan saat memuat data armada.';
        if (errorState) errorState.classList.remove('hidden');
    });
}

function renderMaritimeFleetPreview(data) {
    document.getElementById('hiddenStartDate').value = data.start_date;
    document.getElementById('hiddenEndDate').value = data.end_date;

    // Tab counts
    document.getElementById('tabCount_all').textContent = data.total_vessels || 0;
    document.getElementById('tabCount_warning').textContent = data.warning_vessels_count || 0;
    document.getElementById('tabCount_normal').textContent = data.normal_vessels_count || 0;
    document.getElementById('tabCount_new').textContent = data.new_vessels_count || 0;

    // Warning Alert Box
    const alertBox = document.getElementById('maritimeToleranceAlert');
    const warningListUl = document.getElementById('maritimeWarningList');
    const warningCountEl = document.getElementById('warningVesselCountText');
    const confirmContainer = document.getElementById('toleranceConfirmContainer');

    if (data.has_tolerance_warning && data.warning_vessels_count > 0) {
        warningCountEl.textContent = data.warning_vessels_count;
        warningListUl.innerHTML = (data.warnings_summary || []).map(w => `<li>${w}</li>`).join('');
        alertBox.classList.remove('hidden');
        confirmContainer.classList.remove('hidden');
    } else {
        alertBox.classList.add('hidden');
        confirmContainer.classList.add('hidden');
        const checkbox = document.getElementById('confirmToleranceCheckbox');
        if (checkbox) checkbox.checked = false;
    }

    const submitBtnText = document.getElementById('submitBtnText');
    if (submitBtnText) {
        submitBtnText.textContent = `Terapkan Baseline untuk Semua Kapal (${data.total_vessels || 0})`;
    }

    renderFleetRows();
    updateConfirmButtonState();

    document.getElementById('pullMaritimeForm').classList.remove('hidden');
}

function setFleetFilter(filter) {
    currentFleetFilter = filter;
    ['all', 'warning', 'normal', 'new'].forEach(f => {
        const btn = document.getElementById(`tabBtn_${f}`);
        if (!btn) return;
        if (f === filter) {
            btn.className = 'px-3 py-1.5 rounded-lg font-semibold bg-emerald-600 text-white transition';
        } else {
            btn.className = 'px-3 py-1.5 rounded-lg font-medium bg-gray-100 text-gray-700 hover:bg-gray-200 transition';
        }
    });
    renderFleetRows();
}

function filterFleetTable() {
    renderFleetRows();
}

function renderFleetRows() {
    if (!allMaritimeFleetData || !allMaritimeFleetData.vessels) return;

    const tbody = document.getElementById('fleetTableBody');
    if (!tbody) return;

    const searchInput = document.getElementById('fleetSearchInput');
    const query = searchInput ? searchInput.value.trim().toLowerCase() : '';

    let vessels = allMaritimeFleetData.vessels;

    if (currentFleetFilter !== 'all') {
        vessels = vessels.filter(v => v.status === currentFleetFilter);
    }

    if (query) {
        vessels = vessels.filter(v =>
            (v.vessel_id && v.vessel_id.toLowerCase().includes(query)) ||
            (v.vessel_name && v.vessel_name.toLowerCase().includes(query))
        );
    }

    tbody.innerHTML = '';

    if (vessels.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="8" class="px-4 py-8 text-center text-gray-400 text-xs">
                    Tidak ada kapal yang sesuai dengan filter atau kata kunci.
                </td>
            </tr>
        `;
        return;
    }

    vessels.forEach(v => {
        const tr = document.createElement('tr');
        tr.className = v.has_warning ? 'bg-amber-50/50 hover:bg-amber-100/50' : 'hover:bg-slate-50';

        let badgeHtml = '';
        if (v.status === 'warning') {
            badgeHtml = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 text-amber-900 border border-amber-300">⚠️ >15%</span>`;
        } else if (v.status === 'normal') {
            badgeHtml = `<span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-100 text-emerald-800">✓ Normal</span>`;
        } else {
            badgeHtml = `<span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-blue-100 text-blue-800">Baru</span>`;
        }

        const comp = v.comparison || {};
        const rec = v.recommended || {};
        const cur = v.current;

        // ME
        let meHtml = `<strong class="text-blue-700">${rec.mePerHour ?? '—'}</strong>`;
        if (cur && cur.static_bl_me !== null) {
            const mePct = comp.static_bl_me ? comp.static_bl_me.percent : null;
            const meWarn = comp.static_bl_me && comp.static_bl_me.exceeds_tolerance;
            const sign = mePct > 0 ? '+' : '';
            meHtml = `<span class="text-gray-400">${cur.static_bl_me}</span> ➔ <strong class="text-blue-700">${rec.mePerHour ?? '—'}</strong> ${mePct !== null ? `<span class="${meWarn ? 'text-amber-700 font-bold' : 'text-gray-500'}">(${sign}${mePct}%)</span>` : ''}`;
        }

        // AE
        let aeHtml = `<strong class="text-blue-700">${rec.aePerHour ?? '—'}</strong>`;
        if (cur && cur.static_bl_ae !== null) {
            const aePct = comp.static_bl_ae ? comp.static_bl_ae.percent : null;
            const aeWarn = comp.static_bl_ae && comp.static_bl_ae.exceeds_tolerance;
            const sign = aePct > 0 ? '+' : '';
            aeHtml = `<span class="text-gray-400">${cur.static_bl_ae}</span> ➔ <strong class="text-blue-700">${rec.aePerHour ?? '—'}</strong> ${aePct !== null ? `<span class="${aeWarn ? 'text-amber-700 font-bold' : 'text-gray-500'}">(${sign}${aePct}%)</span>` : ''}`;
        }

        // BL
        let blHtml = `<strong>${rec.blNm ?? '—'}</strong>`;
        if (cur && cur.bl_l_nm !== null) {
            blHtml = `<span class="text-gray-400">${cur.bl_l_nm}</span> ➔ <strong>${rec.blNm ?? '—'}</strong>`;
        }

        // Speed
        let speedHtml = `<strong>${rec.speed ?? '—'}</strong>`;
        if (cur && cur.speed !== null) {
            speedHtml = `<span class="text-gray-400">${cur.speed}</span> ➔ <strong>${rec.speed ?? '—'}</strong>`;
        }

        // Reefer
        const r1New = rec.blAe1Reefer !== null && rec.blAe1Reefer !== undefined ? rec.blAe1Reefer : '—';
        const r2New = rec.aeParallel2 !== null && rec.aeParallel2 !== undefined ? rec.aeParallel2 : '—';
        let reeferHtml = '';

        if (cur && (cur.bl_ae_1_reffer !== null || cur.ae_parallel_2 !== null)) {
            const r1Cur = cur.bl_ae_1_reffer !== null ? cur.bl_ae_1_reffer : '—';
            const r2Cur = cur.ae_parallel_2 !== null ? cur.ae_parallel_2 : '—';
            const r1Warn = comp.bl_ae_1_reffer && comp.bl_ae_1_reffer.exceeds_tolerance;
            const r2Warn = comp.ae_parallel_2 && comp.ae_parallel_2.exceeds_tolerance;
            const r1Pct = comp.bl_ae_1_reffer ? comp.bl_ae_1_reffer.percent : null;
            const r2Pct = comp.ae_parallel_2 ? comp.ae_parallel_2.percent : null;

            reeferHtml = `
                <div class="text-[11px] leading-tight text-left">
                    <span class="text-gray-400">1 AE:</span> ${r1Cur} ➔ <strong class="text-blue-700">${r1New}</strong>
                    ${r1Pct !== null ? `<span class="${r1Warn ? 'text-amber-700 font-bold' : 'text-gray-500'}">(${r1Pct > 0 ? '+' : ''}${r1Pct}%)</span>` : ''}
                </div>
                <div class="text-[11px] leading-tight text-left mt-0.5">
                    <span class="text-gray-400">2 AE:</span> ${r2Cur} ➔ <strong class="text-blue-700">${r2New}</strong>
                    ${r2Pct !== null ? `<span class="${r2Warn ? 'text-amber-700 font-bold' : 'text-gray-500'}">(${r2Pct > 0 ? '+' : ''}${r2Pct}%)</span>` : ''}
                </div>
            `;
        } else {
            reeferHtml = `<div class="text-[11px] leading-tight text-left"><span class="text-gray-400">1 AE:</span> <strong class="text-blue-700">${r1New}</strong></div><div class="text-[11px] leading-tight text-left mt-0.5"><span class="text-gray-400">2 AE:</span> <strong class="text-blue-700">${r2New}</strong></div>`;
        }

        // Fuel Type
        const fuelHtml = `${rec.meFuelType ?? 'MFO'} / ${rec.aeFuelType ?? 'HSD'}`;

        tr.innerHTML = `
            <td class="px-3 py-2 text-left border-r border-gray-100 whitespace-nowrap">
                <span class="font-bold text-gray-900">${v.vessel_id}</span>
                <span class="text-gray-500 text-[11px] block truncate max-w-[140px]">${v.vessel_name}</span>
            </td>
            <td class="px-3 py-2 border-r border-gray-100 whitespace-nowrap">${badgeHtml}</td>
            <td class="px-3 py-2 border-r border-gray-100 whitespace-nowrap tabular-nums">${meHtml}</td>
            <td class="px-3 py-2 border-r border-gray-100 whitespace-nowrap tabular-nums">${aeHtml}</td>
            <td class="px-3 py-2 border-r border-gray-100 whitespace-nowrap tabular-nums">${blHtml}</td>
            <td class="px-3 py-2 border-r border-gray-100 whitespace-nowrap tabular-nums">${speedHtml}</td>
            <td class="px-3 py-2 border-r border-gray-100 whitespace-nowrap tabular-nums">${reeferHtml}</td>
            <td class="px-3 py-2 whitespace-nowrap text-gray-600">${fuelHtml}</td>
        `;

        tbody.appendChild(tr);
    });
}

function updateConfirmButtonState() {
    const submitBtn = document.getElementById('pullMaritimeSubmitBtn');
    if (!submitBtn) return;

    const confirmContainer = document.getElementById('toleranceConfirmContainer');
    const hasToleranceWarning = confirmContainer && !confirmContainer.classList.contains('hidden');

    if (hasToleranceWarning) {
        const checkbox = document.getElementById('confirmToleranceCheckbox');
        const isConfirmed = checkbox && checkbox.checked;
        submitBtn.disabled = !isConfirmed;
        if (isConfirmed) {
            submitBtn.classList.remove('bg-emerald-600', 'hover:bg-emerald-700');
            submitBtn.classList.add('bg-amber-600', 'hover:bg-amber-700');
        } else {
            submitBtn.classList.remove('bg-amber-600', 'hover:bg-amber-700');
            submitBtn.classList.add('bg-emerald-600', 'hover:bg-emerald-700');
        }
    } else {
        submitBtn.disabled = false;
        submitBtn.classList.remove('bg-amber-600', 'hover:bg-amber-700');
        submitBtn.classList.add('bg-emerald-600', 'hover:bg-emerald-700');
    }
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeMissingVesselsModal();
        closePullMaritimeModal();
    }
});
</script>
