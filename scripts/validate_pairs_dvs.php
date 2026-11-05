<?php

// Validasi pasangan Departure-Arrival DB terhadap file referensi DVS (read-only).
// DVS hanya mencakup Juli 2026: tiap baris = port call (eta tiba, etb sandar, etd berangkat).
// Sepasang DB dianggap "selaras" bila ada etd DVS kapal sama dalam ±36 jam dari departure
// DAN eta DVS kapal sama dalam ±36 jam dari arrival.
// Jalankan: docker compose exec app php scripts/validate_pairs_dvs.php

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function dvsDate(?string $value): ?DateTimeImmutable
{
    if (! $value) {
        return null;
    }
    $parsed = DateTimeImmutable::createFromFormat('d/m/Y H:i', trim($value), new DateTimeZone('Asia/Jakarta'));

    return $parsed === false ? null : $parsed;
}

$sheet = IOFactory::load(base_path('data-dvs-2tahun.xls'))->getSheet(0);
$calls = [];
foreach ($sheet->getRowIterator(2) as $row) {
    $i = $row->getRowIndex();
    $vessel = strtoupper(trim((string) $sheet->getCell('F'.$i)->getValue()));
    if ($vessel === '') {
        continue;
    }
    $calls[$vessel][] = [
        'eta' => dvsDate($sheet->getCell('A'.$i)->getValue()),
        'etd' => dvsDate($sheet->getCell('C'.$i)->getValue()),
        'voyage' => (string) $sheet->getCell('G'.$i)->getValue(),
    ];
}

$from = new DateTimeImmutable('2026-07-01', new DateTimeZone('Asia/Jakarta'));
$to = new DateTimeImmutable('2026-08-01', new DateTimeZone('Asia/Jakarta'));
$voyages = DB::table('voyages')->whereNotNull('departure_at')->whereNotNull('arrival_at')
    ->where('arrival_at', '>=', $from->format('Y-m-d'))->where('arrival_at', '<', $to->format('Y-m-d'))->get();

$aligned = 0;
$examples = [];
foreach ($voyages as $voyage) {
    $dep = new DateTimeImmutable($voyage->departure_at, new DateTimeZone('Asia/Jakarta'));
    $arr = new DateTimeImmutable($voyage->arrival_at, new DateTimeZone('Asia/Jakarta'));
    $okDep = false;
    $okArr = false;
    foreach ($calls[$voyage->vessel_id] ?? [] as $call) {
        if ($call['etd'] && abs($call['etd']->getTimestamp() - $dep->getTimestamp()) <= 36 * 3600) {
            $okDep = true;
        }
        if ($call['eta'] && abs($call['eta']->getTimestamp() - $arr->getTimestamp()) <= 36 * 3600) {
            $okArr = true;
        }
    }
    if ($okDep && $okArr) {
        $aligned++;
    } elseif (count($examples) < 5) {
        $examples[] = "#{$voyage->id} {$voyage->vessel_id} {$voyage->departure_port}→{$voyage->destination} dep={$voyage->departure_at} arr={$voyage->arrival_at}";
    }
}

$total = count($voyages);
echo "DB paired voyages Jul 2026: {$total}\n";
echo 'Selaras DVS (±36 jam etd+eta): '.$aligned.' ('.($total > 0 ? round($aligned / $total * 100, 1) : 0)."%)\n";
foreach ($examples as $example) {
    echo '  - '.$example."\n";
}
