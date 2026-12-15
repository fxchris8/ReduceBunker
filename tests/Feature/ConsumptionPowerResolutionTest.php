<?php

namespace Tests\Feature;

use App\Http\Controllers\ConsumptionController;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ConsumptionPowerResolutionTest extends TestCase
{
    use DatabaseTransactions;

    private function makeController(): ConsumptionController
    {
        return new class extends ConsumptionController
        {
            /**
             * @return array<string, array{KW: float}>
             */
            public function resolvePowerKw(?string $excelPath = null): array
            {
                return $this->loadVesselPowerKw($excelPath);
            }
        };
    }

    private function authenticatedUser(): User
    {
        $user = new User([
            'name' => 'Admin Consumption',
            'username' => 'adminConsumption',
            'role' => 'admin',
        ]);
        $user->id = 910;

        return $user;
    }

    public function test_prefers_vessels_vc_main_power_over_excel_fallback(): void
    {
        Vessel::updateOrCreate(
            ['vessel_id' => 'HSA'],
            ['vessel_name' => 'HIJAU SAMUDRA', 'vc_main_power' => 11050]
        );
        Vessel::updateOrCreate(
            ['vessel_id' => 'OSA'],
            ['vessel_name' => 'ORIENTAL SAMUDERA', 'vc_main_power' => 2940]
        );

        $power = $this->makeController()->resolvePowerKw();

        $this->assertSame(11050.0, $power['HSA']['KW'] ?? null);
        $this->assertSame(2940.0, $power['OSA']['KW'] ?? null);
    }

    public function test_falls_back_to_new_power_excel_when_db_vc_main_power_is_null_or_zero(): void
    {
        Vessel::updateOrCreate(
            ['vessel_id' => 'ODI'],
            ['vessel_name' => 'ORIENTAL DIAMOND', 'vc_main_power' => null]
        );
        Vessel::updateOrCreate(
            ['vessel_id' => 'OGO'],
            ['vessel_name' => 'ORIENTAL GOLD', 'vc_main_power' => 0]
        );

        $power = $this->makeController()->resolvePowerKw();

        $this->assertSame(22478.0, $power['ODI']['KW'] ?? null);
        $this->assertSame(9991.0, $power['OGO']['KW'] ?? null);
    }

    public function test_reads_kw_column_dynamically_from_excel_header(): void
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'power_test_').'.xlsx';

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['VESSEL ID', 'VESSEL NAME', 'DWT', 'KW'],
            ['ZZ1', 'TEST VESSEL ONE', 5000, 3210],
            ['ZZ2', 'TEST VESSEL TWO', 8000, null],
        ]);
        (new Xlsx($spreadsheet))->save($tempPath);

        try {
            Vessel::whereIn('vessel_id', ['ZZ1', 'ZZ2'])->delete();

            $power = $this->makeController()->resolvePowerKw($tempPath);

            $this->assertSame(3210.0, $power['ZZ1']['KW'] ?? null);
            $this->assertArrayNotHasKey('ZZ2', $power);
        } finally {
            @unlink($tempPath);
        }
    }

    public function test_handles_missing_fallback_excel_file_gracefully(): void
    {
        Vessel::updateOrCreate(
            ['vessel_id' => 'ZZ9'],
            ['vessel_name' => 'DB ONLY VESSEL', 'vc_main_power' => 4200]
        );

        $power = $this->makeController()->resolvePowerKw('/tmp/definitely-missing-power-file.xlsx');

        $this->assertSame(4200.0, $power['ZZ9']['KW'] ?? null);
    }

    public function test_consumption_analysis_uses_db_as_primary_and_excel_as_fallback(): void
    {
        Vessel::updateOrCreate(
            ['vessel_id' => 'HSA'],
            ['vessel_name' => 'HIJAU SAMUDRA', 'vc_main_power' => 11050]
        );
        Vessel::updateOrCreate(
            ['vessel_id' => 'OGO'],
            ['vessel_name' => 'ORIENTAL GOLD', 'vc_main_power' => null]
        );

        Http::fake([
            'http://ramiris.spil.co.id:3021/get-bunker-analysis*' => function ($request) {
                $payload = json_decode($request->body(), true);

                if (($payload['report_id'] ?? null) === '14') {
                    return Http::response(['data' => []], 200);
                }

                return Http::response([
                    'data' => [
                        [
                            'vesselid' => 'HSA',
                            'tanggal' => '2026-12-10 12:00:00',
                            'steam_time' => 24,
                            'daya_me_kw' => 6000,
                            'me_mfo' => 25000,
                            'me_hsd' => 0,
                        ],
                        [
                            'vesselid' => 'OGO',
                            'tanggal' => '2026-12-10 12:00:00',
                            'steam_time' => 24,
                            'daya_me_kw' => 7500,
                            'me_mfo' => 30000,
                            'me_hsd' => 0,
                        ],
                    ],
                ], 200);
            },
        ]);

        $response = $this->actingAs($this->authenticatedUser())
            ->get(route('consumption.index', ['report_date' => '2026-12-10', 'density' => 950]));

        $response->assertOk();

        $report16 = $response->viewData('report16');
        $byVessel = collect($report16)->keyBy(fn (array $row) => $row['Vessel ID']['value'] ?? '');

        $this->assertTrue(is_numeric($byVessel['HSA']['Ideal Consumption Dynamic (L)']['value'] ?? null));
        $this->assertGreaterThan(0, (float) $byVessel['HSA']['Ideal Consumption Dynamic (L)']['value']);

        $this->assertTrue(is_numeric($byVessel['OGO']['Ideal Consumption Dynamic (L)']['value'] ?? null));
        $this->assertGreaterThan(0, (float) $byVessel['OGO']['Ideal Consumption Dynamic (L)']['value']);
    }
}
