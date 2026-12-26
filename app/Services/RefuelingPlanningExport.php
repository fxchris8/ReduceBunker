<?php

namespace App\Services;

use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class RefuelingPlanningExport
{
    /**
     * Menghasilkan file Excel 2 sheet (Ringkasan Planning & Detail Per Leg) di direktori sementara.
     *
     * @param  list<array<string, mixed>>  $reports
     */
    public function generate(array $reports, string $startDate, string $endDate): string
    {
        $spreadsheet = new Spreadsheet;

        $summarySheet = $spreadsheet->getActiveSheet();
        $summarySheet->setTitle('Ringkasan Planning');
        $this->populateSummarySheet($summarySheet, $reports);

        $legSheet = $spreadsheet->createSheet();
        $legSheet->setTitle('Detail Per Leg');
        $this->populateLegDetailSheet($legSheet, $reports);

        $spreadsheet->setActiveSheetIndex(0);

        $cleanStart = str_replace(['/', ':', ' '], '_', $startDate);
        $cleanEnd = str_replace(['/', ':', ' '], '_', $endDate);
        $tempFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'planning_from_'.$cleanStart.'_until_'.$cleanEnd.'_'.Str::uuid().'.xlsx';

        $writer = new Xlsx($spreadsheet);
        $writer->save($tempFile);

        return $tempFile;
    }

    /**
     * @param  list<array<string, mixed>>  $reports
     */
    private function populateSummarySheet(Worksheet $sheet, array $reports): void
    {
        $header = [
            'Vessel ID',
            'Nama Kapal',
            'Voyage',
            'ETB',
            'Current Route',
            'Next Voyage',
            'Posisi Terakhir',
            'Distance to Go (NM)',
            'Jarak Sisa Current (NM)',
            'Jarak Next Voyage (NM)',
            'Est. Hari Next',
            'Speed (kn)',
            'BBM ME',
            'BBM AE',
            'Rate ME (L/NM)',
            'Rate AE HSD (L/hari)',
            'Sumber Metrik',
            'ROB MFO Sebelumnya (L)',
            'ROB HSD Sebelumnya (L)',
            'ROB MFO Arrival (L)',
            'ROB HSD Arrival (L)',
            'Kebutuhan MFO Next (L)',
            'Kebutuhan HSD Next (L)',
            'Safety Stock MFO (L)',
            'Safety Stock HSD (L)',
            'Isi BBM MFO (L)',
            'Isi BBM HSD (L)',
            'Dari Tanker MFO (L)',
            'Dari Tanker HSD (L)',
            'Beli Pertamina MFO (L)',
            'Beli Pertamina HSD (L)',
            'Sisa Tanker MFO (L)',
            'Sisa Tanker HSD (L)',
            'Keterangan',
        ];

        $sheet->fromArray($header, null, 'A1');

        $rowIndex = 2;
        foreach ($reports as $row) {
            $tanker = $row['detail']['tanker'] ?? [];
            $values = [
                $row['vessel_id'] ?? '',
                $row['vessel_name'] ?? '',
                $row['voyage'] ?? '',
                $row['etb'] ?? '',
                $row['current_route'] ?? '',
                $row['next_route'] ?? '',
                $row['position_label'] ?? '',
                $row['dtg'] ?? '',
                $row['distance_current'] ?? '',
                $row['distance_next'] ?? '',
                $row['est_days_next'] ?? '',
                $row['speed'] ?? '',
                $row['me_fuel_type'] ?? '',
                $row['ae_fuel_type'] ?? '',
                $row['me_l_nm'] ?? '',
                $row['hsd_per_day'] ?? '',
                $row['metric_source_label'] ?? '',
                $row['rob_mfo_prev'] ?? '',
                $row['rob_hsd_prev'] ?? '',
                $row['rob_mfo_effective'] ?? '',
                $row['rob_hsd_effective'] ?? '',
                $row['kebutuhan_mfo'] ?? '',
                $row['kebutuhan_hsd'] ?? '',
                $row['safety_stock_mfo'] ?? '',
                $row['safety_stock_hsd'] ?? '',
                $row['isi_bbm_mfo'] ?? '',
                $row['isi_bbm_hsd'] ?? '',
                $tanker['dari_tanker_mfo'] ?? '',
                $tanker['dari_tanker_hsd'] ?? '',
                $tanker['beli_pertamina_mfo'] ?? '',
                $tanker['beli_pertamina_hsd'] ?? '',
                $tanker['tanker_mfo_after'] ?? '',
                $tanker['tanker_hsd_after'] ?? '',
                $row['keterangan'] ?? '',
            ];
            $sheet->fromArray($values, null, "A{$rowIndex}");
            $rowIndex++;
        }

        $this->styleSheet($sheet, count($header), max(1, $rowIndex - 1));
    }

    /**
     * @param  list<array<string, mixed>>  $reports
     */
    private function populateLegDetailSheet(Worksheet $sheet, array $reports): void
    {
        $header = [
            'Vessel ID',
            'Voyage',
            'ETB',
            'Fase',
            'Urutan Leg',
            'Dari (Kode)',
            'Dari (Pelabuhan)',
            'Ke (Kode)',
            'Ke (Pelabuhan)',
            'Jarak (NM)',
            'Speed (kn)',
            'Est. Jam',
            'Est. Hari',
            'BBM ME',
            'Rate ME (L/NM)',
            'Rate AE HSD (L/hari)',
            'Sumber Rate',
            'Laporan Historis Rute',
            'Konsumsi MFO (L)',
            'Konsumsi HSD (L)',
            'Proyeksi ROB MFO (L)',
            'Proyeksi ROB HSD (L)',
        ];

        $sheet->fromArray($header, null, 'A1');

        $rowIndex = 2;
        foreach ($reports as $row) {
            $currentLegs = $row['detail']['current_phase']['legs'] ?? [];
            $nextLegs = $row['detail']['next_phase']['legs'] ?? [];
            $allLegs = array_merge($currentLegs, $nextLegs);

            foreach ($allLegs as $leg) {
                $phaseLabel = ($leg['phase'] ?? '') === 'current'
                    ? (($leg['is_dtg'] ?? false) ? 'Sisa Current (DTG)' : 'Sisa Current')
                    : 'Next Voyage';

                $values = [
                    $row['vessel_id'] ?? '',
                    $row['voyage'] ?? '',
                    $row['etb'] ?? '',
                    $phaseLabel,
                    $leg['order'] ?? '',
                    $leg['from_code'] ?? '',
                    $leg['from_name'] ?? '',
                    $leg['to_code'] ?? '',
                    $leg['to_name'] ?? '',
                    $leg['distance'] ?? 'Missing',
                    $leg['speed'] ?? '',
                    $leg['hours'] ?? '',
                    $leg['days'] ?? '',
                    $leg['me_fuel_type'] ?? '',
                    $leg['me_l_nm'] ?? '',
                    $leg['hsd_per_day'] ?? '',
                    $leg['source_label'] ?? '',
                    $leg['route_me_reports'] ?? 0,
                    $leg['fuel_mfo'] ?? '',
                    $leg['fuel_hsd'] ?? '',
                    $leg['rob_mfo_after'] ?? '',
                    $leg['rob_hsd_after'] ?? '',
                ];
                $sheet->fromArray($values, null, "A{$rowIndex}");
                $rowIndex++;
            }
        }

        $this->styleSheet($sheet, count($header), max(1, $rowIndex - 1));
    }

    private function styleSheet(Worksheet $sheet, int $colCount, int $lastRow): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1F2937'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '374151'],
                ],
            ],
        ]);

        if ($lastRow >= 2) {
            $bodyRange = "A2:{$lastCol}{$lastRow}";
            $sheet->getStyle($bodyRange)->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'D1D5DB'],
                    ],
                ],
            ]);

            $conditionalStyles = $sheet->getStyle($bodyRange)->getConditionalStyles();

            $evenRowCondition = new Conditional;
            $evenRowCondition->setConditionType(Conditional::CONDITION_EXPRESSION);
            $evenRowCondition->addCondition('MOD(ROW(),2)=0');
            $evenRowCondition->getStyle()->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('FFFFFF');

            $oddRowCondition = new Conditional;
            $oddRowCondition->setConditionType(Conditional::CONDITION_EXPRESSION);
            $oddRowCondition->addCondition('MOD(ROW(),2)=1');
            $oddRowCondition->getStyle()->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('F3F4F6');

            $conditionalStyles[] = $evenRowCondition;
            $conditionalStyles[] = $oddRowCondition;
            $sheet->getStyle($bodyRange)->setConditionalStyles($conditionalStyles);
        }

        $sheet->freezePane('A2');

        foreach (range(1, $colCount) as $colIndex) {
            $columnLetter = Coordinate::stringFromColumnIndex($colIndex);
            $sheet->getColumnDimension($columnLetter)->setAutoSize(true);
        }
    }
}
