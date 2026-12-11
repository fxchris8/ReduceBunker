@extends('layouts.app')

@section('title', 'Semua Data Laporan Maritim')

@section('content')
@php
    use App\Support\MaritimeViewHelper as MVH;
    use Illuminate\Support\Arr;

    $num = static fn ($value, int $decimals = 0): string => ($value === null || $value === '') ? '—' : MVH::fmt($value, $decimals);
    $dateText = static fn ($value): string => $value ? MVH::day($value) : '—';
    $timeText = static fn ($value): ?string => $value && strlen((string) $value) > 10 ? \Carbon\Carbon::parse($value)->format('H.i') : null;
    $types = [
        'voyage' => 'Saat tiba (Arrival)',
        'departure' => 'Saat berangkat (Departure)',
        'sea' => 'Harian di laut (At Sea)',
        'port' => 'Harian di pelabuhan (In Port)',
    ];
    $assessed = in_array($type, ['voyage', 'sea', 'port'], true);
    $current = array_filter(Arr::except(request()->query(), ['page']), static fn ($value): bool => $value !== null && $value !== '');
    $link = static fn (array $changes): string => route(
        'report.analysis.data',
        array_filter(array_merge($current, $changes), static fn ($value): bool => $value !== null && $value !== '')
    );
    $columns = [
        'voyage' => [
            ['tanggal', 'Tiba', false], ['kapal', 'Kapal', false], ['rute', 'Rute', false],
            ['jarak', 'Jarak (NM)', true], ['lama', 'Lama (jam)', true], ['kecepatan', 'Kecepatan (knot)', true],
            ['mfo', 'MFO (L)', true], ['hsd', 'HSD (L)', true],
        ],
        'departure' => [['tanggal', 'Berangkat', false], ['kapal', 'Kapal', false], ['rute', 'Tujuan', false], [null, 'Dipakai pelayaran', false]],
        'sea' => [
            ['tanggal', 'Tanggal', false], ['kapal', 'Kapal', false], ['rute', 'Rute', false], ['jarak', 'Jarak (NM)', true],
            ['jam', 'Jam layar', true], ['speed', 'Speed (knot)', true], ['mfo', 'MFO (L)', true], ['hsd', 'HSD (L)', true],
        ],
        'port' => [['tanggal', 'Tanggal', false], ['kapal', 'Kapal', false], ['rute', 'Posisi', false], ['mfo', 'MFO (L)', true], ['hsd', 'HSD (L)', true]],
    ][$type];
    $columnCount = count($columns) + 2;
    $textSort = ['kapal', 'rute'];
    $flagLabel = static fn (array $flagItem): string => $flagItem['label'] ?? ['nilai_negatif' => 'Angka bertanda minus'][$flagItem['type']] ?? $flagItem['type'];
    $activeFilters = array_filter([
        'q' => $search !== '' ? ['Cari: "' . $search . '"', ['q' => null]] : null,
        'flag' => $flag !== null && $assessed ? ['Temuan: ' . ($flag === '*' ? 'semua jenis' : ($flagOptions[$flag]['label'] ?? $flag)), ['flag' => null, 'flagged_only' => null]] : null,
        'date' => isset($filters['start_date']) || isset($filters['end_date'])
            ? ['Tanggal: ' . $dateText($filters['start_date'] ?? null) . ' – ' . $dateText($filters['end_date'] ?? null), ['start_date' => null, 'end_date' => null, 'assessment_start_date' => null, 'assessment_end_date' => null]]
            : null,
    ]);
    $input = 'h-9 rounded-md border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600';
@endphp

