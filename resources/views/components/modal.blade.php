@props([
    'id',
    'title' => null,
    'titleId' => null,
    'subtitle' => null,
    'icon' => null,
    'maxWidth' => '36rem',
    'closeLabel' => 'Tutup',
    'headerClass' => 'border-b border-gray-700 bg-gray-800 px-5 py-4 text-white',
])

@php
    $headingId = $titleId ?: $id . '-title';
@endphp

<dialog id="{{ $id }}"
        closedby="any"
        aria-labelledby="{{ $headingId }}"
        style="--dialog-max-width: {{ $maxWidth }};"
        {{ $attributes->merge(['class' => 'modern-dialog']) }}>
    <div class="flex max-h-[85vh] w-full flex-col overflow-hidden rounded-lg bg-white text-left shadow-2xl">
        <div class="flex items-center justify-between gap-3 {{ $headerClass }}">
            <div class="min-w-0">
                @if(isset($header))
                    {{ $header }}
                @else
                    <h1 id="{{ $headingId }}" class="text-sm font-semibold flex items-center gap-2 text-white">
                        @if($icon)<i class="fas {{ $icon }} text-brand-400 shrink-0" aria-hidden="true"></i>@endif
                        @if(isset($titleSlot))
                            {{ $titleSlot }}
                        @else
                            <span>{{ $title }}</span>
                        @endif
                    </h1>
                    @if($subtitle)
                        <p class="text-xs text-gray-300 mt-0.5">{{ $subtitle }}</p>
                    @elseif(isset($subtitleSlot))
                        <p class="text-xs text-gray-300 mt-0.5">{{ $subtitleSlot }}</p>
                    @endif
                @endif
            </div>
            <button type="button"
                    command="close"
                    commandfor="{{ $id }}"
                    class="text-gray-400 hover:text-white transition-colors p-1 rounded focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-400 shrink-0"
                    aria-label="{{ $closeLabel }}">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        {{ $slot }}

        @if(isset($footer))
            <div class="border-t border-gray-200 bg-gray-50 px-5 py-3 flex items-center justify-end gap-2">
                {{ $footer }}
            </div>
        @endif
    </div>
</dialog>
