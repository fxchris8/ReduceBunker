<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class MaritimeVesselPickerTest extends TestCase
{
    use DatabaseTransactions, SeedsMaritimeFixture;

    private const PERIOD = ['start_date' => '2026-06-01', 'end_date' => '2026-06-30'];

    public function test_checks_page_picks_vessels_by_fleet_then_vessel(): void
    {
        $this->twoFleetsWithSpeedFindings();

        $html = $this->actingAs($this->user())->get(route('report.analysis.checks', self::PERIOD + ['fleet' => 'G']))->assertOk()
            ->assertSee('KM FIXTURE G (FIG)')->assertDontSee('KM FIXTURE A (FIA)')->getContent();

        $this->assertStringContainsString(e(route('report.analysis.checks', self::PERIOD + ['fleet' => 'G', 'vessel_id' => 'FIG'])), $html);
    }

    public function test_checks_resume_filters_to_the_chosen_fleet(): void
    {
        $this->twoFleetsWithSpeedFindings();

        $this->actingAs($this->user())->get(route('report.analysis.checks', self::PERIOD + ['fleet' => 'G']))->assertOk()
            ->assertSee('data-vessel-summary="FIG"', false)->assertDontSee('data-vessel-summary="FIA"', false)
            ->assertSee('masih untuk semua kapal');
    }

    public function test_chosen_vessel_stays_visible_under_its_fleet_when_it_has_no_reports_in_the_dates(): void
    {
        $this->twoFleetsWithSpeedFindings();

        // Laporan FIA ada 10 Juni; tanggal yang dipilih Juli, jadi FIA tidak punya laporan di laut di situ.
        $html = $this->actingAs($this->user())->get(route('report.analysis.checks', ['start_date' => '2026-07-01', 'end_date' => '2026-07-31', 'vessel_id' => 'FIA']))
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>A</a>#', $html);
        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>KM FIXTURE A \(FIA\)</a>#', $html);
        // Tombol terpilih bergaya sama dengan tombol fleet di halaman Kapal (gelap), bukan merah.
        $this->assertMatchesRegularExpression('#aria-current="page"\s*class="[^"]*bg-gray-900[^"]*">A</a>#', $html);
        $this->assertStringNotContainsString('bg-red-700 font-semibold text-white', $html);
    }

    public function test_unknown_fleet_on_checks_is_rejected(): void
    {
        $this->actingAs($this->user())->get(route('report.analysis.checks', self::PERIOD + ['fleet' => 'Z']))->assertSessionHasErrors('fleet');
    }

    public function test_source_tab_picks_vessels_by_fleet_and_filters_rows_to_that_fleet(): void
    {
        $this->twoFleetsWithSpeedFindings();

        $html = $this->actingAs($this->user())->get(route('report.analysis.data', ['type' => 'sea'] + self::PERIOD + ['fleet' => 'G']))->assertOk()
            ->assertSee('KM FIXTURE G (FIG)')->assertSee('<td class="p-2">FIG</td>', false)
            ->assertDontSee('<td class="p-2">FIA</td>', false)->assertSee('dari 1 catatan pilihan')
            ->assertSee('type="hidden" name="fleet" value="G"', false)->getContent();

        // Kode kapal tidak lagi diketik; hanya tersimpan tersembunyi untuk tombol Terapkan.
        $this->assertDoesNotMatchRegularExpression('#<input(?![^>]*type="hidden")[^>]*name="vessel_id"#', $html);
    }

    public function test_source_tab_vessel_button_keeps_type_and_dates(): void
    {
        $this->twoFleetsWithSpeedFindings();
        $query = ['type' => 'sea'] + self::PERIOD + ['flagged_only' => '1'];

        $html = $this->actingAs($this->user())->get(route('report.analysis.data', $query + ['fleet' => 'G']))->assertOk()->getContent();
        $vesselLink = route('report.analysis.data', $query + ['fleet' => 'G', 'vessel_id' => 'FIG']);
        $this->assertStringContainsString(e($vesselLink), $html);

        $html = $this->get($vesselLink)->assertOk()->assertSee('<td class="p-2">FIG</td>', false)->assertDontSee('<td class="p-2">FIA</td>', false)->getContent();
        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>KM FIXTURE G \(FIG\)</a>#', $html);
    }

    public function test_source_tab_without_fleet_shows_only_vessels_outside_the_fleet_list(): void
    {
        $this->twoFleetsWithSpeedFindings();
        $this->fixtureVessel('FIX', 'KM FIXTURE TANPA');
        $this->fixtureDaily(['vessel_id' => 'FIX', 'report_date' => '2026-06-11', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA']);

        $this->actingAs($this->user())->get(route('report.analysis.data', ['type' => 'sea'] + self::PERIOD + ['fleet' => 'tanpa']))->assertOk()
            ->assertSee('<td class="p-2">FIX</td>', false)->assertDontSee('<td class="p-2">FIG</td>', false)
            ->assertDontSee('<td class="p-2">FIA</td>', false);
    }

    public function test_unknown_fleet_on_source_tab_is_rejected(): void
    {
        $this->actingAs($this->user())->get(route('report.analysis.data', ['type' => 'sea', 'fleet' => 'Z']))->assertSessionHasErrors('fleet');
    }

    /** Dua kapal di dua fleet, masing-masing satu laporan bertemuan speed di luar 1–25 knot. */
    private function twoFleetsWithSpeedFindings(): void
    {
        DB::table('maritime_vessel_fleets')->insert([['vessel_id' => 'FIA', 'fleet' => 'A'], ['vessel_id' => 'FIG', 'fleet' => 'G']]);
        foreach (['FIA' => 'KM FIXTURE A', 'FIG' => 'KM FIXTURE G'] as $vessel => $name) {
            $this->fixtureVessel($vessel, $name);
            $this->fixtureDaily(['vessel_id' => $vessel, 'report_date' => '2026-06-10', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA',
                'ship_speed' => 765, 'steam_time' => 24, 'steam_dist' => 240]);
        }
    }

    private function user(): User
    {
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        return $user;
    }
}
