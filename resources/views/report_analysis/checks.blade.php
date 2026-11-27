@extends('layouts.app')

@section('title', 'Pemeriksaan Data Laporan Maritim')

@section('content')
@php
    $fmt = static fn ($value, $decimals = 1) => $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
    $int = static fn ($value) => number_format((float) $value, 0, ',', '.');
    $sectionSummary = 'flex cursor-pointer list-none flex-wrap items-baseline gap-x-3 gap-y-1 px-5 py-3.5 bg-gray-50/70 rounded-t-lg [&::-webkit-details-marker]:hidden';
    $chevron = '<svg aria-hidden="true" viewBox="0 0 12 12" class="route-chevron h-3 w-3 shrink-0 self-center text-gray-500 transition-transform" fill="currentColor"><path d="M4 2.5 8 6l-4 3.5z"/></svg>';
    $coverageUnsynced = array_sum(array_column($coverage['unsynced'], 'days'));
    $coverageGaps = count(array_filter($coverage['vessels'], fn ($vessel) => $vessel['missing'] > 0));
    $sections = array_filter([
        'uncounted-title' => ['Resume anomali', $int($assessment['summary']['rows_with_finding'])],
        'daftar-temuan' => ['Daftar temuan', $int($findings->total())],
        'angka-kru' => ['Angka BBM tetap', count($crew['vessels']) && $resumeFilters['vessel_id'] === null ? count($crew['vessels']) : null],
        'data-coverage' => ['Data yang kurang', $coverageGaps ?: null],
        'other-documents' => ['Data pendukung', null],
        'sync-tools' => auth()->user()?->can('admin-access') ? ['Perbarui data', null] : null,
    ]);
