@props([
    'assessment',
    'analysis',
    'resumeFilters',
    'findings',
    'findingSearch',
    'findingSort',
    'findingDir',
    'masterVessels',
    'dailyAnomalies',
])

@php
    use App\Support\MaritimeViewHelper as MVH;

    $s = $assessment['summary'];
    $rules = $assessment['rules'];
    $names = array_column($analysis['vessels'], 'name', 'id');
    $query = array_filter($resumeFilters, static fn ($value): bool => $value !== null);
    $byCode = collect($s['by_code'])->sortByDesc('findings')->all();
    $groupNames = [
        'dibetulkan' => 'Dibetulkan otomatis',
        'tidak_dipakai' => 'Tidak dipakai di hitungan',
        'speed' => 'Hanya speed yang tidak dipakai',
        'catatan' => 'Catatan saja (tetap dihitung)',
    ];
    $byGroup = collect($byCode)->groupBy(static fn ($found, $code) => $rules[$code]['group'], true);
    $mostFindings = max([1, ...array_column($s['by_code'], 'findings')]);
    $listQuery = $query + array_filter(['q' => $findingSearch !== '' ? $findingSearch : null]);
    $sortLink = static fn (string $key): string => route('report.analysis.checks', $listQuery + [
        'sort' => $key,
        'dir' => $findingSort === $key && $findingDir === 'asc' ? 'desc' : 'asc',
    ]) . '#daftar-temuan';
    $sectionHead = 'flex flex-wrap items-start justify-between gap-x-4 gap-y-2 border-b border-gray-200 bg-gray-50/70 px-5 py-3.5 rounded-t-lg';
@endphp

