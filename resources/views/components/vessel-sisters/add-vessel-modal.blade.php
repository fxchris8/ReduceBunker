@props([
    'sisterTypes',
    'unassignedVessels',
    'allVessels',
])

<x-modal id="addVesselModal" title="Add Kapal ke Tipe Sister" max-width="32rem" close-label="Tutup modal">
    <form action="{{ route('vessel-sisters.vessels.store') }}" method="POST" class="flex min-h-0 flex-1 flex-col">
        @csrf
        <input type="hidden" name="mode" id="vesselAddModeInput" value="existing">

        <div class="space-y-4 overflow-y-auto p-5">
            <div>
                <label for="modalSisterTypeSelect" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-700">
                    Pilih Tipe Tujuan <span class="text-red-500">*</span>
                </label>
                <select name="sister_type_id"
                        id="modalSisterTypeSelect"
                        required
                        class="w-full rounded border border-gray-300 px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                    @foreach($sisterTypes as $sisterType)
                        <option value="{{ $sisterType->id }}">
                            {{ $sisterType->name }} ({{ $sisterType->vessels->count() }} kapal)
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Mode Switch Tabs --}}
            <div class="grid grid-cols-2 gap-2 rounded-lg bg-gray-100 p-1 text-xs font-semibold">
                <button type="button"
                        id="tabModeExisting"
                        data-vessel-modal-mode="existing"
                        class="rounded bg-white px-3 py-1.5 text-brand-600 shadow-sm transition">
                    <i class="fas fa-database mr-1" aria-hidden="true"></i> Pilih dari Master Kapal
                </button>
                <button type="button"
                        id="tabModeNew"
                        data-vessel-modal-mode="new"
                        class="rounded px-3 py-1.5 text-gray-600 transition hover:text-gray-900">
                    <i class="fas fa-plus-circle mr-1" aria-hidden="true"></i> Buat Kapal Baru
                </button>
            </div>

            {{-- Panel: Existing Master Vessel --}}
            <div id="panelExistingVessel" class="space-y-2">
                <label for="existingVesselSelect" class="block text-xs font-semibold uppercase tracking-wide text-gray-700">
                    Kapal Master (`vessels`) <span class="text-red-500">*</span>
                </label>
                <input type="text"
                       id="existingVesselFilterInput"
                       placeholder="Ketik untuk memfilter daftar kapal master..."
                       class="w-full rounded border border-gray-200 px-3 py-1.5 text-xs focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                <select name="vessel_id"
                        id="existingVesselSelect"
                        size="6"
                        class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                    @if($unassignedVessels->count() > 0)
                        <optgroup label="Belum Masuk Tipe ({{ $unassignedVessels->count() }} kapal)">
                            @foreach($unassignedVessels as $vessel)
                                <option value="{{ $vessel->vessel_id }}">
                                    [{{ $vessel->vessel_id }}] {{ $vessel->display_label }}
                                </option>
                            @endforeach
                        </optgroup>
                    @endif
                    <optgroup label="Sudah Memiliki Tipe (Pindahkan)">
                        @foreach($allVessels->whereNotNull('sister_type_id') as $vessel)
                            <option value="{{ $vessel->vessel_id }}">
                                [{{ $vessel->vessel_id }}] {{ $vessel->display_label }} — ({{ $vessel->sisterType?->name }})
                            </option>
                        @endforeach
                    </optgroup>
                </select>
                <p class="text-[11px] text-gray-500">
                    Pilih kapal dari master database. Jika kapal belum terdaftar di master, gunakan tab <strong>Buat Kapal Baru</strong>.
                </p>
            </div>

            {{-- Panel: New Master Vessel --}}
            <div id="panelNewVessel" class="hidden space-y-3">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label for="newVesselIdInput" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-700">
                            Kode Kapal (3 Huruf) <span class="text-red-500">*</span>
                        </label>
                        <input type="text"
                               name="new_vessel_id"
                               id="newVesselIdInput"
                               maxlength="3"
                               placeholder="MIS: AKB"
                               class="w-full rounded border border-gray-300 px-3 py-2 font-mono text-sm uppercase focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="newVesselNameInput" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-700">
                            Nama Kapal <span class="text-red-500">*</span>
                        </label>
                        <input type="text"
                               name="new_vessel_name"
                               id="newVesselNameInput"
                               maxlength="255"
                               placeholder="Contoh: KM. ARMADA BARU"
                               class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                    </div>
                </div>
                <div>
                    <label for="newVesselPowerInput" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-700">
                        Main Power (Opsional)
                    </label>
                    <input type="number"
                           name="vc_main_power"
                           id="newVesselPowerInput"
                           min="0"
                           placeholder="Contoh: 1765"
                           class="w-full rounded border border-gray-300 px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                </div>
            </div>
        </div>

        <div class="flex justify-end gap-2 border-t border-gray-200 bg-gray-50 px-5 py-3">
            <button type="button" command="close" commandfor="addVesselModal"
                    class="rounded-md bg-gray-200 px-4 py-2 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-300">
                Batal
            </button>
            <button type="submit"
                    class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-brand-700">
                Tambahkan Kapal
            </button>
        </div>
    </form>
</x-modal>
