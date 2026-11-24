<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Tanggal tanpa laporan (At Sea maupun In Port) per kapal. Tanggal yang kosong untuk semua kapal dianggap belum di-sync
 * dan dipisahkan dari hitungan kosong tiap kapal, karena penyebabnya data lokal, bukan kapalnya.
 */
class ReportCoverage
{
    /**
     * @param  ?\Closure(string): bool  $inFleet
     * @return array{days: int, unsynced: list<array{from: string, to: string, days: int}>,
     *     vessels: list<array{id: string, name: string, reported: int, missing: int, runs: list<array{from: string, to: string, days: int}>}>}
     */
    public function scan(Carbon $start, Carbon $end, ?string $vesselId = null, ?\Closure $inFleet = null): array
    {
        $dates = array_map(fn (Carbon $date) => $date->toDateString(), CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay())->toArray());
        $reported = [];
        foreach (DB::table('vessel_consumption_daily')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->whereBetween('report_date', [$dates[0], end($dates)])
            ->distinct()->get(['vessel_id', 'report_date']) as $row) {
            $reported[$row->vessel_id][substr((string) $row->report_date, 0, 10)] = true;
        }
        // Belum di-sync dilihat dari seluruh armada, sebelum disaring ke kapal atau fleet pilihan.
        $synced = [];
        foreach ($reported as $days) {
            $synced += $days;
        }
        $unsynced = array_values(array_filter($dates, fn ($date) => ! isset($synced[$date])));
        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
        $vessels = [];
        foreach ($reported as $id => $days) {
            if (($vesselId !== null && $id !== $vesselId) || ($vesselId === null && $inFleet !== null && ! $inFleet($id))) {
                continue;
            }
            $missing = array_values(array_filter($dates, fn ($date) => isset($synced[$date]) && ! isset($days[$date])));
            $vessels[] = ['id' => $id, 'name' => $names[$id] ?? $id, 'reported' => count($days), 'missing' => count($missing), 'runs' => self::runs($missing)];
        }
        usort($vessels, fn ($a, $b) => [$b['missing'], $a['id']] <=> [$a['missing'], $b['id']]);

        return ['days' => count($dates), 'unsynced' => self::runs($unsynced), 'vessels' => $vessels];
    }

    /** Tanggal berurutan digabung menjadi rentang. */
    private static function runs(array $dates): array
    {
        $runs = [];
        foreach ($dates as $date) {
            $last = array_key_last($runs);
            if ($last !== null && Carbon::parse($runs[$last]['to'])->addDay()->toDateString() === $date) {
                $runs[$last]['to'] = $date;
                $runs[$last]['days']++;
            } else {
                $runs[] = ['from' => $date, 'to' => $date, 'days' => 1];
            }
        }

        return $runs;
    }
}
