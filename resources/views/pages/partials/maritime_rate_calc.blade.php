{{-- Rumus laju BBM dengan angka asalnya (FuelRates). Variabel: $rates; $fmt dari halaman induk. --}}
@php
    $perNm = $rates['per_nm'];
    $per24 = $rates['per_24h'];
    $perDay = $rates['per_day'];
    $split = static fn (array $rate, int $decimals) => ' (MFO '.$fmt($rate['mfo'], $decimals).' · HSD '.$fmt($rate['hsd'], $decimals).').';
@endphp
<li><strong>BBM per NM</strong> {{ $perNm['total'] === null ? 'belum bisa dihitung: belum ada laporan yang BBM dan jaraknya sah.'
    : $fmt($perNm['total']).' L = '.$fmt($perNm['fuel'], 0).' L ÷ '.$fmt($perNm['nm']).' NM dari '.$perNm['reports'].' laporan sah'.$split($perNm, 1) }}</li>
<li><strong>BBM per 24 jam layar</strong> {{ $per24['total'] === null ? 'belum bisa dihitung: belum ada laporan yang BBM dan jamnya sah.'
    : $fmt($per24['total'], 0).' L = '.$fmt($per24['fuel'], 0).' L ÷ '.$fmt($per24['hours']).' jam × 24 dari '.$per24['reports'].' laporan sah'.$split($per24, 0) }}</li>
<li><strong>BBM per hari di laut</strong> {{ $perDay['total'] === null ? 'belum bisa dihitung: belum ada laporan yang BBM-nya sah.'
    : $fmt($perDay['total'], 0).' L = '.$fmt($perDay['fuel'], 0).' L ÷ '.$perDay['reports'].' laporan (1 laporan = 1 hari)'.$split($perDay, 0) }}</li>
@if($rates['coverage']['valid'] < $rates['coverage']['reports'])
    <li>{{ $rates['coverage']['reports'] - $rates['coverage']['valid'] }} dari {{ $rates['coverage']['reports'] }} laporan tidak dipakai untuk BBM per NM karena BBM atau jaraknya tidak sah; alasannya ada di catatan laporan harian.</li>
@endif
