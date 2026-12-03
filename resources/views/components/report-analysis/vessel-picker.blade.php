@props([
    'vessels',
    'vessel' => null,
    'fleet' => null,
    'route',
    'query' => [],
])

@php
    $pickerList = collect($vessels);
    $activeFleet = $fleet ?? ($vessel === null ? null : ($pickerList->firstWhere('id', $vessel)['fleet'] ?? 'tanpa'));
    $presentFleets = $pickerList->map(static fn (array $item): string => $item['fleet'] ?? 'tanpa')->unique()->all();
    $fleetCodes = array_values(array_filter(
        [...\App\Services\VesselPassages::FLEETS, 'tanpa'],
        static fn (string $code): bool => in_array($code, $presentFleets, true) || $code === $activeFleet
    ));
    $chip = 'inline-flex min-h-[32px] items-center rounded-md border px-3 py-1 text-xs font-medium transition-colors';
    $chipState = static fn (bool $on): string => $on
        ? 'border-brand-600 bg-brand-600 text-white'
        : 'border-gray-300 bg-white text-gray-700 hover:border-brand-500 hover:text-brand-700';
@endphp

<nav aria-label="Pilih kapal" class="rounded-lg border border-gray-200 bg-gray-50/70 p-3.5 space-y-2.5 text-sm">
    <div class="flex flex-wrap items-center gap-1.5">
        <span class="mr-1 text-xs font-semibold text-gray-600">Fleet:</span>
        @foreach(array_merge([null], $fleetCodes) as $code)
            <a href="{{ route($route, $query + array_filter(['fleet' => $code])) }}" @if($activeFleet === $code) aria-current="page" @endif class="{{ $chip }} {{ $chipState($activeFleet === $code) }}">{{ $code === null ? 'Semua' : ($code === 'tanpa' ? 'Tanpa fleet' : 'Fleet ' . $code) }}</a>
        @endforeach
    </div>

    @if($activeFleet !== null)
        <div class="flex flex-wrap items-center gap-1.5 border-t border-gray-200/80 pt-2.5">
            <span class="mr-1 text-xs font-semibold text-gray-600">Kapal:</span>
            <a href="{{ route($route, $query + ['fleet' => $activeFleet]) }}" @if($vessel === null) aria-current="page" @endif class="{{ $chip }} {{ $chipState($vessel === null) }}">Semua kapal</a>
            @foreach($pickerList->filter(static fn (array $item): bool => ($item['fleet'] ?? 'tanpa') === $activeFleet)->sortBy('name') as $item)
                <a href="{{ route($route, $query + ['fleet' => $activeFleet, 'vessel_id' => $item['id']]) }}" @if($vessel === $item['id']) aria-current="page" @endif class="{{ $chip }} {{ $chipState($vessel === $item['id']) }}">{{ $item['name'] === $item['id'] ? $item['id'] : $item['name'] . ' (' . $item['id'] . ')' }}</a>
            @endforeach
        </div>
    @endif
</nav>
