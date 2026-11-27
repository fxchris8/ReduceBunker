@extends('layouts.app')

@section('title', 'Vessel Sister Management')

@section('content')
@php
    $isAdmin = auth()->check() && auth()->user()->can('admin-access');
    $formatVesselLabel = function (string $name): string {
        $trimmed = trim($name);
        if (preg_match('/^(KM\.?|TB\b|TK\b|BC\b|MT\b)/i', $trimmed)) {
            return strtoupper($trimmed);
        }
        return 'KM. ' . strtoupper($trimmed);
    };
@endphp

<div class="container mx-auto py-6 px-4">
    {{-- Toast Notification for Drag & Drop / AJAX --}}
    <div id="sisterToast" class="fixed top-5 right-5 z-50 hidden max-w-sm rounded-lg shadow-lg border px-4 py-3 text-sm font-medium transition-all duration-200 flex items-center gap-2.5">
        <i id="sisterToastIcon" class="fas fa-check-circle text-base"></i>
        <span id="sisterToastText"></span>
    </div>

    <div class="bg-white rounded-lg shadow-md">
        {{-- Card Header --}}
        <div class="bg-gray-50 px-4 py-4 border-b flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold">Vessel Sister Management</h1>
                <p class="text-xs text-gray-500 mt-0.5">Pengelompokan Tipe Kapal (Sistership) &amp; Non Sister Ship</p>
            </div>
            @can('admin-access')
            <div class="flex items-center gap-2">
                <button type="button"
                        onclick="openAddTypeModal()"
                        class="bg-gray-600 hover:bg-gray-700 text-white px-3.5 py-2 rounded-md text-sm font-semibold flex items-center gap-1.5 transition">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    <span>Add Tipe</span>
                </button>
                <button type="button"
                        onclick="openAddVesselModal()"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-3.5 py-2 rounded-md text-sm font-semibold flex items-center gap-1.5 transition">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    <span>Add Kapal</span>
                </button>
            </div>
            @endcan
        </div>

        <div class="p-6">
            {{-- Flash Messages & Errors --}}
            @if(session('success'))
                <div class="bg-green-100 text-green-700 px-4 py-3 rounded mb-4 text-sm font-medium">
                    {{ session('success') }}
                </div>
            @endif

            @if($errors->any())
                <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-4 rounded shadow-sm text-sm">
                    <p class="font-bold">Error!</p>
                    <ul class="list-disc list-inside mt-1 text-xs">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Summary Stats Bar --}}
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-3.5">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Total Tipe Sister</span>
                    <div class="mt-1 flex items-baseline gap-1.5">
                        <span id="statTotalTypes" class="text-2xl font-bold text-gray-800">{{ $stats['total_sister_types'] }}</span>
                        <span class="text-xs text-gray-500">Tipe</span>
                    </div>
                </div>
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-3.5">
                    <span class="text-xs font-semibold text-blue-600 uppercase tracking-wide">Kapal Sistership</span>
                    <div class="mt-1 flex items-baseline gap-1.5">
                        <span id="statTotalSisterVessels" class="text-2xl font-bold text-blue-600">{{ $stats['total_sister_vessels'] }}</span>
                        <span class="text-xs text-gray-500">Kapal</span>
                    </div>
                </div>
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-3.5">
                    <span class="text-xs font-semibold text-amber-600 uppercase tracking-wide">Non Sister Ship</span>
                    <div class="mt-1 flex items-baseline gap-1.5">
                        <span id="statTotalNonSisterVessels" class="text-2xl font-bold text-amber-600">{{ $stats['total_non_sister_vessels'] }}</span>
                        <span class="text-xs text-gray-500">Kapal</span>
                    </div>
                </div>
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-3.5">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Tidak Bertipe</span>
                    <div class="mt-1 flex items-baseline gap-1.5">
                        <span id="statTotalUnassignedVessels" class="text-2xl font-bold text-gray-600">{{ $stats['total_unassigned_vessels'] }}</span>
                        <span class="text-xs text-gray-500">Kapal</span>
                    </div>
                </div>
            </div>

            {{-- Search & Filter Bar --}}
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-6">
                <div class="flex items-center gap-2 text-sm flex-wrap">
                    <div class="relative">
                        <span class="absolute inset-y-0 left-3 flex items-center text-gray-400 pointer-events-none">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            </svg>
                        </span>
                        <input type="text"
                               id="sisterSearchInput"
                               placeholder="Search vessel code / name / tipe..."
                               class="w-72 pl-9 pr-8 py-1.5 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-blue-400">
                        <button type="button"
                                id="clearSearchBtn"
                                onclick="clearSisterSearch()"
                                class="hidden absolute inset-y-0 right-2 flex items-center text-gray-400 hover:text-gray-600">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                            </svg>
                        </button>
                    </div>
                    <div class="w-px h-5 bg-gray-300"></div>
                    <div class="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-0.5 text-xs font-medium">
                        <button type="button" data-filter-tab="all" onclick="setSisterCategoryFilter('all')"
                                class="sister-filter-btn px-3 py-1 rounded bg-white text-gray-800 shadow-sm transition">
                            Semua
                        </button>
                        <button type="button" data-filter-tab="sister" onclick="setSisterCategoryFilter('sister')"
                                class="sister-filter-btn px-3 py-1 rounded text-gray-600 hover:text-gray-900 transition">
                            Tipe Sister
                        </button>
                        <button type="button" data-filter-tab="non-sister" onclick="setSisterCategoryFilter('non-sister')"
                                class="sister-filter-btn px-3 py-1 rounded text-gray-600 hover:text-gray-900 transition">
                            Non Sister Ship
                        </button>
                    </div>
                </div>

                @can('admin-access')
                <div class="text-xs text-gray-500 flex items-center gap-1.5 bg-gray-50 px-3 py-1.5 rounded border border-gray-200">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-blue-500 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                    <span>Drag &amp; drop kapal antar card untuk memindahkan tipe secara langsung.</span>
                </div>
                @endcan
            </div>

            {{-- Cards Grid --}}
            <div id="sisterCardsGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
                @foreach($sisterTypes as $sisterType)
                    @php
                        $isNonSister = $sisterType->is_non_sister;
                    @endphp
                    <div class="sister-card flex flex-col rounded-lg bg-white shadow-sm border transition-all duration-150 overflow-hidden {{ $isNonSister ? 'border-amber-300 ring-1 ring-amber-100' : 'border-gray-200 hover:border-blue-300' }}"
                         data-sister-card
                         data-type-id="{{ $sisterType->id }}"
                         data-type-name="{{ strtolower($sisterType->name) }}"
                         data-type-label="{{ $sisterType->name }}"
                         data-is-non-sister="{{ $isNonSister ? '1' : '0' }}">

                        {{-- Card Header --}}
                        <div class="px-3.5 py-2.5 border-b flex items-center justify-between gap-2 {{ $isNonSister ? 'bg-amber-50 border-amber-200' : 'bg-gray-100 border-gray-200 text-gray-700' }}">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <h2 class="font-bold text-sm truncate {{ $isNonSister ? 'text-amber-900' : 'text-gray-800' }}">
                                        {{ $sisterType->name }}
                                    </h2>
                                    <span class="vessel-count-badge px-2 py-0.5 rounded text-xs font-semibold {{ $isNonSister ? 'bg-amber-100 text-amber-800' : 'bg-blue-100 text-blue-700' }}"
                                          data-count-for="{{ $sisterType->id }}">
                                        {{ $sisterType->vessels->count() }}
                                    </span>
                                </div>
                                @if($sisterType->description)
                                    <p class="text-[11px] text-gray-500 truncate mt-0.5" title="{{ $sisterType->description }}">
                                        {{ $sisterType->description }}
                                    </p>
                                @endif
                            </div>

                            @can('admin-access')
                            <div class="flex items-center gap-1 shrink-0">
                                <button type="button"
                                        onclick="openAddVesselModal({{ $sisterType->id }})"
                                        class="text-blue-600 hover:text-blue-700 p-1 rounded hover:bg-blue-50 transition"
                                        title="Tambah kapal ke {{ $sisterType->name }}">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line>
                                    </svg>
                                </button>
                                <button type="button"
                                        onclick="openEditTypeModal({{ $sisterType->id }}, @js($sisterType->name), @js($sisterType->description ?? ''))"
                                        class="text-yellow-500 hover:text-yellow-600 p-1 rounded hover:bg-yellow-50 transition"
                                        title="Edit {{ $sisterType->name }}">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                    </svg>
                                </button>
                                @if(!$isNonSister)
                                <form action="{{ route('vessel-sisters.types.destroy', $sisterType) }}"
                                      method="POST"
                                      onsubmit="return confirm('Hapus {{ $sisterType->name }}? Kapal di dalamnya akan dilepas dari tipe ini.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="text-red-500 hover:text-red-600 p-1 rounded hover:bg-red-50 transition"
                                            title="Hapus {{ $sisterType->name }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <polyline points="3 6 5 6 21 6"></polyline>
                                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
                                            <path d="M10 11v6M14 11v6"></path>
                                            <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path>
                                        </svg>
                                    </button>
                                </form>
                                @endif
                            </div>
                            @endcan
                        </div>

                        {{-- Card Body / Dropzone --}}
                        <div class="vessel-dropzone flex-1 p-3 space-y-2 min-h-[140px] transition-colors"
                             data-dropzone-type-id="{{ $sisterType->id }}">
                            @foreach($sisterType->vessels as $vessel)
                                <div class="vessel-chip group flex items-center justify-between gap-2 px-2.5 py-2 rounded border border-gray-200 bg-white hover:bg-blue-50 transition select-none {{ $isAdmin ? 'cursor-grab active:cursor-grabbing' : '' }}"
                                     data-vessel-item
                                     data-vessel-id="{{ $vessel->vessel_id }}"
                                     data-vessel-name="{{ strtolower($vessel->vessel_name) }}"
                                     data-vessel-raw-name="{{ $vessel->vessel_name }}"
                                     data-current-type-id="{{ $sisterType->id }}"
                                     @if($isAdmin) draggable="true" @endif>
                                    <div class="flex items-center gap-2 min-w-0">
                                        @if($isAdmin)
                                            <i class="fas fa-grip-vertical text-gray-300 group-hover:text-gray-500 text-xs shrink-0"></i>
                                        @endif
                                        <span class="px-1.5 py-0.5 text-xs font-semibold rounded bg-gray-100 text-gray-700 border border-gray-200 font-mono shrink-0">
                                            {{ $vessel->vessel_id }}
                                        </span>
                                        <span class="vessel-display-name text-xs font-medium text-gray-800 truncate" title="{{ $formatVesselLabel($vessel->vessel_name) }}">
                                            {{ $formatVesselLabel($vessel->vessel_name) }}
                                        </span>
                                    </div>

                                    @if($isAdmin)
                                        <button type="button"
                                                onclick="unassignVesselFromCard('{{ $vessel->vessel_id }}', this)"
                                                class="opacity-0 group-hover:opacity-100 text-gray-400 hover:text-red-600 p-0.5 rounded transition shrink-0"
                                                title="Lepas kapal dari {{ $sisterType->name }}">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line>
                                            </svg>
                                        </button>
                                    @endif
                                </div>
                            @endforeach

                            <div class="empty-drop-placeholder {{ $sisterType->vessels->count() > 0 ? 'hidden' : 'flex' }} flex-col items-center justify-center h-28 border-2 border-dashed border-gray-200 rounded text-gray-400 text-xs text-center px-3">
                                <i class="fas fa-anchor mb-1.5 text-sm text-gray-300"></i>
                                <span>Belum ada kapal</span>
                                @if($isAdmin)
                                    <span class="text-[11px] text-gray-400">Tarik kapal ke sini atau klik +</span>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Empty Search Result State --}}
            <div id="noSearchResultsState" class="hidden bg-gray-50 rounded-lg border border-gray-200 p-8 text-center my-6">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8 text-gray-400 mx-auto mb-2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
                <p class="text-gray-600 font-semibold text-sm">Tidak ada tipe atau kapal yang cocok dengan pencarian.</p>
                <button type="button" onclick="clearSisterSearch()" class="mt-2 text-xs text-blue-600 hover:underline font-medium">
                    Reset Pencarian
                </button>
            </div>
        </div>
    </div>
