@php
    $navItems = [
        'report.analysis' => ['label' => 'Kapal', 'icon' => 'fa-ship'],
        'report.analysis.checks' => ['label' => 'Pemeriksaan data', 'icon' => 'fa-clipboard-check'],
        'report.analysis.data' => ['label' => 'Data sumber', 'icon' => 'fa-database'],
    ];
@endphp

<div class="border-b border-gray-200">
    <nav class="-mb-px flex flex-wrap gap-6" aria-label="Halaman analisis maritim">
        @foreach($navItems as $name => $item)
            @php $isActive = request()->routeIs($name); @endphp
            <a href="{{ route($name) }}"
               @if($isActive) aria-current="page" @endif
               class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-1 py-3 text-sm font-semibold transition-colors {{ $isActive ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:border-gray-300 hover:text-slate-800' }}">
                <i class="fas {{ $item['icon'] }} text-xs opacity-80" aria-hidden="true"></i>
                <span>{{ $item['label'] }}</span>
            </a>
        @endforeach
    </nav>
</div>
