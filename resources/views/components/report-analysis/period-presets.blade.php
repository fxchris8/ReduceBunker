@props([
    'route',
    'start',
    'end',
    'keep' => [],
])

@php
    $today = today('Asia/Jakarta');
    $presets = [
        '3 bulan' => ['label' => '3 Bulan', 'from' => $today->copy()->subMonthsNoOverflow(3)->addDay()],
        '6 bulan' => ['label' => '6 Bulan', 'from' => $today->copy()->subMonthsNoOverflow(6)->addDay()],
        'Sejak 1 Jan' => ['label' => 'YTD', 'from' => $today->copy()->startOfYear()],
        '1 tahun' => ['label' => '1 Tahun', 'from' => $today->copy()->subYear()->addDay()],
        '2 tahun' => ['label' => '2 Tahun', 'from' => $today->copy()->subYears(2)->addDay()],
    ];
@endphp

<nav aria-label="Pilihan periode" class="flex flex-wrap items-center gap-1.5 text-xs">
    @foreach($presets as $key => $preset)
        @php
            $from = $preset['from'];
            $active = $start === $from->toDateString() && $end === $today->toDateString();
        @endphp
        <a href="{{ route($route, array_filter($keep) + ['start_date' => $from->toDateString(), 'end_date' => $today->toDateString()]) }}"
           @if($active) aria-current="true" @endif
           data-period="{{ $key }}"
           class="inline-flex h-9 items-center rounded-md border px-3 font-medium transition-colors {{ $active ? 'border-brand-600 bg-brand-600 text-white' : 'border-gray-300 bg-white text-gray-700 hover:border-brand-500 hover:text-brand-700' }}">
            {{ $preset['label'] }}
        </a>
    @endforeach
</nav>
