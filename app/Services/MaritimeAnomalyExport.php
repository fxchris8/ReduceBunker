<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Resume anomali untuk dibaca di Excel: ringkasan per jenis, per kapal, lalu satu baris per laporan. */
class MaritimeAnomalyExport
{
    public function download(array $assessment, array $filters): StreamedResponse
    {
        $book = $this->workbook($assessment, $filters);
        $filename = 'resume-anomali-maritim-'.$filters['start_date'].'-'.$filters['end_date'].'.xlsx';

        return response()->streamDownload(function () use ($book) {
            try {
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store']);
    }

    public function workbook(array $assessment, array $filters): Spreadsheet
    {
        $rules = $assessment['rules'];
        $summary = $assessment['summary'];
        $book = new Spreadsheet;

        $rows = [
            ['Resume anomali laporan di laut (At Sea)'],
            ['Anomali berarti hal yang perlu diperiksa, belum tentu salah isi. Angka di laporan asli tidak diubah.'],
            ['Dibuat', Carbon::now('Asia/Jakarta')->format('Y-m-d H:i').' WIB'],
            ['Periode', $filters['start_date'].' s/d '.$filters['end_date']],
            ['Kapal', $filters['vessel_id'] ?? match ($filters['fleet'] ?? null) {
                null => 'Semua kapal', 'tanpa' => 'Kapal tanpa fleet', default => 'Fleet '.$filters['fleet'],
            }],
            ['Rute', ($filters['route_key'] ?? null) === null ? 'Semua rute' : str_replace('|', ' → ', $filters['route_key'])],
            ['Jenis anomali', ($filters['finding_code'] ?? null) === null ? 'Semua jenis' : $rules[$filters['finding_code']]['label']],
            ['Laporan di laut yang diperiksa', $summary['rows_scanned']],
            ['Laporan yang punya catatan', $summary['rows_with_finding']],
            ['Kapal yang punya catatan', $summary['vessels_affected']],
            ['Laporan yang speed-nya dipakai', $summary['speed_used']],
            ['Laporan yang speed-nya tidak dipakai', $summary['speed_held']],
            [],
            ['Jenis anomali', 'Artinya', 'Jumlah kejadian', 'Jumlah laporan terkait', 'Jumlah kapal', 'Kapal (jumlah laporan)', 'Perlakuan pada hitungan'],
        ];
        $tableHeader = count($rows);
        foreach ($rules as $code => $rule) {
            $vessels = $summary['by_code'][$code]['vessels'] ?? [];
            $rows[] = [$rule['label'], $rule['meaning'], $summary['by_code'][$code]['findings'] ?? 0, array_sum($vessels), count($vessels),
                implode(', ', array_map(fn ($vessel, $count) => $vessel.' ('.$count.')', array_keys($vessels), $vessels)),
                $rule['treatment']];
        }
        $rows[] = [];
        $rows[] = ['Satu kejadian bisa melibatkan beberapa laporan (misalnya satu rangkaian kumulatif), dan satu laporan bisa punya lebih dari satu jenis anomali.'];
        $rows[] = ['Semua laporan tetap dihitung satu hari di laut dan angka aslinya tidak diubah. Speed, jam, atau jarak yang tidak sah tidak dipakai; BBM atau HSD laporan yang salah isi juga tidak dipakai (lihat kolom "BBM dipakai?" di Daftar laporan).'];
        $rows[] = ['Semua batas angka (jam, knot, NM, kelipatan BBM) adalah aturan pemeriksaan sementara, belum ketentuan resmi.'];
        $overview = $book->getActiveSheet()->setTitle('Ringkasan');
        $this->writeRows($overview, $rows);
        $overview->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $overview->getStyle('A'.$tableHeader.':G'.$tableHeader)->getFont()->setBold(true);
        $this->widths($overview, [42, 70, 16, 22, 14, 60, 80]);

        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
        $matrix = [array_merge(['Kode kapal', 'Nama kapal', 'Laporan di laut', 'Laporan bercatatan'], array_column($rules, 'short'))];
        foreach ($summary['by_vessel'] as $vessel => $group) {
            $matrix[] = array_merge([(string) $vessel, $names[$vessel] ?? 'belum ada di daftar kapal', $group['reports'], $group['flagged']],
                array_map(fn ($code) => $group['codes'][$code] ?? null, array_keys($rules)));
        }
        $this->table($book->createSheet()->setTitle('Per kapal'), $matrix, [12, 28, 16, 18]);

        $list = [['Jenis anomali', 'Kapal', 'Tanggal laporan', 'Asal (tertulis)', 'Tujuan (tertulis)', 'Jam layar', 'Jarak (NM)',
            'Speed tertulis (knot)', 'Jarak ÷ jam (knot)', 'Kenaikan jam dari laporan sebelumnya', 'Kenaikan jarak dari laporan sebelumnya (NM)',
            'Sisa jarak ke tujuan (NM)', 'BBM laporan (L)', 'Speed dipakai?', 'Jam dan jarak dijumlahkan?', 'BBM dipakai?', 'Keterangan',
            'Masuk pilihan periode/rute?', 'No. temuan', 'ID laporan (aplikasi)', 'ID laporan (sumber)', 'Tautan laporan']];
        // Temuan sudah diurutkan controller (jenis, kapal, tanggal), sama dengan halaman.
        foreach ($assessment['findings'] as $number => $finding) {
            $steps = array_column($finding['evidence']['deltas'] ?? [], null, 'to_row_id');
            foreach ($finding['related_row_ids'] as $id) {
                $row = $assessment['rows_by_id'][$id] ?? null;
                if ($row === null) {
                    continue;
                }
                $list[] = [$rules[$finding['code']]['label'], $row['vessel_id'], $row['date'],
                    (string) $row['source_departure'], (string) $row['source_destination'], $row['hours'], $row['nm'], $row['speed'],
                    $row['derived_speed'] === null ? null : round($row['derived_speed'], 2),
                    isset($steps[$id]) ? round($steps[$id]['hours'], 2) : null, isset($steps[$id]) ? round($steps[$id]['nm'], 1) : null,
                    $row['distance_to_go'], $row['fuel'], $row['speed_used'] === null ? 'tidak' : 'ya',
                    $row['hours_ok'] && $row['distance_ok'] ? 'ya' : 'tidak',
                    ! $row['fuel_ok'] ? 'tidak' : ($row['hsd_ok'] ? 'ya' : 'MFO ya, HSD tidak'), $finding['message'],
                    $row['in_period'] ? 'ya' : 'tidak, hanya konteks', $number + 1, (string) $row['id'],
                    $row['source_id'] === null ? null : (string) $row['source_id'],
                    route('report.analysis.data', ['type' => 'sea', 'vessel_id' => $row['vessel_id'],
                        'start_date' => $row['date'], 'end_date' => $row['date'],
                        'assessment_start_date' => $filters['start_date'], 'assessment_end_date' => $filters['end_date']])];
            }
        }
        $this->table($book->createSheet()->setTitle('Daftar laporan'), $list,
            [40, 8, 14, 20, 20, 10, 10, 12, 12, 16, 18, 14, 12, 10, 14, 14, 80, 16, 10, 12, 12, 40]);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    private function table(Worksheet $sheet, array $rows, array $widths): void
    {
        $this->writeRows($sheet, $rows);
        $last = Coordinate::stringFromColumnIndex(count($rows[0]));
        $sheet->freezePane('A2');
        $sheet->getStyle('A1:'.$last.'1')->getFont()->setBold(true);
        $sheet->setAutoFilter('A1:'.$last.count($rows));
        $this->widths($sheet, $widths + array_fill(0, count($rows[0]), 16));
    }

    private function widths(Worksheet $sheet, array $widths): void
    {
        foreach ($widths as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }
    }

    /** Teks sumber selalu ditulis sebagai teks, supaya isian yang diawali "=" tidak menjadi rumus. */
    private function writeRows(Worksheet $sheet, array $rows): void
    {
        foreach ($rows as $offset => $values) {
            foreach (array_values($values) as $column => $value) {
                if ($value === null) {
                    continue;
                }
                $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($column + 1).($offset + 1), $value,
                    is_int($value) || is_float($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
        }
    }
}
