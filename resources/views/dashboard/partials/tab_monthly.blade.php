            <!-- Top Dashboard Overview Grid: Left (MFO & HSD Doughnuts) vs Right (YTD & Top 10) -->
            <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <!-- SISI KIRI: Doughnut MFO & HSD Bersebelahan -->
                <div class="grid h-full grid-cols-1 gap-4 sm:grid-cols-2">
                    <!-- Kolom MFO -->
                    <div class="flex h-full flex-col gap-3">
                        <!-- Total Konsumsi MFO Card -->
                        <div class="rounded-lg bg-amber-500 px-4 py-3 text-white shadow-sm">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-100">Total Konsumsi MFO</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums">
                                <span x-text="formatNumber(mainSummary.total_mfo)"></span> <span class="text-xl font-semibold text-white">L</span>
                            </p>
                        </div>

                        <!-- Doughnut MFO Box -->
                        <div class="flex flex-1 flex-col items-center justify-between rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                            <div class="w-full flex items-center justify-between border-b border-gray-100 pb-2 mb-2">
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-700">Proporsi MFO</h4>
                                <span class="text-[10px] text-gray-400">Bulanan</span>
                            </div>
                            <div class="relative h-44 w-44 my-1 flex-shrink-0 flex items-center justify-center">
                                <canvas id="mainMfoChart"></canvas>
                            </div>
                            <!-- Tabel Detail Breakdown MFO di Bawah Chart -->
                            <div class="w-full mt-3 overflow-x-auto border-t border-gray-100 pt-2">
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
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#F59E0B] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">Boiler</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.mfo_breakdown.boiler)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-amber-600 whitespace-nowrap" x-text="getPercentage(mainSummary.mfo_breakdown.boiler, mainSummary.total_mfo)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#2563EB] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">ME</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.mfo_breakdown.me)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-blue-600 whitespace-nowrap" x-text="getPercentage(mainSummary.mfo_breakdown.me, mainSummary.total_mfo)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#10B981] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">AE</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.mfo_breakdown.ae)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-emerald-600 whitespace-nowrap" x-text="getPercentage(mainSummary.mfo_breakdown.ae, mainSummary.total_mfo)"></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Kolom HSD -->
                    <div class="flex h-full flex-col gap-3">
                        <!-- Total Konsumsi HSD Card -->
                        <div class="rounded-lg bg-blue-600 px-4 py-3 text-white shadow-sm">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-blue-100">Total Konsumsi HSD</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums">
                                <span x-text="formatNumber(mainSummary.total_hsd)"></span> <span class="text-xl font-semibold text-white">L</span>
                            </p>
                        </div>

                        <!-- Doughnut HSD Box -->
                        <div class="flex flex-1 flex-col items-center justify-between rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                            <div class="w-full flex items-center justify-between border-b border-gray-100 pb-2 mb-2">
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-gray-700">Proporsi HSD</h4>
                                <span class="text-[10px] text-gray-400">Bulanan</span>
                            </div>
                            <div class="relative h-44 w-44 my-1 flex-shrink-0 flex items-center justify-center">
                                <canvas id="mainHsdChart"></canvas>
                            </div>
                            <!-- Tabel Detail Breakdown HSD di Bawah Chart -->
                            <div class="w-full mt-3 overflow-x-auto border-t border-gray-100 pt-2">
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
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#EA580C] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">Boiler</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.boiler)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-orange-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.boiler, mainSummary.total_hsd)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#2563EB] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">ME</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.me)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-blue-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.me, mainSummary.total_hsd)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#10B981] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">AE</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.ae)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-emerald-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.ae, mainSummary.total_hsd)"></td>
                                        </tr>
                                        <tr>
                                            <td class="py-1.5 flex items-center gap-1.5 whitespace-nowrap">
                                                <span class="h-2 w-2 rounded-full bg-[#7C3AED] flex-shrink-0"></span>
                                                <span class="font-medium text-gray-900">Genset</span>
                                            </td>
                                            <td class="py-1.5 text-right font-semibold text-gray-900 whitespace-nowrap">
                                                <span x-text="formatNumber(mainSummary.hsd_breakdown.genset)"></span> L
                                            </td>
                                            <td class="py-1.5 text-right font-bold text-purple-600 whitespace-nowrap" x-text="getPercentage(mainSummary.hsd_breakdown.genset, mainSummary.total_hsd)"></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SISI KANAN: Bar Chart YTD & Top 10 Vessel Horizontal Bar Chart -->
                <div class="flex h-full flex-col gap-4">
                    <!-- Card 1: YTD Bar Chart -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                            <div>
                                <h4 class="text-sm font-semibold text-gray-800">Tren Konsumsi {{ $reportYear }}</h4>
                                <p class="text-[11px] text-gray-500">Januari – {{ $reportMonthLabel }}</p>
                            </div>
                            <div class="flex items-center gap-3 text-xs">
                                <span class="inline-flex items-center gap-1 text-gray-600">
                                    <span class="h-2.5 w-2.5 rounded-sm bg-[#F59E0B]"></span> MFO
                                </span>
                                <span class="inline-flex items-center gap-1 text-gray-600">
                                    <span class="h-2.5 w-2.5 rounded-sm bg-[#2563EB]"></span> HSD
                                </span>
                            </div>
                        </div>
                        <div class="relative h-48 w-full mt-3">
                            <canvas id="mainYtdBarChart"></canvas>
                        </div>
                    </div>

                    <!-- Card 2: Top 5 Vessel Horizontal Bar Chart -->
                    <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm hover:border-gray-300 transition-colors cursor-pointer"
                         @click="openAllVesselsModal()">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                            <div>
                                <h4 class="text-sm font-semibold text-gray-800">Top 5 Vessel</h4>
                                <p class="text-[11px] text-gray-500">Konsumsi {{ $reportMonthLabel }}</p>
                            </div>
                            <!-- Toggle Button MFO / HSD -->
                            <div class="inline-flex rounded-md shadow-sm p-0.5 bg-gray-100" role="group" @click.stop>
                                <button type="button"
                                        @click.stop="setTopVesselFuel('mfo')"
                                        :class="topVesselFuel === 'mfo' ? 'bg-amber-500 text-white font-bold shadow-sm' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                        class="px-3 py-1 text-xs rounded transition-colors duration-150">
                                    MFO
                                </button>
                                <button type="button"
                                        @click.stop="setTopVesselFuel('hsd')"
                                        :class="topVesselFuel === 'hsd' ? 'bg-blue-600 text-white font-bold shadow-sm' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                        class="px-3 py-1 text-xs rounded transition-colors duration-150">
                                    HSD
                                </button>
                            </div>
                        </div>
                        <div class="relative mt-2 h-40 w-full">
                            <canvas id="mainTopVesselChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div>
                <div class="mt-6 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-xl font-semibold">Konsumsi {{ $reportMonthLabel }}</h2>
                        <p class="mt-1 text-sm text-gray-600">{{ $consumptions->count() }} vessel tercatat.</p>
                    </div>
                    <div class="flex flex-col items-end gap-2">
                        @if($lastSyncedAt)
                            <p class="text-sm text-gray-500">
                                Data terakhir disinkronkan: {{ $lastSyncedAt->format('d M Y H:i') }} WIB
                            </p>
                        @endif
                        <input type="text" x-model="search" placeholder="Filter Vessel ID..." class="border border-gray-300 rounded-md px-3 py-2 text-sm font-normal focus:outline-none focus:ring-2 focus:ring-blue-600 focus:border-blue-600">
                    </div>
                </div>

                @if($consumptions->isEmpty())
                    <p class="mt-6 rounded-md bg-gray-50 p-4 text-gray-500">
                        Belum ada data konsumsi untuk bulan yang dipilih.
                    </p>
                @else
                    <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">
                                <tr>
                                    <th scope="col" class="whitespace-nowrap px-4 py-3">Vessel ID</th>
                                    @foreach($columns as $label)
                                        <th scope="col" class="whitespace-nowrap px-4 py-3 text-right">{{ $label }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white text-gray-700">
                                @foreach($consumptions as $consumption)
                                    <tr x-show="search === '' || '{{ strtolower(addslashes($consumption->vessel_id)) }}'.includes(search.toLowerCase())" class="hover:bg-gray-50">
                                        <td class="whitespace-nowrap px-4 py-3 font-semibold text-gray-900 cursor-pointer hover:text-blue-600 hover:underline"
                                            @click="openDailyModal('{{ $consumption->vessel_id }}')">
                                            {{ $consumption->vessel_id }}
                                        </td>
                                        @foreach($columns as $column => $label)
                                            <td id="cell-{{ $consumption->vessel_id }}-{{ $column }}"
                                                @click="openDailyModal('{{ $consumption->vessel_id }}')"
                                                class="whitespace-nowrap px-4 py-3 text-right cursor-pointer hover:bg-blue-100 hover:text-blue-700 font-medium transition-colors">
                                                <span x-text="formatNumber(@js($consumption->{$column}))"></span>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-blue-50 font-semibold text-gray-800">
                                <tr>
                                    <th scope="row" class="whitespace-nowrap px-4 py-3 text-left">Total</th>
                                    @foreach($columns as $column => $label)
                                        <td id="footer-total-{{ $column }}" class="whitespace-nowrap px-4 py-3 text-right">
                                            <span x-text="formatNumber(@js($totalConsumption[$column]))"></span>
                                        </td>
                                    @endforeach
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>
