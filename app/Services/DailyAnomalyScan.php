<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pemindaian anomali untuk dokumen harian 14 (In Port) dan 16 (At Sea).
 *
 * MaritimeReportService hanya memeriksa tabel voyages, yaitu dokumen noon 12
 * dan 13. Dokumen harian tidak pernah dianalisis, padahal justru di situ
 * behavioral yang menyimpang mudah terlihat: jam berlayar lebih dari 24,
 * kapal dicatat "di laut" tetapi kecepatannya nol, dan slip propeller di
 * atas 100 persen.
 *
 * Setiap temuan disertai ambang dan sumbernya. Nilai yang tidak bisa
 * ditafsirkan sebagai kerusakan dilaporkan sebagai "perlu konfirmasi pemilik
 * data" supaya tidak dipakai untuk keputusan.
 */
class DailyAnomalyScan
{
    private const MAX_STEAM_TIME_HOURS = 24;
    private const MAX_PLAUSIBLE_SLIP_PCT = 10;
    private const MIN_PLAUSIBLE_SLIP_PCT = 0;
    private const SPEED_TOLERANCE_KNOTS = 3;

    /**
     * @return array<string, mixed>
     */
    public function scan(Carbon $start, Carbon $end, ?string $vesselId = null): array
    {
        $query = DB::table('vessel_consumption_daily')
            ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()]);
        if ($vesselId) {
            $query->where('vessel_id', $vesselId);
        }

        $rows = $query->get();
        $findings = [];
        foreach ($rows as $row) {
            foreach ($this->checkRow($row) as $finding) {
                $findings[] = $finding;
            }
        }

        $counts = array_count_values(array_column($findings, 'code'));
        arsort($counts);

        return [
            'documents' => 'In Port (14) dan At Sea (16)',
            'rows_scanned' => $rows->count(),
            'rows_with_finding' => count(array_unique(array_map(
                fn ($f) => $f['date'].'|'.$f['vessel_id'],
                $findings
            ))),
            'total_findings' => count($findings),
            'counts' => $counts,
            'findings' => $this->prioritise($findings),
            'coverage_gap' => [
                'field' => 'ROB harian',
                'issue' => 'Nilai ROB HSD dan ROB MFO hanya tersimpan di raw_payload, '
                    .'bukan sebagai kolom. Rekonsiliasi inventaris harian belum bisa dihitung.',
                'consequence' => 'Selisih antara sounding dan pemakaian tidak dapat diverifikasi otomatis.',
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function checkRow(object $row): array
    {
        $out = [];
        $base = ['vessel_id' => $row->vessel_id, 'date' => substr((string) $row->report_date, 0, 10),
            'session' => $row->session_type];

        $steamTime = (float) $row->steam_time;
        $steamDist = $row->steam_dist === null ? null : (float) $row->steam_dist;
        $speed = $row->ship_speed === null ? null : (float) $row->ship_speed;
        $fuel = (float) $row->me_mfo + (float) $row->ae_mfo + (float) $row->boiler_mfo
            + (float) $row->me_hsd + (float) $row->ae_hsd + (float) $row->boiler_hsd
            + (float) $row->genset_consum_hsd;

        if ($steamTime < 0 || $steamTime > self::MAX_STEAM_TIME_HOURS) {
            $out[] = $base + ['code' => 'steam_time', 'severity' => 'tinggi',
                'message' => 'Jam berlayar '.$this->num($steamTime).' jam, lebih dari 24 jam dalam satu hari.'
                    .' Periksa apakah kapal menyala tetapi tidak bergerak dan salah dikategorikan sebagai At Sea.'];
        }

        if ($row->session_type === 'sea' && $speed !== null && $speed <= 0 && $steamTime > 0) {
            $out[] = $base + ['code' => 'sea_tanpa_kecepatan', 'severity' => 'tinggi',
                'message' => 'Dokumen At Sea mencatat jam berlayar '.$this->num($steamTime)
                    .' jam tetapi kecepatan nol. Kemungkinan kapal tunggu jangkar atau menyala tanpa bergerak.'];
        }

        if ($steamDist !== null && $steamTime !== null && $steamTime > 0 && $speed !== null && $speed > 0) {
            $implied = $steamDist / $steamTime;
            if (abs($implied - $speed) > self::SPEED_TOLERANCE_KNOTS && $speed > 0) {
                $out[] = $base + ['code' => 'kecepatan_tidak_konsisten', 'severity' => 'sedang',
                    'message' => 'Kecepatan tercatat '.$this->num($speed).' knot, sedangkan '
                        .$this->num($steamDist).' NM ÷ '.$this->num($steamTime).' jam = '
                        .$this->num($implied).' knot. Salah satu isian perlu diperiksa.'];
            }
        }

        if ($row->prop_slip !== null) {
            $slip = (float) $row->prop_slip;
            if ($slip < self::MIN_PLAUSIBLE_SLIP_PCT || $slip > self::MAX_PLAUSIBLE_SLIP_PCT) {
                $out[] = $base + ['code' => 'slip_di_luar_wajar', 'severity' => 'perlu_konfirmasi',
                    'message' => 'Slip propeller '.$this->num($slip).' persen di luar rentang wajar '
                        .self::MIN_PLAUSIBLE_SLIP_PCT.'–'.self::MAX_PLAUSIBLE_SLIP_PCT
                        .' persen. Kemungkinan kolom ini memakai definisi lain; jangan dipakai untuk '
                        .'menilai kondisi propeller sebelum dikonfirmasi.'];
            }
        }

        if ($fuel <= 0) {
            $out[] = $base + ['code' => 'tanpa_konsumsi', 'severity' => 'tinggi',
                'message' => 'Total konsumsi bahan bakar nol pada dokumen '.$row->session_type
                    .'. Periksa apakah laporan belum diisi atau kapal memang tidak berlabuh.'];
        }

        if ($row->session_type === 'port' && ($row->position === null || $row->position === '')) {
            $out[] = $base + ['code' => 'tanpa_posisi', 'severity' => 'rendah',
                'message' => 'Dokumen In Port tidak mencantumkan posisi. Tidak bisa dipastikan kapal benar-benar '
                    .'berlabuh, bukan hanya salah klasifikasi sesi.'];
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $findings
     * @return array<int, array<string, mixed>>
     */
    private function prioritise(array $findings): array
    {
        $rank = ['tinggi' => 0, 'sedang' => 1, 'perlu_konfirmasi' => 2, 'rendah' => 3];
        usort($findings, fn ($a, $b) => [$rank[$a['severity']] ?? 9, $a['vessel_id'], $a['date']]
            <=> [$rank[$b['severity']] ?? 9, $b['vessel_id'], $b['date']]);

        return array_slice($findings, 0, 200);
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }
}
