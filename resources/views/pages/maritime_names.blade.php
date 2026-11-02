@extends('layouts.app')
@section('title', 'Nama Pelabuhan Analisis')
@section('content')
<div id="maritime-analysis" class="mx-auto max-w-5xl space-y-4 text-gray-800">
    <a href="{{ route('report.analysis') }}" class="text-sm font-semibold text-red-700 underline">← Analisis maritim</a>
    <section class="rounded border border-gray-200 bg-white p-5">
        <h1 class="text-xl font-bold">Nama Pelabuhan Analisis</h1>
        <p class="mt-2 text-sm text-gray-600">Di sini admin bisa menyamakan dua ejaan yang memang menunjuk pelabuhan yang sama. Misalnya MAKASAR → MAKASSAR. Perubahan dipakai di Analisis Maritim, Forecast, dan data yang ditarik berikutnya; tulisan asli pada JSON tetap disimpan. Nama yang mirip belum tentu lokasi yang sama. Jangan gabungkan tempat labuh, dermaga, atau rute lewat kota lain tanpa konfirmasi mentor.</p>
        @if(session('success'))<p class="mt-3 rounded border border-green-300 bg-green-50 p-3 text-sm">{{ session('success') }}</p>@endif
        @if($errors->any())<p class="mt-3 rounded border border-red-300 p-3 text-sm text-red-700">{{ $errors->first() }}</p>@endif
        <form method="POST" action="{{ route('report.analysis.names.confirm') }}" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <label class="text-sm font-semibold">Ejaan yang ingin disamakan
                <input id="port-alias" name="alias" required maxlength="255" list="maritime-port-names" class="mt-1 block rounded border border-gray-300 px-3 py-2">
            </label>
            <label class="text-sm font-semibold">Nama pelabuhan yang benar
                <input id="port-canonical" name="canonical" required maxlength="255" list="maritime-port-names" class="mt-1 block rounded border border-gray-300 px-3 py-2">
            </label>
            <datalist id="maritime-port-names">@foreach($catalog as $name)<option value="{{ $name }}">@endforeach</datalist>
            <button class="rounded bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">Simpan dan samakan nama</button>
        </form>
        <p class="mt-2 text-xs text-gray-600">Hanya admin dapat mengonfirmasi. Jika perubahan akan membuat dua laporan menjadi satu identitas yang sama, sistem membatalkannya agar tidak salah hitung. Ejaan lain yang belum dikenali tetap disimpan; tidak otomatis digabung atau dianggap salah.</p>
    </section>
    <section class="rounded border border-gray-200 bg-white p-5">
        <h2 class="font-bold">Saran untuk diperiksa (belum digabung)</h2>
        <div class="mt-3 max-h-96 overflow-auto"><table class="w-full text-left text-sm"><thead class="sticky top-0 border-b bg-gray-50"><tr><th class="p-2">Nama sumber saat ini</th><th class="p-2">Jumlah isian dengan ejaan ini</th><th class="p-2">Nama mirip — klik untuk mengisi formulir</th></tr></thead><tbody>
            @forelse($suggestions as $name => $matches)<tr class="border-b"><td class="p-2">{{ $name }}</td><td class="p-2">{{ number_format($names[$name], 0, ',', '.') }}</td><td class="p-2">@foreach($matches as $match)<button type="button" data-alias="{{ $name }}" data-canonical="{{ $match }}" class="mr-2 text-red-700 underline">{{ $match }}</button>@endforeach</td></tr>
            @empty<tr><td colspan="3" class="p-3">Belum ada ejaan mirip untuk disarankan. Anda tetap bisa mengisi dua nama di formulir, jika sudah memastikan lokasinya sama.</td></tr>@endforelse
        </tbody></table></div>
    </section>
    <details class="rounded border border-gray-200 bg-white p-5"><summary class="cursor-pointer font-bold">Ejaan yang sudah disamakan ({{ count($aliases) }})</summary>
        <ul class="mt-2 text-sm">@forelse($aliases as $alias)<li>{{ $alias->alias }} → {{ $alias->canonical }} ({{ $alias->created_at }})</li>@empty<li>Belum ada alias tambahan.</li>@endforelse</ul>
    </details>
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
@include('pages.partials.maritime_page_styles')
@include('pages.partials.maritime_soft_nav')
@endsection
