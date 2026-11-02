                <!-- Empty State jika belum ada tipe sister -->
                <div x-show="!sisterData?.types || sisterData.types.length === 0"
                     class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-8 text-center text-gray-500">
                    <i class="fas fa-layer-group text-2xl text-gray-400 mb-2"></i>
                    <p class="text-sm font-medium">Data pengelompokan Tipe Sister Ship belum tersedia.</p>
                </div>

                <div x-show="sisterData?.types && sisterData.types.length > 0" class="space-y-6">
                    <!-- 1. KPI Summary Cards Sister Ship -->
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-lg border border-indigo-100 bg-indigo-50/60 px-4 py-3.5 shadow-sm">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-indigo-600">Kelompok Sister Ship Aktif</p>
                            <div class="mt-1 flex items-baseline gap-2">
                                <span class="text-2xl font-bold text-indigo-950 tabular-nums"
                                      x-text="(sisterData.kpi?.active_sister_types || 0) + ' / ' + (sisterData.kpi?.total_sister_types || 0)"></span>
                                <span class="text-xs font-semibold text-indigo-700">Tipe Sister</span>
                            </div>
                            <p class="mt-1 text-[11px] text-indigo-700/80">
                                <span class="font-semibold" x-text="sisterData.kpi?.active_sister_vessels || 0"></span> dari
                                <span class="font-semibold" x-text="sisterData.kpi?.total_sister_vessels || 0"></span> kapal sister tercatat bulan ini
                            </p>
                        </div>

                        <div class="rounded-lg bg-amber-500 px-4 py-3.5 text-white shadow-sm">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-100">Total MFO Sister Ship</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums">
                                <span x-text="formatNumber(sisterData.kpi?.sister_total_mfo || 0)"></span>
                                <span class="text-base font-semibold text-amber-100">L</span>
                            </p>
                            <p class="mt-1 text-[11px] text-amber-100 truncate">
                                Non Sister Ship: <span class="font-semibold text-white" x-text="formatNumber(sisterData.kpi?.non_sister_total_mfo || 0)"></span> L
                            </p>
                        </div>

                        <div class="rounded-lg bg-blue-600 px-4 py-3.5 text-white shadow-sm">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-blue-100">Total HSD Sister Ship</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums">
                                <span x-text="formatNumber(sisterData.kpi?.sister_total_hsd || 0)"></span>
                                <span class="text-base font-semibold text-blue-100">L</span>
                            </p>
                            <p class="mt-1 text-[11px] text-blue-100 truncate">
                                Non Sister Ship: <span class="font-semibold text-white" x-text="formatNumber(sisterData.kpi?.non_sister_total_hsd || 0)"></span> L
                            </p>
                        </div>

                        <div class="rounded-lg border border-emerald-200 bg-emerald-50/70 px-4 py-3.5 shadow-sm flex flex-col justify-between">
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-emerald-700">Sorotan Tipe Sister Bulan Ini</p>
                                <template x-if="sisterData.kpi?.best_lnm_type">
                                    <div class="mt-1 flex items-center justify-between gap-2">
                                        <span class="text-xs text-gray-600">L/NM Terbaik:</span>
                                        <button type="button"
                                                @click="selectSisterType(sisterData.kpi.best_lnm_type.id)"
                                                class="text-xs font-bold text-emerald-700 hover:underline">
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
                                <div class="mt-1.5 pt-1.5 border-t border-emerald-200/70 flex items-center justify-between gap-2">
                                    <span class="text-[11px] text-gray-600">Avg MFO Tertinggi:</span>
                                    <button type="button"
                                            @click="selectSisterType(sisterData.kpi.highest_mfo_type.id)"
                                            class="text-[11px] font-bold text-amber-700 hover:underline">
                                        <span x-text="sisterData.kpi.highest_mfo_type.name"></span>
                                        (<span x-text="formatNumber(sisterData.kpi.highest_mfo_type.avg_mfo)"></span> L/kapal)
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- 2. CARD PILIH TIPE SISTER SHIP (Compact 6-Kolom + Collapsible & Scrollable) -->
                    <div class="rounded-lg border border-gray-200 bg-white p-3 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2"
                             :class="sisterSelectorExpanded ? 'border-b border-gray-100 pb-2.5 mb-2.5' : ''">
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button"
                                        @click="sisterSelectorExpanded = !sisterSelectorExpanded"
                                        class="inline-flex items-center gap-2 text-left group focus:outline-none">
                                    <i class="fas fa-layer-group text-indigo-600 text-xs"></i>
                                    <h3 class="text-sm font-bold text-gray-800 group-hover:text-indigo-600 transition-colors">
                                        Pilih Tipe Sister Ship
                                    </h3>
                                </button>

                                <template x-if="selectedSisterType">
                                    <div class="inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs"
                                         :class="selectedSisterType.is_non_sister
                                             ? 'border-amber-200 bg-amber-50 text-amber-900'
                                             : 'border-blue-200 bg-blue-50 text-blue-900'">
                                        <span class="font-bold" x-text="selectedSisterType.name"></span>
                                        <span class="text-[11px] opacity-75" x-text="'(' + selectedSisterType.vessel_count + ' kapal)'"></span>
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
                            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-2 flex items-center text-gray-400">
                                        <i class="fas fa-search text-[10px]"></i>
                                    </span>
                                    <input type="text"
                                           x-model="sisterCardSearch"
                                           @input="sisterSelectorExpanded = true"
                                           placeholder="Cari kapal / tipe..."
                                           class="w-40 sm:w-44 rounded-md border border-gray-300 py-1 pl-6 pr-6 text-xs focus:border-blue-500 focus:outline-none">
                                    <button type="button"
                                            x-show="sisterCardSearch !== ''"
                                            @click="sisterCardSearch = ''"
                                            class="absolute inset-y-0 right-1.5 flex items-center text-gray-400 hover:text-gray-600">
                                        <i class="fas fa-times text-[10px]"></i>
                                    </button>
                                </div>

                                <div x-show="sisterSelectorExpanded"
                                     class="inline-flex rounded-md border border-gray-200 bg-gray-50 p-0.5 font-medium text-[11px]">
                                    <button type="button"
                                            @click="sisterCardCategory = 'all'"
                                            :class="sisterCardCategory === 'all' ? 'bg-white text-gray-800 shadow-2xs font-semibold' : 'text-gray-600 hover:text-gray-900'"
                                            class="rounded px-2 py-0.5 transition">
                                        Semua
                                    </button>
                                    <button type="button"
                                            @click="sisterCardCategory = 'sister'"
                                            :class="sisterCardCategory === 'sister' ? 'bg-white text-gray-800 shadow-2xs font-semibold' : 'text-gray-600 hover:text-gray-900'"
                                            class="rounded px-2 py-0.5 transition">
                                        Sister
                                    </button>
                                    <button type="button"
                                            @click="sisterCardCategory = 'non-sister'"
                                            :class="sisterCardCategory === 'non-sister' ? 'bg-white text-gray-800 shadow-2xs font-semibold' : 'text-gray-600 hover:text-gray-900'"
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
                                             ? (sType.is_non_sister
                                                 ? 'border-amber-500 ring-1 ring-amber-300 bg-amber-50/20'
                                                 : 'border-blue-600 ring-1 ring-blue-300 bg-blue-50/20')
                                             : (sType.is_non_sister
                                                 ? 'border-amber-200 hover:border-amber-400'
                                                 : 'border-gray-200 hover:border-blue-300')"
                                         class="flex flex-col rounded-md bg-white border transition-all duration-150 overflow-hidden cursor-pointer select-none">
                                        <!-- Compact Card Header -->
                                        <div class="px-2.5 py-1.5 border-b flex items-center justify-between gap-1.5"
                                             :class="sType.is_non_sister
                                                 ? (selectedSisterTypeId === sType.id ? 'bg-amber-100/80 border-amber-300' : 'bg-amber-50/80 border-amber-200')
                                                 : (selectedSisterTypeId === sType.id ? 'bg-blue-50 border-blue-200' : 'bg-gray-50 border-gray-200')">
                                            <div class="flex items-center gap-1.5 min-w-0">
                                                <h4 class="font-bold text-xs truncate"
                                                    :class="sType.is_non_sister ? 'text-amber-900' : (selectedSisterTypeId === sType.id ? 'text-blue-900' : 'text-gray-800')"
                                                    x-text="sType.name"></h4>
                                                <span class="px-1.5 py-0.2 rounded text-[10px] font-semibold leading-4"
                                                      :class="sType.is_non_sister ? 'bg-amber-200/70 text-amber-900' : 'bg-blue-100 text-blue-700'"
                                                      x-text="sType.vessel_count"></span>
                                            </div>
                                            <i x-show="selectedSisterTypeId === sType.id"
                                               class="fas fa-check-circle text-xs shrink-0"
                                               :class="sType.is_non_sister ? 'text-amber-600' : 'text-blue-600'"></i>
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
                    <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm space-y-5">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
                            <h3 class="text-base font-bold text-gray-800 flex items-center gap-2">
                                <i class="fas fa-ship text-blue-600 text-sm"></i>
                                <span>Analisis Detail &amp; Tren per Tipe Sister Ship</span>
                            </h3>
                            <span class="text-xs text-gray-500">
                                Menampilkan analisis mendalam untuk kelompok <span class="font-bold text-gray-800" x-text="selectedSisterType?.name || '-'"></span>
                            </span>
                        </div>

                        <template x-if="selectedSisterType">
                            <div class="space-y-5">
                                <!-- Info Bar Tipe Terpilih -->
                                <div class="flex flex-col gap-3 rounded-lg bg-slate-50 border border-slate-200 p-3.5 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h4 class="text-base font-bold text-slate-900" x-text="selectedSisterType.name"></h4>
                                            <span x-show="selectedSisterType.is_non_sister"
                                                  class="rounded bg-amber-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-amber-800 border border-amber-200">
                                                Kelompok Non-Sister
                                            </span>
                                            <span x-show="!selectedSisterType.is_non_sister"
                                                  class="rounded bg-indigo-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-indigo-800 border border-indigo-200">
                                                Kelompok Sister Ship
                                            </span>
                                            <span class="text-xs text-slate-500">
                                                &bull; <span class="font-semibold text-slate-700" x-text="selectedSisterType.active_vessel_count"></span> aktif dari
                                                <span class="font-semibold text-slate-700" x-text="selectedSisterType.vessel_count"></span> kapal ({{ $reportMonthLabel }})
                                            </span>
                                        </div>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                            <span class="text-[11px] font-medium text-slate-500">Anggota Kapal:</span>
                                            <template x-for="v in selectedSisterType.vessels" :key="v.vessel_id">
                                                <button type="button"
                                                        @click="openDailyModal(v.vessel_id)"
                                                        :class="v.has_data ? 'bg-white text-slate-800 border-slate-300 hover:border-blue-400 hover:text-blue-600' : 'bg-gray-100 text-gray-400 border-gray-200'"
                                                        class="inline-flex items-center gap-1 rounded border px-2 py-0.5 text-[11px] font-semibold transition-colors shadow-2xs"
                                                        :title="v.vessel_name + (v.has_data ? ' (Klik untuk detail harian)' : ' (Belum ada laporan bulan ini)')">
                                                    <span class="h-1.5 w-1.5 rounded-full" :class="v.has_data ? 'bg-emerald-500' : 'bg-gray-300'"></span>
                                                    <span x-text="v.vessel_id"></span>
                                                    <span class="text-[10px] font-normal text-slate-500 hidden sm:inline" x-text="'(' + v.vessel_name + ')'"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </div>

                                    <!-- 4 Mini Benchmark Cards Tipe Terpilih -->
                                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 shrink-0">
                                        <div class="rounded-md bg-white border border-slate-200 px-2.5 py-1.5 text-right">
                                            <p class="text-[10px] uppercase font-semibold text-slate-400">Avg ME / hr</p>
                                            <p class="text-xs font-bold text-indigo-700 tabular-nums">
                                                <span x-text="formatNumber(selectedSisterType.averages?.avg_me_per_hour || 0)"></span> L/hr
                                            </p>
                                        </div>
                                        <div class="rounded-md bg-white border border-slate-200 px-2.5 py-1.5 text-right">
                                            <p class="text-[10px] uppercase font-semibold text-slate-400">Avg ME / day</p>
                                            <p class="text-xs font-bold text-purple-700 tabular-nums">
                                                <span x-text="formatNumber(selectedSisterType.averages?.avg_me_per_day || 0)"></span> L/day
                                            </p>
                                        </div>
                                        <div class="rounded-md bg-white border border-slate-200 px-2.5 py-1.5 text-right">
                                            <p class="text-[10px] uppercase font-semibold text-slate-400">Avg AE / day</p>
                                            <p class="text-xs font-bold text-emerald-700 tabular-nums">
                                                <span x-text="formatNumber(selectedSisterType.averages?.avg_ae_per_day || 0)"></span> L/day
                                            </p>
                                        </div>
                                        <div class="rounded-md bg-white border border-slate-200 px-2.5 py-1.5 text-right">
                                            <p class="text-[10px] uppercase font-semibold text-slate-400">Avg L/NM</p>
                                            <p class="text-xs font-bold text-teal-700 tabular-nums">
                                                <span x-text="formatNumber(selectedSisterType.averages?.avg_l_nm || 0)"></span> L/NM
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <!-- Grid Visualisasi Detail Tipe: Kiri (Bar Chart Atas-Bawah MFO & HSD per Kapal) vs Kanan (Multi-Line Tren YTD & Bar Chart Komparasi Kapal) -->
                                <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                                    <!-- SISI KIRI (5 Kolom): KPI Card Total MFO & HSD Tipe + Bar Chart Atas-Bawah (Berjejer) per Kapal -->
                                    <div class="lg:col-span-5 flex flex-col gap-4">
                                        <!-- KPI Cards Total MFO & Total HSD per Tipe di Atas Bar Chart -->
                                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            <div class="rounded-lg bg-amber-500 px-4 py-3 text-white shadow-sm">
                                                <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-100">
                                                    Total MFO <span x-text="selectedSisterType.name"></span>
                                                </p>
                                                <p class="mt-0.5 text-xl font-bold tabular-nums">
                                                    <span x-text="formatNumber(selectedSisterType.totals?.total_mfo || 0)"></span>
                                                    <span class="text-sm font-semibold">L</span>
                                                </p>
                                                <p class="text-[10px] text-amber-100 mt-0.5">
                                                    Rata-rata/Kapal: <span class="font-semibold text-white" x-text="formatNumber(selectedSisterType.averages?.total_mfo || 0)"></span> L
                                                </p>
                                            </div>

                                            <div class="rounded-lg bg-blue-600 px-4 py-3 text-white shadow-sm">
                                                <p class="text-[11px] font-semibold uppercase tracking-wider text-blue-100">
                                                    Total HSD <span x-text="selectedSisterType.name"></span>
                                                </p>
                                                <p class="mt-0.5 text-xl font-bold tabular-nums">
                                                    <span x-text="formatNumber(selectedSisterType.totals?.total_hsd || 0)"></span>
                                                    <span class="text-sm font-semibold">L</span>
                                                </p>
                                                <p class="text-[10px] text-blue-100 mt-0.5">
                                                    Rata-rata/Kapal: <span class="font-semibold text-white" x-text="formatNumber(selectedSisterType.averages?.total_hsd || 0)"></span> L
                                                </p>
                                            </div>
                                        </div>

                                        <!-- ATAS: Bar Chart (Berjejer) Konsumsi MFO per Kapal -->
                                        <div class="flex flex-1 flex-col justify-between rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                                <div class="flex items-center gap-2">
                                                    <span class="h-2.5 w-2.5 rounded-xs bg-amber-500"></span>
                                                    <h5 class="text-sm font-semibold text-gray-800">
                                                        Konsumsi MFO per Kapal — <span x-text="selectedSisterType.name"></span>
                                                    </h5>
                                                </div>
                                                <div class="flex flex-wrap items-center gap-2.5 text-[11px]">
                                                    <span class="inline-flex items-center gap-1 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#2563EB]"></span> ME
                                                    </span>
                                                    <span class="inline-flex items-center gap-1 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#10B981]"></span> AE
                                                    </span>
                                                    <span class="inline-flex items-center gap-1 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#F59E0B]"></span> Boiler
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="relative mt-3 h-44 w-full">
                                                <canvas id="sisterTypeMfoChart"></canvas>
                                            </div>
                                        </div>

                                        <!-- BAWAH: Bar Chart (Berjejer) Konsumsi HSD per Kapal -->
                                        <div class="flex flex-1 flex-col justify-between rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                                <div class="flex items-center gap-2">
                                                    <span class="h-2.5 w-2.5 rounded-xs bg-blue-600"></span>
                                                    <h5 class="text-sm font-semibold text-gray-800">
                                                        Konsumsi HSD per Kapal — <span x-text="selectedSisterType.name"></span>
                                                    </h5>
                                                </div>
                                                <div class="flex flex-wrap items-center gap-2.5 text-[11px]">
                                                    <span class="inline-flex items-center gap-1 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#2563EB]"></span> ME
                                                    </span>
                                                    <span class="inline-flex items-center gap-1 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#10B981]"></span> AE
                                                    </span>
                                                    <span class="inline-flex items-center gap-1 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#EA580C]"></span> Boiler
                                                    </span>
                                                    <span class="inline-flex items-center gap-1 text-gray-600">
                                                        <span class="h-2 w-2 rounded-full bg-[#7C3AED]"></span> Genset
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="relative mt-3 h-44 w-full">
                                                <canvas id="sisterTypeHsdChart"></canvas>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- SISI KANAN (7 Kolom): Multi-Line Tren YTD per Kapal & Bar Chart Komparasi Kapal Bulan Ini -->
                                    <div class="lg:col-span-7 flex flex-col gap-4">
                                        <!-- Filter Metrik untuk Grafik Detail Tipe -->
                                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2">
                                            <span class="text-xs font-semibold text-gray-700">Metrik Analisis Sister:</span>
                                            <div class="inline-flex flex-wrap gap-1">
                                                <template x-for="mOpt in sisterDetailMetricOptions" :key="mOpt.key">
                                                    <button type="button"
                                                            @click="setSisterDetailMetric(mOpt.key)"
                                                            :class="sisterDetailMetric === mOpt.key
                                                                ? 'bg-indigo-600 text-white font-bold shadow-2xs'
                                                                : 'bg-white text-gray-600 hover:bg-gray-100 border border-gray-200 font-medium'"
                                                            class="px-2.5 py-1 text-[11px] rounded transition-colors"
                                                            x-text="mOpt.label">
                                                    </button>
                                                </template>
                                            </div>
                                        </div>

                                        <!-- Card 1: Multi-Line Chart Tren Konsumsi YTD per Kapal dalam Tipe -->
                                        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                                <div>
                                                    <h5 class="text-sm font-semibold text-gray-800">
                                                        Tren Bulanan YTD ({{ $reportYear }}) per Kapal — <span x-text="selectedSisterType.name"></span>
                                                    </h5>
                                                    <p class="text-[11px] text-gray-500">
                                                        Januari – {{ $reportMonthLabel }} &bull; <span class="font-medium text-indigo-600" x-text="getMetricLabel(sisterDetailMetric)"></span>
                                                        (Garis putus-putus = Rata-rata Grup Sister)
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="relative mt-3 h-56 w-full">
                                                <canvas id="sisterTypeTrendChart"></canvas>
                                            </div>
                                        </div>

                                        <!-- Card 2: Bar Chart Komparasi Antar-Kapal Bulan Ini vs Benchmark Grup -->
                                        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                                                <div>
                                                    <h5 class="text-sm font-semibold text-gray-800">
                                                        Komparasi Antar-Kapal <span x-text="selectedSisterType.name"></span> ({{ $reportMonthLabel }})
                                                    </h5>
                                                    <p class="text-[11px] text-gray-500">
                                                        Perbandingan <span class="font-medium text-indigo-600" x-text="getMetricLabel(sisterDetailMetric)"></span> terhadap rata-rata grup sister (klik batang untuk detail harian)
                                                    </p>
                                                </div>
                                                <div class="flex items-center gap-3 text-[11px]">
                                                    <span class="inline-flex items-center gap-1 text-gray-600">
                                                        <span class="h-2.5 w-2.5 rounded-xs bg-emerald-500"></span> &le; Rata-rata Grup
                                                    </span>
                                                    <span class="inline-flex items-center gap-1 text-gray-600">
                                                        <span class="h-2.5 w-2.5 rounded-xs bg-rose-500"></span> &gt; Rata-rata Grup
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="relative mt-3 h-48 w-full">
                                                <canvas id="sisterTypeVesselBarChart"></canvas>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- 3B. PROPORSI MFO & HSD (2 DOUGHNUT KIRI-KANAN) + RINCIAN ANGKA & PERSENTASE PER KAPAL SAAT DIKLIK -->
                                <div class="space-y-4 pt-1">
                                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 items-start">
                                        <!-- KIRI: Doughnut Proporsi MFO -->
                                        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                                            <div class="flex items-center justify-between border-b border-gray-100 pb-2 mb-3">
                                                <div class="flex items-center gap-2">
                                                    <span class="h-2.5 w-2.5 rounded-xs bg-amber-500"></span>
                                                    <h5 class="text-xs font-bold uppercase tracking-wider text-gray-700">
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
                                                                :class="sisterSelectedMfoProp === 'boiler_mfo' ? 'bg-amber-50 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#F59E0B] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">Boiler MFO</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.mfo_breakdown?.boiler || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-bold text-amber-600 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.mfo_breakdown?.boiler || 0, selectedSisterType.totals?.total_mfo || 0)"></td>
                                                            </tr>
                                                            <tr @click="selectSisterMfoProp('me_mfo')"
                                                                :class="sisterSelectedMfoProp === 'me_mfo' ? 'bg-blue-50 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#2563EB] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">ME MFO</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.mfo_breakdown?.me || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-bold text-amber-600 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.mfo_breakdown?.me || 0, selectedSisterType.totals?.total_mfo || 0)"></td>
                                                            </tr>
                                                            <tr @click="selectSisterMfoProp('ae_mfo')"
                                                                :class="sisterSelectedMfoProp === 'ae_mfo' ? 'bg-emerald-50 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#10B981] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">AE MFO</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.mfo_breakdown?.ae || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-bold text-amber-600 tabular-nums"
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
                                                            <tr @click="openDailyModal(v.vessel_id)"
                                                                class="hover:bg-amber-50/40 cursor-pointer transition-colors">
                                                                <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                                    <span class="h-2 w-2 rounded-full shrink-0"
                                                                          :style="'background-color: ' + getPropComponentConfig(sisterSelectedMfoProp).color"></span>
                                                                    <span class="font-bold text-gray-900" x-text="v.vessel_id"></span>
                                                                    <span class="text-[11px] text-gray-500" x-text="'(' + v.vessel_name + ')'"></span>
                                                                </td>
                                                                <td class="py-1.5 text-right font-semibold text-gray-900 tabular-nums whitespace-nowrap">
                                                                    <span x-text="formatNumber(v.metrics?.[sisterSelectedMfoProp] || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 text-right font-bold text-amber-600 tabular-nums whitespace-nowrap"
                                                                    x-text="getPercentage(v.metrics?.[sisterSelectedMfoProp] || 0, getSisterPropTotal(sisterSelectedMfoProp))"></td>
                                                            </tr>
                                                        </template>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>

                                        <!-- KANAN: Doughnut Proporsi HSD -->
                                        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                                            <div class="flex items-center justify-between border-b border-gray-100 pb-2 mb-3">
                                                <div class="flex items-center gap-2">
                                                    <span class="h-2.5 w-2.5 rounded-xs bg-blue-600"></span>
                                                    <h5 class="text-xs font-bold uppercase tracking-wider text-gray-700">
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
                                                                :class="sisterSelectedHsdProp === 'boiler_hsd' ? 'bg-orange-50 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#EA580C] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">Boiler HSD</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.hsd_breakdown?.boiler || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-bold text-blue-600 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.hsd_breakdown?.boiler || 0, selectedSisterType.totals?.total_hsd || 0)"></td>
                                                            </tr>
                                                            <tr @click="selectSisterHsdProp('me_hsd')"
                                                                :class="sisterSelectedHsdProp === 'me_hsd' ? 'bg-blue-50 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#2563EB] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">ME HSD</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.hsd_breakdown?.me || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-bold text-blue-600 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.hsd_breakdown?.me || 0, selectedSisterType.totals?.total_hsd || 0)"></td>
                                                            </tr>
                                                            <tr @click="selectSisterHsdProp('ae_hsd')"
                                                                :class="sisterSelectedHsdProp === 'ae_hsd' ? 'bg-emerald-50 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#10B981] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">AE HSD</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.hsd_breakdown?.ae || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-bold text-blue-600 tabular-nums"
                                                                    x-text="getPercentage(selectedSisterType.hsd_breakdown?.ae || 0, selectedSisterType.totals?.total_hsd || 0)"></td>
                                                            </tr>
                                                            <tr @click="selectSisterHsdProp('genset_consum_hsd')"
                                                                :class="sisterSelectedHsdProp === 'genset_consum_hsd' ? 'bg-purple-50 font-semibold' : 'hover:bg-gray-50'"
                                                                class="cursor-pointer transition-colors">
                                                                <td class="py-1.5 px-1.5 flex items-center gap-1.5">
                                                                    <span class="h-2.5 w-2.5 rounded-full bg-[#7C3AED] shrink-0"></span>
                                                                    <span class="font-medium text-gray-900">Genset HSD</span>
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-semibold tabular-nums">
                                                                    <span x-text="formatNumber(selectedSisterType.hsd_breakdown?.genset || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 px-1.5 text-right font-bold text-blue-600 tabular-nums"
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
                                                            <tr @click="openDailyModal(v.vessel_id)"
                                                                class="hover:bg-blue-50/40 cursor-pointer transition-colors">
                                                                <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                                    <span class="h-2 w-2 rounded-full shrink-0"
                                                                          :style="'background-color: ' + getPropComponentConfig(sisterSelectedHsdProp).color"></span>
                                                                    <span class="font-bold text-gray-900" x-text="v.vessel_id"></span>
                                                                    <span class="text-[11px] text-gray-500" x-text="'(' + v.vessel_name + ')'"></span>
                                                                </td>
                                                                <td class="py-1.5 text-right font-semibold text-gray-900 tabular-nums whitespace-nowrap">
                                                                    <span x-text="formatNumber(v.metrics?.[sisterSelectedHsdProp] || 0)"></span> L
                                                                </td>
                                                                <td class="py-1.5 text-right font-bold text-blue-600 tabular-nums whitespace-nowrap"
                                                                    x-text="getPercentage(v.metrics?.[sisterSelectedHsdProp] || 0, getSisterPropTotal(sisterSelectedHsdProp))"></td>
                                                            </tr>
                                                        </template>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- 4. TABEL KOMPARASI METRIK & DEVIASI ANTAR-KAPAL DALAM TIPE SISTER -->
                                <div class="pt-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                        <div>
                                            <h4 class="text-sm font-bold text-gray-800">
                                                Tabel Komparasi Metrik &amp; Indikator Deviasi — <span x-text="selectedSisterType.name"></span> ({{ $reportMonthLabel }})
                                            </h4>
                                            <p class="text-xs text-gray-500">
                                                Persentase deviasi menghitung selisih tiap kapal terhadap rata-rata grup <span x-text="selectedSisterType.name"></span>. Klik nama kapal untuk membuka rincian harian.
                                            </p>
                                        </div>
                                    </div>

                                    <div class="overflow-x-auto rounded-lg border border-gray-200 shadow-2xs">
                                        <table class="min-w-full divide-y divide-gray-200 text-xs">
                                            <thead class="bg-gray-50 text-[11px] font-semibold uppercase tracking-wider text-gray-600">
                                                <tr>
                                                    <th scope="col" class="px-3 py-3 text-left whitespace-nowrap">Kapal</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">Hari Aktif</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap bg-indigo-50/60 text-indigo-900">Eff. Steam (Jam)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap bg-indigo-50/60 text-indigo-900">Jarak (NM)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap bg-amber-50/70 text-amber-900">Total MFO (L)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap bg-blue-50/70 text-blue-900">Total HSD (L)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">ME MFO</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">ME HSD</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">AE MFO</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap">AE HSD</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap bg-purple-50/60 text-purple-900">Avg ME (L/Jam)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap bg-emerald-50/60 text-emerald-900">Avg AE (L/Hari)</th>
                                                    <th scope="col" class="px-3 py-3 text-right whitespace-nowrap bg-teal-50/60 text-teal-900">Avg L/NM</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-200 bg-white text-gray-700">
                                                <template x-for="vessel in selectedSisterType.vessels" :key="vessel.vessel_id">
                                                    <tr class="hover:bg-blue-50/40 transition-colors cursor-pointer"
                                                        :class="!vessel.has_data ? 'opacity-60 bg-gray-50/50' : ''"
                                                        @click="openDailyModal(vessel.vessel_id)">
                                                        <td class="px-3 py-2.5 whitespace-nowrap">
                                                            <div class="flex items-center gap-2">
                                                                <span class="h-2 w-2 rounded-full shrink-0"
                                                                      :class="vessel.has_data ? 'bg-emerald-500' : 'bg-gray-300'"></span>
                                                                <div>
                                                                    <div class="font-bold text-gray-900 hover:text-blue-600 hover:underline" x-text="vessel.vessel_id"></div>
                                                                    <div class="text-[10px] text-gray-500" x-text="vessel.vessel_name"></div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap font-medium tabular-nums">
                                                            <span x-text="vessel.metrics.total_days"></span> hr
                                                        </td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap font-medium tabular-nums bg-indigo-50/20">
                                                            <span x-text="formatNumber(vessel.metrics.total_steam_time)"></span>
                                                        </td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap font-medium tabular-nums bg-indigo-50/20">
                                                            <span x-text="formatNumber(vessel.metrics.total_steam_dist)"></span>
                                                        </td>
                                                        <!-- Total MFO + Deviasi -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap bg-amber-50/20">
                                                            <div class="font-bold text-gray-900 tabular-nums" x-text="formatNumber(vessel.metrics.total_mfo)"></div>
                                                            <template x-if="vessel.deviations?.total_mfo !== null && vessel.deviations?.total_mfo !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.2 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.total_mfo)"
                                                                      x-text="formatDeviation(vessel.deviations.total_mfo)"></span>
                                                            </template>
                                                        </td>
                                                        <!-- Total HSD + Deviasi -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap bg-blue-50/20">
                                                            <div class="font-bold text-gray-900 tabular-nums" x-text="formatNumber(vessel.metrics.total_hsd)"></div>
                                                            <template x-if="vessel.deviations?.total_hsd !== null && vessel.deviations?.total_hsd !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.2 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.total_hsd)"
                                                                      x-text="formatDeviation(vessel.deviations.total_hsd)"></span>
                                                            </template>
                                                        </td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums" x-text="formatNumber(vessel.metrics.me_mfo)"></td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums" x-text="formatNumber(vessel.metrics.me_hsd)"></td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums" x-text="formatNumber(vessel.metrics.ae_mfo)"></td>
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums" x-text="formatNumber(vessel.metrics.ae_hsd)"></td>
                                                        <!-- Avg ME L/Jam + Deviasi -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap bg-purple-50/20">
                                                            <div class="font-bold text-purple-950 tabular-nums" x-text="formatNumber(vessel.metrics.avg_me_per_hour)"></div>
                                                            <template x-if="vessel.deviations?.avg_me_per_hour !== null && vessel.deviations?.avg_me_per_hour !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.2 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.avg_me_per_hour)"
                                                                      x-text="formatDeviation(vessel.deviations.avg_me_per_hour)"></span>
                                                            </template>
                                                        </td>
                                                        <!-- Avg AE L/Hari + Deviasi -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap bg-emerald-50/20">
                                                            <div class="font-bold text-emerald-950 tabular-nums" x-text="formatNumber(vessel.metrics.avg_ae_per_day)"></div>
                                                            <template x-if="vessel.deviations?.avg_ae_per_day !== null && vessel.deviations?.avg_ae_per_day !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.2 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.avg_ae_per_day)"
                                                                      x-text="formatDeviation(vessel.deviations.avg_ae_per_day)"></span>
                                                            </template>
                                                        </td>
                                                        <!-- Avg L/NM + Deviasi -->
                                                        <td class="px-3 py-2.5 text-right whitespace-nowrap bg-teal-50/20">
                                                            <div class="font-bold text-teal-950 tabular-nums" x-text="formatNumber(vessel.metrics.avg_l_nm)"></div>
                                                            <template x-if="vessel.deviations?.avg_l_nm !== null && vessel.deviations?.avg_l_nm !== undefined">
                                                                <span class="inline-block rounded px-1.5 py-0.2 text-[10px] font-bold tabular-nums"
                                                                      :class="getDeviationBadgeClass(vessel.deviations.avg_l_nm)"
                                                                      x-text="formatDeviation(vessel.deviations.avg_l_nm)"></span>
                                                            </template>
                                                        </td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                            <tfoot class="border-t-2 border-gray-200 text-xs">
                                                <tr class="bg-gray-100 font-semibold text-gray-800">
                                                    <th scope="row" class="px-3 py-2.5 text-left whitespace-nowrap">
                                                        Total Kelompok (<span x-text="selectedSisterType.name"></span>)
                                                    </th>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="(selectedSisterType.totals?.total_days || 0) + ' hr'"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.total_steam_time || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.total_steam_dist || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums text-amber-900" x-text="formatNumber(selectedSisterType.totals?.total_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums text-blue-900" x-text="formatNumber(selectedSisterType.totals?.total_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.me_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.me_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.ae_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.totals?.ae_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right text-gray-400">-</td>
                                                    <td class="px-3 py-2.5 text-right text-gray-400">-</td>
                                                    <td class="px-3 py-2.5 text-right text-gray-400">-</td>
                                                </tr>
                                                <tr class="bg-indigo-50 font-bold text-indigo-950">
                                                    <th scope="row" class="px-3 py-2.5 text-left whitespace-nowrap">
                                                        Rata-rata Benchmark Grup (per Kapal Aktif)
                                                    </th>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.total_days || 0) + ' hr'"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.total_steam_time || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.total_steam_dist || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums text-amber-800" x-text="formatNumber(selectedSisterType.averages?.total_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums text-blue-800" x-text="formatNumber(selectedSisterType.averages?.total_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.me_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.me_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.ae_mfo || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums" x-text="formatNumber(selectedSisterType.averages?.ae_hsd || 0)"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums text-purple-900" x-text="formatNumber(selectedSisterType.averages?.avg_me_per_hour || 0) + ' L/hr'"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums text-emerald-900" x-text="formatNumber(selectedSisterType.averages?.avg_ae_per_day || 0) + ' L/day'"></td>
                                                    <td class="px-3 py-2.5 text-right tabular-nums text-teal-900" x-text="formatNumber(selectedSisterType.averages?.avg_l_nm || 0) + ' L/NM'"></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
