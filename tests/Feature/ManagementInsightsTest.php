<?php

namespace Tests\Feature;

use App\Services\ManagementInsights;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManagementInsightsTest extends TestCase
{

    public function test_crew_measurements_and_rob_corrections_do_not_require_clock_events(): void
    {
        $this->leg('MNA', 'JAKARTA', 'SURABAYA', '2026-01-01 08:00', '2026-01-02 08:00', 300, 6000, 3000, 24);
        DB::table('voyages')->where('vessel_id', 'MNA')->update([
            'remarks' => 'Main Bearing Temperature:No.1 72No.2 76. REVISI ROB HSD TANGGAL 1 JANUARI 2026 = 12345. Tambah LO ME : 15 liter',
        ]);

        $remarks = $this->scope('MNA')['remarks'];
        $this->assertCount(1, $remarks['bearing_temperatures']);
        $this->assertCount(1, $remarks['rob_revisions']);
        $this->assertSame(15.0, $remarks['oil_topups_l']);
        $this->assertSame([], $remarks['unknown_codes']);
    }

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
        $this->assertContains('Speed kalender di luar batas tinjauan 1–25 knot', $labels);
    }

    public function test_scope_vessel_does_not_mix_fleet_data(): void
    {
        $this->leg('MNA', 'JAKARTA', 'SURABAYA', '2026-05-01 08:00', '2026-05-02 08:00', 300, 6000, 3000, 24);
        $this->leg('MNB', 'SURABAYA', 'BALIKPAPAN', '2026-05-01 08:00', '2026-05-03 08:00', 800, 9000, 4000, 48);

        $fleet = $this->scope(null, Carbon::parse('2026-05-01'), Carbon::parse('2026-05-31'));
        $mna = $this->scope('MNA', Carbon::parse('2026-05-01'), Carbon::parse('2026-05-31'));

        $this->assertSame(2, $fleet['quality']['total']);
        $this->assertSame(1, $mna['quality']['total']);
        $this->assertSame(1, $mna['pairing']['total']);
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
        $this->assertContains('Pasangan berangkat–tiba ditemukan', $labels);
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
            'average_speed_knots' => $atSea > 0 ? $nm / $atSea : null,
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
