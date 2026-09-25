<?php

namespace Tests\Feature;

use App\Services\ManagementInsights;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManagementInsightsTest extends TestCase
{
    private const IDS = ['MNA', 'MNB', 'MNC'];
    protected function setUp(): void
    {
        parent::setUp();
        $this->clearFixtures();
    }

    protected function tearDown(): void
    {
        $this->clearFixtures();
        parent::tearDown();
    }

    private function clearFixtures(): void
    {
        DB::table('vessel_consumption_daily')->whereIn('vessel_id', self::IDS)->delete();
        DB::table('voyages')->whereIn('vessel_id', self::IDS)->delete();
        DB::table('trips')->whereIn('vessel_id', self::IDS)->delete();
        DB::table('vessels')->whereIn('vessel_id', self::IDS)->delete();
    }

    public function test_headline_counts_legs_and_trips_separately(): void
    {
        $tripId = $this->trip('MNA', '2026-01-01 08:00', '2026-01-05 10:00', 800, 18000, 70);
        $this->leg('MNA', 'JAKARTA', 'SURABAYA', '2026-01-01 08:00', '2026-01-02 20:00', 300, 6000, 3000, 30, $tripId);
        $this->leg('MNA', 'SURABAYA', 'BALIKPAPAN', '2026-01-03 06:00', '2026-01-05 10:00', 500, 6000, 3000, 40, $tripId);

        $headline = $this->scope()['headline'];

        $this->assertSame(2, $headline['legs']);
        $this->assertSame(1, $headline['trips'], 'Dua leg satu trip harus dihitung sebagai 2 leg dan 1 trip');
        $this->assertSame(800.0, $headline['total_nm']);
        $this->assertSame(22.5, $headline['avg_l_per_nm'], '18.000 L / 800 NM');
        $this->assertSame(70.0, $headline['at_sea_hours']);
        $this->assertSame(11.4, $headline['avg_speed_knots'], '800 NM / 70 jam berlayar');
    }

    public function test_efficiency_is_normalized_by_engine_power(): void
    {
        // MNA 300 NM dengan 4.500 L = 15 L/NM pada 1.000 kW → 15,0 L/NM/kW
        // MNB 600 NM dengan 18.000 L = 30 L/NM pada 3.000 kW → 10,0 L/NM/kW
        for ($i = 0; $i < 5; $i++) {
            $d = Carbon::parse('2026-02-01 08:00')->addDays($i * 3);
            $this->leg('MNA', 'JAKARTA', 'SURABAYA', $d->toDateTimeString(), $d->copy()->addHours(30)->toDateTimeString(), 300, 3000, 1500, 30);
            $this->leg('MNB', 'JAKARTA', 'SURABAYA', $d->toDateTimeString(), $d->copy()->addHours(60)->toDateTimeString(), 600, 12000, 6000, 60);
        }
        DB::table('vessels')->insert([
            ['vessel_id' => 'MNA', 'vessel_name' => 'MNA', 'vc_main_power' => 1000],
            ['vessel_id' => 'MNB', 'vessel_name' => 'MNB', 'vc_main_power' => 3000],
        ]);

        $rows = $this->scope('MNA', Carbon::parse('2026-02-01'), Carbon::parse('2026-02-28'))['efficiency'];
        $byVessel = collect($rows)->keyBy('vessel_id');

        $this->assertSame(15.0, $byVessel['MNA']['l_per_nm_per_kw']);
        $this->assertSame(10.0, $byVessel['MNB']['l_per_nm_per_kw']);
        $this->assertGreaterThan($byVessel['MNB']['l_per_nm_per_kw'], $byVessel['MNA']['l_per_nm_per_kw'],
            'MNA boros secara absolut (15 vs 30 tidak, 15 < 30) tapi boros per kW');
    }

    public function test_quality_panel_reports_every_excluded_row(): void
    {
        $this->leg('MNA', 'AMBON', 'TUAL', '2026-03-01 08:00', '2026-03-01 20:00', 300, 6000, 3000, 12);
        // Tidak ada keberangkatan
        DB::table('voyages')->insert([
            'source_key' => 'MNB-no-departure', 'vessel_id' => 'MNB', 'departure_port' => 'AMBON',
            'destination' => 'TUAL', 'departure_at' => null, 'arrival_at' => '2026-03-02 08:00',
            'distance_nm' => 300, 'total_mfo' => 100, 'total_hsd' => 100, 'source' => 'api',
            'arrival_payload' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Kecepatan mustahil: 300 NM dalam 1 jam
        $this->leg('MNC', 'TUAL', 'AMBON', '2026-03-03 08:00', '2026-03-03 09:00', 300, 6000, 3000, 1);

        $quality = $this->scope()['quality'];

        $this->assertSame(3, $quality['total']);
        $this->assertSame(1, $quality['used']);
        $this->assertSame(2, $quality['excluded']);
        $labels = array_column($quality['reasons'], 'label');
        $this->assertContains('Laporan keberangkatan tidak ditemukan', $labels);
        $this->assertContains('Kecepatan di luar 1–25 knot', $labels);
    }

    public function test_future_trips_are_not_reported_as_recent(): void
    {
        $this->trip('MNA', '2026-12-01 08:00', '2026-12-05 10:00', 400, 10000, 50);
        $this->trip('MNB', '2026-03-01 08:00', '2026-03-05 10:00', 400, 10000, 50);

        // Scope kapal, supaya kapal lain milik test lain tidak ikut terhitung.
        $mnb = $this->scope('MNB')['recent_trips'];
        $mna = $this->scope('MNA')['recent_trips'];

        $this->assertCount(1, $mnb, 'Trip MNB yang sudah selesai harus tampil');
        $this->assertSame('MNB', $mnb[0]['vessel_id']);
        $this->assertSame([], $mna, 'Trip yang berakhir di masa depan tidak boleh tampil');
    }

    public function test_wastage_uses_only_real_daily_fields(): void
    {
        DB::table('vessel_consumption_daily')->insert([
            ['report_date' => '2026-04-01', 'vessel_id' => 'MNA', 'session_type' => 'port',
                'me_mfo' => 1000, 'me_hsd' => 0, 'ae_mfo' => 0, 'ae_hsd' => 100,
                'boiler_mfo' => 0, 'boiler_hsd' => 0, 'genset_consum_hsd' => 50,
                'me_manuev_consum' => 25, 'selisih' => 30, 'excess_mefo' => 4,
                'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['report_date' => '2026-04-02', 'vessel_id' => 'MNA', 'session_type' => 'sea',
                'me_mfo' => 5000, 'me_hsd' => 0, 'ae_mfo' => 0, 'ae_hsd' => 0,
                'boiler_mfo' => 0, 'boiler_hsd' => 0, 'genset_consum_hsd' => 0,
                'me_manuev_consum' => 0, 'selisih' => 0, 'excess_mefo' => 0,
                'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $wastage = $this->scope(null, Carbon::parse('2026-04-01'), Carbon::parse('2026-04-30'))['wastage'];

        $this->assertSame(1150.0, $wastage['port_fuel_l']);
        $this->assertSame(1000.0, $wastage['me_in_port_l']);
        $this->assertSame(87.0, $wastage['me_in_port_pct']);
        $this->assertSame(50.0, $wastage['genset_l']);
        $this->assertSame(25.0, $wastage['manoeuvre_l']);
        $this->assertSame(30.0, $wastage['selisih_l']);
        $this->assertSame(4.0, $wastage['excess_l']);
    }

    public function test_scope_vessel_does_not_mix_fleet_data(): void
    {
        $this->leg('MNA', 'JAKARTA', 'SURABAYA', '2026-05-01 08:00', '2026-05-02 08:00', 300, 6000, 3000, 24);
        $this->leg('MNB', 'SURABAYA', 'BALIKPAPAN', '2026-05-01 08:00', '2026-05-03 08:00', 800, 9000, 4000, 48);

        $fleet = $this->scope(null, Carbon::parse('2026-05-01'), Carbon::parse('2026-05-31'));
        $mna = $this->scope('MNA', Carbon::parse('2026-05-01'), Carbon::parse('2026-05-31'));

        $this->assertSame(2, $fleet['headline']['legs']);
        $this->assertSame(1, $mna['headline']['legs']);
        $this->assertSame(300.0, $mna['headline']['total_nm']);
        $this->assertSame('vessel', $mna['scope']['type']);
        $this->assertSame(1, count($mna['routes']));
    }

    public function test_two_insight_services_never_disagree_on_l_per_nm(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $d = Carbon::parse('2026-07-01 08:00')->addDays($i * 3);
            $this->leg('MNA', 'JAKARTA', 'SURABAYA', $d->toDateTimeString(), $d->copy()->addHours(30)->toDateTimeString(), 300, 6000, 3000, 30);
        }
        // Tanpa departure_payload: tidak boleh dihitung oleh salah satu pun.
        DB::table('voyages')->insert([
            'source_key' => 'MNB-orphan', 'vessel_id' => 'MNB', 'departure_port' => 'AMBON',
            'destination' => 'TUAL', 'departure_at' => '2026-07-02 08:00', 'arrival_at' => '2026-07-02 20:00',
            'distance_nm' => 300, 'at_sea_hours' => 12, 'total_mfo' => 99999, 'total_hsd' => 0,
            'source' => 'api', 'arrival_payload' => '{}', 'departure_payload' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $from = Carbon::parse('2026-07-01');
        $to = Carbon::parse('2026-07-31');

        $new = $this->scope(null, $from, $to)['headline'];
        $old = app(\App\Services\BusinessInsights::class)->fleet($from, $to)['headline'];

        $this->assertSame($old['avg_l_per_nm'], $new['avg_l_per_nm'],
            'Dua layanan insight harus memakai himpunan baris yang sama');
        $this->assertSame((int) $old['voyages'], $new['legs']);
        $this->assertSame((float) $old['total_fuel_l'], (float) $new['total_fuel_l']);
    }

    public function test_quality_reasons_partition_the_rows_exactly(): void
    {
        // Satu baris = satu alasan. Kalau sebuah baris bisa dihitung dua kali,
        // jumlah "dipakai" + "tidak dipakai" tidak akan sama dengan total.
        $this->leg('MNA', 'AMBON', 'TUAL', '2026-03-01 08:00', '2026-03-01 20:00', 300, 6000, 3000, 12);
        $this->leg('MNB', 'AMBON', 'TUAL', '2026-03-02 08:00', '2026-03-02 20:00', 300, 6000, 3000, 12);
        // tanpa keberangkatan
        DB::table('voyages')->insert([
            'source_key' => 'MNC-no-dep', 'vessel_id' => 'MNC', 'departure_port' => 'AMBON',
            'destination' => 'TUAL', 'departure_at' => null, 'arrival_at' => '2026-03-03 08:00',
            'distance_nm' => 300, 'total_mfo' => 100, 'total_hsd' => 100, 'source' => 'api',
            'arrival_payload' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        // kecepatan mustahil
        $this->leg('MNA', 'TUAL', 'AMBON', '2026-03-04 08:00', '2026-03-04 09:00', 300, 6000, 3000, 1);

        $quality = $this->scope()['quality'];

        $this->assertSame(4, $quality['total']);
        $this->assertSame($quality['total'], $quality['used'] + $quality['excluded'],
            'Jumlah alasan harus tepat menutupi seluruh baris');
        $this->assertSame(2, $quality['used']);
        $this->assertSame(2, $quality['excluded']);
    }

    public function test_operations_reports_ton_mile_engine_load_and_cargo(): void
    {
        $d = Carbon::parse('2026-06-01 08:00');
        $this->leg('MNA', 'JAKARTA', 'SURABAYA', $d->toDateTimeString(),
            $d->copy()->addHours(30)->toDateTimeString(), 300, 6000, 3000, 30, null, 1000);
        DB::table('vessels')->insert(['vessel_id' => 'MNA', 'vessel_name' => 'MNA', 'vc_main_power' => 2000]);
        DB::table('vessel_consumption_daily')->insert([
            ['report_date' => '2026-06-01', 'vessel_id' => 'MNA', 'session_type' => 'sea',
                'me_mfo' => 3000, 'me_hsd' => 0, 'ae_mfo' => 0, 'ae_hsd' => 1000,
                'boiler_mfo' => 0, 'boiler_hsd' => 0, 'genset_consum_hsd' => 0,
                'daya_me_kw' => 1000, 'me_rpm' => 150, 'l_ae_rf' => 300, 'l_ae_rf_h' => 0,
                'total_rf' => 4, 'crane_duration' => 3, 'jml_crane' => 2,
                'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $ops = $this->scope('MNA', Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'))['operations'];

        // 300 NM × 1.000 ton = 300.000 ton-mile; 9.000 L / 300.000 = 0,03 L/ton-mile
        $this->assertSame(300000.0, $ops['ton_mile']['value']);
        $this->assertSame(0.03, $ops['ton_mile']['litres_per_ton_mile']);
        $this->assertSame(1, $ops['ton_mile']['voyages_with_tonnage']);

        // 1.000 kW keluaran / 2.000 kW terpasang = 50%
        $this->assertSame(50.0, $ops['engine_load']['load_pct']);
        $this->assertSame(150.0, $ops['engine_load']['mean_rpm']);

        $this->assertSame(300.0, $ops['cargo']['reefer_fuel_l']);
        $this->assertSame(30.0, $ops['cargo']['reefer_share_pct'], '300 L reefer dari 1.000 L AE HSD');
        $this->assertSame(75.0, $ops['cargo']['per_reefer_l'], '300 L untuk 4 unit reefer');
    }

    public function test_operations_degrade_gracefully_without_tonnage_or_power(): void
    {
        $d = Carbon::parse('2026-06-05 08:00');
        $this->leg('MNA', 'JAKARTA', 'SURABAYA', $d->toDateTimeString(),
            $d->copy()->addHours(30)->toDateTimeString(), 300, 6000, 3000, 30);

        $ops = $this->scope('MNA', Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'))['operations'];

        $this->assertNull($ops['ton_mile']['litres_per_ton_mile'], 'Tanpa tonase, intensitas tidak boleh dikarang');
        $this->assertNull($ops['engine_load']['load_pct'], 'Tanpa daya terpasang, beban tidak boleh dikarang');
        $this->assertSame(0, $ops['ton_mile']['voyages_with_tonnage']);
    }

    public function test_pairing_panel_separates_verified_from_unverifiable(): void
    {
        $this->leg('MNA', 'JAKARTA', 'SURABAYA', '2026-08-01 08:00', '2026-08-02 08:00', 300, 6000, 3000, 24);
        DB::table('voyages')->where('vessel_id', 'MNA')->update(['pairing_status' => 'terverifikasi']);
        $this->leg('MNB', 'AMBON', 'TUAL', '2026-08-03 08:00', '2026-08-04 08:00', 200, 3000, 1000, 24);
        DB::table('voyages')->where('vessel_id', 'MNB')->update(['pairing_status' => 'belum_ada_keberangkatan']);

        $pairing = $this->scope()['pairing'];

        $this->assertSame(2, $pairing['total']);
        $this->assertSame(1, $pairing['verified']);
        $labels = array_column($pairing['groups'], 'label');
        $this->assertContains('Terverifikasi', $labels);
        $this->assertContains('Belum ada laporan keberangkatan', $labels);
    }

    private function scope(?string $vesselId = null, ?Carbon $start = null, ?Carbon $end = null): array
    {
        return app(ManagementInsights::class)->scope(
            $vesselId,
            $start ?? Carbon::parse('2026-01-01'),
            $end ?? Carbon::parse('2026-12-31')
        );
    }

    private function leg(string $vessel, string $from, string $to, string $departed, string $arrived, float $nm, float $mfo, float $hsd, float $atSea, ?int $tripId = null, ?float $wbt = null): void
    {
        DB::table('voyages')->insert([
            'source_key' => $vessel.'-'.$from.'-'.$to.'-'.$arrived,
            'vessel_id' => $vessel, 'departure_port' => $from, 'destination' => $to,
            'departure_at' => $departed, 'arrival_at' => $arrived,
            'duration_hours' => (strtotime($arrived) - strtotime($departed)) / 3600,
            'distance_nm' => $nm, 'at_sea_hours' => $atSea,
            'average_speed_knots' => $nm / $atSea,
            'total_mfo' => $mfo, 'total_hsd' => $hsd, 'total_wbt' => $wbt,
            'mfo_at_sea' => $mfo, 'hsd_at_sea' => $hsd,
            'trip_id' => $tripId,
            'source' => 'api', 'arrival_payload' => '{}', 'departure_payload' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function trip(string $vessel, string $start, string $end, float $nm, float $fuel, float $atSea): int
    {
        return DB::table('trips')->insertGetId([
            'vessel_id' => $vessel, 'started_at' => $start, 'ended_at' => $end, 'leg_count' => 1,
            'route_chain' => 'A → B', 'total_nm' => $nm, 'total_mfo' => $fuel * 0.7, 'total_hsd' => $fuel * 0.3,
            'at_sea_hours' => $atSea, 'calendar_hours' => $atSea,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
