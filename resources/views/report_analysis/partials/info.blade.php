{{-- Tanda (i): penjelasan dibuka dengan klik/sentuh, tidak bergantung hover. Variabel: $label, $text. --}}
<details class="relative inline-flex items-center align-middle text-left font-normal normal-case tracking-normal">
    <summary class="inline-flex h-4 w-4 cursor-pointer list-none items-center justify-center rounded-full text-slate-400 hover:bg-sky-50 hover:text-sky-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 [&::-webkit-details-marker]:hidden" title="Penjelasan {{ $label }}">
        <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/></svg>
        <span class="sr-only">Penjelasan {{ $label }}</span>
    </summary>
    <span class="absolute right-0 top-full z-40 mt-1.5 block w-64 whitespace-normal rounded-lg border border-gray-200 bg-white p-3 text-xs font-normal leading-relaxed text-gray-700 shadow-lg">{{ $text }}</span>
</details>
