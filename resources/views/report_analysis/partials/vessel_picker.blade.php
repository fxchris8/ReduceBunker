{{--
    Pemilih kapal: tombol fleet, lalu tombol kapal di fleet itu (alur sama dengan halaman Kapal).
    Variabel: $pickerVessels (list id, name, fleet), $pickerVessel (?string), $pickerFleet (?string),
    $pickerRoute (nama route), $pickerQuery (parameter lain yang dibawa: tanggal, jenis, dsb.).
--}}
@php
    $pickerList = collect($pickerVessels);
    $activeFleet = $pickerFleet ?? ($pickerVessel === null ? null : ($pickerList->firstWhere('id', $pickerVessel)['fleet'] ?? 'tanpa'));
    $presentFleets = $pickerList->map(fn ($vessel) => $vessel['fleet'] ?? 'tanpa')->unique()->all();
    $fleetCodes = array_values(array_filter([...\App\Services\VesselPassages::FLEETS, 'tanpa'],
        fn ($code) => in_array($code, $presentFleets, true) || $code === $activeFleet));
    $chip = 'inline-flex min-h-[32px] items-center rounded-md border px-3 py-1 text-xs font-medium transition-colors';
    $chipState = static fn (bool $on) => $on ? 'border-sky-600 bg-sky-600 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-sky-500 hover:text-sky-700';
@endphp
<nav aria-label="Pilih kapal" class="rounded-lg border border-gray-200 bg-gray-50/70 p-3.5 space-y-2.5 text-sm">
    <div class="flex flex-wrap items-center gap-1.5">
        <span class="mr-1 text-xs font-semibold text-gray-600">Fleet:</span>
        @foreach(array_merge([null], $fleetCodes) as $code)
            <a href="{{ route($pickerRoute, $pickerQuery + array_filter(['fleet' => $code])) }}" @if($activeFleet === $code) aria-current="page" @endif
               class="{{ $chip }} {{ $chipState($activeFleet === $code) }}">{{ $code === null ? 'Semua' : ($code === 'tanpa' ? 'Tanpa fleet' : 'Fleet '.$code) }}</a>
        @endforeach
    </div>
    @if($activeFleet !== null)
        <div class="flex flex-wrap items-center gap-1.5 border-t border-gray-200/80 pt-2.5">
            <span class="mr-1 text-xs font-semibold text-gray-600">Kapal:</span>
            <a href="{{ route($pickerRoute, $pickerQuery + ['fleet' => $activeFleet]) }}" @if($pickerVessel === null) aria-current="page" @endif
               class="{{ $chip }} {{ $chipState($pickerVessel === null) }}">Semua kapal</a>
            @foreach($pickerList->filter(fn ($vessel) => ($vessel['fleet'] ?? 'tanpa') === $activeFleet)->sortBy('name') as $vessel)
                <a href="{{ route($pickerRoute, $pickerQuery + ['fleet' => $activeFleet, 'vessel_id' => $vessel['id']]) }}" @if($pickerVessel === $vessel['id']) aria-current="page" @endif
                   class="{{ $chip }} {{ $chipState($pickerVessel === $vessel['id']) }}">{{ $vessel['name'] === $vessel['id'] ? $vessel['id'] : $vessel['name'].' ('.$vessel['id'].')' }}</a>
            @endforeach
        </div>
    @endif
</nav>