@endphp
<div id="maritime-analysis" class="container mx-auto px-4 py-6 text-gray-800">
    <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50 px-6 py-4">
            <div>
                <h1 class="text-lg font-semibold text-gray-900">Maritime Report Analysis</h1>
                <p class="mt-0.5 text-xs text-gray-500">Pemeriksaan kualitas data, temuan anomali, dan kelengkapan laporan armada</p>
                @if($syncRun && $syncRun->active_key)<p class="mt-1.5 text-xs font-semibold text-sky-700"><i class="fas fa-arrows-rotate fa-spin mr-1"></i>Pengambilan data sedang berjalan. <a href="#sync-tools" class="underline">Lihat progres</a></p>@endif
            </div>
            <button type="button" onclick="document.getElementById('checksGuideModal')?.classList.remove('hidden')"
                    class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm hover:bg-gray-50 hover:text-sky-700 transition-colors">
                <i class="fas fa-circle-info text-sky-600"></i>
                <span>Panduan &amp; Istilah</span>
            </button>
        </div>

        <div class="p-6 space-y-6">
            @if(session('success'))
                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3.5 text-sm text-emerald-800 flex items-center gap-2" role="status">
                    <i class="fas fa-check-circle text-emerald-600"></i>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if($errors->any())
                <div class="rounded-lg border border-red-200 bg-red-50 p-3.5 text-sm text-red-700 flex items-center gap-2" role="alert">
                    <i class="fas fa-exclamation-circle text-red-600"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            @include('report_analysis.partials.nav')

            <div class="flex flex-wrap items-end justify-between gap-4">
                @include('report_analysis.partials.period_presets', ['route' => 'report.analysis.checks', 'start' => $analysis['start_date'], 'end' => $analysis['end_date'],
                    'keep' => array_intersect_key($resumeFilters, array_flip(['vessel_id', 'route_key', 'finding_code', 'fleet']))])
                <form method="GET" action="{{ route('report.analysis.checks') }}" class="flex flex-wrap items-end gap-2" aria-label="Periode">
                    @foreach(['vessel_id', 'route_key', 'finding_code', 'fleet'] as $key)
                        @if($resumeFilters[$key] !== null)<input type="hidden" name="{{ $key }}" value="{{ $resumeFilters[$key] }}">@endif
                    @endforeach
                    <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">Dari tanggal
                        <input type="date" name="start_date" value="{{ $analysis['start_date'] }}" max="{{ today()->toDateString() }}" required class="h-9 rounded-md border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900 focus:border-sky-600 focus:outline-none focus:ring-1 focus:ring-sky-600">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">Sampai tanggal
                        <input type="date" name="end_date" value="{{ $analysis['end_date'] }}" max="{{ today()->toDateString() }}" required class="h-9 rounded-md border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900 focus:border-sky-600 focus:outline-none focus:ring-1 focus:ring-sky-600">
                    </label>
                    <button type="submit" class="h-9 rounded-md bg-sky-600 px-4 text-sm font-medium text-white hover:bg-sky-700 transition-colors">Tampilkan</button>
                </form>
            </div>

            @php
                $activeFilters = array_filter([
                    'finding_code' => $resumeFilters['finding_code'] === null ? null : 'Jenis: '.$assessment['rules'][$resumeFilters['finding_code']]['label'],
                    'route_key' => $resumeFilters['route_key'] === null ? null : 'Rute: '.($resumeRoutes[$resumeFilters['route_key']] ?? $resumeFilters['route_key']),
                ]);
            @endphp
            @include('report_analysis.partials.vessel_picker', ['pickerVessels' => $pickerVessels, 'pickerVessel' => $resumeFilters['vessel_id'],
                'pickerFleet' => $resumeFilters['fleet'], 'pickerRoute' => 'report.analysis.checks',
                'pickerQuery' => array_filter(['start_date' => $resumeFilters['start_date'], 'end_date' => $resumeFilters['end_date'],
                    'route_key' => $resumeFilters['route_key'], 'finding_code' => $resumeFilters['finding_code']], fn ($value) => $value !== null)])
            @if($activeFilters !== [])
                <nav aria-label="Filter aktif" class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="font-semibold text-gray-600">Filter aktif:</span>
                    @foreach($activeFilters as $key => $label)
                        <a href="{{ route('report.analysis.checks', array_filter(array_diff_key($resumeFilters, [$key => true]), fn ($value) => $value !== null)) }}" aria-label="Hapus filter {{ $label }}"
                           class="inline-flex min-h-[30px] items-center gap-1.5 rounded-md border border-sky-600 bg-sky-50 px-3 font-semibold text-sky-800 hover:bg-sky-100 transition-colors">{{ $label }} <span aria-hidden="true">×</span></a>
                    @endforeach
                </nav>
            @endif

            {{-- Bilah bagian: tetap terlihat saat digulir, dengan jumlah tiap bagian. --}}
            <nav aria-label="Bagian halaman" data-section-nav class="sticky top-0 z-20 -mx-2 flex gap-1 overflow-x-auto border-b border-gray-200 bg-white/95 px-2 py-2 backdrop-blur">
                @foreach($sections as $id => [$label, $count])
                    <a href="#{{ $id }}" class="inline-flex min-h-[34px] shrink-0 items-center gap-1.5 whitespace-nowrap rounded-md px-3 text-xs font-semibold text-gray-600 hover:bg-gray-100 hover:text-gray-900 transition-colors">{{ $label }}@if($count !== null)<span class="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] tabular-nums text-gray-700">{{ $count }}</span>@endif</a>
                @endforeach
            </nav>

            @include('report_analysis.partials.anomaly_resume')

            @include('report_analysis.partials.crew_numbers', ['crew' => $crew, 'start' => $analysis['start_date'], 'end' => $analysis['end_date'],
                'vesselId' => $resumeFilters['vessel_id'], 'fleet' => $resumeFilters['fleet']])

            @php
                $coverageRange = static function (array $run): string {
                    [$from, $to] = [\Carbon\Carbon::parse($run['from'])->locale('id'), \Carbon\Carbon::parse($run['to'])->locale('id')];

                    return match (true) {
                        $run['days'] === 1 => $from->translatedFormat('j M Y'),
                        $from->format('Y-m') === $to->format('Y-m') => $from->format('j').'–'.$to->translatedFormat('j M Y'),
                        $from->year === $to->year => $from->translatedFormat('j M').' – '.$to->translatedFormat('j M Y'),
                        default => $from->translatedFormat('j M Y').' – '.$to->translatedFormat('j M Y'),
                    };
                };
                $coverageStart = \Carbon\Carbon::parse($analysis['start_date']);
                $coverageSpan = static fn (array $run) => 'left:'.round(100 * $coverageStart->diffInDays(\Carbon\Carbon::parse($run['from'])) / $coverage['days'], 2).'%;width:'.round(100 * $run['days'] / $coverage['days'], 2).'%';
            @endphp
            <details id="data-coverage" data-coverage class="rounded-lg border border-gray-200 bg-white">
                <style>.coverage-bar i{position:absolute;top:0;bottom:0;min-width:2px;background:#dc2626}.coverage-bar i.unsynced{background:#fcd34d}</style>
                <summary class="{{ $sectionSummary }}">{!! $chevron !!}<h2 class="text-sm font-semibold text-gray-900">Data yang kurang</h2><span class="text-xs text-gray-500">{{ $coverageGaps }} dari {{ count($coverage['vessels']) }} kapal punya tanggal tanpa laporan{{ $coverageUnsynced ? ' · '.$coverageUnsynced.' hari belum di-sync' : '' }}</span></summary>
                <div class="border-t border-gray-200 px-5 pb-5 pt-4">
                <p class="text-xs text-gray-600">Tanggal tanpa laporan At Sea maupun In Port, {{ $coverageRange(['from' => $analysis['start_date'], 'to' => $analysis['end_date'], 'days' => $coverage['days']]) }}. Kapal dengan tanggal kosong terbanyak ditampilkan di atas.</p>
                @if($coverage['unsynced'] !== [])
                    <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900">
                        <p>Belum di-sync: {{ implode(', ', array_map(fn ($run) => $coverageRange($run).' ('.$run['days'].' hari)', $coverage['unsynced'])) }}. Pada tanggal ini tidak ada laporan dari kapal mana pun di data lokal.</p>
                        @can('admin-access')
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach($coverage['unsynced'] as $run)
                                    @if($run['days'] <= 30)
                                        <form method="POST" action="{{ route('report.analysis.sync-all') }}">@csrf<input type="hidden" name="from" value="{{ $run['from'] }}"><input type="hidden" name="to" value="{{ $run['to'] }}">
                                            <button @disabled($syncRun && $syncRun->active_key) class="rounded-md border border-amber-300 bg-white px-2.5 py-1 text-xs font-semibold text-amber-900 hover:border-amber-500 disabled:opacity-50">Sync {{ $coverageRange($run) }}</button></form>
                                    @endif
                                @endforeach
                            </div>
                        @endcan
                    </div>
                @endif
                <p class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-600" aria-hidden="true">
                    <span class="flex items-center gap-1.5"><span class="inline-block h-2.5 w-4 rounded-sm bg-gray-200"></span>Ada laporan</span>
                    <span class="flex items-center gap-1.5"><span class="inline-block h-2.5 w-4 rounded-sm" style="background:#dc2626"></span>Tanpa laporan</span>
                    @if($coverage['unsynced'] !== [])<span class="flex items-center gap-1.5"><span class="inline-block h-2.5 w-4 rounded-sm" style="background:#fcd34d"></span>Belum di-sync</span>@endif
                </p>
                <div class="mt-2.5 space-y-1.5">
                    @foreach($coverage['vessels'] as $vessel)
                        <div class="grid grid-cols-[minmax(8rem,14rem)_minmax(0,1fr)_7rem] items-center gap-x-3 text-xs" data-coverage-vessel="{{ $vessel['id'] }}" data-missing="{{ $vessel['missing'] }}">
                            <span class="truncate"><span class="font-semibold text-gray-900">{{ $vessel['id'] }}</span> <span class="text-gray-600">{{ $vessel['name'] }}</span></span>
                            <span class="coverage-bar relative block h-3 overflow-hidden rounded-sm bg-gray-200">@foreach($coverage['unsynced'] as $run)<i class="unsynced" style="{{ $coverageSpan($run) }}"></i>@endforeach @foreach($vessel['runs'] as $run)<i title="{{ $coverageRange($run) }} ({{ $run['days'] }} hari)" style="{{ $coverageSpan($run) }}"></i>@endforeach</span>
                            <span class="text-right tabular-nums {{ $vessel['missing'] ? 'font-medium text-gray-900' : 'text-emerald-700' }}">{{ $vessel['missing'] ? $vessel['missing'].' hari kosong' : 'Lengkap' }}</span>
                        </div>
                    @endforeach
                </div>
                </div>
            </details>

            @php
                $stockDay = static fn ($date) => \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('j M Y');
                $stockLink = static fn (array $row, string $date) => route('report.analysis.data', ['type' => in_array('sea', $row['sessions'], true) ? 'sea' : 'port',
                    'vessel_id' => $row['vessel_id'], 'start_date' => $date, 'end_date' => $date]);
                $liters = static fn ($value) => number_format(abs((float) $value), 0, ',', '.');
                $subTitle = 'text-sm font-semibold text-gray-900';
                $statLabel = 'text-xs font-medium text-gray-500';
                $statValue = 'text-xl font-bold tabular-nums text-gray-900';
            @endphp
            <details id="other-documents" class="rounded-lg border border-gray-200 bg-white">
                <summary class="{{ $sectionSummary }}">{!! $chevron !!}<h2 class="text-sm font-semibold text-gray-900">Data pendukung (bukan At Sea): stok BBM, laporan tiba, berangkat, dan catatan kru</h2></summary>
                <div class="divide-y divide-gray-200 border-t border-gray-200">
                    <div class="px-5 py-3.5 text-xs text-gray-600">
                        <p class="max-w-[110ch]">Pemeriksaan tambahan di luar analisis At Sea (stok ROB, dokumen Arrival/Departure, dan catatan kru). Analisis kapal tidak memakai angka laporan tiba.</p>
                        @if($resumeFilters['fleet'] !== null && $resumeFilters['vessel_id'] === null)
                            <p class="mt-2 font-semibold text-amber-800">Bagian ini masih berisi semua kapal. Pilih satu kapal untuk menyaringnya.</p>
                        @endif
                    </div>

                    <section class="px-5 py-4" aria-labelledby="inventory-title">
                        <h3 id="inventory-title" class="{{ $subTitle }}">Apakah sisa stok BBM sesuai pemakaian?</h3>
                        <p class="mt-1 max-w-[110ch] text-xs text-gray-600">Membandingkan sisa BBM yang dilaporkan (ROB) dengan estimasi sisa (ROB sebelumnya dikurangi konsumsi). Selisih dapat terjadi karena pengisian bunker, koreksi, salah ketik, atau perbedaan waktu ukur.</p>
                        <details class="mt-1.5 text-xs text-gray-500"><summary class="cursor-pointer font-medium text-sky-700 hover:underline">Asumsi perhitungan stok</summary><p class="mt-1.5 max-w-[110ch] text-gray-600">{{ $inventory['note'] }}</p></details>

                        @if ($inventory['comparisons'] === 0)
                            <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900">
                                Sisa stok belum bisa dibandingkan. Belum ada dua laporan berurutan yang sama-sama mencatat sisa stok untuk kapal dan jenis BBM yang sama
                                ({{ $inventory['distinct_dates'] }} tanggal laporan pada pilihan ini).
                            </p>
                        @else
                            <p class="mt-3 text-sm text-gray-700">
                                <strong class="tabular-nums">{{ round(100 * $inventory['exact'] / $inventory['comparisons']) }}%</strong> sisa stok cocok dengan pemakaiannya (selisih ≤ {{ $inventory['noise_threshold_l'] }} L), dari <strong class="tabular-nums">{{ $int($inventory['comparisons']) }}</strong> perbandingan pada {{ $inventory['vessels_with_data'] }} kapal.
                                {{ $int($inventory['skipped']) }} perbandingan lain dilewati karena jeda tanggal laporan.
                            </p>
                            <div class="mt-4 grid gap-4 lg:grid-cols-3">
                                <div class="rounded-lg border border-gray-200 bg-gray-50/50 p-3.5">
                                    <h4 class="text-xs font-semibold text-gray-900">Turun lebih banyak dari pemakaian tercatat</h4>
                                    <ul class="mt-2 max-h-64 space-y-2 overflow-auto text-xs tabular-nums">
                                        @forelse ($inventory['decreases'] as $row)
                                            <li><a class="font-semibold text-sky-700 hover:underline" href="{{ $stockLink($row, $row['largest_date']) }}">{{ $row['vessel_id'] }} ({{ $row['fuel'] }}): {{ $liters($row['total_l']) }} L ({{ $row['count'] }}×)</a>
                                                <span class="block text-[11px] text-gray-500">terbesar {{ $stockDay($row['largest_date']) }}: {{ $liters($row['largest_l']) }} L</span></li>
                                        @empty
                                            <li class="text-gray-500">Tidak ada penurunan di atas {{ $inventory['noise_threshold_l'] }} L.</li>
                                        @endforelse
                                    </ul>
                                </div>
                                <div class="rounded-lg border border-gray-200 bg-gray-50/50 p-3.5">
                                    <h4 class="text-xs font-semibold text-gray-900">Naik di luar pemakaian <span class="font-normal text-gray-500">(pengisian / koreksi)</span></h4>
                                    <ul class="mt-2 max-h-64 space-y-2 overflow-auto text-xs tabular-nums">
                                        @forelse ($inventory['increases'] as $row)
                                            <li><a class="font-semibold text-sky-700 hover:underline" href="{{ $stockLink($row, $row['largest_date']) }}">{{ $row['vessel_id'] }} ({{ $row['fuel'] }}): {{ $liters($row['total_l']) }} L ({{ $row['count'] }}×)</a>
                                                <span class="block text-[11px] text-gray-500">terbesar {{ $stockDay($row['largest_date']) }}: {{ $liters($row['largest_l']) }} L</span></li>
                                        @empty
                                            <li class="text-gray-500">Tidak ada kenaikan di atas {{ $inventory['noise_threshold_l'] }} L.</li>
                                        @endforelse
                                    </ul>
                                </div>
                                <div class="rounded-lg border border-gray-200 bg-gray-50/50 p-3.5">
                                    <h4 class="text-xs font-semibold text-gray-900">Lonjakan yang kembali normal <span class="font-normal text-gray-500">({{ $int($inventory['typo_count']) }})</span></h4>
                                    <ul class="mt-2 max-h-64 space-y-2 overflow-auto text-xs tabular-nums">
                                        @forelse ($inventory['typos'] as $row)
                                            <li><a class="font-semibold text-sky-700 hover:underline" href="{{ $stockLink($row, $row['date']) }}">{{ $row['vessel_id'] }} ({{ $row['fuel'] }}) · {{ $stockDay($row['date']) }}</a>
                                                <span class="block text-[11px] text-gray-500">ROB {{ $liters($row['before']) }} → {{ $liters($row['value']) }} → {{ $liters($row['after']) }} L</span></li>
                                        @empty
                                            <li class="text-gray-500">Tidak ada lonjakan yang kembali normal.</li>
                                        @endforelse
                                    </ul>
                                </div>
                            </div>
                        @endif
                    </section>

                    <section class="px-5 py-4" aria-labelledby="arrival-completeness-title">
                        <h3 id="arrival-completeness-title" class="{{ $subTitle }}">Kelengkapan laporan tiba (Arrival)</h3>
                        @if (($management['quality']['total'] ?? 0) > 0)
                            <p class="mt-1 text-sm text-gray-700">
                                <strong class="tabular-nums">{{ $int($management['quality']['used']) }}</strong> dari <strong class="tabular-nums">{{ $int($management['quality']['total']) }}</strong> laporan tiba ({{ $management['quality']['used_pct'] }}%) sudah lengkap menurut aturan pemeriksaan.
                            </p>
                            <table class="mt-2 w-full max-w-xl text-sm">
                                <tbody>
                                    @foreach ($management['quality']['reasons'] as $reason)
                                        <tr class="border-b border-gray-100"><td class="py-1.5 pr-3 text-gray-700">{{ $reason['label'] }}</td><td class="py-1.5 text-right font-semibold tabular-nums text-gray-900">{{ $int($reason['count']) }} laporan</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <p class="mt-2 text-xs text-gray-500">Sumber data: @foreach ($management['quality']['sources'] as $source => $count) {{ $source }} ({{ $int($count) }})@if (!$loop->last), @endif @endforeach</p>
                        @else
                            <p class="mt-1 text-xs text-gray-500">Belum ada laporan tiba pada pilihan ini.</p>
                        @endif
                        <p class="mt-2 text-xs text-gray-700">Laporan berangkat bertanggal setelah hari ini: {{ $futureDepartures }}.</p>
                        <p class="mt-2 text-xs"><a class="font-semibold text-sky-700 hover:underline" href="{{ route('report.analysis.data', array_filter(['type' => 'voyage', 'flagged_only' => 1, 'vessel_id' => $resumeFilters['vessel_id'], 'start_date' => $resumeFilters['start_date'], 'end_date' => $resumeFilters['end_date']])) }}">Lihat laporan tiba yang perlu dicek di Data sumber &rarr;</a></p>
                    </section>

                    <section class="px-5 py-4" aria-labelledby="pairing-title">
                        <h3 id="pairing-title" class="{{ $subTitle }}">Apakah laporan berangkat dan tiba sudah tersambung?</h3>
                        <p class="mt-1 max-w-[110ch] text-xs text-gray-600">
                            Setiap laporan tiba dicocokkan dengan laporan berangkat kapal yang sama berdasarkan waktu dan rute.
                        </p>
                        <dl class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(min(12rem,100%),1fr))] gap-3">
                            @foreach ($management['pairing']['groups'] as $group)
                                <div class="flex flex-col gap-0.5 rounded-lg border border-gray-200 bg-gray-50/60 px-4 py-3">
                                    <dt class="{{ $statLabel }}">{{ $group['label'] }}</dt>
                                    <dd class="{{ $statValue }}">{{ $int($group['count']) }}</dd>
                                    @if ($group['note'] && $group['status'] !== 'terverifikasi')
                                        <dd><details class="mt-1 text-xs text-gray-500"><summary class="cursor-pointer text-sky-700 hover:underline">Contoh catatan</summary><p class="mt-1 text-gray-600">{{ $group['note'] }}</p></details></dd>
                                    @endif
                                </div>
                            @endforeach
                        </dl>
                        <p class="mt-3 text-sm text-gray-700">
                            <strong class="tabular-nums">{{ $management['pairing']['verified'] }}</strong> dari
                            {{ $int($management['pairing']['total']) }} perjalanan antarpelabuhan punya pasangan yang cocok.
                        </p>
                        @if ($management['pairing']['voyage_numbers'] !== [])
                            <details class="mt-3">
                                <summary class="cursor-pointer text-xs font-semibold text-sky-700 hover:underline">Nomor voyage yang terbaca ({{ count($management['pairing']['voyage_numbers']) }})</summary>
                                <div class="mt-2 max-h-72 overflow-auto rounded-lg border border-gray-200">
                                    <table class="min-w-full text-sm">
                                        <thead class="sticky top-0 bg-gray-50 text-xs font-semibold uppercase text-gray-600"><tr class="text-left"><th class="px-3 py-2">Nomor di laporan</th><th class="px-3 py-2">Urutan</th><th class="px-3 py-2">Tahun</th></tr></thead>
                                        <tbody class="divide-y divide-gray-100">
                                            @foreach ($management['pairing']['voyage_numbers'] as $vn)
                                                <tr><td class="px-3 py-1.5 font-mono text-xs">{{ $vn['raw'] }}</td><td class="px-3 py-1.5 tabular-nums">{{ $vn['seq'] ?? '—' }}</td><td class="px-3 py-1.5 tabular-nums">{{ $vn['year'] ?? '—' }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <p class="mt-2 text-xs text-gray-500">{{ $management['pairing']['voyage_number_note'] }}</p>
                            </details>
                        @endif
                    </section>

                    <section class="px-5 py-4" aria-labelledby="port-observations-title">
                        <h3 id="port-observations-title" class="{{ $subTitle }}">Pengamatan laporan harian di pelabuhan (In Port)</h3>
                        <p class="mt-1 max-w-[110ch] text-xs text-gray-600">Catatan informasi (bukan anomali): {{ $dailyAnomalies['observations']['stationary_reports'] }} laporan At Sea dengan speed dan jarak nol,
                            {{ $dailyAnomalies['observations']['zero_fuel_reports'] }} laporan dengan total konsumsi nol/kosong, dan
                            {{ $dailyAnomalies['observations']['missing_port_position'] }} laporan In Port tanpa posisi.</p>
                        @php $portFindings = array_values(array_filter($dailyAnomalies['findings'], fn ($finding) => $finding['session'] === 'port')); @endphp
                        @if($portFindings !== [])
                            <div class="mt-3 max-h-72 overflow-auto rounded-lg border border-gray-200">
                                <table class="min-w-full text-xs">
                                    <tbody class="divide-y divide-gray-100">
                                        @foreach($portFindings as $finding)
                                            <tr class="align-top"><td class="whitespace-nowrap px-3 py-2"><a class="font-semibold text-sky-700 hover:underline" href="{{ route('report.analysis.data', ['type' => 'port', 'vessel_id' => $finding['vessel_id'], 'start_date' => $finding['date'], 'end_date' => $finding['date']]) }}">{{ $finding['vessel_id'] }} · {{ $stockDay($finding['date']) }}</a></td><td class="px-3 py-2 text-gray-700">{{ $finding['message'] }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </section>

                    <section class="px-5 py-4" aria-labelledby="remarks-title">
                        <h3 id="remarks-title" class="{{ $subTitle }}">Catatan kru (REMARKS)</h3>
                        <p class="mt-1 max-w-[110ch] text-xs text-gray-600">
                            Ringkasan kegiatan kapal yang dikenali dari kolom catatan kru.
                        </p>
                        <dl class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(min(12rem,100%),1fr))] gap-3">
                            @foreach([
                                ['Tahap labuh terbaca', $int($management['remarks']['legs_with_events']), 'dari '.$int($management['remarks']['legs_with_remarks']).' perjalanan'],
                                ['Koreksi ROB manual', count($management['remarks']['rob_revisions']), 'catatan perubahan stok'],
                                ['Pengisian oli mesin', $int($management['remarks']['oil_topups_l']), 'liter oli ("tambah LO")'],
                                ['Suhu bantalan', count($management['remarks']['bearing_temperatures']), 'catatan suhu main bearing'],
                            ] as [$label, $value, $sub])
                                <div class="flex flex-col gap-0.5 rounded-lg border border-gray-200 bg-gray-50/60 px-4 py-3">
                                    <dt class="{{ $statLabel }}">{{ $label }}</dt>
                                    <dd class="{{ $statValue }}">{{ $value }}</dd>
                                    <dd class="text-xs text-gray-500">{{ $sub }}</dd>
                                </div>
                            @endforeach
                        </dl>

                        @if ($management['remarks']['phases'] !== [])
                            <div class="mt-4">
                                <p class="text-xs font-semibold text-gray-800">Tahap labuh yang berhasil dibaca</p>
                                <ul class="mt-1.5 flex flex-wrap gap-1.5">
                                    @foreach ($management['remarks']['phases'] as $phase)
                                        <li class="inline-flex h-6 items-center rounded-md border border-gray-200 bg-gray-50 px-2 text-xs text-gray-700">{{ $phase['label'] }}: <strong class="ml-1 tabular-nums text-gray-900">{{ $phase['count'] }}</strong></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if ($management['remarks']['rob_revisions'] !== [])
                            <div class="mt-4">
                                <p class="text-xs font-semibold text-gray-800">Koreksi ROB manual</p>
                                <div class="mt-2 max-h-72 overflow-auto rounded-lg border border-gray-200">
                                    <table class="min-w-full text-xs">
                                        <thead class="sticky top-0 bg-gray-50 text-xs font-semibold uppercase text-gray-600"><tr class="text-left"><th class="px-3 py-2">Kapal</th><th class="px-3 py-2">Rute</th><th class="px-3 py-2">Jenis</th><th class="px-3 py-2">Tanggal acuan</th><th class="px-3 py-2 text-right">Nilai</th></tr></thead>
                                        <tbody class="divide-y divide-gray-100">
                                            @foreach ($management['remarks']['rob_revisions'] as $revision)
                                                <tr>
                                                    <td class="px-3 py-1.5 font-semibold">{{ $revision['vessel_id'] }}</td>
                                                    <td class="px-3 py-1.5">{{ $revision['route'] }}</td>
                                                    <td class="px-3 py-1.5">{{ $revision['fuel'] }}</td>
                                                    <td class="px-3 py-1.5">{{ $revision['date'] ?? 'tidak dicatat' }}</td>
                                                    <td class="px-3 py-1.5 text-right tabular-nums">{{ $int($revision['value']) }} L</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif

                        @if ($management['remarks']['bearing_temperatures'] !== [])
                            <div class="mt-4">
                                <p class="text-xs font-semibold text-gray-800">Suhu bantalan mesin tercatat</p>
                                <ul class="mt-1.5 space-y-1 text-xs text-gray-700">
                                    @foreach ($management['remarks']['bearing_temperatures'] as $bearing)
                                        <li>{{ $bearing['vessel_id'] }} · {{ $bearing['route'] }} · {{ implode(', ', $bearing['values']) }} °C (tertinggi {{ $fmt($bearing['max'], 0) }} °C)</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if ($management['remarks']['unknown_codes'] !== [])
                            <div class="mt-4" data-crew-notes="information">
                                <p class="text-xs font-semibold text-gray-800">Singkatan kru yang belum dikenali</p>
                                <p class="mt-0.5 text-xs text-gray-500">{{ $management['remarks']['note'] }}</p>
                                <ul class="mt-1.5 flex flex-wrap gap-1.5">
                                    @foreach ($management['remarks']['unknown_codes'] as $unknown)
                                        <li class="inline-flex h-6 items-center rounded-md border border-gray-200 bg-gray-50 px-2 text-xs text-gray-700">{{ $unknown['code'] }}: <strong class="ml-1 tabular-nums text-gray-900">{{ $unknown['count'] }}</strong></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </section>
                </div>
            </details>

            @can('admin-access')
                @php
                    $syncLatestExpected = \App\Services\ReportCoverage::latestExpectedDate();
                    $syncTodayReady = \Carbon\Carbon::now('Asia/Jakarta')->hour >= \App\Services\ReportCoverage::DAILY_SYNC_READY_HOUR;
                @endphp
                <details id="sync-tools" class="rounded-lg border border-gray-200 bg-white" @if($syncRun && $syncRun->active_key) open @endif>
                    <summary class="{{ $sectionSummary }}">{!! $chevron !!}<h2 class="text-sm font-semibold text-gray-900">Perbarui Data Laporan</h2><span class="text-xs text-gray-500">Menarik laporan tiba, berangkat, At Sea, dan In Port dari server SPIL</span></summary>
                    <div class="border-t border-gray-200 px-5 pb-5 pt-4">
                    <p class="text-xs text-gray-600">Menarik empat jenis laporan sekaligus (Arrival, Departure, At Sea, dan In Port). Maksimal 30 hari per penarikan.@if(!$syncTodayReady) Data hari ini baru dapat di-sync setelah pukul {{ sprintf('%02d:00', \App\Services\ReportCoverage::DAILY_SYNC_READY_HOUR) }} WIB.@endif</p>
                    <form method="POST" action="{{ route('report.analysis.sync-all') }}" class="mt-3 flex flex-wrap items-end gap-2">
                        @csrf
                        <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">Periode
                            <select id="sync-period" class="h-9 rounded-md border border-gray-300 bg-white px-2.5 pr-8 text-sm font-normal text-gray-900 focus:border-sky-600 focus:outline-none">
                                <option value="7">7 hari terakhir</option>
                                <option value="14">14 hari terakhir</option>
                                <option value="30">30 hari terakhir</option>
                                <option value="custom">Tanggal pilihan</option>
                            </select>
                        </label>
                        <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">Dari
                            <input type="date" id="sync-from" name="from" value="{{ $syncLatestExpected->copy()->subDays(6)->toDateString() }}" required class="h-9 rounded-md border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900 focus:border-sky-600 focus:outline-none">
                        </label>
                        <label class="flex flex-col gap-1 text-xs font-medium text-gray-700">Sampai
                            <input type="date" id="sync-to" name="to" value="{{ $syncLatestExpected->toDateString() }}" required class="h-9 rounded-md border border-gray-300 bg-white px-2.5 text-sm font-normal text-gray-900 focus:border-sky-600 focus:outline-none">
                        </label>
                        <button id="sync-submit" @disabled($syncRun && $syncRun->active_key) class="h-9 rounded-md bg-amber-500 px-4 text-sm font-medium text-white hover:bg-amber-600 disabled:opacity-50 transition-colors">Perbarui Semua Data</button>
                    </form>
                    <p class="mt-2.5 flex items-center gap-1.5 text-xs text-gray-600">
                        <span id="api-status-dot" class="inline-block h-2 w-2 rounded-full bg-gray-400"></span>
                        <span id="api-status-text">Memeriksa koneksi ke server SPIL…</span>
                    </p>
                    @if($syncRun)
                        <div id="sync-run" data-url="{{ route('report.analysis.sync-status', $syncRun->id) }}" data-active="{{ $syncRun->active_key ? '1' : '0' }}" class="mt-3 rounded-lg border border-gray-200 bg-gray-50 p-3.5 text-sm" role="status" aria-live="polite">
                            <p class="font-medium text-gray-900">Pengambilan {{ $syncRun->from_date }} s/d {{ $syncRun->to_date }} · <span id="sync-state" class="text-sky-700">{{ ['queued' => 'Menunggu giliran', 'running' => 'Sedang mengambil data', 'done' => 'Selesai', 'partial' => 'Selesai, sebagian belum berhasil', 'failed' => 'Berhenti, lihat keterangan'][$syncRun->status] ?? $syncRun->status }}</span></p>
                            <p id="sync-message" class="mt-1 text-xs text-gray-600">{{ $syncRun->message }}</p>
                            <progress id="sync-progress" class="mt-2 w-full" value="{{ $syncRun->processed_documents }}" max="{{ (\Carbon\Carbon::parse($syncRun->from_date)->diffInDays(\Carbon\Carbon::parse($syncRun->to_date)) + 1) * 4 }}"></progress>
                        </div>
                    @endif
                    </div>
                </details>
            @endcan

            @php $sr = $syncRun && !$syncRun->active_key ? json_decode($syncRun->result ?? 'null', true) : null; @endphp
            @if($sr)
                <details id="sync-results" class="rounded-lg border border-gray-200 bg-white" @if($syncRun->status === 'failed' || $sr['total_failed'] > 0) open @endif>
                    <summary id="sync-result-title" class="{{ $sectionSummary }}">{!! $chevron !!}<h2 class="text-sm font-semibold text-gray-900">Hasil Pengambilan Data</h2><span class="text-xs text-gray-500">{{ $sr['total_new'] }} baru · {{ $sr['total_failed'] }} gagal · {{ \Carbon\Carbon::parse($sr['from'])->locale('id')->translatedFormat('j M Y') }} – {{ \Carbon\Carbon::parse($sr['to'])->locale('id')->translatedFormat('j M Y') }}</span></summary>
                    <div class="border-t border-gray-200 px-5 pb-5 pt-4">
                    <p class="text-xs text-gray-600">
                        Periode {{ \Carbon\Carbon::parse($sr['from'])->locale('id')->translatedFormat('d M Y') }} – {{ \Carbon\Carbon::parse($sr['to'])->locale('id')->translatedFormat('d M Y') }} ({{ $sr['days'] }} hari).
                        @if($sr['total_failed'] > 0)<span class="font-semibold text-red-700">Sebagian gagal ({{ $sr['total_failed'] }}).</span>@endif
                    </p>
                    @if($syncRun->status === 'failed')<p class="mt-2 text-xs text-red-700">Proses berhenti sebelum seluruh rentang selesai ({{ $syncRun->completed_days }} hari selesai diperiksa).</p>@endif
                    <div class="mt-3 overflow-x-auto rounded-lg border border-gray-200">
                        <table class="w-full min-w-[640px] text-left text-sm tabular-nums">
                            <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600">
                                <tr><th class="px-3 py-2.5">Jenis Laporan</th><th class="px-3 py-2.5 text-right">Data Ditarik</th><th class="px-3 py-2.5 text-right">Baru</th><th class="px-3 py-2.5 text-right">Diperbarui</th><th class="px-3 py-2.5 text-right">Tetap Sama</th><th class="px-3 py-2.5 text-right"><div class="inline-flex items-center justify-end gap-1 whitespace-nowrap"><span>Dilewati</span>@include('report_analysis.partials.info', ['label' => 'dilewati', 'text' => 'Laporan dari server yang tidak disimpan sebagai baris tersendiri: dikirim lebih dari sekali untuk kapal dan tanggal yang sama (versi terbaru dipakai, versi lain tetap tersimpan di data mentah), atau isian wajib kosong.'])</div></th><th class="px-3 py-2.5">Keterangan</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($sr['documents'] as $doc)
                                    <tr>
                                        <td class="px-3 py-2 font-semibold">{{ $doc['label'] }}</td>
                                        <td class="px-3 py-2 text-right">{{ $int($doc['fetched']) }}</td>
                                        <td class="px-3 py-2 text-right font-semibold text-emerald-700">{{ $int($doc['new']) }}</td>
                                        <td class="px-3 py-2 text-right">{{ $int($doc['updated']) }}</td>
                                        <td class="px-3 py-2 text-right">{{ $int($doc['unchanged']) }}</td>
                                        <td class="px-3 py-2 text-right">{{ $int($doc['skipped']) }}</td>
                                        <td class="px-3 py-2 text-xs text-gray-600">{{ $doc['error'] ?? 'Berhasil' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="border-t border-gray-200 bg-gray-50 font-semibold">
                                <tr><td class="px-3 py-2">Total</td><td class="px-3 py-2 text-right">{{ $int($sr['total_fetched']) }}</td><td class="px-3 py-2 text-right">{{ $int($sr['total_new']) }}</td><td class="px-3 py-2 text-right">{{ $int($sr['total_updated']) }}</td><td class="px-3 py-2 text-right">{{ $int($sr['total_unchanged']) }}</td><td class="px-3 py-2 text-right">{{ $int($sr['total_skipped']) }}</td><td></td></tr>
                            </tfoot>
                        </table>
                    </div>
                    </div>
                </details>
            @endif
        </div>
    </div>
</div>

{{-- Modal Panduan & Glosarium --}}
<div id="checksGuideModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="checks-guide-title">
    <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity" onclick="document.getElementById('checksGuideModal').classList.add('hidden')"></div>
    <div class="relative z-10 flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-lg shadow-2xl">
        <div class="flex items-center justify-between border-b border-gray-700 bg-gray-800 px-5 py-4 text-white">
            <h3 id="checks-guide-title" class="text-sm font-semibold flex items-center gap-2"><i class="fas fa-book-open text-sky-400"></i>Panduan &amp; Istilah Pemeriksaan Data</h3>
            <button type="button" onclick="document.getElementById('checksGuideModal').classList.add('hidden')" class="text-gray-400 hover:text-white transition-colors p-1 rounded focus:outline-none" aria-label="Tutup panduan"><i class="fas fa-times"></i></button>
        </div>
        <div class="overflow-y-auto bg-white p-5 space-y-4 text-xs leading-relaxed text-gray-700">
            <ul class="list-disc space-y-1.5 pl-5">
                <li><strong>Resume anomali</strong> mengelompokkan temuan berdasarkan pengaruhnya terhadap perhitungan analisis At Sea. Klik jenis anomali atau kode kapal untuk menyaring daftar temuan.</li>
                <li><strong>Daftar temuan</strong> dapat dicari dan diurutkan. Klik tombol Rincian untuk melihat laporan terkait.</li>
                <li><strong>Data pendukung</strong> merangkum pemeriksaan tambahan di luar laporan At Sea (stok ROB, laporan Arrival/Departure, dan catatan kru).</li>
            </ul>
            <div class="border-t border-gray-200 pt-3">
                <p class="font-semibold text-gray-900 mb-2">Arti Istilah</p>
                <dl id="analysis-glossary" class="grid gap-2.5 sm:grid-cols-2">
                    @foreach([
                        'Pelayaran' => 'Rangkaian laporan At Sea berurutan pada rute yang sama dari pelabuhan asal ke tujuan.',
                        'Hari di laut' => 'Jumlah laporan At Sea dalam satu pelayaran (satu laporan dihitung satu hari).',
                        'Nilai tengah (median)' => 'Nilai di posisi tengah setelah data diurutkan, agar tidak bergeser oleh satu angka ekstrem.',
                        'NM & Knot' => '1 NM (mil laut) = 1,852 km. 1 knot = 1 NM per jam.',
                        'ROB / Sisa stok' => 'Sisa BBM di kapal saat pencatatan, bukan jumlah pemakaian.',
                        'M/E & A/E' => 'M/E adalah mesin utama penggerak kapal; A/E adalah mesin bantu pembangkit listrik.',
                        'MFO & HSD' => 'Dua jenis BBM yang dicatat terpisah sesuai pemakaian masing-masing mesin.',
                        'Versi terbaru' => 'Jika laporan dikirim lebih dari sekali untuk kapal & tanggal sama, versi terbaru yang digunakan.',
                    ] as $term => $meaning)
                        <div class="rounded-md border border-gray-100 bg-gray-50 p-2.5"><dt class="font-semibold text-gray-900">{{ $term }}</dt><dd class="mt-0.5 text-gray-600">{{ $meaning }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </div>
    </div>
</div>

<style>
    #maritime-analysis [data-source-table] [hidden] { display: none !important; }
    #maritime-analysis [data-source-toggle][aria-expanded="true"] { border-color: #0284c7; color: #0369a1; }
    #maritime-analysis [data-source-toggle][aria-expanded="true"] svg { transform: rotate(180deg); }
    #maritime-analysis [id] { scroll-margin-top: 4.5rem; }
</style>
@include('report_analysis.partials.page_styles')
@include('report_analysis.partials.table_script')
<script>
(function () {
    var dot = document.getElementById('api-status-dot');
    var text = document.getElementById('api-status-text');
    if (dot && text) {
        function check() {
            axios.get('{{ route('report.analysis.api-status') }}', { timeout: 15000 }).then(function (res) {
                var d = res.data || {};
                var colors = { ok: 'bg-green-600', slow: 'bg-amber-500', degraded: 'bg-amber-500', offline: 'bg-gray-400' };
                dot.className = 'inline-block h-2 w-2 rounded-full ' + (colors[d.state] || 'bg-gray-400');
                text.textContent = d.message || 'Status koneksi tidak diketahui.';
            }).catch(function () {
                dot.className = 'inline-block h-2 w-2 rounded-full bg-gray-400';
                text.textContent = 'Status koneksi tidak bisa diperiksa. Cek Wi-Fi atau VPN kantor.';
            });
        }
        check();
        var timer = setInterval(function () {
            if (!document.body.contains(dot)) { clearInterval(timer); return; }
            check();
        }, 60000);
    }

    var fromInput = document.getElementById('sync-from');
    var toInput = document.getElementById('sync-to');
    var period = document.getElementById('sync-period');
    if (period) {
        period.addEventListener('change', function () {
            if (period.value === 'custom') return;
            var to = '{{ \App\Services\ReportCoverage::latestExpectedDate()->toDateString() }}';
            var from = new Date(to + 'T12:00:00Z');
            from.setUTCDate(from.getUTCDate() - (Number(period.value) - 1));
            fromInput.value = from.toISOString().slice(0, 10);
            toInput.value = to;
        });
        [fromInput, toInput].forEach(function (input) {
            input.addEventListener('change', function () { period.value = 'custom'; });
        });
        fromInput.form.addEventListener('submit', function () {
            document.getElementById('sync-submit').disabled = true;
        });
    }
    var run = document.getElementById('sync-run');
    if (run && run.dataset.active === '1') {
        var poll = function () {
            if (!document.body.contains(run)) { return; }
            axios.get(run.dataset.url, {timeout: 10000}).then(function (response) {
                var status = response.data;
                var stateLabels = {queued: 'Menunggu giliran', running: 'Sedang mengambil data', done: 'Selesai', partial: 'Selesai, sebagian belum berhasil', failed: 'Berhenti, lihat keterangan'};
                document.getElementById('sync-state').textContent = stateLabels[status.status] || status.status;
                document.getElementById('sync-message').textContent = status.message;
                document.getElementById('sync-progress').value = status.processed;
                if (['done', 'partial', 'failed'].includes(status.status)) {
                    window.location.reload();
                } else {
                    setTimeout(poll, 4000);
                }
            }).catch(function () {
                document.getElementById('sync-message').textContent = 'Progres belum bisa diperiksa. Sistem mencoba lagi.';
                setTimeout(poll, 10000);
            });
        };
        poll();
    }
})();
</script>
@include('report_analysis.partials.soft_nav')
@endsection
