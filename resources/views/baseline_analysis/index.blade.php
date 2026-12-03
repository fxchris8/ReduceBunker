@extends('layouts.app')

@section('title', 'Baseline Analysis')

@section('loader')
    <div id="loader" class="fixed inset-0 z-50 flex hidden flex-col items-center justify-center bg-white/90">
        <div class="h-16 w-16 animate-spin rounded-full border-4 border-gray-300 border-t-brand-600"></div>
        <p class="mt-4 font-semibold text-brand-600">Loading...</p>
    </div>
@endsection

@section('content')
<x-page-card
    id="baseline-analysis-page"
    :data-index-url="route('baseline-analysis.index')"
    title="Baseline Analysis"
    subtitle="Perhitungan SFOC (L/kW/hr) dan estimasi laju konsumsi berdasarkan daya mesin & density">
    <x-flash-alerts :error="$error ?? null" class="mb-4" />

    <form action="{{ route('baseline-analysis.index') }}" method="GET" id="filterForm" class="mb-6 space-y-4">
        <div>
            <label for="density" class="mb-1.5 block text-xs font-medium text-gray-700">Masukkan Density (g/L):</label>
            <input type="number" step="any" name="density" id="density"
                   value="{{ $density }}"
                   class="block w-full max-w-sm rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-700 shadow-sm transition focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
        </div>

        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-2 text-sm">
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
                           value="{{ $search ?? '' }}"
                           placeholder="Search vessel code / name..."
                           class="w-64 rounded-lg border border-gray-300 py-1.5 pl-9 pr-8 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                    @if(!empty($search))
                        <a href="{{ route('baseline-analysis.index', ['density' => $density, 'per_page' => $perPage ?? 10]) }}"
                           aria-label="Hapus pencarian"
                           class="absolute inset-y-0 right-2 flex items-center text-gray-400 transition hover:text-gray-600">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                            </svg>
                        </a>
                    @endif
                </div>
            </div>

            <div class="flex items-center gap-3 text-sm text-gray-500">
                <div class="flex items-center gap-2">
                    <span>Show</span>
                    <select name="per_page"
                            aria-label="Jumlah baris per halaman"
                            class="rounded border border-gray-300 px-2 py-1 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                        @foreach(['10', '25', '50', 'all'] as $option)
                            <option value="{{ $option }}" @selected((string) ($perPage ?? '10') === $option)>
                                {{ $option === 'all' ? 'All' : $option }}
                            </option>
                        @endforeach
                    </select>
                    <span>entries</span>
                </div>
                <div class="h-4 w-px bg-gray-300"></div>
                <span id="dataInfo">
                    @if(($isPaginated ?? false) && isset($vessels) && $vessels->count())
                        Showing {{ $vessels->firstItem() }}–{{ $vessels->lastItem() }} of {{ $vessels->total() }} entries
                    @elseif(isset($vessels))
                        Showing {{ $vessels->count() }} entries
                    @endif
                </span>
            </div>
        </div>
    </form>

    <div id="tableWrapper">
        <div class="overflow-x-auto rounded-lg border border-gray-200">
            <table class="min-w-full bg-white text-sm tabular-nums">
                <thead class="bg-gray-50 text-xs font-semibold uppercase tracking-wide text-gray-600">
                    <tr>
                        <th class="border-b px-4 py-2.5 text-left">Vessel Code</th>
                        <th class="border-b px-4 py-2.5 text-left">Vessel Name</th>
                        <th class="border-b px-4 py-2.5 text-left">Power ME</th>
                        <th class="border-b px-4 py-2.5 text-left">SFOC (L/kW/hr)</th>
                        <th class="border-b px-4 py-2.5 text-left">L/hr</th>
                        <th class="border-b px-4 py-2.5 text-left">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($tableData as $row)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5 font-semibold text-gray-800">{{ $row['vessel_id'] }}</td>
                            <td class="px-4 py-2.5 text-gray-700">{{ $row['vessel_name'] }}</td>
                            <td class="px-4 py-2.5 text-gray-700">{{ $row['power_me'] }}</td>
                            <td class="px-4 py-2.5 text-gray-700">{{ $row['sfoc'] }}</td>
                            <td class="px-4 py-2.5 font-semibold text-gray-900">{{ $row['l_hr'] }}</td>
                            <td class="px-4 py-2.5">
                                <a href="{{ route('baseline-analysis.detail', ['vessel' => $row['vessel_id'], 'density' => $density, 'power_kw' => $row['power_kw_num'], 'steam_time' => 1]) }}"
                                   class="font-medium text-brand-600 hover:text-brand-800 hover:underline">
                                    View Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-gray-500">No vessels data available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(($isPaginated ?? false) && isset($vessels) && $vessels->hasPages())
            <div id="paginationWrapper" class="mt-4">
                {{ $vessels->links() }}
            </div>
        @endif
    </div>
</x-page-card>
@endsection

@push('scripts')
    <script defer src="{{ asset('js/baseline-analysis.js') }}?v={{ @filemtime(public_path('js/baseline-analysis.js')) }}"></script>
@endpush
