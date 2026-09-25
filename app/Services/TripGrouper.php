<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TripGrouper
{
    /**
     * API hanya memberi satu report per leg: DEPARTURE PORT → DESTINATION.
     * Kapal yang sebenarnya melakukan Jakarta→Surabaya→Balikpapan→Makassar
     * akan muncul sebagai 3 voyage terpisah, sehingga "jumlah perjalanan"
     * sebenarnya jumlah leg dan metrik per rute tidak pernah bisa dipercaya.
     *
     * Leg digabung jadi satu trip bila leg berikutnya untuk kapal yang sama
     * berangkat dari pelabuhan yang sama dengan tujuan leg sebelumnya, dalam
     * jeda yang masuk akal. Batas jeda 72 jam: lebih dari itu dianggap
     * jemput, bukan sambungan rute.
     */
    public const MAX_PORT_GAP_HOURS = 72;

    /**
     * @return array{created: int, updated: int, trips: int, legs: int, unverified: int}
     */
    public function rebuild(): array
    {
        $legs = DB::table('voyages')
            ->whereNotNull('arrival_at')
            ->orderBy('vessel_id')
            ->orderBy('arrival_at')
            ->get();

        if ($legs->isEmpty()) {
            DB::table('trips')->delete();
            DB::table('voyages')->update(['trip_id' => null]);

            return ['created' => 0, 'updated' => 0, 'trips' => 0, 'legs' => 0, 'unverified' => 0];
        }

        $now = now()->toDateTimeString();
        $created = 0;
        $tripCount = 0;

        DB::table('trips')->delete();
        DB::table('voyages')->update(['trip_id' => null]);

        foreach ($legs->groupBy('vessel_id') as $vesselId => $vesselLegs) {
            foreach ($this->chain($vesselLegs) as $chain) {
                // Tanpa keberangkatan yang terverifikasi, tanggal berangkat tidak
                // diketahui. Trip seperti ini akan tampil dengan started_at ==
                // ended_at, dan itu bukan perjalanan — lebih baik ditandai.
                $verified = $chain[0]->departure_at !== null;
                if (! $verified) {
                    continue;
                }
                $tripCount++;
                $tripId = DB::table('trips')->insertGetId([
                    'vessel_id' => $vesselId,
                    'started_at' => $chain[0]->departure_at,
                    'ended_at' => $chain[count($chain) - 1]->arrival_at,
                    'leg_count' => count($chain),
                    'route_chain' => $this->routeChain($chain),
                    'total_nm' => $this->sumOf($chain, 'distance_nm'),
                    'total_mfo' => $this->sumOf($chain, 'total_mfo'),
                    'total_hsd' => $this->sumOf($chain, 'total_hsd'),
                    'at_sea_hours' => $this->sumOf($chain, 'at_sea_hours'),
                    'calendar_hours' => $this->calendarHours($chain),
                    'total_wbt' => $this->maxOf($chain, 'total_wbt'),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $legIds = array_column(array_map(fn ($leg) => (array) $leg, $chain), 'id');
                $created += DB::table('voyages')->whereIn('id', $legIds)->update(['trip_id' => $tripId]);
            }
        }

        $unverified = $legs->whereNull('departure_at')->count();

        return ['created' => $created, 'updated' => 0, 'trips' => $tripCount,
            'legs' => $legs->count(), 'unverified' => $unverified];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $legs
     * @return array<int, array<int, object>>
     */
    private function chain($legs): array
    {
        $chains = [];
        $current = null;
        $previousArrival = null;
        $previousDestination = null;

        foreach ($legs as $leg) {
            $origin = strtoupper(trim((string) $leg->departure_port));
            // Jeda = waktu yang benar-benar di pelabuhan: tiba leg sebelumnya
            // sampai berangkat leg ini. Mengukur sampai arrival leg ini akan
            // ikut menghitung waktu berlayar dan salah memecah trip panjang.
            $portCall = $leg->departure_at ?: $leg->arrival_at;

            $continues = $current !== null
                && $previousDestination !== null
                && $previousDestination === $origin
                && $previousArrival !== null
                && $previousArrival->diffInHours(Carbon::parse($portCall)) <= self::MAX_PORT_GAP_HOURS;

            if ($continues) {
                $current[] = $leg;
            } else {
                if ($current !== null) {
                    $chains[] = $current;
                }
                $current = [$leg];
            }

            $previousArrival = Carbon::parse($leg->arrival_at);
            $previousDestination = strtoupper(trim((string) $leg->destination));
        }

        if ($current !== null) {
            $chains[] = $current;
        }

        return $chains;
    }

    /**
     * Rute tidak boleh memakai array_unique: kapal yang berlayar bolak-balik
     * (A → B → A) tetap punya dua port, dan array_unique akan mengubahnya
     * jadi "A → B" sehingga kehilangan satu leg.
     *
     * @param  array<int, object>  $chain
     */
    private function routeChain(array $chain): string
    {
        $ports = [trim((string) $chain[0]->departure_port)];
        foreach ($chain as $leg) {
            $ports[] = trim((string) $leg->destination);
        }

        return implode(' → ', array_values(array_filter($ports, fn ($port) => $port !== '')));
    }

    /**
     * @param  array<int, object>  $chain
     */
    private function sumOf(array $chain, string $column): ?float
    {
        $values = array_map(fn ($leg) => $leg->$column, $chain);
        $values = array_values(array_filter($values, fn ($value) => $value !== null && (float) $value > 0));

        return $values === [] ? null : round(array_sum(array_map('floatval', $values)), 2);
    }

    /**
     * @param  array<int, object>  $chain
     */
    private function maxOf(array $chain, string $column): ?float
    {
        $values = array_map(fn ($leg) => $leg->$column, $chain);
        $values = array_values(array_filter($values, fn ($value) => $value !== null && (float) $value > 0));

        return $values === [] ? null : (float) max(array_map('floatval', $values));
    }

    /**
     * @param  array<int, object>  $chain
     */
    private function calendarHours(array $chain): ?float
    {
        $start = $chain[0]->departure_at;
        $end = $chain[count($chain) - 1]->arrival_at;
        if (! $start || ! $end) {
            return null;
        }

        return round(Carbon::parse($start)->diffInMinutes(Carbon::parse($end)) / 60, 2);
    }
}
