                <!-- Empty State jika belum ada tipe sister -->
                <div x-show="!sisterData?.types || sisterData.types.length === 0"
                     class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-8 text-center text-gray-500">
                    <p class="text-sm font-medium text-gray-600">Data pengelompokan Tipe Sister Ship belum tersedia.</p>
                </div>

                <div x-show="sisterData?.types && sisterData.types.length > 0" class="space-y-6">
                    <!-- 1. KPI Summary Cards Sister Ship -->
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-lg border border-gray-200 border-l-4 border-l-slate-700 bg-white p-4">
                            <p class="text-xs font-medium text-gray-500">Kelompok Sister Ship Aktif</p>
                            <div class="mt-1 flex items-baseline gap-2">
                                <span class="text-2xl font-bold text-gray-900 tabular-nums"
                                      x-text="(sisterData.kpi?.active_sister_types || 0) + ' / ' + (sisterData.kpi?.total_sister_types || 0)"></span>
                                <span class="text-xs font-medium text-gray-500">tipe</span>
                            </div>
                            <p class="mt-1 text-xs text-gray-500 tabular-nums">
                                <span class="font-semibold text-gray-700" x-text="sisterData.kpi?.active_sister_vessels || 0"></span> dari
                                <span class="font-semibold text-gray-700" x-text="sisterData.kpi?.total_sister_vessels || 0"></span> kapal tercatat
                            </p>
                        </div>

                        <div class="rounded-lg border border-gray-200 border-l-4 border-l-amber-500 bg-white p-4">
                            <p class="text-xs font-medium text-gray-500">Total MFO Sister Ship</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums text-gray-900">
                                <span x-text="formatNumber(sisterData.kpi?.sister_total_mfo || 0)"></span>
                                <span class="text-sm font-semibold text-gray-500">L</span>
                            </p>
                            <p class="mt-1 text-xs text-gray-500 truncate tabular-nums">
                                Non-sister: <span class="font-semibold text-gray-700" x-text="formatNumber(sisterData.kpi?.non_sister_total_mfo || 0)"></span> L
                            </p>
                        </div>

                        <div class="rounded-lg border border-gray-200 border-l-4 border-l-sky-600 bg-white p-4">
                            <p class="text-xs font-medium text-gray-500">Total HSD Sister Ship</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums text-gray-900">
                                <span x-text="formatNumber(sisterData.kpi?.sister_total_hsd || 0)"></span>
                                <span class="text-sm font-semibold text-gray-500">L</span>
                            </p>
                            <p class="mt-1 text-xs text-gray-500 truncate tabular-nums">
                                Non-sister: <span class="font-semibold text-gray-700" x-text="formatNumber(sisterData.kpi?.non_sister_total_hsd || 0)"></span> L
                            </p>
                        </div>

                        <div class="rounded-lg border border-gray-200 border-l-4 border-l-slate-400 bg-white p-4 flex flex-col justify-between">
                            <div>
                                <p class="text-xs font-medium text-gray-500">Sorotan Tipe Sister</p>
                                <template x-if="sisterData.kpi?.best_lnm_type">
                                    <div class="mt-1 flex items-center justify-between gap-2">
                                        <span class="text-xs text-gray-500">L/NM Terbaik:</span>
                                        <button type="button"
                                                @click="selectSisterType(sisterData.kpi.best_lnm_type.id)"
                                                class="text-xs font-semibold text-gray-900 hover:text-brand-700 hover:underline tabular-nums">
                                            <span x-text="sisterData.kpi.best_lnm_type.name"></span>
                                            (<span x-text="formatNumber(sisterData.kpi.best_lnm_type.avg_l_nm)"></span> L/NM)
                                        </button>
                                    </div>
                                </template>
                                <template x-if="!sisterData.kpi?.best_lnm_type">
                                    <p class="mt-1 text-xs text-gray-500">Belum ada data L/NM bulan ini</p>
                                </template>
                            </div>
                            <template x-if="sisterData.kpi?.highest_mfo_type">
                                <div class="mt-2 pt-2 border-t border-gray-100 flex items-center justify-between gap-2">
                                    <span class="text-xs text-gray-500">Avg MFO Tertinggi:</span>
                                    <button type="button"
                                            @click="selectSisterType(sisterData.kpi.highest_mfo_type.id)"
                                            class="text-xs font-semibold text-gray-900 hover:text-brand-700 hover:underline tabular-nums">
                                        <span x-text="sisterData.kpi.highest_mfo_type.name"></span>
                                        (<span x-text="formatNumber(sisterData.kpi.highest_mfo_type.avg_mfo)"></span> L/kapal)
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- 2. CARD PILIH TIPE SISTER SHIP -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2"
                             :class="sisterSelectorExpanded ? 'border-b border-gray-200 pb-3 mb-3' : ''">
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button"
                                        @click="sisterSelectorExpanded = !sisterSelectorExpanded"
                                        class="inline-flex items-center gap-2 text-left group focus:outline-none">
                                    <h3 class="text-sm font-semibold text-gray-900 group-hover:text-brand-700 transition-colors">
                                        Pilih Tipe Sister Ship
                                    </h3>
                                </button>

                                <template x-if="selectedSisterType">
                                    <div class="inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs"
                                         :class="selectedSisterType.is_non_sister
                                             ? 'border-gray-300 bg-gray-100 text-gray-800'
                                             : 'border-brand-200 bg-brand-50 text-brand-800'">
                                        <span class="font-semibold" x-text="selectedSisterType.name"></span>
                                        <span class="text-[11px] opacity-80" x-text="'(' + selectedSisterType.vessel_count + ' kapal)'"></span>
                                    </div>
                                </template>

                                <!-- Ringkasan kode kapal saat di-collapse -->
                                <template x-if="!sisterSelectorExpanded && selectedSisterType">
                                    <div class="hidden md:flex flex-wrap items-center gap-1">
                                        <template x-for="v in selectedSisterType.vessels" :key="v.vessel_id">
                                            <span class="px-1.5 py-0.5 rounded border border-gray-200 bg-gray-50 text-[11px] font-semibold text-gray-700 font-mono"
                                                  x-text="v.vessel_id"></span>
                                        </template>
                                    </div>
                                </template>
                            </div>

                            <!-- Search, Filter & Toggle Collapse -->
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-2 flex items-center text-gray-400">
                                        <i class="fas fa-search text-[10px]"></i>
                                    </span>
                                    <input type="text"
                                           x-model="sisterCardSearch"
                                           @input="sisterSelectorExpanded = true"
                                           placeholder="Cari kapal / tipe..."
                                           class="w-40 sm:w-44 rounded-md border border-gray-300 py-1 pl-6 pr-6 text-xs focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                                    <button type="button"
                                            x-show="sisterCardSearch !== ''"
                                            @click="sisterCardSearch = ''"
                                            class="absolute inset-y-0 right-1.5 flex items-center text-gray-400 hover:text-gray-600">
                                        <i class="fas fa-times text-[10px]"></i>
                                    </button>
                                </div>

                                <div x-show="sisterSelectorExpanded"
                                     class="inline-flex rounded-md border border-gray-200 bg-gray-100 p-0.5 font-medium text-[11px]">
                                    <button type="button"
                                            @click="sisterCardCategory = 'all'"
                                            :class="sisterCardCategory === 'all' ? 'bg-white text-gray-900 border border-gray-200 font-semibold' : 'text-gray-600 hover:text-gray-900 border border-transparent'"
                                            class="rounded px-2 py-0.5 transition">
                                        Semua
                                    </button>
                                    <button type="button"
                                            @click="sisterCardCategory = 'sister'"
                                            :class="sisterCardCategory === 'sister' ? 'bg-white text-gray-900 border border-gray-200 font-semibold' : 'text-gray-600 hover:text-gray-900 border border-transparent'"
                                            class="rounded px-2 py-0.5 transition">
                                        Sister
                                    </button>
                                    <button type="button"
                                            @click="sisterCardCategory = 'non-sister'"
                                            :class="sisterCardCategory === 'non-sister' ? 'bg-white text-gray-900 border border-gray-200 font-semibold' : 'text-gray-600 hover:text-gray-900 border border-transparent'"
                                            class="rounded px-2 py-0.5 transition">
                                        Non-Sister
                                    </button>
                                </div>

                                <button type="button"
                                        @click="sisterSelectorExpanded = !sisterSelectorExpanded"
                                        class="inline-flex items-center gap-1 rounded-md border border-gray-200 bg-gray-50 hover:bg-gray-100 px-2 py-1 text-[11px] font-medium text-gray-700 transition">
                                    <span x-text="sisterSelectorExpanded ? 'Sembunyikan' : 'Ganti Tipe'"></span>
                                    <i class="fas text-[10px] text-gray-500 transition-transform duration-150"
                                       :class="sisterSelectorExpanded ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Grid Kartu Tipe Sister (Compact 6 Kolom + Scrollable Max Height) -->
                        <div x-show="sisterSelectorExpanded" x-transition.duration.150ms>
                            <div class="max-h-44 overflow-y-auto pr-1 grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6">
                                <template x-for="sType in getFilteredSisterCards()" :key="sType.id">
                                    <div @click="selectSisterType(sType.id)"
                                         :class="selectedSisterTypeId === sType.id
                                             ? 'border-brand-600 ring-1 ring-brand-200 bg-brand-50/20'
                                             : 'border-gray-200 hover:border-gray-300'"
                                         class="flex flex-col rounded-md bg-white border transition-all duration-150 overflow-hidden cursor-pointer select-none">
                                        <!-- Compact Card Header -->
                                        <div class="px-2 py-1.5 border-b flex items-center justify-between gap-1.5"
                                             :class="selectedSisterTypeId === sType.id
                                                 ? 'bg-brand-50 border-brand-200'
                                                 : (sType.is_non_sister ? 'bg-gray-100 border-gray-200' : 'bg-gray-50 border-gray-200')">
                                            <div class="flex items-center gap-1.5 min-w-0">
                                                <h4 class="font-semibold text-xs truncate"
                                                    :class="selectedSisterTypeId === sType.id ? 'text-brand-900' : 'text-gray-800'"
                                                    x-text="sType.name"></h4>
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold leading-4"
                                                      :class="selectedSisterTypeId === sType.id ? 'bg-brand-100 text-brand-700' : 'bg-gray-200/80 text-gray-700'"
                                                      x-text="sType.vessel_count"></span>
                                            </div>
                                            <i x-show="selectedSisterTypeId === sType.id"
                                               class="fas fa-check-circle text-xs shrink-0 text-brand-600"></i>
                                        </div>

                                        <!-- Compact Card Body: Hanya Kode Kapal dalam Kotak Biasa -->
                                        <div class="p-2 flex flex-wrap gap-1 items-start content-start flex-1">
                                            <template x-for="v in sType.vessels" :key="v.vessel_id">
                                                <div class="px-1.5 py-0.5 rounded border border-gray-200 bg-white text-[11px] font-semibold text-gray-700 font-mono leading-tight">
                                                    <span x-text="v.vessel_id"></span>
                                                </div>
                                            </template>
                                            <template x-if="!sType.vessels || sType.vessels.length === 0">
                                                <span class="text-[11px] text-gray-400 italic">Kosong</span>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div x-show="getFilteredSisterCards().length === 0"
                                 class="rounded-md border border-gray-200 bg-gray-50 p-4 text-center text-xs text-gray-500">
                                Tidak ada tipe atau kode kapal yang cocok dengan pencarian.
                            </div>
                        </div>
                    </div>

                    <!-- 3. ANALISIS DETAIL & TREN PER TIPE SISTER SHIP -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4 space-y-6">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900">Analisis Detail &amp; Tren per Tipe Sister Ship</h3>
                                <p class="mt-1 text-xs text-gray-500">
                                    Kelompok <span class="font-semibold text-gray-800" x-text="selectedSisterType?.name || '-'"></span> · {{ $reportMonthLabel }}
                                </p>
                            </div>
                        </div>

                        <template x-if="selectedSisterType">
                            <div class="space-y-6">
                                <!-- Info Bar Tipe Terpilih -->
                                <div class="rounded-lg bg-slate-50 border border-slate-200 p-4 space-y-3">
                                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                        <div>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <h4 class="text-base font-semibold text-slate-900" x-text="selectedSisterType.name"></h4>
                                                <span x-show="selectedSisterType.is_non_sister"
                                                      class="rounded bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-700 border border-gray-200">
                                                    Kelompok Non-Sister
                                                </span>
                                                <span x-show="!selectedSisterType.is_non_sister"
                                                      class="rounded bg-brand-50 px-2 py-0.5 text-[11px] font-semibold text-brand-800 border border-brand-200">
                                                    Kelompok Sister Ship
                                                </span>
                                                <span class="text-xs text-slate-500">
                                                    &bull; <span class="font-semibold text-slate-700" x-text="selectedSisterType.active_vessel_count"></span> aktif dari
                                                    <span class="font-semibold text-slate-700" x-text="selectedSisterType.vessel_count"></span> kapal ({{ $reportMonthLabel }})
                                                </span>
                                            </div>
                                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                                <span class="text-xs font-medium text-slate-500">Anggota Kapal:</span>
                                                <template x-for="v in selectedSisterType.vessels" :key="v.vessel_id">
                                                    <div :class="v.has_data ? 'bg-white text-slate-800 border-slate-300' : 'bg-gray-100 text-gray-400 border-gray-200'"
                                                         class="inline-flex items-center gap-1.5 rounded border px-2 py-0.5 text-[11px] font-semibold"
                                                         :title="v.vessel_name + (v.has_data ? ' (Aktif)' : ' (Belum ada laporan bulan ini)')">
                                                        <span class="h-1.5 w-1.5 rounded-full" :class="v.has_data ? 'bg-emerald-500' : 'bg-gray-300'"></span>
                                                        <span x-text="v.vessel_id"></span>
                                                        <span class="text-[11px] font-normal text-slate-500 hidden sm:inline" x-text="'(' + v.vessel_name + ')'"></span>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>

                                        <!-- 4 Mini Benchmark Cards BBM Tipe Terpilih -->
                                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 shrink-0">
                                            <div class="rounded-md bg-white border border-gray-200 px-3 py-2 text-right">
                                                <p class="text-[11px] font-medium text-gray-500">Avg ME / hr</p>
                                                <p class="text-xs font-bold text-gray-900 tabular-nums mt-0.5">
                                                    <span x-text="formatNumber(selectedSisterType.averages?.avg_me_per_hour || 0)"></span> L/hr
                                                </p>
                                            </div>
                                            <div class="rounded-md bg-white border border-gray-200 px-3 py-2 text-right">
                                                <p class="text-[11px] font-medium text-gray-500">Avg ME / day</p>
                                                <p class="text-xs font-bold text-gray-900 tabular-nums mt-0.5">
                                                    <span x-text="formatNumber(selectedSisterType.averages?.avg_me_per_day || 0)"></span> L/day
                                                </p>
                                            </div>
                                            <div class="rounded-md bg-white border border-gray-200 px-3 py-2 text-right">
                                                <p class="text-[11px] font-medium text-gray-500">Avg AE / day</p>
                                                <p class="text-xs font-bold text-gray-900 tabular-nums mt-0.5">
                                                    <span x-text="formatNumber(selectedSisterType.averages?.avg_ae_per_day || 0)"></span> L/day
                                                </p>
                                            </div>
                                            <div class="rounded-md bg-white border border-gray-200 px-3 py-2 text-right">
                                                <p class="text-[11px] font-medium text-gray-500">Avg L/NM</p>
                                                <p class="text-xs font-bold text-gray-900 tabular-nums mt-0.5">
                                                    <span x-text="formatNumber(selectedSisterType.averages?.avg_l_nm || 0)"></span> L/NM
                                                </p>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- 3 Mini Benchmark Cards Performa Mesin (Median At Sea) -->
                                    <div class="flex flex-col gap-2 border-t border-gray-200 pt-3 sm:flex-row sm:items-center sm:justify-between">
                                        <span class="text-[11px] font-medium text-gray-500">
                                            Benchmark Performa Mesin (Rata-rata Median At Sea):
                                        </span>
                                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-3 shrink-0">
                                            <div class="rounded-md bg-white border border-gray-200 px-3 py-1.5 flex items-center justify-between gap-3">
                                                <span class="text-[11px] font-medium text-gray-500"
                                                      x-text="selectedSisterType.has_tc2 ? 'T/C 1 / 2 RPM' : 'T/C RPM'"></span>
                                                <span class="text-xs font-bold text-gray-900 tabular-nums"
                                                      x-text="formatSisterTcSummary(selectedSisterType.averages, selectedSisterType.has_tc2)"></span>
                                            </div>
                                            <div class="rounded-md bg-white border border-gray-200 px-3 py-1.5 flex items-center justify-between gap-3">
                                                <span class="text-[11px] font-medium text-gray-500">Scav. Air Press</span>
                                                <span class="text-xs font-bold text-gray-900 tabular-nums"
                                                      x-text="selectedSisterType.averages?.scav_air_press !== null && selectedSisterType.averages?.scav_air_press !== undefined ? formatEngineMetric(selectedSisterType.averages.scav_air_press, 'scav_air_press') + ' bar' : '-'"></span>
                                            </div>
                                            <div class="rounded-md bg-white border border-gray-200 px-3 py-1.5 flex items-center justify-between gap-3">
                                                <span class="text-[11px] font-medium text-gray-500">M/E Exh. Temp</span>
                                                <span class="text-xs font-bold text-gray-900 tabular-nums"
                                                      x-text="formatExhaustRange(selectedSisterType.averages?.exh_me_temp_min, selectedSisterType.averages?.exh_me_temp_max)"></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Grid Visualisasi Detail Tipe: Kiri (Bar Chart Atas-Bawah MFO & HSD per Kapal) vs Kanan (Multi-Line Tren YTD & Bar Chart Komparasi Kapal) -->
                                <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                                    <!-- SISI KIRI (5 Kolom): KPI Card Total MFO & HSD Tipe + Bar Chart Atas-Bawah (Berjejer) per Kapal -->
                                    <div class="lg:col-span-5 flex flex-col gap-4">
                                        <!-- KPI Cards Total MFO & Total HSD per Tipe di Atas Bar Chart -->
                                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div class="rounded-lg border border-gray-200 border-l-4 border-l-amber-500 bg-white p-4">
                                                <p class="text-xs font-medium text-gray-500">
                                                    Total MFO <span x-text="selectedSisterType.name"></span>
                                                </p>
                                                <p class="mt-1 text-xl font-bold tabular-nums text-gray-900">
                                                    <span x-text="formatNumber(selectedSisterType.totals?.total_mfo || 0)"></span>
                                                    <span class="text-sm font-semibold text-gray-500">L</span>
                                                </p>
                                                <p class="text-xs text-gray-500 mt-1 tabular-nums">
                                                    Rata-rata/kapal: <span class="font-semibold text-gray-700" x-text="formatNumber(selectedSisterType.averages?.total_mfo || 0)"></span> L
                                                </p>
                                            </div>

                                            <div class="rounded-lg border border-gray-200 border-l-4 border-l-sky-600 bg-white p-4">
                                                <p class="text-xs font-medium text-gray-500">
                                                    Total HSD <span x-text="selectedSisterType.name"></span>
                                                </p>
                                                <p class="mt-1 text-xl font-bold tabular-nums text-gray-900">
                                                    <span x-text="formatNumber(selectedSisterType.totals?.total_hsd || 0)"></span>
                                                    <span class="text-sm font-semibold text-gray-500">L</span>
                                                </p>
                                                <p class="text-xs text-gray-500 mt-1 tabular-nums">
                                                    Rata-rata/kapal: <span class="font-semibold text-gray-700" x-text="formatNumber(selectedSisterType.averages?.total_hsd || 0)"></span> L
                                                </p>
                                            </div>
                                        </div>

                                        <!-- ATAS: Bar Chart (Berjejer) Konsumsi MFO per Kapal -->
                                        <div class="flex flex-1 flex-col justify-between rounded-lg border border-gray-200 bg-white p-4">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                                <div class="flex items-center gap-2">
                                                    <span class="h-2.5 w-2.5 rounded-sm bg-amber-500"></span>
                                                    <h5 class="text-sm font-semibold text-gray-900">
                                                        Konsumsi MFO per Kapal — <span x-text="selectedSisterType.name"></span>
                                                    </h5>
                                                </div>
                                                <div class="flex flex-wrap items-center gap-3 text-xs">
                                                    <span class="inline-flex items-center gap-1.5 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#2563EB]"></span> ME
                                                    </span>
                                                    <span class="inline-flex items-center gap-1.5 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#10B981]"></span> AE
                                                    </span>
                                                    <span class="inline-flex items-center gap-1.5 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#F59E0B]"></span> Boiler
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="relative mt-4 h-44 w-full">
                                                <canvas id="sisterTypeMfoChart"></canvas>
                                            </div>
                                        </div>

                                        <!-- BAWAH: Bar Chart (Berjejer) Konsumsi HSD per Kapal -->
                                        <div class="flex flex-1 flex-col justify-between rounded-lg border border-gray-200 bg-white p-4">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                                <div class="flex items-center gap-2">
                                                    <span class="h-2.5 w-2.5 rounded-sm bg-sky-600"></span>
                                                    <h5 class="text-sm font-semibold text-gray-900">
                                                        Konsumsi HSD per Kapal — <span x-text="selectedSisterType.name"></span>
                                                    </h5>
                                                </div>
                                                <div class="flex flex-wrap items-center gap-3 text-xs">
                                                    <span class="inline-flex items-center gap-1.5 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#2563EB]"></span> ME
                                                    </span>
                                                    <span class="inline-flex items-center gap-1.5 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#10B981]"></span> AE
                                                    </span>
                                                    <span class="inline-flex items-center gap-1.5 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#EA580C]"></span> Boiler
                                                    </span>
                                                    <span class="inline-flex items-center gap-1.5 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#7C3AED]"></span> Genset
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="relative mt-4 h-44 w-full">
                                                <canvas id="sisterTypeHsdChart"></canvas>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- SISI KANAN (7 Kolom): Multi-Line Tren YTD per Kapal & Bar Chart Komparasi Kapal Bulan Ini -->
                                    <div class="lg:col-span-7 flex flex-col gap-4">
                                        <!-- Filter Metrik untuk Grafik Detail Tipe (Hierarki: Segmented Utama + Dropdown Detail & Rata-rata) -->
                                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 bg-white px-4 py-2.5"
                                             @click.outside="sisterOpenMenu = null">
                                            <!-- Utama: Segmented Control -->
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-medium text-gray-500">Metrik:</span>
                                                <div class="inline-flex items-center rounded-md border border-gray-200 bg-gray-100 p-0.5" role="group" aria-label="Metrik Utama Sister">
                                                    <template x-for="mOpt in sisterPrimaryMetrics" :key="mOpt.key">
                                                        <button type="button"
                                                                @click="setSisterDetailMetric(mOpt.key); sisterOpenMenu = null"
                                                                :class="sisterDetailMetric === mOpt.key
                                                                    ? 'bg-white text-gray-900 font-semibold border border-gray-200'
                                                                    : 'text-gray-600 hover:text-gray-900 font-medium border border-transparent'"
                                                                class="px-3 py-1 text-xs rounded transition-colors"
                                                                x-text="mOpt.label">
                                                        </button>
                                                    </template>
                                                </div>
                                            </div>

                                            <!-- Sekunder: Dropdown Detail & Rata-rata -->
                                            <div class="flex flex-wrap items-center gap-2">
                                                <!-- Dropdown Detail Komponen -->
                                                <div class="relative">
                                                    <button type="button"
                                                            @click="sisterOpenMenu = (sisterOpenMenu === 'detail' ? null : 'detail')"
                                                            :class="isSisterDetailActive()
                                                                ? 'border-brand-600 bg-brand-600 text-white font-semibold'
                                                                : 'border-gray-200 bg-white text-slate-700 hover:bg-gray-50 font-medium'"
                                                            class="inline-flex items-center gap-2 rounded-md border px-3 py-1.5 text-xs transition-colors">
                                                        <span x-text="isSisterDetailActive() ? 'Detail: ' + getMetricLabel(sisterDetailMetric) : 'Detail Komponen'"></span>
                                                        <i class="fas fa-chevron-down text-[10px] opacity-75"></i>
                                                    </button>

                                                    <div x-show="sisterOpenMenu === 'detail'" x-cloak x-transition.duration.100ms
                                                         class="absolute right-0 z-30 mt-1 w-44 rounded-md border border-gray-200 bg-white py-1">
                                                        <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Komponen MFO</div>
                                                        <template x-for="opt in sisterDetailMfoMetrics" :key="opt.key">
                                                            <button type="button"
                                                                    @click="setSisterDetailMetric(opt.key); sisterOpenMenu = null"
                                                                    :class="sisterDetailMetric === opt.key ? 'bg-brand-50 text-brand-700 font-semibold' : 'text-slate-700 hover:bg-gray-50'"
                                                                    class="flex w-full items-center justify-between px-3 py-1.5 text-left text-xs transition-colors">
                                                                <span x-text="opt.label"></span>
                                                                <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: opt.color }"></span>
                                                            </button>
                                                        </template>
                                                        <div class="my-1 border-t border-gray-100"></div>
                                                        <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Komponen HSD</div>
                                                        <template x-for="opt in sisterDetailHsdMetrics" :key="opt.key">
                                                            <button type="button"
                                                                    @click="setSisterDetailMetric(opt.key); sisterOpenMenu = null"
                                                                    :class="sisterDetailMetric === opt.key ? 'bg-brand-50 text-brand-700 font-semibold' : 'text-slate-700 hover:bg-gray-50'"
                                                                    class="flex w-full items-center justify-between px-3 py-1.5 text-left text-xs transition-colors">
                                                                <span x-text="opt.label"></span>
                                                                <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: opt.color }"></span>
                                                            </button>
                                                        </template>
                                                    </div>
                                                </div>

                                                <!-- Dropdown Rata-rata -->
                                                <div class="relative">
                                                    <button type="button"
                                                            @click="sisterOpenMenu = (sisterOpenMenu === 'rate' ? null : 'rate')"
                                                            :class="isSisterRateActive()
                                                                ? 'border-brand-600 bg-brand-600 text-white font-semibold'
                                                                : 'border-gray-200 bg-white text-slate-700 hover:bg-gray-50 font-medium'"
                                                            class="inline-flex items-center gap-2 rounded-md border px-3 py-1.5 text-xs transition-colors">
                                                        <span x-text="isSisterRateActive() ? getMetricLabel(sisterDetailMetric) : 'Rata-rata'"></span>
                                                        <i class="fas fa-chevron-down text-[10px] opacity-75"></i>
                                                    </button>

                                                    <div x-show="sisterOpenMenu === 'rate'" x-cloak x-transition.duration.100ms
                                                         class="absolute right-0 z-30 mt-1 w-44 rounded-md border border-gray-200 bg-white py-1">
                                                        <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Laju Konsumsi</div>
                                                        <template x-for="opt in sisterRateMetrics" :key="opt.key">
                                                            <button type="button"
                                                                    @click="setSisterDetailMetric(opt.key); sisterOpenMenu = null"
                                                                    :class="sisterDetailMetric === opt.key ? 'bg-brand-50 text-brand-700 font-semibold' : 'text-slate-700 hover:bg-gray-50'"
                                                                    class="flex w-full items-center justify-between px-3 py-1.5 text-left text-xs transition-colors">
                                                                <span x-text="opt.label"></span>
                                                                <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: opt.color }"></span>
                                                            </button>
                                                        </template>
                                                    </div>
                                                </div>

                                                <!-- Dropdown Performa Mesin -->
                                                <div class="relative">
                                                    <button type="button"
                                                            @click="sisterOpenMenu = (sisterOpenMenu === 'engine' ? null : 'engine')"
                                                            :class="isSisterEngineActive()
                                                                ? 'border-brand-600 bg-brand-600 text-white font-semibold'
                                                                : 'border-gray-200 bg-white text-slate-700 hover:bg-gray-50 font-medium'"
                                                            class="inline-flex items-center gap-2 rounded-md border px-3 py-1.5 text-xs transition-colors">
                                                        <span x-text="isSisterEngineActive() ? getMetricLabel(sisterDetailMetric) : 'Performa Mesin'"></span>
                                                        <i class="fas fa-chevron-down text-[10px] opacity-75"></i>
                                                    </button>

                                                    <div x-show="sisterOpenMenu === 'engine'" x-cloak x-transition.duration.100ms
                                                         class="absolute right-0 z-30 mt-1 w-52 rounded-md border border-gray-200 bg-white py-1 shadow-sm">
                                                        <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Telemetri At Sea (Median)</div>
                                                        <template x-for="opt in getAvailableSisterEngineMetrics()" :key="opt.key">
                                                            <button type="button"
                                                                    @click="setSisterDetailMetric(opt.key); sisterOpenMenu = null"
                                                                    :class="sisterDetailMetric === opt.key ? 'bg-brand-50 text-brand-700 font-semibold' : 'text-slate-700 hover:bg-gray-50'"
                                                                    class="flex w-full items-center justify-between px-3 py-1.5 text-left text-xs transition-colors">
                                                                <span x-text="opt.label"></span>
                                                                <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: opt.color }"></span>
                                                            </button>
                                                        </template>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Card 1: Multi-Line Chart Tren Konsumsi YTD per Kapal dalam Tipe -->
                                        <div class="rounded-lg border border-gray-200 bg-white p-4">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                                <div>
                                                    <h5 class="text-sm font-semibold text-gray-900">
                                                        Tren Bulanan YTD ({{ $reportYear }}) per Kapal — <span x-text="selectedSisterType.name"></span>
                                                    </h5>
                                                    <p class="mt-1 text-xs text-gray-500">
                                                        Januari – {{ $reportMonthLabel }} &bull; <span class="font-medium text-brand-700" x-text="getMetricLabel(sisterDetailMetric)"></span>
                                                        (Garis putus-putus = Rata-rata Grup Sister)
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="relative mt-4 h-56 w-full">
                                                <canvas id="sisterTypeTrendChart"></canvas>
                                            </div>
                                        </div>

                                        <!-- Card 2: Bar Chart Komparasi Antar-Kapal Bulan Ini vs Benchmark Grup -->
                                        <div class="rounded-lg border border-gray-200 bg-white p-4">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                                <div>
                                                    <h5 class="text-sm font-semibold text-gray-900">
                                                        Komparasi Antar-Kapal <span x-text="selectedSisterType.name"></span> ({{ $reportMonthLabel }})
                                                    </h5>
                                                    <p class="mt-1 text-xs text-gray-500">
                                                        Perbandingan <span class="font-medium text-brand-700" x-text="getMetricLabel(sisterDetailMetric)"></span> terhadap rata-rata grup sister
                                                    </p>
                                                </div>
                                                <div x-show="!isNeutralDeviationMetric(sisterDetailMetric)" class="flex items-center gap-3 text-xs">
                                                    <span class="inline-flex items-center gap-1.5 text-gray-600">
                                                        <span class="h-2.5 w-2.5 rounded-sm bg-emerald-500"></span> &le; Rata-rata Grup
                                                    </span>
                                                    <span class="inline-flex items-center gap-1.5 text-gray-600">
                                                        <span class="h-2.5 w-2.5 rounded-sm bg-rose-500"></span> &gt; Rata-rata Grup
                                                    </span>
                                                </div>
                                                <div x-show="isNeutralDeviationMetric(sisterDetailMetric)" x-cloak class="flex items-center gap-3 text-xs">
                                                    <span class="inline-flex items-center gap-1.5 text-gray-600">
                                                        <span class="h-2.5 w-2.5 rounded-sm bg-sky-600"></span> Median At Sea
                                                    </span>
                                                    <span class="inline-flex items-center gap-1.5 text-gray-600">
                                                        <span class="w-4 border-t-2 border-dashed border-slate-700"></span> Rata-rata Grup
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="relative mt-4 h-48 w-full">
                                                <canvas id="sisterTypeVesselBarChart"></canvas>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- 3B. PROPORSI MFO & HSD (2 DOUGHNUT KIRI-KANAN) + RINCIAN ANGKA & PERSENTASE PER KAPAL SAAT DIKLIK -->
                                <div class="space-y-4">
                                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 items-start">
                                        <!-- KIRI: Doughnut Proporsi MFO -->
                                        <div class="rounded-lg border border-gray-200 bg-white p-4">
                                            <div class="flex items-center justify-between border-b border-gray-100 pb-2 mb-4">
                                                <div class="flex items-center gap-2">
                                                    <span class="h-2.5 w-2.5 rounded-sm bg-amber-500"></span>
                                                    <h5 class="text-sm font-semibold text-gray-900">
                                                        Proporsi MFO — <span x-text="selectedSisterType.name"></span>
                                                    </h5>
                                                </div>
                                            </div>

                                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-12 items-center">
                                                <div class="sm:col-span-5 flex items-center justify-center">
                                                    <div class="relative h-40 w-40">
                                                        <canvas id="sisterTypePropMfoChart" class="cursor-pointer"></canvas>
                                                    </div>
                                                </div>
                                                <div class="sm:col-span-7">
                                                    <table class="w-full text-xs">
                                                        <thead>
                                                            <tr class="border-b border-gray-100 text-[10px] text-gray-400 uppercase tracking-wider">
                                                                <th class="pb-1.5 text-left font-medium">Komponen MFO</th>
                                                                <th class="pb-1.5 text-right font-medium">Konsumsi</th>
                                                                <th class="pb-1.5 text-right font-medium">Porsi</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-gray-50 text-gray-700">
                                                            <tr @click="selectSisterMfoProp('boiler_mfo')"
                                                                :class="sisterSelectedMfoProp === 'boiler_mfo' ? 'bg-gray-100 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#F59E0B] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">Boiler MFO</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.mfo_breakdown?.boiler || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold text-gray-700 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.mfo_breakdown?.boiler || 0, selectedSisterType.totals?.total_mfo || 0)"></td>
                                                            </tr>
                                                            <tr @click="selectSisterMfoProp('me_mfo')"
                                                                :class="sisterSelectedMfoProp === 'me_mfo' ? 'bg-gray-100 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#2563EB] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">ME MFO</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.mfo_breakdown?.me || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold text-gray-700 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.mfo_breakdown?.me || 0, selectedSisterType.totals?.total_mfo || 0)"></td>
                                                            </tr>
                                                            <tr @click="selectSisterMfoProp('ae_mfo')"
                                                                :class="sisterSelectedMfoProp === 'ae_mfo' ? 'bg-gray-100 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#10B981] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">AE MFO</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.mfo_breakdown?.ae || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold text-gray-700 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.mfo_breakdown?.ae || 0, selectedSisterType.totals?.total_mfo || 0)"></td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>

                                            <!-- Rincian Angka & Persentase MFO per Kapal saat diklik -->
                                            <div x-show="sisterSelectedMfoProp !== null"
                                                 x-transition.duration.150ms
                                                 class="mt-3 pt-3 border-t border-gray-100">
                                                <div class="flex items-center justify-between mb-2">
                                                    <div class="flex items-center gap-1.5">
                                                        <span class="h-2 w-2 rounded-full"
                                                              :style="'background-color: ' + getPropComponentConfig(sisterSelectedMfoProp).color"></span>
                                                        <span class="text-xs font-bold text-gray-800">
                                                            Porsi <span x-text="getPropComponentConfig(sisterSelectedMfoProp).label"></span> per Kapal
                                                        </span>
                                                        <span class="text-[11px] text-gray-500">
                                                            (Total: <span class="font-semibold text-gray-700" x-text="formatNumber(getSisterPropTotal(sisterSelectedMfoProp)) + ' L'"></span>)
                                                        </span>
                                                    </div>
                                                    <button type="button"
                                                            @click="sisterSelectedMfoProp = null"
                                                            class="text-[11px] font-medium text-gray-400 hover:text-gray-700">
                                                        <i class="fas fa-times mr-0.5"></i>Tutup
                                                    </button>
                                                </div>

                                                <table class="w-full text-xs">
                                                    <thead>
                                                        <tr class="border-b border-gray-100 text-[10px] text-gray-400 uppercase tracking-wider">
                                                            <th class="pb-1 text-left font-medium">Kapal</th>
                                                            <th class="pb-1 text-right font-medium">Konsumsi</th>
                                                            <th class="pb-1 text-right font-medium">Porsi</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-gray-50 text-gray-700">
                                                        <template x-for="v in selectedSisterType.vessels" :key="'mfo-prop-' + v.vessel_id">
                                                            <tr class="hover:bg-gray-50 transition-colors">
                                                                <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                                    <span class="h-2 w-2 rounded-full shrink-0"
                                                                          :style="'background-color: ' + getPropComponentConfig(sisterSelectedMfoProp).color"></span>
                                                                    <span class="font-bold text-gray-900" x-text="v.vessel_id"></span>
                                                                    <span class="text-[11px] text-gray-500" x-text="'(' + v.vessel_name + ')'"></span>
                                                                </td>
                                                                <td class="py-1.5 text-right font-semibold text-gray-900 tabular-nums whitespace-nowrap">
                                                                    <span x-text="formatNumber(v.metrics?.[sisterSelectedMfoProp] || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 text-right font-semibold text-gray-700 tabular-nums whitespace-nowrap"
                                                                    x-text="getPercentage(v.metrics?.[sisterSelectedMfoProp] || 0, getSisterPropTotal(sisterSelectedMfoProp))"></td>
                                                            </tr>
                                                        </template>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>

                                        <!-- KANAN: Doughnut Proporsi HSD -->
                                        <div class="rounded-lg border border-gray-200 bg-white p-4">
                                            <div class="flex items-center justify-between border-b border-gray-100 pb-2 mb-4">
                                                <div class="flex items-center gap-2">
                                                    <span class="h-2.5 w-2.5 rounded-sm bg-sky-600"></span>
                                                    <h5 class="text-sm font-semibold text-gray-900">
                                                        Proporsi HSD — <span x-text="selectedSisterType.name"></span>
                                                    </h5>
                                                </div>
                                            </div>

                                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-12 items-center">
                                                <div class="sm:col-span-5 flex items-center justify-center">
                                                    <div class="relative h-40 w-40">
                                                        <canvas id="sisterTypePropHsdChart" class="cursor-pointer"></canvas>
                                                    </div>
                                                </div>
                                                <div class="sm:col-span-7">
                                                    <table class="w-full text-xs">
                                                        <thead>
                                                            <tr class="border-b border-gray-100 text-[10px] text-gray-400 uppercase tracking-wider">
                                                                <th class="pb-1.5 text-left font-medium">Komponen HSD</th>
                                                                <th class="pb-1.5 text-right font-medium">Konsumsi</th>
                                                                <th class="pb-1.5 text-right font-medium">Porsi</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-gray-50 text-gray-700">
                                                            <tr @click="selectSisterHsdProp('boiler_hsd')"
                                                                :class="sisterSelectedHsdProp === 'boiler_hsd' ? 'bg-gray-100 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#EA580C] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">Boiler HSD</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.hsd_breakdown?.boiler || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold text-gray-700 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.hsd_breakdown?.boiler || 0, selectedSisterType.totals?.total_hsd || 0)"></td>
                                                            </tr>
                                                            <tr @click="selectSisterHsdProp('me_hsd')"
                                                                :class="sisterSelectedHsdProp === 'me_hsd' ? 'bg-gray-100 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#2563EB] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">ME HSD</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.hsd_breakdown?.me || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold text-gray-700 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.hsd_breakdown?.me || 0, selectedSisterType.totals?.total_hsd || 0)"></td>
                                                            </tr>
                                                            <tr @click="selectSisterHsdProp('ae_hsd')"
                                                                :class="sisterSelectedHsdProp === 'ae_hsd' ? 'bg-gray-100 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#10B981] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">AE HSD</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.hsd_breakdown?.ae || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold text-gray-700 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.hsd_breakdown?.ae || 0, selectedSisterType.totals?.total_hsd || 0)"></td>
                                                            </tr>
                                                            <tr @click="selectSisterHsdProp('genset_consum_hsd')"
                                                                :class="sisterSelectedHsdProp === 'genset_consum_hsd' ? 'bg-gray-100 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#7C3AED] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">Genset HSD</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.hsd_breakdown?.genset || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold text-gray-700 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.hsd_breakdown?.genset || 0, selectedSisterType.totals?.total_hsd || 0)"></td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>

                                            <!-- Rincian Angka & Persentase HSD per Kapal saat diklik -->
                                            <div x-show="sisterSelectedHsdProp !== null"
                                                 x-transition.duration.150ms
                                                 class="mt-3 pt-3 border-t border-gray-100">
                                                <div class="flex items-center justify-between mb-2">
                                                    <div class="flex items-center gap-1.5">
                                                        <span class="h-2 w-2 rounded-full"
                                                              :style="'background-color: ' + getPropComponentConfig(sisterSelectedHsdProp).color"></span>
                                                        <span class="text-xs font-bold text-gray-800">
                                                            Porsi <span x-text="getPropComponentConfig(sisterSelectedHsdProp).label"></span> per Kapal
                                                        </span>
                                                        <span class="text-[11px] text-gray-500">
                                                            (Total: <span class="font-semibold text-gray-700" x-text="formatNumber(getSisterPropTotal(sisterSelectedHsdProp)) + ' L'"></span>)
                                                        </span>
                                                    </div>
                                                    <button type="button"
                                                            @click="sisterSelectedHsdProp = null"
                                                            class="text-[11px] font-medium text-gray-400 hover:text-gray-700">
                                                        <i class="fas fa-times mr-0.5"></i>Tutup
                                                    </button>
                                                </div>

                                                <table class="w-full text-xs">
                                                    <thead>
                                                        <tr class="border-b border-gray-100 text-[10px] text-gray-400 uppercase tracking-wider">
                                                            <th class="pb-1 text-left font-medium">Kapal</th>
                                                            <th class="pb-1 text-right font-medium">Konsumsi</th>
                                                            <th class="pb-1 text-right font-medium">Porsi</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-gray-50 text-gray-700">
                                                        <template x-for="v in selectedSisterType.vessels" :key="'hsd-prop-' + v.vessel_id">
                                                            <tr class="hover:bg-gray-50 transition-colors">
                                                                <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                                    <span class="h-2 w-2 rounded-full shrink-0"
                                                                          :style="'background-color: ' + getPropComponentConfig(sisterSelectedHsdProp).color"></span>
                                                                    <span class="font-bold text-gray-900" x-text="v.vessel_id"></span>
                                                                    <span class="text-[11px] text-gray-500" x-text="'(' + v.vessel_name + ')'"></span>
                                                                </td>
                                                                <td class="py-1.5 text-right font-semibold text-gray-900 tabular-nums whitespace-nowrap">
                                                                    <span x-text="formatNumber(v.metrics?.[sisterSelectedHsdProp] || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 text-right font-semibold text-gray-700 tabular-nums whitespace-nowrap"
                                                                    x-text="getPercentage(v.metrics?.[sisterSelectedHsdProp] || 0, getSisterPropTotal(sisterSelectedHsdProp))"></td>
                                                            </tr>
                                                        </template>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- 3C. PERFORMA MESIN UTAMA & TURBOCHARGER (T/C RPM, SCAVENGE AIR PRESSURE, M/E EXHAUST TEMP) -->
                                <div class="space-y-3 pt-1">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <h4 class="text-sm font-semibold text-gray-900">
                                                Performa Mesin Utama &amp; Turbocharger — <span x-text="selectedSisterType.name"></span> ({{ $reportMonthLabel }})
                                            </h4>
                                            <p class="mt-0.5 text-xs text-gray-500">
                                                Komparasi median laporan harian At Sea antar-kapal terhadap rata-rata grup sister (garis putus-putus).
                                            </p>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                                        <!-- Card 1: T/C RPM -->
                                        <div class="flex flex-col justify-between rounded-lg border border-gray-200 bg-white p-4">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                                <h5 class="text-sm font-semibold text-gray-900">T/C RPM</h5>
                                                <div class="flex items-center gap-2.5 text-[11px] text-gray-500">
                                                    <span class="inline-flex items-center gap-1">
                                                        <span class="h-2 w-2 rounded-full bg-[#0284C7]"></span>
                                                        <span x-text="selectedSisterType.has_tc2 ? 'T/C 1' : 'T/C RPM'"></span>
                                                    </span>
                                                    <span x-show="selectedSisterType.has_tc2" x-cloak class="inline-flex items-center gap-1">
                                                        <span class="h-2 w-2 rounded-full bg-[#94A3B8]"></span> T/C 2
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="relative mt-3 h-48 w-full" x-show="hasSisterEngineMetricData('tc')">
                                                <canvas id="sisterTypeTcRpmChart"></canvas>
                                            </div>
                                            <div x-show="!hasSisterEngineMetricData('tc')" x-cloak
                                                 class="mt-3 flex h-48 items-center justify-center rounded-md border border-dashed border-gray-200 bg-gray-50/70 px-4 text-center text-xs text-gray-500">
                                                Belum ada data T/C RPM pada laporan At Sea bulan ini.
                                            </div>
                                        </div>

                                        <!-- Card 2: Scavenge Air Pressure -->
                                        <div class="flex flex-col justify-between rounded-lg border border-gray-200 bg-white p-4">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                                <h5 class="text-sm font-semibold text-gray-900">Scavenge Air Pressure</h5>
                                                <span class="text-[11px] font-medium text-gray-500 tabular-nums"
                                                      x-text="selectedSisterType.averages?.scav_air_press !== null && selectedSisterType.averages?.scav_air_press !== undefined ? 'Avg ' + formatEngineMetric(selectedSisterType.averages.scav_air_press, 'scav_air_press') + ' bar' : 'bar'"></span>
                                            </div>
                                            <div class="relative mt-3 h-48 w-full" x-show="hasSisterEngineMetricData('scav_air_press')">
                                                <canvas id="sisterTypeScavPressChart"></canvas>
                                            </div>
                                            <div x-show="!hasSisterEngineMetricData('scav_air_press')" x-cloak
                                                 class="mt-3 flex h-48 items-center justify-center rounded-md border border-dashed border-gray-200 bg-gray-50/70 px-4 text-center text-xs text-gray-500">
                                                Belum ada data Scavenge Air Pressure pada laporan At Sea bulan ini.
                                            </div>
                                        </div>

                                        <!-- Card 3: M/E Exhaust Temp (Min-Max) -->
                                        <div class="flex flex-col justify-between rounded-lg border border-gray-200 bg-white p-4">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                                <h5 class="text-sm font-semibold text-gray-900">M/E Exhaust Temp</h5>
                                                <span class="text-[11px] font-medium text-gray-500 tabular-nums"
                                                      x-text="selectedSisterType.averages?.exh_me_temp_max !== null && selectedSisterType.averages?.exh_me_temp_max !== undefined ? 'Avg Max ' + formatEngineMetric(selectedSisterType.averages.exh_me_temp_max, 'exh_me_temp_max') + ' °C' : 'Min–Max °C'"></span>
                                            </div>
                                            <div class="relative mt-3 h-48 w-full" x-show="hasSisterEngineMetricData('exh_me_temp_max')">
                                                <canvas id="sisterTypeExhaustTempChart"></canvas>
                                            </div>
                                            <div x-show="!hasSisterEngineMetricData('exh_me_temp_max')" x-cloak
                                                 class="mt-3 flex h-48 items-center justify-center rounded-md border border-dashed border-gray-200 bg-gray-50/70 px-4 text-center text-xs text-gray-500">
                                                Belum ada data M/E Exhaust Temp pada laporan At Sea bulan ini.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- 4. TABEL KOMPARASI METRIK & DEVIASI ANTAR-KAPAL DALAM TIPE SISTER -->
                                <div class="pt-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                        <div>
                                            <h4 id="sister-comparison-table-heading" class="text-sm font-semibold text-gray-900">
                                                Tabel Komparasi Metrik &amp; Indikator Deviasi — <span x-text="selectedSisterType.name"></span> ({{ $reportMonthLabel }})
                                            </h4>
                                            <p class="mt-1 text-xs text-gray-500">
                                                Persentase deviasi menghitung selisih tiap kapal terhadap rata-rata grup <span x-text="selectedSisterType.name"></span>. Klik nama kapal untuk membuka rincian harian.
                                            </p>
                                        </div>
                                    </div>

                                    <div tabindex="0"
                                         role="region"
                                         aria-labelledby="sister-comparison-table-heading"
                                         class="overflow-x-auto rounded-lg border border-gray-200">
                                        <table class="min-w-full divide-y divide-gray-200 text-xs">
                                            <thead class="bg-gray-50 text-[11px] font-semibold uppercase tracking-wider text-gray-600">
                                                <tr>
                                                    <th scope="col" class="sticky left-0 z-10 bg-gray-50 px-3 py-3 text-left whitespace-nowrap border-r border-gray-200">Kapal</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">Hari Aktif</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">Eff. Steam (Jam)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">Jarak (NM)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">Total MFO (L)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">Total HSD (L)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">ME MFO</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">ME HSD</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">AE MFO</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">AE HSD</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">Avg ME (L/Jam)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">Avg AE (L/Hari)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">Avg L/NM</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap"
                                                        x-text="selectedSisterType.has_tc2 ? 'T/C 1 (RPM)' : 'T/C RPM'"></th>
                                                    <th scope="col" x-show="selectedSisterType.has_tc2" x-cloak
                                                        class="px-3 py-3 text-right whitespace-nowrap">T/C 2 (RPM)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">Scav. Press (bar)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">M/E Exh. Temp (°C)</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-200 bg-white text-gray-700">
                                                <template x-for="vessel in selectedSisterType.vessels" :key="vessel.vessel_id">
                                                    <tr class="group hover:bg-gray-50 transition-colors cursor-pointer"
                                                        :class="!vessel.has_data ? 'opacity-60 bg-gray-50/50' : ''"
                                                        @click="openDailyModal(vessel.vessel_id)">
                                                        <th scope="row"
                                                            class="sticky left-0 z-10 px-3 py-2.5 text-left font-normal whitespace-nowrap border-r border-gray-200 transition-colors"
                                                            :class="!vessel.has_data ? 'bg-gray-50 group-hover:bg-gray-100' : 'bg-white group-hover:bg-gray-50'">
                                                            <div class="flex items-center gap-2">
                                                                <span class="h-2 w-2 rounded-full shrink-0"
                                                                      :class="vessel.has_data ? 'bg-emerald-500' : 'bg-gray-300'"></span>
                                                                <div>
                                                                    <div class="font-bold text-gray-900 hover:text-brand-700 hover:underline" x-text="vessel.vessel_id"></div>
                                                                    <div class="text-[11px] text-gray-500" x-text="vessel.vessel_name"></div>
                                                                </div>
                                                            </div>
                                                        </th>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap font-medium tabular-nums">
                                                            <span x-text="vessel.metrics.total_days"></span> hr
                                                        </td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap font-medium tabular-nums">
                                                            <span x-text="formatNumber(vessel.metrics.total_steam_time)"></span>
                                                        </td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap font-medium tabular-nums">
                                                            <span x-text="formatNumber(vessel.metrics.total_steam_dist)"></span>
                                                        </td>
                                                        <!-- Total MFO + Deviasi -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                                            <div class="font-bold text-gray-900 tabular-nums" x-text="formatNumber(vessel.metrics.total_mfo)"></div>
                                                            <template x-if="vessel.deviations?.total_mfo !== null && vessel.deviations?.total_mfo !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.total_mfo)"
                                                                      x-text="formatDeviation(vessel.deviations.total_mfo)"></span>
                                                            </template>
                                                        </td>
                                                        <!-- Total HSD + Deviasi -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                                            <div class="font-bold text-gray-900 tabular-nums" x-text="formatNumber(vessel.metrics.total_hsd)"></div>
                                                            <template x-if="vessel.deviations?.total_hsd !== null && vessel.deviations?.total_hsd !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.total_hsd)"
                                                                      x-text="formatDeviation(vessel.deviations.total_hsd)"></span>
                                                            </template>
                                                        </td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums" x-text="formatNumber(vessel.metrics.me_mfo)"></td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums" x-text="formatNumber(vessel.metrics.me_hsd)"></td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums" x-text="formatNumber(vessel.metrics.ae_mfo)"></td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums" x-text="formatNumber(vessel.metrics.ae_hsd)"></td>
                                                        <!-- Avg ME L/Jam + Deviasi -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                                            <div class="font-bold text-gray-900 tabular-nums" x-text="formatNumber(vessel.metrics.avg_me_per_hour)"></div>
                                                            <template x-if="vessel.deviations?.avg_me_per_hour !== null && vessel.deviations?.avg_me_per_hour !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.avg_me_per_hour)"
                                                                      x-text="formatDeviation(vessel.deviations.avg_me_per_hour)"></span>
                                                            </template>
                                                        </td>
                                                        <!-- Avg AE L/Hari + Deviasi -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                                            <div class="font-bold text-gray-900 tabular-nums" x-text="formatNumber(vessel.metrics.avg_ae_per_day)"></div>
                                                            <template x-if="vessel.deviations?.avg_ae_per_day !== null && vessel.deviations?.avg_ae_per_day !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.avg_ae_per_day)"
                                                                      x-text="formatDeviation(vessel.deviations.avg_ae_per_day)"></span>
                                                            </template>
                                                        </td>
                                                        <!-- Avg L/NM + Deviasi -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                                            <div class="font-bold text-gray-900 tabular-nums" x-text="formatNumber(vessel.metrics.avg_l_nm)"></div>
                                                            <template x-if="vessel.deviations?.avg_l_nm !== null && vessel.deviations?.avg_l_nm !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.avg_l_nm)"
                                                                      x-text="formatDeviation(vessel.deviations.avg_l_nm)"></span>
                                                            </template>
                                                        </td>
                                                        <!-- T/C 1 RPM + Deviasi (Netral) -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                                            <div class="font-bold text-gray-900 tabular-nums" x-text="formatEngineMetric(vessel.metrics.tc1_rpm, 'tc1_rpm')"></div>
                                                            <template x-if="vessel.deviations?.tc1_rpm !== null && vessel.deviations?.tc1_rpm !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.tc1_rpm, 'tc1_rpm')"
                                                                      x-text="formatDeviation(vessel.deviations.tc1_rpm)"></span>
                                                            </template>
                                                        </td>
                                                        <!-- T/C 2 RPM (Kondisional) + Deviasi (Netral) -->
                                                        <td x-show="selectedSisterType.has_tc2" x-cloak
                                                            class="px-3 py-2.5 text-right whitespace-nowrap">
                                                            <div class="font-bold text-gray-900 tabular-nums" x-text="formatEngineMetric(vessel.metrics.tc2_rpm, 'tc2_rpm')"></div>
                                                            <template x-if="vessel.deviations?.tc2_rpm !== null && vessel.deviations?.tc2_rpm !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.tc2_rpm, 'tc2_rpm')"
                                                                      x-text="formatDeviation(vessel.deviations.tc2_rpm)"></span>
                                                            </template>
                                                        </td>
                                                        <!-- Scavenge Air Pressure + Deviasi (Netral) -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                                            <div class="font-bold text-gray-900 tabular-nums" x-text="formatEngineMetric(vessel.metrics.scav_air_press, 'scav_air_press')"></div>
                                                            <template x-if="vessel.deviations?.scav_air_press !== null && vessel.deviations?.scav_air_press !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.scav_air_press, 'scav_air_press')"
                                                                      x-text="formatDeviation(vessel.deviations.scav_air_press)"></span>
                                                            </template>
                                                        </td>
                                                        <!-- M/E Exhaust Temp (Max + Rentang Min-Max) + Deviasi -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                                            <div class="font-bold text-gray-900 tabular-nums"
                                                                 x-text="formatExhaustRange(vessel.metrics.exh_me_temp_min, vessel.metrics.exh_me_temp_max)"></div>
                                                            <template x-if="vessel.deviations?.exh_me_temp_max !== null && vessel.deviations?.exh_me_temp_max !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.exh_me_temp_max, 'exh_me_temp_max')"
                                                                      x-text="formatDeviation(vessel.deviations.exh_me_temp_max)"></span>
                                                            </template>
                                                        </td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                            <tfoot class="border-t-2 border-gray-200 text-xs">
                                                <tr class="bg-gray-100 font-semibold text-gray-800">
                                                    <th scope="row" class="sticky left-0 z-10 bg-gray-100 px-3 py-2.5 text-left whitespace-nowrap border-r border-gray-200">
                                                        Total Kelompok (<span x-text="selectedSisterType.name"></span>)
                                                    </th>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="(selectedSisterType.totals?.total_days || 0) + ' hr'"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.total_steam_time || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.total_steam_dist || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.total_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.total_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.me_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.me_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.ae_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.ae_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right text-gray-400">-</td>
                                                    <td class="px-3 py-2.5 text-right text-gray-400">-</td>
                                                    <td class="px-3 py-2.5 text-right text-gray-400">-</td>
                                                    <td class="px-3 py-2.5 text-right text-gray-400">-</td>
                                                    <td x-show="selectedSisterType.has_tc2" x-cloak class="px-3 py-2.5 text-right text-gray-400">-</td>
                                                    <td class="px-3 py-2.5 text-right text-gray-400">-</td>
                                                    <td class="px-3 py-2.5 text-right text-gray-400">-</td>
                                                </tr>
                                                <tr class="bg-brand-50/70 font-bold text-gray-900">
                                                    <th scope="row" class="sticky left-0 z-10 bg-brand-50 px-3 py-2.5 text-left whitespace-nowrap border-r border-gray-200">
                                                        Rata-rata Benchmark Grup (per Kapal Aktif)
                                                    </th>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.total_days || 0) + ' hr'"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.total_steam_time || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.total_steam_dist || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.total_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.total_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.me_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.me_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.ae_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.ae_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.avg_me_per_hour || 0) + ' L/hr'"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.avg_ae_per_day || 0) + ' L/day'"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.avg_l_nm || 0) + ' L/NM'"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums"
                                                        x-text="selectedSisterType.averages?.tc1_rpm !== null && selectedSisterType.averages?.tc1_rpm !== undefined ? formatEngineMetric(selectedSisterType.averages.tc1_rpm, 'tc1_rpm') + ' RPM' : '-'"></td>
                                                    <td x-show="selectedSisterType.has_tc2" x-cloak
                                                        class="px-3 py-2.5 text-right tabular-nums"
                                                        x-text="selectedSisterType.averages?.tc2_rpm !== null && selectedSisterType.averages?.tc2_rpm !== undefined ? formatEngineMetric(selectedSisterType.averages.tc2_rpm, 'tc2_rpm') + ' RPM' : '-'"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums"
                                                        x-text="selectedSisterType.averages?.scav_air_press !== null && selectedSisterType.averages?.scav_air_press !== undefined ? formatEngineMetric(selectedSisterType.averages.scav_air_press, 'scav_air_press') + ' bar' : '-'"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums"
                                                        x-text="formatExhaustRange(selectedSisterType.averages?.exh_me_temp_min, selectedSisterType.averages?.exh_me_temp_max)"></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
