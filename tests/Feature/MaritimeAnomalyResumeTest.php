<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AtSeaAssessment;
use App\Services\DailyAnomalyScan;
use App\Services\VesselPassages;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\SeedsMaritimeFixture;
use Tests\TestCase;

class MaritimeAnomalyResumeTest extends TestCase
{
    use DatabaseTransactions, SeedsMaritimeFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearMaritimeFixtures();
        $this->fixtureVessel('FIX', 'SPIL FIXTURE');
        $user = new User(['name' => 'Reviewer', 'username' => 'reviewer', 'role' => 'admin']);
        $user->id = 1;
        $this->actingAs($user);
    }

    public function test_checks_resume_keeps_zero_speed_evidence_separate_from_metric_use(): void
    {
        $this->fixtureDaily(['report_date' => '2026-06-01', 'departure' => 'SURABAYA',
            'destination' => 'MAKASSAR', 'ship_speed' => 0]);

        $this->get('/report-analysis/checks?'.$this->query())
            ->assertOk()
            ->assertViewHas('assessment', fn ($a) => is_array($a) && $a['summary']['rows_scanned'] === 1
                && $a['summary']['rows_with_finding'] === 1
                && $a['summary']['speed_held'] === 1)
            ->assertSee('Resume anomali laporan di laut')
            ->assertSee('data-finding-code="speed_nol_berjarak"', false)
            ->assertSee('Pembanding')
            ->assertSee('Unduh Excel');
    }

    private function query(array $extra = []): string
    {
        return http_build_query(array_merge(['vessel_id' => 'FIX', 'start_date' => '2026-06-01',
            'end_date' => '2026-06-30'], $extra));
    }

    public function test_resume_page_summarises_each_anomaly_type_with_reports_and_vessels(): void
    {
        $this->cumulativeAndZeroSpeedReports();

        $html = $this->get('/report-analysis/checks?'.$this->query())->assertOk()
            ->assertSee('Jam dan jarak diduga kumulatif')
            ->assertSee('Speed tertulis 0, padahal ada jarak dan jam')
            ->assertSee('Rincian per kapal')
            ->assertDontSee('"support"', false)
            ->assertDontSee('Rincian bukti sumber')
            ->getContent();

        $this->assertMatchesRegularExpression('#data-anomaly-type="dugaan_kumulatif" data-findings="1" data-reports="3" data-vessels="1"#', $html);
        $this->assertMatchesRegularExpression('#data-anomaly-type="speed_nol_berjarak" data-findings="1" data-reports="1" data-vessels="1"#', $html);
        $this->assertMatchesRegularExpression('#data-vessel-summary="FIX" data-reports="4" data-flagged="4"#', $html);
    }

    public function test_excel_has_a_summary_per_type_a_vessel_matrix_and_a_flat_report_list_without_json(): void
    {
        $this->cumulativeAndZeroSpeedReports();

        $book = $this->export($this->query());

        $this->assertSame(['Ringkasan', 'Per kapal', 'Daftar laporan'], $book->getSheetNames());
        $summary = collect($book->getSheetByName('Ringkasan')->toArray(null, true, false))->keyBy(0);
        // Kolom: kejadian, laporan terkait, kapal. Satu rangkaian kumulatif = 1 kejadian, 3 laporan.
        $this->assertSame([1, 3, 1], array_slice($summary['Jam dan jarak diduga kumulatif'], 2, 3));
        $this->assertSame([2, 2, 1], array_slice($summary['Jam layar lebih dari 25 jam'], 2, 3));
        $this->assertSame([0, 0, 0], array_slice($summary['Tanggal tanpa laporan'], 2, 3));
        $vessels = $book->getSheetByName('Per kapal')->toArray(null, true, false);
        $this->assertSame(['FIX', 'SPIL FIXTURE', 4, 4], array_slice($vessels[1], 0, 4));
        $list = $book->getSheetByName('Daftar laporan');
        // 2 laporan >25 jam + 3 anggota rangkaian kumulatif + 1 speed nol, satu baris per laporan.
        $this->assertSame(7, $list->getHighestRow());
        // Rangkaian kumulatif: laporan pertama tanpa kenaikan, berikutnya naik 24 jam.
        $this->assertEquals([null, 24, 24], [$list->getCell('J4')->getValue(), $list->getCell('J5')->getValue(), $list->getCell('J6')->getValue()]);
        foreach ($book->getAllSheets() as $sheet) {
            foreach ($sheet->toArray() as $row) {
                foreach ($row as $cell) {
                    $this->assertStringNotContainsString('{"', (string) $cell);
                    $this->assertStringNotContainsString('JSON', (string) $cell);
                }
            }
        }
    }

    public function test_findings_are_listed_by_rule_then_vessel_then_date(): void
    {
        // Ditemukan dalam urutan durasi pendek (1 Jun), jam >25 (5 Jun), lalu tanggal kosong; urutan aturan: jam >25 dulu.
        $this->fixtureDaily(['report_date' => '2026-06-01', 'departure' => 'SURABAYA', 'destination' => 'MAKASSAR',
            'steam_time' => .5, 'steam_dist' => 5, 'ship_speed' => 10]);
        $this->fixtureDaily(['report_date' => '2026-06-05', 'departure' => 'SURABAYA', 'destination' => 'MAKASSAR',
            'steam_time' => 26, 'steam_dist' => 260, 'ship_speed' => 10]);

        preg_match_all('#data-finding-code="([a-z_]+)"#', $this->get('/report-analysis/checks?'.$this->query())->assertOk()->getContent(), $codes);

        $this->assertSame(['steam_time', 'durasi_pendek', 'jeda_laporan'], $codes[1]);
        $list = $this->export($this->query())->getSheetByName('Daftar laporan');
        $this->assertSame(['Jam layar lebih dari 25 jam', 'Laporan kurang dari 1 jam', 'Tanggal tanpa laporan', 'Tanggal tanpa laporan'],
            array_map(fn ($cell) => $list->getCell($cell)->getValue(), ['A2', 'A3', 'A4', 'A5']));
    }

    public function test_resume_and_excel_label_vessel_codes_missing_from_the_vessel_list(): void
    {
        $this->fixtureDaily(['vessel_id' => 'FIA', 'report_date' => '2026-06-01', 'departure' => 'SURABAYA',
            'destination' => 'MAKASSAR', 'ship_speed' => 0]);

        $this->get('/report-analysis/checks?'.$this->query(['vessel_id' => null]))->assertOk()
            ->assertSee('data-vessel-summary="FIA"', false)->assertSee('belum ada di daftar kapal');
        $vessels = collect($this->export($this->query(['vessel_id' => null]))->getSheetByName('Per kapal')->toArray(null, true, false))->keyBy(0);
        $this->assertSame('belum ada di daftar kapal', $vessels['FIA'][1]);
    }

    public function test_future_departure_reports_are_counted_with_the_arrival_checks(): void
    {
        $this->fixtureDeparture(['departed_at' => '2099-01-01 08:00:00']);

        $this->get('/report-analysis/checks?'.$this->query())->assertOk()
            ->assertSee('Laporan berangkat bertanggal setelah hari ini: 1');
    }

    private function cumulativeAndZeroSpeedReports(): void
    {
        foreach ([24, 48, 72] as $index => $hours) {
            $this->fixtureDaily(['report_date' => sprintf('2026-06-%02d', $index + 1), 'departure' => 'SURABAYA',
                'destination' => 'MAKASSAR', 'steam_time' => $hours, 'steam_dist' => $hours * 10, 'ship_speed' => 10]);
        }
        $this->fixtureDaily(['report_date' => '2026-06-04', 'departure' => 'SURABAYA', 'destination' => 'MAKASSAR', 'ship_speed' => 0]);
    }

    private function export(string $query): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $response = $this->get('/report-analysis/checks/export?'.$query)->assertOk();
        $path = tempnam(storage_path('framework/testing'), 'resume-');
        try {
            file_put_contents($path, $response->streamedContent());

            return IOFactory::load($path);
        } finally {
            unlink($path);
        }
    }

    public function test_excel_exports_all_filtered_findings_beyond_the_html_page(): void
    {
        for ($day = 0; $day < 52; $day++) {
            $this->fixtureDaily(['report_date' => Carbon::parse('2026-06-01')->addDays($day)->toDateString(),
                'departure' => 'SURABAYA', 'destination' => 'MAKASSAR', 'ship_speed' => 0]);
        }
        $query = $this->query(['end_date' => '2026-07-31', 'finding_code' => 'speed_nol_berjarak']);
        $response = $this->get('/report-analysis/checks/export?'.$query)->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(storage_path('framework/testing'), 'resume-');
        try {
            file_put_contents($path, $response->streamedContent());
            $book = IOFactory::load($path);
            $this->assertSame(53, $book->getSheetByName('Daftar laporan')->getHighestRow());
            $this->assertSame('Speed tertulis 0, padahal ada jarak dan jam', $book->getSheetByName('Daftar laporan')->getCell('A53')->getValue());
        } finally {
            unlink($path);
        }
    }

    public function test_cumulative_findings_agree_across_ship_checks_and_source_flags(): void
    {
        foreach ([24, 48, 72] as $index => $hours) {
            $this->fixtureDaily(['report_date' => sprintf('2026-06-%02d', $index + 1),
                'departure' => 'SURABAYA', 'destination' => 'MAKASSAR',
                'steam_time' => $hours, 'steam_dist' => $hours * 10, 'ship_speed' => 10]);
        }
        $start = Carbon::parse('2026-06-01');
        $end = Carbon::parse('2026-06-30');
        $assessment = app(AtSeaAssessment::class)->forPeriod($start, $end, 'FIX');
        $daily = app(DailyAnomalyScan::class)->scan($start, $end, 'FIX');
        $this->assertEqualsCanonicalizing(array_column($assessment['findings'], 'id'), array_column($daily['findings'], 'id'));
        $ship = app(VesselPassages::class)->forVessel('FIX', $start, $end);
        $this->assertSame(3, $ship['headline']['sea_days']);
        $this->assertSame(10.0, $ship['headline']['speed']);
        $this->assertNull($ship['headline']['sea_hours']);
        $this->get('/report-analysis/checks?'.$this->query(['finding_code' => 'dugaan_kumulatif']))
            ->assertOk()->assertViewHas('assessment', fn ($a) => $a['summary']['rows_with_finding'] === 3
                && $a['summary']['total_findings'] === 1);
        $ids = DB::table('vessel_consumption_daily')->where('vessel_id', 'FIX')->pluck('id')->all();
        $this->get('/report-analysis/data?type=sea&flagged_only=1&'.$this->query())
            ->assertOk()->assertViewHas('records', fn ($r) => $r->total() === 3)
            ->assertSee('Jam dan jarak diduga kumulatif')->assertDontSee('dugaan_kumulatif:')
            ->assertViewHas('flags', function ($flags) use ($ids) {
                foreach ($ids as $id) {
                    if (! in_array('dugaan_kumulatif', array_column($flags[$id] ?? [], 'type'), true)) {
                        return false;
                    }
                }

                return true;
            });
    }

    public function test_sparse_source_filter_uses_the_requested_assessment_period(): void
    {
        foreach (['2026-05-31', '2026-06-20'] as $date) {
            $this->fixtureDaily(['report_date' => $date, 'departure' => 'SURABAYA', 'destination' => 'MAKASSAR']);
        }
        $id = DB::table('vessel_consumption_daily')->where('vessel_id', 'FIX')->whereDate('report_date', '2026-06-20')->value('id');
        $this->get('/report-analysis/checks?'.$this->query(['finding_code' => 'jeda_laporan']))
            ->assertOk()->assertViewHas('assessment', fn ($a) => $a['summary']['total_findings'] === 1);
        $this->get('/report-analysis/data?type=sea&'.$this->query())
            ->assertOk()->assertViewHas('flags', fn ($flags) => in_array('jeda_laporan', array_column($flags[$id] ?? [], 'type'), true));
    }

    public function test_source_links_preserve_a_long_cumulative_chains_assessment_period(): void
    {
        for ($day = 1; $day <= 26; $day++) {
            $this->fixtureDaily(['report_date' => sprintf('2026-06-%02d', $day), 'departure' => 'SURABAYA',
                'destination' => 'MAKASSAR', 'steam_time' => $day * 24, 'steam_dist' => $day * 240, 'ship_speed' => 10]);
        }
        $response = $this->get('/report-analysis/checks?'.$this->query(['finding_code' => 'dugaan_kumulatif']))->assertOk();
        preg_match_all('/href="([^\"]+)"/', $response->getContent(), $matches);
        $links = array_map(fn ($link) => html_entity_decode($link, ENT_QUOTES), $matches[1]);
        $link = collect($links)->first(fn ($link) => str_contains($link, '/report-analysis/data?')
            && str_contains($link, 'start_date=2026-06-01') && str_contains($link, 'end_date=2026-06-01'));
        $this->assertNotNull($link);
        $id = DB::table('vessel_consumption_daily')->where('vessel_id', 'FIX')->whereDate('report_date', '2026-06-01')->value('id');
        $this->get($link)->assertOk()
            ->assertViewHas('records', fn ($records) => $records->total() === 1)
            ->assertViewHas('sourceAssessment', fn ($rows) => $rows[$id]['hours_ok'] === false)
            ->assertViewHas('flags', fn ($flags) => in_array('dugaan_kumulatif', array_column($flags[$id] ?? [], 'type'), true));
    }

    public function test_route_filter_keeps_the_report_across_a_gap_as_context_without_counting_it(): void
    {
        $this->fixtureDaily(['report_date' => '2026-06-01', 'departure' => 'SURABAYA', 'destination' => 'MAKASSAR']);
        $this->fixtureDaily(['report_date' => '2026-06-04', 'departure' => 'SURABAYA', 'destination' => 'JAKARTA']);
        $query = $this->query(['route_key' => 'SURABAYA|JAKARTA', 'finding_code' => 'jeda_laporan']);

        $this->get('/report-analysis/checks?'.$query)->assertOk()
            ->assertViewHas('assessment', fn ($a) => $a['summary']['rows_scanned'] === 1
                && $a['summary']['rows_with_finding'] === 1 && count($a['rows_by_id']) === 2)
            ->assertSee('Konteks di luar filter');
        $list = $this->export($query)->getSheetByName('Daftar laporan');
        $this->assertSame(3, $list->getHighestRow());
        $this->assertSame(['tidak, hanya konteks', 'ya'], [$list->getCell('Q2')->getValue(), $list->getCell('Q3')->getValue()]);
    }

    public function test_one_day_route_change_marks_only_the_report_whose_route_differs(): void
    {
        foreach ([['2026-06-01', 'MAKASSAR'], ['2026-06-02', 'JAKARTA'], ['2026-06-03', 'MAKASSAR']] as [$date, $destination]) {
            $this->fixtureDaily(['report_date' => $date, 'departure' => 'SURABAYA', 'destination' => $destination]);
        }

        $this->get('/report-analysis/checks?'.$this->query(['finding_code' => 'rute_berubah_sementara']))->assertOk()
            ->assertViewHas('assessment', fn ($a) => $a['summary']['by_code']['rute_berubah_sementara'] === ['findings' => 1, 'reports' => 1, 'vessels' => ['FIX' => 1]])
            ->assertSee('Rute tertulis SURABAYA → JAKARTA selama satu hari');
    }

    public function test_excel_keeps_untrusted_source_text_as_literal_strings(): void
    {
        $this->fixtureDaily(['report_date' => '2026-06-01', 'departure' => '=1+1', 'destination' => 'MAKASSAR',
            'ship_speed' => 0, 'raw_payload' => ['id' => '=HYPERLINK("https://example.invalid")',
                'departure' => '=1+1', 'destination' => 'MAKASSAR', 'steam_time' => 24, 'steam_dist' => 240,
                'ship_speed' => 0]]);
        $response = $this->get('/report-analysis/checks/export?'.$this->query())->assertOk();
        $path = tempnam(storage_path('framework/testing'), 'resume-');
        try {
            file_put_contents($path, $response->streamedContent());
            $evidence = IOFactory::load($path)->getSheetByName('Daftar laporan');
            $this->assertSame('=1+1', $evidence->getCell('D2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $evidence->getCell('D2')->getDataType());
            $this->assertSame('=HYPERLINK("https://example.invalid")', $evidence->getCell('T2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $evidence->getCell('T2')->getDataType());
        } finally {
            unlink($path);
        }
    }

    public function test_an_incomplete_source_route_can_still_be_selected_for_review(): void
    {
        $this->fixtureDaily(['report_date' => '2026-06-01', 'departure' => null, 'destination' => 'MAKASSAR']);
        $this->get('/report-analysis/checks?'.$this->query(['route_key' => '|MAKASSAR', 'finding_code' => 'data_tidak_lengkap']))
            ->assertOk()->assertViewHas('assessment', fn ($a) => $a['summary']['rows_scanned'] === 1
                && $a['summary']['total_findings'] === 1 && $a['summary']['by_code']['data_tidak_lengkap']['reports'] === 1);
    }

    public function test_export_requires_authentication_and_rejects_invalid_filters(): void
    {
        $this->getJson('/report-analysis/checks/export?'.$this->query(['finding_code' => 'unknown']))
            ->assertUnprocessable()->assertJsonValidationErrors('finding_code');
        $this->getJson('/report-analysis/checks/export?'.$this->query(['route_key' => 'invalid']))
            ->assertUnprocessable()->assertJsonValidationErrors('route_key');
        $this->getJson('/report-analysis/checks/export?'.$this->query(['start_date' => '2026-07-01', 'end_date' => '2026-06-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('start_date');
        auth()->logout();
        $this->get('/report-analysis/checks/export?'.$this->query())->assertRedirect(route('login'));
    }
}
