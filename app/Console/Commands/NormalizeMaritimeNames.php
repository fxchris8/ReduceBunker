<?php

namespace App\Console\Commands;

use App\Services\MaritimeNames;
use App\Services\SummaryReportService;
use App\Services\TripGrouper;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class NormalizeMaritimeNames extends Command
{
    protected $signature = 'bunker:normalize-names {--apply : Apply after backing up the database}';
    protected $description = 'Preview/apply explicit maritime spelling aliases; preserve IDs and source payloads.';

    public function handle(): int
    {
        if (DB::table('maritime_sync_runs')->whereNotNull('active_key')->exists()) {
            $this->error('Wait until the active maritime import has finished.');

            return self::FAILURE;
        }
        return DB::transaction(function () {
            $updates = [];
            foreach (['voyages' => ['departure_port', 'destination'],
                'voyage_departure_reports' => ['destination'],
                'vessel_consumption_daily' => ['departure', 'destination']] as $table => $fields) {
                $seen = [];
                foreach (DB::table($table)->lockForUpdate()->get() as $row) {
                    $canonical = ['vessel_id' => MaritimeNames::vessel($row->vessel_id)];
                    foreach ($fields as $field) {
                        $canonical[$field] = $row->$field === null ? null : MaritimeNames::port($row->$field);
                    }
                    $identity = $canonical['vessel_id'].'|';
                    if ($table === 'voyages') {
                        $identity .= $canonical['departure_port'].'|'.$canonical['destination'].'|'
                            .Carbon::parse($row->arrival_at, 'Asia/Jakarta')->toIso8601String();
                        $canonical['source_key'] = hash('sha256', $identity);
                    } elseif ($table === 'voyage_departure_reports') {
                        $identity .= $canonical['destination'].'|'.Carbon::parse($row->departed_at, 'Asia/Jakarta')->toIso8601String();
                        $canonical['source_key'] = hash('sha256', $identity);
                    } else {
                        $identity .= $row->report_date.'|'.$row->session_type;
                    }
                    if (isset($seen[$identity])) {
                        throw new RuntimeException("Canonical identity collision in {$table}: IDs {$seen[$identity]} and {$row->id}. No changes applied; verify source reports first.");
                    }
                    $seen[$identity] = $row->id;
                    $changed = array_filter($canonical, fn ($value, $field) => $value !== $row->$field, ARRAY_FILTER_USE_BOTH);
                    if ($changed) {
                        $updates[$table][$row->id] = $changed;
                    }
                }
                $this->line($table.': '.count($updates[$table] ?? []).' rows to standardize.');
            }
            if (! $this->option('apply')) {
                $this->info('Preview only; no data changed. No identity collisions.');

                return self::SUCCESS;
            }
            foreach ($updates as $table => $rows) {
                foreach ($rows as $id => $values) {
                    DB::table($table)->where('id', $id)->update($values);
                }
            }
            app(SummaryReportService::class)->rebuildPairings();
            app(TripGrouper::class)->rebuild();
            $this->info('Standardized analysis columns and derived keys; raw payloads and report IDs unchanged.');

            return self::SUCCESS;
        });
    }
}