</div>

@can('admin-access')
{{-- Modal: Tambah Tipe Sister --}}
<div id="addTypeModal" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-gray-900/50" onclick="closeAddTypeModal()"></div>
    <div class="relative flex min-h-full items-center justify-center p-4" onclick="closeAddTypeModal()">
        <div class="w-full max-w-md rounded-lg bg-white shadow-xl" onclick="event.stopPropagation()">
            <div class="flex items-center justify-between px-5 py-4 border-b bg-gray-50">
                <h3 class="text-lg font-semibold text-gray-900">Add Tipe Kapal</h3>
                <button type="button" onclick="closeAddTypeModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded" aria-label="Tutup modal">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>
            <form action="{{ route('vessel-sisters.types.store') }}" method="POST">
                @csrf
                <div class="p-5 space-y-4">
                    <div>
                        <label for="addTypeName" class="block text-xs font-semibold uppercase tracking-wide text-gray-700 mb-1">
                            Nama Tipe <span class="text-red-500">*</span>
                        </label>
                        <input type="text"
                               name="name"
                               id="addTypeName"
                               required
                               maxlength="100"
                               placeholder="Contoh: Tipe 16"
                               value="Tipe {{ $stats['total_sister_types'] + 1 }}"
                               class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-400">
                    </div>
                    <div>
                        <label for="addTypeDescription" class="block text-xs font-semibold uppercase tracking-wide text-gray-700 mb-1">
                            Keterangan / Deskripsi (Opsional)
                        </label>
                        <input type="text"
                               name="description"
                               id="addTypeDescription"
                               maxlength="255"
                               placeholder="Catatan spesifikasi atau karakteristik tipe..."
                               class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-400">
                    </div>
                </div>
                <div class="px-5 py-4 border-t flex justify-end gap-2">
                    <button type="button" onclick="closeAddTypeModal()" class="px-4 py-2 bg-gray-200 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-300">
                        Batal
                    </button>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-semibold rounded-md hover:bg-blue-700">
                        Simpan Tipe
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal: Edit Tipe Sister --}}
<div id="editTypeModal" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-gray-900/50" onclick="closeEditTypeModal()"></div>
    <div class="relative flex min-h-full items-center justify-center p-4" onclick="closeEditTypeModal()">
        <div class="w-full max-w-md rounded-lg bg-white shadow-xl" onclick="event.stopPropagation()">
            <div class="flex items-center justify-between px-5 py-4 border-b bg-gray-50">
                <h3 class="text-lg font-semibold text-gray-900">Edit Tipe Kapal</h3>
                <button type="button" onclick="closeEditTypeModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded" aria-label="Tutup modal">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>
            <form id="editTypeForm" method="POST">
                @csrf
                @method('PUT')
                <div class="p-5 space-y-4">
                    <div>
                        <label for="editTypeName" class="block text-xs font-semibold uppercase tracking-wide text-gray-700 mb-1">
                            Nama Tipe <span class="text-red-500">*</span>
                        </label>
                        <input type="text"
                               name="name"
                               id="editTypeName"
                               required
                               maxlength="100"
                               class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-400">
                    </div>
                    <div>
                        <label for="editTypeDescription" class="block text-xs font-semibold uppercase tracking-wide text-gray-700 mb-1">
                            Keterangan / Deskripsi (Opsional)
                        </label>
                        <input type="text"
                               name="description"
                               id="editTypeDescription"
                               maxlength="255"
                               class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-400">
                    </div>
                </div>
                <div class="px-5 py-4 border-t flex justify-end gap-2">
                    <button type="button" onclick="closeEditTypeModal()" class="px-4 py-2 bg-gray-200 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-300">
                        Batal
                    </button>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-semibold rounded-md hover:bg-blue-700">
                        Perbarui Tipe
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal: Tambah Kapal ke Tipe --}}
<div id="addVesselModal" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-gray-900/50" onclick="closeAddVesselModal()"></div>
    <div class="relative flex min-h-full items-center justify-center p-4" onclick="closeAddVesselModal()">
        <div class="w-full max-w-lg rounded-lg bg-white shadow-xl" onclick="event.stopPropagation()">
            <div class="flex items-center justify-between px-5 py-4 border-b bg-gray-50">
                <h3 class="text-lg font-semibold text-gray-900">Add Kapal ke Tipe Sister</h3>
                <button type="button" onclick="closeAddVesselModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded" aria-label="Tutup modal">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>

            <form action="{{ route('vessel-sisters.vessels.store') }}" method="POST">
                @csrf
                <input type="hidden" name="mode" id="vesselAddModeInput" value="existing">

                <div class="p-5 space-y-4">
                    <div>
                        <label for="modalSisterTypeSelect" class="block text-xs font-semibold uppercase tracking-wide text-gray-700 mb-1">
                            Pilih Tipe Tujuan <span class="text-red-500">*</span>
                        </label>
                        <select name="sister_type_id"
                                id="modalSisterTypeSelect"
                                required
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-400">
                            @foreach($sisterTypes as $sisterType)
                                <option value="{{ $sisterType->id }}">
                                    {{ $sisterType->name }} ({{ $sisterType->vessels->count() }} kapal)
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Mode Switch Tabs --}}
                    <div class="grid grid-cols-2 gap-2 p-1 bg-gray-100 rounded-lg text-xs font-semibold">
                        <button type="button"
                                id="tabModeExisting"
                                onclick="switchVesselModalMode('existing')"
                                class="py-1.5 px-3 rounded bg-white text-blue-600 shadow-sm transition">
                            <i class="fas fa-database mr-1"></i> Pilih dari Master Kapal
                        </button>
                        <button type="button"
                                id="tabModeNew"
                                onclick="switchVesselModalMode('new')"
                                class="py-1.5 px-3 rounded text-gray-600 hover:text-gray-900 transition">
                            <i class="fas fa-plus-circle mr-1"></i> Buat Kapal Baru
                        </button>
                    </div>

                    {{-- Panel: Existing Master Vessel --}}
                    <div id="panelExistingVessel" class="space-y-2">
                        <label for="existingVesselSelect" class="block text-xs font-semibold uppercase tracking-wide text-gray-700">
                            Kapal Master (`vessels`) <span class="text-red-500">*</span>
                        </label>
                        <input type="text"
                               id="existingVesselFilterInput"
                               oninput="filterExistingVesselOptions(this.value)"
                               placeholder="Ketik untuk memfilter daftar kapal master..."
                               class="w-full border border-gray-200 rounded px-3 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-blue-400">
                        <select name="vessel_id"
                                id="existingVesselSelect"
                                size="6"
                                class="w-full border border-gray-300 rounded px-2 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-400">
                            @if($unassignedVessels->count() > 0)
                                <optgroup label="Belum Masuk Tipe ({{ $unassignedVessels->count() }} kapal)">
                                    @foreach($unassignedVessels as $vessel)
                                        <option value="{{ $vessel->vessel_id }}">
                                            [{{ $vessel->vessel_id }}] {{ $formatVesselLabel($vessel->vessel_name) }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endif
                            <optgroup label="Sudah Memiliki Tipe (Pindahkan)">
                                @foreach($allVessels->whereNotNull('sister_type_id') as $vessel)
                                    <option value="{{ $vessel->vessel_id }}">
                                        [{{ $vessel->vessel_id }}] {{ $formatVesselLabel($vessel->vessel_name) }} — ({{ $vessel->sisterType?->name }})
                                    </option>
                                @endforeach
                            </optgroup>
                        </select>
                        <p class="text-[11px] text-gray-500">
                            Pilih kapal dari master database. Jika kapal belum terdaftar di master, gunakan tab <strong>Buat Kapal Baru</strong>.
                        </p>
                    </div>

                    {{-- Panel: New Master Vessel --}}
                    <div id="panelNewVessel" class="hidden space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label for="newVesselIdInput" class="block text-xs font-semibold uppercase tracking-wide text-gray-700 mb-1">
                                    Kode Kapal (3 Huruf) <span class="text-red-500">*</span>
                                </label>
                                <input type="text"
                                       name="new_vessel_id"
                                       id="newVesselIdInput"
                                       maxlength="3"
                                       placeholder="MIS: AKB"
                                       class="w-full border border-gray-300 rounded px-3 py-2 text-sm uppercase font-mono focus:outline-none focus:ring-1 focus:ring-blue-400">
                            </div>
                            <div class="sm:col-span-2">
                                <label for="newVesselNameInput" class="block text-xs font-semibold uppercase tracking-wide text-gray-700 mb-1">
                                    Nama Kapal <span class="text-red-500">*</span>
                                </label>
                                <input type="text"
                                       name="new_vessel_name"
                                       id="newVesselNameInput"
                                       maxlength="255"
                                       placeholder="Contoh: KM. ARMADA BARU"
                                       class="w-full border border-gray-300 rounded px-3 py-2 text-sm uppercase focus:outline-none focus:ring-1 focus:ring-blue-400">
                            </div>
                        </div>
                        <div>
                            <label for="newVesselPowerInput" class="block text-xs font-semibold uppercase tracking-wide text-gray-700 mb-1">
                                Main Power (Opsional)
                            </label>
                            <input type="number"
                                   name="vc_main_power"
                                   id="newVesselPowerInput"
                                   min="0"
                                   placeholder="Contoh: 1765"
                                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-400">
                        </div>
                    </div>
                </div>

                <div class="px-5 py-4 border-t flex justify-end gap-2">
                    <button type="button" onclick="closeAddVesselModal()" class="px-4 py-2 bg-gray-200 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-300">
                        Batal
                    </button>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-semibold rounded-md hover:bg-blue-700">
                        Tambahkan Kapal
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endcan

<script>
    const IS_ADMIN = @json($isAdmin);
    const MOVE_URL_TEMPLATE = @json(route('vessel-sisters.vessels.move', ['vessel' => '__VESSEL_ID__']));
    const UNASSIGN_URL_TEMPLATE = @json(route('vessel-sisters.vessels.unassign', ['vessel' => '__VESSEL_ID__']));
    const UPDATE_TYPE_URL_TEMPLATE = @json(route('vessel-sisters.types.update', ['sisterType' => '__TYPE_ID__']));
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let currentCategoryFilter = 'all';
    let draggedVesselEl = null;
    let sourceDropzoneEl = null;
    let toastTimer = null;

    function showSisterToast(message, isError = false) {
        const toast = document.getElementById('sisterToast');
        const icon = document.getElementById('sisterToastIcon');
        const text = document.getElementById('sisterToastText');
        if (!toast || !text) return;

        clearTimeout(toastTimer);
        text.textContent = message;

        toast.className = 'fixed top-5 right-5 z-50 max-w-sm rounded-lg shadow-lg border px-4 py-3 text-sm font-medium transition-all duration-200 flex items-center gap-2.5 ' +
            (isError
                ? 'bg-red-50 border-red-200 text-red-800'
                : 'bg-gray-900 border-gray-800 text-white');

        icon.className = isError
            ? 'fas fa-exclamation-circle text-red-600 text-base'
            : 'fas fa-check-circle text-emerald-400 text-base';

        toastTimer = setTimeout(() => {
            toast.classList.add('hidden');
        }, 2800);
    }

    function refreshCardCountsAndStats() {
        let totalSisterVessels = 0;
        let totalNonSisterVessels = 0;

        document.querySelectorAll('[data-sister-card]').forEach(card => {
            const typeId = card.getAttribute('data-type-id');
            const isNonSister = card.getAttribute('data-is-non-sister') === '1';
            const vessels = card.querySelectorAll('[data-vessel-item]');
            const count = vessels.length;

            const badge = card.querySelector(`[data-count-for="${typeId}"]`);
            if (badge) {
                badge.textContent = count;
            }

            const placeholder = card.querySelector('.empty-drop-placeholder');
            if (placeholder) {
                placeholder.classList.toggle('hidden', count > 0);
                placeholder.classList.toggle('flex', count === 0);
            }

            if (isNonSister) {
                totalNonSisterVessels += count;
            } else {
                totalSisterVessels += count;
            }
        });

        const sisterStat = document.getElementById('statTotalSisterVessels');
        const nonSisterStat = document.getElementById('statTotalNonSisterVessels');
        if (sisterStat) sisterStat.textContent = totalSisterVessels;
        if (nonSisterStat) nonSisterStat.textContent = totalNonSisterVessels;
    }

    function sortDropzoneVessels(dropzone) {
        const items = Array.from(dropzone.querySelectorAll('[data-vessel-item]'));
        items.sort((a, b) => {
            const nameA = a.getAttribute('data-vessel-name') || '';
            const nameB = b.getAttribute('data-vessel-name') || '';
            return nameA.localeCompare(nameB);
        });
        const placeholder = dropzone.querySelector('.empty-drop-placeholder');
        items.forEach(item => dropzone.insertBefore(item, placeholder));
    }

    function applySearchAndCategoryFilter() {
        const searchInput = document.getElementById('sisterSearchInput');
        const query = (searchInput?.value || '').trim().toLowerCase();
        const clearBtn = document.getElementById('clearSearchBtn');
        if (clearBtn) {
            clearBtn.classList.toggle('hidden', query.length === 0);
        }

        let visibleCards = 0;

        document.querySelectorAll('[data-sister-card]').forEach(card => {
            const isNonSister = card.getAttribute('data-is-non-sister') === '1';
            const typeName = card.getAttribute('data-type-name') || '';
            const typeMatches = query !== '' && typeName.includes(query);

            // Category filter check
            if (currentCategoryFilter === 'sister' && isNonSister) {
                card.classList.add('hidden');
                return;
            }
            if (currentCategoryFilter === 'non-sister' && !isNonSister) {
                card.classList.add('hidden');
                return;
            }

            const vesselItems = card.querySelectorAll('[data-vessel-item]');
            let matchingVesselsCount = 0;

            vesselItems.forEach(item => {
                const code = (item.getAttribute('data-vessel-id') || '').toLowerCase();
                const name = (item.getAttribute('data-vessel-name') || '').toLowerCase();
                const vesselMatch = query === '' || typeMatches || code.includes(query) || name.includes(query);

                if (vesselMatch) {
                    matchingVesselsCount++;
                    item.classList.remove('hidden');
                    if (query !== '' && !typeMatches && (code.includes(query) || name.includes(query))) {
                        item.classList.add('ring-2', 'ring-blue-400', 'bg-blue-50/40');
                    } else {
                        item.classList.remove('ring-2', 'ring-blue-400', 'bg-blue-50/40');
                    }
                } else {
                    item.classList.add('hidden');
                    item.classList.remove('ring-2', 'ring-blue-400', 'bg-blue-50/40');
                }
            });

            const shouldShowCard = query === '' || typeMatches || matchingVesselsCount > 0;
            card.classList.toggle('hidden', !shouldShowCard);
            if (shouldShowCard) visibleCards++;
        });

        const emptyState = document.getElementById('noSearchResultsState');
        if (emptyState) {
            emptyState.classList.toggle('hidden', visibleCards > 0);
        }
    }

    function setSisterCategoryFilter(category) {
        currentCategoryFilter = category;
        document.querySelectorAll('.sister-filter-btn').forEach(btn => {
            const active = btn.getAttribute('data-filter-tab') === category;
            btn.className = active
                ? 'sister-filter-btn px-3 py-1 rounded bg-white text-gray-800 shadow-sm transition'
                : 'sister-filter-btn px-3 py-1 rounded text-gray-600 hover:text-gray-900 transition';
        });
        applySearchAndCategoryFilter();
    }

    function clearSisterSearch() {
        const input = document.getElementById('sisterSearchInput');
        if (input) input.value = '';
        applySearchAndCategoryFilter();
    }

    // Drag and Drop Initialization
    function initDragAndDrop() {
        if (!IS_ADMIN) return;

        document.querySelectorAll('[data-vessel-item]').forEach(bindDraggableVessel);

        document.querySelectorAll('.vessel-dropzone').forEach(dropzone => {
            const card = dropzone.closest('[data-sister-card]');

            card.addEventListener('dragover', function (e) {
                if (!draggedVesselEl) return;
                e.preventDefault();
                e.dataTransfer.dropEffect = 'move';
                card.classList.add('ring-2', 'ring-blue-500', 'bg-blue-50/20');
            });

            card.addEventListener('dragleave', function (e) {
                if (!card.contains(e.relatedTarget)) {
                    card.classList.remove('ring-2', 'ring-blue-500', 'bg-blue-50/20');
                }
            });

            card.addEventListener('drop', function (e) {
                e.preventDefault();
                card.classList.remove('ring-2', 'ring-blue-500', 'bg-blue-50/20');

                if (!draggedVesselEl) return;

                const targetTypeId = dropzone.getAttribute('data-dropzone-type-id');
                const currentTypeId = draggedVesselEl.getAttribute('data-current-type-id');
                const vesselId = draggedVesselEl.getAttribute('data-vessel-id');
                const targetTypeLabel = card.getAttribute('data-type-label') || 'Tipe tujuan';

                if (targetTypeId === currentTypeId) {
                    return;
                }

                const previousDropzone = sourceDropzoneEl;
                const vesselEl = draggedVesselEl;

                // Optimistic UI update
                const placeholder = dropzone.querySelector('.empty-drop-placeholder');
                dropzone.insertBefore(vesselEl, placeholder);
                vesselEl.setAttribute('data-current-type-id', targetTypeId);
                sortDropzoneVessels(dropzone);
                refreshCardCountsAndStats();

                const url = MOVE_URL_TEMPLATE.replace('__VESSEL_ID__', encodeURIComponent(vesselId));

                axios.patch(url, {
                    sister_type_id: targetTypeId
                }, {
                    headers: {
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                        'Accept': 'application/json'
                    }
                })
                .then(response => {
                    showSisterToast(response.data?.message || `Kapal ${vesselId} dipindahkan ke ${targetTypeLabel}.`);
                })
                .catch(error => {
                    // Rollback on failure
                    if (previousDropzone) {
                        const prevPlaceholder = previousDropzone.querySelector('.empty-drop-placeholder');
                        previousDropzone.insertBefore(vesselEl, prevPlaceholder);
                        vesselEl.setAttribute('data-current-type-id', currentTypeId);
                        sortDropzoneVessels(previousDropzone);
                        refreshCardCountsAndStats();
                    }
                    const errMsg = error.response?.data?.message || 'Gagal memindahkan kapal. Silakan coba lagi.';
                    showSisterToast(errMsg, true);
                });
            });
        });
    }

    function bindDraggableVessel(item) {
        item.addEventListener('dragstart', function (e) {
            draggedVesselEl = item;
            sourceDropzoneEl = item.closest('.vessel-dropzone');
            item.classList.add('opacity-50', 'scale-[0.98]');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', item.getAttribute('data-vessel-id'));
        });

        item.addEventListener('dragend', function () {
            item.classList.remove('opacity-50', 'scale-[0.98]');
            document.querySelectorAll('[data-sister-card]').forEach(c => {
                c.classList.remove('ring-2', 'ring-blue-500', 'bg-blue-50/20');
            });
            draggedVesselEl = null;
            sourceDropzoneEl = null;
        });
    }

    function unassignVesselFromCard(vesselId, btnEl) {
        if (!IS_ADMIN) return;
        const chip = btnEl.closest('[data-vessel-item]');
        const card = btnEl.closest('[data-sister-card]');
        const typeLabel = card?.getAttribute('data-type-label') || 'tipe ini';
        const rawName = chip?.getAttribute('data-vessel-raw-name') || vesselId;

        if (!confirm(`Lepas kapal "${rawName}" (${vesselId}) dari ${typeLabel}?`)) {
            return;
        }

        const url = UNASSIGN_URL_TEMPLATE.replace('__VESSEL_ID__', encodeURIComponent(vesselId));

        axios.delete(url, {
            headers: {
                'X-CSRF-TOKEN': CSRF_TOKEN,
                'Accept': 'application/json'
            }
        })
        .then(response => {
            if (chip) chip.remove();
            refreshCardCountsAndStats();
            const unassignedEl = document.getElementById('statTotalUnassignedVessels');
            if (unassignedEl) {
                unassignedEl.textContent = parseInt(unassignedEl.textContent || '0', 10) + 1;
            }
            showSisterToast(response.data?.message || `Kapal ${vesselId} berhasil dilepas.`);
        })
        .catch(error => {
            showSisterToast(error.response?.data?.message || 'Gagal melepas kapal.', true);
        });
    }

    // Modal Helpers
    function openAddTypeModal() {
        const modal = document.getElementById('addTypeModal');
        if (!modal) return;
        modal.classList.remove('hidden');
        document.getElementById('addTypeName')?.focus();
    }

    function closeAddTypeModal() {
        document.getElementById('addTypeModal')?.classList.add('hidden');
    }

    function openEditTypeModal(id, name, description) {
        const modal = document.getElementById('editTypeModal');
        const form = document.getElementById('editTypeForm');
        if (!modal || !form) return;

        form.action = UPDATE_TYPE_URL_TEMPLATE.replace('__TYPE_ID__', id);
        document.getElementById('editTypeName').value = name || '';
        document.getElementById('editTypeDescription').value = description || '';
        modal.classList.remove('hidden');
        document.getElementById('editTypeName')?.focus();
    }

    function closeEditTypeModal() {
        document.getElementById('editTypeModal')?.classList.add('hidden');
    }

    function openAddVesselModal(defaultTypeId = null) {
        const modal = document.getElementById('addVesselModal');
        if (!modal) return;

        if (defaultTypeId) {
            const select = document.getElementById('modalSisterTypeSelect');
            if (select) select.value = String(defaultTypeId);
        }

        switchVesselModalMode('existing');
        modal.classList.remove('hidden');
    }

    function closeAddVesselModal() {
        document.getElementById('addVesselModal')?.classList.add('hidden');
    }

    function switchVesselModalMode(mode) {
        const modeInput = document.getElementById('vesselAddModeInput');
        const panelExisting = document.getElementById('panelExistingVessel');
        const panelNew = document.getElementById('panelNewVessel');
        const tabExisting = document.getElementById('tabModeExisting');
        const tabNew = document.getElementById('tabModeNew');
        const existingSelect = document.getElementById('existingVesselSelect');
        const newIdInput = document.getElementById('newVesselIdInput');
        const newNameInput = document.getElementById('newVesselNameInput');

        if (!modeInput) return;
        modeInput.value = mode;

        if (mode === 'new') {
            panelExisting.classList.add('hidden');
            panelNew.classList.remove('hidden');
            tabNew.className = 'py-1.5 px-3 rounded bg-white text-blue-600 shadow-sm transition';
            tabExisting.className = 'py-1.5 px-3 rounded text-gray-600 hover:text-gray-900 transition';
            if (existingSelect) existingSelect.required = false;
            if (newIdInput) newIdInput.required = true;
            if (newNameInput) newNameInput.required = true;
            newIdInput?.focus();
        } else {
            panelNew.classList.add('hidden');
            panelExisting.classList.remove('hidden');
            tabExisting.className = 'py-1.5 px-3 rounded bg-white text-blue-600 shadow-sm transition';
            tabNew.className = 'py-1.5 px-3 rounded text-gray-600 hover:text-gray-900 transition';
            if (existingSelect) existingSelect.required = true;
            if (newIdInput) newIdInput.required = false;
            if (newNameInput) newNameInput.required = false;
        }
    }

    function filterExistingVesselOptions(keyword) {
        const select = document.getElementById('existingVesselSelect');
        if (!select) return;
        const q = (keyword || '').trim().toLowerCase();

        select.querySelectorAll('option').forEach(opt => {
            const text = opt.textContent.toLowerCase();
            opt.hidden = q !== '' && !text.includes(q);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        const searchInput = document.getElementById('sisterSearchInput');
        if (searchInput) {
            searchInput.addEventListener('input', applySearchAndCategoryFilter);
        }

        initDragAndDrop();

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeAddTypeModal();
                closeEditTypeModal();
                closeAddVesselModal();
            }
        });
    });
</script>
@endsection
