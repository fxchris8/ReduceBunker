@php $matchedNumber = fn ($value) => number_format((float) $value, 1, ',', '.'); @endphp
<div data-matched-reading class="mt-3 text-sm">
    <h3 class="font-semibold">Kalau kapal dan rutenya sama, apa yang berubah?</h3>
    @if($matched['change_pct'] === null)
        <p class="mt-2 text-gray-600">Belum cukup perjalanan untuk membandingkan kapal yang sama pada rute yang sama di kedua periode. Kita perlu sedikitnya 3 perjalanan per kapal-rute pada masing-masing periode; angka ini untuk melihat pola awal, bukan memastikan penyebab.</p>
    @else
        <p class="mt-2">Untuk setiap 100 mil laut, pemakaian tercatat setara <strong>{{ $matchedNumber($matched['current_lnm'] * 100) }} liter</strong>, dibanding <strong>{{ $matchedNumber($matched['reference_lnm'] * 100) }} liter</strong> jika memakai tingkat pemakaian periode sebelumnya.</p>
        <p class="mt-2 text-gray-600">@if($matched['change_pct'] == 0)BBM per jarak tidak berubah.@else{{ $matchedNumber(abs($matched['change_pct'])) }}% {{ $matched['change_pct'] > 0 ? 'lebih banyak' : 'lebih sedikit' }} BBM per jarak yang sama.@endif Perbandingan ini memakai {{ $matched['group_count'] }} kombinasi kapal-rute dan mencakup {{ $matchedNumber($matched['coverage_nm_pct']) }}% jarak pilihan Anda; bagian di luar cakupan itu belum punya pembanding yang cukup.</p>
        <p class="mt-2 text-gray-600">Kapal dan rute sudah dicocokkan, tetapi muatan, cuaca, dan kegiatan mesin belum. Jadi perubahan ini belum membuktikan kapal makin hemat atau boros.</p>
    @endif
</div>
