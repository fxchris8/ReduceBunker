@props([
    'passage',
])

@php
    use App\Support\MaritimeViewHelper as MVH;

    $calcRows = collect($passage['rows']);
    $skipped = static fn (string $flag, string $metric): string => $calcRows
        ->reject(static fn (array $row): bool => $row[$flag])
        ->map(static fn (array $row): string => MVH::day($row['date']) . ' (' . implode(' ', $row['metric_reasons'][$metric]) . ')')
        ->implode(', ');
    $speedRows = $calcRows->filter(static fn (array $row): bool => $row['speed_used'] !== null);
    $speedSkipped = $calcRows
        ->filter(static fn (array $row): bool => $row['speed_used'] === null)
        ->map(static fn (array $row): string => MVH::day($row['date']) . ' (' . implode(' ', $row['metric_reasons']['speed']) . ')')
        ->implode(', ');
@endphp

<ul class="mt-2 space-y-1.5 text-xs leading-relaxed text-gray-600" data-calc="passage">
    <li>
        <strong class="text-gray-800">Ringkasan:</strong> {{ $passage['days'] }} hari di laut ·
        @if($passage['hours'] !== null){{ MVH::fmt($passage['hours']) }} jam layar @else jam layar belum lengkap @endif ·
        @if($passage['distance'] !== null){{ MVH::fmt($passage['distance'], 0) }} NM @else jarak belum lengkap @endif ·
        @if($passage['speed'] !== null)kecepatan rata-rata {{ MVH::fmt($passage['speed'], 2) }} knot ({{ $speedRows->count() }} laporan) @else kecepatan belum tersedia @endif ·
        BBM {{ MVH::fmt($passage['fuel_noon'], 0) }} L.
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
        <li>
            <strong class="text-gray-800">Laporan tiba (Arrival):</strong> tiba {{ MVH::day($passage['arrival_at']) }}, jarak {{ MVH::fmt($passage['arrival_distance'], 0) }} NM, BBM {{ MVH::fmt($passage['fuel_arrival'], 0) }} L.
            <a class="font-semibold text-brand-700 hover:underline" href="{{ route('report.analysis.voyage', $passage['arrival_id']) }}">Lihat detail laporan tiba &rarr;</a>
        </li>
    @endif
</ul>
