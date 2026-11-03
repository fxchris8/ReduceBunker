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

    public function test_resume_rows_are_sorted_by_findings_with_bars(): void
    {
        // 3 laporan speed 765 knot dan 1 laporan 30 jam. Keempatnya juga speed tidak cocok dengan jarak ÷ jam (4 kejadian).
        // Dikelompokkan menurut akibat: jam 1 (tidak dipakai) dulu, lalu kelompok speed: tidak konsisten 4, di luar batas 3; batang 25, 100, 75.
        foreach (['2026-06-10', '2026-06-11', '2026-06-12'] as $i => $date) {
            $this->fixtureDaily(['report_date' => $date, 'departure' => 'JAKARTA', 'destination' => 'SURABAYA',
                'ship_speed' => 765, 'distance_to_go' => 1000 - 240 * $i]);
        }
        $this->fixtureDaily(['report_date' => '2026-06-13', 'departure' => 'JAKARTA', 'destination' => 'SURABAYA',
            'steam_time' => 30, 'distance_to_go' => 280]);

        $html = $this->get('/report-analysis/checks?'.$this->query())->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#data-anomaly-type="steam_time".*?data-bar="25".*data-anomaly-type="kecepatan_tidak_konsisten".*?data-bar="100".*'
            .'data-anomaly-type="kecepatan_di_luar_rentang".*?data-bar="75"#s', $html);
    }

    public function test_sync_results_explain_skipped_reports(): void
    {
        DB::table('maritime_sync_runs')->insert(['id' => '0de53b14-13c7-4320-988c-531c521b3699', 'active_key' => null, 'status' => 'done',
            'from_date' => '2026-10-14', 'to_date' => '2026-10-15', 'created_at' => now(), 'updated_at' => now(),
            'result' => json_encode(['from' => '2026-10-14', 'to' => '2026-10-15', 'days' => 2, 'status' => 'done', 'total_fetched' => 79,
                'total_new' => 74, 'total_updated' => 0, 'total_unchanged' => 0, 'total_skipped' => 5, 'total_failed' => 0,
                'documents' => ['di_laut' => ['label' => 'Laporan Harian di Laut', 'fetched' => 79, 'new' => 74, 'updated' => 0,
                    'unchanged' => 0, 'skipped' => 5, 'error' => null]]])]);

        $this->get('/report-analysis/checks?'.$this->query())->assertOk()
            ->assertSee('dikirim lebih dari sekali untuk kapal dan tanggal yang sama')
            ->assertSee('versi lain tetap tersimpan di data mentah');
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
            ->assertSee('Resume anomali laporan At Sea')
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
            ->assertSee('Jam dan jarak ditulis sebagai total sejak berangkat')
            ->assertSee('Kapal bergerak, tetapi speed ditulis 0')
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
        $this->assertSame([1, 3, 1], array_slice($summary['Jam dan jarak ditulis sebagai total sejak berangkat'], 2, 3));
        // Jam 48 dan 72 bagian dari rangkaian kumulatif (dibaca per hari), jadi bukan temuan jam lebih dari 25.
        $this->assertSame([0, 0, 0], array_slice($summary['Kapal berlayar lebih dari 25 jam dalam satu laporan'], 2, 3));
        $this->assertSame([0, 0, 0], array_slice($summary['Tidak ada laporan pada tanggal di tengah pelayaran'], 2, 3));
        $vessels = $book->getSheetByName('Per kapal')->toArray(null, true, false);
        $this->assertSame(['FIX', 'SPIL FIXTURE', 4, 4], array_slice($vessels[1], 0, 4));
        $list = $book->getSheetByName('Daftar laporan');
        // 3 anggota rangkaian kumulatif + 1 speed nol, satu baris per laporan.
        $this->assertSame(5, $list->getHighestRow());
        // Rangkaian kumulatif: laporan pertama tanpa kenaikan, berikutnya naik 24 jam.
        $this->assertEquals([null, 24, 24], [$list->getCell('J2')->getValue(), $list->getCell('J3')->getValue(), $list->getCell('J4')->getValue()]);
        foreach ($book->getAllSheets() as $sheet) {
            foreach ($sheet->toArray() as $row) {
                foreach ($row as $cell) {
                    $this->assertStringNotContainsString('{"', (string) $cell);
                    $this->assertStringNotContainsString('JSON', (string) $cell);
                }
            }
        }
    }

    public function test_a_report_whose_fuel_is_left_out_says_so_on_the_page_and_in_excel(): void
    {
        // BBM mesin utama 0 padahal berlayar 240 NM: BBM laporan itu tidak dipakai, jam dan jaraknya tetap.
        $this->fixtureDaily(['report_date' => '2026-06-01', 'departure' => 'SURABAYA', 'destination' => 'MAKASSAR', 'me_mfo' => 0]);

        $this->get('/report-analysis/checks?'.$this->query())->assertOk()->assertSee('Tidak dipakai: BBM.')->assertDontSee('Semua dipakai.');
        $this->get('/report-analysis/data?type=sea&vessel_id=FIX&start_date=2026-06-01&end_date=2026-06-01')->assertOk()
            ->assertSee('Tidak dipakai: BBM.')->assertDontSee('Semua dipakai di hitungan.');

        $book = $this->export($this->query());
        $note = collect($book->getSheetByName('Ringkasan')->toArray(null, true, false))->flatten()->filter()->implode(' ');
        $this->assertStringNotContainsString('Yang tidak dipakai hanya speed, jam, atau jarak', $note);
        $this->assertStringContainsString('BBM atau HSD laporan yang salah isi juga tidak dipakai', $note);
        $list = $book->getSheetByName('Daftar laporan')->toArray(null, true, false);
        $column = array_search('BBM dipakai?', $list[0], true);
        $this->assertNotFalse($column);
        $this->assertSame('tidak', $list[1][$column]);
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
        $this->assertSame(['Kapal berlayar lebih dari 25 jam dalam satu laporan', 'Kapal berlayar kurang dari 1 jam dalam satu laporan', 'Tidak ada laporan pada tanggal di tengah pelayaran', 'Tidak ada laporan pada tanggal di tengah pelayaran'],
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

    public function test_resume_groups_findings_by_what_they_do_to_the_numbers(): void
    {
        $this->cumulativeAndZeroSpeedReports();
        // 5–7 Juni tanpa laporan: pelayaran itu tidak ikut nilai tengah per pelayaran.
        $this->fixtureDaily(['report_date' => '2026-06-08', 'departure' => 'SURABAYA', 'destination' => 'MAKASSAR']);

        $this->get('/report-analysis/checks?'.$this->query())->assertOk()
            ->assertSeeInOrder(['Dibetulkan otomatis', 'data-anomaly-type="dugaan_kumulatif"', 'jam dan jarak dihitung per hari',
                'Tidak dipakai di hitungan', 'data-anomaly-type="jeda_laporan"', 'pelayaran itu tidak ikut nilai tengah per pelayaran',
                'Hanya speed yang tidak dipakai', 'data-anomaly-type="speed_nol_berjarak"', 'speed tidak dipakai, tetapi BBM, jam, dan jarak tetap dipakai'], false);
    }

    public function test_versions_section_names_late_reports_that_were_moved_back(): void
    {
        $this->fixtureDaily(['report_date' => '2026-06-15', 'departure' => 'MAKASSAR', 'destination' => 'TIMIKA', 'distance_to_go' => 856]);
        $sea = ['vesselid' => 'FIX', 'departure' => 'MAKASSAR', 'destination' => 'TIMIKA', 'me_mfo' => '9000', 'me_hsd' => '0'];
        app(\App\Services\BunkerAnalysisService::class)->ingestDocument([
            $sea + ['id' => 'a', 'tanggal' => '2026-06-17T00:58:00Z', 'steam_time' => '24', 'steam_dist' => '265', 'ship_speed' => '11.04', 'distance_to_go' => '592'],
            $sea + ['id' => 'b', 'tanggal' => '2026-06-17T11:23:00Z', 'steam_time' => '23', 'steam_dist' => '266.8', 'ship_speed' => '11.6', 'distance_to_go' => '307'],
        ], Carbon::parse('2026-06-17'), 16);

        $this->get('/report-analysis/checks?'.$this->query())->assertOk()
            ->assertSee('1 di antaranya laporan hari sebelumnya yang terlambat dikirim')->assertSee('data-anomaly-type="laporan_telat"', false);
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
            $this->assertSame('Kapal bergerak, tetapi speed ditulis 0', $book->getSheetByName('Daftar laporan')->getCell('A53')->getValue());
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
        // Dibaca per hari: 24 + 24 + 24 jam.
        $this->assertSame(72.0, $ship['headline']['sea_hours']);
        $this->get('/report-analysis/checks?'.$this->query(['finding_code' => 'dugaan_kumulatif']))
            ->assertOk()->assertViewHas('assessment', fn ($a) => $a['summary']['rows_with_finding'] === 3
                && $a['summary']['total_findings'] === 1);
        $ids = DB::table('vessel_consumption_daily')->where('vessel_id', 'FIX')->pluck('id')->all();
        $this->get('/report-analysis/data?type=sea&flagged_only=1&'.$this->query())
            ->assertOk()->assertViewHas('records', fn ($r) => $r->total() === 3)
            ->assertSee('Jam dan jarak ditulis sebagai total sejak berangkat')->assertDontSee('dugaan_kumulatif:')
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
            // Laporan pertama rangkaian (24 jam sejak berangkat) dipakai apa adanya, tidak dibaca ulang.
            ->assertViewHas('sourceAssessment', fn ($rows) => $rows[$id]['hours_ok'] === true && ! isset($rows[$id]['hours_written']))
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
            ->assertSee('Di luar rentang tanggal, hanya untuk konteks');
        $list = $this->export($query)->getSheetByName('Daftar laporan');
        $this->assertSame(3, $list->getHighestRow());
        $this->assertSame(['tidak, hanya konteks', 'ya'], [$list->getCell('R2')->getValue(), $list->getCell('R3')->getValue()]);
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
            $this->assertSame('=HYPERLINK("https://example.invalid")', $evidence->getCell('U2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $evidence->getCell('U2')->getDataType());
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