<x-page-card
    id="maritime-analysis"
    :data-maritime-base="route('report.analysis')"
    title="Maritime Report Analysis"
    subtitle="Daftar lengkap laporan sumber tersimpan (Arrival, Departure, At Sea, dan In Port)"
    body-class="p-6 space-y-5">
    <x-slot:actions>
        <button type="button"
                command="show-modal"
                commandfor="dataGuideModal"
                class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm hover:bg-gray-50 hover:text-brand-700 transition-colors">
            <i class="fas fa-circle-info text-brand-600" aria-hidden="true"></i>
            <span>Panduan</span>
        </button>
    </x-slot:actions>

    <x-flash-alerts />

    <x-report-analysis.nav />

    <div class="flex flex-wrap items-end justify-between gap-4">
        <x-report-analysis.period-presets
            route="report.analysis.data"
            :start="$filters['start_date'] ?? ''"
            :end="$filters['end_date'] ?? ''"
            :keep="Arr::only($current, ['type', 'vessel_id', 'fleet', 'q', 'flag', 'per_page'])" />

        <form method="GET" action="{{ route('report.analysis.data') }}" class="flex flex-wrap items-end gap-2" aria-label="Periode">
            @foreach(Arr::only($current, ['type', 'vessel_id', 'fleet', 'q', 'sort', 'dir', 'per_page']) + array_filter(['flag' => $flag]) as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">
                Dari tanggal
                <input type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}" class="{{ $input }}">
            </label>
            <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">
                Sampai tanggal
                <input type="date" name="end_date" value="{{ $filters['end_date'] ?? '' }}" class="{{ $input }}">
            </label>
            <button type="submit" class="h-9 rounded-md bg-brand-600 px-4 text-sm font-medium text-white hover:bg-brand-700 transition-colors">Terapkan</button>
        </form>
    </div>

    <x-report-analysis.sync-warning :sync-notice="$syncNotice" :sync-run="$syncRun" />

    <nav class="flex gap-x-2 overflow-x-auto border-b border-gray-200" aria-label="Jenis laporan">
        @foreach($types as $key => $label)
            <a href="{{ route('report.analysis.data', array_filter(Arr::only($current, ['vessel_id', 'fleet', 'start_date', 'end_date', 'q', 'per_page']) + ['type' => $key, 'flag' => $flag === '*' ? '*' : null])) }}"
               @if($type === $key) aria-current="page" @endif
               class="inline-flex min-h-[40px] shrink-0 items-center gap-2 whitespace-nowrap border-b-2 px-3 text-xs font-semibold transition-colors {{ $type === $key ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:border-gray-300 hover:text-slate-800' }}">
                {{ $label }}
                <span class="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-semibold tabular-nums text-gray-600">{{ MVH::int($counts[$key]) }}</span>
            </a>
        @endforeach
    </nav>

    <x-report-analysis.vessel-picker
        :vessels="$pickerVessels"
        :vessel="$pickerVessel"
        :fleet="$filters['fleet'] ?? null"
        route="report.analysis.data"
        :query="Arr::except($current, ['vessel_id', 'fleet'])" />

    <section aria-labelledby="source-title" class="rounded-lg border border-gray-200 bg-white" data-source-table>
        <form method="GET" action="{{ route('report.analysis.data') }}" role="search" aria-label="Cari dan saring laporan"
              class="flex flex-wrap items-end gap-2.5 border-b border-gray-200 bg-gray-50/70 px-5 py-3.5 rounded-t-lg">
            @foreach(Arr::only($current, ['type', 'vessel_id', 'fleet', 'start_date', 'end_date', 'sort', 'dir', 'assessment_start_date', 'assessment_end_date']) as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <label class="flex min-w-[min(100%,18rem)] flex-1 flex-col gap-1 text-xs font-medium text-gray-700">
                Cari
                <span class="relative block">
                    <svg aria-hidden="true" viewBox="0 0 24 24" class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Kode/nama kapal, pelabuhan, nomor data, atau YYYY-MM-DD" class="{{ $input }} w-full pl-8">
                </span>
            </label>
            @if($assessed)
                <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">
                    Temuan
                    <select name="flag" data-autosubmit class="{{ $input }} max-w-[20rem] pr-8">
                        <option value="">Semua laporan</option>
                        <option value="*" @selected($flag === '*')>Ada temuan ({{ MVH::int($flaggedRows) }})</option>
                        @foreach($flagOptions as $code => $option)
                            <option value="{{ $code }}" @selected($flag === (string) $code)>{{ $option['label'] }} ({{ MVH::int($option['count']) }})</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">
                Baris
                <select name="per_page" data-autosubmit class="{{ $input }} pr-8">
                    @foreach([25, 50, 100] as $size)
                        <option value="{{ $size }}" @selected($records->perPage() === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="h-9 rounded-md bg-brand-600 px-4 text-sm font-medium text-white hover:bg-brand-700 transition-colors">Cari</button>
        </form>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 px-5 py-3">
            <h2 id="source-title" class="text-sm font-semibold text-gray-900">{{ $types[$type] }}</h2>
            <span class="text-xs tabular-nums text-gray-500">{{ MVH::int($records->total()) }} baris</span>
            @foreach($activeFilters as [$label, $changes])
                <a href="{{ $link($changes) }}"
                   aria-label="Hapus saringan {{ $label }}"
                   class="inline-flex min-h-[28px] max-w-[22rem] items-center gap-1 rounded-md border border-brand-200 bg-brand-50 px-2.5 text-xs font-semibold text-brand-800 hover:bg-brand-100">
                    <span class="truncate">{{ $label }}</span> <span aria-hidden="true">×</span>
                </a>
            @endforeach
            @if(count($activeFilters) > 1)
                <a href="{{ $link(['q' => null, 'flag' => null, 'flagged_only' => null, 'start_date' => null, 'end_date' => null, 'assessment_start_date' => null, 'assessment_end_date' => null]) }}"
                   class="text-xs font-semibold text-brand-700 hover:underline">Hapus semua saringan</a>
            @endif
            <span data-loading-note role="status" class="items-center gap-1.5 text-xs text-gray-500">
                <span aria-hidden="true" class="h-3 w-3 animate-spin rounded-full border-2 border-gray-300 border-t-brand-600"></span>Memuat…
            </span>
        </div>

        @if($type === 'sea' && isset($filters['assessment_start_date'], $filters['assessment_end_date']))
            <p class="mx-5 mb-3 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                Temuan mengikuti periode pemeriksaan {{ $dateText($filters['assessment_start_date']) }} – {{ $dateText($filters['assessment_end_date']) }}. Tekan Terapkan untuk memeriksa ulang dengan tanggal pilihan.
            </p>
        @endif

        @unless($assessed)
            <p class="mx-5 mb-3 text-xs text-gray-500">Jenis laporan ini tidak dinilai aturan anomali otomatis.</p>
        @endunless

        <div class="max-h-[72vh] overflow-auto border-t border-gray-200" tabindex="0" role="region" aria-label="Tabel {{ $types[$type] }}">
            <table class="w-full {{ ['voyage' => 'min-w-[1000px]', 'departure' => 'min-w-[760px]', 'sea' => 'min-w-[1000px]', 'port' => 'min-w-[820px]'][$type] }} text-left text-sm tabular-nums">
                <thead class="sticky top-0 z-10 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600 shadow-[inset_0_-1px_0_#e5e7eb]">
                    <tr>
                        <th scope="col" class="w-12 py-2.5 pl-4 pr-1"><span class="sr-only">Buka rincian</span></th>
                        @foreach($columns as [$key, $label, $right])
                            @php
                                $active = $key !== null && $sort === $key;
                                $nextDir = $active ? ($dir === 'desc' ? 'asc' : 'desc') : (in_array($key, $textSort, true) ? 'asc' : 'desc');
                            @endphp
                            <th scope="col"
                                @if($active) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif
                                class="px-3 py-2.5 align-bottom {{ $right ? 'text-right' : '' }}">
                                @if($key !== null)
                                    <a href="{{ $link(['sort' => $key, 'dir' => $nextDir]) }}"
                                       class="inline-flex items-center gap-1 hover:text-gray-900 {{ $active ? 'text-brand-700' : '' }}"
                                       title="Urutkan menurut {{ strtolower($label) }}">
                                        {{ $label }}
                                        <svg aria-hidden="true" viewBox="0 0 12 12" class="h-3 w-3 {{ $active ? 'text-brand-600' : 'text-gray-400' }}" fill="currentColor">
                                            @if(!$active)<path d="M6 1.5 9 5H3zM6 10.5 3 7h6z"/>@elseif($dir === 'asc')<path d="M6 2 10 8H2z"/>@else<path d="M6 10 2 4h8z"/>@endif
                                        </svg>
                                    </a>
                                @else
                                    {{ $label }}
                                @endif
                            </th>
                        @endforeach
                        <th scope="col" class="py-2.5 pl-3 pr-5 align-bottom">Temuan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($records as $row)
                        @php
                            $rowFlags = $flags[$row->id] ?? [];
                            $payloads = $type === 'voyage'
                                ? ['Arrival' => $row->arrival_payload, 'Departure kandidat' => $row->departure_payload]
                                : [$type === 'departure' ? 'Departure' : ($type === 'sea' ? 'At Sea' : 'In Port') => $type === 'departure' ? $row->payload : $row->raw_payload];
                            $dailySource = in_array($type, ['sea', 'port'], true) ? json_decode($row->raw_payload ?? 'null', true) : null;
                            $versions = !empty($dailySource['_selection']['conflicting']) ? count($dailySource['_source_reports'] ?? []) : 0;
                            $checked = $type === 'sea' ? ($sourceAssessment[$row->id] ?? null) : null;
                            $date = match ($type) {
                                'voyage' => $row->arrival_at,
                                'departure' => $row->departed_at,
                                default => $row->report_date,
                            };
                            $vesselName = $vesselNames[$row->vessel_id] ?? null;
                            $route = match ($type) {
                                'voyage' => $row->departure_port . ' → ' . $row->destination,
                                'departure' => '→ ' . $row->destination,
                                'sea' => ($checked['source_departure'] ?? $row->departure) . ' → ' . ($checked['source_destination'] ?? $row->destination),
                                default => $row->position ?: '—',
                            };
                        @endphp
                        <tr class="cursor-pointer border-b border-gray-100 align-top hover:bg-gray-50/80 transition-colors" data-source-record="{{ $row->id }}">
                            <td class="py-2 pl-4 pr-1">
                                <button type="button"
                                        data-source-toggle
                                        aria-expanded="false"
                                        aria-controls="sumber-{{ $row->id }}"
                                        aria-label="Buka rincian laporan {{ $row->id }}"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-md text-gray-500 hover:bg-gray-200 hover:text-gray-900">
                                    <svg aria-hidden="true" viewBox="0 0 12 12" class="h-3 w-3 transition-transform" fill="currentColor"><path d="M4 2.5 8 6l-4 3.5z"/></svg>
                                </button>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-gray-900">
                                {{ $dateText($date) }}
                                <span class="block text-xs text-gray-500">
                                    @if($timeText($date)){{ $timeText($date) }} · @endif<span class="font-mono" title="Nomor data">No. {{ $row->id }}</span>
                                </span>
                            </td>
                            <td class="px-3 py-2.5">
                                <span class="font-semibold text-gray-900">{{ $row->vessel_id }}</span>
                                @if($vesselName)
                                    <span class="block max-w-[9rem] truncate text-xs text-gray-500" title="{{ $vesselName }}">{{ $vesselName }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5">
                                <span class="block max-w-[15rem] truncate" title="{{ $route }}">{{ $route }}</span>
                                @if($type === 'voyage')
                                    <span class="block text-xs text-gray-500">
                                        {{ $row->departure_payload ? 'berangkat ' . $dateText($row->departure_at) . ($timeText($row->departure_at) ? ' ' . $timeText($row->departure_at) : '') : 'tanpa laporan berangkat' }}
                                    </span>
                                @endif
                            </td>
                            @if($type === 'voyage')
                                <td class="px-3 py-2.5 text-right">{{ $num($row->distance_nm, 1) }}</td>
                                <td class="px-3 py-2.5 text-right">@if($row->departure_payload && $row->duration_hours !== null){{ $num($row->duration_hours, 1) }}@else<span class="text-gray-400" title="Laporan berangkat tidak tersedia">—</span>@endif</td>
                                <td class="px-3 py-2.5 text-right">@if($row->departure_payload && $row->average_speed_knots !== null){{ $num($row->average_speed_knots, 1) }}@else<span class="text-gray-400" title="Laporan berangkat tidak tersedia">—</span>@endif</td>
                                <td class="px-3 py-2.5 text-right">{{ $num($row->total_mfo) }}</td>
                                <td class="px-3 py-2.5 text-right">{{ $num($row->total_hsd) }}</td>
                            @elseif($type === 'departure')
                                <td class="px-3 py-2.5">
                                    @if(isset($usedDepartures[$row->vessel_id . '|' . $row->destination . '|' . $row->departed_at]))
                                        <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-xs font-semibold text-emerald-700">Terpakai</span>
                                    @else
                                        <span class="rounded bg-gray-100 px-1.5 py-0.5 text-xs font-semibold text-gray-600">Belum terpakai</span>
                                    @endif
                                </td>
                            @elseif($type === 'sea')
                                @php $written = static fn (string $key, string $column) => $checked ? ($checked[$key . '_written'] ?? $checked[$key]) : $row->{$column}; @endphp
                                <td class="px-3 py-2.5 text-right">
                                    {{ $num($written('nm', 'steam_dist'), 1) }}
                                    @if(($checked['nm_written'] ?? null) !== null)<span class="block text-xs text-gray-500">dipakai {{ $num($checked['nm'], 1) }}</span>@endif
                                </td>
                                <td class="px-3 py-2.5 text-right">
                                    {{ $num($written('hours', 'steam_time'), 1) }}
                                    @if(($checked['hours_written'] ?? null) !== null)<span class="block text-xs text-gray-500">dipakai {{ $num($checked['hours'], 1) }}</span>@endif
                                </td>
                                <td class="px-3 py-2.5 text-right">
                                    {{ $num($checked ? $checked['speed'] : $row->ship_speed, 1) }}
                                    @if($checked && $checked['derived_speed'] !== null)<span class="block whitespace-nowrap text-xs text-gray-500" title="Jarak dibagi jam layar">jarak ÷ jam {{ $num($checked['derived_speed'], 2) }}</span>@endif
                                </td>
                                <td class="px-3 py-2.5 text-right">{{ $num($row->me_mfo + $row->ae_mfo + $row->boiler_mfo) }}</td>
                                <td class="px-3 py-2.5 text-right">{{ $num($row->me_hsd + $row->ae_hsd + $row->boiler_hsd + $row->genset_consum_hsd) }}</td>
                            @else
                                <td class="px-3 py-2.5 text-right">{{ $num($row->me_mfo + $row->ae_mfo + $row->boiler_mfo) }}</td>
                                <td class="px-3 py-2.5 text-right">{{ $num($row->me_hsd + $row->ae_hsd + $row->boiler_hsd + $row->genset_consum_hsd) }}</td>
                            @endif
                            <td class="min-w-[11rem] max-w-[16rem] py-2.5 pl-3 pr-5">
                                @if($rowFlags)
                                    <span class="rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-900">{{ count($rowFlags) }} temuan</span>
                                    <span class="mt-1 block truncate text-xs text-gray-700" title="{{ implode(' · ', array_map($flagLabel, $rowFlags)) }}">{{ implode(' · ', array_unique(array_map($flagLabel, $rowFlags))) }}</span>
                                @elseif($type === 'departure')
                                    <span class="text-xs text-gray-500">—</span>
                                @else
                                    <span class="text-xs text-emerald-700">Normal</span>
                                @endif
                                @if($checked && $checked['usage'])<span class="mt-1 block text-xs font-semibold text-gray-700">{{ $checked['usage'] }}</span>@endif
                                @if($versions)<span class="mt-1 block text-xs text-gray-500">{{ $versions }} versi · terbaru</span>@endif
                            </td>
                        </tr>
                        <tr id="sumber-{{ $row->id }}" data-source-row hidden>
                            <td colspan="{{ $columnCount }}" class="border-b border-gray-200 bg-gray-50/90 py-4 pl-14 pr-6">
                                <div class="space-y-4">
                                    @if($rowFlags)
                                        <div>
                                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-600">Temuan</p>
                                            <ul class="mt-1.5 max-w-[110ch] space-y-1 text-xs text-gray-700">
                                                @foreach($rowFlags as $rowFlag)
                                                    <li><strong class="text-gray-900">{{ $flagLabel($rowFlag) }}:</strong> {{ $rowFlag['reason'] }}</li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif
                                    @if($versions)
                                        <p data-report-revision="information" class="text-xs text-gray-500">{{ $versions }} versi tersimpan · versi terbaru yang digunakan pada analisis.</p>
                                    @endif
                                    <div class="grid gap-5 {{ count($payloads) > 1 ? 'xl:grid-cols-2' : '' }}">
                                        @foreach($payloads as $label => $raw)
                                            <x-report-analysis.source-fields :label="'Isi sumber · ' . $label" :raw="$raw" :narrow="count($payloads) > 1" />
                                        @endforeach
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $columnCount }}" class="px-6 py-12 text-center">
                                @if($search !== '' || $flag !== null)
                                    <p class="font-semibold text-gray-900">Tidak ada laporan yang cocok dengan pencarian ini.</p>
                                    <p class="mt-1 text-xs text-gray-500">Periksa kata kunci, atau longgarkan saringan temuan dan tanggal.</p>
                                    <p class="mt-3 flex flex-wrap justify-center gap-2">
                                        @if($search !== '')
                                            <a href="{{ $link(['q' => null]) }}" class="inline-flex min-h-[34px] items-center rounded-md border border-gray-300 bg-white px-3 text-xs font-semibold text-gray-700 hover:bg-gray-50">Hapus pencarian</a>
                                        @endif
                                        @if($flag !== null)
                                            <a href="{{ $link(['flag' => null, 'flagged_only' => null]) }}" class="inline-flex min-h-[34px] items-center rounded-md border border-gray-300 bg-white px-3 text-xs font-semibold text-gray-700 hover:bg-gray-50">Tampilkan semua laporan</a>
                                        @endif
                                    </p>
                                @else
                                    <p class="font-semibold text-gray-900">Tidak ada laporan {{ strtolower(strtok($types[$type], '(')) }}untuk pilihan ini.</p>
                                    <p class="mt-1 text-xs text-gray-500">Pilih tanggal atau kapal lain.</p>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-gray-200 px-5 py-3">
            {{ $records->links('components.report-analysis.pager') }}
        </div>
    </section>
</x-page-card>

{{-- Modal Panduan Data Sumber --}}
<x-modal id="dataGuideModal" title="Panduan Data Sumber" title-id="data-guide-title" icon="fa-book-open" max-width="36rem" close-label="Tutup panduan">
    <ul class="list-disc space-y-2 overflow-y-auto bg-white p-5 pl-9 text-xs leading-relaxed text-gray-700">
        <li><strong>Arrival</strong> merangkum pelayaran saat tiba, <strong>Departure</strong> mencatat keberangkatan, <strong>At Sea</strong> laporan harian di laut, dan <strong>In Port</strong> laporan harian di pelabuhan.</li>
        <li>Kotak pencarian mencocokkan kode/nama kapal, pelabuhan atau posisi, nomor data, dan tanggal (format <code>YYYY-MM-DD</code>).</li>
        <li>Klik baris laporan untuk melihat detail kolom sumber dan keterangan temuan lengkap.</li>
    </ul>
</x-modal>
@endsection

@push('scripts')
    <script defer src="{{ asset('js/report-analysis.js') }}?v={{ filemtime(public_path('js/report-analysis.js')) }}"></script>
@endpush
