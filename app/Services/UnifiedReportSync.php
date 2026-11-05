<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menyinkronkan keempat dokumen laporan maritim (Arrival, Departure, At Sea, In Port)
 * dalam satu aksi, lalu melaporkan jumlah data baru / diperbarui / tetap sama per dokumen.
 */
class UnifiedReportSync
{
    public function __construct(
        private SummaryReportService $summary,
        private BunkerAnalysisService $daily,
        private TripGrouper $trips,
    ) {}

    /**
     * @return array{
     *   status: string, days: int, from: string, to: string,
     *   documents: array<string, array{label: string, fetched: int, new: int, updated: int, unchanged: int, skipped: int, error: ?string}>,
     *   total_new: int, total_updated: int, total_unchanged: int, total_failed: int
     * }
     */
    public function run(Carbon $from, Carbon $to, ?callable $progress = null, bool $rebuildTrips = true): array
    {
        $days = $from->diffInDays($to) + 1;
        $totals = ['fetched' => 0, 'new' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0];
        $failed = 0;
        $perDay = [];
        for ($date = $from->copy()->startOfDay(); $date->lte($to); $date->addDay()) {
            DB::table('sync_progress')->upsert([[
                'sync_type' => 'unified', 'target_date' => $date->toDateString(),
                'total' => 4, 'done' => 0, 'status' => 'running', 'message' => null,
                'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString(),
            ]], ['sync_type', 'target_date'], ['total', 'done', 'status', 'message', 'updated_at']);
            $doneToday = 0;
            $failedToday = 0;
            foreach ($this->documentTargets() as $key => $target) {
                try {
                    $stats = $target['runner']($date, $target['report_id']);
                    $stats['label'] = $target['label'];
                    $stats['error'] = null;
                    $doneToday++;
                } catch (Throwable $exception) {
                    report($exception);
                    $failedToday++;
                    $stats = ['fetched' => 0, 'new' => 0, 'updated' => 0, 'unchanged' => 0,
                        'skipped' => 0, 'label' => $target['label'],
                        'error' => $this->friendlyError($exception)];
                }
                $perDay[$key][] = $stats;
                foreach (['fetched', 'new', 'updated', 'unchanged', 'skipped'] as $field) {
                    $totals[$field] += $stats[$field];
                }
                $progress && $progress($doneToday + $failedToday);
            }
            DB::table('sync_progress')->where('sync_type', 'unified')
                ->where('target_date', $date->toDateString())
                ->update([
                    'done' => $doneToday,
                    'status' => $failedToday > 0 ? 'failed' : 'done',
                    'message' => $failedToday > 0 ? $failedToday.' dari 4 laporan gagal.' : '4 laporan berhasil.',
                    'updated_at' => now()->toDateTimeString(),
                ]);
            $failed += $failedToday;
        }

        $documents = [];
        foreach ($this->documentTargets() as $key => $target) {
            $rows = $perDay[$key] ?? [];
            $documents[$key] = [
                'label' => $target['label'],
                'fetched' => array_sum(array_column($rows, 'fetched')),
                'new' => array_sum(array_column($rows, 'new')),
                'updated' => array_sum(array_column($rows, 'updated')),
                'unchanged' => array_sum(array_column($rows, 'unchanged')),
                'skipped' => array_sum(array_column($rows, 'skipped')),
                'error' => collect($rows)->firstWhere(fn ($row) => $row['error'] !== null)['error'] ?? null,
            ];
        }

        // Leg → trip harus dihitung setelah semua dokumen masuk, karena sebuah
        // leg baru bisa terpasang ke keberangkatan yang disinkron hari ini.
        $tripStats = $rebuildTrips ? $this->trips->rebuild() : ['trips' => null];

        return [
            'status' => $failed > 0 ? 'partial' : 'done',
            'days' => $days,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'documents' => $documents,
            'total_new' => $totals['new'],
            'total_updated' => $totals['updated'],
            'total_unchanged' => $totals['unchanged'],
            'total_fetched' => $totals['fetched'],
            'total_skipped' => $totals['skipped'],
            'total_failed' => $failed,
            'trips' => $tripStats['trips'],
        ];
    }

    /**
     * Urutan penting: Keberangkatan lebih dulu, lalu Kedatangan. Kedatangan
     * mencari pasangan keberangkatan yang sudah tersimpan; kalau dibalik,
     * perjalanan baru menunggu sync berikutnya.
     *
     * @return array<string, array{label: string, report_id: int, runner: callable}>
     */
    private function documentTargets(): array
    {
        return [
            'keberangkatan' => ['label' => 'Laporan Keberangkatan',
                'report_id' => (int) config('services.bunker_api.noon_departure_id', 12),
                'runner' => fn (Carbon $date, int $id) => $this->summary->syncDocumentForDate($date, $id)],
            'kedatangan' => ['label' => 'Laporan Kedatangan',
                'report_id' => (int) config('services.bunker_api.noon_arrival_id', 13),
                'runner' => fn (Carbon $date, int $id) => $this->summary->syncDocumentForDate($date, $id)],
            'di_laut' => ['label' => 'Laporan Harian di Laut',
                'report_id' => (int) config('services.bunker_api.sea_report_id', 16),
                'runner' => fn (Carbon $date, int $id) => $this->daily->syncDocumentForDate($date, $id)],
            'di_pelabuhan' => ['label' => 'Laporan Harian di Pelabuhan',
                'report_id' => (int) config('services.bunker_api.port_report_id', 14),
                'runner' => fn (Carbon $date, int $id) => $this->daily->syncDocumentForDate($date, $id)],
        ];
    }

    private function friendlyError(Throwable $exception): string
    {
        $message = $exception->getMessage();
        if (str_contains($message, 'cURL error 28') || str_contains($message, 'timed out')) {
            return 'Koneksi ke server SPIL terputus. Periksa wifi atau VPN perusahaan.';
        }
        if (str_contains($message, 'cURL error 7') || str_contains($message, 'Failed to connect')) {
            return 'Server SPIL tidak dapat dihubungi. Periksa wifi atau VPN perusahaan.';
        }

        return 'Pengambilan data gagal. Hubungi administrator bila terus berulang.';
    }
}
