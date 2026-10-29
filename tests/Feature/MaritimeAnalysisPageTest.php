<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class MaritimeAnalysisPageTest extends TestCase
{
    use DatabaseTransactions, SeedsMaritimeFixture;

    private const PERIOD = 'start_date=2026-06-01&end_date=2026-06-30';

    private const SPRING = 'start_date=2026-03-01&end_date=2026-07-31';

    private const HALF_YEAR = 'start_date=2026-01-01&end_date=2026-06-30';

    /** Payload laporan berisi jam, jarak, dan speed: bila payload terisi, angka ini dibaca dari payload. */
    private const SAILED = ['steam_time' => 24, 'steam_dist' => 240, 'ship_speed' => 10];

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

    public function test_fleet_list_is_reused_until_the_reports_change(): void
    {
        $this->twoFleets();
        $page = fn () => $this->actingAs($this->user())->get('/report-analysis?'.self::PERIOD)->assertOk();
        $page()->assertSee('KM FIXTURE A');

        // Tanpa perubahan data, daftar armada tidak dihitung ulang.
        $fleet = \Mockery::mock(\App\Services\VesselPassages::class.'[fleet]', [app(\App\Services\AtSeaAssessment::class)]);
        $fleet->shouldNotReceive('fleet');
        $this->app->instance(\App\Services\VesselPassages::class, $fleet);
        $page()->assertSee('KM FIXTURE A');
        $this->app->forgetInstance(\App\Services\VesselPassages::class);

        // Laporan baru atau laporan yang diperbarui langsung tampil.
        $this->day('FIB', '2026-06-01');
        $page()->assertSee('Tanpa fleet · 1 kapal');
        DB::table('vessel_consumption_daily')->where('vessel_id', 'FIB')->update(['steam_dist' => 0, 'updated_at' => now()->addMinute()]);
        $page()->assertSee('Tanpa fleet · 1 kapal');
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIB', 'fleet' => 'K', 'created_at' => now(), 'updated_at' => now()]);
        $page()->assertSee('Fleet K · 1 kapal')->assertDontSee('Tanpa fleet');
    }

    public function test_fleet_without_sea_reports_in_the_period_says_so(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?fleet=K&'.self::PERIOD)->assertOk()
            ->assertSee('Fleet ini belum punya laporan At Sea pada tanggal yang dipilih.');
    }

    public function test_unknown_fleet_is_rejected(): void
    {
        $this->actingAs($this->user())->get('/report-analysis?fleet=Z&'.self::PERIOD)->assertSessionHasErrors('fleet');
    }

    public function test_home_shows_me_per_nm_mfo_per_24h_and_hsd_per_day(): void
    {
        $this->twoFleets();

        // Dua laporan default FIX: M/E MFO 500 L, A/E MFO 100 L, boiler HSD 50 L, 240 NM, 24 jam.
        $this->actingAs($this->user())->get('/report-analysis?fleet=G&'.self::PERIOD)->assertOk()
            ->assertSeeInOrder(['BBM M/E per NM (L)', 'MFO per 24 jam layar (L)', 'HSD per hari (L)'])
            ->assertSee('data-rate="me-nm">2,1<', false)->assertSee('data-rate="mfo-24h">600<', false)->assertSee('data-rate="hsd-day">50<', false)
            // Aturan mentor: tidak ada BBM per hari di laut dan tidak ada gabungan MFO + HSD.
            ->assertDontSee('BBM per hari di laut')->assertDontSee('per hari di laut')->assertDontSee('Semua BBM')->assertDontSee('MFO 600 · HSD 50');
    }

    public function test_speed_effect_leaves_out_a_fuel_the_vessel_does_not_burn(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        // Pola PBE: seluruh BBM HSD, tanpa MFO sama sekali.
        foreach (['2026-06-01' => 1500, '2026-06-02' => 1260, '2026-06-03' => 1020, '2026-06-04' => 780, '2026-06-05' => 540] as $date => $toGo) {
            $this->day('FIX', $date, ['distance_to_go' => $toGo, 'me_mfo' => 0, 'ae_mfo' => 0, 'me_hsd' => 500]);
        }

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertDontSee('data-chart="speed-', false)
            ->assertSee('MFO tidak ditampilkan, karena pemakaiannya di rute ini kurang dari 1 L per pelayaran')->assertSee('HSD per pelayaran dan lama pelayaran');
    }

    public function test_fleet_summary_cards_add_up_the_listed_vessels(): void
    {
        $this->twoFleets();

        // FIA dan FIX masing-masing 2 laporan: M/E MFO 4 × 500 L ÷ 4 × 240 NM = 2,1 L/NM; MFO 600 per 24 jam; HSD 50 per hari.
        $this->actingAs($this->user())->get('/report-analysis?'.self::PERIOD)->assertOk()
            ->assertSee('data-summary="vessels">2<', false)->assertSee('data-summary="days">4<', false)
            ->assertSee('data-summary="me-nm">2,1<', false)->assertSee('data-summary="mfo-24h">600<', false)
            ->assertSee('data-summary="hsd-day">50<', false)->assertSee('data-summary="valid">100%<', false)
            // Total di laut: 4 laporan × (500 + 100) L MFO dan 4 × 50 L HSD.
            ->assertSee('data-summary="mfo-total">2.400<', false)->assertSee('data-summary="hsd-total">200<', false);
        $this->get('/report-analysis?fleet=G&'.self::PERIOD)->assertOk()
            ->assertSee('data-summary="vessels">1<', false)->assertSee('data-summary="days">2<', false);
    }

    public function test_fleet_names_vessels_with_low_valid_data(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->day('FIX', '2026-06-01');
        // BBM mesin utama 0 padahal berlayar: BBM laporan ini tidak sah.
        $this->day('FIX', '2026-06-02', ['me_mfo' => 0, 'me_hsd' => 0]);

        $this->actingAs($this->user())->get('/report-analysis?'.self::PERIOD)->assertOk()
            ->assertSee('data-attention="valid"', false)->assertSee('Kurang dari 80% laporan terpakai')
            ->assertSee('title="SPIL FIXTURE · 50% laporan terpakai"', false)->assertSee('>FIX 50%<', false);
    }

    public function test_hsd_main_engine_per_nm_shows_its_hsd_part(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        // Pola PBE: mesin utama memakai HSD, MFO mesin utama 0.
        $this->day('FIX', '2026-06-01', ['me_mfo' => 0, 'me_hsd' => 500]);
        $this->day('FIX', '2026-06-02', ['me_mfo' => 0, 'me_hsd' => 500]);

        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()->getContent();

        $this->assertStringContainsString('data-rate="me-nm">2,1<', $html);
        $this->assertStringContainsString('data-me-split>MFO 0 + HSD 2,08<', $html);
        $this->assertStringContainsString('2,1 L = (0 L MFO + 1.000 L HSD mesin utama) ÷ 480,0 NM dari 2 laporan sah, yaitu MFO 0 + HSD 2,08 L per NM.', $html);
    }

    public function test_vessel_that_never_burns_mfo_is_labelled_and_shows_no_mfo_numbers(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        // Pola MAN: mesin utama dan mesin bantu memakai HSD, MFO selalu 0.
        $this->day('FIX', '2026-06-01', ['me_mfo' => 0, 'ae_mfo' => 0, 'me_hsd' => 500, 'ae_hsd' => 300]);
        $this->day('FIX', '2026-06-02', ['me_mfo' => 0, 'ae_mfo' => 0, 'me_hsd' => 500, 'ae_hsd' => 300]);

        $vessel = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('data-hsd-vessel', false)->assertSee('data-me-split>semua HSD<', false)
            ->assertDontSee('data-rate="mfo-24h"', false)->assertDontSee('MFO per 24 jam layar, rata-rata tiap bulan')
            ->assertDontSee('data-total="mfo"', false)->assertDontSee('Sisa MFO')->getContent();
        $this->assertStringContainsString('data-passage-fuel="mfo"><span class="text-gray-400" title="Kapal HSD: tidak memakai MFO">—</span>', $vessel);

        $fleet = $this->actingAs($this->user())->get('/report-analysis?'.self::PERIOD)->assertOk()->getContent();
        preg_match('#<tr[^>]*>(?:(?!</tr>).)*SPIL FIXTURE(?:(?!</tr>).)*</tr>#s', $fleet, $row);
        $this->assertStringContainsString('Kapal HSD', $row[0]);
        $this->assertStringContainsString('data-me-split>semua HSD<', $row[0]);
        $this->assertStringNotContainsString('data-rate="mfo-24h"', $row[0]);
    }

    public function test_main_engine_per_nm_adds_mfo_and_hsd_and_shows_how_much_of_each(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        // Dua hari mesin utama memakai MFO 500 L, sehari HSD 400 L; 240 NM per hari.
        $this->day('FIX', '2026-06-01', ['distance_to_go' => 720]);
        $this->day('FIX', '2026-06-02', ['distance_to_go' => 480]);
        $this->day('FIX', '2026-06-03', ['distance_to_go' => 240, 'me_mfo' => 0, 'me_hsd' => 400]);

        // (1.000 L MFO + 400 L HSD) ÷ 720 NM = 1,9 L/NM: MFO 1,39 + HSD 0,56.
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSeeInOrder(['data-tile="me_nm"', 'data-rate="me-nm">1,9<', 'data-me-split>MFO 1,39 + HSD 0,56<', 'data-tile="mfo_24h"'], false)
            ->assertSeeInOrder(['Rute yang dilayari', 'JAKARTA → SURABAYA', 'data-rate="me-nm">1,9<', 'MFO 1,39 + HSD 0,56'], false)
            ->assertSee('1,9 L = (1.000 L MFO + 400 L HSD mesin utama) ÷ 720,0 NM dari 3 laporan sah, yaitu MFO 1,39 + HSD 0,56 L per NM.')
            ->assertSee('masuk total di laut dan BBM M/E per NM');
        $fleet = $this->actingAs($this->user())->get('/report-analysis?'.self::PERIOD)->assertOk()
            ->assertSee('data-summary="me-nm">1,9<', false)->assertDontSee('ber-M/E HSD')->getContent();
        // Ringkasan armada dan baris kapal sama-sama menulis rinciannya.
        $this->assertSame(2, substr_count($fleet, 'MFO 1,39 + HSD 0,56'));
    }

    public function test_hsd_per_day_counts_auxiliary_engines_only_and_shows_each_engine(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        // Hari kedua mesin utama ikut memakai HSD 100 L (manuver); HSD itu sudah masuk BBM M/E per NM, jadi tidak ikut HSD per hari.
        $this->day('FIX', '2026-06-01', ['distance_to_go' => 480, 'ae_hsd' => 300, 'boiler_hsd' => 50, 'genset_consum_hsd' => 10]);
        $this->day('FIX', '2026-06-02', ['distance_to_go' => 240, 'me_hsd' => 100, 'ae_hsd' => 200, 'boiler_hsd' => 40]);

        // (360 + 240) ÷ 2 = 300 L per hari = A/E 250 + boiler 45 + genset 5; MFO 600 per 24 jam = M/E 500 + A/E 100.
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSeeInOrder(['data-tile="mfo_24h"', 'data-rate="mfo-24h">600<', 'data-mfo-split>M/E 500 + A/E 100<',
                'data-tile="hsd_day"', 'data-rate="hsd-day">300<', 'data-hsd-split>A/E 250 + boiler 45 + genset 5<'], false)
            ->assertSeeInOrder(['Rute yang dilayari', 'JAKARTA → SURABAYA', 'data-rate="mfo-24h">600<', 'M/E 500 + A/E 100',
                'data-rate="hsd-day">300<', 'A/E 250 + boiler 45 + genset 5'], false)
            ->assertSee('600 L = 1.200 L MFO ÷ 48,0 jam × 24 dari 2 laporan sah, yaitu M/E 500 + A/E 100 L per 24 jam.')
            ->assertSee('300 L = 600 L HSD mesin bantu ÷ 2 laporan (satu laporan dihitung satu hari), yaitu A/E 250 + boiler 45 + genset 5 L per hari.')
            ->assertDontSee('Mesin bantu 2')->assertDontSee('+ M/E 50');
        $fleet = $this->actingAs($this->user())->get('/report-analysis?'.self::PERIOD)->assertOk()
            ->assertSee('data-summary="hsd-day">300<', false)->getContent();
        // Ringkasan armada dan baris kapal sama-sama menulis rinciannya.
        $this->assertSame(2, substr_count($fleet, 'A/E 250 + boiler 45 + genset 5'));
        $this->assertSame(2, substr_count($fleet, 'M/E 500 + A/E 100'));
    }

    public function test_a_rate_from_one_engine_only_says_so(): void
    {
        $this->twoFleets();

        // HSD bawaan hanya boiler 50 L: rinciannya "semua boiler", bukan angka yang sama dengan totalnya.
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('data-hsd-split>semua boiler<', false);
    }

    public function test_vessel_with_little_valid_data_is_marked(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->day('FIX', '2026-06-01');
        // BBM mesin utama 0 padahal berlayar: BBM laporan ini tidak sah.
        $this->day('FIX', '2026-06-02', ['me_mfo' => 0, 'me_hsd' => 0]);

        $this->actingAs($this->user())->get('/report-analysis?'.self::PERIOD)->assertOk()->assertSee('Hanya 50% laporan terpakai');
        $this->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()->assertSee('data-quality="valid"', false)->assertSee('Hanya 50% laporan terpakai');
    }

    public function test_vessel_page_and_routes_show_the_three_numbers_with_their_formulas(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSeeInOrder(['Laporan terakhir', 'data-tile="me_nm"', 'BBM M/E per NM', 'data-rate="me-nm">2,1<', 'data-tile="mfo_24h"', 'MFO per 24 jam layar',
                'data-rate="mfo-24h">600<', 'data-tile="hsd_day"', 'HSD per hari', 'data-rate="hsd-day">50<'], false)
            ->assertSeeInOrder(['Rute yang dilayari', 'JAKARTA → SURABAYA', 'data-rate="me-nm">2,1<', 'data-rate="mfo-24h">600<', 'data-rate="hsd-day">50<'], false)
            ->assertSee('2,1 L = (1.000 L MFO + 0 L HSD mesin utama) ÷ 480,0 NM dari 2 laporan sah, yaitu MFO 2,08 + HSD 0 L per NM.')
            ->assertSee('600 L = 1.200 L MFO ÷ 48,0 jam × 24 dari 2 laporan sah')
            ->assertSee('50 L = 100 L HSD mesin bantu ÷ 2 laporan (satu laporan dihitung satu hari)')
            // Jumlah periode: 2 × 240 NM, MFO 2 × 600 L, HSD 2 × 50 L.
            ->assertSee('data-total="nm">480<', false)->assertSee('data-total="mfo">1.200<', false)->assertSee('data-total="hsd">100<', false)
            ->assertDontSee('BBM per hari di laut')->assertDontSee('MFO 600 · HSD 50')->assertDontSee('Total BBM');
    }

    public function test_a_day_the_main_engine_ran_on_hsd_is_named_and_kept_out_of_the_daily_rates(): void
    {
        $this->fiveDaysAtTenKnots();
        // 6 Juni mesin utama memakai HSD: MFO tinggal mesin bantu 100 L, HSD 480 + 50 L.
        $this->day('FIX', '2026-06-06', ['me_mfo' => 0, 'me_hsd' => 480, 'distance_to_go' => 300]);

        // MFO per 24 jam dari 5 hari biasa (600); HSD per hari hanya mesin bantu, jadi 6 Juni ikut (boiler 50); total di laut tetap memuat 6 Juni.
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('data-rate="mfo-24h">600<', false)->assertSee('data-rate="hsd-day">50<', false)
            ->assertSee('data-total="mfo">3.100<', false)->assertSee('data-total="hsd">780<', false)
            ->assertSee('Mesin utama pakai HSD di 1 laporan')->assertSee('Pada 6 Jun 2026, mesin utama terutama memakai HSD');
    }

    public function test_speed_input_estimates_one_passage_of_the_route_from_its_real_passages(): void
    {
        $this->departureDayThenFiveFullDays();

        // Titik normal dari 5 hari penuh (10 knot): M/E MFO 20,83 L/jam, A/E MFO 4,17 L/jam, boiler HSD 2,08 L/jam.
        // Pelayaran lengkap 1.300 NM dalam 130 jam: MFO 3.250 L, HSD 550 L (hari berangkat memakai HSD 300 L; rumus saja 271 L).
        // Pada 12 knot: 108,3 jam; MFO 3.250 + (40,17 × 108,3 − 25 × 130) = 4.351 L; HSD 550 + 2,08 × (108,3 − 130) = 505 L.
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=12&'.self::PERIOD)->assertOk()
            ->assertSee('Jarak 1.300 NM per pelayaran · kecepatan normal 10,0 knot')->assertDontSee('hari berlayar penuh')
            ->assertDontSee('Perkiraan, bukan hasil ukur')
            ->assertSee('data-sim-result="hours">108,3<', false)->assertSee('21,7 jam lebih cepat')
            ->assertSee('data-sim-result="mfo">4.351<', false)->assertSee('+1.101 L')
            ->assertSee('data-sim-result="hsd">505<', false)->assertSee('−45 L')
            // Simulasi hanya di kartunya; tabel rute tidak lagi punya kolom perkiraan.
            ->assertDontSee('Pada 12,0 knot · perkiraan')
            // Batas ketepatan hasil uji data selalu menyertai perkiraan.
            ->assertSee('kalau titik normal diambil dari bulan lain');
    }

    public function test_normal_passage_takes_the_real_duration_of_the_route(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        // Hari berangkat lambat (50 NM dalam 10 jam), lalu 5 hari penuh 10 knot: 1.250 NM dalam 130 jam, bukan 1.250 ÷ 10 = 125 jam.
        $this->day('FIX', '2026-06-01', ['distance_to_go' => 1550, 'steam_time' => 10, 'steam_dist' => 50, 'ship_speed' => 5, 'me_mfo' => 200, 'ae_mfo' => 50]);
        foreach (['2026-06-02' => 1310, '2026-06-03' => 1070, '2026-06-04' => 830, '2026-06-05' => 590, '2026-06-06' => 350] as $date => $toGo) {
            $this->day('FIX', $date, ['distance_to_go' => $toGo]);
        }

        // Normal = lama nyata 130,0 jam; 12 knot = 130 × 10 ÷ 12 = 108,3 jam.
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('data-sim-result="hours">130,0<', false)->assertSee('nilai tengah pelayaran lengkap rute ini (130,0 jam)');
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=12&'.self::PERIOD)->assertOk()
            ->assertSee('data-sim-result="hours">108,3<', false)->assertSee('21,7 jam lebih cepat');
    }

    public function test_speed_table_gives_one_passage_at_the_normal_speed_and_one_or_two_knots_either_side(): void
    {
        $this->fiveDaysAtTenKnots();

        // 1.200 NM; pada 9 knot 133,3 jam (+13,3), MFO (20,83 × 0,729 + 4,17) × 133,3 = 2.581 L (−419), HSD 2,08 × 133,3 = 278 L (+28).
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('Simulasi kecepatan')->assertSee('data-sim-result="mfo">3.000<', false)->assertSee('kecepatan normal')
            ->assertSee('Satu pelayaran JAKARTA → SURABAYA (1.200 NM). Angka kecil = selisih dari kecepatan normal.')
            ->assertSeeInOrder(['8,0 knot', '9,0 knot', '133,3', '+13,3', '2.581', '−419', '278', '+28', '10,0 knot · normal', '11,0 knot', '12,0 knot']);
    }

    public function test_route_chart_puts_fuel_per_passage_against_its_duration(): void
    {
        $this->fiveDaysAtTenKnots();

        // Pada 11 knot: 109,1 jam (10,9 jam lebih singkat); MFO (20,83 × 1,331 + 4,17) × 109,1 = 3.480 L (+480), HSD 2,08 × 109,1 = 227 L (−23).
        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('MFO per pelayaran dan lama pelayaran')
            // Selisih 1 knot sudah ada di tabel kecepatan, jadi tidak diulang di judul grafik; kata "disetarakan" diganti.
            ->assertDontSee('Lebih cepat 1 knot')->assertDontSee('disetarakan')
            ->assertSee('Pelayaran sungguhan di rute ini (1), dihitung untuk jarak 1.200 NM')
            ->assertSee('Lama pelayaran (jam)')->assertSee('Makin ke kiri, makin cepat pelayarannya.')->assertDontSee('data-speed-tradeoff', false)->getContent();

        // Lima kecepatan tabel di garis perkiraan dan satu pelayaran nyata.
        $this->assertSame(5, substr_count($html, 'data-trip-speed="'));
        $this->assertSame(1, substr_count($html, 'data-passage-dot="'));
    }

    public function test_route_buttons_choose_the_route_and_keep_the_speed(): void
    {
        $this->fiveRoutes();

        // Urutan seperti tabel rute: sama-sama 1 pelayaran, lalu hari di laut terbanyak.
        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('1.440 NM per pelayaran')->getContent();
        preg_match_all('#data-sim-route-chip="([^"]+)" aria-current="(true|false)"#', $html, $chips);
        $this->assertSame(['JAKARTA|SURABAYA', 'SURABAYA|MAKASSAR', 'MAKASSAR|BALIKPAPAN', 'BALIKPAPAN|SAMARINDA'], $chips[1]);
        $this->assertSame(['true', 'false', 'false', 'false'], $chips[2]);
        // Rute kelima ada di daftar "Rute lain".
        preg_match_all('#data-sim-route-option="([^"]+)"#', $html, $options);
        $this->assertSame(['SAMARINDA|BANJARMASIN'], $options[1]);
        // Rute terpilih ada di tombol, jadi daftarnya tidak menampilkan rute lain seolah terpilih.
        $this->assertStringContainsString('<option value="" disabled selected>Rute lain…</option>', $html);

        // 1.200 NM pada 12 knot: 100,0 jam. Tombol kecepatan membawa rutenya, tombol rute membawa kecepatannya.
        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_route=SURABAYA%7CMAKASSAR&sim_speed=12&'.self::PERIOD)->assertOk()
            ->assertSee('1.200 NM per pelayaran')->assertSee('data-sim-result="hours">100,0<', false)->getContent();
        $this->assertMatchesRegularExpression('#data-sim-route-chip="SURABAYA\|MAKASSAR" aria-current="true"#', $html);
        $this->assertMatchesRegularExpression('#href="[^"]*sim_route=SURABAYA%7CMAKASSAR[^"]*"[^>]*data-speed-preset="11"#', $html);
        $this->assertMatchesRegularExpression('#href="[^"]*sim_speed=12[^"]*"[^>]*data-sim-route-chip="JAKARTA\|SURABAYA"#', $html);

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_route=SAMARINDA%7CBANJARMASIN&'.self::PERIOD)->assertOk()
            ->assertSee('480 NM per pelayaran')->assertSee('data-sim-route-option="SAMARINDA|BANJARMASIN" selected', false)
            ->assertDontSee('disabled selected>Rute lain', false);
    }

    public function test_speed_far_from_normal_is_warned(): void
    {
        $this->fiveDaysAtTenKnots();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=14&'.self::PERIOD)->assertOk()
            ->assertSee('terlalu jauh dari kecepatan normal');
    }

    public function test_no_complete_passage_means_no_passage_estimate(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        // 3 Juni kosong: pelayaran terpotong, jadi rute ini belum punya jarak per pelayaran.
        foreach (['2026-06-01' => 1500, '2026-06-02' => 1260, '2026-06-04' => 1020, '2026-06-05' => 780, '2026-06-06' => 540] as $date => $toGo) {
            $this->day('FIX', $date, ['distance_to_go' => $toGo]);
        }

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=12&'.self::PERIOD)->assertOk()
            ->assertSee('Belum ada pelayaran lengkap yang jarak dan BBM-nya sah')->assertDontSee('data-sim-result', false);
    }

    public function test_not_enough_history_gives_no_estimate(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=12&'.self::PERIOD)->assertOk()
            ->assertSee('Simulasi belum bisa dihitung')->assertDontSee('Perkiraan pada 12,0 knot');
    }

    public function test_dates_after_today_cannot_be_picked_and_are_refused_in_indonesian(): void
    {
        $this->fiveDaysAtTenKnots();
        $today = today()->toDateString();

        // Kotak tanggal dibatasi sampai hari ini, di halaman analisis dan Pemeriksaan data.
        $this->assertSame(2, substr_count($this->actingAs($this->user())->get('/report-analysis?'.self::PERIOD)->assertOk()->getContent(), 'max="'.$today.'"'));
        $this->assertSame(2, substr_count($this->actingAs($this->user())->get('/report-analysis/checks?'.self::PERIOD)->assertOk()->getContent(), 'max="'.$today.'"'));
        // Tautan lama atau isian tangan tetap ditolak dengan pesan Indonesia.
        $this->actingAs($this->user())->get('/report-analysis?start_date=2026-06-01&end_date='.today()->addMonth()->toDateString())
            ->assertSessionHasErrors(['end_date' => 'Tanggal tidak boleh setelah hari ini.']);
        $this->actingAs($this->user())->get('/report-analysis?start_date=01-06-2026')
            ->assertSessionHasErrors(['start_date' => 'Tanggal harus berformat tahun-bulan-tanggal.']);
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_route[]=x&'.self::PERIOD)
            ->assertSessionHasErrors(['sim_route' => 'Rute simulasi tidak dikenal. Pilih rute dari tombol rute.']);
    }

    public function test_simulation_rejects_speed_outside_1_to_25(): void
    {
        $this->fiveDaysAtTenKnots();

        foreach (['40', '0', 'cepat'] as $speed) {
            $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed='.$speed.'&'.self::PERIOD)->assertSessionHasErrors('sim_speed');
        }
    }

    public function test_unknown_route_falls_back_to_the_most_sailed_route_and_old_distance_is_ignored(): void
    {
        $this->fiveDaysAtTenKnots();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=12&sim_nm=300&sim_route=X%7CY&'.self::PERIOD)->assertOk()
            ->assertSee('data-sim-route-chip="JAKARTA|SURABAYA" aria-current="true"', false)
            ->assertSee('data-sim-result="hours">100,0<', false)->assertDontSee('300 NM');
    }

    public function test_vessel_page_has_only_a_date_filter_and_a_way_back(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&fleet=G&'.self::PERIOD)->assertOk()
            ->assertDontSee('<select name="vessel_id"', false)->assertSee('type="hidden" name="vessel_id" value="FIX"', false)
            ->assertSee('>Semua kapal</a>', false)->assertSee('end_date=2026-06-30&amp;fleet=G', false)->assertSee('Fleet G');
    }

    public function test_route_links_to_its_anomalies(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee(e(route('report.analysis.checks', ['vessel_id' => 'FIX', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30', 'route_key' => 'JAKARTA|SURABAYA'])), false)
            ->assertSee('Lihat anomali rute ini');
    }

    public function test_fixed_number_pattern_is_only_described_in_the_calculation_notes(): void
    {
        $this->fourMonthsTwoRoutes();

        // M/E MFO 500 L atau 600 L per 24 jam: 21 L/jam yang sama pada 22 dari 42 hari berlayar penuh (52%). Tanpa catatan di kartu; polanya hanya di Cara hitung.
        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::SPRING)->assertOk()
            ->assertDontSee('Angka tetap dari kru')
            ->assertSee('Kru menulis BBM M/E MFO dengan angka tetap 21 L per jam, pada 52% dari 42 laporan berlayar 20–25 jam')->assertDontSee('Tidak diukur')
            // Hanya polanya yang disebut; kesimpulan "bukan hasil ukur" tidak ditulis seolah fakta.
            ->assertSee('Pola angka kru:')->assertDontSee('hitungan kru, bukan hasil ukur')->assertDontSee('Diukur atau dihitung kru')
            ->assertDontSee('Seberapa bisa dipercaya')->assertDontSee('Yang menonjol')->assertDontSee('data-route-bar', false)->getContent();
        $this->assertSame(0, substr_count($html, 'data-tile-note='));
    }

    public function test_route_chart_puts_each_route_against_the_vessel_average(): void
    {
        $this->fourMonthsTwoRoutes();

        // Tiap pelayaran Surabaya → Makassar 2,50 L/NM dan Jakarta → Surabaya 2,08 L/NM: terpisah sempurna, jadi nyata.
        // Rata-rata kapal 23.000 L ÷ 10.080 NM = 2,28 L/NM, jadi Surabaya → Makassar +9,6% dan Jakarta → Surabaya −8,7%.
        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::SPRING)->assertOk()
            ->assertSee('data-route-test="nyata"', false)
            ->assertSeeInOrder(['Bedanya nyata', 'SURABAYA → MAKASSAR', '2,5', 'JAKARTA → SURABAYA', '2,1'], false)
            ->assertSee('naik-turun antar-pelayaran di rute yang sama (p')->assertSee('dibanding rata-rata kapal · 2 rute')->assertSee('Rata-rata kapal 2,3 L/NM')
            ->assertSeeInOrder(['data-route-row="SURABAYA → MAKASSAR"', '4 pelayaran', '+9,6%', '2,5', 'MFO 2,50 + HSD 0',
                'data-route-row="JAKARTA → SURABAYA"', '5 pelayaran', '−8,7%', '2,1', 'MFO 2,08 + HSD 0'], false)->getContent();

        // Skala simetris: selisih terbesar 9,6% × 1,4 dibulatkan ke ±20%, jadi titiknya di 73,91% dan 28,26% lebar grafik.
        $this->assertStringContainsString('left: 73.91%', $html);
        $this->assertStringContainsString('left: 28.26%', $html);
        // Naik-turun antar-pelayaran cukup di keterangan saat kursor diarahkan; titik per pelayaran tidak digambar lagi.
        $this->assertStringContainsString('satu pelayaran terendah 2,5, tertinggi 2,5 L/NM', $html);
        $this->assertStringNotContainsString('data-passage-rate', $html);
        // Grafik yang bisa digeser di layar sempit bisa difokus keyboard; begitu pula tabel per bulan.
        $this->assertMatchesRegularExpression('#<div class="mt-2 overflow-x-auto" tabindex="0" role="region" aria-label="[^"]+">#', $html);
        $this->assertMatchesRegularExpression('#data-view="tabel" hidden tabindex="0" role="region" aria-label="[^"]+"#', $html);
    }

    public function test_route_chart_says_a_difference_is_not_certain_when_passages_vary_as_much(): void
    {
        // Jakarta → Surabaya 2,0 dan 3,0 L/NM, Surabaya → Makassar 2,4 dan 3,4: rute berbeda 16%, tetapi pelayaran di rute yang sama juga berbeda sejauh itu.
        $this->twoRoutesTwoPassages([[480, 720], [576, 816]]);

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::SPRING)->assertOk()
            ->assertSee('data-route-test="belum-terbukti"', false)
            ->assertSee('<strong>SURABAYA → MAKASSAR</strong> paling boros (2,9 L/NM) dan <strong>JAKARTA → SURABAYA</strong> paling hemat (2,5 L/NM). Namun, bedanya belum pasti, karena pelayaran di rute yang sama juga naik-turun sebanyak itu.', false)
            ->assertSeeInOrder(['data-route-row="SURABAYA → MAKASSAR"', '+7,4%', 'data-route-row="JAKARTA → SURABAYA"', '−7,4%'], false);
    }

    public function test_route_chart_calls_routes_within_5_percent_alike(): void
    {
        // Jakarta → Surabaya 2,5 L/NM dan Surabaya → Makassar 2,6 L/NM: berbeda 4%, di bawah 5%.
        $this->twoRoutesTwoPassages([[480, 720], [504, 744]]);

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::SPRING)->assertOk()
            ->assertSee('data-route-test="belum-terbukti"', false)
            ->assertSee('Kedua rute hampir sama, 2,5–2,6 L/NM. Belum ada rute yang jelas lebih boros.')
            ->assertSeeInOrder(['data-route-row="SURABAYA → MAKASSAR"', '+2,0%', 'data-route-row="JAKARTA → SURABAYA"', '−2,0%'], false);
    }

    public function test_route_chart_shows_the_six_most_sailed_routes_it_can_compare(): void
    {
        // Tujuh rute dengan dua pelayaran; Pontianak → Batam paling sedikit hari di laut, jadi tidak masuk grafik. BBM per NM semua sama.
        $this->sevenRoutes();

        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('dibanding rata-rata kapal · 6 rute tersering')
            ->assertSee('Keenam rute hampir sama, sekitar 2,1 L/NM. Belum ada rute yang jelas lebih boros.')
            ->assertDontSee('data-route-row="PONTIANAK → BATAM"', false)->getContent();
        $this->assertSame(6, substr_count($html, 'data-route-row="'));
        $this->assertSame(6, substr_count($html, '>sama<'));
        $this->assertStringNotContainsString('data-route-skipped', $html);
    }

    public function test_route_chart_names_a_more_frequent_route_it_cannot_compare(): void
    {
        // Bitung → Ternate tiga pelayaran 4 jam: paling sering, tetapi terlalu pendek untuk dibandingkan per NM.
        $this->twoRoutesTwoPassages([[480, 720], [576, 816]]);
        foreach (['2026-03-05', '2026-03-25', '2026-04-05'] as $date) {
            $this->day('FIX', $date, ['departure' => 'BITUNG', 'destination' => 'TERNATE', 'steam_time' => 4, 'steam_dist' => 40,
                'me_mfo' => 100, 'distance_to_go' => 40]);
        }

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::SPRING)->assertOk()
            ->assertSee('BITUNG → TERNATE tidak digambar karena belum punya 2 pelayaran ≥ 6 jam dengan BBM dan jarak yang sah.')
            ->assertDontSee('data-route-row="BITUNG → TERNATE"', false)->assertSee('data-route-row="JAKARTA → SURABAYA"', false);
    }

    public function test_monthly_charts_flag_only_months_outside_the_usual_variation(): void
    {
        $this->sixMonthsBusierAtTheSameSpeed();

        // Juni BBM M/E 1,8 kali pada kecepatan yang sama; HSD tetap.
        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()
            ->assertSeeInOrder(['data-tile="me_nm"', 'data-tile-status="signal"', 'data-tile="hsd_day"', 'data-tile-status="calm"', 'Semua bulan dalam kisaran normal'], false)
            ->assertSee('data-month-chart="hsd_day"', false)
            ->assertSee('Kru tidak menulis BBM M/E dengan angka tetap')->assertDontSee('tampak diukur')->getContent();

        preg_match('#data-month-chart="me_nm".*?(?=data-month-chart=)#s', $html, $chart);
        preg_match_all('#data-point="([0-9-]+)"#', $chart[0], $months);
        $this->assertSame(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'], $months[1]);
        $this->assertSame(1, substr_count($chart[0], 'data-signal="atas"'));
        // Keterangan titik BBM M/E per NM menyebut rincian MFO dan HSD bulan itu; titik HSD per hari menyebut mesinnya (di sini hanya boiler).
        $this->assertMatchesRegularExpression('#title="Jun 2026: [0-9,]+ L/NM \(MFO [0-9,]+ \+ HSD 0\)#', $chart[0]);
        preg_match('#data-month-chart="hsd_day".*?(?=data-view="tabel")#s', $html, $hsdChart);
        $this->assertStringContainsString('title="Jun 2026: 50 L (semua boiler)', $hsdChart[0]);
        // Grafik dan angka: nilai tiap bulan tertulis di bawah nama bulannya.
        preg_match_all('#data-month-value="([0-9-]+)">([0-9.,—]+)<#', $chart[0], $values);
        $this->assertSame($months[1], $values[1]);
        // Titik Juni digambar di atas pita kisaran normal, titik Januari di dalamnya.
        preg_match('#data-band style="top: ([0-9.]+)%; height: ([0-9.]+)%#', $chart[0], $band);
        preg_match('#data-point="2026-06"[^>]*style="left: [0-9.]+%; top: ([0-9.]+)%#', $chart[0], $june);
        preg_match('#data-point="2026-01"[^>]*style="left: [0-9.]+%; top: ([0-9.]+)%#', $chart[0], $january);
        $this->assertLessThan((float) $band[1], (float) $june[1]);
        $this->assertGreaterThan((float) $band[1], (float) $january[1]);
        $this->assertLessThan((float) $band[1] + (float) $band[2], (float) $january[1]);
        $this->assertStringContainsString('data-callout>Jun 2026 · 80% lebih boros dari hari lain kapal ini pada kecepatan sama<', $chart[0]);
        // Layar sempit: nama bulan satu huruf supaya dua belas label tidak bertumpuk.
        $this->assertStringContainsString('<span class="max-sm:hidden">Jan</span><span class="sm:hidden">J</span>', $chart[0]);
    }

    public function test_fixed_number_vessel_is_compared_like_any_other_vessel(): void
    {
        $this->sixMonthsWithAJump();

        // BBM M/E ditulis 21 L per jam (angka tetap), Juni 37,5 L per jam: dihitung seperti kapal lain, tanpa catatan tambahan.
        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()
            ->assertSeeInOrder(['data-tile="me_nm"', 'data-tile-status="signal"', 'Jun 2026: 80% lebih boros dari hari lain kapal ini pada kecepatan sama',
                'data-tile="mfo_24h"', 'data-tile-status="signal"', 'data-tile="hsd_day"', 'data-tile-status="calm"'], false)
            ->assertDontSee('Angka tetap dari kru')->assertDontSee('Tidak diukur')->getContent();

        preg_match('#data-month-chart="me_nm".*?(?=data-month-chart=)#s', $html, $chart);
        $this->assertSame(1, substr_count($chart[0], 'data-band'));
        $this->assertSame(1, substr_count($chart[0], 'data-signal="atas"'));
    }

    public function test_months_with_few_reports_are_drawn_with_their_count_and_months_without_any_say_so(): void
    {
        $this->sixMonthsBusierAtTheSameSpeed();
        foreach (['2026-07-01', '2026-07-02'] as $date) {
            $this->day('FIX', $date, ['me_mfo' => 480]);
        }

        // Juli hanya 2 laporan: tetap digambar, dan keterangan titiknya menyebut jumlah laporannya.
        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2025-12-01&end_date=2026-07-31')->assertOk()
            ->assertDontSee('tidak dihitung: perlu sedikitnya')->assertSee('Tidak ada titik untuk Des 2025, karena tidak ada laporan At Sea di bulan itu.')->getContent();
        preg_match('#data-month-chart="hsd_day".*?(?=data-view="tabel")#s', $html, $hsdChart);
        $this->assertMatchesRegularExpression('#data-point="2026-07"[^>]*title="Jul 2026: 50 L \(semua boiler\) · dari 2 laporan#', $hsdChart[0]);
        // Di bawah angka bulannya juga tertulis jumlah laporannya (bulan dengan kurang dari 5 laporan), supaya tidak terbaca sebagai bulan penuh.
        $this->assertMatchesRegularExpression('#data-month-value="2026-07">50</span><span[^>]*data-month-thin>2 laporan<#', $hsdChart[0]);
        $this->assertSame(1, substr_count($hsdChart[0], 'data-month-thin'));
        // Titiknya kosong (bukan bulat penuh) supaya beda dengan bulan yang laporannya cukup.
        $this->assertMatchesRegularExpression('#data-point="2026-07" data-value="[^"]+" data-thin #', $hsdChart[0]);
        $this->assertSame(1, substr_count($hsdChart[0], 'data-thin '));
    }

    public function test_monthly_average_line_is_the_number_on_the_card_and_says_what_it_is(): void
    {
        $this->sixMonthsBusierAtTheSameSpeed();

        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()
            ->assertSee('HSD per hari, rata-rata tiap bulan (L per hari)')->assertSee('MFO per 24 jam layar, rata-rata tiap bulan (L per 24 jam)')
            ->assertDontSee('per hari per bulan')->getContent();

        // Garis rata-rata tiap grafik = angka kartunya (jumlah ÷ jumlah sepanjang periode), bukan rata-rata angka bulanan.
        foreach (['me_nm' => 'me-nm', 'mfo_24h' => 'mfo-24h', 'hsd_day' => 'hsd-day'] as $key => $rate) {
            preg_match('#data-tile="'.$key.'".*?data-rate="'.$rate.'">([0-9.,]+)<#s', $html, $tile);
            preg_match('#data-month-chart="'.$key.'".*?Rata-rata periode ([0-9.,]+) #s', $html, $center);
            $this->assertSame($tile[1], $center[1], $key);
        }
        $this->assertMatchesRegularExpression('#data-center-explain title="Rata-rata periode 50 L = angka di kartu: [0-9.]+ L HSD mesin bantu ÷ [0-9]+ laporan \(satu laporan dihitung satu hari\)\. Titik bulanan memakai rumus yang sama, hanya dari laporan bulan itu\.">#', $html);
    }

    public function test_speed_section_says_how_far_the_data_supports_the_formula(): void
    {
        $this->sixMonthsWithAJump();

        // Kecepatan laporan 9–11 knot, BBM per jam tetap dalam sebulan: eksponen data 0.
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()
            ->assertSee('data-speed-data', false)->assertSee('BBM M/E per jam hampir tidak ikut kecepatan yang ditulis (eksponen 0,00');
    }

    public function test_speed_section_shows_the_share_of_sailing_hours_per_knot(): void
    {
        $this->sixMonthsWithAJump();

        // Tiap bulan 1 hari 9 knot, 2 hari 10 knot, 2 hari 11 knot, 24 jam per hari: 20%, 40%, 40%. Kecepatan dibulatkan ke knot terdekat.
        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()
            ->assertSee('data-speed-share', false)->assertSee('Kecepatan berlayar')
            ->assertSee('Kapal paling sering berlayar di 9,50–10,49 dan 10,50–11,49 knot, yaitu masing-masing 40% dari jam layar.')->getContent();
        // Label kolom memakai batas bawah dan atas, jadi 9,9 knot jelas masuk 9,50–10,49.
        $this->assertStringContainsString('>8,50–9,49<', $html);
        preg_match_all('#data-speed-bin="([^"]+)" data-share="([0-9]+)"#', $html, $bins);
        $this->assertSame([['9', '10', '11'], ['20', '40', '40']], [$bins[1], $bins[2]]);
        // Garis kecepatan normal simulasi (10,0 knot) di tengah kolom 10 knot: kolom kedua dari tiga = 50%.
        $this->assertMatchesRegularExpression('#data-speed-normal[^>]*style="left: 50%#', $html);
        $this->assertMatchesRegularExpression('#data-speed-normal-label[^>]*>normal 10,0 knot<#', $html);
        // Histogram: batang selebar rentangnya (tanpa celah), jadi garis 10,0 knot ada di dalam batang 9,50–10,49, bukan di celah putih.
        $this->assertSame(3, substr_count($html, 'data-speed-bar class="absolute inset-x-0 bottom-0'));
        // Nilai tengah (10 knot) dipakai; rata-rata hari yang sama (9, 10, 10, 11, 11 → 10,2) disebut di Cara hitung.
        $this->assertStringContainsString('nilai tengah (median) speed dari 30 laporan berlayar 20–25 jam', $html);
        $this->assertStringContainsString('Rata-ratanya 10,20 knot', $html);
        $this->assertStringContainsString('jadi 10,0 knot jatuh di batang 9,50–10,49.', $html);
    }

    public function test_reefer_section_shows_the_hsd_added_per_reefer_when_it_is_real(): void
    {
        $this->sixMonthsWithAJump(fn (int $i) => ['total_rf' => $i % 6, 'ae_hsd' => 50 + 40 * ($i % 6)]);

        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()
            ->assertSee('data-reefer', false)->assertSee('data-reefer-slope>+40 L<', false)->assertSee('HSD A/E per hari untuk setiap reefer tambahan')
            ->assertSee('HSD A/E per hari menurut jumlah reefer, laporan berlayar 20–25 jam (L)')->getContent();

        // Titik grafik HSD menyebut reefer yang dibawa bulan itu: Januari 0–4 reefer, Juni 1–5 reefer.
        preg_match('#data-month-chart="hsd_day".*?(?=data-view="tabel")#s', $html, $hsd);
        $this->assertMatchesRegularExpression('#data-point="2026-01"[^>]*title="[^"]* · reefer rata-rata 2, paling banyak 4"#', $hsd[0]);
        $this->assertMatchesRegularExpression('#data-point="2026-06"[^>]*title="[^"]* · reefer rata-rata 3, paling banyak 5"#', $hsd[0]);

        // Satu titik per laporan; garis gelap = rata-rata HSD A/E tiap kelompok 5 reefer: 0 reefer 50 L; 1–5 reefer 90, 130, 170, 210, 250 L → 170 L.
        $this->assertSame(30, substr_count($html, 'data-reefer-point'));
        // Sumbu HSD mulai dari dekat nilai terkecil (50 L), bukan 0, supaya sebaran titik terlihat.
        preg_match_all('#data-reefer-ytick="([0-9.]+)"#', $html, $ticks);
        $this->assertSame(['50', '100', '150', '200', '250'], $ticks[1]);
        preg_match_all('#data-reefer-bin="([^"]+)" data-mean="([0-9]+)"#', $html, $bins);
        $this->assertSame([['0', '1–5'], ['50', '170']], [$bins[1], $bins[2]]);
        // Laporan lama tanpa isian A/E.
        $this->assertStringContainsString('A/E tidak tertulis: 30 laporan', $html);
    }

    public function test_reefer_scatter_shows_without_a_headline_when_the_effect_is_not_proven(): void
    {
        $this->sixMonthsWithAJump(fn (int $i) => ['total_rf' => $i % 6, 'ae_hsd' => 300]);

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()
            ->assertSee('data-reefer-chart', false)->assertDontSee('data-reefer-slope', false)->assertDontSee('belum terbukti');
    }

    public function test_reefer_section_without_reefers_shows_the_auxiliary_engines_running(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $payload = fn (int $ae, float $parallel) => ['steam_time' => 24, 'steam_dist' => 240, 'ship_speed' => 10, 'me_mfo' => 500, 'me_hsd' => 0,
            'ae' => $ae, 'ae_pararel_duration' => $parallel];
        foreach ([[2, 6], [2, 7], [2, 8], [1, 0], [1, 0]] as $i => [$ae, $parallel]) {
            $this->day('FIX', sprintf('2026-06-%02d', $i + 1), ['ae_hsd' => 240, 'distance_to_go' => 1200 - 240 * $i, 'raw_payload' => $payload($ae, $parallel)]);
        }

        // Tanpa reefer, sebaran tidak bisa menunjukkan pengaruh reefer; yang tetap berguna: HSD A/E per hari dan A/E yang jalan.
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('data-reefer', false)->assertDontSee('data-reefer-chart', false)->assertSee('Kapal tidak membawa reefer pada periode ini')
            ->assertSeeText('HSD A/E rata-rata 240 L per hari, dari 5 laporan berlayar 20–25 jam.')
            ->assertSee('2 A/E paralel: 3 laporan, rata-rata 7,0 jam paralel')->assertSee('1 A/E: 2 laporan')
            // Tanpa reefer sama sekali: bukan "paling banyak 0 reefer".
            ->assertSeeText('Kapal tidak membawa reefer pada periode ini.')->assertDontSee('paling banyak <strong class="font-semibold">0 reefer', false)->assertDontSee('biasanya 2 A/E')
            // Kartu persentil 95 tidak muncul: semuanya 0 reefer.
            ->assertDontSee('data-ae-p95', false)->assertDontSee('Paling banyak 0 reefer');
    }

    public function test_reefer_section_answers_the_most_reefers_with_one_and_two_ae(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $payload = fn (int $ae, float $parallel) => ['steam_time' => 24, 'steam_dist' => 240, 'ship_speed' => 10, 'me_mfo' => 500, 'me_hsd' => 0,
            'ae' => $ae, 'ae_pararel_duration' => $parallel];
        foreach ([[0, 1, 0], [4, 1, 0], [8, 1, 0], [12, 1, 0], [13, 2, 10], [18, 2, 24], [19, 2, 22]] as $i => [$reefers, $ae, $parallel]) {
            $this->day('FIX', sprintf('2026-06-%02d', $i + 1), ['total_rf' => $reefers, 'ae_hsd' => 200 + 10 * $reefers, 'distance_to_go' => 2000 - 240 * $i,
                'raw_payload' => $payload($ae, $parallel)]);
        }

        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            // Fakta saja, tanpa "biasanya".
            ->assertSeeText('Dengan 1 A/E, kapal paling banyak membawa 12 reefer (4 Jun 2026). Dengan 2 A/E paralel, paling banyak 19 reefer (7 Jun 2026).')
            ->assertSee('Jumlah reefer per laporan, menurut A/E yang jalan')->assertSee('Setiap titik adalah laporan satu hari. Makin ke kanan, makin banyak reefer yang dibawa.')->getContent();

        // Dua jalur titik: satu titik per laporan; titik paling kanan tiap jalur diberi label.
        preg_match_all('#data-ae-dot="([12])" data-x="([0-9]+)"#', $html, $dots);
        $this->assertSame([['1', '1', '1', '1', '2', '2', '2'], ['0', '4', '8', '12', '13', '18', '19']], [$dots[1], $dots[2]]);
        $this->assertMatchesRegularExpression('#data-ae-max[^>]*>Paling banyak tanpa paralel: 12 reefer \(4 Jun 2026\)<#', $html);
        $this->assertMatchesRegularExpression('#data-ae-max2[^>]*>Paling banyak saat paralel: 19 reefer \(7 Jun 2026\)<#', $html);
        preg_match('#data-reefer>.*?</section>#s', $html, $section);
        $this->assertStringNotContainsString('biasanya', $section[0]);
    }

    public function test_ae_section_compares_hsd_per_day_of_one_and_two_ae(): void
    {
        $this->oneAeInJanuaryTwoAeInMarch();

        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()
            ->assertSee('HSD A/E per hari (laporan 20–25 jam): 1 A/E dibanding 2 A/E paralel')
            ->assertSee('data-hsd-day-scope>(semua laporan di laut)<', false)
            ->assertSeeText('Dengan 1 A/E, kapal paling banyak membawa 5 reefer (30 Jan 2026). Dengan 2 A/E paralel, paling banyak 10 reefer (30 Mar 2026).')->getContent();

        // Rata-rata per hari: 1 A/E (500 + 20 × reefer, 0–5 reefer) = 550 L; 2 A/E paralel 24 jam = 950 L.
        preg_match_all('#data-ae-bar="([12])" data-mean="([0-9]+)" data-reports="([0-9]+)"#', $html, $bars);
        $this->assertSame([['1', '2'], ['550', '950'], ['30', '30']], [$bars[1], $bars[2], $bars[3]]);
        // Per reefer = HSD A/E ÷ reefer pada laporan yang membawa reefer: 14.000 L ÷ 75 = 187 L; 24.000 L ÷ 150 = 160 L. Tidak pernah negatif.
        $this->assertMatchesRegularExpression('#data-ae-per-reefer="1">187 L per reefer \(HSD A/E ÷ rata-rata 3,0 reefer\)<#', $html);
        $this->assertMatchesRegularExpression('#data-ae-per-reefer="2">160 L per reefer \(HSD A/E ÷ rata-rata 6,0 reefer\)<#', $html);
        $this->assertStringContainsString('30 laporan · paralel rata-rata 24,0 jam', $html);
        // Hari paralel 24 jam dengan reefer 5 atau kurang (0, 2, 4; 15 hari, rata-rata 920 L) dibanding hari 1 A/E di kelompok reefer yang sama:
        // 0 reefer 500 L, 1–5 reefer 560 L, jadi pembanding rata-rata 540 L, +380 L per hari, 15 hari = 5.700 L.
        preg_match('#data-ae-extra="lebih".*?</div>#s', $html, $extra);
        $this->assertStringContainsString('2 A/E menghabiskan 380 L HSD lebih banyak per hari', $extra[0]);
        $this->assertStringContainsString('Dalam 15 hari, kapal menggunakan 2 A/E secara bersamaan selama minimal 20 jam saat membawa 0–4 reefer. Sebagai perbandingan, kapal pernah membawa 5 reefer hanya dengan 1 A/E.', $extra[0]);
        $this->assertStringContainsString('Selisih: 380 L lebih banyak per hari saat 2 A/E digunakan, total ±5.700 L dalam 15 hari.', $extra[0]);
        $this->assertStringContainsString('2 A/E: 920 L HSD per hari', $extra[0]);
        $this->assertStringContainsString('1 A/E, jumlah reefer relatif sama: 540 L HSD per hari', $extra[0]);
        $this->assertStringNotContainsString('tidak dihitung', $extra[0]);
        $this->assertStringNotContainsString('tiap 1 reefer', $html);
    }

    public function test_ae_section_gives_the_reefers_carried_on_95_percent_of_reports(): void
    {
        $this->oneAeInJanuaryTwoAeInMarch();

        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()->getContent();

        // 1 A/E: 31 laporan berisi 0–5 reefer → persentil 95 = 5; 2 A/E: 30 laporan 0, 2, …, 10 reefer → 10.
        preg_match_all('#data-ae-p95-value>([0-9]+)<#', $html, $values);
        $this->assertSame(['5', '10'], $values[1]);
        $this->assertStringContainsString('Dari 31 laporan, 95% membawa 5 reefer atau kurang. Muatan terbanyak 5 reefer.', $html);
        $this->assertStringContainsString('kapasitas A/E tidak dihitung di sini', $html);
        $this->assertStringNotContainsString('Batas Beban Normal', $html);
    }

    public function test_ae_section_leaves_out_reefer_typos_and_never_says_zero_reefers(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        foreach (range(1, 25) as $day) {
            $this->day('FIX', sprintf('2026-06-%02d', $day), ['total_rf' => $day % 4, 'ae_hsd' => 702, 'ae_mfo' => 0,
                'raw_payload' => ['ae' => 1, 'ae_pararel_duration' => 0] + self::SAILED]);
        }
        // Pola PAH: satu laporan 166 reefer, laporan lain paling banyak 3. Pola OSA: 2 A/E tanpa reefer.
        $this->day('FIX', '2026-06-26', ['total_rf' => 166, 'ae_hsd' => 702, 'ae_mfo' => 0, 'raw_payload' => ['ae' => 1, 'ae_pararel_duration' => 0] + self::SAILED]);
        $this->day('FIX', '2026-06-27', ['total_rf' => 0, 'ae_hsd' => 720, 'ae_mfo' => 0, 'raw_payload' => ['ae' => 2, 'ae_pararel_duration' => 3] + self::SAILED]);

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSeeText('Dengan 1 A/E, kapal paling banyak membawa 3 reefer (23 Jun 2026). Dengan 2 A/E paralel, kapal tidak pernah membawa reefer.')
            ->assertSeeText('Jumlah reefer yang janggal tidak dipakai: 166 reefer (26 Jun 2026). Angka ini jauh di atas semua laporan lain kapal ini.')
            ->assertSee('data-ae-per-reefer="2">tidak membawa reefer<', false)
            ->assertDontSee('data-ae-max2', false);
    }

    public function test_ae_section_does_not_compare_hsd_when_the_auxiliary_engines_mainly_burn_mfo(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        // Pola KLE: A/E memakai MFO 1.900 L, HSD hanya 100 L per hari.
        foreach (range(1, 6) as $day) {
            $this->day('FIX', sprintf('2026-06-%02d', $day), ['total_rf' => 0, 'ae_hsd' => 100, 'ae_mfo' => 1900,
                'raw_payload' => ['ae' => $day % 2 + 1, 'ae_pararel_duration' => 24 * ($day % 2)] + self::SAILED]);
        }

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('Perbandingan 1 A/E dan 2 A/E tidak ditampilkan. A/E kapal ini juga memakai MFO (95% dari BBM A/E di laporan berlayar 20–25 jam), jadi HSD saja tidak mewakili pemakaian A/E.')
            ->assertDontSee('data-ae-fuel', false);
    }

    public function test_charts_name_both_axes_with_their_units(): void
    {
        $this->sixMonthsWithAJump(fn (int $i) => ['total_rf' => $i % 6, 'ae_hsd' => 50 + 40 * ($i % 6), 'ae_mfo' => 0, 'raw_payload' => ['ae' => $i % 2 + 1, 'ae_pararel_duration' => 12 * ($i % 2), 'steam_time' => 24,
            'steam_dist' => 24 * [10, 11, 9, 10, 11][$i % 5], 'ship_speed' => [10, 11, 9, 10, 11][$i % 5]]]);

        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()->getContent();

        preg_match_all('#data-axis="([a-z0-9_-]+)"[^>]*>([^<]+)<#', $html, $axes);
        $expected = ['me_nm-y' => 'L/NM', 'me_nm-x' => 'Bulan', 'mfo_24h-y' => 'L per 24 jam', 'mfo_24h-x' => 'Bulan', 'hsd_day-y' => 'L per hari', 'hsd_day-x' => 'Bulan',
            'reefer-y' => 'HSD A/E (L per hari)', 'reefer-x' => 'Jumlah reefer per laporan', 'lanes-x' => 'Jumlah reefer per laporan',
            'speed-y' => 'Persen jam layar', 'speed-x' => 'Kecepatan (knot, dibulatkan ke knot terdekat)',
            'aefuel-x' => 'HSD A/E per hari (L)'];
        $this->assertEquals($expected, array_intersect_key(array_combine($axes[1], $axes[2]), $expected));
    }

    public function test_trip_and_route_charts_name_both_axes(): void
    {
        $this->sevenRoutes();

        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()->getContent();

        preg_match_all('#data-axis="([a-z0-9_-]+)"[^>]*>([^<]+)<#', $html, $axes);
        $titles = array_combine($axes[1], $axes[2]);
        $this->assertSame(['MFO per pelayaran (L)', 'Lama pelayaran (jam)'], [$titles['trip-y'] ?? null, $titles['trip-x'] ?? null]);
        $this->assertSame(['Rute', 'Selisih BBM M/E per NM dari rata-rata kapal (%)'], [$titles['route-y'] ?? null, $titles['route-x'] ?? null]);
    }

    public function test_returning_to_the_analysis_menu_reopens_the_last_vessel_and_dates(): void
    {
        $this->fiveDaysAtTenKnots();
        $query = 'vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30&sim_speed=11';
        $this->actingAs($this->user())->get('/report-analysis?'.$query)->assertOk();

        // Menu samping dan tab "Kapal" membuka URL tanpa parameter: kembali ke kapal, tanggal, dan simulasi terakhir.
        $this->get('/report-analysis')->assertRedirect('/report-analysis?'.$query);
        $this->get('/report-analysis?'.$query)->assertOk();
        // Pilihan yang ditolak (kapal tidak dikenal) tidak menggantikan yang terakhir.
        $this->get('/report-analysis?vessel_id=NOPE');
        $this->get('/report-analysis')->assertRedirect('/report-analysis?'.$query);
    }

    public function test_a_remembered_choice_that_no_longer_works_falls_back_to_the_default_page(): void
    {
        $this->fiveDaysAtTenKnots();
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk();
        DB::table('vessel_consumption_daily')->where('vessel_id', 'FIX')->delete();
        DB::table('vessels')->where('vessel_id', 'FIX')->delete();

        // Dibuka ulang sekali; bila gagal, pilihan itu dilupakan sehingga menu berikutnya membuka halaman awal, bukan pesan galat terus-menerus.
        $this->get('/report-analysis')->assertRedirect();
        $this->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertSessionHasErrors('vessel_id');
        $this->get('/report-analysis')->assertOk()->assertSee('Semua kapal');
    }

    public function test_vessel_page_without_enough_data_says_so_instead_of_comparing(): void
    {
        $this->twoFleets();

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('laporan berlayar 20–25 jam baru 2 (perlu 20)')
            ->assertSee('data-tile-status="few"', false)->assertSee('Belum cukup bulan untuk dibandingkan')
            ->assertSee('data-route-test="kurang"', false)->assertSee('Rute belum bisa dibandingkan. Perlu sedikitnya 2 rute yang masing-masing punya 2 pelayaran ≥ 6 jam dengan BBM dan jarak yang sah.')
            ->assertDontSee('data-point=', false)->assertDontSee('data-reefer', false)->assertDontSee('Yang menonjol');
    }

    public function test_route_table_gives_mfo_and_hsd_of_one_passage_and_mfo_24h_is_not_an_estimate(): void
    {
        $this->fiveDaysAtTenKnots();
        $this->day('FIX', '2026-06-06', ['session_type' => 'port']);

        // Lima hari × (M/E 500 + A/E 100) L MFO = 3.000 L; boiler HSD 5 × 50 = 250 L.
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('Satu pelayaran · nilai tengah')
            ->assertSee('data-passage-fuel="mfo">3.000<', false)->assertSee('data-passage-fuel="hsd">250<', false)
            ->assertSee('MFO yang terpakai per 24 jam berlayar');
    }

    public function test_fleet_lists_vessels_to_check_with_their_signs_in_the_table(): void
    {
        $this->sixMonthsWithAJump();

        // Kapal yang BBM M/E-nya ditulis dengan angka tetap dihitung seperti kapal lain: lonjakan Juni masuk kartu boros, tanpa kartu atau tanda angka tetap.
        $this->actingAs($this->user())->get('/report-analysis?'.self::HALF_YEAR)->assertOk()
            ->assertDontSee('data-attention="patterns"', false)->assertSee('data-attention="changes"', false)
            ->assertDontSee('data-attention="valid"', false)
            ->assertDontSee('data-pattern=', false)->assertDontSee('Angka tetap dari kru')
            ->assertSee('BBM M/E per NM 80% lebih boros (Jun 2026)')
            ->assertDontSee('Tidak diukur')->assertDontSee('Kru mengganti hitungan')->assertDontSee('▲')
            ->assertSee('data-issues="change"', false)->assertDontSee('data-issue-filter="pattern"', false)
            ->assertDontSee('Rinciannya ada di bawah nama kapal');
    }

    public function test_fleet_shows_vessels_that_burn_more_at_the_same_speed_with_what_it_means(): void
    {
        $this->sixMonthsBusierAtTheSameSpeed();

        $this->actingAs($this->user())->get('/report-analysis?'.self::HALF_YEAR)->assertOk()
            ->assertSee('data-attention="changes"', false)->assertSee('Lebih boros atau hemat dari hari lain kapal itu pada kecepatan sama')
            ->assertSee('>FIX +80%<', false)->assertSee('BBM M/E per NM 80% lebih boros (Jun 2026)')
            ->assertSee('data-issues="change"', false)->assertDontSee('data-attention="patterns"', false);
    }

    public function test_monthly_signal_says_what_it_means_at_the_same_speed(): void
    {
        $this->sixMonthsBusierAtTheSameSpeed();

        // Juni: BBM M/E 1,8 kali pada kecepatan yang sama; MFO per 24 jam ikut A/E 100 L, jadi nilai tengah beda hariannya +66%.
        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()
            ->assertSeeInOrder(['data-tile="me_nm"', 'Jun 2026: 80% lebih boros dari hari lain kapal ini pada kecepatan sama', 'data-tile="mfo_24h"',
                'Jun 2026: 66% lebih boros dari hari lain kapal ini pada kecepatan sama', 'data-tile="hsd_day"', 'Semua bulan dalam kisaran normal'], false)
            ->assertSee('Juni 2026: 80% lebih boros dari hari lain kapal ini pada kecepatan sama.')->getContent();
        $this->assertStringContainsString('data-callout>Jun 2026 · 80% lebih boros dari hari lain kapal ini pada kecepatan sama<', $html);
    }

    public function test_pages_keep_mfo_and_hsd_apart_as_the_mentor_asked(): void
    {
        $this->fiveDaysAtTenKnots();
        $this->day('FIX', '2026-06-06', ['session_type' => 'port']);

        // Aturan mentor: BBM per NM hanya M/E MFO, per 24 jam hanya MFO, HSD per hari; tanpa gabungan dan tanpa BBM per hari di laut.
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&'.self::PERIOD)->assertOk()
            ->assertSee('data-passage-fuel="mfo">3.000<', false)->assertSee('data-passage-fuel="hsd">250<', false)
            ->assertDontSee('Semua BBM')->assertDontSee('per hari di laut')->assertDontSee('Total BBM')->assertDontSee('data-passage-fuel="total"', false);
        $this->get('/report-analysis?'.self::PERIOD)->assertOk()
            ->assertDontSee('Semua BBM')->assertDontSee('per hari di laut')->assertDontSee('data-rate="all-', false);
    }

    public function test_pages_draw_their_charts_without_a_chart_library(): void
    {
        $this->sixMonthsWithAJump();

        $this->actingAs($this->user())->get('/report-analysis?'.self::HALF_YEAR)->assertOk()->assertDontSee('chart.js', false);
        $this->get('/report-analysis?vessel_id=FIX&'.self::HALF_YEAR)->assertOk()->assertDontSee('chart.js', false)->assertSee('data-sparkline', false);
    }

    public function test_speed_presets_are_the_normal_speed_and_one_or_two_knots_either_side(): void
    {
        $this->fiveDaysAtTenKnots();

        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=12&'.self::PERIOD)->assertOk()->getContent();

        preg_match_all('#data-speed-preset="([0-9.]+)"#', $html, $presets);
        $this->assertSame(['8', '9', '10', '11', '12'], $presets[1]);
        $this->assertMatchesRegularExpression('#data-speed-preset="12" aria-current="true"#', $html);
        $this->assertMatchesRegularExpression('#data-speed-preset="10" aria-current="false"#', $html);
    }

    public function test_speed_presets_compute_exactly_the_speed_they_show(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        foreach (['2026-06-01' => 1500, '2026-06-02' => 1260, '2026-06-03' => 1020, '2026-06-04' => 780, '2026-06-05' => 540] as $date => $toGo) {
            $this->day('FIX', $date, ['distance_to_go' => $toGo, 'ship_speed' => 10.05, 'steam_dist' => 241.2]);
        }

        $html = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&sim_speed=9.1&'.self::PERIOD)->assertOk()->getContent();

        // Normal 10,05 knot: tombol lain dibulatkan ke 0,1 knot, jadi kecepatan yang tertulis sama dengan yang dihitung.
        preg_match_all('#data-speed-preset="([0-9.]+)"#', $html, $presets);
        $this->assertSame(['8.1', '9.1', '10.05', '11.1', '12.1'], $presets[1]);
        $this->assertMatchesRegularExpression('#data-speed-preset="9.1" aria-current="true"#', $html);
        $this->assertMatchesRegularExpression('#<tr class="[^"]*bg-blue-50[^"]*">\s*<td[^>]*>9,1 knot</td>#', $html);
    }

    /** Maret–Juni 2026: tiap bulan 5 hari Jakarta → Surabaya (M/E MFO 500 L) dan 5 hari Surabaya → Makassar (600 L); Juli hanya 2 hari. */
    private function fourMonthsTwoRoutes(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        foreach (['03', '04', '05', '06'] as $month) {
            foreach ([['JAKARTA', 'SURABAYA', 500, 1], ['SURABAYA', 'MAKASSAR', 600, 10]] as [$from, $to, $meMfo, $firstDay]) {
                foreach (range(0, 4) as $i) {
                    $this->day('FIX', sprintf('2026-%s-%02d', $month, $firstDay + $i), ['departure' => $from, 'destination' => $to,
                        'me_mfo' => $meMfo, 'distance_to_go' => 1200 - 240 * $i]);
                }
            }
        }
        $this->day('FIX', '2026-07-01', ['distance_to_go' => 480]);
        $this->day('FIX', '2026-07-02', ['distance_to_go' => 240]);
    }

    /** Dua rute, masing-masing dua pelayaran dua hari (Maret, April); $meMfo[rute][pelayaran] = BBM M/E MFO per hari pada 240 NM per hari. */
    private function twoRoutesTwoPassages(array $meMfo): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        foreach ([['JAKARTA', 'SURABAYA', 1], ['SURABAYA', 'MAKASSAR', 10]] as $route => [$from, $to, $firstDay]) {
            foreach (['03', '04'] as $passage => $month) {
                foreach ([0, 1] as $i) {
                    $this->day('FIX', sprintf('2026-%s-%02d', $month, $firstDay + $i), ['departure' => $from, 'destination' => $to,
                        'me_mfo' => $meMfo[$route][$passage], 'distance_to_go' => 480 - 240 * $i]);
                }
            }
        }
    }

    /** Juni 2026: enam rute dua pelayaran dua hari, lalu Pontianak → Batam dua pelayaran satu hari; BBM M/E 500 L per 240 NM. */
    private function sevenRoutes(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $date = Carbon::parse('2026-06-01');
        foreach ([1, 2] as $round) {
            foreach ([['JAKARTA', 'SURABAYA', 2], ['SURABAYA', 'MAKASSAR', 2], ['MAKASSAR', 'BALIKPAPAN', 2], ['BALIKPAPAN', 'SAMARINDA', 2],
                ['SAMARINDA', 'BANJARMASIN', 2], ['BANJARMASIN', 'PONTIANAK', 2], ['PONTIANAK', 'BATAM', 1]] as [$from, $to, $days]) {
                foreach (range(1, $days) as $day) {
                    $this->day('FIX', $date->toDateString(), ['departure' => $from, 'destination' => $to, 'distance_to_go' => ($days - $day + 1) * 240]);
                    $date->addDay();
                }
            }
        }
    }

    /**
     * Januari–Juni 2026, 5 hari tiap bulan Jakarta → Surabaya; kecepatan 10, 11, 9, 10, 11 knot (jarak = kecepatan × 24).
     * M/E MFO 500, 510, 490, 505, 495, lalu 900 L di Juni. $extra(i) menambah isian hari ke-i (0–29).
     */
    private function sixMonthsWithAJump(?callable $extra = null): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $i = 0;
        foreach (['01' => 500, '02' => 510, '03' => 490, '04' => 505, '05' => 495, '06' => 900] as $month => $meMfo) {
            foreach (range(1, 5) as $day) {
                $speed = [1 => 10, 11, 9, 10, 11][$day];
                $this->day('FIX', sprintf('2026-%s-%02d', $month, $day), ['me_mfo' => $meMfo, 'ship_speed' => $speed,
                    'steam_dist' => $speed * 24, 'distance_to_go' => 1500 - 250 * $day] + ($extra ? $extra($i) : []));
                $i++;
            }
        }
    }

    /** Enam bulan tanpa pola angka tetap (BBM M/E per jam 17/20/24 L pada 9/10/11 knot); Juni 1,8 kali pada kecepatan yang sama. */
    private function sixMonthsBusierAtTheSameSpeed(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        foreach (['01', '02', '03', '04', '05', '06'] as $month) {
            foreach (range(1, 5) as $day) {
                $speed = [1 => 10, 11, 9, 10, 11][$day];
                $this->day('FIX', sprintf('2026-%s-%02d', $month, $day), ['me_mfo' => [9 => 17, 10 => 20, 11 => 24][$speed] * 24 * ($month === '06' ? 1.8 : 1),
                    'ship_speed' => $speed, 'steam_dist' => $speed * 24, 'distance_to_go' => 1500 - 250 * $day]);
            }
        }
    }

    /** Januari 30 hari 1 A/E (0–5 reefer, HSD A/E 500 + 20 per reefer), Maret 30 hari 2 A/E paralel (0–10 reefer, 900 + 10 per reefer), 1 Mei BBM A/E 0 L. */
    private function oneAeInJanuaryTwoAeInMarch(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        foreach (range(0, 29) as $i) {
            $this->day('FIX', sprintf('2026-01-%02d', $i + 1), ['total_rf' => $i % 6, 'ae_hsd' => 500 + 20 * ($i % 6), 'ae_mfo' => 0,
                'raw_payload' => ['ae' => 1, 'ae_pararel_duration' => 0] + self::SAILED]);
            $this->day('FIX', sprintf('2026-03-%02d', $i + 1), ['total_rf' => 2 * ($i % 6), 'ae_hsd' => 900 + 20 * ($i % 6), 'ae_mfo' => 0,
                'raw_payload' => ['ae' => 2, 'ae_pararel_duration' => 24] + self::SAILED]);
        }
        $this->day('FIX', '2026-05-01', ['total_rf' => 3, 'ae_hsd' => 0, 'ae_mfo' => 0, 'raw_payload' => ['ae' => 1, 'ae_pararel_duration' => 0] + self::SAILED]);
    }

    private function fiveDaysAtTenKnots(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        foreach (['2026-06-01' => 1500, '2026-06-02' => 1260, '2026-06-03' => 1020, '2026-06-04' => 780, '2026-06-05' => 540] as $date => $toGo) {
            $this->day('FIX', $date, ['distance_to_go' => $toGo]);
        }
    }

    /** 1 Juni hari berangkat (10 jam, 100 NM, HSD boiler 300 L), lalu 5 hari penuh 10 knot: satu pelayaran lengkap 1.300 NM. */
    private function departureDayThenFiveFullDays(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->day('FIX', '2026-06-01', ['distance_to_go' => 1600, 'steam_time' => 10, 'steam_dist' => 100, 'me_mfo' => 200, 'ae_mfo' => 50, 'boiler_hsd' => 300]);
        foreach (['2026-06-02' => 1360, '2026-06-03' => 1120, '2026-06-04' => 880, '2026-06-05' => 640, '2026-06-06' => 400] as $date => $toGo) {
            $this->day('FIX', $date, ['distance_to_go' => $toGo]);
        }
    }

    /** Juni: lima rute berurutan, masing-masing satu pelayaran lengkap 6, 5, 4, 3, 2 hari (240 NM per hari). */
    private function fiveRoutes(): void
    {
        DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $date = Carbon::parse('2026-06-01');
        foreach ([['JAKARTA', 'SURABAYA', 6], ['SURABAYA', 'MAKASSAR', 5], ['MAKASSAR', 'BALIKPAPAN', 4], ['BALIKPAPAN', 'SAMARINDA', 3], ['SAMARINDA', 'BANJARMASIN', 2]] as [$from, $to, $days]) {
            foreach (range(1, $days) as $day) {
                $this->day('FIX', $date->toDateString(), ['departure' => $from, 'destination' => $to, 'distance_to_go' => ($days - $day) * 240 + 60]);
                $date->addDay();
            }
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
