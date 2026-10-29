{{-- Rumus tiga angka BBM dengan angka asalnya (FuelRates). Variabel: $rates, $meType ('mfo'|'hsd'); $fmt, $meSplit, dan $engineParts dari halaman induk. --}}
@php
    $perNm = $rates['per_nm'];
    $per24 = $rates['per_24h'];
    $perDay = $rates['per_day'];
    // Rincian per mesin; bila hanya satu mesin, ditulis "seluruhnya dari M/E" (bukan "yaitu semua M/E L per 24 jam").
    $partsText = static fn (array $parts, string $unit) => ($text = $engineParts($parts)) === '' ? ''
        : (str_starts_with($text, 'semua ') ? ', seluruhnya dari '.substr($text, 6) : ', yaitu '.$text.' L '.$unit);
@endphp
<li><strong>BBM M/E per NM</strong> {{ $perNm['me'] === null ? 'belum bisa dihitung karena belum ada laporan yang BBM dan jaraknya sah.'
    : $fmt($perNm['me']).' L = ('.$fmt($perNm['me_mfo_l'], 0).' L MFO + '.$fmt($perNm['me_hsd_l'], 0).' L HSD mesin utama) ÷ '.$fmt($perNm['me_miles']).' NM dari '.$perNm['me_reports'].' laporan sah, yaitu '.$meSplit($perNm).' L per NM.' }}
    Hanya mesin utama yang dihitung, karena BBM-nya yang mengikuti jarak. MFO dan HSD-nya dijumlah, dan rinciannya dibulatkan sendiri-sendiri.
    @if($perNm['me_reports'] < $perNm['reports']){{ $perNm['reports'] - $perNm['me_reports'] }} laporan sah lain tidak ikut karena tidak berisi BBM mesin utama.@endif</li>
<li><strong>MFO per 24 jam layar</strong> {{ $per24['mfo'] === null ? 'belum bisa dihitung karena belum ada laporan yang BBM dan jamnya sah.'
    : $fmt($per24['mfo'], 0).' L = '.$fmt($per24['mfo_l'], 0).' L MFO ÷ '.$fmt($per24['hours']).' jam × 24 dari '.$per24['reports'].' laporan sah'.$partsText($per24['parts'], 'per 24 jam').'.' }}
    M/E = mesin utama, A/E = mesin bantu.
    @if($rates['total']['switched'] > 0){{ $rates['total']['switched'] }} laporan saat mesin utama memakai {{ $meType === 'hsd' ? 'MFO' : 'HSD' }} tidak masuk angka ini, tetapi tetap masuk total di laut.@endif</li>
<li><strong>HSD per hari</strong> {{ $perDay['hsd'] === null ? 'belum bisa dihitung karena belum ada laporan yang BBM-nya sah.'
    : $fmt($perDay['hsd'], 0).' L = '.$fmt($perDay['hsd_l'], 0).' L HSD mesin bantu ÷ '.$perDay['reports'].' laporan (satu laporan dihitung satu hari)'.$partsText($perDay['parts'], 'per hari').'.' }}
    A/E, boiler, dan genset menyala terus, jadi dihitung per hari, bukan per jam layar. HSD mesin utama (misalnya saat manuver) tidak masuk di sini karena sudah dihitung di BBM M/E per NM.</li>
@if($rates['coverage']['valid'] < $rates['coverage']['reports'])
    <li>{{ $rates['coverage']['reports'] - $rates['coverage']['valid'] }} dari {{ $rates['coverage']['reports'] }} laporan tidak dipakai untuk BBM M/E per NM karena BBM atau jaraknya tidak sah. Alasannya ada di catatan laporan harian.</li>
@endif
