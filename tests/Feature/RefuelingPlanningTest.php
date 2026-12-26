<?php

namespace Tests\Feature;

use App\Models\FuelBaseline;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class RefuelingPlanningTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsMaritimeFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->clearMaritimeFixtures();
    }

    private function regularUser(): User
    {
        $user = new User([
            'name' => 'Staff Planning Test',
            'username' => 'staffPlanningTest',
            'role' => 'user',
        ]);
        $user->id = 921;

        return $user;
    }

    public function test_initial_page_hides_saldo_and_price_inputs(): void
    {
        $response = $this->actingAs($this->regularUser())
            ->get(route('refueling-planning.index'))
            ->assertOk();

        $response->assertSee('name="rob_tanker_mfo"', false)
            ->assertSee('name="rob_tanker_hsd"', false)
            ->assertDontSee('name="harga_mfo"', false)
            ->assertDontSee('name="harga_hsd"', false)
            ->assertDontSee('name="input_saldo_rp"', false);
    }

    public function test_hit_api_validates_required_rob_tanker_without_requiring_price_or_saldo(): void
    {
        $response = $this->actingAs($this->regularUser())
            ->get(route('refueling-planning.index', [
                'hit_api' => 1,
                'report_date' => '2026-12-24',
                'next_week_date' => '2026-12-31',
                'analysis_period' => '6m',
            ]));

        $response->assertSessionHasErrors(['rob_tanker_mfo', 'rob_tanker_hsd'])
            ->assertSessionDoesntHaveErrors(['harga_mfo', 'harga_hsd', 'input_saldo_rp']);
    }

    public function test_hit_api_computes_from_maritime_report_analysis_and_downloads_two_sheet_excel(): void
    {
        // Seed FIX (has Maritime Report Analysis history on SURABAYA -> MAKASSAR)
        // and FIA (no At Sea history -> falls back to fuel_baselines)
        $this->fixtureVessel('FIX', 'KM. FIXTURE MARITIM');
        $this->fixtureVessel('FIA', 'KM. BASELINE FALLBACK');

        $recentDay1 = today('Asia/Jakarta')->subDays(10)->toDateString();
        $recentDay2 = today('Asia/Jakarta')->subDays(9)->toDateString();

        foreach ([$recentDay1, $recentDay2] as $date) {
            $this->fixtureDaily([
                'report_date' => $date,
                'vessel_id' => 'FIX',
                'session_type' => 'sea',
                'departure' => 'SURABAYA',
                'destination' => 'MAKASSAR',
                'me_mfo' => 6000,
                'me_hsd' => 0,
                'ae_mfo' => 0,
                'ae_hsd' => 1200,
                'boiler_mfo' => 0,
                'boiler_hsd' => 0,
                'genset_consum_hsd' => 0,
                'steam_time' => 24,
                'steam_dist' => 240,
                'ship_speed' => 10,
                'rob_mfo' => 40000,
                'rob_hsd' => 15000,
            ]);
        }

        FuelBaseline::updateOrCreate(
            ['vessel_id' => 'FIA'],
            [
                'me_fuel_type' => 'MFO',
                'ae_fuel_type' => 'HSD',
                'static_bl_me' => 240,
                'static_bl_ae' => 50,
                'bl_l_nm' => 24,
                'dynamic_bl_me' => 0,
                'density' => 991,
                'speed' => 10,
                'ss_multiplier_me' => 2,
                'ss_multiplier_ae' => 2,
                'ss_multiplier_me_dynamic' => 2,
            ]
        );

        Http::fake([
            'http://ramiris.spil.co.id:3021/get-data-dvs*' => Http::response([
                'data' => [
                    [
                        'vesselid' => 'FIX',
                        'voyage' => 'V101',
                        'from_port' => 'IDBPN',
                        'sailing_route' => 'IDSUB.IDMAK.IDBPN',
                        'eta' => '25/12/2026 06:00',
                        'etb' => '25/12/2026 08:00',
                        'etd' => '26/12/2026 08:00',
                    ],
                    [
                        'vesselid' => 'FIA',
                        'voyage' => 'V202',
                        'from_port' => 'IDSUB',
                        'sailing_route' => 'IDSUB.IDMAK',
                        'eta' => '25/12/2026 10:00',
                        'etb' => '25/12/2026 12:00',
                        'etd' => '26/12/2026 12:00',
                    ],
                ],
            ]),
            'http://ramiris.spil.co.id:3021/get-bunker-analysis*' => Http::response([
                'data' => [
                    [
                        'vesselid' => 'FIX',
                        'tanggal' => '2026-12-23 12:00:00',
                        'rob_mfo' => 20000,
                        'rob_hsd' => 4000,
                        'distance_to_go' => 120,
                        'departure' => 'BALIKPAPAN',
                        'destination' => 'SURABAYA',
                        'pos' => '',
                    ],
                    [
                        'vesselid' => 'FIA',
                        'tanggal' => '2026-12-23 12:00:00',
                        'rob_mfo' => 10000,
                        'rob_hsd' => 2000,
                        'distance_to_go' => null,
                        'departure' => '',
                        'destination' => '',
                        'pos' => 'SURABAYA',
                    ],
                ],
            ]),
            'http://ramiris.spil.co.id:3021/get-master-route*' => Http::response([
                'data' => [
                    [
                        'loadportname' => 'SURABAYA',
                        'loadport_unportid' => 'IDSUB',
                        'discportname' => 'MAKASSAR',
                        'discport_unportid' => 'IDMAK',
                        'nmile' => 480,
                    ],
                    [
                        'loadportname' => 'MAKASSAR',
                        'loadport_unportid' => 'IDMAK',
                        'discportname' => 'KARIANGAU, BALIKPAPAN',
                        'discport_unportid' => 'IDBPN',
                        'nmile' => 240,
                    ],
                    [
                        'loadportname' => 'KARIANGAU, BALIKPAPAN',
                        'loadport_unportid' => 'IDBPN',
                        'discportname' => 'SURABAYA',
                        'discport_unportid' => 'IDSUB',
                        'nmile' => 480,
                    ],
                ],
            ]),
        ]);

        $user = $this->regularUser();

        $response = $this->actingAs($user)
            ->get(route('refueling-planning.index', [
                'hit_api' => 1,
                'report_date' => '2026-12-24',
                'next_week_date' => '2026-12-31',
                'analysis_period' => '6m',
                'rob_tanker_mfo' => '15',
                'rob_tanker_hsd' => '20',
            ]))
            ->assertOk();

        $response->assertSee('FIX')
            ->assertSee('FIA')
            ->assertSee('Rute + Kapal')
            ->assertSee('Baseline')
            ->assertSee('Download Excel')
            ->assertSee('data-no-loader', false)
            ->assertSee('ME (L/NM)')
            ->assertSee('AE (L/hari)')
            ->assertDontSee('Rekomendasi Strategi Bunkering')
            ->assertDontSee('Saldo tidak mencukupi');

        $downloadResponse = $this->actingAs($user)
            ->post(route('file.refueling.download'))
            ->assertOk();

        $file = $downloadResponse->getFile();
        $this->assertNotNull($file);

        $spreadsheet = IOFactory::load($file->getPathname());
        $this->assertSame(['Ringkasan Planning', 'Detail Per Leg'], $spreadsheet->getSheetNames());

        $summaryRows = $spreadsheet->getSheetByName('Ringkasan Planning')->toArray();
        $this->assertCount(3, $summaryRows); // header + 2 vessels
        $this->assertSame('FIX', $summaryRows[1][0]);
        $this->assertSame('FIA', $summaryRows[2][0]);

        $legRows = $spreadsheet->getSheetByName('Detail Per Leg')->toArray();
        // FIX: 1 current DTG leg + 2 next legs = 3 legs; FIA: 0 current legs (AT PORT) + 1 next leg = 1 leg -> 1 header + 4 rows
        $this->assertCount(5, $legRows);
        $this->assertSame('IDSUB', $legRows[2][5]);
        $this->assertSame('IDMAK', $legRows[2][7]);
        $this->assertSame('IDBPN', $legRows[3][7]);
        $this->assertSame('BALIKPAPAN', $legRows[3][8]);
    }

    public function test_download_without_session_redirects_with_error(): void
    {
        $this->actingAs($this->regularUser())
            ->post(route('file.refueling.download'))
            ->assertRedirect(route('refueling-planning.index'))
            ->assertSessionHas('error');
    }
}
