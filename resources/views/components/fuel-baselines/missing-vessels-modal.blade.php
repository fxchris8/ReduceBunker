@props([
    'missingVessels' => [],
])

<x-modal
    id="missingVesselsModal"
    title="Vessel Tidak Terdaftar di Baseline"
    :subtitle="'Total: ' . count($missingVessels) . ' vessel'"
    max-width="48rem"
    close-label="Tutup modal">
    <div class="overflow-y-auto px-5 py-4">
        <div class="overflow-hidden rounded-lg border border-gray-200">
            <div class="max-h-[60vh] overflow-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <thead class="sticky top-0 z-10 bg-gray-100 text-gray-700">
                        <tr>
                            <th class="w-16 border-b px-4 py-2">No</th>
                            <th class="w-32 border-b px-4 py-2">Vessel ID</th>
                            <th class="border-b px-4 py-2">Vessel Name</th>
                            @can('admin-access')
                                <th class="border-b px-4 py-2">Action</th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($missingVessels as $vessel)
                            <tr class="hover:bg-gray-50">
                                <td class="border-b px-4 py-2 text-gray-500">{{ $loop->iteration }}</td>
                                <td class="border-b px-4 py-2 font-medium">{{ data_get($vessel, 'vessel_id') }}</td>
                                <td class="border-b px-4 py-2">{{ data_get($vessel, 'vessel_name') }}</td>
                                @can('admin-access')
                                    <td class="border-b px-4 py-2">
                                        <a href="{{ route('fuel-baseline.create', [
                                            'vessel_id' => data_get($vessel, 'vessel_id'),
                                            'vessel_name' => data_get($vessel, 'vessel_name'),
                                        ]) }}" class="font-medium text-brand-600 hover:underline">+ Add Baseline</a>
                                    </td>
                                @endcan
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <x-slot:footer>
        <button
            type="button"
            command="close"
            commandfor="missingVesselsModal"
            class="rounded-md bg-gray-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-gray-700">
            Tutup
        </button>
    </x-slot:footer>
</x-modal>
