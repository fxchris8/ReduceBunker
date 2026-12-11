<x-modal id="detailModal" title-id="modal-vessel-id" max-width="48rem" close-label="Tutup detail">
    <x-slot:header>
        <p class="mb-0.5 text-xs uppercase tracking-widest text-gray-400">Fuel Consumption Detail</p>
        <h3 id="modal-vessel-id" class="text-lg font-bold leading-tight text-white"></h3>
        <span id="modal-vessel-type" class="text-xs text-gray-300"></span>
        <div id="modal-extra-info" class="mt-0.5 text-xs text-gray-400"></div>
    </x-slot:header>

    <div class="hidden border-b border-gray-200 bg-white px-5 py-3" id="anomalies-section-wrapper">
        <button type="button" data-toggle-anomalies class="flex items-center text-xs font-semibold text-brand-600 transition-colors hover:text-brand-700 focus:outline-none">
            <span>Informasi Blok Warna</span>
            <svg id="anomalies-toggle-icon" class="ml-1 h-4 w-4 transform transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </button>
        <div id="anomalies-content" class="mt-2 hidden max-h-48 overflow-y-auto rounded-md border-gray-700 bg-gray-900 p-3 shadow-inner"></div>
    </div>

    <div class="flex border-b border-gray-200">
        <button type="button" data-consumption-tab="me" id="tab-me"
                class="tab-btn flex-1 border-b-2 border-brand-600 py-3 text-center text-sm font-semibold uppercase text-brand-600 transition-colors">
            Main Engine (ME)
        </button>
        <button type="button" data-consumption-tab="ae" id="tab-ae"
                class="tab-btn flex-1 border-b-2 border-transparent py-3 text-center text-sm font-semibold uppercase text-gray-500 transition-colors hover:text-gray-700">
            Auxiliary Engine (AE)
        </button>
        <button type="button" data-consumption-tab="genset" id="tab-genset"
                class="tab-btn flex-1 border-b-2 border-transparent py-3 text-center text-sm font-semibold uppercase text-gray-500 transition-colors hover:text-gray-700">
            Genset
        </button>
    </div>

    <div class="flex-1 overflow-y-auto px-5 py-4 tabular-nums">
        {{-- ME TAB --}}
        <div id="tab-content-me">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div class="overflow-hidden rounded-lg border border-gray-200">
                    <div class="bg-gray-800 px-4 py-2"><span class="text-xs font-bold uppercase tracking-wider text-gray-200">Baseline</span></div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">BL ME (L/Hour)</span>
                            <span id="me-bl-lhour" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">BL ME (L/Day)</span>
                            <span id="me-bl-lday" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">BL L/Nm</span>
                            <span id="me-bl-lnm" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                    </div>
                </div>
                <div class="overflow-hidden rounded-lg border border-gray-200">
                    <div class="bg-gray-800 px-4 py-2"><span class="text-xs font-bold uppercase tracking-wider text-gray-200">Operational</span></div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">Steam Time (Hours)</span>
                            <span id="me-steam-time" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">Maneuvering Time (Hours)</span>
                            <span id="me-manuev-time" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">Propeller Slip (%)</span>
                            <span id="me-prop-slip" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div id="me-ship-speed-row" class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">Ship Speed</span>
                            <span id="me-ship-speed" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                    </div>
                </div>
                <div class="overflow-hidden rounded-lg border border-gray-200">
                    <div class="bg-gray-800 px-4 py-2"><span class="text-xs font-bold uppercase tracking-wider text-gray-200">Consumption</span></div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">MFO</span>
                            <span id="me-mfo" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">HSD</span>
                            <span id="me-hsd" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between bg-yellow-100 px-4 py-2.5">
                            <div class="flex items-center gap-1.5">
                                <button type="button" id="me-ideal-toggle" data-toggle-detail="me-ideal" aria-label="Rincian Ideal Consumption Static"
                                        class="text-gray-500 hover:text-gray-700">
                                    <svg id="me-ideal-arrow" xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 transition-transform"
                                         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                    </svg>
                                </button>
                                <span class="text-sm font-bold text-gray-700">Ideal Consumption (Static)</span>
                            </div>
                            <span id="me-ideal-cost" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div id="me-ideal-detail" class="hidden border-t border-yellow-200 bg-yellow-100 px-4 py-2.5">
                            <div class="space-y-1 text-xs text-gray-800">
                                <div class="mb-1 border-b border-yellow-200 pb-1 italic text-gray-600">
                                    BL ME (L/Hour) x (Steam Time + Maneuvering Time)
                                </div>
                                <div id="me-ideal-calc" class="font-semibold text-gray-700"></div>
                            </div>
                        </div>
                        <div id="me-ideal-dynamic-row" class="flex items-center justify-between border-t border-yellow-200 bg-yellow-100 px-4 py-2.5">
                            <div class="flex items-center gap-1.5">
                                <button type="button" id="me-ideal-dynamic-toggle" data-toggle-detail="me-ideal-dynamic" aria-label="Rincian Ideal Consumption Dynamic"
                                        class="text-gray-500 hover:text-gray-700">
                                    <svg id="me-ideal-dynamic-arrow" xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 transition-transform"
                                         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                    </svg>
                                </button>
                                <span class="text-sm font-bold text-gray-700">Ideal Consumption (Dynamic)</span>
                            </div>
                            <span id="me-ideal-dynamic" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div id="me-ideal-dynamic-detail" class="hidden border-t border-yellow-200 bg-yellow-100 px-4 py-2.5">
                            <div class="space-y-1 text-xs text-gray-800">
                                <div class="mb-1 border-b border-yellow-200 pb-1 italic text-gray-600">
                                    BL ME Dynamic (L/Hour) x (Steam Time + Maneuvering Time)
                                </div>
                                <div id="me-ideal-dynamic-calc" class="font-semibold text-gray-700"></div>
                            </div>
                        </div>
                        <div class="flex items-center justify-between bg-yellow-100 px-4 py-2.5">
                            <span class="text-sm font-bold text-gray-700">Total Consumption</span>
                            <span id="me-total" class="text-sm font-bold text-gray-700"></span>
                        </div>
                        <div class="flex items-center justify-between bg-yellow-100 px-4 py-2.5">
                            <span class="text-sm font-bold text-gray-700">Excess</span>
                            <span id="me-excess" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                    </div>
                </div>
                <div id="me-lnm-card" class="overflow-hidden rounded-lg border border-gray-200">
                    <div class="bg-gray-800 px-4 py-2"><span class="text-xs font-bold uppercase tracking-wider text-gray-200">L/Nm</span></div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">BL L/Nm</span>
                            <span id="me-lnm-bl" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">STEAM. DIST.</span>
                            <span id="me-steam-dist" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between bg-yellow-100 px-4 py-2.5">
                            <div class="flex items-center gap-1.5">
                                <button type="button" id="me-lnm-toggle" data-toggle-detail="me-lnm" aria-label="Rincian Aktual L per Nm"
                                        class="text-gray-500 hover:text-gray-700">
                                    <svg id="me-lnm-arrow" xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 transition-transform"
                                         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                    </svg>
                                </button>
                                <span class="text-sm font-bold text-gray-700">Aktual L/Nm</span>
                            </div>
                            <span id="me-lnm-aktual" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div id="me-lnm-detail" class="hidden border-t border-yellow-200 bg-yellow-100 px-4 py-2.5">
                            <div class="space-y-1 text-xs text-gray-800">
                                <div id="me-lnm-formula" class="mb-1 border-b border-yellow-200 pb-1 italic text-gray-600">
                                    ME Fuel / Steam Distance
                                </div>
                                <div id="me-lnm-calc" class="font-semibold text-gray-700"></div>
                            </div>
                        </div>
                        <div class="flex items-center justify-between bg-yellow-100 px-4 py-2.5">
                            <span class="text-sm font-bold text-gray-700">Excess L/Nm (%)</span>
                            <span id="me-lnm-exceed" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between bg-yellow-100 px-4 py-2.5">
                            <span class="text-sm font-bold text-gray-700">Excess L/Nm</span>
                            <span id="me-lnm-exceed-abs" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- AE TAB --}}
        <div id="tab-content-ae" class="hidden">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div class="overflow-hidden rounded-lg border border-gray-200">
                    <div class="bg-gray-800 px-4 py-2"><span class="text-xs font-bold uppercase tracking-wider text-gray-200">Baseline</span></div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">BL AE (L/Hour)</span>
                            <span id="ae-bl-lhour" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">BL AE (L/Day)</span>
                            <span id="ae-bl-lday" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">BL L/Nm</span>
                            <span id="ae-bl-lnm" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">BL AE 1 REEFER</span>
                            <span id="ae-bl-reffer" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">BL AE 2 REEFER (PARALLEL)</span>
                            <span id="ae-bl-parallel2" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                    </div>
                </div>
                <div class="overflow-hidden rounded-lg border border-gray-200">
                    <div class="bg-gray-800 px-4 py-2"><span class="text-xs font-bold uppercase tracking-wider text-gray-200">Consumption</span></div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">MFO</span>
                            <span id="ae-mfo" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">HSD</span>
                            <span id="ae-hsd" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between bg-yellow-100 px-4 py-2.5">
                            <span class="text-sm font-bold text-gray-700">Total Consumption</span>
                            <span id="ae-total" class="text-sm font-bold text-gray-700"></span>
                        </div>
                        <div class="flex items-center justify-between bg-yellow-100 px-4 py-2.5">
                            <span class="text-sm font-bold text-gray-800">Excess</span>
                            <span id="ae-excess" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between bg-yellow-100 px-4 py-2.5">
                            <div class="flex items-center gap-1.5">
                                <button type="button" id="ae-tolerance-toggle" data-toggle-detail="ae-tolerance" aria-label="Rincian Excess Tolerance AE"
                                        class="text-gray-500 hover:text-gray-700">
                                    <svg id="ae-tolerance-arrow" xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 transition-transform"
                                         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                    </svg>
                                </button>
                                <span class="text-sm font-bold text-gray-800">Excess Tolerance</span>
                            </div>
                            <span id="ae-excess-tolerance" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div id="ae-tolerance-detail" class="hidden border-t border-yellow-200 bg-yellow-100 px-4 py-2.5">
                            <div class="mb-1 border-b border-yellow-200 pb-1 text-xs italic text-gray-600">
                                BL AE (L/Day) + (AE Pararel Duration x BL AE (L/Hour)) - Total Consumption
                            </div>
                            <div id="ae-tolerance-calc" class="text-xs font-semibold text-gray-700"></div>
                        </div>
                    </div>
                </div>
                <div class="overflow-hidden rounded-lg border border-gray-200">
                    <div class="bg-gray-800 px-4 py-2"><span class="text-xs font-bold uppercase tracking-wider text-gray-200">Crane</span></div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">Total Crane</span>
                            <span id="ae-crane-qty" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">Crane Duration (Hours)</span>
                            <span id="ae-crane-dur" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                    </div>
                </div>
                <div class="overflow-hidden rounded-lg border border-gray-200">
                    <div class="bg-gray-800 px-4 py-2"><span class="text-xs font-bold uppercase tracking-wider text-gray-200">Operational</span></div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">Maneuvering Time (Hours)</span>
                            <span id="ae-manuev-time" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">AE Pararel Duration (Hours)</span>
                            <span id="ae-pararel-dur" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                    </div>
                </div>
                <div class="overflow-hidden rounded-lg border border-gray-200">
                    <div class="bg-gray-800 px-4 py-2"><span class="text-xs font-bold uppercase tracking-wider text-gray-200">AE Load</span></div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex items-center justify-between px-4 py-2.5"><span class="text-sm text-gray-500">Load A/E 1 (KW)</span><span id="ae-load1" class="text-sm font-semibold text-gray-800"></span></div>
                        <div class="flex items-center justify-between px-4 py-2.5"><span class="text-sm text-gray-500">Load A/E 2 (KW)</span><span id="ae-load2" class="text-sm font-semibold text-gray-800"></span></div>
                        <div class="flex items-center justify-between px-4 py-2.5"><span class="text-sm text-gray-500">Load A/E 3 (KW)</span><span id="ae-load3" class="text-sm font-semibold text-gray-800"></span></div>
                        <div class="flex items-center justify-between px-4 py-2.5"><span class="text-sm text-gray-500">Load A/E 4 (KW)</span><span id="ae-load4" class="text-sm font-semibold text-gray-800"></span></div>
                    </div>
                </div>
                <div class="overflow-hidden rounded-lg border border-gray-200">
                    <div class="bg-gray-800 px-4 py-2"><span class="text-xs font-bold uppercase tracking-wider text-gray-200">Reefer</span></div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex items-center justify-between px-4 py-2.5"><span class="text-sm text-gray-500">Reefer 20"</span><span id="ae-reefer20" class="text-sm font-semibold text-gray-800"></span></div>
                        <div class="flex items-center justify-between px-4 py-2.5"><span class="text-sm text-gray-500">Reefer 40"</span><span id="ae-reefer40" class="text-sm font-semibold text-gray-800"></span></div>
                        <div class="flex items-center justify-between px-4 py-2.5"><span class="text-sm font-bold text-gray-700">Total Reefer</span><span id="ae-reefer-total" class="text-sm font-bold text-gray-700"></span></div>
                    </div>
                </div>
            </div>
        </div>

        {{-- GENSET TAB --}}
        <div id="tab-content-genset" class="hidden">
            <div class="w-full">
                <div class="overflow-hidden rounded-lg border border-gray-200">
                    <div class="bg-gray-800 px-4 py-2"><span class="text-xs font-bold uppercase tracking-wider text-gray-200">Consumption</span></div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex items-center justify-between px-4 py-2.5">
                            <span class="text-sm text-gray-500">Genset Consumption HSD</span>
                            <span id="genset-hsd" class="text-sm font-semibold text-gray-800"></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="max-h-28 overflow-y-auto border-t border-gray-200 bg-gray-50 px-5 py-3">
        <div class="grid grid-cols-1 gap-4 text-sm md:grid-cols-3">
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-gray-700">Remarks</span>
                <p id="modal-remarks" class="mt-1 whitespace-pre-line text-xs text-gray-700"></p>
            </div>
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-gray-700">Deck Daily Work</span>
                <p id="modal-deck-work" class="mt-1 whitespace-pre-line text-xs text-gray-700"></p>
            </div>
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-gray-700">Engine Daily Work</span>
                <p id="modal-engine-work" class="mt-1 whitespace-pre-line text-xs text-gray-700"></p>
            </div>
        </div>
    </div>
</x-modal>
