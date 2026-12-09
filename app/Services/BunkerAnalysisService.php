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
        'ae_paralel_duration',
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

    /** @var array<int, string> Measurements from the selected daily snapshot. */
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

    /** @var array<int, string> Nullable engine/turbocharger numeric telemetry from report_id 16. */
    private const TELEMETRY_NUMERIC_COLUMNS = [
        'load_me_ind',
        'me_tc_rpm',
        'me_tc_no1_temp_in',
        'me_tc_no1_temp_out',
        'me_tc_no2_rpm',
        'me_tc_no2_temp_in',
        'me_tc_no2_temp_out',
        'scav_air_press',
        'scav_air_temp',
    ];

    /** @var array<int, string> Nullable engine/weather text telemetry from report_id 16. */
    private const TELEMETRY_TEXT_COLUMNS = [
        'exh_me_temp_unit_min_max',
        'sea_state',
        'wind_direction',
        'force_wind_direction',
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
        if (! array_key_exists($reportId, $this->reportSessions())) {
            throw new RuntimeException('Jenis laporan harian tidak dikenal.');
        }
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
                foreach (array_merge(self::CONSUMPTION_COLUMNS, self::ROB_COLUMNS, self::mappedReportColumns(),
                    self::TELEMETRY_NUMERIC_COLUMNS, self::TEXT_COLUMNS, self::REPORT_TEXT_COLUMNS,
                    self::TELEMETRY_TEXT_COLUMNS, ['ship_speed', 'position', 'fields_reported']) as $key) {
                    $value = $row[$key] ?? null;
                    $decimals = $key === 'scav_air_press' ? 3 : 2;
                    // DB mengembalikan decimal sebagai string, snapshot sebagai float → samakan.
                    $parts[$key] = is_numeric($value) ? number_format((float) $value, $decimals, '.', '') : (string) $value;
                }
                ksort($parts);

                return md5(json_encode($parts));
            };
            foreach ($snapshots as $snapshot) {
                $current = $existing->get($snapshot['vessel_id']);
                if ($current === null) {
                    $stats['new']++;
                } elseif ($fingerprint((array) $current) !== $fingerprint($snapshot)
                    || json_decode((string) $current->raw_payload, true) != json_decode($snapshot['raw_payload'], true)) {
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
                    self::TELEMETRY_NUMERIC_COLUMNS,
                    self::TEXT_COLUMNS,
                    self::REPORT_TEXT_COLUMNS,
                    self::TELEMETRY_TEXT_COLUMNS,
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

        $data = $response->json('data');

        if (! is_array($data) || ! array_is_list($data)) {
            throw new RuntimeException(sprintf('Format data API report_id %d tidak valid.', $reportId));
        }

        return Eav::pivot($data);
    }

    /**
     * One report per vessel/session/date. Duplicate API joins must not add fuel,
     * hours, RPM or load. Later submissions replace earlier versions for the
     * same period; every received version remains available in raw_payload.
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
        $byVessel = [];
        foreach ($reports as $report) {
            if (! is_array($report)) {
                continue;
            }
            $vesselId = strtoupper(trim((string) ($report['vesselid'] ?? '')));

            if ($vesselId === '') {
                Log::warning('Bunker report skipped because vessel ID is empty.', [
                    'report_date' => $reportDate->toDateString(),
                    'session_type' => $sessionType,
                ]);

                continue;
            }

            $byVessel[$vesselId][] = $report;
        }

        $snapshots = [];
        foreach ($byVessel as $vesselId => $versions) {
            usort($versions, fn ($a, $b) => (strtotime((string) ($a['tanggal'] ?? '')) ?: 0)
                <=> (strtotime((string) ($b['tanggal'] ?? '')) ?: 0)
                ?: (float) ($a['id'] ?? 0) <=> (float) ($b['id'] ?? 0)
                ?: strcmp(json_encode($a), json_encode($b)));
            $report = $versions[count($versions) - 1];
            $raw = $report;
            if (count($versions) > 1) {
                $signatures = [];
                foreach ($versions as $version) {
                    unset($version['id'], $version['tanggal']);
                    ksort($version);
                    $signatures[] = json_encode($version);
                }
                $raw['_source_reports'] = $versions;
                $raw['_selection'] = ['rule' => 'latest_submission',
                    'conflicting' => count(array_unique($signatures)) > 1];
            }
            $snapshot = ['ship_speed' => $this->toFloatOrNull($report['ship_speed'] ?? null),
                'position' => trim((string) ($report['position'] ?? $report['pos'] ?? '')) ?: null,
                'fields_reported' => 0,
                'raw_payload' => json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)];
            // Compatibility aliases used by the captured API exports.
            $report['ae_paralel_duration'] ??= $report['ae_pararel_duration'] ?? null;
            $report['prop_slip'] ??= $report['propeller_slip'] ?? null;
            foreach (array_merge(self::CONSUMPTION_COLUMNS, self::REPORT_COLUMNS) as $column) {
                $value = $this->toFloatOrNull($report[$column] ?? null);
                if ($value !== null) {
                    $snapshot['fields_reported']++;
                }
                $snapshot[self::COLUMN_ALIASES[$column] ?? $column] = $value ?? 0.0;
            }
            foreach (self::ROB_COLUMNS as $column) {
                $snapshot[$column] = $this->toFloatOrNull($report[$column] ?? null);
            }
            foreach (self::TELEMETRY_NUMERIC_COLUMNS as $column) {
                $value = $this->toFloatOrNull($report[$column] ?? null);
                if ($value !== null) {
                    $snapshot['fields_reported']++;
                }
                $snapshot[$column] = $value;
            }
            foreach (array_merge(self::REPORT_TEXT_COLUMNS, self::TEXT_COLUMNS) as $column) {
                $snapshot[$column] = (in_array($column, self::REPORT_TEXT_COLUMNS, true)
                    ? MaritimeNames::port($report[$column] ?? '') : trim((string) ($report[$column] ?? ''))) ?: null;
            }
            foreach (self::TELEMETRY_TEXT_COLUMNS as $column) {
                $value = trim((string) ($report[$column] ?? '')) ?: null;
                if ($value !== null) {
                    $snapshot['fields_reported']++;
                }
                $snapshot[$column] = $value;
            }
            $snapshots[$vesselId] = $snapshot;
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
            $snapshots,
            array_keys($snapshots)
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
}
