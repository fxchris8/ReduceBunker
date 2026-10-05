<?php

namespace Tests\Feature;

use App\Services\BunkerAnalysisService;
use App\Services\SummaryReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JsonIngestionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_iso_offset_event_is_stored_in_the_same_timezone_as_local_event_dates(): void
    {
        app(SummaryReportService::class)->ingestDocument([
            ['vesselid' => 'JSN', 'DESTINATION' => 'TUAL', 'FULL AWAY' => '2026-06-01T01:00:00Z'],
        ], 12);

        $this->assertSame('2026-06-01 08:00:00', DB::table('voyage_departure_reports')->where('vessel_id', 'JSN')->value('departed_at'));
    }

    public function test_date_only_event_does_not_borrow_the_time_when_import_is_run(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 12:34:56', 'Asia/Jakarta'));
        try {
            $row = ['vesselid' => 'JSN', 'DESTINATION' => 'TUAL', 'FULL AWAY' => '2026-06-01'];
            $summary = app(SummaryReportService::class);
            $summary->ingestDocument([$row], 12);
            Carbon::setTestNow(Carbon::parse('2026-06-30 13:45:01', 'Asia/Jakarta'));
            $summary->ingestDocument([$row], 12);

            $rows = DB::table('voyage_departure_reports')->where('vessel_id', 'JSN')->get();
            $this->assertCount(1, $rows);
            $this->assertSame('2026-06-01 00:00:00', $rows[0]->departed_at);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_impossible_calendar_date_is_not_silently_moved_to_another_month(): void
    {
        $result = app(SummaryReportService::class)->ingestDocument([
            ['vesselid' => 'JSN', 'DESTINATION' => 'TUAL', 'FULL AWAY' => '31-02-2026 08:00'],
        ], 12);

        $this->assertSame(1, $result['skipped']);
        $this->assertSame(0, DB::table('voyage_departure_reports')->where('vessel_id', 'JSN')->count());
    }

    public function test_source_clock_spacing_and_one_digit_minute_are_formatting_not_bad_calendar_dates(): void
    {
        $date = app(SummaryReportService::class)->parseSourceDate('07-09-2026 20: 1');

        $this->assertNotNull($date);
        $this->assertSame('2026-09-07 20:01:00', $date->toDateTimeString());
    }

    public function test_daily_response_without_a_data_array_is_failure_not_a_successful_empty_sync(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/get-bunker-analysis' => Http::response(['message' => 'invalid request'], 200)]);
        $this->expectException(\RuntimeException::class);

        app(BunkerAnalysisService::class)->syncDocumentForDate(Carbon::parse('2026-06-01'), 16);
    }

    public function test_unknown_event_clock_is_retained_but_cannot_become_measured_calendar_speed(): void
    {
        $service = app(SummaryReportService::class);
        $service->ingestDocument([['vesselid' => 'JSN', 'DESTINATION' => 'TUAL', 'FULL AWAY' => '2026-06-01']], 12);
        $service->ingestDocument([['vesselid' => 'JSN', 'DEPARTURE PORT' => 'AMBON', 'DESTINATION' => 'TUAL',
            'ARRIVAL DATE' => '03-06-2026 08:00', 'TOTAL STEAM. DIST.' => 300,
            'M/E MFO CONSUMPTION AT SEA' => 1000]], 13);
        $row = DB::table('voyages')->where('vessel_id', 'JSN')->first();
        $validity = app(\App\Services\VoyageValidity::class);

        $this->assertNotNull($row);
        $this->assertSame('waktu_belum_terukur', $validity->reason($row)['code']);
        $this->assertNull($row->average_speed_knots);
        $this->assertSame(0, $validity->apply(DB::table('voyages as v')->where('v.id', $row->id))->count());
        $this->assertFalse(app(\App\Services\MaritimeReportService::class)->voyageDetail($row->id)['verified']);
    }

    public function test_valid_source_rows_are_kept_even_when_they_cannot_enter_the_primary_summary(): void
    {
        $service = app(SummaryReportService::class);
        $result = $service->ingestDocument([
            ['vesselid' => 'JSN', 'DEPARTURE PORT' => 'AMBON', 'DESTINATION' => 'TUAL',
                'ARRIVAL DATE' => '01-06-2026 08:00', 'TOTAL STEAM. DIST.' => 0],
            ['vesselid' => 'JSN', 'DEPARTURE PORT' => 'AMBON', 'DESTINATION' => 'TUAL',
                'ARRIVAL DATE' => '02-06-2026 08:00', 'TOTAL STEAM. DIST.' => 6000],
            ['vesselid' => 'JSN', 'DEPARTURE PORT' => 'AMBON', 'DESTINATION' => 'TUAL',
                'ARRIVAL DATE' => '01-06-2014 08:00', 'TOTAL STEAM. DIST.' => 300],
            ['vesselid' => 'JSN', 'DEPARTURE PORT' => 'AMBON', 'DESTINATION' => 'TUAL',
                'ARRIVAL DATE' => now()->addYear()->format('d-m-Y H:i'), 'TOTAL STEAM. DIST.' => 300],
        ], 13);

        $this->assertSame(4, $result['new']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame(4, DB::table('voyages')->where('vessel_id', 'JSN')->count());
        $this->assertSame(0, app(\App\Services\VoyageValidity::class)
            ->apply(DB::table('voyages as v')->where('v.vessel_id', 'JSN'))->count());
    }

    public function test_noon_data_object_is_not_treated_as_a_list_of_reports(): void
    {
        config(['services.bunker_api.base_url' => 'http://bunker.test']);
        Http::fake(['http://bunker.test/get-summary-noon-report' => Http::response(['data' => ['message' => 'failed']], 200)]);
        $this->expectException(\RuntimeException::class);

        app(SummaryReportService::class)->syncDocumentForDate(Carbon::parse('2026-06-01'), 12);
    }

    public function test_malformed_rows_are_counted_without_crashing_the_remaining_batch(): void
    {
        $result = app(SummaryReportService::class)->ingestDocument([
            null, 'invalid row',
            ['vesselid' => 'JSN', 'DESTINATION' => 'TUAL', 'FULL AWAY' => '01-06-2026 08:00'],
        ], 12);

        $this->assertSame(2, $result['skipped']);
        $this->assertSame(1, $result['new']);
    }

    public function test_file_import_uses_explicit_report_date_and_counts_invalid_dates(): void
    {
        $empty = tempnam(sys_get_temp_dir(), 'bunker-test-');
        $sea = tempnam(sys_get_temp_dir(), 'bunker-test-');
        try {
            File::put($empty, json_encode(['data' => []]));
            File::put($sea, json_encode(['data' => [
                ['vesselid' => 'JSN', 'report_date' => '2026-06-01', 'tanggal' => '2026-06-02T18:30:00Z', 'me_mfo' => 500],
                ['vesselid' => 'JSN', 'tanggal' => '2026-06-03T18:30:00Z', 'me_mfo' => 600],
                ['vesselid' => 'JSN', 'tanggal' => '31-02-2026 08:00', 'me_mfo' => 700],
            ]]));
            $this->artisan('bunker:import-json', ['--noon' => $empty, '--arrival' => $empty, '--port' => $empty, '--sea' => $sea])
                ->expectsOutputToContain('"skipped":1')->assertSuccessful();

            $this->assertSame(['2026-06-01', '2026-06-04'], DB::table('vessel_consumption_daily')
                ->where('vessel_id', 'JSN')->orderBy('report_date')->pluck('report_date')->all());
        } finally {
            File::delete([$empty, $sea]);
        }
    }

    public function test_file_import_rejects_error_envelope_instead_of_importing_its_values(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'bunker-test-');
        try {
            File::put($file, json_encode(['message' => 'API unavailable']));
            $this->artisan('bunker:import-json', ['--noon' => $file, '--arrival' => $file, '--sea' => $file, '--port' => $file])
                ->expectsOutputToContain('Format JSON harus berupa array laporan atau objek dengan data array.')->assertFailed();
        } finally {
            File::delete($file);
        }
    }
}
