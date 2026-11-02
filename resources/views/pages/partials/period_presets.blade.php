{{-- Pilihan cepat periode, semuanya sampai hari ini. $route = rute tujuan, $keep = parameter lain yang dipertahankan, $start/$end = periode yang tampil. --}}
@php
    $today = today('Asia/Jakarta');
    $presets = [
        '3 bulan' => $today->copy()->subMonthsNoOverflow(3)->addDay(),
        '6 bulan' => $today->copy()->subMonthsNoOverflow(6)->addDay(),
        'Sejak 1 Jan' => $today->copy()->startOfYear(),
        '1 tahun' => $today->copy()->subYear()->addDay(),
        '2 tahun' => $today->copy()->subYears(2)->addDay(),
    ];
@endphp
<nav aria-label="Pilihan cepat periode" class="flex w-full flex-wrap justify-end gap-1 text-xs">
    @foreach($presets as $label => $from)
        @php $active = $start === $from->toDateString() && $end === $today->toDateString(); @endphp
        <a href="{{ route($route, array_filter($keep) + ['start_date' => $from->toDateString(), 'end_date' => $today->toDateString()]) }}" @if($active) aria-current="true" @endif data-period="{{ $label }}"
           class="rounded-full border px-2.5 py-1 font-semibold {{ $active ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-gray-500' }}">{{ $label }}</a>
    @endforeach
</nav>
