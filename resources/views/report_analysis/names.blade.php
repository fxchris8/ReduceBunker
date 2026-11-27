@extends('layouts.app')
@section('title', 'Nama Pelabuhan Analisis')
@section('content')
<div id="maritime-analysis" class="container mx-auto px-4 py-6 text-gray-800">
    <div class="rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-t-lg border-b border-gray-200 bg-gray-50 px-6 py-4">
            <div>
                <h1 class="text-lg font-semibold text-gray-900">Standardisasi Nama Pelabuhan</h1>
                <p class="mt-0.5 text-xs text-gray-500">Menyamakan variasi ejaan pelabuhan untuk konsistensi rute pada Analisis Maritim</p>
            </div>
            <a href="{{ route('report.analysis') }}" class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3.5 py-2 text-xs font-semibold text-gray-700 shadow-sm hover:bg-gray-50 hover:text-sky-700 transition-colors">
                &larr; Analisis Maritim
            </a>
        </div>

        <div class="p-6 space-y-6">
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <p class="text-xs text-gray-600">Admin dapat menyamakan variasi ejaan yang menunjuk pelabuhan yang sama (contoh: MAKASAR → MAKASSAR). Perubahan berlaku pada Analisis Maritim dan penarikan data berikutnya, sementara data asli tetap tersimpan. Pastikan lokasi benar-benar sama sebelum menggabungkan.</p>
                @if(session('success'))<p class="mt-3 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</p>@endif
                @if($errors->any())<p class="mt-3 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</p>@endif
                <form method="POST" action="{{ route('report.analysis.names.confirm') }}" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <label class="text-xs font-semibold text-gray-700">Ejaan yang ingin disamakan
                        <input id="port-alias" name="alias" required maxlength="255" list="maritime-port-names" class="mt-1 block h-9 rounded-md border border-gray-300 px-3 text-sm focus:border-sky-600 focus:outline-none">
                    </label>
                    <label class="text-xs font-semibold text-gray-700">Nama pelabuhan yang benar
                        <input id="port-canonical" name="canonical" required maxlength="255" list="maritime-port-names" class="mt-1 block h-9 rounded-md border border-gray-300 px-3 text-sm focus:border-sky-600 focus:outline-none">
                    </label>
                    <datalist id="maritime-port-names">@foreach($catalog as $name)<option value="{{ $name }}">@endforeach</datalist>
                    <button class="h-9 rounded-md bg-sky-600 px-4 text-sm font-medium text-white hover:bg-sky-700 transition-colors">Simpan dan samakan nama</button>
                </form>
            </section>

            <section class="rounded-lg border border-gray-200 bg-white overflow-hidden">
                <div class="border-b border-gray-200 bg-gray-50/70 px-5 py-3">
                    <h2 class="text-sm font-semibold text-gray-900">Saran untuk diperiksa (belum digabung)</h2>
                </div>
                <div class="max-h-96 overflow-auto"><table class="w-full text-left text-sm"><thead class="sticky top-0 border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase text-gray-600"><tr><th class="px-4 py-2.5">Nama sumber saat ini</th><th class="px-4 py-2.5">Jumlah isian</th><th class="px-4 py-2.5">Nama mirip — klik untuk mengisi formulir</th></tr></thead><tbody class="divide-y divide-gray-100">
                    @forelse($suggestions as $name => $matches)<tr class="hover:bg-gray-50"><td class="px-4 py-2">{{ $name }}</td><td class="px-4 py-2 tabular-nums">{{ number_format($names[$name], 0, ',', '.') }}</td><td class="px-4 py-2">@foreach($matches as $match)<button type="button" data-alias="{{ $name }}" data-canonical="{{ $match }}" class="mr-2 font-medium text-sky-700 hover:underline">{{ $match }}</button>@endforeach</td></tr>
                    @empty<tr><td colspan="3" class="px-4 py-6 text-center text-gray-500">Belum ada ejaan mirip untuk disarankan.</td></tr>@endforelse
                </tbody></table></div>
            </section>

            <details class="rounded-lg border border-gray-200 bg-white p-4"><summary class="cursor-pointer text-sm font-semibold text-gray-900">Ejaan yang sudah disamakan ({{ count($aliases) }})</summary>
                <ul class="mt-2.5 space-y-1 text-xs text-gray-700">@forelse($aliases as $alias)<li>{{ $alias->alias }} → <strong>{{ $alias->canonical }}</strong> <span class="text-gray-400">({{ $alias->created_at }})</span></li>@empty<li class="text-gray-500">Belum ada alias tambahan.</li>@endforelse</ul>
            </details>
        </div>
    </div>
</div>
<script>
document.querySelectorAll('[data-alias]').forEach(function (button) {
    button.addEventListener('click', function () {
        document.getElementById('port-alias').value = button.dataset.alias;
        document.getElementById('port-canonical').value = button.dataset.canonical;
        document.getElementById('port-alias').focus();
    });
});
</script>
@include('report_analysis.partials.page_styles')
@include('report_analysis.partials.soft_nav')
@endsection
