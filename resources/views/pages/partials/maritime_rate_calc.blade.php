{{-- Rumus tiga angka BBM dengan angka asalnya (FuelRates). Variabel: $rates, $meType ('mfo'|'hsd'); $fmt dari halaman induk. --}}
@php
    $perNm = $rates['per_nm'];
    $per24 = $rates['per_24h'];
    $perDay = $rates['per_day'];
    $meNm = $perNm['me_'.$meType];
@endphp
<li><strong>BBM M/E per NM</strong> {{ $meNm === null ? 'belum bisa dihitung: belum ada laporan yang BBM dan jaraknya sah.'
    : $fmt($meNm).' L = '.$fmt($perNm['me_'.$meType.'_l'], 0).' L M/E '.strtoupper($meType).' ÷ '.$fmt($perNm['me_'.$meType.'_nm']).' NM dari '.$perNm['me_'.$meType.'_reports'].' laporan sah.' }}
    {{ $meType === 'hsd' ? 'Mesin utama kapal ini lebih banyak memakai HSD daripada MFO, jadi yang dihitung M/E HSD.' : 'Hanya MFO mesin utama, karena bagian inilah yang ikut jarak.' }}
    @if($perNm['me_'.$meType.'_reports'] < $perNm['reports']){{ $perNm['reports'] - $perNm['me_'.$meType.'_reports'] }} laporan sah lain tidak ikut karena hari itu mesin utama terutama memakai {{ $meType === 'hsd' ? 'MFO' : 'HSD' }} atau tidak mencatat BBM.@endif</li>
<li><strong>MFO per 24 jam layar</strong> {{ $per24['mfo'] === null ? 'belum bisa dihitung: belum ada laporan yang BBM dan jamnya sah.'
    : $fmt($per24['mfo'], 0).' L = '.$fmt($per24['mfo_l'], 0).' L MFO ÷ '.$fmt($per24['hours']).' jam × 24 dari '.$per24['reports'].' laporan sah.' }}
    @if($rates['total']['switched'] > 0){{ $rates['total']['switched'] }} laporan saat mesin utama memakai {{ $meType === 'hsd' ? 'MFO' : 'HSD' }} tidak ikut laju ini dan HSD per hari, tetapi tetap dijumlahkan dalam total di laut.@endif</li>
<li><strong>HSD per hari</strong> {{ $perDay['hsd'] === null ? 'belum bisa dihitung: belum ada laporan yang BBM-nya sah.'
    : $fmt($perDay['hsd'], 0).' L = '.$fmt($perDay['hsd_l'], 0).' L HSD ÷ '.$perDay['reports'].' laporan (1 laporan = 1 hari).' }}
    HSD dipakai mesin bantu, boiler, dan genset yang menyala terus, jadi dihitung per hari, bukan per jam layar; HSD mesin utama (misalnya saat manuver) ikut terhitung di sini.</li>
@if($rates['coverage']['valid'] < $rates['coverage']['reports'])
    <li>{{ $rates['coverage']['reports'] - $rates['coverage']['valid'] }} dari {{ $rates['coverage']['reports'] }} laporan tidak dipakai untuk BBM M/E per NM karena BBM atau jaraknya tidak sah; alasannya ada di catatan laporan harian.</li>
@endif
