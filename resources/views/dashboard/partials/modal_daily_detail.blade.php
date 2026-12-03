    <!-- MODAL DETAIL KONSUMSI HARIAN -->
    <div x-show="modalOpen"
         x-cloak
         @keydown.escape.window="closeDailyModal()"
         class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <!-- Backdrop -->
        <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity"
             @click="closeDailyModal()"></div>

        <!-- Modal Dialog -->
        <div class="relative rounded-lg shadow-2xl w-full max-w-7xl overflow-hidden max-h-[90vh] flex flex-col z-10"
             @click.stop>
            <!-- Header -->
            <div class="bg-gray-800 text-white px-6 py-4 flex justify-between items-center border-b border-gray-700">
                <div>
                    <h3 class="font-semibold text-base text-white" x-text="vesselId"></h3>
                    <p class="mt-0.5 text-xs text-gray-300">Detail Konsumsi Harian · <span x-text="reportMonthLabel || '{{ $reportMonthLabel }}'"></span></p>
                </div>
                <button type="button" @click="closeDailyModal()"
                        class="text-gray-400 hover:text-white transition-colors p-1 rounded focus:outline-none"
                        aria-label="Tutup modal">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="p-6 overflow-y-auto overflow-x-hidden flex-1 relative bg-white" x-ref="modalBody">
                <!-- Skeleton Loading State -->
                <div x-show="loading" class="space-y-6 animate-pulse">
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
                        <div class="lg:col-span-3 space-y-4">
                            <div class="h-20 rounded-lg bg-gray-200"></div>
                            <div class="h-64 rounded-lg bg-gray-100 border border-gray-200"></div>
                        </div>
                        <div class="lg:col-span-3 space-y-4">
                            <div class="h-20 rounded-lg bg-gray-200"></div>
                            <div class="h-64 rounded-lg bg-gray-100 border border-gray-200"></div>
                        </div>
                        <div class="lg:col-span-6 space-y-4">
                            <div class="h-64 rounded-lg bg-gray-100 border border-gray-200"></div>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                <div class="h-20 rounded-lg bg-gray-200"></div>
                                <div class="h-20 rounded-lg bg-gray-200"></div>
                                <div class="h-20 rounded-lg bg-gray-200"></div>
                                <div class="h-20 rounded-lg bg-gray-200"></div>
                            </div>
                        </div>
                    </div>
                    <div class="h-48 rounded-lg bg-gray-100 border border-gray-200"></div>
                </div>

                <!-- Error State -->
                <div x-show="!loading && error" class="bg-red-50 border border-red-200 rounded-lg p-6 text-center">
                    <p class="text-sm text-red-600" x-text="error"></p>
                    <button type="button"
                            @click="openDailyModal(vesselId)"
                            class="mt-3 inline-flex items-center px-4 py-2 text-xs font-semibold rounded-md bg-red-600 text-white hover:bg-red-700">
                        Coba Lagi
                    </button>
                </div>

                <!-- Content State -->
                <div x-show="!loading && !error">
                    <!-- Success Toast Message -->
                    <div x-show="successMessage" x-cloak
                         class="mb-4 p-3 bg-green-50 border border-green-200 text-green-800 text-xs rounded-lg flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-check-circle text-green-600 text-sm"></i>
                            <span x-text="successMessage" class="font-medium"></span>
                        </div>
                        <button type="button" @click="successMessage = ''" class="text-green-600 hover:text-green-800 font-bold px-1 text-base leading-none">&times;</button>
                    </div>

                    <!-- Empty State -->
                    <div x-show="dailyRows.length === 0" class="py-8 text-center text-gray-500 bg-gray-50 rounded-lg border border-dashed border-gray-300">
                        <p class="text-sm font-medium text-gray-600">Tidak ada data konsumsi harian untuk kapal ini pada bulan yang dipilih.</p>
                    </div>

                    <!-- 3-Column Top Overview Grid in Modal -->
                    <div x-show="dailyRows.length > 0" class="mb-6 grid grid-cols-1 gap-4 lg:grid-cols-12">
                        <!-- Kolom 1: MFO -->
                        <div class="flex flex-col gap-4 lg:col-span-3">
                            <!-- Total MFO Card -->
                            <div class="rounded-lg border border-gray-200 border-l-4 border-l-amber-500 bg-amber-50/40 p-4">
                                <p class="text-xs font-medium text-amber-800">Total Konsumsi MFO</p>
                                <p class="mt-1 text-xl font-bold tabular-nums text-slate-900">
                                    <span x-text="formatNumber(modalSummary.total_mfo)"></span> <span class="text-sm font-semibold text-slate-500">L</span>
                                </p>
                            </div>

                            <!-- Doughnut MFO Box -->
                            <div class="flex flex-1 flex-col items-center justify-between rounded-lg border border-gray-200 bg-white p-4">
                                <div class="w-full border-b border-gray-100 pb-2">
                                    <h5 class="text-xs font-semibold text-gray-900">Proporsi MFO</h5>
                                    <p class="mt-0.5 text-[11px] text-gray-500">Akumulasi harian</p>
                                </div>
                                <div class="relative h-36 w-36 my-2 flex-shrink-0 flex items-center justify-center">
                                    <canvas id="modalMfoChart"></canvas>
                                </div>
                                <!-- Breakdown Table di Bawah Chart -->
                                <div class="w-full mt-2 overflow-x-auto border-t border-gray-100 pt-2">
                                    <table class="w-full text-xs">
                                        <thead>
                                            <tr class="border-b border-gray-100 text-[10px] text-gray-400 uppercase tracking-wider">
                                                <th class="pb-1 text-left font-medium">Jenis</th>
                                                <th class="pb-1 text-right font-medium">Konsumsi</th>
                                                <th class="pb-1 text-right font-medium">Porsi</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-50 text-gray-700">
                                            <tr>
                                                <td class="py-1.5 flex items-center gap-2 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#F59E0B] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">Boiler</span>
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.mfo_breakdown.boiler)"></span> L
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-amber-600 whitespace-nowrap" x-text="getPercentage(modalSummary.mfo_breakdown.boiler, modalSummary.total_mfo)"></td>
                                            </tr>
                                            <tr>
                                                <td class="py-1.5 flex items-center gap-2 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#2563EB] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">ME</span>
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.mfo_breakdown.me)"></span> L
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-blue-600 whitespace-nowrap" x-text="getPercentage(modalSummary.mfo_breakdown.me, modalSummary.total_mfo)"></td>
                                            </tr>
                                            <tr>
                                                <td class="py-1.5 flex items-center gap-2 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#10B981] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">AE</span>
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.mfo_breakdown.ae)"></span> L
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-emerald-600 whitespace-nowrap" x-text="getPercentage(modalSummary.mfo_breakdown.ae, modalSummary.total_mfo)"></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Kolom 2: HSD -->
                        <div class="flex flex-col gap-4 lg:col-span-3">
                            <!-- Total HSD Card -->
                            <div class="rounded-lg border border-gray-200 border-l-4 border-l-sky-600 bg-sky-50/40 p-4">
                                <p class="text-xs font-medium text-sky-800">Total Konsumsi HSD</p>
                                <p class="mt-1 text-xl font-bold tabular-nums text-slate-900">
                                    <span x-text="formatNumber(modalSummary.total_hsd)"></span> <span class="text-sm font-semibold text-slate-500">L</span>
                                </p>
                            </div>

                            <!-- Doughnut HSD Box -->
                            <div class="flex flex-1 flex-col items-center justify-between rounded-lg border border-gray-200 bg-white p-4">
                                <div class="w-full border-b border-gray-100 pb-2">
                                    <h5 class="text-xs font-semibold text-gray-900">Proporsi HSD</h5>
                                    <p class="mt-0.5 text-[11px] text-gray-500">Akumulasi harian</p>
                                </div>
                                <div class="relative h-36 w-36 my-2 flex-shrink-0 flex items-center justify-center">
                                    <canvas id="modalHsdChart"></canvas>
                                </div>
                                <!-- Breakdown Table di Bawah Chart -->
                                <div class="w-full mt-2 overflow-x-auto border-t border-gray-100 pt-2">
                                    <table class="w-full text-xs">
                                        <thead>
                                            <tr class="border-b border-gray-100 text-[10px] text-gray-400 uppercase tracking-wider">
                                                <th class="pb-1 text-left font-medium">Peralatan</th>
                                                <th class="pb-1 text-right font-medium">Konsumsi</th>
                                                <th class="pb-1 text-right font-medium">Porsi</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-50 text-gray-700">
                                            <tr>
                                                <td class="py-1.5 flex items-center gap-2 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#EA580C] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">Boiler</span>
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.hsd_breakdown.boiler)"></span> L
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-orange-600 whitespace-nowrap" x-text="getPercentage(modalSummary.hsd_breakdown.boiler, modalSummary.total_hsd)"></td>
                                            </tr>
                                            <tr>
                                                <td class="py-1.5 flex items-center gap-2 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#2563EB] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">ME</span>
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.hsd_breakdown.me)"></span> L
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-blue-600 whitespace-nowrap" x-text="getPercentage(modalSummary.hsd_breakdown.me, modalSummary.total_hsd)"></td>
                                            </tr>
                                            <tr>
                                                <td class="py-1.5 flex items-center gap-2 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#10B981] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">AE</span>
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.hsd_breakdown.ae)"></span> L
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-emerald-600 whitespace-nowrap" x-text="getPercentage(modalSummary.hsd_breakdown.ae, modalSummary.total_hsd)"></td>
                                            </tr>
                                            <tr>
                                                <td class="py-1.5 flex items-center gap-2 whitespace-nowrap">
                                                    <span class="h-2 w-2 rounded-full bg-[#7C3AED] flex-shrink-0"></span>
                                                    <span class="font-medium text-gray-900">Genset</span>
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                    <span x-text="formatNumber(modalSummary.hsd_breakdown.genset)"></span> L
                                                </td>
                                                <td class="py-1.5 text-right font-semibold tabular-nums text-purple-600 whitespace-nowrap" x-text="getPercentage(modalSummary.hsd_breakdown.genset, modalSummary.total_hsd)"></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Kolom 3: Line Chart YTD & Card Avg -->
                        <div class="flex flex-col gap-4 lg:col-span-6">
                            <!-- Card Line Chart Tren Konsumsi YTD Kapal -->
                            <div class="flex-1 rounded-lg border border-gray-200 bg-white p-4 flex flex-col justify-between">
                                <div class="flex flex-wrap items-start justify-between gap-2 border-b border-gray-100 pb-2">
                                    <div>
                                        <h5 class="text-xs font-semibold text-gray-900">Tren Konsumsi <span x-text="modalVesselYtd?.year || ''"></span></h5>
                                        <p class="mt-0.5 text-[11px] text-gray-500">Januari – <span x-text="reportMonthLabel || ''"></span></p>
                                    </div>

                                    <!-- Filter Metrik: mfo, hsd, me_mfo, ae_mfo, me_hsd, ae_hsd -->
                                    <div class="inline-flex flex-wrap rounded-md border border-gray-200 bg-gray-100 p-0.5" role="group">
                                        <button type="button"
                                                @click="setModalLineMetric('mfo')"
                                                :class="modalLineMetric === 'mfo' ? 'bg-amber-500 text-white font-semibold' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors">
                                            Total MFO
                                        </button>
                                        <button type="button"
                                                @click="setModalLineMetric('hsd')"
                                                :class="modalLineMetric === 'hsd' ? 'bg-sky-600 text-white font-semibold' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors">
                                            Total HSD
                                        </button>
                                        <button type="button"
                                                @click="setModalLineMetric('me_mfo')"
                                                :class="modalLineMetric === 'me_mfo' ? 'bg-amber-600 text-white font-semibold' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors">
                                            ME MFO
                                        </button>
                                        <button type="button"
                                                @click="setModalLineMetric('ae_mfo')"
                                                :class="modalLineMetric === 'ae_mfo' ? 'bg-emerald-600 text-white font-semibold' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors">
                                            AE MFO
                                        </button>
                                        <button type="button"
                                                @click="setModalLineMetric('me_hsd')"
                                                :class="modalLineMetric === 'me_hsd' ? 'bg-blue-700 text-white font-semibold' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors">
                                            ME HSD
                                        </button>
                                        <button type="button"
                                                @click="setModalLineMetric('ae_hsd')"
                                                :class="modalLineMetric === 'ae_hsd' ? 'bg-teal-600 text-white font-semibold' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                                class="px-2 py-0.5 text-[10px] rounded transition-colors">
                                            AE HSD
                                        </button>
                                    </div>
                                </div>

                                <div class="relative h-44 w-full mt-3">
                                    <canvas id="modalYtdLineChart"></canvas>
                                </div>
                            </div>

                            <!-- 4 Card Avg di bawah Line Chart -->
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                <div class="rounded-lg border border-gray-200 border-l-4 border-l-indigo-500 bg-slate-50/70 px-3 py-3">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-indigo-700">Avg ME (L/Jam)</p>
                                    <p class="mt-1 text-base font-bold tabular-nums text-slate-900">
                                        <span x-text="formatNumber(modalAverages.avg_me_per_hour)"></span> <span class="text-xs font-medium text-slate-500">L/hr</span>
                                    </p>
                                    <p class="mt-1 text-[10px] text-slate-500 truncate">
                                        Steam: <span class="font-medium text-slate-700" x-text="formatNumber(modalAverages.total_steam_time)"></span> jam
                                    </p>
                                </div>

                                <div class="rounded-lg border border-gray-200 border-l-4 border-l-purple-500 bg-slate-50/70 px-3 py-3">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-purple-700">Avg ME (L/Hari)</p>
                                    <p class="mt-1 text-base font-bold tabular-nums text-slate-900">
                                        <span x-text="formatNumber(modalAverages.avg_me_per_day)"></span> <span class="text-xs font-medium text-slate-500">L/day</span>
                                    </p>
                                    <p class="mt-1 text-[10px] text-slate-500 truncate">
                                        Total ME: <span class="font-medium text-slate-700" x-text="formatNumber(modalAverages.total_me)"></span> L
                                    </p>
                                </div>

                                <div class="rounded-lg border border-gray-200 border-l-4 border-l-emerald-500 bg-slate-50/70 px-3 py-3">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700">Avg AE + Genset</p>
                                    <p class="mt-1 text-base font-bold tabular-nums text-slate-900">
                                        <span x-text="formatNumber(modalAverages.avg_ae_per_day)"></span> <span class="text-xs font-medium text-slate-500">L/day</span>
                                    </p>
                                    <p class="mt-1 text-[10px] text-slate-500 truncate">
                                        Total AE: <span class="font-medium text-slate-700" x-text="formatNumber(modalAverages.total_ae)"></span> L
                                    </p>
                                </div>

                                <div class="rounded-lg border border-gray-200 border-l-4 border-l-sky-500 bg-slate-50/70 px-3 py-3">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-sky-700">Avg L / NM</p>
                                    <p class="mt-1 text-base font-bold tabular-nums text-slate-900">
                                        <span x-text="formatNumber(modalAverages.avg_l_nm)"></span> <span class="text-xs font-medium text-slate-500">L/NM</span>
                                    </p>
                                    <p class="mt-1 text-[10px] text-slate-500 truncate">
                                        Dist: <span class="font-medium text-slate-700" x-text="formatNumber(modalAverages.total_steam_dist)"></span> NM
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Inline Edit Error Message -->
                    <div x-show="editError" x-cloak role="alert"
                         class="mb-4 p-3 bg-red-50 border border-red-200 text-red-800 text-xs rounded-lg flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-exclamation-circle text-red-600 text-sm" aria-hidden="true"></i>
                            <span x-text="editError" class="font-medium"></span>
                        </div>
                        <button type="button" @click="editError = ''" class="text-red-600 hover:text-red-800 font-bold px-1 text-base leading-none" aria-label="Tutup pesan error">&times;</button>
                    </div>

                    <!-- Daily Breakdown Table (Unified All Fuels + Work Logs) -->
                    <div x-show="dailyRows.length > 0" x-ref="tableWrapper" class="max-h-[58vh] overflow-auto rounded-lg border border-gray-200 bg-white">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="sticky top-0 z-20 bg-gray-100 font-semibold uppercase tracking-wider text-gray-700 text-xs">
                                <tr class="border-b border-gray-300">
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-center w-10 border-b border-gray-300">No</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-left whitespace-nowrap border-b border-gray-300">Tanggal</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-center whitespace-nowrap border-b border-gray-300">Posisi</th>
                                    <th scope="col" class="bg-indigo-100 px-3 py-3 text-right whitespace-nowrap text-indigo-950 font-bold border-b border-indigo-200">Steam Time (hr)</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">ME MFO</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">ME HSD</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">AE MFO</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">AE HSD</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">Boiler HSD</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">Boiler MFO</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-right whitespace-nowrap border-b border-gray-300">Genset Consump.</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-left min-w-[180px] max-w-xs whitespace-normal border-b border-gray-300">Remarks</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-left min-w-[200px] max-w-sm whitespace-normal border-b border-gray-300">Engine Daily Work</th>
                                    <th scope="col" class="bg-gray-100 px-3 py-3 text-left min-w-[200px] max-w-sm whitespace-normal border-b border-gray-300">Deck Daily Work</th>
                                    <template x-if="canEdit">
                                        <th scope="col" class="bg-gray-100 px-3 py-3 text-center w-24 whitespace-nowrap border-b border-gray-300">Aksi</th>
                                    </template>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white text-gray-700">
                                <template x-for="(row, idx) in dailyRows" :key="getRowKey(row)">
                                    <tr class="hover:bg-gray-50 transition-colors" :class="editingRowKey === getRowKey(row) ? 'bg-amber-50/70 ring-1 ring-amber-300' : ''">
                                        <td class="px-3 py-2 text-center text-gray-400 text-[11px] tabular-nums" x-text="idx + 1"></td>
                                        <td class="px-3 py-2 font-medium whitespace-nowrap text-gray-900" x-text="row.date_label"></td>
                                        <td class="px-3 py-2 text-center whitespace-nowrap">
                                            <span :class="row.session_type === 'port' ? 'bg-green-100 text-green-800 border border-green-200' : 'bg-blue-100 text-blue-800 border border-blue-200'"
                                                  class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider inline-block"
                                                  x-text="row.position_label"></span>
                                        </td>

                                        <!-- Steam Time (Read-only, At Sea only) -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium tabular-nums text-indigo-950 bg-indigo-50/20">
                                            <span x-text="row.session_type === 'sea' ? formatNumber(row.steam_time) : '-'"></span>
                                        </td>

                                        <!-- ME MFO -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium tabular-nums">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.me_mfo)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.me_mfo"
                                                       class="w-20 text-right px-2 py-1 text-xs border border-gray-300 rounded focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600 bg-white">
                                            </template>
                                        </td>

                                        <!-- ME HSD -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium tabular-nums">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.me_hsd)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.me_hsd"
                                                       class="w-20 text-right px-2 py-1 text-xs border border-gray-300 rounded focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600 bg-white">
                                            </template>
                                        </td>

                                        <!-- AE MFO -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium tabular-nums">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.ae_mfo)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.ae_mfo"
                                                       class="w-20 text-right px-2 py-1 text-xs border border-gray-300 rounded focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600 bg-white">
                                            </template>
                                        </td>

                                        <!-- AE HSD -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium tabular-nums">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.ae_hsd)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.ae_hsd"
                                                       class="w-20 text-right px-2 py-1 text-xs border border-gray-300 rounded focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600 bg-white">
                                            </template>
                                        </td>

                                        <!-- Boiler HSD -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium tabular-nums">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.boiler_hsd)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.boiler_hsd"
                                                       class="w-20 text-right px-2 py-1 text-xs border border-gray-300 rounded focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600 bg-white">
                                            </template>
                                        </td>

                                        <!-- Boiler MFO -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium tabular-nums">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.boiler_mfo)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.boiler_mfo"
                                                       class="w-20 text-right px-2 py-1 text-xs border border-gray-300 rounded focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600 bg-white">
                                            </template>
                                        </td>

                                        <!-- Genset Consumption -->
                                        <td class="px-3 py-2 text-right whitespace-nowrap font-medium tabular-nums">
                                            <template x-if="editingRowKey !== getRowKey(row)">
                                                <span x-text="formatNumber(row.genset_consum_hsd)"></span>
                                            </template>
                                            <template x-if="editingRowKey === getRowKey(row)">
                                                <input type="number" step="any" min="0" x-model.number="editRowForm.genset_consum_hsd"
                                                       class="w-20 text-right px-2 py-1 text-xs border border-gray-300 rounded focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600 bg-white">
                                            </template>
                                        </td>

                                        <!-- Remarks -->
                                        <td class="px-3 py-2 text-left text-gray-600 min-w-[180px] max-w-xs whitespace-pre-line text-xs">
                                            <span x-text="row.remarks"></span>
                                        </td>

                                        <!-- Engine Daily Work -->
                                        <td class="px-3 py-2 text-left text-gray-600 min-w-[200px] max-w-sm whitespace-pre-line text-xs">
                                            <span x-text="row.engine_daily_work"></span>
                                        </td>

                                        <!-- Deck Daily Work -->
                                        <td class="px-3 py-2 text-left text-gray-600 min-w-[200px] max-w-sm whitespace-pre-line text-xs">
                                            <span x-text="row.deck_daily_work"></span>
                                        </td>

                                        <!-- Action Column (Admin Only) -->
                                        <template x-if="canEdit">
                                            <td class="px-3 py-2 text-center whitespace-nowrap">
                                                <template x-if="editingRowKey !== getRowKey(row)">
                                                    <button type="button" @click="startEdit(row)"
                                                            class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-gray-600 hover:text-brand-700 hover:bg-brand-50 rounded transition-colors"
                                                            title="Edit baris">
                                                        <i class="fas fa-edit"></i>
                                                        <span>Edit</span>
                                                    </button>
                                                </template>
                                                <template x-if="editingRowKey === getRowKey(row)">
                                                    <div class="inline-flex items-center gap-2">
                                                        <button type="button" @click="saveRow(row)" :disabled="editRowForm.saving"
                                                                class="inline-flex items-center gap-1 px-2 py-1 text-xs font-semibold rounded bg-green-600 text-white hover:bg-green-700 disabled:opacity-50 transition-colors"
                                                                title="Simpan perubahan">
                                                            <template x-if="!editRowForm.saving">
                                                                <span class="flex items-center gap-1"><i class="fas fa-check"></i> Simpan</span>
                                                            </template>
                                                            <template x-if="editRowForm.saving">
                                                                <span class="flex items-center gap-1"><i class="fas fa-spinner fa-spin"></i></span>
                                                            </template>
                                                        </button>
                                                        <button type="button" @click="cancelEdit()" :disabled="editRowForm.saving"
                                                                class="inline-flex items-center px-2 py-1 text-xs font-medium rounded bg-gray-200 text-gray-700 hover:bg-gray-300 disabled:opacity-50 transition-colors"
                                                                title="Batal">
                                                            <i class="fas fa-times"></i>
                                                        </button>
                                                    </div>
                                                </template>
                                            </td>
                                        </template>
                                    </tr>
                                </template>
                            </tbody>
                            <tfoot class="bg-brand-50/70 font-semibold text-gray-800 border-t-2 border-brand-200">
                                <tr>
                                    <th scope="row" colspan="3" class="px-3 py-3 text-left">Total Akumulasi</th>
                                    <td class="px-3 py-3 text-right tabular-nums text-indigo-950 bg-indigo-50/40 font-bold" x-text="formatNumber(totals.steam_time ? totals.steam_time.total : 0)"></td>
                                    <td class="px-3 py-3 text-right tabular-nums text-slate-900 font-bold" x-text="formatNumber(totals.me_mfo ? totals.me_mfo.total : 0)"></td>
                                    <td class="px-3 py-3 text-right tabular-nums text-slate-900 font-bold" x-text="formatNumber(totals.me_hsd ? totals.me_hsd.total : 0)"></td>
                                    <td class="px-3 py-3 text-right tabular-nums text-slate-900 font-bold" x-text="formatNumber(totals.ae_mfo ? totals.ae_mfo.total : 0)"></td>
                                    <td class="px-3 py-3 text-right tabular-nums text-slate-900 font-bold" x-text="formatNumber(totals.ae_hsd ? totals.ae_hsd.total : 0)"></td>
                                    <td class="px-3 py-3 text-right tabular-nums text-slate-900 font-bold" x-text="formatNumber(totals.boiler_hsd ? totals.boiler_hsd.total : 0)"></td>
                                    <td class="px-3 py-3 text-right tabular-nums text-slate-900 font-bold" x-text="formatNumber(totals.boiler_mfo ? totals.boiler_mfo.total : 0)"></td>
                                    <td class="px-3 py-3 text-right tabular-nums text-slate-900 font-bold" x-text="formatNumber(totals.genset_consum_hsd ? totals.genset_consum_hsd.total : 0)"></td>
                                    <td colspan="3" class="px-3 py-3"></td>
                                    <template x-if="canEdit">
                                        <td class="px-3 py-3"></td>
                                    </template>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="bg-gray-50 px-6 py-3 border-t border-gray-200 flex justify-end gap-2">
                <a :href="`{{ route('dashboard.daily-detail.export') }}?vessel_id=${encodeURIComponent(vesselId)}&report_month=${encodeURIComponent('{{ $reportMonth }}')}`"
                    target="_blank"
                    class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-md bg-green-600 text-white hover:bg-green-700 transition-colors"
                    download>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span>Download</span>
                </a>
                <button type="button" @click="closeDailyModal()"
                        class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-100 transition-colors">
                    Tutup
                </button>
            </div>
        </div>
    </div>
