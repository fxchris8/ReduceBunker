<?php

// Read-only source locator: php scripts/trace_maritime_source.php workbook.xlsx Sheet vessel date
require dirname(__DIR__).'/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

if (($argv[1] ?? null) === '--low-mfo') {
    ini_set('memory_limit', '1G');
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $issues = array_values(array_filter(app(\App\Services\MaritimeReportService::class)->analyze()['anomalies'],
        fn ($issue) => $issue['type'] === 'MFO hampir nol'));
    $voyages = \Illuminate\Support\Facades\DB::table('voyages')
        ->whereIn('id', array_column($issues, 'id'))->get()->keyBy('id');
    $path = dirname(__DIR__).'/summary_report_ALL_FIELDS_Arrival.xlsx';
    $reader = IOFactory::createReaderForFile($path);
    $reader->setReadDataOnly(true);
    $rows = $reader->load($path)->getActiveSheet()->toArray(null, true, true, false);
    $headers = array_shift($rows);
    $vesselColumn = array_search('vesselid', $headers, true);
    $dateColumn = array_search('ARRIVAL DATE', $headers, true);
    $sourceRows = [];
    foreach ($rows as $index => $values) {
        $rawDate = $values[$dateColumn] ?? null;
        if (!$rawDate) {
            continue;
        }
        $arrival = is_numeric($rawDate)
            ? \Carbon\Carbon::instance(ExcelDate::excelToDateTimeObject((float) $rawDate))->timezone('Asia/Jakarta')
            : \Carbon\Carbon::createFromFormat('d-m-Y H:i', trim((string) $rawDate), 'Asia/Jakarta');
        $key = trim((string) ($values[$vesselColumn] ?? '')).'|'.$arrival->toDateTimeString();
        $sourceRows[$key][] = $index + 2;
    }
    echo "| Excel row (Report) | DB ID | Kapal | Arrival | Rute | MFO voyage (L) | HSD voyage (L) |\n";
    echo "|---:|---:|---|---|---|---:|---:|\n";
    foreach ($issues as $issue) {
        $voyage = $voyages[$issue['id']];
        $key = $issue['vessel'].'|'.$issue['arrival'];
        $source = implode(',', $sourceRows[$key] ?? []);
        echo sprintf("| %s | %d | %s | %s | %s | %.0f | %.0f |\n", $source ?: 'tidak ditemukan',
            $issue['id'], $issue['vessel'], $issue['arrival'], $issue['route'],
            $voyage->total_mfo, $voyage->total_hsd);
    }
    exit(0);
}

if (count($argv) !== 5) {
    fwrite(STDERR, "Usage: php scripts/trace_maritime_source.php workbook.xlsx sheet vessel date\n");
    exit(1);
}

[, $filename, $sheetName, $vessel, $date] = $argv;
$path = realpath(dirname(__DIR__).'/'.$filename);
if (!$path || !is_file($path)) {
    fwrite(STDERR, "Workbook not found\n");
    exit(1);
}

ini_set('memory_limit', '1G');
$reader = IOFactory::createReaderForFile($path);
$reader->setReadDataOnly(true);
$workbook = $reader->load($path);
$sheet = $workbook->getSheetByName($sheetName);
if (!$sheet) {
    fwrite(STDERR, "Sheet not found\n");
    exit(1);
}

$rows = $sheet->toArray(null, true, true, false);
$headers = array_map('strval', array_shift($rows));
$vesselColumn = array_search($sheetName === 'Sea' ? 'vessel_id' : 'vesselid', $headers, true);
$dateColumn = array_search($sheetName === 'Sea' ? 'report_date' : 'ARRIVAL DATE', $headers, true);
foreach ($rows as $index => $values) {
    $rawDate = $values[$dateColumn] ?? '';
    $reportDate = is_numeric($rawDate)
        ? \Carbon\Carbon::instance(ExcelDate::excelToDateTimeObject((float) $rawDate))
            ->timezone('Asia/Jakarta')->format($sheetName === 'Sea' ? 'Y-m-d' : 'd-m-Y H:i')
        : trim((string) $rawDate);
    if (trim((string) ($values[$vesselColumn] ?? '')) !== $vessel || $reportDate !== $date) {
        continue;
    }
    $fields = array_combine($headers, array_pad($values, count($headers), null));
    $selected = $sheetName === 'Sea'
        ? ['report_date', 'vessel_id', 'me_mfo', 'me_hsd', 'ae_mfo', 'ae_hsd', 'steam_time', 'steam_dist']
        : ['vesselid', 'ARRIVAL DATE', 'DEPARTURE PORT', 'DESTINATION',
            'M/E MFO CONSUMPTION AT SEA', 'M/E HSD CONSUMPTION AT SEA', 'ROB HSD', 'TOTAL STEAM. DIST.'];
    echo json_encode(['file' => basename($path), 'sha256' => hash_file('sha256', $path),
        'sheet' => $sheetName, 'excel_row' => $index + 2,
        'interpreted_date' => $reportDate,
        'values' => array_intersect_key($fields, array_flip($selected))], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n";
}
