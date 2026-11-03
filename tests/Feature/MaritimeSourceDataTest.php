<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

/** Tabel Data sumber: cari, saring temuan, urutkan, baris per halaman, dan isi sumber per laporan. */
class MaritimeSourceDataTest extends TestCase
{
    use DatabaseTransactions, SeedsMaritimeFixture;

    private const SEA = '/report-analysis/data?type=sea';

    public function test_search_finds_reports_by_vessel_name_port_number_and_date(): void
    {
        $this->threeSeaReports();
        $id = (int) DB::table('vessel_consumption_daily')->where('report_date', '2026-06-01')->value('id');

        foreach (['TERNATE' => 'FIA', 'km fixture' => 'FIA', '2026-06-02' => 'FIX', 'makassar' => 'FIX'] as $search => $vessel) {
            $this->actingAs($this->user())->get(self::SEA.'&q='.urlencode($search))->assertOk()
                ->assertViewHas('records', fn ($records) => $records->total() === 1 && $records->first()->vessel_id === $vessel);
        }
        $this->actingAs($this->user())->get(self::SEA.'&q='.$id)->assertOk()
            ->assertViewHas('records', fn ($records) => in_array($id, $records->pluck('id')->all(), true));
        // Tanda % dan _ dicari sebagai huruf biasa.
        $this->actingAs($this->user())->get(self::SEA.'&q='.urlencode('%_'))->assertOk()
            ->assertViewHas('records', fn ($records) => $records->total() === 0)
            ->assertSeeText('Tidak ada laporan yang cocok dengan pencarian ini.')->assertSee('Hapus pencarian');
    }

    public function test_columns_sort_both_ways_and_keep_empty_values_last(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        foreach ([['2026-06-01', 100, 9.0, 500], ['2026-06-02', 300, null, 900], ['2026-06-03', 200, 11.0, 700]] as [$date, $nm, $speed, $mfo]) {
            $this->fixtureDaily(['report_date' => $date, 'steam_dist' => $nm, 'ship_speed' => $speed, 'me_mfo' => $mfo, 'departure' => 'JAKARTA', 'destination' => 'SURABAYA']);
        }
        $this->actingAs($this->user())->get(self::SEA.'&sort=jarak&dir=asc')->assertOk()
            ->assertViewHas('records', fn ($records) => $records->pluck('steam_dist')->map(fn ($v) => (float) $v)->all() === [100.0, 200.0, 300.0])
            ->assertSee('aria-sort="ascending"', false);
        $this->actingAs($this->user())->get(self::SEA.'&sort=jarak&dir=desc')->assertOk()
            ->assertViewHas('records', fn ($records) => $records->pluck('steam_dist')->map(fn ($v) => (float) $v)->all() === [300.0, 200.0, 100.0]);
        $this->actingAs($this->user())->get(self::SEA.'&sort=speed&dir=asc')->assertOk()
            ->assertViewHas('records', fn ($records) => $records->pluck('report_date')->map(fn ($d) => substr($d, 0, 10))->all() === ['2026-06-01', '2026-06-03', '2026-06-02']);
        // BBM MFO = M/E + A/E + boiler, sama dengan angka di tabel.
        $this->actingAs($this->user())->get(self::SEA.'&sort=mfo&dir=desc')->assertOk()
            ->assertViewHas('records', fn ($records) => $records->pluck('me_mfo')->map(fn ($v) => (float) $v)->all() === [900.0, 700.0, 500.0]);
        // Bawaan: tanggal terbaru dulu.
        $this->actingAs($this->user())->get(self::SEA)->assertOk()
            ->assertViewHas('records', fn ($records) => substr($records->first()->report_date, 0, 10) === '2026-06-03')
            ->assertSee('aria-sort="descending"', false);
        $this->actingAs($this->user())->get(self::SEA.'&sort=raw_payload')->assertSessionHasErrors(['sort' => 'Kolom ini tidak bisa diurutkan. Tekan judul kolom yang ada di tabel.']);
    }

    public function test_finding_filter_narrows_to_one_type_and_counts_each_option(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->fixtureDaily(['report_date' => '2026-06-01', 'steam_time' => 30, 'steam_dist' => 300, 'ship_speed' => 10]);
        $this->fixtureDaily(['report_date' => '2026-06-02', 'ship_speed' => 0]);
        $this->fixtureDaily(['report_date' => '2026-06-03']);

        $this->actingAs($this->user())->get(self::SEA.'&flag=steam_time')->assertOk()
            ->assertViewHas('records', fn ($records) => $records->total() === 1 && substr($records->first()->report_date, 0, 10) === '2026-06-01')
            ->assertViewHas('flagOptions', fn ($options) => ($options['steam_time']['count'] ?? null) === 1 && ($options['speed_nol_berjarak']['count'] ?? null) === 1)
            ->assertSee('<option value="steam_time" selected>Kapal berlayar lebih dari 25 jam dalam satu laporan (1)</option>', false);
        // Fixture tanpa beberapa isian: ketiga laporan juga bertemuan "Ada isian yang tidak diisi".
        foreach (['&flag=*', '&flagged_only=1'] as $query) {
            $this->actingAs($this->user())->get(self::SEA.$query)->assertOk()
                ->assertViewHas('records', fn ($records) => $records->total() === 3);
        }
        $this->actingAs($this->user())->get(self::SEA.'&flag=speed_nol_berjarak')->assertOk()
            ->assertViewHas('records', fn ($records) => $records->total() === 1 && substr($records->first()->report_date, 0, 10) === '2026-06-02');
    }

