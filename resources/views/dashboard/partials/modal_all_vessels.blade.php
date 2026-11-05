    <!-- All Vessels Modal-->
    <div x-show="allVesselsModalOpen" x-cloak @keydown.escape.window="closeAllVesselsModal()" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <!-- Backdrop -->
        <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity"
             @click="closeAllVesselsModal()"></div>

        <!-- Modal Dialog -->
        <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-4xl overflow-hidden max-h-[90vh] flex flex-col z-10"
             @click.stop>
            <!-- Header -->
            <div class="bg-gray-800 flex items-center justify-between border-b border-gray-100 p-4">
                <div>
                    <h3 class="text-sm font-semibold text-white">Konsumsi {{ $reportMonthLabel }} &bull; <span x-text="getAllVesselsList().length"></span> vessel</h3>
                </div>
                <div class="flex items-center gap-3">
                    <!-- Toggle Button MFO / HSD -->
                    <div class="inline-flex rounded-md shadow-sm p-0.5 bg-gray-500" role="group">
                        <button type="button"
                                @click="setTopVesselFuel('mfo')"
                                :class="topVesselFuel === 'mfo' ? 'bg-amber-500 text-white font-bold shadow-sm' : 'text-white hover:text-gray-300 font-medium'"
                                class="px-3 py-1 text-xs rounded transition-colors duration-150">
                            MFO
                        </button>
                        <button type="button"
                                @click="setTopVesselFuel('hsd')"
                                :class="topVesselFuel === 'hsd' ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-white hover:text-gray-300 font-medium'"
                                class="px-3 py-1 text-xs rounded transition-colors duration-150">
                            HSD
                        </button>
                    </div>
                    <button type="button" @click="closeAllVesselsModal()"
                            class="text-gray-400 hover:text-gray-700 transition-colors p-1 rounded-lg focus:outline-none"
                            aria-label="Tutup modal">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Body: Horizontal Bar Chart of All Vessels -->
            <div class="p-4 overflow-y-auto flex-1 bg-white">
                <div class="relative w-full" :style="{ height: (getAllVesselsList().length * 24 + 40) + 'px' }">
                    <canvas id="allVesselsChart"></canvas>
                </div>
            </div>
        </div>
    </div>
