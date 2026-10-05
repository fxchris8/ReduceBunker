@php
    [$readingTitle, $readingUnit] = match ($distribution['label']) {
        'Jarak (NM)' => ['Seberapa jauh perjalanannya?', 'mil laut'],
        'Durasi kalender (jam)' => ['Berapa lama dari berangkat sampai tiba?', 'jam'],
        'Konsumsi perjalanan (L)' => ['Berapa BBM untuk satu perjalanan?', 'liter'],
        'Kecepatan turunan (knot)' => ['Seberapa cepat perjalanannya?', 'mil laut per jam'],
        'Intensitas per perjalanan (L/NM)' => ['Apakah pemakaian BBM antarperjalanan mirip?', 'liter per mil laut'],
    };
    $readingNumber = fn ($value) => number_format((float) $value, 1, ',', '.');
@endphp
<article data-distribution-reading class="rounded border border-gray-200 bg-gray-50 p-4 text-sm">
    <h3 class="font-semibold">{{ $readingTitle }}</h3>
    @if($distribution['n'] === 0)
        <p class="mt-2 text-gray-600">Belum ada perjalanan yang bisa dipakai untuk membaca pola ini.</p>
    @elseif($distribution['n'] === 1)
        <p class="mt-2">Baru ada satu perjalanan: <strong>{{ $readingNumber($distribution['median']) }} {{ $readingUnit }}</strong>. Kita belum bisa melihat apakah perjalanan lain akan mirip atau berbeda.</p>
    @else
        <p class="mt-2">Nilai tengahnya <strong>{{ $readingNumber($distribution['median']) }} {{ $readingUnit }}</strong> dari {{ number_format($distribution['n'], 0, ',', '.') }} perjalanan.</p>
        @if($distribution['min'] === $distribution['max'])
            <p class="mt-2 text-gray-600">Semua angka yang tercatat sama. Ini belum menjamin perjalanan berikutnya juga sama.</p>
        @elseif($distribution['n'] < 5)
            <p class="mt-2 text-gray-600">Angka yang tercatat berkisar {{ $readingNumber($distribution['min']) }}–{{ $readingNumber($distribution['max']) }} {{ $readingUnit }}. Datanya masih sedikit; jangan anggap rentang ini mewakili perjalanan berikutnya.</p>
        @else
            <p class="mt-2 text-gray-600">Rentang tengahnya <strong>{{ $readingNumber($distribution['p10']) }}–{{ $readingNumber($distribution['p90']) }} {{ $readingUnit }}</strong>. Ini gambaran sekitar 80% tengah angka masa lalu; angka di kedua ujung tidak ikut rentang ini.</p>
            @if($distribution['label'] === 'Intensitas per perjalanan (L/NM)')
                <p class="mt-2 text-gray-600">Jadi, memakai satu angka rata-rata saja bisa menutupi perbedaan kebutuhan BBM antarperjalanan. Ini bukan rentang ramalan atau jumlah yang sudah aman untuk dibeli.</p>
            @else
                <p class="mt-2 text-gray-600">Makin lebar rentangnya, makin berbeda perjalanan yang tercatat. Nilai tengah bukan angka yang paling sering muncul atau jaminan untuk perjalanan berikutnya.</p>
            @endif
        @endif
    @endif
</article>
