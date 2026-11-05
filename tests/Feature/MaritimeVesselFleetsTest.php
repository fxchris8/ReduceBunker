<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MaritimeVesselFleetsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_fleet_list_of_may_2026_is_loaded(): void
    {
        $fleets = DB::table('maritime_vessel_fleets')->pluck('fleet', 'vessel_id');

        $this->assertCount(101, $fleets);
        $this->assertSame(['G', 'G', 'J1', 'J2', 'J2', 'M3', 'A', 'K', 'F'],
            [$fleets['LUZ'], $fleets['PBI'], $fleets['KLE'], $fleets['PGL'], $fleets['THT'], $fleets['MWA'], $fleets['HSJ'], $fleets['PST'], $fleets['ALP']]);
    }
}
