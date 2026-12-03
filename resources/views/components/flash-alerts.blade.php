@props([
    'successActionUrl' => null,
    'successActionLabel' => null,
    'error' => null,
    'class' => '',
])

@if(session('success'))
    <div {{ $attributes->merge(['class' => trim('rounded-lg border border-emerald-200 bg-emerald-50 p-3.5 text-sm text-emerald-800 flex flex-wrap items-center justify-between gap-2 ' . $class)]) }} role="status">
        <div class="flex items-center gap-2">
            <i class="fas fa-check-circle text-emerald-600 text-base shrink-0" aria-hidden="true"></i>
            <span class="font-medium">{{ session('success') }}</span>
        </div>
        @if($successActionUrl && $successActionLabel)
            <a href="{{ $successActionUrl }}" class="font-semibold text-emerald-800 underline hover:text-emerald-900 whitespace-nowrap text-xs">
                {{ $successActionLabel }}
            </a>
        @endif
    </div>
@endif

@if(session('error'))
    <div {{ $attributes->merge(['class' => trim('rounded-lg border border-red-200 bg-red-50 p-3.5 text-sm text-red-700 flex items-center gap-2 ' . $class)]) }} role="alert">
        <i class="fas fa-exclamation-circle text-red-600 text-base shrink-0" aria-hidden="true"></i>
        <span class="font-medium">{{ session('error') }}</span>
    </div>
@endif

@if($error)
    <div {{ $attributes->merge(['class' => trim('rounded-lg border border-red-200 bg-red-50 p-3.5 text-sm text-red-700 flex items-center gap-2 ' . $class)]) }} role="alert">
        <i class="fas fa-exclamation-circle text-red-600 text-base shrink-0" aria-hidden="true"></i>
        <span class="font-medium">{{ $error }}</span>
    </div>
@endif

@if($errors->any())
    <div {{ $attributes->merge(['class' => trim('rounded-lg border border-red-200 bg-red-50 p-3.5 text-sm text-red-700 flex items-center gap-2 ' . $class)]) }} role="alert">
        <i class="fas fa-exclamation-circle text-red-600 text-base shrink-0" aria-hidden="true"></i>
        <span>{{ $errors->first() }}</span>
    </div>
@endif
