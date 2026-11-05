<?php

namespace Tests\Feature;

use App\Services\InventoryReconciliation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryReconciliationTest extends TestCase
{
    private const IDS = ['INV', 'INW', 'INX'];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('vessel_consumption_daily')->whereIn('vessel_id', self::IDS)->delete();
        DB::table('voyages')->whereIn('vessel_id', self::IDS)->delete();
    }

    protected function tearDown(): void
    {
        DB::table('vessel_consumption_daily')->whereIn('vessel_id', self::IDS)->delete();
        DB::table('voyages')->whereIn('vessel_id', self::IDS)->delete();
        parent::tearDown();
    }

    public function test_a_clean_run_reconciles_exactly(): void
    {
        // Sisa 10.000, pakai 1.000, sisa berikutnya 9.000. Tidak ada selisih.
        $this->day('INV', '2026-04-01', 10000, 1000);
        $this->day('INV', '2026-04-02', 9000, 1000);

        $result = $this->forVessel('INV');

        $this->assertSame(1, $result['comparable_days']);
        $this->assertSame(1, $result['by_fuel']['MFO']['exact']);
        $this->assertSame([], $result['breaks']);
    }

    public function test_an_unexplained_drop_is_reported_as_a_break(): void
    {
        // Sisa 10.000, tercatat pakai 1.000, tetapi tinggal 8.500.
        // Ada 500 liter yang turun tanpa keterangan.
        $this->day('INV', '2026-04-01', 10000, 1000);
        $this->day('INV', '2026-04-02', 8500, 1000);

        $result = $this->forVessel('INV');

        $this->assertSame([-500.0, 1], [$result['by_fuel']['MFO']['decrease_l'], $result['by_fuel']['MFO']['decrease_n']]);
        $this->assertCount(1, $result['breaks']);
        $break = $result['breaks'][0];
        $this->assertSame(9000.0, $break['expected']);
        $this->assertSame(8500.0, $break['actual']);
        $this->assertSame(-500.0, $break['delta']);
        $this->assertSame('berkurang_tanpa_keterangan', $break['direction']);
    }

    public function test_an_unexplained_rise_is_not_called_a_delivery(): void
    {
        // Saldo 10.000, pemakaian hari itu 1.000, jadi saldo akhir seharusnya
        // 9.000. Tertinggal 11.500, sehingga 2.500 liter bertambah tanpa
        // keterangan — mungkin pengisian, tapi tidak ada data pengirimannya.
        $this->day('INV', '2026-04-01', 10000, 1000);
        $this->day('INV', '2026-04-02', 11500, 1000);

        $result = $this->forVessel('INV');
        $break = $result['breaks'][0];

        $this->assertSame(9000.0, $break['expected']);
        $this->assertSame(2500.0, $break['delta']);
        $this->assertSame(2500.0, $result['by_fuel']['MFO']['increase_l']);
        $this->assertSame('bertambah_tanpa_keterangan', $break['direction'],
            'Tanpa data pengiriman, kenaikan tidak boleh disebut pengiriman');
    }

    public function test_small_differences_are_treated_as_measurement_noise(): void
    {
        $this->day('INV', '2026-04-01', 10000, 1000);
        $this->day('INV', '2026-04-02', 9000 - 20, 1000);

        $result = $this->forVessel('INV');

        $this->assertSame([], $result['breaks'], 'Selisih kecil adalah pembulatan pengukuran');
        $this->assertSame(1, $result['by_fuel']['MFO']['exact']);
    }

    public function test_a_comparison_across_a_day_without_any_report_is_skipped(): void
    {
        $this->day('INV', '2026-04-01', 10000, 1000);
        // Langsung lompat ke 5 April: pemakaian 2–4 April tidak tercatat, jadi selisihnya tidak bisa diartikan.
        $this->day('INV', '2026-04-05', 8000, 1000);

        $result = $this->forVessel('INV');

        $this->assertSame([1, 0], [$result['by_fuel']['MFO']['skipped'], $result['comparable_days']]);
        $this->assertSame([], $result['breaks']);
    }

    public function test_two_sessions_on_one_day_are_combined(): void
    {
        // Kapal bisa punya laporan At Sea dan In Port pada tanggal yang sama;
        // pemakaian keduanya harus dijumlahkan, bukan salah pilih.
        $this->day('INV', '2026-04-01', 10000, 1000, 'sea');
        $this->day('INV', '2026-04-02', null, 500, 'sea');
        $this->day('INV', '2026-04-02', 9000, 500, 'port');

        $result = $this->forVessel('INV');

        $this->assertSame(1, $result['by_fuel']['MFO']['exact'], 'Pemakaian dua sesi harus dijumlahkan jadi 1.000');
        $this->assertSame([], $result['breaks']);
    }

    public function test_mfo_and_hsd_are_reconciled_separately(): void
    {
        $this->mixedDay('INV', '2026-04-01', 10000, 20000, 1000, 500);
        $this->mixedDay('INV', '2026-04-02', 8500, 19500, 1000, 500);

        $result = $this->forVessel('INV');

        $this->assertSame(-500.0, $result['by_fuel']['MFO']['decrease_l']);
        $this->assertSame([1, 0.0], [$result['by_fuel']['HSD']['exact'], $result['by_fuel']['HSD']['decrease_l']]);
        $this->assertSame('MFO', $result['breaks'][0]['fuel']);
    }

    public function test_route_scope_reconciles_each_voyage_separately(): void
    {
        DB::table('voyages')->insert([
            ['source_key' => 'INV-a-b-1', 'vessel_id' => 'INV', 'departure_port' => 'A', 'destination' => 'B',
                'departure_at' => '2026-04-01 08:00', 'arrival_at' => '2026-04-02 08:00',
                'distance_nm' => 100, 'total_mfo' => 100, 'total_hsd' => 0, 'source' => 'api',
                'departure_payload' => '{}', 'arrival_payload' => '{}', 'created_at' => now(), 'updated_at' => now()],
            ['source_key' => 'INV-b-c-1', 'vessel_id' => 'INV', 'departure_port' => 'B', 'destination' => 'C',
                'departure_at' => '2026-04-02 12:00', 'arrival_at' => '2026-04-03 12:00',
                'distance_nm' => 100, 'total_mfo' => 100, 'total_hsd' => 0, 'source' => 'api',
                'departure_payload' => '{}', 'arrival_payload' => '{}', 'created_at' => now(), 'updated_at' => now()],
            ['source_key' => 'INV-a-b-2', 'vessel_id' => 'INV', 'departure_port' => 'A', 'destination' => 'B',
                'departure_at' => '2026-04-04 08:00', 'arrival_at' => '2026-04-05 08:00',
                'distance_nm' => 100, 'total_mfo' => 100, 'total_hsd' => 0, 'source' => 'api',
                'departure_payload' => '{}', 'arrival_payload' => '{}', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->day('INV', '2026-04-01', 1000, 100);
        $this->day('INV', '2026-04-02', 900, 100);
        $this->day('INV', '2026-04-03', 500, 100, 'port');
        $this->day('INV', '2026-04-04', 700, 100);
        $this->day('INV', '2026-04-05', 600, 100);

        $result = app(InventoryReconciliation::class)->fleet(
            Carbon::parse('2026-04-01'), Carbon::parse('2026-04-30'), null, 'A|B');

        $this->assertCount(2, $result['vessels']);
        foreach ($result['vessels'] as $vessel) {
            $this->assertSame(1, $vessel['comparable_days']);
            $this->assertSame([], $vessel['breaks']);
        }
    }

    public function test_a_single_day_produces_no_comparison(): void
    {
        $this->day('INV', '2026-04-01', 10000, 1000);

        $result = $this->forVessel('INV');

        $this->assertSame([0, 0], [$result['comparable_days'], $result['by_fuel']['MFO']['exact']]);
    }

    public function test_consumption_between_known_balances_is_kept_when_intermediate_rob_is_missing(): void
    {
        $this->day('INV', '2026-04-01', 10000, 1000);
        $this->day('INV', '2026-04-02', null, 1000);
        $this->day('INV', '2026-04-03', 8000, 1000);

        $result = $this->forVessel('INV');

        // 2 April punya laporan (pemakaiannya tercatat), hanya ROB-nya kosong: tetap bisa dibandingkan.
        $this->assertSame([1, 0], [$result['by_fuel']['MFO']['exact'], $result['by_fuel']['MFO']['skipped']]);
        $this->assertSame([], $result['breaks']);
    }

    public function test_a_rob_spike_that_returns_at_the_next_report_is_a_suspected_typo_not_a_refuel(): void
    {
        // Pola MWA 1–5 Feb 2026: satu digit berlebih pada ROB, lalu kembali normal.
        $this->day('INV', '2026-04-01', 1012624, 4715);
        $this->day('INV', '2026-04-02', 10007910, 4715);
        $this->day('INV', '2026-04-05', 927283, 24957);

        $fuel = $this->forVessel('INV')['by_fuel']['MFO'];

        $this->assertSame([0, 0, 1], [$fuel['increase_n'], $fuel['decrease_n'], $fuel['skipped']]);
        $this->assertCount(1, $fuel['typos']);
        $this->assertSame(['2026-04-02', 1012624.0, 10007910.0, 927283.0],
            [$fuel['typos'][0]['date'], $fuel['typos'][0]['before'], $fuel['typos'][0]['value'], $fuel['typos'][0]['after']]);
    }

    public function test_fleet_lists_every_vessel_and_never_nets_rises_against_drops(): void
    {
        // INV turun 500 lalu naik 2.500; INW turun 800. Selisih bersih INV (+2.000) tidak boleh menyembunyikan penurunannya.
        $this->day('INV', '2026-04-01', 10000, 1000);
        $this->day('INV', '2026-04-02', 8500, 1000);
        $this->day('INV', '2026-04-03', 10000, 1000);
        $this->day('INW', '2026-04-01', 10000, 1000);
        $this->day('INW', '2026-04-02', 8200, 1000);

        $result = app(InventoryReconciliation::class)->fleet(Carbon::parse('2026-04-01'), Carbon::parse('2026-04-30'));

        $this->assertSame([['INW', -800.0], ['INV', -500.0]],
            array_map(fn ($entry) => [$entry['vessel_id'], $entry['total_l']], $result['decreases']));
        $this->assertSame([['INV', 2500.0]], array_map(fn ($entry) => [$entry['vessel_id'], $entry['total_l']], $result['increases']));
    }

    public function test_checks_page_lists_drops_rises_and_typos_separately(): void
    {
        $this->day('INV', '2026-04-01', 10000, 1000);
        $this->day('INV', '2026-04-02', 8500, 1000);
        $user = new \App\Models\User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        $this->actingAs($user)->get('/report-analysis/checks?start_date=2026-04-01&end_date=2026-04-30')->assertOk()
            ->assertSee('Turun lebih banyak dari pemakaian tercatat')->assertSee('INV (MFO): 500 L dari 1 perbandingan')
            ->assertSee('Selisih yang kembali normal di laporan berikutnya')->assertDontSee('total selisih dari');
    }

    /** @return array<string, mixed> */
    private function forVessel(string $vesselId = 'INV'): array
    {
        return app(InventoryReconciliation::class)->forVessel(
            $vesselId, Carbon::parse('2026-04-01'), Carbon::parse('2026-04-30'));
    }

    private function mixedDay(string $vessel, string $date, float $mfoRob, float $hsdRob, float $mfoConsumed, float $hsdConsumed): void
    {
        DB::table('vessel_consumption_daily')->insert([
            'report_date' => $date, 'vessel_id' => $vessel, 'session_type' => 'sea',
            'me_mfo' => $mfoConsumed, 'me_hsd' => $hsdConsumed, 'ae_mfo' => 0, 'ae_hsd' => 0,
            'boiler_mfo' => 0, 'boiler_hsd' => 0, 'genset_consum_hsd' => 0,
            'rob_mfo' => $mfoRob, 'rob_hsd' => $hsdRob,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function day(string $vessel, string $date, ?float $rob, float $consumed, string $session = 'sea'): void
    {
        DB::table('vessel_consumption_daily')->insert([
            'report_date' => $date, 'vessel_id' => $vessel, 'session_type' => $session,
            'me_mfo' => $consumed, 'me_hsd' => 0, 'ae_mfo' => 0, 'ae_hsd' => 0,
            'boiler_mfo' => 0, 'boiler_hsd' => 0, 'genset_consum_hsd' => 0,
            'rob_mfo' => $rob, 'rob_hsd' => null,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
