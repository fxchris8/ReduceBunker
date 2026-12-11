@props([
    'vesselId',
    'vessels',
    'start',
    'end',
    'currentBaseline' => null,
    'recommendedBaseline' => [],
])

<x-modal id="applyBaselineModal" title="Terapkan ke Baseline Management" title-id="modal-title" max-width="36rem" close-label="Tutup">
    <x-slot:subtitleSlot>
        Kapal: <span class="font-semibold text-white">{{ $vesselId }} ({{ $vessels[$vesselId] ?? $vesselId }})</span> · Periode {{ $start }} s/d {{ $end }}
    </x-slot:subtitleSlot>
    <form method="POST" action="{{ route('report.analysis.apply-baseline') }}" class="flex min-h-0 flex-1 flex-col">
        @csrf
        <input type="hidden" name="vessel_id" value="{{ $vesselId }}">
        <input type="hidden" name="start_date" value="{{ $start }}">
        <input type="hidden" name="end_date" value="{{ $end }}">

        <div class="overflow-y-auto bg-white px-6 py-4">
            <p class="mb-3 text-xs text-gray-600">
                Nilai <strong>Static Baseline</strong> di bawah dihitung dari hasil analisis At Sea laporan kapal. Anda dapat memeriksa atau menyesuaikan angka sebelum disimpan ke database:
            </p>

            <div class="overflow-hidden rounded-lg border border-gray-200">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-600">
                        <tr>
                            <th scope="col" class="px-4 py-2.5 text-left">Parameter</th>
                            <th scope="col" class="px-4 py-2.5 text-center text-gray-500">Saat Ini</th>
                            <th scope="col" class="px-2 py-2.5 text-center"><span class="sr-only">Arah</span></th>
                            <th scope="col" class="bg-brand-50/50 px-4 py-2.5 text-center text-brand-700">Nilai Baru</th>
                            <th scope="col" class="px-4 py-2.5 text-right text-gray-500">Satuan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white">
                        <tr>
                            <td class="px-4 py-2.5 font-medium text-gray-900">ME (Main Engine)</td>
                            <td class="px-4 py-2.5 text-center tabular-nums text-gray-500">{{ $currentBaseline?->static_bl_me ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center text-gray-400" aria-hidden="true">➔</td>
                            <td class="bg-brand-50/50 px-3 py-2.5 text-center">
                                <input type="number" name="static_bl_me" value="{{ $recommendedBaseline['mePerHour'] ?? '' }}" min="0" autofocus
                                       aria-label="ME Main Engine nilai baru"
                                       class="w-24 rounded border border-brand-300 bg-white px-2 py-1 text-center text-sm font-bold text-brand-700 focus:ring-1 focus:ring-brand-500" required>
                            </td>
                            <td class="px-4 py-2.5 text-right text-xs text-gray-500">L/hours</td>
                        </tr>
                        <tr>
                            <td class="px-4 py-2.5 font-medium text-gray-900">AE (Auxiliary Engine)</td>
                            <td class="px-4 py-2.5 text-center tabular-nums text-gray-500">{{ $currentBaseline?->static_bl_ae ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center text-gray-400" aria-hidden="true">➔</td>
                            <td class="bg-brand-50/50 px-3 py-2.5 text-center">
                                <input type="number" name="static_bl_ae" value="{{ $recommendedBaseline['aePerHour'] ?? '' }}" min="0"
                                       aria-label="AE Auxiliary Engine nilai baru"
                                       class="w-24 rounded border border-brand-300 bg-white px-2 py-1 text-center text-sm font-bold text-brand-700 focus:ring-1 focus:ring-brand-500" required>
                            </td>
                            <td class="px-4 py-2.5 text-right text-xs text-gray-500">L/hours</td>
                        </tr>
                        <tr>
                            <td class="px-4 py-2.5 font-medium text-gray-900">BL L/Nm</td>
                            <td class="px-4 py-2.5 text-center tabular-nums text-gray-500">{{ $currentBaseline?->bl_l_nm ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center text-gray-400" aria-hidden="true">➔</td>
                            <td class="bg-brand-50/50 px-3 py-2.5 text-center">
                                <input type="number" name="bl_l_nm" value="{{ $recommendedBaseline['blNm'] ?? '' }}" min="0"
                                       aria-label="BL L per Nm nilai baru"
                                       class="w-24 rounded border border-brand-300 bg-white px-2 py-1 text-center text-sm font-bold text-brand-700 focus:ring-1 focus:ring-brand-500" required>
                            </td>
                            <td class="px-4 py-2.5 text-right text-xs text-gray-500">L/Nm</td>
                        </tr>
                        <tr>
                            <td class="px-4 py-2.5 font-medium text-gray-900">Speed (Kecepatan)</td>
                            <td class="px-4 py-2.5 text-center tabular-nums text-gray-500">{{ $currentBaseline?->speed ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center text-gray-400" aria-hidden="true">➔</td>
                            <td class="bg-brand-50/50 px-3 py-2.5 text-center">
                                <input type="number" name="speed" value="{{ $recommendedBaseline['speed'] ?? '' }}" min="0"
                                       aria-label="Speed kecepatan nilai baru"
                                       class="w-24 rounded border border-brand-300 bg-white px-2 py-1 text-center text-sm font-bold text-brand-700 focus:ring-1 focus:ring-brand-500" required>
                            </td>
                            <td class="px-4 py-2.5 text-right text-xs text-gray-500">Knot</td>
                        </tr>
                        <tr>
                            <td class="px-4 py-2.5 font-medium text-gray-900">AE 1 Reefer (Max 1 AE)</td>
                            <td class="px-4 py-2.5 text-center tabular-nums text-gray-500">{{ $currentBaseline?->bl_ae_1_reffer ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center text-gray-400" aria-hidden="true">➔</td>
                            <td class="bg-brand-50/50 px-3 py-2.5 text-center">
                                <input type="number" name="bl_ae_1_reffer" value="{{ $recommendedBaseline['blAe1Reefer'] ?? '' }}" min="0" placeholder="—"
                                       aria-label="AE 1 Reefer nilai baru"
                                       class="w-24 rounded border border-brand-300 bg-white px-2 py-1 text-center text-sm font-bold text-brand-700 focus:ring-1 focus:ring-brand-500">
                            </td>
                            <td class="px-4 py-2.5 text-right text-xs text-gray-500">Reefer</td>
                        </tr>
                        <tr>
                            <td class="px-4 py-2.5 font-medium text-gray-900">AE 2 Reefer (Parallel)</td>
                            <td class="px-4 py-2.5 text-center tabular-nums text-gray-500">{{ $currentBaseline?->ae_parallel_2 ?? '—' }}</td>
                            <td class="px-2 py-2.5 text-center text-gray-400" aria-hidden="true">➔</td>
                            <td class="bg-brand-50/50 px-3 py-2.5 text-center">
                                <input type="number" name="ae_parallel_2" value="{{ $recommendedBaseline['aeParallel2'] ?? '' }}" min="0" placeholder="—"
                                       aria-label="AE 2 Reefer nilai baru"
                                       class="w-24 rounded border border-brand-300 bg-white px-2 py-1 text-center text-sm font-bold text-brand-700 focus:ring-1 focus:ring-brand-500">
                            </td>
                            <td class="px-4 py-2.5 text-right text-xs text-gray-500">Reefer</td>
                        </tr>
                        <tr>
                            <td class="px-4 py-2.5 font-medium text-gray-900">Tipe BBM ME</td>
                            <td class="px-4 py-2.5 text-center text-gray-500">{{ $currentBaseline?->me_fuel_type ?? '-' }}</td>
                            <td class="px-2 py-2.5 text-center text-gray-400" aria-hidden="true">➔</td>
                            <td class="bg-brand-50/50 px-3 py-2.5 text-center">
                                <select name="me_fuel_type" aria-label="Tipe BBM ME" class="w-24 rounded border border-brand-300 bg-white px-2 py-1 text-center text-sm font-bold text-brand-700 focus:ring-1 focus:ring-brand-500">
                                    <option value="MFO" @selected(($recommendedBaseline['meFuelType'] ?? 'MFO') === 'MFO')>MFO</option>
                                    <option value="HSD" @selected(($recommendedBaseline['meFuelType'] ?? '') === 'HSD')>HSD</option>
                                </select>
                            </td>
                            <td class="px-4 py-2.5 text-right text-xs text-gray-500">-</td>
                        </tr>
                        <tr>
                            <td class="px-4 py-2.5 font-medium text-gray-900">Tipe BBM AE</td>
                            <td class="px-4 py-2.5 text-center text-gray-500">{{ $currentBaseline?->ae_fuel_type ?? '-' }}</td>
                            <td class="px-2 py-2.5 text-center text-gray-400" aria-hidden="true">➔</td>
                            <td class="bg-brand-50/50 px-3 py-2.5 text-center">
                                <select name="ae_fuel_type" aria-label="Tipe BBM AE" class="w-24 rounded border border-brand-300 bg-white px-2 py-1 text-center text-sm font-bold text-brand-700 focus:ring-1 focus:ring-brand-500">
                                    <option value="HSD" @selected(($recommendedBaseline['aeFuelType'] ?? 'HSD') === 'HSD')>HSD</option>
                                    <option value="MFO" @selected(($recommendedBaseline['aeFuelType'] ?? '') === 'MFO')>MFO</option>
                                </select>
                            </td>
                            <td class="px-4 py-2.5 text-right text-xs text-gray-500">-</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            @if($currentBaseline === null)
                <div class="mt-3 rounded-md border border-amber-200 bg-amber-50 p-2.5 text-xs text-amber-800">
                    <strong>Catatan:</strong> Kapal ini belum terdaftar di Baseline Management. Data baru akan dibuatkan dengan pengaturan default (Density: {{ ($recommendedBaseline['meFuelType'] ?? 'MFO') === 'MFO' ? '991' : '850' }}, Multiplier: 2).
                </div>
            @endif
        </div>

        <div class="flex items-center justify-end gap-3 border-t border-gray-200 bg-gray-50 px-6 py-3">
            <button type="button" command="close" commandfor="applyBaselineModal"
                    class="rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-medium text-gray-700 shadow-sm hover:bg-gray-50">
                Batal
            </button>
            <button type="submit"
                    class="inline-flex items-center gap-1.5 rounded-md bg-brand-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-brand-700">
                <i class="fas fa-check text-xs" aria-hidden="true"></i>
                Konfirmasi &amp; Terapkan
            </button>
        </div>
    </form>
</x-modal>
