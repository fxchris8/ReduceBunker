<?php

namespace Tests\Feature;

use App\Services\VesselPassages;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class VesselPassagesTest extends TestCase
{
    use DatabaseTransactions, SeedsMaritimeFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearMaritimeFixtures();
    }

    public function test_consecutive_at_sea_rows_on_one_route_are_one_passage_counted_in_days(): void
    {
        $this->sea('2026-06-01', 'MAKASSAR', 'MANOKWARI', 13.0, ['steam_time' => 1.5, 'steam_dist' => 20]);
        $this->sea('2026-06-02', 'MAKASSAR', 'MANOKWARI', 13.4);
        $this->sea('2026-06-03', 'MAKASSAR', 'MANOKWARI', 13.8);

        $route = $this->vessel()['routes'][0];

        $this->assertSame(['MAKASSAR', 'MANOKWARI', 1], [$route['origin'], $route['destination'], $route['passages']]);
        $this->assertSame(3, $route['items'][0]['days']);
        $this->assertSame(13.4, $route['items'][0]['speed']);
        $this->assertSame(49.5, $route['items'][0]['hours']);
        $this->assertCount(3, $route['items'][0]['rows']);
    }

    public function test_missing_report_date_does_not_split_a_passage_when_distance_to_go_keeps_falling(): void
    {
        $this->sea('2026-06-15', 'PALU', 'SURABAYA', 8, ['distance_to_go' => 500]);
        $this->sea('2026-06-16', 'PALU', 'SURABAYA', 8, ['distance_to_go' => 310]);
        $this->sea('2026-06-18', 'PALU', 'SURABAYA', 8, ['distance_to_go' => 40]);
        $this->fixtureVoyage(['departure_port' => 'PALU', 'destination' => 'SURABAYA',
            'departure_at' => '2026-06-14 20:00:00', 'arrival_at' => '2026-06-18 17:12:00', 'distance_nm' => 605]);

        $result = $this->vessel();
        $passage = $result['routes'][0]['items'][0];

        // Satu pelayaran dengan tiga laporan dan satu tanggal kosong: terpotong, jadi tidak ikut nilai tengah hari/jarak/BBM; kecepatannya tetap dipakai.
        $this->assertSame([1, 3, 0], [$result['headline']['passages'], $result['headline']['sea_days'], $result['headline']['complete_passages']]);
        $this->assertSame([3, true, 1], [$passage['days'], $passage['incomplete'], $passage['missing_days']]);
        $this->assertSame([8.0, null], [$result['routes'][0]['speed_median'], $result['routes'][0]['days_median']]);
        $this->assertSame(605.0, $passage['arrival_distance']);
        $this->assertSame(1950.0, array_sum(array_column($result['routes'][0]['items'], 'fuel_noon')));
    }

    public function test_same_route_sailed_again_is_a_new_passage_when_distance_to_go_rises(): void
    {
        $this->sea('2026-06-15', 'MERAK', 'BATAM', 9, ['distance_to_go' => 30]);
        $this->sea('2026-06-18', 'MERAK', 'BATAM', 9, ['distance_to_go' => 420]);

        $this->assertSame(2, $this->vessel()['headline']['passages']);
    }

    public function test_arrival_days_after_last_report_is_only_a_separate_source_reference(): void
    {
        $this->sea('2026-06-03', 'BERAU', 'SURABAYA', 9);
        $this->fixtureVoyage(['departure_port' => 'BERAU', 'destination' => 'SURABAYA',
            'departure_at' => '2026-06-02 15:00:00', 'arrival_at' => '2026-06-06 08:00:00', 'distance_nm' => 710]);

        $result = $this->vessel();
        $passage = $result['routes'][0]['items'][0];

        $this->assertSame([1, 0], [$result['headline']['passages'], $result['headline']['arrivals_not_shown']]);
        $this->assertSame([24.0, 216.0, 710.0], [$passage['hours'], $passage['distance'], $passage['arrival_distance']]);
    }

    public function test_route_change_or_date_gap_starts_a_new_passage(): void
    {
        $this->sea('2026-06-01', 'JAKARTA', 'SURABAYA', 12);
        $this->sea('2026-06-02', 'SURABAYA', 'MAKASSAR', 12);
        $this->sea('2026-06-06', 'SURABAYA', 'MAKASSAR', 12);

        $result = $this->vessel();

        $this->assertSame(3, $result['headline']['passages']);
        $this->assertSame(2, $result['headline']['routes']);
        $this->assertSame(3, $result['headline']['sea_days']);
    }

    public function test_impossible_speed_row_still_counts_as_a_day_but_not_in_the_speed(): void
    {
        $this->sea('2026-06-01', 'JAYAPURA', 'MAKASSAR', 16);
        $this->sea('2026-06-02', 'JAYAPURA', 'MAKASSAR', 765.79);
        $this->sea('2026-06-03', 'JAYAPURA', 'MAKASSAR', 17);

        $passage = $this->vessel()['routes'][0]['items'][0];

        $this->assertSame(3, $passage['days']);
        $this->assertSame(16.5, $passage['speed']);
        $this->assertSame(1, $passage['excluded_rows']);
        $this->assertFalse($passage['rows'][1]['counted']);
    }

    public function test_arrival_never_adds_assumed_noon_tail_or_replaces_at_sea_distance_and_fuel(): void
    {
        $this->sea('2026-06-01', 'MAKASSAR', 'MANOKWARI', 13, ['steam_time' => 24, 'steam_dist' => 312]);
        $this->sea('2026-06-02', 'MAKASSAR', 'MANOKWARI', 13, ['steam_time' => 24, 'steam_dist' => 312]);
        $this->fixtureVoyage(['departure_port' => 'MAKASSAR', 'destination' => 'MANOKWARI',
            'departure_at' => '2026-05-31 12:00:00', 'arrival_at' => '2026-06-02 16:30:00',
            // Awak kapal ini mengisi total perjalanan, bukan sisa: tidak boleh terhitung ganda.
            'at_sea_hours' => 52.5, 'distance_nm' => 682.5, 'total_mfo' => 6000, 'total_hsd' => 500]);

        $result = $this->vessel();
        $passage = $result['routes'][0]['items'][0];

        $this->assertSame([1, 2, 48.0], [$result['headline']['passages'],
            $result['headline']['sea_days'], $result['headline']['sea_hours']]);
        $this->assertSame(2, $passage['days']);
        $this->assertSame(48.0, $passage['hours']);
        $this->assertSame(624.0, $passage['distance']);
        $this->assertSame([52.5, 682.5], [$passage['arrival_hours'], $passage['arrival_distance']]);
        $this->assertSame('harian', $passage['distance_source']);
        $this->assertFalse($passage['incomplete']);
        $this->assertSame(1300.0, $passage['fuel_noon']);
        $this->assertSame(6500.0, $passage['fuel_arrival']);
        $this->assertSame(1300.0, $passage['fuel']);
    }

    public function test_arrival_distance_does_not_change_period_row_totals(): void
    {
        $this->sea('2026-06-03', 'AMBON', 'SURABAYA', 15, ['steam_dist' => 360]);
        $this->fixtureVoyage(['departure_port' => 'AMBON', 'destination' => 'SURABAYA',
            'departure_at' => '2026-06-01 10:00:00', 'arrival_at' => '2026-06-04 04:00:00', 'distance_nm' => 950]);

        $result = $this->vessel();

        $this->assertSame([24.0, 360.0, 950.0], [$result['routes'][0]['items'][0]['hours'],
            $result['routes'][0]['items'][0]['distance'], $result['routes'][0]['items'][0]['arrival_distance']]);
    }

    public function test_without_arrival_distance_is_the_sum_of_daily_rows(): void
    {
        $this->sea('2026-06-01', 'JAKARTA', 'SURABAYA', 12, ['steam_dist' => 200]);

        $passage = $this->vessel()['routes'][0]['items'][0];

        $this->assertSame(200.0, $passage['distance']);
        $this->assertSame('harian', $passage['distance_source']);
        $this->assertNull($passage['fuel_arrival']);
    }

    public function test_short_trips_from_arrival_reports_are_listed_apart_from_at_sea_passages(): void
    {
        $this->fixtureVoyage(['departure_port' => 'BIAK', 'destination' => 'SERUI', 'pairing_status' => 'terverifikasi',
            'departure_at' => '2026-06-10 20:00:00', 'arrival_at' => '2026-06-11 03:12:00',
            'at_sea_hours' => 108, 'distance_nm' => 108, 'total_mfo' => 900, 'total_hsd' => 100]);
        // Arrival tanpa keberangkatan atau terlalu panjang tidak boleh menjadi pelayaran pendek.
        $this->fixtureVoyage(['departure_port' => 'AMBON', 'destination' => 'SORONG',
            'departure_at' => '2026-06-12 08:00:00', 'arrival_at' => '2026-06-16 08:00:00',
            'at_sea_hours' => 3, 'distance_nm' => 900]);

        $result = $this->vessel();

        // Fokus At Sea: perjalanan tanpa laporan siang dicatat terpisah, tidak ikut jumlah pelayaran dan rute.
        $this->assertSame([0, 0, 1, 1], [$result['headline']['passages'], $result['headline']['routes'],
            $result['headline']['short_trips'], $result['headline']['arrivals_not_shown']]);
        $this->assertSame([], $result['routes']);
        $trip = $result['short_trips'][0];
        $this->assertSame(['BIAK', 0, 1000.0, 7.2], [$trip['origin'], $trip['days'], $trip['fuel_arrival'], $trip['arrival_hours']]);
        $this->assertNull($result['headline']['sea_hours']);
    }

    public function test_vessel_speed_is_the_cruise_speed_of_full_day_reports_same_as_the_simulation(): void
    {
        $this->threeCompletePassages();
        // Hari berangkat yang lambat tidak ikut kecepatan jelajah.
        $this->sea('2026-06-25', 'JAKARTA', 'BALI', 5, ['steam_time' => 10, 'steam_dist' => 50]);

        $result = $this->vessel();
        $fleet = collect(app(VesselPassages::class)->fleet(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30')))->keyBy('id');

        $this->assertSame([12.0, [10.0, 10.0, 12.0, 12.0, 14.0, 14.0]], [$result['headline']['speed'], $result['headline']['speed_values']]);
        $this->assertSame(12.0, $fleet['FIX']['speed']);
        $this->assertSame((new \App\Services\SpeedFuelSimulation)->normal($result['sea_rows'])['speed'], $result['headline']['speed']);
    }

    public function test_cumulative_reports_keep_their_speed_and_are_summed_per_day(): void
    {
        $this->sea('2026-06-01', 'JAKARTA', 'PADANG', 10, ['steam_time' => 14.6, 'steam_dist' => 146]);
        $this->sea('2026-06-02', 'JAKARTA', 'PADANG', 10, ['steam_time' => 38.6, 'steam_dist' => 386]);

        $passage = $this->vessel()['routes'][0]['items'][0];

        // Kenaikan 24 jam = pola kumulatif: dibaca per hari (14,6 + 24 jam), speed tetap sah.
        $this->assertSame([2, 38.6, 10.0, 0, 2],
            [$passage['days'], $passage['hours'], $passage['speed'], $passage['excluded_rows'], $passage['noted_rows']]);
        $this->assertSame(386.0, $passage['distance']);
    }

    public function test_written_speed_that_contradicts_distance_over_hours_is_not_used(): void
    {
        $this->sea('2026-06-01', 'SURABAYA', 'TARAKAN', 9.2);
        $this->sea('2026-06-02', 'SURABAYA', 'TARAKAN', 22.13, ['steam_time' => 18.1, 'steam_dist' => 166.9]);

        $passage = $this->vessel()['routes'][0]['items'][0];

        $this->assertSame([2, 9.2, 1], [$passage['days'], $passage['speed'], $passage['excluded_rows']]);
        $this->assertNotEmpty($passage['rows'][1]['metric_reasons']['speed']);
    }

    public function test_zero_written_speed_is_held_and_comparison_does_not_replace_source(): void
    {
        $this->sea('2026-06-01', 'JAKARTA', 'PADANG', 0, ['steam_time' => 24, 'steam_dist' => 240]);

        $passage = $this->vessel()['routes'][0]['items'][0];

        $this->assertSame([null, 1], [$passage['speed'], $passage['excluded_rows']]);
        $this->assertSame([0.0, 10.0, null], [$passage['rows'][0]['speed'],
            $passage['rows'][0]['derived_speed'], $passage['rows'][0]['speed_used']]);
    }

    public function test_report_shorter_than_an_hour_does_not_drag_the_average(): void
    {
        $this->sea('2026-06-01', 'JAKARTA', 'PADANG', 3, ['steam_time' => 0.1, 'steam_dist' => 0.3]);
        $this->sea('2026-06-02', 'JAKARTA', 'PADANG', 13);

        $this->assertSame(13.0, $this->vessel()['routes'][0]['items'][0]['speed']);
    }

    public function test_one_day_route_change_between_the_same_route_stays_inside_the_passage(): void
    {
        $this->sea('2026-06-10', 'JAKARTA', 'BITUNG', 12);
        $this->sea('2026-06-11', 'JAKARTA', 'SURABAYA', 12);
        $this->sea('2026-06-12', 'JAKARTA', 'BITUNG', 12);

        $result = $this->vessel();
        $row = $result['routes'][0]['items'][0]['rows'][1];

        // Satu pelayaran Jakarta → Bitung tiga hari; tidak ada rute Jakarta → Surabaya yang muncul.
        $this->assertSame([1, 1, 3, 1], [$result['headline']['passages'], $result['headline']['routes'],
            $result['headline']['sea_days'], $result['headline']['complete_passages']]);
        $this->assertSame(['SURABAYA', 12.0], [$row['source_destination'], $result['headline']['speed']]);
        $this->assertStringContainsString('Rute tertulis JAKARTA → SURABAYA', $row['note']);
        $this->assertSame([null, null], [$result['routes'][0]['items'][0]['rows'][0]['note'], $result['routes'][0]['items'][0]['rows'][2]['note']]);
    }

    public function test_short_trip_needs_an_undisputed_departure(): void
    {
        $this->fixtureVoyage(['departure_port' => 'BIAK', 'destination' => 'SERUI', 'pairing_status' => 'perlu_ditinjau',
            'departure_at' => '2026-06-10 20:00:00', 'arrival_at' => '2026-06-11 03:12:00', 'distance_nm' => 108]);

        $result = $this->vessel();

        $this->assertSame([0, 1], [$result['headline']['passages'], $result['headline']['arrivals_not_shown']]);
    }

    public function test_missing_arrival_distance_remains_null_in_source_reference(): void
    {
        $this->sea('2026-06-01', 'JAKARTA', 'SURABAYA', 10);
        $this->fixtureVoyage(['departure_at' => '2026-05-31 08:00:00', 'arrival_at' => '2026-06-02 08:00:00',
            'distance_nm' => null]);

        $passage = $this->vessel()['routes'][0]['items'][0];

        $this->assertNull($passage['arrival_distance']);
        $this->assertSame(240.0, $passage['distance']);
    }

    public function test_over_long_report_that_is_not_cumulative_does_not_lend_its_speed(): void
    {
        // Pola ODI Juli 2026: 36 jam untuk 177,7 NM pada laporan pertama, lalu 35 jam pada hari berikutnya.
        $this->sea('2026-06-01', 'SORONG', 'JAYAPURA', 4.94, ['steam_time' => 36, 'steam_dist' => 177.7]);
        $this->sea('2026-06-02', 'SORONG', 'JAYAPURA', 16.71, ['steam_time' => 24, 'steam_dist' => 401]);

        $passage = $this->vessel()['routes'][0]['items'][0];

        $this->assertSame([2, 16.71, 1, null], [$passage['days'], $passage['speed'], $passage['excluded_rows'], $passage['hours']]);
        $this->assertNotEmpty($passage['rows'][0]['metric_reasons']['speed']);
    }

    public function test_route_figures_use_the_middle_passage_not_the_mean(): void
    {
        foreach ([['2026-06-01', 10], ['2026-06-05', 11], ['2026-06-09', 24]] as [$date, $speed]) {
            $this->sea($date, 'JAKARTA', 'SURABAYA', $speed);
            // Boundary port events explain each interval; these are separate source groups.
            $this->fixtureDaily(['report_date' => Carbon::parse($date)->addDay()->toDateString(), 'session_type' => 'port']);
        }

        $route = $this->vessel()['routes'][0];

        $this->assertSame(3, $route['passages']);
        $this->assertSame(11.0, $route['speed_median']);
        $this->assertSame([10.0, 24.0], [$route['speed_min'], $route['speed_max']]);
        $this->assertSame(1.0, $route['days_median']);
    }

    public function test_passage_that_ended_before_the_period_is_left_out_and_port_days_are_counted(): void
    {
        $this->sea('2026-05-30', 'JAKARTA', 'SURABAYA', 12);
        $this->sea('2026-06-02', 'SURABAYA', 'MAKASSAR', 12);
        $this->fixtureDaily(['report_date' => '2026-06-03', 'session_type' => 'port']);
        $this->fixtureDaily(['report_date' => '2026-06-04', 'session_type' => 'port']);

        $result = $this->vessel();

        $this->assertSame(1, $result['headline']['passages']);
        $this->assertSame(2, $result['headline']['port_days']);
    }

    public function test_passage_arriving_just_after_the_period_keeps_its_days_at_sea(): void
    {
        $this->sea('2026-06-29', 'JAKARTA', 'SURABAYA', 12);
        $this->sea('2026-06-30', 'JAKARTA', 'SURABAYA', 12);
        $this->fixtureVoyage(['departure_at' => '2026-06-28 20:00:00', 'arrival_at' => '2026-07-01 03:00:00']);

        $result = $this->vessel();

        $this->assertSame([1, 2, 0], [$result['headline']['passages'], $result['headline']['sea_days'], $result['headline']['arrivals_not_shown']]);
    }

    public function test_fleet_lists_one_row_per_vessel(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->sea('2026-06-01', 'JAKARTA', 'SURABAYA', 12);
        $this->sea('2026-06-02', 'JAKARTA', 'SURABAYA', 12);

        $fleet = app(VesselPassages::class)->fleet(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'));
        $row = collect($fleet)->firstWhere('id', 'FIX');

        $this->assertSame(['SPIL FIXTURE', 1, 1, 2, 12.0], [$row['name'], $row['routes'], $row['passages'], $row['sea_days'], $row['speed']]);
    }

    public function test_context_rows_do_not_inflate_days_fuel_or_hours_and_clipped_groups_do_not_enter_medians(): void
    {
        foreach (['2026-05-31', '2026-06-01', '2026-06-02', '2026-06-03'] as $date) {
            $this->sea($date, 'JAKARTA', 'PADANG', 10);
        }

        $result = app(VesselPassages::class)->forVessel('FIX', Carbon::parse('2026-06-01'), Carbon::parse('2026-06-02'));
        $passage = $result['routes'][0]['items'][0];

        $this->assertSame([2, 48.0, 480.0, 1300.0],
            [$passage['days'], $passage['hours'], $passage['distance'], $passage['fuel']]);
        $this->assertSame(['2026-06-01', '2026-06-02'], array_column($passage['rows'], 'date'));
        $this->assertTrue($passage['incomplete']);
        $this->assertSame(10.0, $result['headline']['speed']);
        $this->assertNull($result['routes'][0]['fuel_median']);
    }

    public function test_all_short_reports_are_held_without_fallback_and_keep_days_and_fuel(): void
    {
        $this->sea('2026-06-01', 'JAKARTA', 'PADANG', 10, ['steam_time' => 0.2, 'steam_dist' => 2]);
        $this->sea('2026-06-02', 'JAKARTA', 'PADANG', 10, ['steam_time' => 0.5, 'steam_dist' => 5]);

        $result = $this->vessel();
        $passage = $result['routes'][0]['items'][0];

        $this->assertSame([2, 2, null, 1300.0, 0.7],
            [$passage['days'], $passage['excluded_rows'], $passage['speed'], $passage['fuel'], $passage['hours']]);
        $this->assertNull($result['headline']['speed']);
    }

    public function test_nullable_total_has_explicit_subtotal_coverage_instead_of_becoming_zero(): void
    {
        $this->sea('2026-06-01', 'JAKARTA', 'PADANG', 10);
        $this->sea('2026-06-02', 'JAKARTA', 'PADANG', 10, ['steam_time' => 30, 'steam_dist' => 100]);

        $result = $this->vessel();
        $passage = $result['routes'][0]['items'][0];

        $this->assertSame([null, 24.0, 1, null, 240.0, 1], [$passage['hours'], $passage['hours_known'],
            $passage['hours_used_rows'], $passage['distance'], $passage['distance_known'], $passage['distance_used_rows']]);
        $this->assertSame([null, 24.0, 1], [$result['headline']['sea_hours'],
            $result['headline']['sea_hours_known'], $result['headline']['hours_used_rows']]);
    }

    public function test_departure_arrival_and_port_reports_on_report_dates_do_not_split_a_passage(): void
    {
        // LUZ Makassar → Manokwari, September 2026: satu pelayaran empat hari.
        $this->sea('2026-06-09', 'MAKASSAR', 'MANOKWARI', 13.67, ['steam_time' => 1.5, 'steam_dist' => 20.5]);
        $this->sea('2026-06-10', 'MAKASSAR', 'MANOKWARI', 13.44, ['steam_dist' => 322.6]);
        $this->sea('2026-06-11', 'MAKASSAR', 'MANOKWARI', 13.04, ['steam_time' => 23, 'steam_dist' => 299.9]);
        $this->sea('2026-06-12', 'MAKASSAR', 'MANOKWARI', 13.91, ['steam_dist' => 333.8]);
        $this->fixtureDaily(['report_date' => '2026-06-09', 'session_type' => 'port']);
        $this->fixtureDeparture(['destination' => 'MANOKWARI', 'departed_at' => '2026-06-09 10:30:00']);
        $this->fixtureVoyage(['departure_port' => 'MAKASSAR', 'destination' => 'MANOKWARI',
            'departure_at' => '2026-06-09 10:30:00', 'arrival_at' => '2026-06-12 16:30:00', 'distance_nm' => 1040.9]);

        $result = $this->vessel();
        $route = $result['routes'][0];

        $this->assertSame([1, 1, 4], [$result['headline']['passages'], $result['headline']['complete_passages'], $result['headline']['sea_days']]);
        $this->assertSame([4, 72.5, 976.8, false], [$route['items'][0]['days'], $route['items'][0]['hours'], $route['items'][0]['distance'], $route['items'][0]['incomplete']]);
        $this->assertSame([4.0, 13.52], [$route['days_median'], $route['speed_median']]);
        $this->assertSame(1040.9, $route['items'][0]['arrival_distance']);
        // Laporan tiba/berangkat di tanggal yang sama bukan catatan pada laporan harian.
        $this->assertSame([0, 0], [$route['items'][0]['noted_rows'], $result['headline']['noted_rows']]);
    }

    public function test_ship_rows_use_the_same_metric_decisions_as_the_assessment(): void
    {
        $this->sea('2026-06-01', 'JAKARTA', 'PADANG', 0, ['steam_dist' => 240]);
        $this->sea('2026-06-02', 'JAKARTA', 'PADANG', 11, ['steam_time' => 0.5, 'steam_dist' => 5.5]);
        $expected = app(\App\Services\AtSeaAssessment::class)->forPeriod(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'), 'FIX');

        foreach ($this->vessel()['routes'][0]['items'][0]['rows'] as $row) {
            $assessmentRow = $expected['rows_by_id'][$row['id']];
            $this->assertSame($assessmentRow['speed_used'], $row['speed_used']);
            $this->assertSame($assessmentRow['metric_reasons'], $row['metric_reasons']);
            $this->assertSame($assessmentRow['finding_ids'], $row['finding_ids']);
            $this->assertSame($assessmentRow['speed'], $row['speed']);
        }
    }

    public function test_vessel_page_explains_source_comparison_metric_holds_and_nullable_totals(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $this->sea('2026-06-01', 'JAKARTA', 'PADANG', 0, ['steam_dist' => 240]);
        $this->sea('2026-06-02', 'JAKARTA', 'PADANG', 10, ['steam_time' => 30, 'steam_dist' => 100]);
        $user = new \App\Models\User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        $this->actingAs($user)->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')
            ->assertOk()->assertSee('Pelayaran')->assertSee('Speed tertulis')->assertSee('Jarak ÷ jam')
            ->assertSee('Tidak dipakai: speed')->assertSeeInOrder(['Hari di laut', 'jam berlayar belum bisa dijumlahkan. Yang terbaca 24,0 jam'])
            ->assertSee('1 dari 2 laporan')->assertSee('belum ada kecepatan sah')->assertSee('JAKARTA → PADANG')
            ->assertSee('data-quality="notes" href="'.e(route('report.analysis.checks', ['vessel_id' => 'FIX', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30'])).'"', false)
            ->assertDontSee('Kelompok laporan')->assertDontSee('memenuhi kelengkapan median')->assertDontSee('ID sumber');
    }

    public function test_arrival_on_the_first_report_date_of_the_next_route_belongs_to_the_previous_passage(): void
    {
        // Pola nyata BKU Tangkiang → Baubau, Agustus 2026: tiba dini hari, siangnya sudah berlayar ke rute berikutnya.
        $this->sea('2026-06-04', 'TANGKIANG', 'BAUBAU', 9);
        $this->fixtureVoyage(['departure_port' => 'TANGKIANG', 'destination' => 'BAUBAU', 'pairing_status' => 'terverifikasi',
            'departure_at' => '2026-06-04 02:00:00', 'arrival_at' => '2026-06-05 01:39:00', 'distance_nm' => 210]);
        $this->sea('2026-06-05', 'BAUBAU', 'KENDARI', 9);

        $result = $this->vessel();
        $first = collect($result['routes'])->firstWhere('origin', 'TANGKIANG')['items'][0];

        $this->assertSame([2, 0], [$result['headline']['passages'], $result['headline']['arrivals_not_shown']]);
        $this->assertSame([1, 210.0], [$first['days'], $first['arrival_distance']]);
    }

    public function test_vessel_page_does_not_print_an_empty_subtotal_when_no_report_can_be_summed(): void
    {
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        // Jam lebih dari 25 yang tidak berpola kumulatif (naik 1–2 jam): tidak ada yang bisa dijumlahkan.
        foreach ([30, 31, 33] as $index => $hours) {
            $this->sea(sprintf('2026-06-%02d', $index + 1), 'TANGKIANG', 'SURABAYA', 9, ['steam_time' => $hours, 'steam_dist' => $hours * 9]);
        }
        $user = new \App\Models\User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        $this->actingAs($user)->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')
            ->assertOk()->assertSeeInOrder(['Jam berlayar', 'belum bisa dijumlahkan', 'Kecepatan'])->assertSee('lebih dari batas 25 jam')
            ->assertSee('lebih dari 25 jam, kosong, negatif, atau tidak masuk akal dibanding jaraknya')->assertDontSee('0 dari 3 laporan');
    }

    public function test_arrival_with_a_noon_report_inside_its_trip_is_never_a_report_free_short_passage(): void
    {
        // Pola RAH 20 Okt 2025: laporan tiba SEMARANG → JAKARTA, laporan di laut TANJUNG EMAS → TANJUNG PRIOK.
        $this->sea('2026-06-10', 'TANJUNG EMAS', 'TANJUNG PRIOK', 10);
        $this->fixtureVoyage(['departure_port' => 'SEMARANG', 'destination' => 'JAKARTA', 'pairing_status' => 'terverifikasi',
            'departure_at' => '2026-06-10 07:12:00', 'arrival_at' => '2026-06-11 06:54:00', 'distance_nm' => 260]);

        $result = $this->vessel();

        $this->assertSame([1, 1, 1], [$result['headline']['passages'], $result['headline']['routes'], $result['headline']['arrivals_not_shown']]);
        $this->assertSame('TANJUNG EMAS', $result['routes'][0]['origin']);
    }

    public function test_passage_before_the_period_keeps_its_arrival_out_of_the_short_passages(): void
    {
        // Pola PST 15–16 Okt 2025: laporan di laut sehari sebelum tanggal awal, tiba di dalam periode.
        $this->sea('2026-05-31', 'SURABAYA', 'SAMPIT', 10);
        $this->fixtureVoyage(['departure_port' => 'SURABAYA', 'destination' => 'SAMPIT', 'pairing_status' => 'terverifikasi',
            'departure_at' => '2026-05-31 04:48:00', 'arrival_at' => '2026-06-01 05:24:00', 'distance_nm' => 230]);

        $result = $this->vessel();

        $this->assertSame([0, 0], [$result['headline']['passages'], $result['headline']['arrivals_not_shown']]);
    }

    public function test_renamed_departure_stays_one_passage_named_by_the_most_reported_route(): void
    {
        $this->sea('2026-06-01', 'SELAT MAKASAR', 'BITUNG', 11.58, ['steam_dist' => 277.9, 'distance_to_go' => 600]);
        $this->sea('2026-06-02', 'SURABAYA', 'BITUNG', 11.65, ['steam_dist' => 279.6, 'distance_to_go' => 320.4]);
        $this->sea('2026-06-03', 'SURABAYA', 'BITUNG', 11.6, ['steam_dist' => 278.4, 'distance_to_go' => 42]);
        $this->fixtureVoyage(['departure_port' => 'SURABAYA', 'destination' => 'BITUNG', 'departure_at' => '2026-05-31 10:00:00',
            'arrival_at' => '2026-06-03 16:00:00', 'distance_nm' => 880]);

        $result = $this->vessel();

        $this->assertSame([1, 1, 3], [$result['headline']['passages'], $result['headline']['routes'], $result['headline']['sea_days']]);
        $this->assertSame(['SURABAYA', 'BITUNG', 880.0], [$result['routes'][0]['origin'], $result['routes'][0]['destination'],
            $result['routes'][0]['items'][0]['arrival_distance']]);
    }

    public function test_tied_written_routes_keep_the_first_reports_route(): void
    {
        $this->sea('2026-06-01', 'SELAT MAKASAR', 'BITUNG', 11.58, ['steam_dist' => 277.9, 'distance_to_go' => 600]);
        $this->sea('2026-06-02', 'SELAT SELAYAR', 'BITUNG', 11.65, ['steam_dist' => 279.6, 'distance_to_go' => 320.4]);

        $this->assertSame('SELAT MAKASAR', $this->vessel()['routes'][0]['origin']);
    }

    public function test_fleet_marks_vessel_codes_missing_from_the_vessel_list(): void
    {
        $this->fixtureVessel('FIA', 'KM FIXTURE A');
        $this->sea('2026-06-01', 'JAKARTA', 'SURABAYA', 12);
        $this->fixtureDaily(['vessel_id' => 'FIA', 'report_date' => '2026-06-01', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA']);

        $fleet = collect(app(VesselPassages::class)->fleet(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30')))->keyBy('id');

        $this->assertSame([true, false], [$fleet['FIA']['in_master'], $fleet['FIX']['in_master']]);
    }

    public function test_vessel_page_names_both_reports_of_the_last_date_and_explains_double_counted_days(): void
    {
        // Tanggal kosong 2 Juni membuat pelayaran terpotong; 3 Juni punya laporan di laut dan di pelabuhan.
        $this->sea('2026-06-01', 'AMBON', 'MARUNI', 11, ['distance_to_go' => 600]);
        $this->sea('2026-06-03', 'AMBON', 'MARUNI', 11, ['distance_to_go' => 72]);
        $this->fixtureDaily(['report_date' => '2026-06-03', 'session_type' => 'port', 'position' => 'AMBON',
            'steam_time' => 0, 'steam_dist' => 0, 'ship_speed' => null]);
        $user = new \App\Models\User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        $this->actingAs($user)->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSee('Di laut, AMBON → MARUNI')->assertSee('Di pelabuhan, AMBON')
            ->assertSee('1 tanggal punya laporan At Sea dan In Port sekaligus')
            ->assertSee('terpotong oleh tanggal tanpa laporan atau oleh batas tanggal pilihan')->assertDontSee('rute berubah sehari');
    }

    public function test_remaining_fuel_far_below_the_vessels_usual_is_not_shown_as_litres(): void
    {
        foreach (['2026-06-01', '2026-06-02', '2026-06-03', '2026-06-04'] as $i => $date) {
            $this->sea($date, 'AMBON', 'MARUNI', 11, ['rob_mfo' => 24000 - 600 * $i, 'rob_hsd' => 9000 - 50 * $i]);
        }
        $page = fn () => $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk();
        $page()->assertSee('Sisa MFO 22.200 L')->assertSee('HSD 8.850 L')->assertDontSee('tidak wajar');

        // Laporan terakhir menulis sisa dengan titik ribuan atau m³ (12,1 dan 39,9): dibaca 12.100 dan 39.900 L, sesuai kebiasaan kapal.
        $this->fixtureDaily(['report_date' => '2026-06-06', 'session_type' => 'port', 'position' => 'AMBON', 'steam_time' => 0, 'steam_dist' => 0,
            'ship_speed' => null, 'rob_mfo' => 12.1, 'rob_hsd' => 39.9]);

        $page()->assertSee('Sisa MFO 12.100 L')->assertSee('HSD 39.900 L')->assertSee('dibaca ×1.000')->assertSee('Tertulis 12,1')
            ->assertDontSee('tidak wajar')->assertDontSee('Sisa MFO 12 L');

        // Angka acak (pola DUM): ×1.000 pun jauh dari kebiasaan, jadi tetap "tidak wajar" tanpa satuan.
        $this->fixtureDaily(['report_date' => '2026-06-07', 'session_type' => 'port', 'position' => 'AMBON', 'steam_time' => 0, 'steam_dist' => 0,
            'ship_speed' => null, 'rob_mfo' => 1, 'rob_hsd' => 8800]);

        $page()->assertSee('Sisa MFO 1,0')->assertSee('tidak wajar')->assertSee('HSD 8.800 L')->assertDontSee('Sisa MFO 1.000 L');
    }

    public function test_vessel_months_hold_rates_per_month(): void
    {
        $this->sea('2026-06-29', 'JAKARTA', 'SURABAYA', 10, ['distance_to_go' => 600]);
        $this->sea('2026-06-30', 'JAKARTA', 'SURABAYA', 10, ['distance_to_go' => 360]);
        $this->sea('2026-07-01', 'JAKARTA', 'SURABAYA', 10, ['distance_to_go' => 120]);

        $months = app(VesselPassages::class)->forVessel('FIX', Carbon::parse('2026-06-01'), Carbon::parse('2026-07-31'))['months'];

        $this->assertSame(['2026-06', '2026-07'], array_column($months, 'month'));
        $this->assertSame([2, 1], [$months[0]['rates']['per_nm']['reports'], $months[1]['rates']['per_nm']['reports']]);
        $this->assertEqualsWithDelta(500 / 240, $months[1]['rates']['per_nm']['me_mfo'], 1e-9);
    }

    public function test_route_gives_mfo_and_hsd_of_one_passage_separately(): void
    {
        foreach (['2026-06-01' => 500, '2026-06-05' => 700] as $date => $meMfo) {
            $this->sea($date, 'JAKARTA', 'SURABAYA', 10, ['me_mfo' => $meMfo]);
            $this->fixtureDaily(['report_date' => Carbon::parse($date)->addDay()->toDateString(), 'session_type' => 'port']);
        }

        $route = $this->vessel()['routes'][0];

        // MFO = M/E + A/E 100 (600 dan 800 → nilai tengah 700); HSD = boiler 50.
        $this->assertSame([700.0, 50.0], [$route['fuel_mfo_median'], $route['fuel_hsd_median']]);
    }

    public function test_fleet_rows_of_fixed_fuel_vessels_carry_their_signals(): void
    {
        foreach (['01' => 500, '02' => 510, '03' => 490, '04' => 505, '05' => 495, '06' => 500, '07' => 900] as $month => $meMfo) {
            foreach (range(1, 5) as $day) {
                $this->sea(sprintf('2026-%s-%02d', $month, $day), 'JAKARTA', 'SURABAYA', 10, ['me_mfo' => $meMfo]);
            }
        }

        $row = collect(app(VesselPassages::class)->fleet(Carbon::parse('2026-01-01'), Carbon::parse('2026-07-31')))->firstWhere('id', 'FIX');

        $this->assertArrayNotHasKey('patterns', $row);
        // Ditulis 21 L per jam lalu 37,5 L per jam: dihitung seperti kapal lain, jadi Juli tampak lebih boros pada kecepatan yang sama.
        $me = collect($row['recent_signals'])->firstWhere('metric', 'me_nm');
        $this->assertSame(['2026-07', 'atas', 'boros'], [$me['month'], $me['direction'], $me['meaning']['kind']]);
        $this->assertEqualsWithDelta(80.0, $me['meaning']['pct'], 1e-9);
    }

    public function test_passage_with_invalid_fuel_leaves_only_the_fuel_median(): void
    {
        foreach (['2026-06-01' => 500, '2026-06-05' => 0] as $date => $meMfo) {
            // 5 Jun: Kapal berlayar, tetapi BBM mesin utama ditulis 0, jadi BBM pelayaran itu kurang dari sebenarnya.
            $this->sea($date, 'JAKARTA', 'SURABAYA', 10, ['me_mfo' => $meMfo]);
            $this->fixtureDaily(['report_date' => Carbon::parse($date)->addDay()->toDateString(), 'session_type' => 'port']);
        }

        $route = $this->vessel()['routes'][0];

        $this->assertSame([2, 2], [$route['passages'], $route['complete_passages']]);
        $this->assertSame(['2026-06-05' => false, '2026-06-01' => true], array_column($route['items'], 'fuel_ok', 'start'));
        $this->assertSame([1.0, 240.0, 650.0], [$route['days_median'], $route['distance_median'], $route['fuel_median']]);
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSee('data-passage-status="bbm-tidak-sah"', false)
            ->assertSee('Tidak dipakai untuk nilai tengah BBM:</strong> 5 Jun 2026', false);
    }

    public function test_passage_whose_distance_to_go_rises_stays_whole_but_leaves_the_medians(): void
    {
        // Pola HAS 24–25 Sep 2026: 5 NM sebelum tiba, esoknya 414,5 NM pada rute tertulis yang sama.
        $this->sea('2026-06-10', 'MERAUKE', 'AMBON', 10, ['distance_to_go' => 245]);
        $this->sea('2026-06-11', 'MERAUKE', 'AMBON', 10, ['distance_to_go' => 5]);
        $this->sea('2026-06-12', 'MERAUKE', 'AMBON', 10, ['distance_to_go' => 414.5]);

        $result = $this->vessel();
        $passage = $result['routes'][0]['items'][0];

        $this->assertSame([1, 3, 0], [$result['headline']['passages'], $passage['days'], $result['headline']['complete_passages']]);
        $this->assertTrue($passage['distance_rise']);
        $this->assertSame([10.0, null], [$result['routes'][0]['speed_median'], $result['routes'][0]['days_median']]);
    }

    public function test_vessel_page_explains_every_number_with_its_source_values(): void
    {
        // Pola nyata LUZ Makassar → Manokwari, 9–12 Sep 2026.
        foreach ([['2026-06-09', 1.5, 20.5, 13.67], ['2026-06-10', 24, 322.6, 13.44], ['2026-06-11', 23, 299.9, 13.04], ['2026-06-12', 24, 333.8, 13.91]] as [$date, $hours, $nm, $speed]) {
            $this->sea($date, 'MAKASSAR', 'MANOKWARI', $speed, ['steam_time' => $hours, 'steam_dist' => $nm]);
        }
        $this->fixtureVoyage(['departure_port' => 'MAKASSAR', 'destination' => 'MANOKWARI', 'departure_at' => '2026-06-09 10:30:00',
            'arrival_at' => '2026-06-12 16:30:00', 'distance_nm' => 1040.9, 'total_mfo' => 8035, 'total_hsd' => 0]);

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSee('Cara hitung')->assertSee('1,5 + 24,0 + 23,0 + 24,0')->assertSee('20,5 + 322,6 + 299,9 + 333,8')
            ->assertSee('(13,67 + 13,44 + 13,04 + 13,91) ÷ 4 = 13,52')->assertSee('976,8 ÷ 72,5 = 13,47')
            ->assertSee('Total hari di laut')->assertSee('Data pendukung (bukan At Sea)')->assertSee('1.041 NM')
            ->assertSee('Kecepatan tiap pelayaran ada di tabel rute')
            ->assertDontSee('Menurut laporan tiba');
    }

    public function test_route_and_vessel_rates_include_valid_reports_of_cut_passages(): void
    {
        $this->completeAndCutPassage(10, 10);

        $result = $this->vessel();
        $route = $result['routes'][0];

        $this->assertSame([1, 2, 4], [$route['complete_passages'], $route['passages'], $route['rates']['per_nm']['reports']]);
        $this->assertEqualsWithDelta(2600 / 960, $route['rates']['per_nm']['total'], 1e-9);
        $this->assertEqualsWithDelta(2.5, $route['rates']['per_nm']['mfo'], 1e-9);
        // BBM per 24 jam layar 650 L; HSD per hari = HSD mesin bantu (boiler 50 L).
        $this->assertSame([650.0, 50.0], [$route['rates']['per_24h']['total'], $route['rates']['per_day']['hsd']]);
        $this->assertSame($route['rates'], $result['headline']['rates']);
        $this->assertCount(4, $result['sea_rows']);
    }

    public function test_vessel_and_route_speed_use_every_passage_with_a_speed(): void
    {
        $this->completeAndCutPassage(10, 14);

        $result = $this->vessel();

        // Rute: nilai tengah pelayaran; kapal: kecepatan jelajah dari laporan berlayar 20–25 jam.
        $this->assertSame([12.0, 12.0, [10.0, 10.0, 14.0, 14.0]], [$result['routes'][0]['speed_median'], $result['headline']['speed'], $result['headline']['speed_values']]);
    }

    public function test_fleet_rows_and_vessel_carry_the_fleet_from_the_database(): void
    {
        \Illuminate\Support\Facades\DB::table('maritime_vessel_fleets')->insert(['vessel_id' => 'FIX', 'fleet' => 'G']);
        $this->sea('2026-06-02', 'JAKARTA', 'SURABAYA', 10);
        $this->fixtureDaily(['vessel_id' => 'FIB', 'report_date' => '2026-06-02', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA']);

        $fleet = collect(app(VesselPassages::class)->fleet(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30')))->keyBy('id');

        $this->assertSame(['G', null, 'G'], [$fleet['FIX']['fleet'], $fleet['FIB']['fleet'], $this->vessel()['fleet']]);
    }

    public function test_route_middle_values_say_how_many_complete_passages_lack_that_value(): void
    {
        $this->threeCompletePassages();
        // Pelayaran kedua JAKARTA → SURABAYA punya laporan 30 jam: lengkap, tetapi jaraknya tidak bisa dijumlahkan.
        $this->sea('2026-06-20', 'JAKARTA', 'SURABAYA', 10, ['steam_time' => 30, 'steam_dist' => 300]);
        $this->sea('2026-06-21', 'JAKARTA', 'SURABAYA', 10);

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSee('Jarak (NM): 480,0 → hanya satu pelayaran. Sebanyak 1 pelayaran lengkap lain belum punya angka ini')->assertDontSee('pelayaran NM');
    }

    public function test_route_total_days_with_many_passages_does_not_call_them_reports(): void
    {
        // Sembilan pelayaran satu hari pada rute yang sama, dipisah laporan pelabuhan.
        foreach (range(0, 8) as $index) {
            $this->sea(Carbon::parse('2026-06-01')->addDays($index * 2)->toDateString(), 'JAKARTA', 'SURABAYA', 10);
            $this->fixtureDaily(['report_date' => Carbon::parse('2026-06-02')->addDays($index * 2)->toDateString(), 'session_type' => 'port',
                'steam_time' => 0, 'steam_dist' => 0, 'ship_speed' => null]);
        }

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSee('jumlah hari di laut dari 9 pelayaran di rute ini')->assertDontSee('jumlah 9 laporan');
    }

    public function test_single_report_passage_states_its_values_without_a_one_term_formula(): void
    {
        $this->sea('2026-06-10', 'JAKARTA', 'SURABAYA', 10);

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSee('24,0 jam dari 1 laporan')->assertSee('240,0 NM dari 1 laporan')
            ->assertSee('diambil dari speed yang tertulis di 1 laporan: 10,00 knot')
            ->assertSee('Hanya ada 1 pelayaran lengkap, jadi hari, jarak, dan BBM per pelayaran sama dengan angka pelayaran itu')
            ->assertDontSee('÷ 1 =')->assertDontSee('= 24,0.')->assertDontSee('Pembanding: jarak ÷ jam');
    }

    public function test_daily_row_written_with_another_route_name_shows_what_was_written(): void
    {
        // Pola APE 16–19 Sep 2026: asal ditulis berbeda di tengah jalan, sisa jarak menyambung.
        $this->sea('2026-06-10', 'SURABAYA', 'BELAWAN', 10, ['distance_to_go' => 1000]);
        $this->sea('2026-06-11', 'JAKARTA', 'BELAWAN', 10, ['distance_to_go' => 760]);

        $this->assertSame(1, $this->vessel()['headline']['passages']);
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSeeInOrder(['SURABAYA → BELAWAN', '11 Jun 2026', 'tertulis JAKARTA → BELAWAN']);
    }

    public function test_vessel_speed_explanation_without_any_valid_speed_does_not_count_zero_passages(): void
    {
        // Speed tertulis 0 padahal ada jarak: tidak ada pelayaran yang punya kecepatan sah.
        $this->sea('2026-06-01', 'AMBON', 'MARUNI', 0, ['steam_dist' => 264, 'distance_to_go' => 600]);
        $this->sea('2026-06-02', 'AMBON', 'MARUNI', 0, ['steam_dist' => 264, 'distance_to_go' => 336]);

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSee('belum tersedia, karena belum ada laporan berlayar 20–25 jam yang sah')
            ->assertDontSee('nilai tengah speed 0 laporan');
    }

    public function test_each_passage_says_whether_it_feeds_the_route_middle_values(): void
    {
        $this->threeCompletePassages();
        // Tanggal 26 Juni kosong: pelayaran terpotong, tidak ikut nilai tengah hari/jarak/BBM.
        $this->sea('2026-06-25', 'JAKARTA', 'PADANG', 10, ['distance_to_go' => 400]);
        $this->sea('2026-06-27', 'JAKARTA', 'PADANG', 10, ['distance_to_go' => 20]);

        $page = $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSee('1 hari tanpa laporan')->assertDontSee('tanggal kosong<', false)->assertSee('tidak ikut nilai tengah hari, jarak, dan BBM')->assertSee('karena rute ini belum punya pelayaran lengkap')
            ->assertSee('Hari di lautnya tetap masuk total hari di laut')->assertDontSee('BBM-nya tetap');

        $this->assertSame(3, substr_count($page->getContent(), 'data-passage-status="lengkap"'));
    }

    public function test_vessel_page_explains_the_middle_value_and_unsummed_reports(): void
    {
        $this->threeCompletePassages();
        // Pelayaran keempat punya laporan 30 jam: jam dan jaraknya tidak dijumlahkan, speed dari laporan lain.
        $this->sea('2026-06-25', 'JAKARTA', 'PADANG', 10, ['steam_time' => 30, 'steam_dist' => 300]);
        $this->sea('2026-06-26', 'JAKARTA', 'PADANG', 10);

        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSee('nilai tengah dari 7 laporan berlayar 20–25 jam')->assertSee('10,00 · 10,00 · 10,00 · 12,00 · 12,00 · 14,00 · 14,00')
            ->assertSee('angka ke-4 dari 7')
            ->assertSee('Yang tidak terpakai: 25 Jun 2026 (Jam layar lebih dari 25 jam.)');
    }

    public function test_fleet_table_explains_speed_and_vessel_cards_say_how_many_passages_it_comes_from(): void
    {
        $this->threeCompletePassages();

        $this->actingAs($this->user())->get('/report-analysis?start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSee('Kecepatan jelajah kapal, yaitu nilai tengah speed dari laporan berlayar 20–25 jam')->assertDontSee('Hari di pelabuhan');
        $this->actingAs($this->user())->get('/report-analysis?vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-30')->assertOk()
            ->assertSee('nilai tengah dari 6 laporan berlayar 20–25 jam')->assertSee('10,00 · 10,00 · 12,00 · 12,00 · 14,00 · 14,00');
    }

    private function user(): \App\Models\User
    {
        $user = new \App\Models\User(['name' => 'Admin Bunker', 'username' => 'adminBunker', 'role' => 'admin']);
        $user->id = 1;

        return $user;
    }

    /** Pelayaran lengkap 2–3 Juni (ditutup laporan pelabuhan) dan pelayaran 20–22 Juni yang terpotong tanggal 21. */
    private function completeAndCutPassage(float $completeSpeed, float $cutSpeed): void
    {
        $this->sea('2026-06-02', 'JAKARTA', 'SURABAYA', $completeSpeed);
        $this->sea('2026-06-03', 'JAKARTA', 'SURABAYA', $completeSpeed);
        $this->fixtureDaily(['report_date' => '2026-06-06', 'session_type' => 'port', 'steam_time' => 0, 'steam_dist' => 0, 'ship_speed' => null]);
        $this->sea('2026-06-20', 'JAKARTA', 'SURABAYA', $cutSpeed, ['distance_to_go' => 400]);
        $this->sea('2026-06-22', 'JAKARTA', 'SURABAYA', $cutSpeed, ['distance_to_go' => 20]);
    }

    /** Tiga pelayaran lengkap beda rute; laporan pelabuhan di antaranya menjelaskan tanggal kosong. */
    private function threeCompletePassages(): void
    {
        foreach ([['2026-06-02', 'JAKARTA', 'SURABAYA', 10], ['2026-06-08', 'SURABAYA', 'MAKASSAR', 12], ['2026-06-15', 'MAKASSAR', 'JAKARTA', 14]] as [$date, $from, $to, $speed]) {
            $this->sea($date, $from, $to, $speed);
            $this->sea(Carbon::parse($date)->addDay()->toDateString(), $from, $to, $speed);
            $this->fixtureDaily(['report_date' => Carbon::parse($date)->addDays(3)->toDateString(), 'session_type' => 'port',
                'steam_time' => 0, 'steam_dist' => 0, 'ship_speed' => null]);
        }
    }

    private function sea(string $date, string $from, string $to, float $speed, array $extra = []): void
    {
        $this->fixtureDaily(array_merge(['report_date' => $date, 'departure' => $from, 'destination' => $to,
            'ship_speed' => $speed, 'steam_time' => 24, 'steam_dist' => $speed * 24], $extra));
    }

    private function vessel(): array
    {
        return app(VesselPassages::class)->forVessel('FIX', Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'));
    }
}
