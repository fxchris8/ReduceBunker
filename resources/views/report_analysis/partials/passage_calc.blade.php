@php
    $calcRows = collect($passage['rows']);
    $used = static fn (string $flag) => $calcRows->where($flag, true);
    $skipped = static fn (string $flag, string $metric) => $calcRows->reject(fn ($row) => $row[$flag])
        ->map(fn ($row) => $day($row['date']).' ('.implode(' ', $row['metric_reasons'][$metric]).')')->implode(', ');
    $speedRows = $calcRows->filter(fn ($row) => $row['speed_used'] !== null);
    $speedSkipped = $calcRows->filter(fn ($row) => $row['speed_used'] === null)
        ->map(fn ($row) => $day($row['date']).' ('.implode(' ', $row['metric_reasons']['speed']).')')->implode(', ');
@endphp
<ul class="mt-2 space-y-1.5 text-xs leading-relaxed text-gray-600" data-calc="passage">
    <li><strong class="text-gray-800">Ringkasan:</strong> {{ $passage['days'] }} hari di laut ·
        @if($passage['hours'] !== null){{ $fmt($passage['hours']) }} jam layar @else jam layar belum lengkap @endif ·
        @if($passage['distance'] !== null){{ $fmt($passage['distance'], 0) }} NM @else jarak belum lengkap @endif ·
        @if($passage['speed'] !== null)kecepatan rata-rata {{ $fmt($passage['speed'], 2) }} knot ({{ $speedRows->count() }} laporan) @else kecepatan belum tersedia @endif ·
        BBM {{ $fmt($passage['fuel_noon'], 0) }} L.
    </li>
    @if($passage['hours'] === null && $skipped('hours_ok', 'hours') !== '')
        <li><strong class="text-gray-800">Jam layar tidak terpakai:</strong> {{ $skipped('hours_ok', 'hours') }}.</li>
    @endif
    @if($passage['distance'] === null && $skipped('distance_ok', 'distance') !== '')
        <li><strong class="text-gray-800">Jarak tidak terpakai:</strong> {{ $skipped('distance_ok', 'distance') }}.</li>
    @endif
    @if($speedSkipped !== '')
        <li><strong class="text-gray-800">Speed tidak terpakai:</strong> {{ $speedSkipped }}.</li>
    @endif
    @if($passage['arrival_id'])
        <li><strong class="text-gray-800">Laporan tiba (Arrival):</strong> tiba {{ $day($passage['arrival_at']) }}, jarak {{ $fmt($passage['arrival_distance'], 0) }} NM, BBM {{ $fmt($passage['fuel_arrival'], 0) }} L.
            <a class="font-semibold text-sky-700 hover:underline" href="{{ route('report.analysis.voyage', $passage['arrival_id']) }}">Lihat detail laporan tiba &rarr;</a>
        </li>
    @endif
</ul>
