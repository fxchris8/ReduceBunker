<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan bisnis dari keempat dokumen laporan maritim.
 * Semua angka memakai data yang sudah lolos validasi (voyage dengan jam
 * keberangkatan & kedatangan yang masuk akal; laporan harian yang ada).
 */
class BusinessInsights
{
    private const MAX_PORT_STAY_HOURS = 24 * 60;
    private const MIN_VOYAGES_FOR_EFFICIENCY = 5;

    /**
     * @param  string|null  $vesselId  Batasi ke satu kapal. Kalau halaman sedang
     *                                menampilkan scope kapal, ringkasan tidak boleh
     *                                diam-diam presenting angka seluruh armada.
     * @return array<string, mixed>
     */
    public function fleet(Carbon $start, Carbon $end, ?string $vesselId = null): array
    {
        $voyages = $this->validVoyages($start, $end, $vesselId);
        $previous = $this->validVoyages($start->copy()->subDays($start->diffInDays($end) + 1), $start->copy()->subDay(), $vesselId);

        return [
            'scope' => $vesselId ? ['type' => 'vessel', 'vessel_id' => $vesselId] : ['type' => 'fleet'],
            'headline' => $this->headline($voyages),
            'routes' => $this->routes($voyages),
            'vessel_routes' => $this->vesselRoutes($voyages),
            'ports' => $this->portStays($voyages),
            'fuel_split' => $this->fuelSplit($start, $end, $vesselId),
            'efficiency' => $vesselId === null ? $this->efficiency($voyages) : [],
            'time_split' => $this->timeSplit($voyages),
            'trend' => $this->trend($voyages, $previous),
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function validVoyages(Carbon $start, Carbon $end, ?string $vesselId = null)
    {
        $end = min($end->copy()->endOfDay(), now());

        $query = DB::table('voyages')
            ->whereNotNull('departure_at')->whereNotNull('arrival_at')->whereNotNull('departure_payload')
            ->where('distance_nm', '>', 0)
            ->where('arrival_at', '>=', $start->copy()->startOfDay()->toDateTimeString())
            ->where('arrival_at', '<=', $end->toDateTimeString())
            ->orderBy('vessel_id')->orderBy('arrival_at');

        if ($vesselId) {
            $query->where('vessel_id', $vesselId);
        }

        return $query->get()
            ->filter(function ($row) {
                $hours = (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600;
                if ($hours <= 0) {
                    return false;
                }
                $speed = (float) $row->distance_nm / $hours;

                // Aturan yang sama dengan MaritimeReportService agar angka manajemen
                // dan angka di halaman tidak berbeda kelompok.
                return $speed >= 1 && $speed <= 25;
            })
            ->values();
    }

    private function headline($voyages): array
    {
        $distance = (float) $voyages->sum('distance_nm');
        $hours = $voyages->sum(function ($row) {
            return (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600;
        });
        $fuel = $voyages->sum(function ($row) {
            return (float) $row->total_mfo + (float) $row->total_hsd;
        });

        return [
            'voyages' => $voyages->count(),
            'total_nm' => round($distance, 1),
            'total_hours' => round($hours, 1),
            'total_fuel_l' => round($fuel),
            'avg_l_per_nm' => $distance > 0 ? round($fuel / $distance, 2) : null,
            'avg_speed_knots' => $hours > 0 ? round($distance / $hours, 1) : null,
        ];
    }

    private function routes($voyages): array
    {
        return $voyages->groupBy(fn ($row) => $row->departure_port.'|'.$row->destination)
            ->map(function ($rows, $key) {
                [$origin, $destination] = explode('|', $key, 2);
                $stats = $this->aggregate($rows);

                return ['origin' => $origin, 'destination' => $destination, ...$stats];
            })
            ->sortByDesc('voyages')->values()->all();
    }

    private function vesselRoutes($voyages): array
    {
        return $voyages->groupBy(fn ($row) => $row->vessel_id.'|'.$row->departure_port.'|'.$row->destination)
            ->map(function ($rows, $key) {
                [$vesselId, $origin, $destination] = explode('|', $key, 3);
                $stats = $this->aggregate($rows);

                return ['vessel_id' => $vesselId, 'origin' => $origin, 'destination' => $destination, ...$stats];
            })
            ->filter(fn ($row) => $row['voyages'] > 0)
            ->sortByDesc('voyages')->values()->all();
    }

    /** @return array{voyages:int,total_nm:float,total_hours:float,avg_hours:float,min_hours:float,max_hours:float,avg_speed_knots:float,avg_l_per_nm:float,total_fuel_l:float} */
    private function aggregate($rows): array
    {
        $hours = $rows->map(fn ($row) => (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600)->all();
        $distance = (float) $rows->sum('distance_nm');
        $fuel = (float) $rows->sum(fn ($row) => (float) $row->total_mfo + (float) $row->total_hsd);
        $totalHours = array_sum($hours);

        return [
            'voyages' => $rows->count(),
            'total_nm' => round($distance, 1),
            'total_hours' => round($totalHours, 1),
            'avg_hours' => round($totalHours / max(1, count($hours)), 1),
            'min_hours' => $hours ? round(min($hours), 1) : 0,
            'max_hours' => $hours ? round(max($hours), 1) : 0,
            'avg_speed_knots' => $totalHours > 0 ? round($distance / $totalHours, 1) : null,
            'avg_l_per_nm' => $distance > 0 ? round($fuel / $distance, 2) : null,
            'total_fuel_l' => round($fuel),
        ];
    }

    /**
     * Lama di pelabuhan = antara tiba di satu pelabuhan dan berangkat lagi.
     * Ini waktu kalender (termasukMU, bongkar muat, menunggu) — bukan jam tambatan saja.
     */
    private function portStays($voyages): array
    {
        $byVessel = $voyages->groupBy('vessel_id');
        $stays = [];
        foreach ($byVessel as $vesselRows) {
            $sorted = $vesselRows->sortBy('arrival_at')->values();
            for ($i = 0; $i < $sorted->count() - 1; $i++) {
                $arrival = $sorted[$i];
                $next = $sorted[$i + 1];
                $hours = (strtotime($next->departure_at) - strtotime($arrival->arrival_at)) / 3600;
                if ($hours > 0 && $hours <= self::MAX_PORT_STAY_HOURS) {
                    $stays[] = ['port' => $arrival->destination, 'hours' => $hours, 'vessel_id' => $arrival->vessel_id];
                }
            }
        }
        if ($stays === []) {
            return [];
        }

        return collect($stays)->groupBy('port')->map(function ($rows, $port) {
            $total = $rows->sum('hours');
            $avg = $rows->avg('hours');

            return ['port' => $port, 'calls' => $rows->count(),
                'total_hours' => round($total, 1),
                'avg_hours' => round($avg, 1), 'avg_days' => round($avg / 24, 1),
                'max_hours' => round($rows->max('hours'), 1)];
        })->sortByDesc('calls')->values()->all();
    }

    private function fuelSplit(Carbon $start, Carbon $end, ?string $vesselId = null): array
    {
        $sum = function (string $session) use ($start, $end, $vesselId) {
            $query = DB::table('vessel_consumption_daily')
                ->where('session_type', $session)
                ->whereBetween('report_date', [$start->toDateString(), $end->toDateString()]);
            if ($vesselId) {
                $query->where('vessel_id', $vesselId);
            }

            return $query->selectRaw('COALESCE(SUM(me_mfo+ae_mfo+boiler_mfo),0) mfo,
                COALESCE(SUM(me_hsd+ae_hsd+boiler_hsd+genset_consum_hsd),0) hsd,
                COUNT(*) reports')->first();
        };

        $sea = $sum('sea');
        $port = $sum('port');
        // Persentase tanpa laporan sama sekali berarti "tidak ada data", bukan nol.
        $pct = fn (float $part, float $whole, int $reports): ?float => $reports > 0 && $whole > 0
            ? round($part / $whole * 100, 1) : null;

        $seaTotal = (float) $sea->mfo + (float) $sea->hsd;
        $portTotal = (float) $port->mfo + (float) $port->hsd;

        return [
            'at_sea' => ['mfo' => round((float) $sea->mfo), 'hsd' => round((float) $sea->hsd),
                'total' => round($seaTotal), 'reports' => (int) $sea->reports],
            'in_port' => ['mfo' => round((float) $port->mfo), 'hsd' => round((float) $port->hsd),
                'total' => round($portTotal), 'reports' => (int) $port->reports],
            'sea_pct' => $pct($seaTotal, $seaTotal + $portTotal, (int) $sea->reports + (int) $port->reports),
        ];
    }

    private function efficiency($voyages): array
    {
        $fleetRate = $this->headline($voyages)['avg_l_per_nm'];
        if ($voyages->isEmpty() || ! $fleetRate) {
            return [];
        }

        return $voyages->groupBy('vessel_id')->map(function ($rows, $vesselId) use ($fleetRate) {
            $stats = $this->aggregate($rows);
            $rate = $stats['avg_l_per_nm'];

            return ['vessel_id' => $vesselId, 'voyages' => $stats['voyages'],
                'l_per_nm' => $rate,
                'vs_fleet_pct' => $rate === null ? null : round(($rate / $fleetRate - 1) * 100, 1)];
        })->filter(fn ($row) => $row['voyages'] >= self::MIN_VOYAGES_FOR_EFFICIENCY && $row['l_per_nm'] !== null)
            ->sortBy('vs_fleet_pct')->values()->all();
    }

    private function timeSplit($voyages): array
    {
        $voyageHours = (float) $voyages->sum(function ($row) {
            return (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600;
        });
        $portStays = $this->portStays($voyages);
        $portHours = (float) collect($portStays)->sum('total_hours');
        $total = $voyageHours + $portHours;

        return [
            'voyage_hours' => round($voyageHours),
            'port_hours' => round($portHours),
            'port_calls' => (int) collect($portStays)->sum('calls'),
            'voyage_pct' => $total > 0 ? round($voyageHours / $total * 100, 1) : null,
            'note' => 'Waktu perjalanan adalah waktu kalender sejak berangkat sampai tiba, jadi sudah mencakup kemungkinan waktu tunggu dan operasi di pelabuhan.',
        ];
    }

    private function trend($current, $previous): array
    {
        $now = $this->headline($current)['avg_l_per_nm'];
        $before = $this->headline($previous)['avg_l_per_nm'];
        $nowCount = $current->count();
        $beforeCount = $previous->count();

        // Bandingkan hanya bila periode sebelumnya cukup terisi. Tanpa ini, satu
        // periode dengan sedikit kapal membuat "turun 29%" yang menyesatkan.
        $comparable = $beforeCount >= max(5, (int) ($nowCount * 0.6));

        return [
            'l_per_nm_now' => $now,
            'l_per_nm_previous' => $before,
            'change_pct' => ($now && $before && $comparable) ? round(($now / $before - 1) * 100, 1) : null,
            'voyages_now' => $nowCount,
            'voyages_previous' => $beforeCount,
            'comparable' => $comparable,
            'note' => $comparable
                ? null
                : 'Periode sebelumnya belum terisi penuh, jadi perbandingan belum bisa dipakai untuk menilai perubahan.',
        ];
    }
}
