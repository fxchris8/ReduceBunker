@props([
    'nextTypeNumber' => 1,
])

<x-modal id="addTypeModal" title="Add Tipe Kapal" max-width="28rem" close-label="Tutup modal">
    <form action="{{ route('vessel-sisters.types.store') }}" method="POST">
        @csrf
        <div class="space-y-4 p-5">
            <div>
                <label for="addTypeName" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-700">
                    Nama Tipe <span class="text-red-500">*</span>
                </label>
                <input type="text"
                       name="name"
                       id="addTypeName"
                       required
                       autofocus
                       maxlength="100"
                       placeholder="Contoh: Tipe 16"
                       value="Tipe {{ $nextTypeNumber }}"
                       class="w-full rounded border border-gray-300 px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
            <div>
                <label for="addTypeDescription" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-700">
                    Keterangan / Deskripsi (Opsional)
                </label>
                <input type="text"
                       name="description"
                       id="addTypeDescription"
                       maxlength="255"
                       placeholder="Catatan spesifikasi atau karakteristik tipe..."
                       class="w-full rounded border border-gray-300 px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </div>
        </div>
        <div class="flex justify-end gap-2 border-t border-gray-200 bg-gray-50 px-5 py-3">
            <button type="button" command="close" commandfor="addTypeModal"
                    class="rounded-md bg-gray-200 px-4 py-2 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-300">
                Batal
            </button>
            <button type="submit"
                    class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-brand-700">
                Simpan Tipe
            </button>
        </div>
    </form>
</x-modal>
