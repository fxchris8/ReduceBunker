<?php

namespace App\Console\Commands;

use App\Services\BunkerAnalysisService;
use App\Services\Eav;
use App\Services\SummaryReportService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

class ImportBunkerJson extends Command
{
    protected $signature = 'bunker:import-json
        {--noon= : Berkas noon report 12 (Departure). Default: noon12.json}
        {--arrival= : Berkas noon report 13 (Arrival). Default: noon13.json}
        {--sea= : Berkas harian 16 (At Sea). Default: bunker16.json}
        {--port= : Berkas harian 14 (In Port). Default: bunker14.json}';

    protected $description = 'Impor 4 dokumen bunker API dari file JSON export (pengganti impor Excel)';

    public function handle(
        SummaryReportService $summary,
        BunkerAnalysisService $daily
    ): int {
        $targets = [
            'noon-departure' => [(string) ($this->option('noon') ?: 'noon12.json'),
                (int) config('services.bunker_api.noon_departure_id', 12), 'noon'],
            'noon-arrival' => [(string) ($this->option('arrival') ?: 'noon13.json'),
                (int) config('services.bunker_api.noon_arrival_id', 13), 'noon'],
            'daily-sea' => [(string) ($this->option('sea') ?: 'bunker16.json'),
                (int) config('services.bunker_api.sea_report_id', 16), 'daily'],
            'daily-port' => [(string) ($this->option('port') ?: 'bunker14.json'),
                (int) config('services.bunker_api.port_report_id', 14), 'daily'],
        ];

        $failed = false;

        foreach ($targets as $label => [$file, $reportId, $kind]) {
            $path = str_starts_with($file, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $file)
                ? $file
                : base_path($file);

            if (! is_file($path)) {
                $this->components->error("{$label}: berkas tidak ditemukan — {$file}");
                $failed = true;

                continue;
            }

            try {
                $rows = $this->read($path);
            } catch (Throwable $e) {
                $this->components->error("{$label}: gagal baca JSON — {$e->getMessage()}");
                $failed = true;

                continue;
            }

            if ($rows === []) {
                $this->components->warn("{$label}: tidak ada baris data di {$file}");
                $failed = true;

                continue;
            }

            // Harian dikelompokkan per tanggal; noon dipivot per laporan.
            if ($kind === 'noon') {
                $stats = $summary->ingestDocument(Eav::pivot($rows), $reportId);
            } else {
                $byDate = [];
                foreach (Eav::pivot($rows) as $row) {
                    $date = $this->reportDate($row);
                    if ($date === null) {
                        continue;
                    }
                    $byDate[$date][] = $row;
                }
                $stats = ['vessels' => 0, 'skipped' => 0];
                foreach ($byDate as $date => $dated) {
                    $result = $daily->ingestDocument($dated, Carbon::parse($date, 'Asia/Jakarta'), $reportId);
                    $stats['vessels'] += $result['vessels'];
                    $stats['skipped'] += $result['skipped'];
                }
            }

            $this->components->info(sprintf(
                '%-14s %-22s baris=%-6d %s',
                $label,
                basename($path),
                count($rows),
                json_encode($stats, JSON_UNESCAPED_UNICODE)
            ));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function read(string $path): array
    {
        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_INVALID_UTF8_SUBSTITUTE);
        if (! is_array($decoded)) {
            throw new \RuntimeException('JSON tidak valid atau bukan objek/array');
        }
        if (isset($decoded['data']) && is_array($decoded['data'])) {
            return array_values($decoded['data']);
        }

        return array_values($decoded);
    }

    private function reportDate(array $row): ?string
    {
        foreach (['tanggal', 'report_date', 'reportdate'] as $key) {
            if (empty($row[$key])) {
                continue;
            }
            $raw = trim((string) $row[$key]);
            foreach (['d-m-Y H:i:s', 'd-m-Y H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'Y-m-d H:i:s', 'Y-m-d'] as $format) {
                try {
                    return Carbon::createFromFormat($format, $raw, 'Asia/Jakarta')->toDateString();
                } catch (Throwable) {
                }
            }
            try {
                return Carbon::parse($raw, 'Asia/Jakarta')->toDateString();
            } catch (Throwable) {
            }
        }

        return null;
    }
}
