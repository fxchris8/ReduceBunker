<div class="flex flex-wrap items-end justify-between gap-4">
    <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-end gap-2">
        <input type="hidden" name="tab" :value="activeTab">
        <div x-data="monthPicker(@js($reportMonth))">
            <label for="report_month_trigger" class="mb-1 block text-xs font-medium text-gray-700">
                Bulan Laporan
            </label>
            <input type="hidden" id="report_month" name="report_month" value="{{ $reportMonth }}" :value="selectedMonth">
            <button type="button"
                    id="report_month_trigger"
                    x-ref="trigger"
                    popovertarget="dashboard-month-picker"
                    class="flex w-60 items-center justify-between gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-left text-sm text-gray-900 transition-colors hover:border-gray-400 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                <span class="inline-flex items-center gap-2">
                    <i class="fas fa-calendar-alt text-xs text-gray-500" aria-hidden="true"></i>
                    <span x-text="formattedLabel">{{ $reportMonthLabel }}</span>
                </span>
                <i class="fas fa-chevron-down text-[11px] text-gray-400" aria-hidden="true"></i>
            </button>

            <div id="dashboard-month-picker"
                 x-ref="popover"
                 popover="auto"
                 @beforetoggle="onPopoverToggle($event)"
                 class="modern-month-picker w-72 max-w-[calc(100vw-1rem)] rounded-lg border border-gray-200 bg-white p-3 shadow-xl">
                <div class="mb-2.5 flex items-center justify-between border-b border-gray-100 pb-2">
                    <button type="button"
                            @click="prevYear()"
                            class="inline-flex h-7 w-7 items-center justify-center rounded-md text-gray-600 transition-colors hover:bg-gray-100 hover:text-gray-900"
                            aria-label="Tahun sebelumnya">
                        <i class="fas fa-chevron-left text-xs" aria-hidden="true"></i>
                    </button>
                    <span class="text-sm font-semibold tabular-nums text-gray-900" x-text="viewYear">{{ substr($reportMonth, 0, 4) }}</span>
                    <button type="button"
                            @click="nextYear()"
                            class="inline-flex h-7 w-7 items-center justify-center rounded-md text-gray-600 transition-colors hover:bg-gray-100 hover:text-gray-900"
                            aria-label="Tahun berikutnya">
                        <i class="fas fa-chevron-right text-xs" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="grid grid-cols-3 gap-1.5">
                    <template x-for="(label, idx) in monthShortNames" :key="label">
                        <button type="button"
                                @click="selectMonth(idx)"
                                :aria-pressed="isSelected(idx) ? 'true' : 'false'"
                                :class="isSelected(idx)
                                    ? 'bg-brand-600 text-white font-semibold shadow-sm'
                                    : (isCurrentMonth(idx)
                                        ? 'bg-brand-50 text-brand-700 font-semibold ring-1 ring-inset ring-brand-200 hover:bg-brand-100'
                                        : 'text-gray-700 hover:bg-gray-100')"
                                class="rounded-md px-2 py-2 text-xs transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-600"
                                x-text="label"></button>
                    </template>
                </div>

                <div class="mt-2.5 flex items-center justify-between border-t border-gray-100 pt-2">
                    <button type="button"
                            @click="selectCurrentMonth()"
                            class="rounded px-2 py-1 text-xs font-medium text-brand-600 transition-colors hover:bg-brand-50 hover:text-brand-700">
                        Bulan ini
                    </button>
                    <button type="button"
                            popovertarget="dashboard-month-picker"
                            popovertargetaction="hide"
                            class="rounded px-2 py-1 text-xs font-medium text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-700">
                        Tutup
                    </button>
                </div>
            </div>

            @error('report_month')
                <p class="mt-1 text-xs text-red-600">Format bulan tidak valid.</p>
            @enderror
        </div>
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700 transition-colors">
            Tampilkan
        </button>
        <a href="{{ route('dashboard.export', ['report_month' => $reportMonth]) }}"
           target="_blank"
           class="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 inline-flex items-center gap-2 transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
            <span>Download</span>
        </a>
    </form>

    @if(!empty($missingDates))
        <div x-data="{ syncModalOpen: false, selectedDate: '{{ end($missingDates) }}', submitting: false }">
            <button type="button"
                @click="syncModalOpen = true"
                class="rounded-md bg-amber-500 hover:bg-amber-600 px-4 py-2 text-sm text-white font-medium inline-flex items-center gap-2 transition-colors">
                <i class="fas fa-arrows-rotate text-xs"></i>
                <span>Sync Data ({{ count($missingDates) }})</span>
            </button>

            <!-- Modal Sync -->
            <div x-show="syncModalOpen" x-cloak @keydown.escape.window="if (!submitting) syncModalOpen = false" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <!-- Backdrop -->
                <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity" @click="if (!submitting) syncModalOpen = false"></div>

                <!-- Modal Content -->
                <div class="relative bg-white rounded-lg border border-gray-200 w-full max-w-md overflow-hidden z-10" @click.stop>
                    <div class="bg-gray-800 px-4 py-3 flex items-center justify-between text-white">
                        <h3 class="font-semibold text-sm flex items-center gap-2">
                            <i class="fas fa-arrows-rotate text-amber-400"></i>
                            <span>Sinkronisasi Data Bunker</span>
                        </h3>
                        <button type="button" @click="if (!submitting) syncModalOpen = false" class="text-gray-400 hover:text-white">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>

                    <form method="POST" action="{{ route('dashboard.sync-date') }}" @submit="submitting = true" class="p-4 space-y-4">
                        @csrf
                        <div>
                            <p class="text-xs text-gray-500 mb-2">Ditemukan data yang belum tersinkronisasi di bulan ini. Sinkronisasi akan menarik keempat laporan maritim (Arrival, Departure, At Sea, dan In Port) untuk tanggal terpilih.</p>
                            <label for="sync_date" class="block text-sm font-medium text-gray-700 mb-1">
                                Pilih Tanggal:
                            </label>
                            <select id="sync_date" name="date" x-model="selectedDate" class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                                @foreach($missingDates as $mDate)
                                    <option value="{{ $mDate }}">
                                        {{ \Carbon\Carbon::parse($mDate)->locale('id')->translatedFormat('l, d F Y') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-200">
                            <button type="button"
                                @click="syncModalOpen = false"
                                :disabled="submitting"
                                class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-md">
                                Batal
                            </button>
                            <button type="submit"
                                :disabled="submitting"
                                class="rounded-md bg-amber-500 hover:bg-amber-600 px-4 py-2 text-white text-sm font-medium inline-flex items-center gap-2 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                                <i class="fas fa-arrows-rotate" :class="{ 'fa-spin': submitting }"></i>
                                <span x-text="submitting ? 'Menyinkronkan...' : 'Mulai Sinkronisasi'">Mulai Sinkronisasi</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
