@props([
    'defaultStartDate',
    'defaultEndDate',
])

<x-modal
    id="pullMaritimeModal"
    title="Tarik Baseline dari Maritime Report Analysis"
    title-id="maritime-modal-title"
    subtitle="Memperbarui rekomendasi Static Baseline (ME, AE, BL, Speed, Reefer) untuk seluruh armada kapal."
    max-width="64rem"
    close-label="Tutup modal">
    <div class="overflow-y-auto px-5 py-4">
        {{-- Periode Tanggal Analisis --}}
        <div class="mb-4 rounded-xl border border-slate-200 bg-slate-50 p-4">
            <div class="flex flex-wrap items-center gap-2">
                <div class="flex items-center gap-1.5 text-xs text-slate-600">
                    <label for="maritimeStartDate" class="font-medium">Mulai:</label>
                    <input type="date" id="maritimeStartDate" value="{{ $defaultStartDate }}" max="{{ today('Asia/Jakarta')->toDateString() }}"
                           class="rounded-lg border border-gray-300 px-2.5 py-1 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
                <div class="flex items-center gap-1.5 text-xs text-slate-600">
                    <label for="maritimeEndDate" class="font-medium">S/D:</label>
                    <input type="date" id="maritimeEndDate" value="{{ $defaultEndDate }}" max="{{ today('Asia/Jakarta')->toDateString() }}"
                           class="rounded-lg border border-gray-300 px-2.5 py-1 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
                <button type="button" data-fetch-maritime-preview
                        class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <span>Muat Ulang</span>
                </button>
            </div>
        </div>

        {{-- Loading State --}}
        <div id="maritimeLoadingState" class="py-12 text-center">
            <div class="mb-3 inline-block h-9 w-9 animate-spin rounded-full border-2 border-gray-300 border-t-brand-600"></div>
            <p class="text-sm font-semibold text-gray-700">Menganalisis data pelayaran seluruh armada kapal...</p>
            <p class="mt-1 text-xs text-gray-400">Menghitung kecepatan, laju ME, laju AE, dan reefer untuk seluruh kapal...</p>
        </div>

        {{-- Error State --}}
        <div id="maritimeErrorState" class="mb-4 hidden rounded-lg border border-red-200 bg-red-50 p-4 text-xs text-red-800">
            <div class="mb-1 flex items-center gap-2 font-bold text-red-900">
                <svg class="h-4 w-4 shrink-0 text-red-600" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.586l1.293 1.293a1 1 0 001.414-1.414L11.586 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                </svg>
                <span>Gagal Memuat Data</span>
            </div>
            <p id="maritimeErrorMessage">Terjadi kesalahan saat mengambil data analisis.</p>
        </div>

        {{-- Form Konten Hasil Preview --}}
        <form method="POST" action="{{ route('fuel-baseline.pull-maritime') }}" id="pullMaritimeForm" class="hidden">
            @csrf
            <input type="hidden" name="start_date" id="hiddenStartDate">
            <input type="hidden" name="end_date" id="hiddenEndDate">

            {{-- Warning Alert Box (> 15% tolerance) --}}
            <div id="maritimeToleranceAlert" class="mb-4 hidden rounded-xl border-2 border-amber-400 bg-amber-50 p-4 text-amber-950 shadow-sm">
                <div class="flex items-center gap-2 text-sm font-bold text-amber-900">
                    <svg class="h-5 w-5 shrink-0 text-amber-600" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                        <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                    </svg>
                    <span>Peringatan: Terdapat <span id="warningVesselCountText">0</span> Kapal yang Melebihi Batas Toleransi 15%</span>
                </div>
                <p class="mt-1 text-xs text-amber-800">
                    Kapal-kapal berikut sudah terdaftar di Baseline Management, namun memiliki deviasi hasil analisis maritim melebihi <strong>15%</strong> dibanding baseline saat ini:
                </p>
                <div class="mt-2 max-h-[72px] overflow-y-auto pr-1">
                    <ul id="maritimeWarningList" class="list-inside list-disc space-y-0.5 text-xs font-semibold text-amber-900"></ul>
                </div>
            </div>

            {{-- Filter Tabs & Search Bar --}}
            <div class="mb-3 flex flex-col items-center justify-between gap-2.5 sm:flex-row">
                <div class="flex w-full items-center gap-1.5 overflow-x-auto pb-1 text-xs sm:w-auto sm:pb-0">
                    <button type="button" data-fleet-filter="all" id="tabBtn_all"
                            class="rounded-lg bg-emerald-600 px-3 py-1.5 font-semibold text-white transition">
                        Semua (<span id="tabCount_all">0</span>)
                    </button>
                    <button type="button" data-fleet-filter="warning" id="tabBtn_warning"
                            class="rounded-lg bg-gray-100 px-3 py-1.5 font-medium text-gray-700 transition hover:bg-gray-200">
                        ⚠️ Peringatan >15% (<span id="tabCount_warning">0</span>)
                    </button>
                    <button type="button" data-fleet-filter="normal" id="tabBtn_normal"
                            class="rounded-lg bg-gray-100 px-3 py-1.5 font-medium text-gray-700 transition hover:bg-gray-200">
                        ✓ Normal (<span id="tabCount_normal">0</span>)
                    </button>
                    <button type="button" data-fleet-filter="new" id="tabBtn_new"
                            class="rounded-lg bg-gray-100 px-3 py-1.5 font-medium text-gray-700 transition hover:bg-gray-200">
                        Baru (<span id="tabCount_new">0</span>)
                    </button>
                </div>
                <div class="w-full sm:w-60">
                    <input type="text" id="fleetSearchInput" placeholder="Cari kode / nama kapal..."
                           class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
            </div>

            {{-- Tabel Seluruh Armada Kapal --}}
            <div class="mb-4 overflow-hidden rounded-lg border border-gray-200">
                <div class="max-h-[42vh] min-h-[180px] overflow-auto">
                    <table class="min-w-full border-collapse divide-y divide-gray-200 text-center text-xs">
                        <thead class="sticky top-0 z-10 bg-gray-100 text-[11px] font-semibold uppercase tracking-wider text-gray-600">
                            <tr>
                                <th class="border-r border-gray-200 px-3 py-2.5 text-left">Kapal</th>
                                <th class="border-r border-gray-200 px-3 py-2.5">Status</th>
                                <th class="border-r border-gray-200 px-3 py-2.5">ME (L/h)</th>
                                <th class="border-r border-gray-200 px-3 py-2.5">AE (L/h)</th>
                                <th class="border-r border-gray-200 px-3 py-2.5">BL L/Nm</th>
                                <th class="border-r border-gray-200 px-3 py-2.5">Speed (Kn)</th>
                                <th class="border-r border-gray-200 px-3 py-2.5">Reefer 1 / 2</th>
                                <th class="px-3 py-2.5">BBM</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white" id="fleetTableBody"></tbody>
                    </table>
                </div>
            </div>

            {{-- Konfirmasi Toleransi Checkbox --}}
            <div id="toleranceConfirmContainer" class="mb-4 hidden rounded-xl border border-amber-300 bg-amber-50 p-3.5">
                <label class="flex cursor-pointer items-start gap-2.5">
                    <input type="checkbox" id="confirmToleranceCheckbox"
                           class="mt-0.5 h-4 w-4 rounded border-amber-400 text-amber-600 focus:ring-amber-500">
                    <span class="text-xs font-semibold leading-snug text-amber-900">
                        Saya telah memeriksa daftar perubahan dan menyetujui penerapan baseline untuk seluruh kapal, termasuk kapal dengan perubahan yang melebihi batas toleransi 15%.
                    </span>
                </label>
            </div>

            {{-- Footer Buttons --}}
            <div class="flex items-center justify-end gap-2 border-t border-gray-200 pt-4">
                <button type="button" command="close" commandfor="pullMaritimeModal"
                        class="rounded-md bg-gray-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-gray-700">
                    Batal
                </button>
                <button type="submit" id="pullMaritimeSubmitBtn"
                        class="inline-flex items-center gap-2 rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span id="submitBtnText">Terapkan Baseline untuk Semua Kapal</span>
                </button>
            </div>
        </form>
    </div>
</x-modal>
