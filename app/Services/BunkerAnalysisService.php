<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class BunkerAnalysisService
{
    private const CONSUMPTION_COLUMNS = [
        'me_mfo',
        'me_hsd',
        'ae_mfo',
        'ae_hsd',
        'boiler_hsd',
        'boiler_mfo',
        'genset_consum_hsd',
        'steam_time',
        'steam_dist',
        'duration_manuev',
        'ae_paralel_duration'
    ];

    /**
     * Sisa onboard (ROB) bukan konsumsi, jadi tidak dijumlahkan. Nilai ini
     * disimpan terpisah karena menjadi dasar rekonsiliasi inventaris.
     */
    private const ROB_COLUMNS = [
        'rob_mfo',
        'rob_hsd',
    ];

    private const TEXT_COLUMNS = [
        'deck_daily_work',
        'engine_daily_work',
        'remarks',
    ];

    /**
     * Field harian 14/16 yang belum punya kolom. Semuanya dijumlahkan per kapal
     * dan per tanggal, mengikuti perilaku REPORT_COLUMNS yang sudah ada.
     *
     * @var array<int, string>
     */
    private const REPORT_COLUMNS = [
        'selisih', 'excess_ae_hsd', 'excess_ae_mfo', 'excess_mefo', 'me_rpm', 'prop_slip',
        'daya_me_kw', 'daya_ae_1_kw', 'load_ae_1', 'load_ae_2', 'load_ae_3', 'load_ae_4',
        'ae', 'reefer20', 'reefer40', 'total_rf', 'l_ae_rf', 'l_ae_rf_h',
        'jml_crane', 'crane_duration', 'total_crane', 'me_manuev_consum',
        'bl_ae', 'bl_me_hsd', 'emg', 'distance_to_go',
    ];

    private const REPORT_TEXT_COLUMNS = [
        'departure',
        'destination',
    ];

    private const COLUMN_ALIASES = [
        'ae' => 'ae_count',
    ];

    /**
     * @return array<int, string>
     */
    private static function mappedReportColumns(): array
    {
        return array_map(
            fn (string $column): string => self::COLUMN_ALIASES[$column] ?? $column,
            self::REPORT_COLUMNS
        );
    }

    /**
     * Fetches both daily reports and saves one snapshot per vessel and session.
     *
     * @return array<string, int>
     */
    /**
     * Sinkron satu jenis dokumen harian (14=In Port / 16=At Sea) untuk satu tanggal.
     *
     * @return array{fetched: int, new: int, updated: int, unchanged: int, skipped: int, vessels: int}
     */
    public function syncDocumentForDate(Carbon $reportDate, int $reportId): array
    {
        return $this->ingestDocument($this->fetchReport($reportDate, $reportId), $reportDate, $reportId);
    }

    /**
     * Simpan baris laporan harian yang sudah di-pivot. Dipakai oleh sync API dan
     * import file JSON agar keduanya memakai pemetaan kolom yang sama.
     *
     * @param  array<int, array<string, mixed>>  $reports
     * @return array{fetched: int, new: int, updated: int, unchanged: int, skipped: int, vessels: int}
     */
    public function ingestDocument(array $reports, Carbon $reportDate, int $reportId): array
    {
        $sessionType = $reportId === (int) config('services.bunker_api.sea_report_id', 16) ? 'sea' : 'port';
        $snapshots = $this->aggregateSnapshots($reports, $reportDate, $sessionType, Carbon::now());

        $stats = ['fetched' => count($reports), 'new' => 0, 'updated' => 0, 'unchanged' => 0,
            'skipped' => max(0, count($reports) - count($snapshots)), 'vessels' => count($snapshots)];

        if ($snapshots !== []) {
            $vessels = array_column($snapshots, 'vessel_id');
            $existing = DB::table('vessel_consumption_daily')
                ->where('report_date', $reportDate->toDateString())
                ->where('session_type', $sessionType)
                ->whereIn('vessel_id', $vessels)
                ->get()
                ->keyBy('vessel_id');
            $fingerprint = function (array $row): string {
                $parts = [];
                foreach (array_merge(self::CONSUMPTION_COLUMNS, self::mappedReportColumns(), ['ship_speed', 'position', 'fields_reported']) as $key) {
                    $value = $row[$key] ?? null;
                    // DB mengembalikan decimal sebagai string, snapshot sebagai float → samakan.
                    $parts[$key] = is_numeric($value) ? number_format((float) $value, 2, '.', '') : (string) $value;
                }
                ksort($parts);

                return md5(json_encode($parts));
            };
            foreach ($snapshots as $snapshot) {
                $current = $existing->get($snapshot['vessel_id']);
                if ($current === null) {
                    $stats['new']++;
                } elseif ($fingerprint((array) $current) !== $fingerprint($snapshot)) {
                    $stats['updated']++;
                } else {
                    $stats['unchanged']++;
                }
            }
            DB::table('vessel_consumption_daily')->upsert(
                $snapshots,
                ['report_date', 'vessel_id', 'session_type'],
                array_merge(
                    self::CONSUMPTION_COLUMNS,
                    self::ROB_COLUMNS,
                    self::mappedReportColumns(),
                    self::TEXT_COLUMNS,
                    self::REPORT_TEXT_COLUMNS,
                    ['ship_speed', 'position', 'fields_reported', 'raw_payload', 'synced_at', 'updated_at']
                )
            );
        }

        return $stats;
    }

    /**
     * Jalur yang dipakai scheduler `bunker:sync-daily`. Semua pekerjaan
     * disimpan lewat ingestDocument() supaya daftar kolom yang di-update sama
     * dengan sync manual — sebelumnya jalur ini menduplikasi upsert tanpa
     * mappedReportColumns(), sehingga selisih/excess/rpm/slip tidak pernah
     * ikut ter-update oleh penjadwalan.
     *
     * @return array<string, int>
     */
    public function syncForDate(Carbon $reportDate): array
    {
        $result = [];
        $new = 0;

        foreach ($this->reportSessions() as $reportId => $sessionType) {
            $stats = $this->ingestDocument($this->fetchReport($reportDate, $reportId), $reportDate, $reportId);
            $new += $stats['new'];
            $result[$sessionType] = $stats['vessels'];

            Log::info('Bunker consumption snapshot synchronized.', [
                'report_date' => $reportDate->toDateString(),
                'report_id' => $reportId,
                'session_type' => $sessionType,
                'vessel_count' => $stats['vessels'],
            ]);
        }

        $result['new'] = $new;

        return $result;
    }

    /**
     * @return array<int, string> report_id => session_type
     */
    private function reportSessions(): array
    {
        return [
            (int) config('services.bunker_api.port_report_id', 14) => 'port',
            (int) config('services.bunker_api.sea_report_id', 16) => 'sea',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchReport(Carbon $reportDate, int $reportId): array
    {
        $payload = [
            'tanggal' => $reportDate->format('d/m/Y'),
            'report_id' => (string) $reportId,
        ];

        $response = Http::connectTimeout(10)->timeout(120)
            ->acceptJson()
            ->withBody(json_encode($payload, JSON_THROW_ON_ERROR), 'application/json')
            ->get(rtrim((string) config('services.bunker_api.base_url'), '/').'/get-bunker-analysis');

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Gagal ambil data API report_id %d (status: %d).',
                $reportId,
                $response->status()
            ));
        }

        $data = $response->json('data', []);

        if (! is_array($data)) {
            throw new RuntimeException(sprintf('Format data API report_id %d tidak valid.', $reportId));
        }

        return Eav::pivot($data);
    }

    /**
     * API can send more than one record for the same vessel/session/date.
     * Combine them before upserting so each daily snapshot remains complete.
     *
     * @param  array<int, array<string, mixed>>  $reports
     * @return array<int, array<string, mixed>>
     */
    private function aggregateSnapshots(
        array $reports,
        Carbon $reportDate,
        string $sessionType,
        Carbon $syncedAt
    ): array {
        $aggregated = [];

        foreach ($reports as $report) {
            $vesselId = strtoupper(trim((string) ($report['vesselid'] ?? '')));

            if ($vesselId === '') {
                Log::warning('Bunker report skipped because vessel ID is empty.', [
                    'report_date' => $reportDate->toDateString(),
                    'session_type' => $sessionType,
                ]);

                continue;
            }

            if (! isset($aggregated[$vesselId])) {
                $aggregated[$vesselId] = array_merge(
                    array_fill_keys(self::CONSUMPTION_COLUMNS, 0.0),
                    array_fill_keys(self::ROB_COLUMNS, null),
                    array_fill_keys(self::mappedReportColumns(), 0.0),
                    array_fill_keys(self::TEXT_COLUMNS, null),
                    array_fill_keys(self::REPORT_TEXT_COLUMNS, null),
                    ['ship_speed' => null, 'position' => null, 'fields_reported' => 0,
                        'raw_payload' => json_encode($report, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]
                );
            }

            // Hitung berapa field numerik yang benar-benar dikirim API. Nilai
            // yang tidak dikirim tetap 0 agar perhitungan lain tidak pecah, tapi
            // fields_reported membolehkan pembaca tahu totalnya belum lengkap.
            $reported = 0;
            foreach (array_merge(self::CONSUMPTION_COLUMNS, self::REPORT_COLUMNS) as $column) {
                if (isset($report[$column]) && trim((string) $report[$column]) !== '') {
                    $reported++;
                }
            }
            $aggregated[$vesselId]['fields_reported'] += $reported;

            $speed = $this->toFloatOrNull($report['ship_speed'] ?? null);
            if ($speed !== null && $aggregated[$vesselId]['ship_speed'] === null) {
                $aggregated[$vesselId]['ship_speed'] = $speed;
            }
            foreach (self::ROB_COLUMNS as $column) {
                $rob = $this->toFloatOrNull($report[$column] ?? null);
                if ($rob !== null) {
                    $aggregated[$vesselId][$column] = $rob;
                }
            }
            $position = trim((string) ($report['position'] ?? $report['pos'] ?? ''));
            if ($aggregated[$vesselId]['position'] === null && $position !== '') {
                $aggregated[$vesselId]['position'] = $position;
            }

            foreach (self::CONSUMPTION_COLUMNS as $column) {
                $aggregated[$vesselId][$column] += $this->toFloat($report[$column] ?? 0);
            }

            foreach (self::REPORT_COLUMNS as $column) {
                $target = self::COLUMN_ALIASES[$column] ?? $column;
                $aggregated[$vesselId][$target] += $this->toFloat($report[$column] ?? 0);
            }

            foreach (self::REPORT_TEXT_COLUMNS as $column) {
                $value = trim((string) ($report[$column] ?? ''));
                if ($aggregated[$vesselId][$column] === null && $value !== '') {
                    $aggregated[$vesselId][$column] = $value;
                }
            }

            foreach (self::TEXT_COLUMNS as $column) {
                $value = trim((string) ($report[$column] ?? ''));

                if ($aggregated[$vesselId][$column] === null && $value !== '') {
                    $aggregated[$vesselId][$column] = $value;
                }
            }
        }

        $now = $syncedAt->toDateTimeString();

        return array_map(
            fn (array $consumption, string $vesselId): array => array_merge($consumption, [
                'report_date' => $reportDate->toDateString(),
                'vessel_id' => $vesselId,
                'session_type' => $sessionType,
                'synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]),
            $aggregated,
            array_keys($aggregated)
        );
    }

    private function toFloatOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        // Pemisah terakhir menang, sama seperti toFloat().
        $value = trim((string) $value);
        $lastComma = strrpos($value, ',');
        $lastDot = strrpos($value, '.');
        if ($lastComma !== false && ($lastDot === false || $lastComma > $lastDot)) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } else {
            $value = str_replace(',', '', $value);
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function toFloat(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        // Pemisah terakhir menang: '1.508,3' (ID) dan '1,508.3' (US) → 1508.3.
        $value = trim((string) $value);
        $lastComma = strrpos($value, ',');
        $lastDot = strrpos($value, '.');
        if ($lastComma !== false && ($lastDot === false || $lastComma > $lastDot)) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } else {
            $value = str_replace(',', '', $value);
        }

        return is_numeric($value) ? (float) $value : 0.0;
    }
}
