    <!-- All Vessels Modal -->
    <div x-show="allVesselsModalOpen" x-cloak @keydown.escape.window="closeAllVesselsModal()" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <!-- Backdrop -->
        <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity"
             @click="closeAllVesselsModal()"></div>

        <!-- Modal Dialog -->
        <div class="relative bg-white rounded-lg border border-gray-200 w-full max-w-4xl overflow-hidden max-h-[90vh] flex flex-col z-10"
             @click.stop>
            <!-- Header -->
            <div class="bg-gray-800 flex items-center justify-between border-b border-gray-700 px-6 py-4">
                <div>
                    <h3 class="text-sm font-semibold text-white">Konsumsi Semua Kapal · {{ $reportMonthLabel }}</h3>
                    <p class="mt-0.5 text-xs text-gray-400 tabular-nums"><span x-text="getAllVesselsList().length"></span> kapal tercatat · Klik batang untuk detail harian</p>
                </div>
                <div class="flex items-center gap-4">
                    <!-- Toggle Button MFO / HSD -->
                    <div class="inline-flex rounded-md p-0.5 bg-gray-700" role="group">
                        <button type="button"
                                @click="setTopVesselFuel('mfo')"
                                :class="topVesselFuel === 'mfo' ? 'bg-amber-500 text-white font-semibold' : 'text-gray-200 hover:text-white font-medium'"
                                class="px-3 py-1 text-xs rounded transition-colors">
                            MFO
                        </button>
                        <button type="button"
                                @click="setTopVesselFuel('hsd')"
                                :class="topVesselFuel === 'hsd' ? 'bg-sky-600 text-white font-semibold' : 'text-gray-200 hover:text-white font-medium'"
                                class="px-3 py-1 text-xs rounded transition-colors">
                            HSD
                        </button>
                    </div>
                    <button type="button" @click="closeAllVesselsModal()"
                            class="text-gray-400 hover:text-white transition-colors p-1 rounded focus:outline-none"
                            aria-label="Tutup modal">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Body: Horizontal Bar Chart of All Vessels -->
            <div class="p-4 overflow-y-auto flex-1 bg-white">
                <div x-show="getAllVesselsList().length === 0"
                     class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-8 text-center text-sm text-gray-500">
                    Belum ada data konsumsi kapal untuk bulan yang dipilih.
                </div>
                <div x-show="getAllVesselsList().length > 0"
                     class="relative w-full"
                     :style="{ height: (getAllVesselsList().length * 28 + 40) + 'px' }">
                    <canvas id="allVesselsChart"></canvas>
                </div>
            </div>
        </div>
    </div>
