<?php

namespace Tests\Feature;

use App\Services\DailyAnomalyScan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DailyAnomalyScanTest extends TestCase
{
    public function test_valid_stopped_ship_and_signed_slip_do_not_create_automatic_warnings(): void
    {
        $this->row('DVA', '2026-04-01', 'sea', ['steam_time' => 10, 'steam_dist' => 0,
            'ship_speed' => 0, 'prop_slip' => -10.5, 'me_mfo' => 100]);
        $this->row('DVB', '2026-04-01', 'sea', ['steam_time' => 12, 'steam_dist' => 120,
            'ship_speed' => 10, 'prop_slip' => 25, 'me_mfo' => 100]);
        $this->row('DVC', '2026-04-01', 'port', ['me_mfo' => 0, 'ae_hsd' => 0, 'position' => null]);

        $this->assertSame([], $this->scan()['findings']);
    }

    private const IDS = ['DVA', 'DVB', 'DVC'];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('vessel_consumption_daily')->whereIn('vessel_id', self::IDS)->delete();
    }

    protected function tearDown(): void
    {
        DB::table('vessel_consumption_daily')->whereIn('vessel_id', self::IDS)->delete();
        parent::tearDown();
    }

    public function test_clean_row_produces_no_finding(): void
    {
        $this->row('DVA', '2026-04-01', 'sea', ['steam_time' => 12, 'steam_dist' => 120,
            'ship_speed' => 10, 'prop_slip' => 4, 'me_mfo' => 1000, 'ae_hsd' => 100, 'position' => null]);

        $scan = $this->scan();

        $this->assertSame(0, $scan['total_findings'], 'Laporan yang wajar tidak boleh menghasilkan temuan');
        $this->assertSame(1, $scan['rows_scanned']);
    }

    public function test_steam_time_above_25_hours_is_flagged(): void
    {
        $this->row('DVA', '2026-04-02', 'sea', ['steam_time' => 73.2, 'steam_dist' => 890,
            'ship_speed' => 12, 'prop_slip' => 4, 'me_mfo' => 1000]);

        $codes = $this->codes();

        $this->assertContains('steam_time', $codes);
        $this->assertStringContainsString('25 jam', $this->messageFor('steam_time'));
    }

    public function test_25_hour_report_is_not_flagged_as_overlong(): void
    {
        $this->row('DVA', '2026-04-02', 'sea', ['steam_time' => 25, 'steam_dist' => 250,
            'ship_speed' => 10, 'me_mfo' => 1000]);

        $this->assertNotContains('steam_time', $this->codes());
    }

    public function test_at_sea_day_with_zero_speed_is_an_observation_not_a_warning(): void
    {
        $this->row('DVA', '2026-04-03', 'sea', ['steam_time' => 10, 'steam_dist' => 0,
            'ship_speed' => 0, 'prop_slip' => 4, 'me_mfo' => 1000]);

        $this->assertSame([], $this->codes());
        $this->assertSame(1, $this->scan()['observations']['stationary_reports']);
    }

    public function test_slip_does_not_use_an_unconfirmed_universal_threshold(): void
    {
        $this->row('DVA', '2026-04-04', 'sea', ['steam_time' => 10, 'steam_dist' => 100,
            'ship_speed' => 10, 'prop_slip' => 100, 'me_mfo' => 1000]);
        $this->row('DVB', '2026-04-04', 'sea', ['steam_time' => 10, 'steam_dist' => 100,
            'ship_speed' => 10, 'prop_slip' => -10.5, 'me_mfo' => 1000]);

        $scan = $this->scan();
        $slips = array_values(array_filter($scan['findings'], fn ($f) => $f['code'] === 'slip_di_luar_wajar'));

        $this->assertSame([], $slips, 'Batas slip tiap kapal dan definisi sumber belum dikonfirmasi');
    }

    public function test_zero_fuel_day_is_an_observation_not_a_warning(): void
    {
        $this->row('DVA', '2026-04-05', 'port', ['steam_time' => 0, 'steam_dist' => 0,
            'ship_speed' => null, 'prop_slip' => null, 'me_mfo' => 0, 'ae_hsd' => 0, 'position' => 'SANDAR']);

        $this->assertSame([], $this->codes());
        $this->assertSame(1, $this->scan()['observations']['zero_fuel_reports']);
    }

    public function test_missing_position_is_coverage_information_not_wrong_session(): void
    {
        $this->row('DVA', '2026-04-06', 'port', ['steam_time' => 0, 'steam_dist' => 0,
            'ship_speed' => null, 'prop_slip' => null, 'me_mfo' => 500, 'position' => null]);

        $this->assertSame([], $this->codes());
        $this->assertSame(1, $this->scan()['observations']['missing_port_position']);
    }

    public function test_scan_reports_the_rob_coverage_gap(): void
    {
        $scan = $this->scan();

        $this->assertSame('In Port (14) dan At Sea (16)', $scan['documents']);
        $this->assertArrayHasKey('coverage_gap', $scan);
        $this->assertStringContainsString('sudah tersimpan', $scan['coverage_gap']['issue']);
    }

    public function test_vessel_scope_scans_only_that_vessel(): void
    {
        $this->row('DVA', '2026-04-07', 'sea', ['steam_time' => 30, 'steam_dist' => 100, 'ship_speed' => 5, 'me_mfo' => 100]);
        $this->row('DVB', '2026-04-07', 'sea', ['steam_time' => 40, 'steam_dist' => 100, 'ship_speed' => 5, 'me_mfo' => 100]);

        $scan = app(DailyAnomalyScan::class)->scan(
            \Carbon\Carbon::parse('2026-04-01'), \Carbon\Carbon::parse('2026-04-30'), 'DVA');

        $this->assertSame(1, $scan['rows_scanned']);
        $this->assertSame(['DVA'], array_values(array_unique(array_column($scan['findings'], 'vessel_id'))));
    }

    /** @return array<string, mixed> */
    private function scan(): array
    {
        return app(DailyAnomalyScan::class)->scan(
            \Carbon\Carbon::parse('2026-04-01'), \Carbon\Carbon::parse('2026-04-30'));
    }

    /** @return array<int, string> */
    private function codes(): array
    {
        return array_column($this->scan()['findings'], 'code');
    }

    private function messageFor(string $code): string
    {
        foreach ($this->scan()['findings'] as $finding) {
            if ($finding['code'] === $code) {
                return $finding['message'];
            }
        }

        return '';
    }

    /** @param array<string, mixed> $extra */
    private function row(string $vessel, string $date, string $session, array $extra): void
    {
        DB::table('vessel_consumption_daily')->insert(array_merge([
            'report_date' => $date, 'vessel_id' => $vessel, 'session_type' => $session,
            'departure' => 'SURABAYA', 'destination' => 'MAKASSAR',
            'me_mfo' => 0, 'me_hsd' => 0, 'ae_mfo' => 0, 'ae_hsd' => 0,
            'boiler_mfo' => 0, 'boiler_hsd' => 0, 'genset_consum_hsd' => 0,
            'steam_time' => 0, 'steam_dist' => null, 'ship_speed' => null, 'prop_slip' => null,
            'position' => null, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }
}
