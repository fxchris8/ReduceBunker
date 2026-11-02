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
    // Gaya sama dengan tombol fleet di halaman Kapal.
    $chip = 'inline-flex min-h-[36px] items-center rounded-full border px-3.5 font-semibold';
    $chipState = static fn (bool $on) => $on ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-gray-500';
@endphp
<nav aria-label="Pilih kapal" class="space-y-2 text-sm">
    <div class="flex flex-wrap items-center gap-2">
        <span class="font-semibold text-gray-700">Fleet:</span>
        @foreach(array_merge([null], $fleetCodes) as $code)
            <a href="{{ route($pickerRoute, $pickerQuery + array_filter(['fleet' => $code])) }}" @if($activeFleet === $code) aria-current="page" @endif
               class="{{ $chip }} {{ $chipState($activeFleet === $code) }}">{{ $code === null ? 'Semua' : ($code === 'tanpa' ? 'Tanpa fleet' : 'Fleet '.$code) }}</a>
        @endforeach
    </div>
    @if($activeFleet !== null)
        <div class="flex flex-wrap items-center gap-2">
            <span class="font-semibold text-gray-700">Kapal:</span>
            <a href="{{ route($pickerRoute, $pickerQuery + ['fleet' => $activeFleet]) }}" @if($pickerVessel === null) aria-current="page" @endif
               class="{{ $chip }} {{ $chipState($pickerVessel === null) }}">Semua kapal</a>
            @foreach($pickerList->filter(fn ($vessel) => ($vessel['fleet'] ?? 'tanpa') === $activeFleet)->sortBy('name') as $vessel)
                <a href="{{ route($pickerRoute, $pickerQuery + ['fleet' => $activeFleet, 'vessel_id' => $vessel['id']]) }}" @if($pickerVessel === $vessel['id']) aria-current="page" @endif
                   class="{{ $chip }} {{ $chipState($pickerVessel === $vessel['id']) }}">{{ $vessel['name'] === $vessel['id'] ? $vessel['id'] : $vessel['name'].' ('.$vessel['id'].')' }}</a>
            @endforeach
        </div>
    @endif
</nav>
