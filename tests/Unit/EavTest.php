<?php

namespace Tests\Unit;

use App\Services\Eav;
use Tests\TestCase;

class EavTest extends TestCase
{
    public function test_pivot_groups_attributes_by_vessel_and_timestamp(): void
    {
        $rows = [
            ['baseline' => null, 'fieldid' => '75', 'fieldname' => 'DEPARTURE PORT',
                'reportname' => 'ARRIVAL REPORT', 'tanggal' => '2026-09-18T01:50:04Z',
                'value' => 'Semarang', 'vesselid' => 'PNN'],
            ['baseline' => null, 'fieldid' => '144', 'fieldname' => 'ARRIVAL DATE',
                'reportname' => 'ARRIVAL REPORT', 'tanggal' => '2026-09-18T01:50:04Z',
                'value' => '17-09-2026 23:48', 'vesselid' => 'PNN'],
            ['baseline' => null, 'fieldid' => '144', 'fieldname' => 'ARRIVAL DATE',
                'reportname' => 'ARRIVAL REPORT', 'tanggal' => '2026-09-18T01:50:04Z',
                'value' => '17-09-2026 23:48', 'vesselid' => 'PNN'],
            ['baseline' => null, 'fieldid' => '40', 'fieldname' => 'ROB HSD',
                'reportname' => 'ARRIVAL REPORT', 'tanggal' => '2026-09-18T01:50:04Z',
                'value' => '15643', 'vesselid' => 'PNN'],
        ];

        $result = Eav::pivot($rows);

        $this->assertCount(1, $result);
        $this->assertSame('Semarang', $result[0]['DEPARTURE PORT']);
        $this->assertSame('17-09-2026 23:48', $result[0]['ARRIVAL DATE']);
        $this->assertSame('15643', $result[0]['ROB HSD']);
        $this->assertSame('15643', $result[0]['rob hsd']);
    }

    public function test_pivot_passes_flat_rows_through(): void
    {
        $rows = [['vesselid' => 'TST', 'me_mfo' => 5]];

        $this->assertSame($rows, Eav::pivot($rows));
    }
}
