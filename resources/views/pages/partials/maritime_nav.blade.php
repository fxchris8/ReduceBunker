<nav class="flex flex-wrap gap-2" aria-label="Halaman analisis maritim">
    @foreach(['report.analysis' => 'Kapal', 'report.analysis.checks' => 'Pemeriksaan data', 'report.analysis.data' => 'Data sumber'] as $name => $label)
        <a href="{{ route($name) }}" @if(request()->routeIs($name)) aria-current="page" @endif
           class="rounded border px-4 py-2 text-sm font-semibold {{ request()->routeIs($name) ? 'border-red-700 bg-red-700 text-white' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }}">{{ $label }}</a>
    @endforeach
</nav>
