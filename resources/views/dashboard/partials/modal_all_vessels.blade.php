    <!-- All Vessels Modal -->
    <div x-show="allVesselsModalOpen" x-cloak @keydown.escape.window="closeAllVesselsModal()" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <!-- Backdrop -->
        <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity"
             @click="closeAllVesselsModal()"></div>

        <!-- Modal Dialog -->
        <div class="relative rounded-lg shadow-2xl w-full max-w-4xl overflow-hidden max-h-[90vh] flex flex-col z-10"
             @click.stop>
            <!-- Header -->
            <div class="bg-gray-800 flex items-center justify-between border-b border-gray-700 px-6 py-4">
                <div>
                    <h3 class="text-sm font-semibold text-white">
                        <span x-text="getTopVesselMetricConfig(topVesselFuel).label"></span> Semua Kapal · {{ $reportMonthLabel }}
                    </h3>
                    <p class="mt-0.5 text-xs text-gray-400 tabular-nums"><span x-text="getAllVesselsList().length"></span> kapal tercatat · Klik batang untuk detail harian</p>
                </div>
                <div class="flex items-center gap-4">
                    <!-- Toggle Button MFO / HSD + Dropdown Rata-rata -->
                    <div class="flex items-center gap-2" @click.outside="allVesselsMenuOpen = false">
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

                        <div class="relative">
                            <button type="button"
                                    @click="allVesselsMenuOpen = !allVesselsMenuOpen"
                                    :class="isTopVesselRateActive()
                                        ? 'border-brand-500 bg-brand-600 text-white font-semibold'
                                        : 'border-gray-600 bg-gray-700 text-gray-200 hover:text-white font-medium'"
                                    class="inline-flex items-center gap-2 rounded-md border px-3 py-1 text-xs transition-colors">
                                <span x-text="isTopVesselRateActive() ? getTopVesselMetricConfig(topVesselFuel).label : 'Rata-rata'"></span>
                                <i class="fas fa-chevron-down text-[10px] opacity-75"></i>
                            </button>

                            <div x-show="allVesselsMenuOpen" x-cloak x-transition.duration.100ms
                                 class="absolute right-0 z-30 mt-1 w-48 rounded-md border border-gray-200 bg-white py-1 shadow-lg">
                                <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Rata-rata Efisiensi</div>
                                <template x-for="opt in topVesselRateMetrics" :key="opt.key">
                                    <button type="button"
                                            @click="setTopVesselFuel(opt.key)"
                                            :class="topVesselFuel === opt.key ? 'bg-brand-50 text-brand-700 font-semibold' : 'text-slate-700 hover:bg-gray-50'"
                                            class="flex w-full items-center justify-between px-3 py-1.5 text-left text-xs transition-colors">
                                        <span x-text="opt.label"></span>
                                        <span class="text-[10px] text-gray-400" x-text="opt.unit"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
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
