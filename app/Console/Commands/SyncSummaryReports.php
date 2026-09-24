<?php

namespace App\Console\Commands;

use App\Services\SummaryReportService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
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
            $message = "Synchronized {$result['departures']} departures and {$result['arrivals']} arrivals.";
            DB::table('sync_progress')->upsert([[
                'sync_type' => 'summary', 'target_date' => $date->toDateString(),
                'total' => 2, 'done' => 2, 'status' => 'done', 'message' => $message,
                'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString(),
            ]], ['sync_type', 'target_date'], ['total', 'done', 'status', 'message', 'updated_at']);
            $this->info($message);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            if (isset($date)) {
                DB::table('sync_progress')->upsert([[
                    'sync_type' => 'summary', 'target_date' => $date->toDateString(),
                    'total' => 2, 'done' => 0, 'status' => 'failed',
                    'message' => mb_substr($exception->getMessage(), 0, 500),
                    'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString(),
                ]], ['sync_type', 'target_date'], ['total', 'done', 'status', 'message', 'updated_at']);
            }
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
