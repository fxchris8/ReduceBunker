@props([
    'rates',
    'meType',
    'hsdSources' => null,
])

@php
    use App\Services\FuelRates;
    use App\Support\MaritimeViewHelper as MVH;

    $perNm = $rates['per_nm'];
    $per24 = $rates['per_24h'];
    $perDay = $rates['per_day'];
    $partsText = static function (array $parts, string $unit): string {
        $text = MVH::engineParts($parts);
        if ($text === '') {
            return '';
        }

        return str_starts_with($text, 'semua ')
            ? ', seluruhnya dari ' . substr($text, 6)
            : ', yaitu ' . $text . ' L ' . $unit;
    };
@endphp

<li>
    <strong>BBM M/E per NM</strong>
    @if($perNm['me'] === null)
        belum bisa dihitung karena belum ada laporan yang BBM dan jaraknya sah.
    @else
        {{ MVH::fmt($perNm['me']) }} L = ({{ MVH::fmt($perNm['me_mfo_l'], 0) }} L MFO + {{ MVH::fmt($perNm['me_hsd_l'], 0) }} L HSD mesin utama) ÷ {{ MVH::fmt($perNm['me_miles']) }} NM dari {{ $perNm['me_reports'] }} laporan sah, yaitu {{ MVH::meSplit($perNm) }} L per NM.
    @endif
    Hanya mesin utama yang dihitung, karena BBM-nya yang mengikuti jarak. MFO dan HSD-nya dijumlah, dan rinciannya dibulatkan sendiri-sendiri.
    @if($perNm['me_reports'] < $perNm['reports'])
        {{ $perNm['reports'] - $perNm['me_reports'] }} laporan sah lain tidak ikut karena tidak berisi BBM mesin utama.
    @endif
</li>
<li>
    <strong>MFO per 24 jam layar</strong>
    @if($per24['mfo'] === null)
        belum bisa dihitung karena belum ada laporan yang BBM dan jamnya sah.
    @else
        {{ MVH::fmt($per24['mfo'], 0) }} L = {{ MVH::fmt($per24['mfo_l'], 0) }} L MFO ÷ {{ MVH::fmt($per24['hours']) }} jam × 24 dari {{ $per24['reports'] }} laporan sah{{ $partsText($per24['parts'], 'per 24 jam') }}.
    @endif
    M/E = mesin utama, A/E = mesin bantu.
    @if($rates['total']['switched'] > 0)
        {{ $rates['total']['switched'] }} laporan saat mesin utama memakai {{ $meType === 'hsd' ? 'MFO' : 'HSD' }} tidak masuk angka ini, tetapi tetap masuk total di laut.
    @endif
</li>
<li>
    <strong>HSD per hari</strong>
    @if($perDay['hsd'] === null)
        belum bisa dihitung karena belum ada laporan yang BBM-nya sah.
    @elseif($hsdSources === [])
        belum dihitung, karena tidak ada sumber HSD yang dipilih.
    @elseif($hsdSources !== null)
        {{ MVH::fmt(FuelRates::hsdDay($perDay, $hsdSources), 0) }} L = {{ MVH::fmt(array_sum(array_intersect_key($perDay['parts_l'], array_flip($hsdSources))), 0) }} L HSD {{ implode(' dan ', array_map(static fn (string $source): string => FuelRates::HSD_SOURCES[$source], $hsdSources)) }} ÷ {{ $perDay['reports'] }} laporan (satu laporan dihitung satu hari). Sumber lain tidak dihitung, sesuai pilihan di grafik HSD per hari.
    @else
        {{ MVH::fmt($perDay['hsd'], 0) }} L = {{ MVH::fmt($perDay['hsd_l'], 0) }} L HSD mesin bantu ÷ {{ $perDay['reports'] }} laporan (satu laporan dihitung satu hari){{ $partsText($perDay['parts'], 'per hari') }}.
    @endif
    A/E, boiler, dan genset menyala terus, jadi dihitung per hari. HSD mesin utama, misalnya saat manuver, tidak ikut karena sudah masuk BBM M/E per NM.
</li>
@if($rates['coverage']['valid'] < $rates['coverage']['reports'])
    <li>{{ $rates['coverage']['reports'] - $rates['coverage']['valid'] }} dari {{ $rates['coverage']['reports'] }} laporan tidak dipakai untuk BBM M/E per NM karena BBM atau jaraknya tidak sah. Alasannya ada di catatan laporan harian.</li>
@endif
