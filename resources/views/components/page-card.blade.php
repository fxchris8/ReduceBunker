@props([
    'title',
    'subtitle' => null,
    'id' => null,
    'bodyClass' => 'p-6',
])

<div @if($id) id="{{ $id }}" @endif {{ $attributes->class(['container mx-auto px-4 py-6 text-gray-800']) }}>
    <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50 px-6 py-4">
            <div class="min-w-0">
                <h1 class="text-lg font-semibold text-gray-900">{{ $title }}</h1>
                @if($subtitle)
                    <p class="mt-0.5 text-xs text-gray-500">{{ $subtitle }}</p>
                @elseif(isset($subtitleSlot))
                    <div class="mt-0.5 text-xs text-gray-500">{{ $subtitleSlot }}</div>
                @endif
            </div>
            @if(isset($actions))
                <div class="flex flex-wrap items-center gap-2">
                    {{ $actions }}
                </div>
            @endif
        </div>

        <div class="{{ $bodyClass }}">
            {{ $slot }}
        </div>
    </div>
</div>
