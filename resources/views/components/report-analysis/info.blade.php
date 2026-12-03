@props([
    'label',
    'text',
])

@php
    static $maritimeInfoSeq = 0;
    $popoverId = 'maritime-info-' . (++$maritimeInfoSeq);
@endphp

<span class="inline-flex items-center align-middle text-left font-normal normal-case tracking-normal">
    <button type="button"
            popovertarget="{{ $popoverId }}"
            class="inline-flex h-4 w-4 cursor-pointer items-center justify-center rounded-full text-slate-400 hover:bg-brand-50 hover:text-brand-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-600"
            aria-label="Penjelasan {{ $label }}">
        <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5">
            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/>
        </svg>
    </button>
    <div id="{{ $popoverId }}"
         popover="auto"
         class="maritime-info-popover w-72 max-w-[calc(100vw-2rem)] whitespace-normal rounded-lg border border-gray-200 bg-white p-3 text-xs font-normal leading-relaxed text-gray-700 shadow-lg">
        <p class="font-semibold text-gray-900 mb-1">{{ ucfirst($label) }}</p>
        <p>{{ $text }}</p>
    </div>
</span>
