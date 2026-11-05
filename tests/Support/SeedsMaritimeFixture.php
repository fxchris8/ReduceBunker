<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

trait SeedsMaritimeFixture
{
    protected array $fixtureVesselIds = ['FIX', 'FIA', 'FIB', 'HAY', 'RET'];

    protected function clearMaritimeFixtures(): void
    {
        foreach (['voyages', 'voyage_departure_reports', 'vessel_consumption_daily'] as $table) {
            DB::table($table)->whereIn('vessel_id', $this->fixtureVesselIds)->delete();
        }
        DB::table('vessels')->whereIn('vessel_id', $this->fixtureVesselIds)->delete();
    }

    protected function fixtureVessel(string $vesselId, string $vesselName, int $mainPower = 2206): void
    {
        DB::table('vessels')->insert([
            'vessel_id' => $vesselId,
            'vessel_name' => $vesselName,
            'vc_main_power' => $mainPower,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function fixtureVoyage(array $attributes = []): int
    {
        $row = array_merge([
            'source_key' => 'FIX-'.bin2hex(random_bytes(8)),
            'vessel_id' => 'FIX',
            'departure_port' => 'JAKARTA',
            'destination' => 'SURABAYA',
            'departure_at' => '2026-01-01 08:00:00',
            'arrival_at' => '2026-01-03 08:00:00',
            'duration_hours' => 48,
            'distance_nm' => 300,
            'average_speed_knots' => 6.25,
            'total_mfo' => 1000,
            'total_hsd' => 500,
            'rob_mfo' => 10000,
            'rob_hsd' => 20000,
            'source' => 'api',
            'arrival_payload' => '[]',
            'departure_payload' => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes);

        if (is_array($row['arrival_payload'])) {
            $row['arrival_payload'] = json_encode($row['arrival_payload']);
        }
        if (is_array($row['departure_payload'])) {
            $row['departure_payload'] = json_encode($row['departure_payload']);
        }

        return (int) DB::table('voyages')->insertGetId($row);
    }

    protected function fixtureDaily(array $attributes = []): void
    {
        $row = array_merge([
            'report_date' => '2026-01-01',
            'vessel_id' => 'FIX',
            'session_type' => 'sea',
            'me_mfo' => 500,
            'me_hsd' => 0,
            'ae_mfo' => 100,
            'ae_hsd' => 0,
            'boiler_mfo' => 0,
            'boiler_hsd' => 50,
            'genset_consum_hsd' => 0,
            'steam_time' => 24,
            'steam_dist' => 240,
            'duration_manuev' => 0,
            'ae_paralel_duration' => 0,
            'ship_speed' => 10,
            'position' => 'FIXTURE ROUTE',
            'raw_payload' => '{}',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes);

        if (is_array($row['raw_payload'])) {
            $row['raw_payload'] = json_encode($row['raw_payload']);
        }

        DB::table('vessel_consumption_daily')->insert($row);
    }

    protected function fixtureDeparture(array $attributes = []): void
    {
        $row = array_merge([
            'source_key' => 'FIX-departure-'.bin2hex(random_bytes(8)),
            'vessel_id' => 'FIX',
            'destination' => 'SURABAYA',
            'departed_at' => '2026-01-01 08:00:00',
            'payload' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes);

        if (is_array($row['payload'])) {
            $row['payload'] = json_encode($row['payload']);
        }

        DB::table('voyage_departure_reports')->insert($row);
    }
}
