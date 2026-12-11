{{-- Nomor halaman tabel analisis maritim: $paginator->links('components.report-analysis.pager') --}}
@php
    use App\Support\MaritimeViewHelper as MVH;
@endphp

<nav class="flex flex-wrap items-center justify-between gap-3 text-sm" aria-label="Halaman tabel">
    <p class="tabular-nums text-xs text-gray-600">
        @if($paginator->total() > 0)
            {{ MVH::int($paginator->firstItem()) }}–{{ MVH::int($paginator->lastItem()) }} dari {{ MVH::int($paginator->total()) }} baris
        @else
            0 baris
        @endif
    </p>

    @if($paginator->hasPages())
        @php
            $pagerLink = 'inline-flex h-8 min-w-[32px] items-center justify-center rounded-md border border-gray-300 bg-white px-2.5 text-xs font-semibold tabular-nums text-gray-700 hover:border-brand-500 hover:text-brand-700 transition-colors';
            $pagerOff = 'inline-flex h-8 items-center justify-center rounded-md border border-gray-200 bg-gray-50 px-2.5 text-xs text-gray-400';
        @endphp
        <ul class="flex flex-wrap items-center gap-1">
            <li>
                @if($paginator->onFirstPage())
                    <span class="{{ $pagerOff }}" aria-disabled="true">Sebelumnya</span>
                @else
                    <a class="{{ $pagerLink }}" href="{{ $paginator->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                @endif
            </li>

            @foreach($elements as $element)
                @if(is_string($element))
                    <li><span class="inline-flex h-8 items-center px-1.5 text-xs text-gray-500" aria-hidden="true">…</span></li>
                @else
                    @foreach($element as $page => $url)
                        <li>
                            @if($page === $paginator->currentPage())
                                <span aria-current="page" class="inline-flex h-8 min-w-[32px] items-center justify-center rounded-md border border-brand-600 bg-brand-600 px-2.5 text-xs font-semibold tabular-nums text-white shadow-sm">{{ $page }}</span>
                            @else
                                <a class="{{ $pagerLink }}" href="{{ $url }}" aria-label="Halaman {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            <li>
                @if($paginator->hasMorePages())
                    <a class="{{ $pagerLink }}" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya</a>
                @else
                    <span class="{{ $pagerOff }}" aria-disabled="true">Berikutnya</span>
                @endif
            </li>
        </ul>
    @endif
</nav>
