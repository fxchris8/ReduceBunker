<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class MaritimeAnalysisPageTest extends TestCase
{
    use DatabaseTransactions, SeedsMaritimeFixture;

    private const PERIOD = 'start_date=2026-06-01&end_date=2026-06-30';

    public function test_home_page_filters_only_by_date_and_fleet(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?'.self::PERIOD)->assertOk()
            ->assertDontSee('name="vessel_id"', false)
            ->assertSeeInOrder(['Fleet A · 1 kapal', 'KM FIXTURE A', 'Fleet G · 1 kapal', 'SPIL FIXTURE']);
    }

    public function test_fleet_button_shows_only_that_fleet(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?fleet=G&'.self::PERIOD)->assertOk()
            ->assertSee('SPIL FIXTURE')->assertDontSee('KM FIXTURE A');
    }

    public function test_vessel_without_fleet_is_listed_under_tanpa_fleet(): void
    {
        $this->twoFleets();
        $this->day('FIB', '2026-06-01');

        $this->actingAs($this->user())->get('/report-analysis?'.self::PERIOD)->assertOk()
            ->assertSeeInOrder(['Fleet G · 1 kapal', 'Tanpa fleet · 1 kapal', 'FIB']);
    }

    public function test_fleet_without_sea_reports_in_the_period_says_so(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?fleet=K&'.self::PERIOD)->assertOk()
            ->assertSee('Belum ada laporan di laut untuk fleet ini pada tanggal ini.');
    }

    public function test_unknown_fleet_is_rejected(): void
    {
        $this->actingAs($this->user())->get('/report-analysis?fleet=Z&'.self::PERIOD)->assertSessionHasErrors('fleet');
    }

    public function test_home_rates_show_total_and_mfo_hsd(): void
    {
        $this->twoFleets();

        // Dua laporan default FIX: 650 L (MFO 600, HSD 50), 240 NM, 24 jam.
        $this->actingAs($this->user())->get('/report-analysis?fleet=G&'.self::PERIOD)->assertOk()
            ->assertSee('MFO 2,5 · HSD 0,2')->assertSee('MFO 600 · HSD 50');
    }

    public function test_vessel_with_little_valid_data_is_marked(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->day('FIX', '2026-06-01');
        // BBM mesin utama 0 padahal berlayar: BBM laporan ini tidak sah.
        $this->day('FIX', '2026-06-02', ['me_mfo' => 0, 'me_hsd' => 0]);

        $this->actingAs($this->user())->get('/report-analysis?'.self::PERIOD)->assertOk()->assertSee('data sah 50%');
    }

    public function test_vessel_page_shows_fuel_rates_with_mfo_and_hsd(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSeeInOrder(['BBM per NM', 'MFO 2,5 · HSD 0,2', 'Laporan terakhir'])
            ->assertSeeInOrder(['Rute yang dilayari', 'JAKARTA → SURABAYA', 'MFO 2,5 · HSD 0,2', 'MFO 600 · HSD 50'])
            ->assertSee('2,7 L = 1.300 L ÷ 480,0 NM dari 2 laporan sah');
    }

    public function test_speed_input_estimates_every_route_from_the_normal_point(): void
    {
        $this->fiveDaysAtTenKnots();

        // Normal 10 knot: M/E 500 L per 24 jam, lainnya 150 L. Pada 12 knot: 500/24 x 1,728 = 36,0 + 6,25 = 42,25 L/jam.
        // Satu pelayaran lengkap 5 x 240 = 1.200 NM: 100,0 jam, 4.225 L.
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=12&'.self::PERIOD)->assertOk()
            ->assertSee('Perkiraan pada 12,0 knot')->assertSee('normal 10,0 knot')->assertSee('42 L/jam')
            ->assertSee('1.200 NM → 100,0 jam')->assertSee('4.225')
            // Batas ketepatan hasil uji data selalu menyertai perkiraan.
            ->assertSee('bila titik normal diambil dari bulan lain');
    }

    public function test_speed_far_from_normal_is_warned(): void
    {
        $this->fiveDaysAtTenKnots();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=14&'.self::PERIOD)->assertOk()
            ->assertSee('jauh dari kecepatan normal');
    }

    public function test_route_without_distance_says_so_in_its_result_line(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        // 3 Juni kosong: pelayaran terpotong, jadi rute ini belum punya jarak per pelayaran.
        foreach (['2026-06-01' => 1500, '2026-06-02' => 1260, '2026-06-04' => 1020, '2026-06-05' => 780, '2026-06-06' => 540] as $date => $toGo) {
            $this->day('FIX', $date, ['distance_to_go' => $toGo]);
        }

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=12&'.self::PERIOD)->assertOk()
            ->assertSee('jarak belum ada');
    }

    public function test_not_enough_history_gives_no_estimate(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=12&'.self::PERIOD)->assertOk()
            ->assertSee('Riwayat belum cukup')->assertDontSee('Perkiraan pada 12,0 knot');
    }

    public function test_simulation_rejects_speed_outside_1_to_25(): void
    {
        $this->fiveDaysAtTenKnots();

        foreach (['40', '0', 'cepat'] as $speed) {
            $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed='.$speed.'&'.self::PERIOD)->assertSessionHasErrors('sim_speed');
        }
    }

    public function test_old_route_and_distance_parameters_are_ignored(): void
    {
        $this->fiveDaysAtTenKnots();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=12&sim_nm=300&sim_route=X%7CY&'.self::PERIOD)->assertOk()
            ->assertSee('1.200 NM → 100,0 jam')->assertDontSee('300 NM');
    }

    public function test_vessel_page_has_only_a_date_filter_and_a_way_back(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&fleet=G&'.self::PERIOD)->assertOk()
            ->assertDontSee('<select name="vessel_id"', false)->assertSee('type="hidden" name="vessel_id" value="FIX"', false)
            ->assertSee('← Semua kapal')->assertSee('end_date=2026-06-30&amp;fleet=G', false)->assertSee('Fleet G');
    }

    public function test_route_links_to_its_anomalies(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee(e(route('report.analysis.checks', ['vessel_id' => 'FIX', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30', 'route_key' => 'JAKARTA|SURABAYA'])), false)
            ->assertSee('Lihat anomali rute ini');
    }

    /** Lima laporan berlayar penuh 10 knot pada satu pelayaran lengkap; sisa jarak turun supaya tidak terbaca tersalin. */
    private function fiveDaysAtTenKnots(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        foreach (['2026-06-01' => 1500, '2026-06-02' => 1260, '2026-06-03' => 1020, '2026-06-04' => 780, '2026-06-05' => 540] as $date => $toGo) {
            $this->day('FIX', $date, ['distance_to_go' => $toGo]);
        }
    }

    private function twoFleets(): void
    {
        DB::table('maritime_vessel_fleets')->insert([['vessel_id' => 'FIA', 'fleet' => 'A'], ['vessel_id' => 'FIX', 'fleet' => 'G']]);
        $this->fixtureVessel('FIA', 'KM FIXTURE A');
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        foreach (['FIA', 'FIX'] as $vessel) {
            $this->day($vessel, '2026-06-01');
            $this->day($vessel, '2026-06-02');
        }
    }

    private function day(string $vessel, string $date, array $extra = []): void
    {
        $this->fixtureDaily(array_merge(['vessel_id' => $vessel, 'report_date' => $date,
            'departure' => 'JAKARTA', 'destination' => 'SURABAYA'], $extra));
    }

    private function user(): User
    {
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        return $user;
    }
}
