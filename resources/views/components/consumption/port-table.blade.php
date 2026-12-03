@props([
    'headers' => [],
    'rows' => [],
])

@php
    use App\Support\ConsumptionTableHelper as CTH;
@endphp

<div x-data="{ compact: false, search: '' }">
    <div class="mb-4 mt-3 flex items-center justify-between rounded-md px-4 py-2 text-lg font-bold">
        <h2 class="inline-block rounded bg-emerald-100 px-2.5 py-0.5 text-base font-semibold text-emerald-800">
            At PORT
        </h2>
        <input type="text" x-model="search" placeholder="Filter Kapal..." aria-label="Filter kapal At Port"
               class="rounded-md border border-gray-300 px-3 py-1.5 text-sm font-normal focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
    </div>

    <div class="max-h-[460px] w-full overflow-x-auto overflow-y-auto rounded-lg border border-gray-200 shadow-sm">
        <table class="min-w-full border-separate border-spacing-0 divide-y divide-gray-200 text-center text-sm tabular-nums">
            <thead class="sticky top-0 z-30 bg-gray-50">
                <tr>
                    <th class="sticky left-0 top-0 z-40 whitespace-nowrap border-b border-r border-gray-200 bg-gray-50 px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-600 shadow-[1px_0_0_0_#e5e7eb]">
                        Vessel ID
                    </th>
                    @foreach($headers as $header)
                        @if($header !== 'Vessel ID' && !in_array($header, CTH::EXCLUDED_PORT_HEADERS, true))
                            @php $isCompact = in_array($header, CTH::COMPACT_PORT_HEADERS, true); @endphp
                            <th x-show="!compact || $el.dataset.compact === 'true'"
                                data-compact="{{ $isCompact ? 'true' : 'false' }}"
                                class="sticky top-0 z-30 whitespace-nowrap border-b border-gray-200 bg-gray-50 px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-600">
                                {{ ucfirst($header) }}
                            </th>
                        @endif
                    @endforeach
                    <th class="sticky top-0 z-30 whitespace-nowrap border-b border-gray-200 bg-gray-50 px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-600">
                        Aksi
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 bg-white text-gray-700">
                @foreach($rows as $index => $row)
                    @php
                        $rowClass = $row['_row_class']['value'] ?? '';
                        $anomalies = $row['_anomalies']['value'] ?? [];
                        $portDetail = CTH::buildPortDetail($row);
                    @endphp
                    <tr x-show="search === '' || {{ \Illuminate\Support\Js::from(strtolower((string) ($row['Vessel ID']['value'] ?? ''))) }}.includes(search.toLowerCase())"
                        class="text-center transition-colors hover:bg-gray-50 {{ $rowClass ?: 'bg-white' }}">
                        <td class="sticky left-0 z-20 whitespace-nowrap border-b border-r border-gray-200 px-4 py-3 font-semibold text-gray-900 shadow-[1px_0_0_0_#e5e7eb] {{ $rowClass ?: 'bg-white' }}">
                            {{ $row['Vessel ID']['value'] }}
                        </td>
                        @foreach($row as $colIndex => $cell)
                            @if($colIndex !== 'Vessel ID' && $colIndex !== '_row_class' && !in_array($colIndex, CTH::EXCLUDED_PORT_HEADERS, true))
                                @php $isCompact = in_array($colIndex, CTH::COMPACT_PORT_HEADERS, true); @endphp
                                <td x-show="!compact || $el.dataset.compact === 'true'"
                                    data-compact="{{ $isCompact ? 'true' : 'false' }}"
                                    class="whitespace-nowrap border-b border-gray-200 px-4 py-3 text-center {{ $rowClass ?: $cell['class'] }}">
                                    {{ CTH::formatCellValue($cell['value']) }}
                                </td>
                            @endif
                        @endforeach
                        <td class="whitespace-nowrap border-b border-gray-200 px-4 py-3 text-center {{ $rowClass ?: 'bg-white' }}">
                            <div class="flex items-center justify-center gap-2">
                                <button type="button"
                                        data-show-detail
                                        data-detail="{{ json_encode($portDetail) }}"
                                        class="rounded p-1 text-amber-500 transition hover:bg-amber-50 hover:text-amber-600"
                                        title="Lihat Detail">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                </button>
                                @if(count($anomalies) > 0)
                                    <button type="button"
                                            data-show-info
                                            data-vessel="{{ $row['Vessel ID']['value'] }}"
                                            data-anomalies="{{ json_encode($anomalies) }}"
                                            class="rounded p-1 text-brand-600 transition hover:bg-brand-50 hover:text-brand-700"
                                            title="Info Blok Warna">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </button>
                                @endif
                                <input type="checkbox" name="selected_rows_port[]" value="{{ $index }}" class="form-checkbox">
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
