{{-- Tanda (i): penjelasan dibuka dengan klik/sentuh, tidak bergantung hover. Variabel: $label, $text. --}}
<details class="relative inline-block align-middle text-left font-normal normal-case">
    <summary class="inline-flex h-8 w-8 cursor-pointer list-none items-center justify-center rounded-full text-gray-500 hover:text-red-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-700 [&::-webkit-details-marker]:hidden">
        <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/></svg>
        <span class="sr-only">Penjelasan {{ $label }}</span>
    </summary>
    <span class="absolute right-0 z-10 mt-1 block w-64 rounded border border-gray-200 bg-white p-2 text-xs leading-relaxed text-gray-700 shadow">{{ $text }}</span>
</details>