    public function test_rows_per_page_and_indonesian_pagination(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        foreach (range(1, 30) as $day) {
            $this->fixtureDaily(['report_date' => sprintf('2026-06-%02d', $day), 'session_type' => 'port']);
        }

        $this->actingAs($this->user())->get('/report-analysis/data?type=port&per_page=25&page=2')->assertOk()
            ->assertViewHas('records', fn ($records) => $records->perPage() === 25 && $records->count() === 5)
            ->assertSeeText('26–30 dari 30 baris')->assertSee('Sebelumnya')->assertDontSee('Showing');
        $this->actingAs($this->user())->get('/report-analysis/data?type=port&per_page=10')->assertSessionHasErrors(['per_page']);
    }

    public function test_source_payload_is_listed_field_by_field(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->fixtureDaily(['report_date' => '2026-06-01', 'raw_payload' => ['steam_time' => '24', 'steam_dist' => '240', 'ship_speed' => '10', 'me_mfo' => '500',
            'ae_mfo' => '100', 'boiler_hsd' => '50', 'remarks' => 'ARR PILOT 0600', 'empty_note' => '', 'rob_mfo' => null,
            '_source_reports' => [['id' => 7, 'steam_time' => '24']]]]);

        $html = $this->actingAs($this->user())->get(self::SEA)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#data-source-field="remarks"[^>]*>.*?ARR PILOT 0600#s', $html);
        $this->assertMatchesRegularExpression('#data-source-field="empty_note"[^>]*>.*?\(kosong\)#s', $html);
        // Isi bertingkat tetap utuh sebagai JSON.
        $this->assertMatchesRegularExpression('#data-source-field="_source_reports"[^>]*>.*?&quot;steam_time&quot;: &quot;24&quot;#s', $html);
        $this->assertStringContainsString('data-source-search', $html);
    }

    public function test_findings_list_searches_and_sorts_without_changing_the_summary(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->fixtureVessel('FIA', 'KM FIXTURE A');
        foreach (['FIX' => '2026-06-01', 'FIA' => '2026-06-05'] as $vessel => $date) {
            $this->fixtureDaily(['vessel_id' => $vessel, 'report_date' => $date, 'steam_time' => 30, 'steam_dist' => 300]);
        }
        $url = '/report-analysis/checks?start_date=2026-06-01&end_date=2026-06-30';

        // Tiap laporan punya dua temuan (jam lebih dari 25 jam dan isian fixture yang kosong).
        $this->actingAs($this->user())->get($url.'&q=KM+FIXTURE')->assertOk()
            ->assertViewHas('findings', fn ($findings) => $findings->total() === 2 && collect($findings->items())->pluck('vessel_id')->unique()->all() === ['FIA'])
            ->assertViewHas('assessment', fn ($assessment) => $assessment['summary']['rows_with_finding'] === 2);
        $this->actingAs($this->user())->get($url.'&sort=tanggal&dir=desc')->assertOk()
            ->assertViewHas('findings', fn ($findings) => collect($findings->items())->pluck('date')->all() === ['2026-06-05', '2026-06-05', '2026-06-01', '2026-06-01'])
            ->assertSee('aria-sort="descending"', false);
        $this->actingAs($this->user())->get($url.'&sort=kapal&dir=asc')->assertOk()
            ->assertViewHas('findings', fn ($findings) => collect($findings->items())->pluck('vessel_id')->all() === ['FIA', 'FIA', 'FIX', 'FIX']);
        $this->actingAs($this->user())->get($url.'&q=ZZZ')->assertOk()->assertSeeText('Tidak ada temuan yang cocok dengan pencarian ini.');
    }

    private function threeSeaReports(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->fixtureVessel('FIA', 'KM FIXTURE A');
        $this->fixtureDaily(['report_date' => '2026-06-01', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA']);
        $this->fixtureDaily(['report_date' => '2026-06-02', 'departure' => 'SURABAYA', 'destination' => 'MAKASSAR']);
        $this->fixtureDaily(['vessel_id' => 'FIA', 'report_date' => '2026-06-03', 'departure' => 'BITUNG', 'destination' => 'TERNATE']);
    }

    private function user(): User
    {
        $user = new User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        return $user;
    }
}
