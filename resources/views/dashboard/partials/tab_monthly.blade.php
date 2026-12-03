            <!-- Top Dashboard Overview Grid: Left (MFO & HSD Doughnuts) vs Right (YTD & Top 5 Vessel) -->
            <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <!-- SISI KIRI: Doughnut MFO & HSD Bersebelahan -->
                <div class="grid h-full grid-cols-1 gap-4 sm:grid-cols-2">
                    <!-- Kolom MFO -->
                    <div class="flex h-full flex-col gap-4">
                        <!-- Total Konsumsi MFO Card -->
                        <div class="rounded-lg border border-gray-200 border-l-4 border-l-amber-500 bg-amber-50/40 p-4">
                            <p class="text-xs font-medium text-amber-800">Total Konsumsi MFO</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900">
                                <span x-text="formatNumber(mainSummary.total_mfo)"></span>
                                <span class="text-sm font-semibold text-slate-500">L</span>
                            </p>
                            <p class="mt-1 text-xs text-slate-500 tabular-nums">
                                {{ $consumptions->count() }} kapal aktif · {{ $reportMonthLabel }}
                            </p>
                        </div>

                        <!-- Doughnut MFO Box -->
                        <div class="flex flex-1 flex-col justify-between rounded-lg border border-gray-200 bg-white p-4">
                            <div class="w-full border-b border-gray-100 pb-2">
                                <h4 class="text-sm font-semibold text-gray-900">Proporsi MFO</h4>
                                <p class="mt-1 text-xs text-gray-500">Komposisi pemakaian {{ $reportMonthLabel }}</p>
                            </div>

                            <!-- Skeleton / Chart -->
                            <div class="my-4 flex flex-shrink-0 items-center justify-center">
                                <div x-show="!chartsReady" class="h-44 w-44 rounded-full border-8 border-gray-200 bg-gray-100 animate-pulse"></div>
                                <div x-show="chartsReady" class="relative h-44 w-44 flex items-center justify-center">
                                    <canvas id="mainMfoChart"></canvas>
                                </div>
                            </div>

                            <!-- Tabel Detail Breakdown MFO -->
                            <div class="w-full overflow-x-auto border-t border-gray-100 pt-2">
                                <table class="w-full text-xs">
                                    <thead>
                                        <tr class="border-b border-gray-100 text-[11px] text-gray-400">
                                            <th class="pb-2 text-left font-medium">Komponen</th>
                                            <th class="pb-2 text-right font-medium">Konsumsi</th>
                                            <th class="pb-2 text-right font-medium">Porsi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 text-gray-700">
                                        <tr>
                                            <td class="py-2 flex items-center gap-2 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#F59E0B] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">Boiler</span>
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.mfo_breakdown.boiler)"></span> L
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-amber-600 whitespace-nowrap" x-text="getPercentage(mainSummary.mfo_breakdown.boiler, mainSummary.total_mfo)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-2 flex items-center gap-2 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#2563EB] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">ME</span>
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.mfo_breakdown.me)"></span> L
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-blue-600 whitespace-nowrap" x-text="getPercentage(mainSummary.mfo_breakdown.me, mainSummary.total_mfo)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-2 flex items-center gap-2 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#10B981] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">AE</span>
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.mfo_breakdown.ae)"></span> L
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-emerald-600 whitespace-nowrap" x-text="getPercentage(mainSummary.mfo_breakdown.ae, mainSummary.total_mfo)"></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Kolom HSD -->
                    <div class="flex h-full flex-col gap-4">
                        <!-- Total Konsumsi HSD Card -->
                        <div class="rounded-lg border border-gray-200 border-l-4 border-l-sky-600 bg-sky-50/40 p-4">
                            <p class="text-xs font-medium text-sky-800">Total Konsumsi HSD</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900">
                                <span x-text="formatNumber(mainSummary.total_hsd)"></span>
                                <span class="text-sm font-semibold text-slate-500">L</span>
                            </p>
                            <p class="mt-1 text-xs text-slate-500 tabular-nums">
                                {{ $consumptions->count() }} kapal aktif · {{ $reportMonthLabel }}
                            </p>
                        </div>

                        <!-- Doughnut HSD Box -->
                        <div class="flex flex-1 flex-col justify-between rounded-lg border border-gray-200 bg-white p-4">
                            <div class="w-full border-b border-gray-100 pb-2">
                                <h4 class="text-sm font-semibold text-gray-900">Proporsi HSD</h4>
                                <p class="mt-1 text-xs text-gray-500">Komposisi pemakaian {{ $reportMonthLabel }}</p>
                            </div>

                            <!-- Skeleton / Chart -->
                            <div class="my-4 flex flex-shrink-0 items-center justify-center">
                                <div x-show="!chartsReady" class="h-44 w-44 rounded-full border-8 border-gray-200 bg-gray-100 animate-pulse"></div>
                                <div x-show="chartsReady" class="relative h-44 w-44 flex items-center justify-center">
                                    <canvas id="mainHsdChart"></canvas>
                                </div>
                            </div>

                            <!-- Tabel Detail Breakdown HSD -->
                            <div class="w-full overflow-x-auto border-t border-gray-100 pt-2">
                                <table class="w-full text-xs">
                                    <thead>
                                        <tr class="border-b border-gray-100 text-[11px] text-gray-400">
                                            <th class="pb-2 text-left font-medium">Komponen</th>
                                            <th class="pb-2 text-right font-medium">Konsumsi</th>
                                            <th class="pb-2 text-right font-medium">Porsi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-50 text-gray-700">
                                        <tr>
                                            <td class="py-2 flex items-center gap-2 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#EA580C] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">Boiler</span>
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.boiler)"></span> L
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-orange-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.boiler, mainSummary.total_hsd)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-2 flex items-center gap-2 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#2563EB] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">ME</span>
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.me)"></span> L
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-blue-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.me, mainSummary.total_hsd)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-2 flex items-center gap-2 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#10B981] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">AE</span>
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.ae)"></span> L
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-emerald-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.ae, mainSummary.total_hsd)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-2 flex items-center gap-2 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#7C3AED] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">Genset</span>
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.genset)"></span> L
                                            </td>
                                            <td class="py-2 text-right font-semibold tabular-nums text-purple-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.genset, mainSummary.total_hsd)"></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SISI KANAN: Bar Chart YTD & Top 5 Vessel Horizontal Bar Chart -->
                <div class="flex h-full flex-col gap-4">
                    <!-- Card 1: YTD Bar Chart -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4">
                        <div class="flex flex-wrap items-start justify-between gap-2 border-b border-gray-100 pb-3">
                            <div>
                                <h4 class="text-sm font-semibold text-gray-900">Tren Konsumsi {{ $reportYear }}</h4>
                                <p class="mt-1 text-xs text-gray-500 tabular-nums">
                                    Januari – {{ $reportMonthLabel }} ·
                                    <button type="button"
                                            @click="openYtdVesselModal()"
                                            class="font-medium text-brand-600 hover:underline focus:outline-none">
                                        <span x-text="getCurrentMonthVesselCount()"></span> kapal aktif
                                    </button><span x-show="getCurrentMonthCutoffLabel()" x-text="' (' + getCurrentMonthCutoffLabel() + ')'"></span>
                                </p>
                            </div>
                            <div class="flex items-center gap-4 text-xs pt-0.5">
                                <template x-if="ytdMetric === 'all'">
                                    <div class="flex items-center gap-4">
                                        <span class="inline-flex items-center gap-2 text-slate-600">
                                            <span class="h-2.5 w-2.5 rounded-sm bg-[#F59E0B]"></span> MFO
                                        </span>
                                        <span class="inline-flex items-center gap-2 text-slate-600">
                                            <span class="h-2.5 w-2.5 rounded-sm bg-[#0284C7]"></span> HSD
                                        </span>
                                    </div>
                                </template>
                                <template x-if="ytdMetric !== 'all'">
                                    <span class="inline-flex items-center gap-2 text-gray-700 font-medium">
                                        <span class="h-2.5 w-2.5 rounded-sm" :style="{ backgroundColor: getYtdMetricConfig(ytdMetric).color }"></span>
                                        <span x-text="getYtdMetricConfig(ytdMetric).label + ' (' + getYtdMetricConfig(ytdMetric).unit + ')'"></span>
                                    </span>
                                </template>
                            </div>
                        </div>

                        <!-- Hierarki Filter Metrik YTD: Segmented Utama + Dropdown Detail & Rata-rata -->
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2" @click.outside="ytdOpenMenu = null">
                            <!-- Utama: Segmented Control -->
                            <div class="inline-flex items-center rounded-md border border-gray-200 bg-gray-100 p-0.5" role="group" aria-label="Metrik Utama">
                                <template x-for="mOpt in ytdPrimaryMetrics" :key="mOpt.key">
                                    <button type="button"
                                            @click="setYtdMetric(mOpt.key)"
                                            :class="ytdMetric === mOpt.key
                                                ? 'bg-white text-gray-900 font-semibold border border-gray-200'
                                                : 'text-gray-600 hover:text-gray-900 font-medium border border-transparent'"
                                            class="px-3 py-1 text-xs rounded transition-colors"
                                            x-text="mOpt.label">
                                    </button>
                                </template>
                            </div>

                            <!-- Sekunder: Dropdown Detail & Rata-rata -->
                            <div class="flex flex-wrap items-center gap-2">
                                <!-- Dropdown Detail Komponen -->
                                <div class="relative">
                                    <button type="button"
                                            @click="ytdOpenMenu = (ytdOpenMenu === 'detail' ? null : 'detail')"
                                            :class="isYtdDetailActive()
                                                ? 'border-brand-600 bg-brand-600 text-white font-semibold'
                                                : 'border-gray-200 bg-white text-slate-700 hover:bg-gray-50 font-medium'"
                                            class="inline-flex items-center gap-2 rounded-md border px-3 py-1.5 text-xs transition-colors">
                                        <span x-text="isYtdDetailActive() ? 'Detail: ' + getYtdMetricConfig(ytdMetric).label : 'Detail Komponen'"></span>
                                        <i class="fas fa-chevron-down text-[10px] opacity-75"></i>
                                    </button>

                                    <div x-show="ytdOpenMenu === 'detail'" x-cloak x-transition.duration.100ms
                                         class="absolute right-0 z-30 mt-1 w-48 rounded-md border border-gray-200 bg-white py-1">
                                        <div x-show="ytdFuelScope !== 'hsd'">
                                            <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Komponen MFO</div>
                                            <template x-for="opt in ytdDetailMfoMetrics" :key="opt.key">
                                                <button type="button"
                                                        @click="setYtdMetric(opt.key); ytdOpenMenu = null"
                                                        :class="ytdMetric === opt.key ? 'bg-brand-50 text-brand-700 font-semibold' : 'text-slate-700 hover:bg-gray-50'"
                                                        class="flex w-full items-center justify-between px-3 py-1.5 text-left text-xs transition-colors">
                                                    <span x-text="opt.label"></span>
                                                    <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: opt.color }"></span>
                                                </button>
                                            </template>
                                        </div>
                                        <div x-show="ytdFuelScope === 'all'" class="my-1 border-t border-gray-100"></div>
                                        <div x-show="ytdFuelScope !== 'mfo'">
                                            <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Komponen HSD</div>
                                            <template x-for="opt in ytdDetailHsdMetrics" :key="opt.key">
                                                <button type="button"
                                                        @click="setYtdMetric(opt.key); ytdOpenMenu = null"
                                                        :class="ytdMetric === opt.key ? 'bg-brand-50 text-brand-700 font-semibold' : 'text-slate-700 hover:bg-gray-50'"
                                                        class="flex w-full items-center justify-between px-3 py-1.5 text-left text-xs transition-colors">
                                                    <span x-text="opt.label"></span>
                                                    <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: opt.color }"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </div>
                                </div>

                                <!-- Dropdown Rata-rata Efisiensi -->
                                <div class="relative" x-show="ytdFuelScope === 'all'">
                                    <button type="button"
                                            @click="ytdOpenMenu = (ytdOpenMenu === 'avg' ? null : 'avg')"
                                            :class="isYtdRateActive()
                                                ? 'border-brand-600 bg-brand-600 text-white font-semibold'
                                                : 'border-gray-200 bg-white text-slate-700 hover:bg-gray-50 font-medium'"
                                            class="inline-flex items-center gap-2 rounded-md border px-3 py-1.5 text-xs transition-colors">
                                        <span x-text="isYtdRateActive() ? getYtdMetricConfig(ytdMetric).label : 'Rata-rata'"></span>
                                        <i class="fas fa-chevron-down text-[10px] opacity-75"></i>
                                    </button>

                                    <div x-show="ytdOpenMenu === 'avg'" x-cloak x-transition.duration.100ms
                                         class="absolute right-0 z-30 mt-1 w-48 rounded-md border border-gray-200 bg-white py-1">
                                        <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Efisiensi Armada</div>
                                        <template x-for="opt in ytdRateMetrics" :key="opt.key">
                                            <button type="button"
                                                    @click="setYtdMetric(opt.key); ytdOpenMenu = null"
                                                    :class="ytdMetric === opt.key ? 'bg-brand-50 text-brand-700 font-semibold' : 'text-slate-700 hover:bg-gray-50'"
                                                    class="flex w-full items-center justify-between px-3 py-1.5 text-left text-xs transition-colors">
                                                <span x-text="opt.label"></span>
                                                <span class="text-[10px] text-gray-400" x-text="opt.unit"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Chart / Skeleton / Empty State -->
                        <div class="mt-4">
                            <div x-show="!chartsReady" class="h-52 w-full rounded-md bg-gray-100 animate-pulse"></div>
                            <div x-show="chartsReady && !hasYtdChartData()"
                                 class="flex h-52 items-center justify-center rounded-md border border-dashed border-gray-300 bg-gray-50 p-4 text-center text-xs text-gray-500">
                                Belum ada data tren konsumsi untuk tahun {{ $reportYear }}.
                            </div>
                            <div x-show="chartsReady && hasYtdChartData()" class="relative h-52 w-full">
                                <canvas id="mainYtdBarChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Card 2: Top 5 Vessel Horizontal Bar Chart -->
                    <div class="flex-1 rounded-lg border border-gray-200 bg-white p-4 hover:border-gray-300 transition-colors cursor-pointer"
                         @click="openAllVesselsModal()">
                        <div class="flex flex-wrap items-start justify-between gap-2 border-b border-gray-100 pb-3">
                            <div>
                                <h4 class="text-sm font-semibold text-gray-900">Top 5 Vessel</h4>
                                <p class="mt-1 text-xs text-gray-500">
                                    <span x-text="getTopVesselMetricConfig(topVesselFuel).subtitle"></span> {{ $reportMonthLabel }} · Klik untuk semua kapal
                                </p>
                            </div>
                            <!-- Toggle Button MFO / HSD + Dropdown Rata-rata -->
                            <div class="flex flex-wrap items-center gap-2" @click.stop @click.outside="topVesselMenuOpen = false">
                                <div class="inline-flex rounded-md border border-gray-200 bg-gray-100 p-0.5" role="group">
                                    <button type="button"
                                            @click.stop="setTopVesselFuel('mfo')"
                                            :class="topVesselFuel === 'mfo' ? 'bg-amber-500 text-white font-semibold' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                            class="px-3 py-1 text-xs rounded transition-colors">
                                        MFO
                                    </button>
                                    <button type="button"
                                            @click.stop="setTopVesselFuel('hsd')"
                                            :class="topVesselFuel === 'hsd' ? 'bg-sky-600 text-white font-semibold' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                            class="px-3 py-1 text-xs rounded transition-colors">
                                        HSD
                                    </button>
                                </div>

                                <div class="relative">
                                    <button type="button"
                                            @click.stop="topVesselMenuOpen = !topVesselMenuOpen"
                                            :class="isTopVesselRateActive()
                                                ? 'border-brand-600 bg-brand-600 text-white font-semibold'
                                                : 'border-gray-200 bg-white text-slate-700 hover:bg-gray-50 font-medium'"
                                            class="inline-flex items-center gap-2 rounded-md border px-3 py-1.5 text-xs transition-colors">
                                        <span x-text="isTopVesselRateActive() ? getTopVesselMetricConfig(topVesselFuel).label : 'Rata-rata'"></span>
                                        <i class="fas fa-chevron-down text-[10px] opacity-75"></i>
                                    </button>

                                    <div x-show="topVesselMenuOpen" x-cloak x-transition.duration.100ms
                                         class="absolute right-0 z-30 mt-1 w-48 rounded-md border border-gray-200 bg-white py-1">
                                        <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Rata-rata Efisiensi</div>
                                        <template x-for="opt in topVesselRateMetrics" :key="opt.key">
                                            <button type="button"
                                                    @click.stop="setTopVesselFuel(opt.key)"
                                                    :class="topVesselFuel === opt.key ? 'bg-brand-50 text-brand-700 font-semibold' : 'text-slate-700 hover:bg-gray-50'"
                                                    class="flex w-full items-center justify-between px-3 py-1.5 text-left text-xs transition-colors">
                                                <span x-text="opt.label"></span>
                                                <span class="text-[10px] text-gray-400" x-text="opt.unit"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mt-4">
                            <div x-show="!chartsReady" class="h-44 w-full rounded-md bg-gray-100 animate-pulse"></div>
                            <div x-show="chartsReady && !hasTopVesselData()"
                                 class="flex h-44 items-center justify-center rounded-md border border-dashed border-gray-300 bg-gray-50 p-4 text-center text-xs text-gray-500">
                                Belum ada data konsumsi kapal pada bulan {{ $reportMonthLabel }}.
                            </div>
                            <div x-show="chartsReady && hasTopVesselData()" class="relative h-44 w-full">
                                <canvas id="mainTopVesselChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div>
                <div class="mt-6 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-gray-900">Rincian Konsumsi per Kapal</h2>
                        <p class="mt-1 text-xs text-gray-500 tabular-nums">
                            {{ $reportMonthLabel }} · {{ $consumptions->count() }} kapal tercatat
                            @if($lastSyncedAt)
                                · Sinkronisasi terakhir {{ $lastSyncedAt->format('d M Y H:i') }} WIB
                            @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="text" x-model="search" placeholder="Cari Vessel ID atau nama..." class="w-60 border border-gray-300 rounded-md px-3 py-2 text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-1 focus:ring-brand-600 focus:border-brand-600">
                    </div>
                </div>

                @if($consumptions->isEmpty())
                    <div class="mt-4 rounded-lg border border-dashed border-gray-300 bg-gray-50 p-8 text-center">
                        <p class="text-sm font-medium text-gray-600">Belum ada data konsumsi untuk bulan {{ $reportMonthLabel }}.</p>
                        <p class="mt-1 text-xs text-gray-500">Pilih bulan laporan lain atau lakukan sinkronisasi data harian.</p>
                    </div>
                @else
                    <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">
                                <tr>
                                    <th scope="col" class="whitespace-nowrap px-4 py-3">Kapal</th>
                                    @foreach($columns as $label)
                                        <th scope="col" class="whitespace-nowrap px-4 py-3 text-right">{{ $label }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white text-gray-700">
                                @foreach($consumptions as $consumption)
                                    @php
                                        $vKey = strtoupper(trim((string) $consumption->vessel_id));
                                        $vName = $vesselNames[$vKey] ?? '';
                                        $searchHaystack = strtolower($consumption->vessel_id . ' ' . $vName);
                                    @endphp
                                    <tr x-show="search === '' || '{{ addslashes($searchHaystack) }}'.includes(search.toLowerCase())" class="hover:bg-gray-50 transition-colors">
                                        <td class="whitespace-nowrap px-4 py-3 cursor-pointer group"
                                            @click="openDailyModal('{{ $consumption->vessel_id }}')">
                                            <div class="font-semibold text-gray-900 group-hover:text-brand-700 group-hover:underline">{{ $consumption->vessel_id }}</div>
                                            @if($vName && strtoupper($vName) !== $vKey)
                                                <div class="text-xs text-gray-500">{{ $vName }}</div>
                                            @endif
                                        </td>
                                        @foreach($columns as $column => $label)
                                            <td id="cell-{{ $consumption->vessel_id }}-{{ $column }}"
                                                @click="openDailyModal('{{ $consumption->vessel_id }}')"
                                                class="whitespace-nowrap px-4 py-3 text-right tabular-nums cursor-pointer hover:bg-brand-50 hover:text-brand-700 font-medium transition-colors">
                                                <span x-text="formatNumber(@js($consumption->{$column}))"></span>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-brand-50/70 font-semibold text-gray-800 border-t border-brand-200">
                                <tr>
                                    <th scope="row" class="whitespace-nowrap px-4 py-3 text-left">Total</th>
                                    @foreach($columns as $column => $label)
                                        <td id="footer-total-{{ $column }}" class="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                            <span x-text="formatNumber(@js($totalConsumption[$column]))"></span>
                                        </td>
                                    @endforeach
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>
