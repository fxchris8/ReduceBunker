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
     * @return array{days: int, latest_date: ?string, unsynced: list<array{from: string, to: string, days: int}>,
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

        $latestRaw = DB::table('vessel_consumption_daily')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->where('report_date', '<=', end($dates))
            ->max('report_date');

        return [
            'days' => count($dates),
            'latest_date' => $latestRaw ? substr((string) $latestRaw, 0, 10) : null,
            'unsynced' => self::runs($unsynced),
            'vessels' => $vessels,
        ];
    }

    /**
     * Ringkasan ringan status sinkronisasi untuk banner peringatan di halaman Kapal dan Data Sumber.
     *
     * @return array{
     *     start_date: string,
     *     end_date: string,
     *     days: int,
     *     latest_date: ?string,
     *     unsynced_days: int,
     *     unsynced: list<array{from: string, to: string, days: int}>,
     *     quick_sync: ?array{from: string, to: string, days: int, capped: bool}
     * }
     */
    public function unsyncedNotice(Carbon $start, Carbon $end): array
    {
        $startStr = $start->copy()->startOfDay()->toDateString();
        $endStr = $end->copy()->startOfDay()->toDateString();
        $dates = array_map(
            fn (Carbon $date) => $date->toDateString(),
            CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay())->toArray()
        );

        $syncedDates = DB::table('vessel_consumption_daily')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->whereBetween('report_date', [$startStr, $endStr])
            ->distinct()
            ->pluck('report_date')
            ->map(fn ($date) => substr((string) $date, 0, 10))
            ->flip()
            ->all();

        $unsyncedDates = array_values(array_filter($dates, fn ($date) => ! isset($syncedDates[$date])));
        $runs = self::runs($unsyncedDates);

        $latestRaw = DB::table('vessel_consumption_daily')
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->where('report_date', '<=', $endStr)
            ->max('report_date');

        $quickSync = null;
        if ($runs !== []) {
            $lastRun = $runs[array_key_last($runs)];
            $capped = $lastRun['days'] > 30;
            $quickFrom = $capped
                ? Carbon::parse($lastRun['to'], 'Asia/Jakarta')->subDays(29)->toDateString()
                : $lastRun['from'];
            $quickSync = [
                'from' => $quickFrom,
                'to' => $lastRun['to'],
                'days' => $capped ? 30 : $lastRun['days'],
                'capped' => $capped,
            ];
        }

        return [
            'start_date' => $startStr,
            'end_date' => $endStr,
            'days' => count($dates),
            'latest_date' => $latestRaw ? substr((string) $latestRaw, 0, 10) : null,
            'unsynced_days' => count($unsyncedDates),
            'unsynced' => $runs,
            'quick_sync' => $quickSync,
        ];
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