<section id="uncounted-title" class="rounded-lg border border-gray-200 bg-white" aria-labelledby="resume-title">
    <div class="{{ $sectionHead }}">
        <div class="min-w-0 space-y-1">
            <h2 id="resume-title" class="text-sm font-semibold text-gray-900">Resume anomali laporan At Sea</h2>
            <p class="max-w-[100ch] text-xs text-gray-600">
                <strong class="font-semibold tabular-nums text-gray-900">{{ MVH::int($s['rows_with_finding']) }}</strong> dari {{ MVH::int($s['rows_scanned']) }} laporan At Sea punya catatan, dari <strong class="font-semibold tabular-nums text-gray-900">{{ MVH::int($s['vessels_affected']) }}</strong> kapal.
                Catatan dikelompokkan menurut akibatnya pada hitungan.
            </p>
        </div>
        <a class="inline-flex min-h-[34px] shrink-0 items-center gap-1.5 rounded-md bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 transition-colors"
           href="{{ route('report.analysis.checks.export', $query) }}">
            <svg aria-hidden="true" viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11m0 0 4-4m-4 4-4-4M5 20h14"/></svg>
            <span>Unduh Excel</span>
        </a>
    </div>

    @if($s['by_code'] === [])
        <p class="px-5 py-6 text-sm text-gray-500">Tidak ditemukan anomali pada pilihan ini.</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead class="border-b border-gray-200 bg-gray-50 align-bottom text-xs font-semibold uppercase tracking-wider text-gray-600">
                    <tr>
                        <th class="py-2.5 pl-5 pr-3">Jenis anomali</th>
                        <th class="py-2.5 pr-3">Artinya untuk hitungan</th>
                        <th class="py-2.5 pr-3 text-right">Kejadian</th>
                        <th class="py-2.5 pr-3 text-right">Laporan terkait</th>
                        <th class="py-2.5 pr-3 text-right">Kapal</th>
                        <th class="py-2.5 pr-5">Kapal terbanyak (jumlah laporan)</th>
                    </tr>
                </thead>
                @foreach($groupNames as $group => $groupName)
                    @continue(!isset($byGroup[$group]))
                    <tbody data-anomaly-group="{{ $group }}">
                        <tr class="bg-slate-50/70">
                            <th colspan="6" scope="colgroup" class="border-y border-gray-200 px-5 py-2 text-left text-xs font-semibold text-slate-800">
                                {{ $groupName }} <span class="font-normal text-slate-500">· {{ count($byGroup[$group]) }} jenis</span>
                            </th>
                        </tr>
                        @foreach($byGroup[$group] as $code => $found)
                            <tr class="border-b border-gray-100 align-top hover:bg-gray-50/80 transition-colors" data-anomaly-type="{{ $code }}" data-findings="{{ $found['findings'] }}" data-reports="{{ $found['reports'] }}" data-vessels="{{ count($found['vessels']) }}">
                                <td class="py-2.5 pl-5 pr-3">
                                    <div class="flex items-start gap-1">
                                        <a class="pt-0.5 font-semibold text-brand-700 hover:text-brand-800 hover:underline {{ $resumeFilters['finding_code'] === $code ? 'underline' : '' }}"
                                           href="{{ route('report.analysis.checks', ['finding_code' => $code] + $query) }}#daftar-temuan">{{ $rules[$code]['label'] }}</a>
                                        <x-report-analysis.info
                                            :label="'Arti dan perlakuan ' . $rules[$code]['label']"
                                            :text="$rules[$code]['meaning'] . ' Perlakuan: ' . $rules[$code]['treatment']" />
                                    </div>
                                </td>
                                <td class="py-2.5 pr-3 text-gray-700">{{ $rules[$code]['effect'] }}</td>
                                <td class="py-2.5 pr-3">
                                    <div class="flex items-center justify-end gap-2">
                                        <span aria-hidden="true" class="inline-block h-1.5 w-20 rounded-full bg-slate-100">
                                            <span class="block h-1.5 rounded-full" data-bar="{{ round(100 * $found['findings'] / $mostFindings) }}" style="width: {{ round(100 * $found['findings'] / $mostFindings) }}%; background: #0284c7"></span>
                                        </span>
                                        <span class="w-12 text-right font-semibold tabular-nums">{{ MVH::int($found['findings']) }}</span>
                                    </div>
                                </td>
                                <td class="py-2.5 pr-3 text-right tabular-nums">{{ MVH::int($found['reports']) }}</td>
                                <td class="py-2.5 pr-3 text-right tabular-nums">{{ count($found['vessels']) }}</td>
                                <td class="py-2.5 pr-5">
                                    <ul class="flex flex-wrap items-center gap-1" aria-label="Kapal terbanyak untuk {{ $rules[$code]['label'] }}">
                                        @foreach(array_slice($found['vessels'], 0, 5, true) as $vessel => $count)
                                            <li>
                                                <a href="{{ route('report.analysis.checks', ['vessel_id' => $vessel, 'finding_code' => $code] + $query) }}#daftar-temuan"
                                                   title="{{ $names[$vessel] ?? $vessel }}: {{ $count }} laporan"
                                                   class="inline-flex h-6 items-center gap-1 rounded border border-gray-200 bg-gray-50 px-1.5 text-xs font-semibold tabular-nums text-gray-800 hover:border-brand-300 hover:bg-brand-50 hover:text-brand-800 transition-colors">
                                                    {{ $vessel }} <span class="font-normal text-gray-500">({{ $count }})</span>
                                                </a>
                                            </li>
                                        @endforeach
                                        @if(count($found['vessels']) > 5)
                                            <li class="text-xs text-gray-500">dan {{ count($found['vessels']) - 5 }} kapal lain</li>
                                        @endif
                                    </ul>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>

        <p class="px-5 pt-3 text-xs leading-relaxed text-gray-500">
            Kecepatan memakai {{ MVH::int($s['speed_used']) }} laporan, dan {{ MVH::int($s['speed_held']) }} laporan tidak dipakai. Satu kejadian dapat melibatkan beberapa laporan.
        </p>

        <details class="mx-5 mt-3 border-t border-gray-200 pt-3 text-sm">
            <summary class="flex cursor-pointer list-none items-center gap-2 font-semibold text-gray-800 hover:text-brand-700 [&::-webkit-details-marker]:hidden">
                {{ MVH::chevron() }}
                <span>Rincian per kapal</span>
                <span class="font-normal text-gray-500">({{ count($s['by_vessel']) }} kapal)</span>
            </summary>
            <div class="mt-2.5 max-h-[28rem] overflow-auto rounded-lg border border-gray-200" tabindex="0" role="region" aria-label="Rincian anomali per kapal">
                <table class="w-full text-left text-sm tabular-nums">
                    <thead class="sticky top-0 z-10 bg-gray-50 text-xs font-semibold text-gray-600 shadow-[inset_0_-1px_0_#e5e7eb]">
                        <tr>
                            <th class="sticky left-0 z-10 bg-gray-50 px-3 py-2.5">Kapal</th>
                            <th class="px-3 py-2.5 text-right">Laporan At Sea</th>
                            <th class="px-3 py-2.5 text-right">Bercatatan</th>
                            @foreach($byCode as $code => $found)
                                <th class="whitespace-nowrap px-3 py-2.5 text-right" title="{{ $rules[$code]['label'] }}">{{ $rules[$code]['short'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($s['by_vessel'] as $vessel => $group)
                            <tr class="hover:bg-gray-50/80" data-vessel-summary="{{ $vessel }}" data-reports="{{ $group['reports'] }}" data-flagged="{{ $group['flagged'] }}">
                                <td class="sticky left-0 bg-white px-3 py-2">
                                    <a class="font-semibold text-brand-700 hover:underline" href="{{ route('report.analysis.checks', ['vessel_id' => $vessel] + $query) }}">{{ $names[$vessel] ?? $vessel }}</a>
                                    <span class="text-gray-500">({{ $vessel }})</span>
                                    @unless(isset($masterVessels[$vessel]))
                                        <span class="block text-xs text-gray-500">belum ada di daftar kapal</span>
                                    @endunless
                                </td>
                                <td class="px-3 py-2 text-right">{{ MVH::int($group['reports']) }}</td>
                                <td class="px-3 py-2 text-right font-semibold">{{ MVH::int($group['flagged']) }}</td>
                                @foreach($byCode as $code => $found)
                                    <td class="px-3 py-2 text-right">{{ $group['codes'][$code] ?? '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    @if(count($dailyAnomalies['revisions'] ?? []) > 0)
        @php $lateReports = collect($assessment['findings'] ?? [])->where('code', 'laporan_telat')->count(); @endphp
        <details data-report-revision="information" class="mx-5 mt-3 border-t border-gray-200 pt-3 text-sm text-gray-700">
            <summary class="flex cursor-pointer list-none items-center gap-2 font-semibold text-gray-800 hover:text-brand-700 [&::-webkit-details-marker]:hidden">
                {{ MVH::chevron() }}
                <span>{{ count($dailyAnomalies['revisions']) }} laporan punya versi sebelumnya</span>
                <span class="font-normal text-gray-500">· yang dipakai versi terbaru</span>
            </summary>
            <p class="mt-2 max-w-[100ch] text-xs text-gray-600">Riwayat pembaruan laporan. Analisis hanya menggunakan versi terbaru.</p>
            @if($lateReports > 0)
                <p class="mt-1.5 text-xs text-gray-700">{{ $lateReports }} di antaranya laporan hari sebelumnya yang terlambat dikirim, dan sudah dikembalikan ke tanggalnya.</p>
            @endif
            <ul class="mt-2 max-h-60 space-y-1 overflow-auto text-xs">
                @foreach($dailyAnomalies['revisions'] as $revision)
                    <li>
                        <a class="font-semibold text-brand-700 hover:underline"
                           href="{{ route('report.analysis.data', ['type' => $revision['session'], 'vessel_id' => $revision['vessel_id'], 'start_date' => $revision['date'], 'end_date' => $revision['date']]) }}">
                            {{ $revision['vessel_id'] }} · {{ MVH::day($revision['date']) }} · {{ $revision['session'] === 'sea' ? 'Di laut' : 'Di pelabuhan' }}
                        </a>:
                        perubahan pada {{ implode(', ', array_map(static fn (string $field): string => ['rob_hsd' => 'sisa stok HSD', 'rob_mfo' => 'sisa stok MFO'][$field] ?? $field, $revision['changed_fields'])) }}.
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
    <div class="pb-4"></div>
</section>

<section id="daftar-temuan" class="rounded-lg border border-gray-200 bg-white" aria-labelledby="daftar-temuan-title" data-source-table>
    <div class="{{ $sectionHead }}">
        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
            <h2 id="daftar-temuan-title" class="text-sm font-semibold text-gray-900">
                Daftar temuan{{ $resumeFilters['finding_code'] ? ' · ' . $rules[$resumeFilters['finding_code']]['label'] : '' }}
            </h2>
            <span class="text-xs tabular-nums text-gray-500">{{ MVH::int($findings->total()) }} temuan</span>
        </div>
        <form method="GET" action="{{ route('report.analysis.checks') }}#daftar-temuan" role="search" aria-label="Cari temuan" class="flex flex-wrap items-center gap-2">
            @foreach($query + array_filter(['sort' => $findingSort !== 'jenis' ? $findingSort : null, 'dir' => $findingDir !== 'asc' ? $findingDir : null]) as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <span class="relative block">
                <svg aria-hidden="true" viewBox="0 0 24 24" class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" name="q" value="{{ $findingSearch }}" maxlength="100" aria-label="Cari temuan" placeholder="Kapal, tanggal, atau keterangan..."
                       class="h-9 w-[min(20rem,80vw)] rounded-md border border-gray-300 bg-white pl-8 pr-2.5 text-xs text-gray-900 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
            </span>
            <button type="submit" class="h-9 rounded-md bg-brand-600 px-3.5 text-xs font-semibold text-white hover:bg-brand-700 transition-colors">Cari</button>
            @if($findingSearch !== '')
                <a href="{{ route('report.analysis.checks', $query) }}#daftar-temuan" class="text-xs font-semibold text-brand-700 hover:underline">Hapus pencarian</a>
            @endif
        </form>
    </div>

    <div class="max-h-[72vh] overflow-auto" tabindex="0" role="region" aria-label="Daftar temuan">
        <table class="w-full min-w-[960px] text-left text-sm">
            <thead class="sticky top-0 z-10 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600 shadow-[inset_0_-1px_0_#e5e7eb]">
                <tr>
                    @foreach(['tanggal' => 'Tanggal', 'kapal' => 'Kapal', 'jenis' => 'Jenis temuan'] as $key => $label)
                        @php $active = $findingSort === $key; @endphp
                        <th scope="col"
                            @if($active) aria-sort="{{ $findingDir === 'asc' ? 'ascending' : 'descending' }}" @endif
                            class="whitespace-nowrap py-2.5 {{ $key === 'tanggal' ? 'pl-5 pr-3' : 'px-3' }}">
                            <a href="{{ $sortLink($key) }}"
                               class="inline-flex items-center gap-1 hover:text-gray-900 {{ $active ? 'text-brand-700' : '' }}"
                               title="Urutkan menurut {{ strtolower($label) }}">
                                {{ $label }}
                                <svg aria-hidden="true" viewBox="0 0 12 12" class="h-3 w-3 {{ $active ? 'text-brand-600' : 'text-gray-400' }}" fill="currentColor">
                                    @if(!$active)<path d="M6 1.5 9 5H3zM6 10.5 3 7h6z"/>@elseif($findingDir === 'asc')<path d="M6 2 10 8H2z"/>@else<path d="M6 10 2 4h8z"/>@endif
                                </svg>
                            </a>
                        </th>
                    @endforeach
                    <th scope="col" class="px-3 py-2.5">Keterangan</th>
                    <th scope="col" class="px-3 py-2.5 text-right">Laporan</th>
                    <th scope="col" class="py-2.5 pl-3 pr-5"><span class="sr-only">Rincian</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse($findings as $finding)
                    <tr class="border-b border-gray-100 align-top hover:bg-gray-50/80 transition-colors"
                        data-finding-code="{{ $finding['code'] }}"
                        data-finding-id="{{ $finding['id'] }}">
                        <td class="whitespace-nowrap py-2.5 pl-5 pr-3 tabular-nums text-gray-900">{{ MVH::day($finding['date']) }}</td>
                        <td class="px-3 py-2.5">
                            <span class="font-semibold text-gray-900">{{ $finding['vessel_id'] }}</span>
                            @if(isset($names[$finding['vessel_id']]))
                                <span class="block max-w-[10rem] truncate text-xs text-gray-500" title="{{ $names[$finding['vessel_id']] }}">{{ $names[$finding['vessel_id']] }}</span>
                            @endif
                        </td>
                        <td class="max-w-[16rem] px-3 py-2.5 text-gray-900">
                            {{ $rules[$finding['code']]['label'] }}
                            <span class="block text-xs text-gray-500">{{ $groupNames[$rules[$finding['code']]['group']] ?? '' }}</span>
                        </td>
                        <td class="max-w-[34rem] px-3 py-2.5 text-gray-700">
                            <span class="line-clamp-2" title="{{ $finding['message'] }}">{{ $finding['message'] }}</span>
                        </td>
                        <td class="px-3 py-2.5 text-right tabular-nums">{{ count($finding['related_row_ids']) }}</td>
                        <td class="py-2 pl-3 pr-5 text-right">
                            <button type="button"
                                    data-source-toggle
                                    aria-expanded="false"
                                    aria-controls="temuan-{{ $finding['id'] }}"
                                    class="inline-flex min-h-[30px] items-center gap-1 whitespace-nowrap rounded-md border border-gray-300 bg-white px-2.5 text-xs font-semibold text-gray-700 hover:border-brand-500 hover:text-brand-700 transition-colors">
                                <span>Rincian</span>
                                <svg aria-hidden="true" viewBox="0 0 12 12" class="h-3 w-3 transition-transform" fill="currentColor"><path d="M6 8.5 2.5 4.5h7z"/></svg>
                            </button>
                        </td>
                    </tr>
                    <tr id="temuan-{{ $finding['id'] }}" data-source-row hidden>
                        <td colspan="6" class="border-b border-gray-200 bg-gray-50/90 px-5 py-4">
                            <p class="max-w-[110ch] text-sm text-gray-700">{{ $finding['message'] }}</p>
                            <div class="mt-3 overflow-x-auto rounded-lg border border-gray-200 bg-white">
                                <table class="min-w-full text-xs tabular-nums">
                                    <thead class="bg-gray-50 text-gray-600">
                                        <tr class="border-b border-gray-200 text-left">
                                            <th class="p-2">Laporan</th>
                                            <th class="p-2">Rute tertulis</th>
                                            <th class="p-2 text-right">Jam</th>
                                            <th class="p-2 text-right">NM</th>
                                            <th class="p-2 text-right">Speed tertulis</th>
                                            <th class="p-2 text-right">Pembanding: jarak ÷ jam</th>
                                            <th class="p-2">Status hitungan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($finding['related_row_ids'] as $id)
                                            @if(isset($assessment['rows_by_id'][$id]))
                                                @php($row = $assessment['rows_by_id'][$id])
                                                <tr class="border-b border-gray-100 align-top">
                                                    <td class="whitespace-nowrap p-2">
                                                        <a class="font-medium text-brand-700 hover:underline"
                                                           href="{{ route('report.analysis.data', ['type' => 'sea', 'vessel_id' => $row['vessel_id'], 'start_date' => $row['date'], 'end_date' => $row['date'], 'assessment_start_date' => $resumeFilters['start_date'], 'assessment_end_date' => $resumeFilters['end_date']]) }}">{{ $row['date'] }}</a>
                                                        @if(!$row['in_period'])
                                                            <span class="block text-gray-500">Di luar rentang tanggal, hanya untuk konteks</span>
                                                        @endif
                                                    </td>
                                                    <td class="p-2">{{ $row['source_departure'] }} → {{ $row['source_destination'] }}</td>
                                                    <td class="p-2 text-right">{{ MVH::fmt($row['hours']) }}</td>
                                                    <td class="p-2 text-right">{{ MVH::fmt($row['nm']) }}</td>
                                                    <td class="p-2 text-right">{{ MVH::fmt($row['speed'], 2) }}</td>
                                                    <td class="p-2 text-right">{{ MVH::fmt($row['derived_speed'], 2) }}</td>
                                                    <td class="p-2">{{ $row['usage'] ?: 'Semua dipakai.' }}@if($row['incomplete']) Pelayarannya terpotong, tidak ikut nilai tengah.@endif</td>
                                                </tr>
                                            @endif
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            @if(!empty($finding['evidence']['deltas']))
                                <p class="mt-3 text-xs text-gray-600">Selisih kenaikan antar-laporan berurutan:</p>
                                <div class="mt-2 overflow-x-auto rounded-lg border border-gray-200 bg-white">
                                    <table class="min-w-full text-xs tabular-nums">
                                        <thead class="bg-gray-50 text-gray-600">
                                            <tr class="border-b border-gray-200 text-left">
                                                <th class="p-2">Dari → ke</th>
                                                <th class="p-2 text-right">Kenaikan jam</th>
                                                <th class="p-2 text-right">Kenaikan jarak (NM)</th>
                                                <th class="p-2 text-right">Kenaikan jarak ÷ jam (knot)</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($finding['evidence']['deltas'] as $delta)
                                                <tr class="border-b border-gray-100">
                                                    <td class="p-2">{{ $assessment['rows_by_id'][$delta['from_row_id']]['date'] ?? '' }} → {{ $assessment['rows_by_id'][$delta['to_row_id']]['date'] ?? '' }}</td>
                                                    <td class="p-2 text-right">{{ MVH::fmt($delta['hours']) }}</td>
                                                    <td class="p-2 text-right">{{ MVH::fmt($delta['nm']) }}</td>
                                                    <td class="p-2 text-right">{{ MVH::fmt($delta['derived_speed'], 2) }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif

                            @if(!empty($finding['evidence']['operational_events']))
                                <ul class="mt-2 list-disc pl-5 text-xs text-gray-600">
                                    @foreach($finding['evidence']['operational_events'] as $event)
                                        <li>{{ ['port' => 'Laporan di pelabuhan', 'arrival' => 'Laporan tiba', 'departure' => 'Laporan berangkat'][$event['type']] ?? $event['type'] }}: {{ $event['at'] ?? $event['date'] }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-12 text-center">
                            @if($findingSearch !== '')
                                <p class="font-semibold text-gray-900">Tidak ada temuan yang cocok dengan pencarian ini.</p>
                                <p class="mt-1 text-xs text-gray-500">Cari dengan kode kapal, tanggal (YYYY-MM-DD), atau kata lain di keterangan.</p>
                                <p class="mt-3">
                                    <a href="{{ route('report.analysis.checks', $query) }}#daftar-temuan"
                                       class="inline-flex min-h-[34px] items-center rounded-md border border-gray-300 bg-white px-3 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                        Hapus pencarian
                                    </a>
                                </p>
                            @else
                                <p class="font-semibold text-gray-900">Tidak ada temuan pada pilihan ini.</p>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-gray-200 px-5 py-3">
        {{ $findings->fragment('daftar-temuan')->links('components.report-analysis.pager') }}
    </div>
</section>
