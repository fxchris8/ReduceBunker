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
        $this->assertSame(0.0, $result['unexplained_l']);
        $this->assertSame([], $result['breaks']);
    }

    public function test_an_unexplained_drop_is_reported_as_a_break(): void
    {
        // Sisa 10.000, tercatat pakai 1.000, tetapi tinggal 8.500.
        // Ada 500 liter yang hilang tanpa keterangan.
        $this->day('INV', '2026-04-01', 10000, 1000);
        $this->day('INV', '2026-04-02', 8500, 1000);

        $result = $this->forVessel('INV');

        $this->assertSame(-500.0, $result['unexplained_l']);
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
        // keterangan — yang berarti pengiriman, tapi tidak ada data pengirimannya.
        $this->day('INV', '2026-04-01', 10000, 1000);
        $this->day('INV', '2026-04-02', 11500, 1000);

        $break = $this->forVessel('INV')['breaks'][0];

        $this->assertSame(9000.0, $break['expected']);
        $this->assertSame(2500.0, $break['delta']);
        $this->assertSame('bertambah_tanpa_keterangan', $break['direction'],
            'Tanpa data pengiriman, kenaikan tidak boleh disebut pengiriman');
    }

    public function test_small_differences_are_treated_as_measurement_noise(): void
    {
        $this->day('INV', '2026-04-01', 10000, 1000);
        $this->day('INV', '2026-04-02', 9000 - 20, 1000);

        $result = $this->forVessel('INV');

        $this->assertSame([], $result['breaks'], 'Selisih kecil adalah pembulatan pengukuran');
    }

    public function test_a_missing_day_widens_the_interval_and_is_flagged(): void
    {
        $this->day('INV', '2026-04-01', 10000, 1000);
        // Langsung lompat ke 5 April: ada tiga hari tanpa laporan.
        $this->day('INV', '2026-04-05', 8000, 1000);

        $result = $this->forVessel('INV');

        $this->assertSame(1, $result['gaps']);
        $this->assertEqualsWithDelta(4, $result['breaks'][0]['span_days'], 0.01,
            'Selisih untuk hari yang hilang mewakili rentang, bukan satu hari');
    }

    public function test_two_sessions_on_one_day_are_combined(): void
    {
        // Kapal bisa punya laporan At Sea dan In Port pada tanggal yang sama;
        // pemakaian keduanya harus dijumlahkan, bukan salah pilih.
        $this->day('INV', '2026-04-01', 10000, 500, 'sea');
        $this->day('INV', '2026-04-01', null, 500, 'port');
        $this->day('INV', '2026-04-02', 9000, 1000, 'sea');

        $result = $this->forVessel('INV');

        $this->assertSame(0.0, $result['unexplained_l'], 'Pemakaian dua sesi harus dijumlahkan jadi 1.000');
    }

    public function test_mfo_and_hsd_are_reconciled_separately(): void
    {
        $this->mixedDay('INV', '2026-04-01', 10000, 20000, 1000, 500);
        $this->mixedDay('INV', '2026-04-02', 8500, 19500, 1000, 500);

        $result = $this->forVessel('INV');

        $this->assertNull($result['unexplained_l']);
        $this->assertSame(-500.0, $result['by_fuel']['MFO']['unexplained_l']);
        $this->assertSame(0.0, $result['by_fuel']['HSD']['unexplained_l']);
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

        $this->assertSame(0, $result['comparable_days']);
        $this->assertNull($result['unexplained_per_comparable_day']);
    }

    public function test_consumption_between_known_balances_is_kept_when_intermediate_rob_is_missing(): void
    {
        $this->day('INV', '2026-04-01', 10000, 1000);
        $this->day('INV', '2026-04-02', null, 1000);
        $this->day('INV', '2026-04-03', 8000, 1000);

        $result = $this->forVessel('INV');

        $this->assertSame(0.0, $result['by_fuel']['MFO']['unexplained_l']);
        $this->assertSame([], $result['breaks']);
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
