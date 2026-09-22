<?php

namespace App\Console\Commands;

use App\Services\SummaryReportService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

class SyncSummaryReports extends Command
{
    protected $signature = 'bunker:sync-summary {date? : YYYY-MM-DD; defaults to today}';
    protected $description = 'Synchronize Departure and Arrival summary reports';

    public function handle(SummaryReportService $service): int
    {
        try {
            $date = $this->argument('date')
                ? Carbon::createFromFormat('Y-m-d', $this->argument('date'), 'Asia/Jakarta')
                : Carbon::today('Asia/Jakarta');
            $result = $service->syncForDate($date);
            $this->info("Synchronized {$result['departures']} departures and {$result['arrivals']} arrivals.");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
