<?php

namespace App\Jobs;

use App\Services\TripGrouper;
use App\Services\UnifiedReportSync;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class SyncMaritimeReports implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;
    public int $tries = 1;
    public bool $failOnTimeout = true;

    public function __construct(public string $runId)
    {
        $this->onConnection('maritime')->onQueue('maritime');
    }

    public function handle(UnifiedReportSync $sync, TripGrouper $trips): void
    {
        \App\Services\MaritimeNames::forgetAliases();
        $run = DB::table('maritime_sync_runs')->where('id', $this->runId)->first();
        if (! $run || ! $run->active_key) {
            return;
        }
        $date = Carbon::parse($run->from_date, 'Asia/Jakarta')->addDays($run->completed_days);
        DB::table('maritime_sync_runs')->where('id', $this->runId)
            ->update(['status' => 'running', 'message' => 'Mengambil '.$date->toDateString(), 'updated_at' => now()]);
        $day = $sync->run($date, $date, function (int $processed) use ($run, $date) {
            DB::table('maritime_sync_runs')->where('id', $this->runId)->update([
                'processed_documents' => $run->completed_days * 4 + $processed,
                'message' => 'Mengambil '.$date->toDateString().' — '.$processed.'/4 laporan diperiksa.',
                'updated_at' => now(),
            ]);
        }, false);
        $result = json_decode($run->result ?? 'null', true) ?? [
            'from' => $run->from_date, 'to' => $run->to_date,
            'days' => Carbon::parse($run->from_date)->diffInDays(Carbon::parse($run->to_date)) + 1,
            'documents' => [], 'total_new' => 0, 'total_updated' => 0, 'total_unchanged' => 0,
            'total_fetched' => 0, 'total_skipped' => 0, 'total_failed' => 0,
        ];
        foreach ($day['documents'] as $key => $document) {
            $previous = $result['documents'][$key] ?? [];
            foreach (['fetched', 'new', 'updated', 'unchanged', 'skipped'] as $field) {
                $document[$field] += $previous[$field] ?? 0;
            }
            $document['error'] ??= $previous['error'] ?? null;
            $result['documents'][$key] = $document;
        }
        foreach (['new', 'updated', 'unchanged', 'fetched', 'skipped', 'failed'] as $field) {
            $result['total_'.$field] += $day['total_'.$field];
        }
        $last = $date->toDateString() === $run->to_date;
        $result['status'] = $result['total_failed'] > 0 ? 'partial' : 'done';
        if ($last) {
            $result['trips'] = $trips->rebuild()['trips'];
        }
        // Checkpoint and next-day enqueue are atomic in the same database.
        DB::transaction(function () use ($run, $result, $last) {
            DB::table('maritime_sync_runs')->where('id', $this->runId)->update([
                'completed_days' => $run->completed_days + 1,
                'processed_documents' => ($run->completed_days + 1) * 4,
                'status' => $last ? $result['status'] : 'queued',
                'active_key' => $last ? null : 'active',
                'result' => json_encode($result, JSON_THROW_ON_ERROR),
                'message' => $last ? ($result['total_failed'] ? 'Selesai dengan sebagian laporan gagal.' : 'Pengambilan selesai.') : 'Menunggu hari berikutnya.',
                'updated_at' => now(),
            ]);
            if (! $last) {
                self::dispatch($this->runId);
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('maritime_sync_runs')->where('id', $this->runId)->update([
            'status' => 'failed', 'active_key' => null,
            'message' => 'Proses berhenti. Data yang sudah tersimpan tetap aman; ulangi rentang ini untuk melanjutkan.',
            'updated_at' => now(),
        ]);
    }
}
