<?php

namespace App\Console\Commands;

use App\Services\BunkerAnalysisService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Throwable;

class SyncDailyBunkerConsumption extends Command
{
    protected $signature = 'bunker:sync-daily 
        {--date= : Tanggal report dalam format YYYY-MM-DD}
        {--month= : Bulan report dalam format YYYY-MM}
        {--from= : Tanggal mulai YYYY-MM-DD}
        {--to= : Tanggal selesai YYYY-MM-DD}';

    protected $description = 'Sinkronkan konsumsi bunker harian dari API';

    public function handle(BunkerAnalysisService $bunkerAnalysis): int
    {
        $date = $this->option('date');
        $month = $this->option('month');
        $from = $this->option('from');
        $to = $this->option('to');

        try {
            if ($month) {
                $periodStart = Carbon::createFromFormat('!Y-m', $month, 'Asia/Jakarta')->startOfMonth();
                $periodEnd = $periodStart->copy()->endOfMonth();
            } elseif ($from || $to) {
                $periodStart = $from
                    ? Carbon::createFromFormat('!Y-m-d', $from, 'Asia/Jakarta')->startOfDay()
                    : Carbon::now('Asia/Jakarta')->startOfDay();
                $periodEnd = $to
                    ? Carbon::createFromFormat('!Y-m-d', $to, 'Asia/Jakarta')->startOfDay()
                    : $periodStart->copy();
            } elseif ($date) {
                $periodStart = Carbon::createFromFormat('!Y-m-d', $date, 'Asia/Jakarta')->startOfDay();
                $periodEnd = $periodStart->copy();
            } else {
                $periodStart = Carbon::now('Asia/Jakarta')->startOfDay();
                $periodEnd = $periodStart->copy();
            }
            if ($periodStart->gt($periodEnd)) {
                $this->error('Tanggal mulai harus sebelum tanggal selesai.');

                return self::INVALID;
            }
        } catch (Throwable) {
            $this->error('Format tanggal harus YYYY-MM-DD atau bulan harus YYYY-MM');

            return self::INVALID;
        }

        $total = [
            'port' => 0,
            'sea' => 0,
        ];

        try {
            $days = $periodStart->diffInDays($periodEnd) + 1;
            $bar = $this->output->createProgressBar($days);
            $bar->start();
            for ($reportDate = $periodStart->copy();
            $reportDate->lte($periodEnd);
            $reportDate->addDay())
            {
                DB::table('sync_progress')->upsert([[
                    'sync_type' => 'daily', 'target_date' => $reportDate->toDateString(),
                    'total' => 2, 'done' => 0, 'status' => 'running', 'message' => null,
                    'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString(),
                ]], ['sync_type', 'target_date'], ['total', 'done', 'status', 'message', 'updated_at']);
                try {
                    $result = $bunkerAnalysis->syncForDate($reportDate);
                } catch (ConnectionException $connectionException) {
                    report($connectionException);
                    DB::table('sync_progress')->where('sync_type', 'daily')
                        ->where('target_date', $reportDate->toDateString())
                        ->update(['status' => 'failed',
                            'message' => 'API tidak terjangkau. Periksa wifi/VPN perusahaan lalu ulangi.',
                            'updated_at' => now()->toDateTimeString()]);
                    $bar->finish();
                    $this->newLine();
                    $this->error('API tidak terjangkau. Periksa wifi/VPN perusahaan lalu ulangi.');

                    return self::FAILURE;
                } catch (Throwable $dayException) {
                    report($dayException);
                    DB::table('sync_progress')->where('sync_type', 'daily')
                        ->where('target_date', $reportDate->toDateString())
                        ->update(['status' => 'failed',
                            'message' => mb_substr($dayException->getMessage(), 0, 500),
                            'updated_at' => now()->toDateTimeString()]);
                    $bar->advance();
                    continue;
                }
                $total['port'] += $result['port'] ?? 0;
                $total['sea'] += $result['sea'] ?? 0;
                $total['new'] = ($total['new'] ?? 0) + ($result['new'] ?? 0);
                DB::table('sync_progress')->where('sync_type', 'daily')
                    ->where('target_date', $reportDate->toDateString())
                    ->update(['done' => 2, 'status' => 'done',
                        'message' => sprintf('%d vessel Port, %d vessel Sea, %d baru.',
                            $result['port'] ?? 0, $result['sea'] ?? 0, $result['new'] ?? 0),
                        'updated_at' => now()->toDateTimeString()]);

                $this->line(sprintf(
                    '%s: %d vessel Port, %d vessel Sea, %d baru.',
                    $reportDate->format('Y-m-d'),
                    $result['port'] ?? 0,
                    $result['sea'] ?? 0,
                    $result['new'] ?? 0,
                ));
                $bar->advance();
            }
            $bar->finish();
            $this->newLine();
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Sinkronisasi selesai: %d vessel Port, %d vessel Sea, %d baru.',
            $total['port'],
            $total['sea'],
            $total['new'] ?? 0,
        ));

        return self::SUCCESS;
    }
}
