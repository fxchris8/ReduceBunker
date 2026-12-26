<x-modal id="detail-modal" title-id="detail-title" max-width="76rem" close-label="Tutup detail">
    <x-slot:header>
        <div class="flex flex-col">
            <h3 id="detail-title" class="text-base font-bold text-white"></h3>
            <p id="detail-subtitle" class="mt-0.5 text-xs text-gray-300"></p>
        </div>
    </x-slot:header>

    <div id="detail-body" class="space-y-5 overflow-y-auto p-5 text-sm"></div>
</x-modal>
