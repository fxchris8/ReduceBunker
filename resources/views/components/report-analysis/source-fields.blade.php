@props([
    'label',
    'raw' => null,
    'narrow' => false,
])

@php
    $decoded = ($raw === null || $raw === '') ? null : json_decode($raw, true);
    $json = static fn ($value): string => (string) json_encode(
        $value,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
@endphp

<div class="min-w-0 space-y-2" data-source-panel>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-xs font-semibold uppercase tracking-wide text-gray-600">
            {{ $label }}
            @if(is_array($decoded))
                <span class="font-normal normal-case tracking-normal text-gray-500">· {{ count($decoded) }} kolom</span>
            @endif
        </p>
        @if(is_array($decoded) && count($decoded) > 8)
            <input type="search"
                   data-source-search
                   aria-label="Cari kolom atau isi {{ $label }}"
                   placeholder="Cari kolom atau isi"
                   class="h-8 w-56 rounded border border-gray-300 bg-white px-2.5 text-xs text-gray-900 placeholder:text-gray-500">
        @endif
    </div>

    @if($raw === null || $raw === '')
        <p class="text-xs text-gray-600">Tidak ada payload sumber.</p>
    @elseif(!is_array($decoded))
        <pre class="max-h-60 overflow-auto whitespace-pre-wrap break-all rounded border border-gray-200 bg-white p-2 text-xs">{{ $raw }}</pre>
    @elseif($decoded === [])
        <p class="text-xs text-gray-600">Payload sumber kosong.</p>
    @else
        <dl class="grid gap-x-8 text-xs {{ $narrow ? 'md:grid-cols-2 xl:grid-cols-1 2xl:grid-cols-2' : 'md:grid-cols-2 2xl:grid-cols-3' }}">
            @foreach($decoded as $key => $value)
                @if(is_array($value))
                    <div class="col-span-full border-b border-gray-100 py-1.5" data-source-field="{{ $key }}">
                        <dt class="font-mono text-gray-500">{{ $key }}</dt>
                        <dd>
                            <pre class="mt-1 max-h-60 overflow-auto whitespace-pre-wrap break-all rounded border border-gray-200 bg-white p-2">{{ $json($value) }}</pre>
                        </dd>
                    </div>
                @else
                    <div class="grid min-w-0 grid-cols-[minmax(0,10rem)_minmax(0,1fr)] gap-2 border-b border-gray-100 py-1" data-source-field="{{ $key }}">
                        <dt class="truncate font-mono text-gray-500" title="{{ $key }}">{{ $key }}</dt>
                        <dd class="break-words tabular-nums text-gray-900">
                            @if(is_string($value) && trim($value) === '')
                                <span class="text-gray-400">(kosong)</span>
                            @elseif($value === null)
                                <span class="text-gray-400">null</span>
                            @else
                                {{ is_string($value) ? $value : $json($value) }}
                            @endif
                        </dd>
                    </div>
                @endif
            @endforeach
        </dl>
        <p data-source-empty hidden class="text-xs text-gray-600">Tidak ada kolom yang cocok.</p>
    @endif
</div>
