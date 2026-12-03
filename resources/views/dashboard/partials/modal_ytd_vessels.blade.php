    <!-- YTD Monthly Active Vessel Comparison Modal -->
    <div x-show="ytdVesselModalOpen" x-cloak @keydown.escape.window="closeYtdVesselModal()" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <!-- Backdrop -->
        <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity"
             @click="closeYtdVesselModal()"></div>

        <!-- Modal Dialog -->
        <div class="relative rounded-lg shadow-2xl w-full max-w-3xl overflow-hidden max-h-[90vh] flex flex-col z-10"
             @click.stop>
            <!-- Header -->
            <div class="bg-gray-800 flex items-center justify-between border-b border-gray-700 px-6 py-4">
                <div>
                    <h3 class="text-sm font-semibold text-white">
                        Rincian Kapal Aktif · <span x-text="selectedYtdVesselMonth ? (selectedYtdVesselMonth.month_full + ' ' + (ytdChartData?.year || '')) : ''"></span>
                    </h3>
                    <p class="mt-0.5 text-xs text-gray-300 tabular-nums">
                        <span x-text="selectedYtdVesselMonth?.count ?? 0"></span> kapal melapor
                        <template x-if="selectedYtdVesselMonth && selectedYtdVesselMonth.prev_month_short">
                            <span>
                                · <span x-text="formatYtdVesselDiffLabel(selectedYtdVesselMonth)"></span>
                            </span>
                        </template>
                    </p>
                </div>
                <button type="button" @click="closeYtdVesselModal()"
                        class="text-gray-400 hover:text-white transition-colors p-1 rounded focus:outline-none"
                        aria-label="Tutup modal">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Month Switcher Bar -->
            <div class="bg-gray-50 border-b border-gray-200 px-6 py-2.5 flex flex-wrap items-center gap-1.5">
                <template x-for="(mItem, mIdx) in (ytdChartData?.vessel_details || [])" :key="mItem.ym">
                    <button type="button"
                            @click="selectYtdVesselMonth(mIdx)"
                            :class="ytdVesselMonthIdx === mIdx
                                ? 'bg-brand-600 text-white border-brand-600 font-semibold'
                                : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-100 font-medium'"
                            class="inline-flex items-center gap-1 rounded-md border px-2.5 py-1 text-xs tabular-nums transition-colors">
                        <span x-text="mItem.month_short"></span>
                        <span :class="ytdVesselMonthIdx === mIdx ? 'text-brand-100' : 'text-gray-400'"
                              x-text="'(' + mItem.count + ')'"></span>
                    </button>
                </template>
            </div>

            <!-- Modal Body -->
            <div class="p-5 overflow-y-auto flex-1 bg-white space-y-4">
                <!-- Tabs -->
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
                    <div class="inline-flex flex-wrap items-center rounded-md border border-gray-200 bg-gray-100 p-0.5" role="group">
                        <button type="button"
                                @click="ytdVesselModalTab = 'diff'"
                                :class="ytdVesselModalTab === 'diff'
                                    ? 'bg-white text-gray-900 font-semibold border border-gray-200'
                                    : 'text-gray-600 hover:text-gray-900 font-medium border border-transparent'"
                                class="px-3 py-1 text-xs rounded transition-colors">
                            <span x-text="selectedYtdVesselMonth?.prev_month_short ? ('Selisih vs ' + selectedYtdVesselMonth.prev_month_short) : 'Selisih Bulan'"></span>
                            <template x-if="selectedYtdVesselMonth?.prev_month_short">
                                <span class="ml-1 text-[10px] text-gray-500 tabular-nums"
                                      x-text="'(' + ((selectedYtdVesselMonth.dropped?.length || 0) + (selectedYtdVesselMonth.added?.length || 0)) + ')'"></span>
                            </template>
                        </button>
                        <button type="button"
                                @click="ytdVesselModalTab = 'active'"
                                :class="ytdVesselModalTab === 'active'
                                    ? 'bg-white text-gray-900 font-semibold border border-gray-200'
                                    : 'text-gray-600 hover:text-gray-900 font-medium border border-transparent'"
                                class="px-3 py-1 text-xs rounded transition-colors">
                            Kapal Aktif (<span class="tabular-nums" x-text="selectedYtdVesselMonth?.count ?? 0"></span>)
                        </button>
                        <button type="button"
                                @click="ytdVesselModalTab = 'inactive'"
                                :class="ytdVesselModalTab === 'inactive'
                                    ? 'bg-white text-gray-900 font-semibold border border-gray-200'
                                    : 'text-gray-600 hover:text-gray-900 font-medium border border-transparent'"
                                class="px-3 py-1 text-xs rounded transition-colors">
                            Tidak Melapor (<span class="tabular-nums" x-text="selectedYtdVesselMonth?.inactive_master?.length ?? 0"></span>)
                        </button>
                    </div>

                    <div x-show="ytdVesselModalTab !== 'diff'">
                        <input type="text"
                               x-model="ytdVesselSearch"
                               placeholder="Cari kode / nama kapal..."
                               class="w-48 rounded-md border border-gray-300 px-2.5 py-1 text-xs text-gray-900 placeholder-gray-400 focus:outline-none focus:border-brand-600 focus:ring-1 focus:ring-brand-600">
                    </div>
                </div>

                <!-- Tab 1: Selisih vs Bulan Sebelumnya -->
                <div x-show="ytdVesselModalTab === 'diff'">
                    <template x-if="selectedYtdVesselMonth && !selectedYtdVesselMonth.prev_month_short">
                        <div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-6 text-center text-xs text-gray-500">
                            Bulan pertama pada tahun <span x-text="ytdChartData?.year || ''"></span> — belum ada bulan pembanding sebelumnya di tahun ini.
                            Lihat tab <strong>Kapal Aktif</strong> atau <strong>Tidak Melapor</strong> untuk rincian armada.
                        </div>
                    </template>

                    <template x-if="selectedYtdVesselMonth && selectedYtdVesselMonth.prev_month_short">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <!-- Tidak Aktif dibanding Bulan Sebelumnya -->
                            <div class="rounded-lg border border-rose-200 bg-rose-50 p-3.5">
                                <div class="flex items-center justify-between border-b border-rose-200 pb-2">
                                    <div>
                                        <h4 class="text-xs font-semibold text-rose-800">
                                            Tidak Aktif vs <span x-text="selectedYtdVesselMonth.prev_month_short"></span>
                                        </h4>
                                        <p class="mt-0.5 text-[11px] text-rose-700">
                                            Ada di <span x-text="selectedYtdVesselMonth.prev_month_short"></span>, tidak melapor di <span x-text="selectedYtdVesselMonth.month_short"></span>
                                        </p>
                                    </div>
                                    <span class="rounded-full bg-rose-100 px-2 py-0.5 text-xs font-bold tabular-nums text-rose-800"
                                          x-text="selectedYtdVesselMonth.dropped?.length || 0"></span>
                                </div>

                                <div class="mt-2.5 space-y-1.5 max-h-64 overflow-y-auto">
                                    <template x-if="(selectedYtdVesselMonth.dropped?.length || 0) === 0">
                                        <p class="py-3 text-center text-xs text-gray-500">
                                            Semua kapal dari <span x-text="selectedYtdVesselMonth.prev_month_short"></span> tetap aktif di <span x-text="selectedYtdVesselMonth.month_short"></span>.
                                        </p>
                                    </template>
                                    <template x-for="v in (selectedYtdVesselMonth.dropped || [])" :key="'drop-' + v.id">
                                        <div class="flex items-center justify-between gap-2 rounded-md border border-rose-200 bg-white px-2.5 py-2 text-xs">
                                            <div class="min-w-0">
                                                <div class="font-semibold text-gray-900" x-text="v.id"></div>
                                                <div class="text-[11px] text-gray-500 truncate" x-show="v.name && v.name !== v.id" x-text="v.name"></div>
                                            </div>
                                            <span class="flex-shrink-0 rounded bg-rose-50 px-2 py-0.5 text-[10px] font-medium tabular-nums text-rose-700"
                                                  x-text="selectedYtdVesselMonth.prev_month_short + ': ' + v.prev_days + ' hari'"></span>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <!-- Baru Aktif dibanding Bulan Sebelumnya -->
                            <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3.5">
                                <div class="flex items-center justify-between border-b border-emerald-200 pb-2">
                                    <div>
                                        <h4 class="text-xs font-semibold text-emerald-800">
                                            Baru Aktif vs <span x-text="selectedYtdVesselMonth.prev_month_short"></span>
                                        </h4>
                                        <p class="mt-0.5 text-[11px] text-emerald-700">
                                            Tidak ada di <span x-text="selectedYtdVesselMonth.prev_month_short"></span>, aktif di <span x-text="selectedYtdVesselMonth.month_short"></span>
                                        </p>
                                    </div>
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold tabular-nums text-emerald-800"
                                          x-text="selectedYtdVesselMonth.added?.length || 0"></span>
                                </div>

                                <div class="mt-2.5 space-y-1.5 max-h-64 overflow-y-auto">
                                    <template x-if="(selectedYtdVesselMonth.added?.length || 0) === 0">
                                        <p class="py-3 text-center text-xs text-gray-500">
                                            Tidak ada tambahan kapal baru dibanding <span x-text="selectedYtdVesselMonth.prev_month_short"></span>.
                                        </p>
                                    </template>
                                    <template x-for="v in (selectedYtdVesselMonth.added || [])" :key="'add-' + v.id">
                                        <div class="flex items-center justify-between gap-2 rounded-md border border-emerald-200 bg-white px-2.5 py-2 text-xs">
                                            <div class="min-w-0">
                                                <div class="font-semibold text-gray-900" x-text="v.id"></div>
                                                <div class="text-[11px] text-gray-500 truncate" x-show="v.name && v.name !== v.id" x-text="v.name"></div>
                                            </div>
                                            <span class="flex-shrink-0 rounded bg-emerald-50 px-2 py-0.5 text-[10px] font-medium tabular-nums text-emerald-700"
                                                  x-text="selectedYtdVesselMonth.month_short + ': ' + v.days + ' hari'"></span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Tab 2: Daftar Kapal Aktif Bulan Ini -->
                <div x-show="ytdVesselModalTab === 'active'">
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 max-h-64 overflow-y-auto">
                        <template x-for="v in getFilteredYtdActiveVessels()" :key="'act-' + v.id">
                            <div class="flex items-center justify-between gap-2 rounded-md border border-gray-200 bg-slate-50/70 px-3 py-2 text-xs">
                                <div class="min-w-0">
                                    <div class="font-semibold text-gray-900" x-text="v.id"></div>
                                    <div class="text-[11px] text-gray-500 truncate" x-show="v.name && v.name !== v.id" x-text="v.name"></div>
                                </div>
                                <span class="flex-shrink-0 rounded bg-white border border-gray-200 px-2 py-0.5 text-[10px] font-medium tabular-nums text-slate-600"
                                      x-text="v.days + ' hari'"></span>
                            </div>
                        </template>
                    </div>
                    <p x-show="getFilteredYtdActiveVessels().length === 0" class="py-6 text-center text-xs text-gray-500">
                        Tidak ada kapal yang cocok dengan pencarian.
                    </p>
                </div>

                <!-- Tab 3: Tidak Melapor (Master Armada) -->
                <div x-show="ytdVesselModalTab === 'inactive'">
                    <p class="mb-3 text-xs text-gray-500">
                        Kapal yang terdaftar di master armada namun tidak memiliki catatan laporan konsumsi pada bulan <span class="font-medium text-gray-700" x-text="selectedYtdVesselMonth?.month_full || ''"></span>.
                    </p>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 max-h-64 overflow-y-auto">
                        <template x-for="v in getFilteredYtdInactiveVessels()" :key="'inact-' + v.id">
                            <div class="flex items-center justify-between gap-2 rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-xs">
                                <div class="min-w-0">
                                    <div class="font-semibold text-gray-900" x-text="v.id"></div>
                                    <div class="text-[11px] text-gray-500 truncate" x-show="v.name && v.name !== v.id" x-text="v.name"></div>
                                </div>
                                <span class="flex-shrink-0 rounded bg-gray-100 px-2 py-0.5 text-[10px] font-medium text-gray-500">0 laporan</span>
                            </div>
                        </template>
                    </div>
                    <p x-show="getFilteredYtdInactiveVessels().length === 0" class="py-6 text-center text-xs text-gray-500">
                        Tidak ada kapal yang cocok atau seluruh kapal master sudah melapor.
                    </p>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="bg-gray-50 px-6 py-3 border-t border-gray-200 flex items-center justify-between">
                <span class="text-[11px] text-gray-500">Data diambil dari laporan harian (At Sea &amp; In Port) yang tersinkron.</span>
                <button type="button" @click="closeYtdVesselModal()"
                        class="px-4 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-100 transition-colors">
                    Tutup
                </button>
            </div>
        </div>
    </div>
