<nav class="inline-flex gap-0.5 rounded-md bg-gray-200 p-0.5" aria-label="Halaman analisis maritim">
    @foreach(['report.analysis' => 'Kapal', 'report.analysis.checks' => 'Pemeriksaan data', 'report.analysis.data' => 'Data sumber'] as $name => $label)
        <a href="{{ route($name) }}" @if(request()->routeIs($name)) aria-current="page" @endif
           class="inline-flex min-h-[40px] items-center whitespace-nowrap rounded px-4 text-sm {{ request()->routeIs($name) ? 'bg-white font-semibold text-gray-900 shadow-sm' : 'font-medium text-gray-700 hover:bg-gray-100' }}">{{ $label }}</a>
    @endforeach
</nav>
