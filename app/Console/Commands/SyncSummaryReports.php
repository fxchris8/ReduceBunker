<?php

namespace App\Console\Commands;

use App\Services\SummaryReportService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Throwable;

class SyncSummaryReports extends Command
{
    protected $signature = 'bunker:sync-summary {date? : YYYY-MM-DD; defaults to today}
        {--from= : Tanggal mulai YYYY-MM-DD} {--to= : Tanggal selesai YYYY-MM-DD}';
    protected $description = 'Synchronize Departure and Arrival summary reports';

    public function handle(SummaryReportService $service): int
    {
        try {
            if ($this->argument('date')) {
                $from = Carbon::createFromFormat('Y-m-d', $this->argument('date'), 'Asia/Jakarta');
                $to = $from->copy();
            } else {
                $from = $this->option('from')
                    ? Carbon::createFromFormat('Y-m-d', $this->option('from'), 'Asia/Jakarta')
                    : Carbon::today('Asia/Jakarta');
                $to = $this->option('to')
                    ? Carbon::createFromFormat('Y-m-d', $this->option('to'), 'Asia/Jakarta')
                    : $from->copy();
            }
            if ($from->gt($to)) {
                $this->error('Tanggal mulai harus sebelum tanggal selesai.');

                return self::INVALID;
            }
            $days = $from->diffInDays($to) + 1;
            $bar = $this->output->createProgressBar($days);
            $bar->start();
            $totalDepartures = 0;
            $totalArrivals = 0;
            $totalSkipped = 0;
            $totalNew = 0;
            for ($date = $from->copy(); $date->lte($to); $date->addDay()) {
                $result = $service->syncForDate($date);
                $totalDepartures += $result['departures'];
                $totalArrivals += $result['arrivals'];
                $totalSkipped += $result['arrivals_skipped'] ?? 0;
                $totalNew += ($result['departures_new'] ?? 0) + ($result['arrivals_new'] ?? 0);
                $message = "Synchronized {$result['departures']} departures and {$result['arrivals']} arrivals ({$result['arrivals_skipped']} skipped, " . (($result['departures_new'] ?? 0) + ($result['arrivals_new'] ?? 0)) . ' baru).';
                DB::table('sync_progress')->upsert([[
                    'sync_type' => 'summary', 'target_date' => $date->toDateString(),
                    'total' => 2, 'done' => 2, 'status' => 'done', 'message' => $message,
                    'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString(),
                ]], ['sync_type', 'target_date'], ['total', 'done', 'status', 'message', 'updated_at']);
                $bar->advance();
            }
            $bar->finish();
            $this->newLine();
            $this->info("Synchronized {$totalDepartures} departures and {$totalArrivals} arrivals ({$totalSkipped} skipped, {$totalNew} baru) over {$days} day(s).");
            return self::SUCCESS;
        } catch (ConnectionException $connectionException) {
            report($connectionException);
            $this->error('API tidak terjangkau. Periksa wifi/VPN perusahaan lalu ulangi.');

            return self::FAILURE;
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
