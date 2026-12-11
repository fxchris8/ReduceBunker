@extends('layouts.app')

@section('title', 'Vessel Sister Management')

@section('content')
@php
    $isAdmin = auth()->check() && auth()->user()->can('admin-access');
@endphp

{{-- Toast Notification for Drag & Drop / AJAX --}}
<div id="sisterToast" role="status" aria-live="polite" class="fixed right-5 top-5 z-50 hidden max-w-sm items-center gap-2.5 rounded-lg border px-4 py-3 text-sm font-medium shadow-lg transition-all duration-200">
    <i id="sisterToastIcon" class="fas fa-check-circle text-base" aria-hidden="true"></i>
    <span id="sisterToastText"></span>
</div>

<x-page-card
    id="vessel-sisters-page"
    :data-is-admin="$isAdmin ? '1' : '0'"
    :data-move-url-template="route('vessel-sisters.vessels.move', ['vessel' => '__VESSEL_ID__'])"
    :data-unassign-url-template="route('vessel-sisters.vessels.unassign', ['vessel' => '__VESSEL_ID__'])"
    :data-update-type-url-template="route('vessel-sisters.types.update', ['sisterType' => '__TYPE_ID__'])"
    title="Vessel Sister Management"
    subtitle="Pengelompokan Tipe Kapal (Sistership) & Non Sister Ship">
    @can('admin-access')
        <x-slot:actions>
            <button type="button"
                    command="show-modal"
                    commandfor="addTypeModal"
                    class="inline-flex items-center gap-1.5 rounded-md bg-gray-600 px-3.5 py-2 text-xs font-semibold text-white transition-colors hover:bg-gray-700">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                <span>Add Tipe</span>
            </button>
            <button type="button"
                    data-open-add-vessel=""
                    class="inline-flex items-center gap-1.5 rounded-md bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white transition-colors hover:bg-brand-700">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line>
                </svg>
                <span>Add Kapal</span>
            </button>
        </x-slot:actions>
    @endcan

    <x-flash-alerts />

    {{-- Summary Stats Bar --}}
    <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-4">
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3.5">
            <span class="text-xs font-semibold uppercase tracking-wide text-gray-500">Total Tipe Sister</span>
            <div class="mt-1 flex items-baseline gap-1.5">
                <span id="statTotalTypes" class="text-2xl font-bold tabular-nums text-gray-800">{{ $stats['total_sister_types'] }}</span>
                <span class="text-xs text-gray-500">Tipe</span>
            </div>
        </div>
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3.5">
            <span class="text-xs font-semibold uppercase tracking-wide text-brand-600">Kapal Sistership</span>
            <div class="mt-1 flex items-baseline gap-1.5">
                <span id="statTotalSisterVessels" class="text-2xl font-bold tabular-nums text-brand-600">{{ $stats['total_sister_vessels'] }}</span>
                <span class="text-xs text-gray-500">Kapal</span>
            </div>
        </div>
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3.5">
            <span class="text-xs font-semibold uppercase tracking-wide text-amber-600">Non Sister Ship</span>
            <div class="mt-1 flex items-baseline gap-1.5">
                <span id="statTotalNonSisterVessels" class="text-2xl font-bold tabular-nums text-amber-600">{{ $stats['total_non_sister_vessels'] }}</span>
                <span class="text-xs text-gray-500">Kapal</span>
            </div>
        </div>
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3.5">
            <span class="text-xs font-semibold uppercase tracking-wide text-gray-500">Tidak Bertipe</span>
            <div class="mt-1 flex items-baseline gap-1.5">
                <span id="statTotalUnassignedVessels" class="text-2xl font-bold tabular-nums text-gray-600">{{ $stats['total_unassigned_vessels'] }}</span>
                <span class="text-xs text-gray-500">Kapal</span>
            </div>
        </div>
    </div>

    {{-- Search & Filter Bar --}}
    <div class="mb-6 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-gray-400">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                </span>
                <input type="text"
                       id="sisterSearchInput"
                       placeholder="Search vessel code / name / tipe..."
                       class="w-72 rounded-lg border border-gray-300 py-1.5 pl-9 pr-8 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                <button type="button"
                        id="clearSearchBtn"
                        data-clear-sister-search
                        aria-label="Hapus pencarian"
                        class="absolute inset-y-0 right-2 flex hidden items-center text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                    </svg>
                </button>
            </div>
            <div class="h-5 w-px bg-gray-300"></div>
            <div class="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-0.5 text-xs font-medium">
                <button type="button" data-filter-tab="all"
                        class="sister-filter-btn rounded bg-white px-3 py-1 text-gray-800 shadow-sm transition">
                    Semua
                </button>
                <button type="button" data-filter-tab="sister"
                        class="sister-filter-btn rounded px-3 py-1 text-gray-600 transition hover:text-gray-900">
                    Tipe Sister
                </button>
                <button type="button" data-filter-tab="non-sister"
                        class="sister-filter-btn rounded px-3 py-1 text-gray-600 transition hover:text-gray-900">
                    Non Sister Ship
                </button>
            </div>
        </div>

        @can('admin-access')
            <div class="flex items-center gap-1.5 rounded border border-gray-200 bg-gray-50 px-3 py-1.5 text-xs text-gray-500">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <span>Drag &amp; drop kapal antar card untuk memindahkan tipe secara langsung.</span>
            </div>
        @endcan
    </div>

    {{-- Cards Grid --}}
    <div id="sisterCardsGrid" class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        @foreach($sisterTypes as $sisterType)
            @php $isNonSister = $sisterType->is_non_sister; @endphp
            <div class="sister-card flex flex-col overflow-hidden rounded-lg border bg-white shadow-sm transition-all duration-150 {{ $isNonSister ? 'border-amber-300 ring-1 ring-amber-100' : 'border-gray-200 hover:border-brand-300' }}"
                 data-sister-card
                 data-type-id="{{ $sisterType->id }}"
                 data-type-name="{{ strtolower($sisterType->name) }}"
                 data-type-label="{{ $sisterType->name }}"
                 data-is-non-sister="{{ $isNonSister ? '1' : '0' }}">

                {{-- Card Header --}}
                <div class="flex items-center justify-between gap-2 border-b px-3.5 py-2.5 {{ $isNonSister ? 'border-amber-200 bg-amber-50' : 'border-gray-200 bg-gray-100 text-gray-700' }}">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <h2 class="truncate text-sm font-bold {{ $isNonSister ? 'text-amber-900' : 'text-gray-800' }}">
                                {{ $sisterType->name }}
                            </h2>
                            <span class="vessel-count-badge rounded px-2 py-0.5 text-xs font-semibold tabular-nums {{ $isNonSister ? 'bg-amber-100 text-amber-800' : 'bg-brand-100 text-brand-700' }}"
                                  data-count-for="{{ $sisterType->id }}">
                                {{ $sisterType->vessels->count() }}
                            </span>
                        </div>
                        @if($sisterType->description)
                            <p class="mt-0.5 truncate text-[11px] text-gray-500" title="{{ $sisterType->description }}">
                                {{ $sisterType->description }}
                            </p>
                        @endif
                    </div>

                    @can('admin-access')
                        <div class="flex shrink-0 items-center gap-1">
                            <button type="button"
                                    data-open-add-vessel="{{ $sisterType->id }}"
                                    class="rounded p-1 text-brand-600 transition hover:bg-brand-50 hover:text-brand-700"
                                    title="Tambah kapal ke {{ $sisterType->name }}">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line>
                                </svg>
                            </button>
                            <button type="button"
                                    data-open-edit-type="{{ $sisterType->id }}"
                                    data-type-name="{{ $sisterType->name }}"
                                    data-type-description="{{ $sisterType->description ?? '' }}"
                                    class="rounded p-1 text-amber-500 transition hover:bg-amber-50 hover:text-amber-600"
                                    title="Edit {{ $sisterType->name }}">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                </svg>
                            </button>
                            @if(!$isNonSister)
                                <form action="{{ route('vessel-sisters.types.destroy', $sisterType) }}"
                                      method="POST"
                                      data-confirm="Hapus {{ $sisterType->name }}? Kapal di dalamnya akan dilepas dari tipe ini.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="rounded p-1 text-red-500 transition hover:bg-red-50 hover:text-red-600"
                                            title="Hapus {{ $sisterType->name }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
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
                <div class="vessel-dropzone min-h-[140px] flex-1 space-y-2 p-3 transition-colors"
                     data-dropzone-type-id="{{ $sisterType->id }}">
                    @foreach($sisterType->vessels as $vessel)
                        <div class="vessel-chip group flex select-none items-center justify-between gap-2 rounded border border-gray-200 bg-white px-2.5 py-2 transition hover:bg-brand-50/70 {{ $isAdmin ? 'cursor-grab active:cursor-grabbing' : '' }}"
                             data-vessel-item
                             data-vessel-id="{{ $vessel->vessel_id }}"
                             data-vessel-name="{{ strtolower($vessel->vessel_name) }}"
                             data-vessel-raw-name="{{ $vessel->vessel_name }}"
                             data-current-type-id="{{ $sisterType->id }}"
                             @if($isAdmin) draggable="true" @endif>
                            <div class="flex min-w-0 items-center gap-2">
                                @if($isAdmin)
                                    <i class="fas fa-grip-vertical shrink-0 text-xs text-gray-300 group-hover:text-gray-500" aria-hidden="true"></i>
                                @endif
                                <span class="shrink-0 rounded border border-gray-200 bg-gray-100 px-1.5 py-0.5 font-mono text-xs font-semibold text-gray-700">
                                    {{ $vessel->vessel_id }}
                                </span>
                                <span class="vessel-display-name truncate text-xs font-medium text-gray-800" title="{{ $vessel->display_label }}">
                                    {{ $vessel->display_label }}
                                </span>
                            </div>

                            @if($isAdmin)
                                <button type="button"
                                        data-unassign-vessel="{{ $vessel->vessel_id }}"
                                        class="shrink-0 rounded p-0.5 text-gray-400 opacity-0 transition hover:text-red-600 group-hover:opacity-100"
                                        title="Lepas kapal dari {{ $sisterType->name }}">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line>
                                    </svg>
                                </button>
                            @endif
                        </div>
                    @endforeach

                    <div class="empty-drop-placeholder {{ $sisterType->vessels->count() > 0 ? 'hidden' : 'flex' }} h-28 flex-col items-center justify-center rounded border-2 border-dashed border-gray-200 px-3 text-center text-xs text-gray-400">
                        <i class="fas fa-anchor mb-1.5 text-sm text-gray-300" aria-hidden="true"></i>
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
    <div id="noSearchResultsState" class="my-6 hidden rounded-lg border border-gray-200 bg-gray-50 p-8 text-center">
        <svg xmlns="http://www.w3.org/2000/svg" class="mx-auto mb-2 h-8 w-8 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>
        </svg>
        <p class="text-sm font-semibold text-gray-600">Tidak ada tipe atau kapal yang cocok dengan pencarian.</p>
        <button type="button" data-clear-sister-search class="mt-2 text-xs font-medium text-brand-600 hover:underline">
            Reset Pencarian
        </button>
    </div>
</x-page-card>

@can('admin-access')
    <x-vessel-sisters.add-type-modal :next-type-number="$stats['total_sister_types'] + 1" />
    <x-vessel-sisters.edit-type-modal />
    <x-vessel-sisters.add-vessel-modal
        :sister-types="$sisterTypes"
        :unassigned-vessels="$unassignedVessels"
        :all-vessels="$allVessels" />
@endcan
@endsection

@push('scripts')
    <script defer src="{{ asset('js/vessel-sisters.js') }}?v={{ @filemtime(public_path('js/vessel-sisters.js')) }}"></script>
@endpush
