<?php

namespace Tests\Unit;

use App\Services\AtSeaAssessment;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class AtSeaAssessmentTest extends TestCase
{
    public function test_boundary_hours_and_source_speed_are_kept_without_replacement_or_capping(): void
    {
        $rows = [
            $this->row(1, '2026-06-01'),
            $this->row(2, '2026-06-02', ['steam_time' => 25, 'steam_dist' => 250, 'destination' => 'PADANG']),
            $this->row(3, '2026-06-03', ['steam_time' => 26, 'steam_dist' => 260, 'destination' => 'MAKASSAR']),
            $this->row(4, '2026-06-04', ['ship_speed' => 0]),
            $this->row(5, '2026-06-05', ['ship_speed' => 10.5]),
            $this->row(6, '2026-06-06', ['ship_speed' => 10.51]),
            $this->row(7, '2026-06-07', ['steam_time' => .5, 'steam_dist' => 5]),
        ];
        $copy = $rows;
        $result = $this->assess($rows);
        $this->assertSame($copy, $rows);
        $this->assertSame([10.0, 10.0, null, null, 10.5, null, null], array_column($result['rows_by_id'], 'speed_used'));
        $this->assertSame(26.0, $result['rows_by_id'][3]['hours']);
        $this->assertSame(0.0, $result['rows_by_id'][4]['speed']);
        $this->assertSame(10.0, $result['rows_by_id'][4]['derived_speed']);
        $this->assertFalse($result['rows_by_id'][3]['hours_ok']);
        $this->assertFalse($result['rows_by_id'][3]['distance_ok']);
        $this->assertNull($result['summary']['hours_total']);
        $this->assertSame(7, $result['summary']['rows_scanned']);
        $this->assertSame(3, $result['summary']['speed_used']);
        $this->assertSame(4, $result['summary']['speed_held']);
        $this->assertSame(['steam_time', 'speed_nol_berjarak', 'kecepatan_tidak_konsisten', 'durasi_pendek'], array_column($result['findings'], 'code'));
    }

    public function test_application_id_is_not_substituted_for_an_unavailable_source_id(): void
    {
        $result = $this->assess([
            $this->row(1, '2026-06-01'),
            $this->row(2, '2026-06-02', ['source_id' => 'original-2']),
        ]);
        $this->assertNull($result['rows_by_id'][1]['source_id']);
        $this->assertSame('original-2', $result['rows_by_id'][2]['source_id']);
    }

    public function test_cumulative_chains_are_read_as_daily_differences_and_keep_their_speed(): void
    {
        $result = $this->assess([
            $this->row(1, '2026-06-01'),
            $this->row(2, '2026-06-02', ['steam_time' => 48, 'steam_dist' => 480]),
            $this->row(3, '2026-06-03', ['steam_time' => 72, 'steam_dist' => 720]),
            $this->row(4, '2026-06-04', ['steam_time' => 5, 'steam_dist' => 50]),
            $this->row(5, '2026-06-05', ['steam_time' => 29, 'steam_dist' => 290]),
            $this->row(6, '2026-06-06', ['steam_time' => 53, 'steam_dist' => 530]),
        ]);
        $chains = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'dugaan_kumulatif'));
        $this->assertSame([[1, 2, 3], [4, 5, 6]], array_column($chains, 'related_row_ids'));
        $this->assertSame('pola_berulang', $chains[0]['evidence']['support']);
        $this->assertSame([24.0, 24.0], array_column($chains[0]['evidence']['deltas'], 'hours'));
        // Jam dan jarak per hari = selisih dengan laporan sebelumnya; laporan pertama (≤ 25 jam sejak berangkat) dipakai apa adanya.
        $rows = $result['rows_by_id'];
        $this->assertSame([24.0, 24.0, 24.0, 5.0, 24.0, 24.0], array_column($rows, 'hours'));
        $this->assertSame([240.0, 240.0, 240.0, 50.0, 240.0, 240.0], array_column($rows, 'nm'));
        $this->assertSame([72.0, 720.0], [$rows[3]['hours_written'], $rows[3]['nm_written']]);
        $this->assertSame(array_fill(0, 6, true), array_column($rows, 'hours_ok'));
        $this->assertSame(array_fill(0, 6, true), array_column($rows, 'distance_ok'));
        $this->assertSame('', $rows[3]['usage']);
        // Jarak kumulatif ÷ jam kumulatif tetap kecepatan rata-rata yang sah.
        $this->assertSame([10.0, 10.0, 10.0, 10.0, 10.0, 10.0], array_column($rows, 'speed_used'));
        $this->assertSame(125.0, $result['summary']['hours_total']);
        // Jam lebih dari 25 yang ternyata kumulatif bukan temuan tersendiri.
        $this->assertSame(['dugaan_kumulatif', 'dugaan_kumulatif'], array_column($result['findings'], 'code'));
    }

    public function test_a_cumulative_chain_that_starts_after_its_first_day_keeps_the_first_report_out(): void
    {
        // Pola APE 17–18 Agt 2026 tanpa laporan hari berangkat: 48,7 lalu 72,7 jam.
        $result = $this->assess([
            $this->row(1, '2026-06-01', ['steam_time' => 48.7, 'steam_dist' => 464.8, 'ship_speed' => 9.54]),
            $this->row(2, '2026-06-02', ['steam_time' => 72.7, 'steam_dist' => 697, 'ship_speed' => 9.59]),
        ]);
        $rows = $result['rows_by_id'];

        $this->assertSame([false, true], [$rows[1]['hours_ok'], $rows[2]['hours_ok']]);
        $this->assertSame([48.7, 24.0, 232.2], [$rows[1]['hours'], round($rows[2]['hours'], 1), round($rows[2]['nm'], 1)]);
        $this->assertSame(['steam_time', 'dugaan_kumulatif'], array_column($result['findings'], 'code'));
    }

    public function test_arrival_departure_or_port_report_on_a_report_date_never_splits_consecutive_days(): void
    {
        // Pola nyata LUZ Makassar → Manokwari: berangkat di hari laporan pertama, tiba di hari laporan terakhir.
        // Sisa jarak turun tiap hari seperti data aslinya; angka harian yang identik akan menjadi temuan isian tersalin.
        $result = $this->assess([
            $this->row(1, '2026-06-09', ['steam_time' => 1.5, 'steam_dist' => 15, 'distance_to_go' => 1025]),
            $this->row(2, '2026-06-10', ['distance_to_go' => 785]), $this->row(3, '2026-06-11', ['distance_to_go' => 545]),
            $this->row(4, '2026-06-12', ['distance_to_go' => 305]),
        ], [
            ['id' => 'port-9', 'vessel_id' => 'FIX', 'date' => '2026-06-09', 'type' => 'port', 'at' => null],
            ['id' => 'departure-9', 'vessel_id' => 'FIX', 'date' => '2026-06-09', 'type' => 'departure', 'at' => '2026-06-09 10:30:00'],
            ['id' => 'arrival-12', 'vessel_id' => 'FIX', 'date' => '2026-06-12', 'type' => 'arrival', 'at' => '2026-06-12 16:30:00'],
        ]);

        $this->assertCount(1, array_unique(array_column($result['rows_by_id'], 'segment_id')));
        $this->assertSame([false, false, false, false], array_values(array_column($result['rows_by_id'], 'incomplete')));
        $this->assertSame([], $result['findings']);
        $this->assertSame('arrival', $result['rows_by_id'][4]['context_events'][0]['type']);
    }

    public function test_cumulative_chain_reaches_the_last_report_when_arrival_is_on_the_same_date(): void
    {
        // Pola nyata PST Tangkiang → Surabaya, Oktober 2025.
        $rows = [];
        foreach ([18.6, 42.6, 66.6, 91.6] as $index => $hours) {
            $rows[] = $this->row($index + 1, sprintf('2026-06-%02d', 10 + $index), ['steam_time' => $hours, 'steam_dist' => $hours * 9, 'ship_speed' => 9]);
        }
        $result = $this->assess($rows, [
            ['id' => 'departure-10', 'vessel_id' => 'FIX', 'date' => '2026-06-10', 'type' => 'departure', 'at' => '2026-06-09 17:24:00'],
            ['id' => 'arrival-13', 'vessel_id' => 'FIX', 'date' => '2026-06-13', 'type' => 'arrival', 'at' => '2026-06-13 19:00:00'],
        ]);
        $chains = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'dugaan_kumulatif'));

        $this->assertSame([[1, 2, 3, 4]], array_column($chains, 'related_row_ids'));
        $this->assertSame('pola_berulang', $chains[0]['evidence']['support']);
    }

    public function test_passages_continue_across_gaps_and_one_day_route_changes_only_with_evidence(): void
    {
        $result = $this->assess([
            $this->row(1, '2026-06-01', ['vessel_id' => 'GAP']),
            $this->row(2, '2026-06-03', ['vessel_id' => 'GAP', 'distance_to_go' => 300]),
            $this->row(5, '2026-06-01', ['vessel_id' => 'AGAIN', 'distance_to_go' => 30]),
            $this->row(6, '2026-06-03', ['vessel_id' => 'AGAIN', 'distance_to_go' => 420]),
            $this->row(10, '2026-06-01', ['vessel_id' => 'PORT']),
            $this->row(11, '2026-06-03', ['vessel_id' => 'PORT']),
            $this->row(20, '2026-06-01', ['vessel_id' => 'BOUND']),
            $this->row(21, '2026-06-02', ['vessel_id' => 'BOUND', 'steam_time' => 48, 'steam_dist' => 480]),
            $this->row(30, '2026-06-01', ['vessel_id' => 'ROUTE']),
            $this->row(31, '2026-06-02', ['vessel_id' => 'ROUTE', 'destination' => 'PADANG']),
            $this->row(32, '2026-06-03', ['vessel_id' => 'ROUTE']),
            $this->row(40, '2026-05-31', ['vessel_id' => 'CLIPPED']),
            $this->row(41, '2026-06-01', ['vessel_id' => 'CLIPPED']),
        ], [
            ['id' => 'port-1', 'vessel_id' => 'PORT', 'date' => '2026-06-02', 'type' => 'port', 'at' => null],
            ['id' => 'arrival-1', 'vessel_id' => 'BOUND', 'date' => '2026-06-02', 'type' => 'arrival', 'at' => '2026-06-02 08:00:00'],
        ]);
        $gaps = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'jeda_laporan'));
        $gaps = array_column($gaps, null, 'vessel_id');
        $this->assertSame(['AGAIN', 'GAP'], array_keys($gaps));
        $this->assertSame(['2026-06-02'], $gaps['GAP']['evidence']['missing_dates']);
        $this->assertTrue($gaps['GAP']['evidence']['possible_continuation']);
        // Sisa jarak mengecil: masih pelayaran yang sama, tetapi ditandai terpotong karena ada tanggal kosong.
        $this->assertSame($result['rows_by_id'][1]['segment_id'], $result['rows_by_id'][2]['segment_id']);
        $this->assertTrue($result['rows_by_id'][1]['incomplete']);
        // Sisa jarak membesar: kapal sudah memulai pelayaran baru pada rute yang sama.
        $this->assertFalse($gaps['AGAIN']['evidence']['possible_continuation']);
        $this->assertNotSame($result['rows_by_id'][5]['segment_id'], $result['rows_by_id'][6]['segment_id']);
        $this->assertTrue($result['rows_by_id'][6]['incomplete']);
        $this->assertNotSame($result['rows_by_id'][10]['segment_id'], $result['rows_by_id'][11]['segment_id']);
        $this->assertFalse($result['rows_by_id'][10]['incomplete']);
        $this->assertSame($result['rows_by_id'][20]['segment_id'], $result['rows_by_id'][21]['segment_id']);
        $this->assertSame('arrival', $result['rows_by_id'][21]['context_events'][0]['type']);
        $this->assertTrue($result['rows_by_id'][21]['context_events'][0]['ordering_ambiguous']);
        $chains = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'dugaan_kumulatif'));
        $this->assertSame([[20, 21]], array_column($chains, 'related_row_ids'));
        $rebounds = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'rute_berubah_sementara'));
        // Yang menyimpang hanya satu laporan; laporan sebelum dan sesudahnya menjadi bukti, bukan ikut ditandai.
        $this->assertSame([31], $rebounds[0]['related_row_ids']);
        $this->assertSame([30, 32], [$rebounds[0]['evidence']['before_row_id'], $rebounds[0]['evidence']['after_row_id']]);
        $this->assertSame([], $result['rows_by_id'][30]['finding_ids']);
        // Rute sumber tetap tertulis PADANG, tetapi laporannya tetap di pelayaran yang sama dan pelayarannya lengkap.
        $this->assertSame('PADANG', $result['rows_by_id'][31]['destination']);
        $this->assertCount(1, array_unique([$result['rows_by_id'][30]['segment_id'], $result['rows_by_id'][31]['segment_id'], $result['rows_by_id'][32]['segment_id']]));
        $this->assertFalse($result['rows_by_id'][32]['incomplete']);
        $this->assertTrue($result['rows_by_id'][41]['incomplete']);
        $this->assertSame($result['rows_by_id'][40]['segment_id'], $result['rows_by_id'][41]['segment_id']);
        $this->assertSame(12, $result['summary']['rows_scanned']);
    }

    public function test_cumulative_chain_survives_a_one_day_route_change_inside_the_passage(): void
    {
        // Pola nyata APE Jakarta → Bitung, Maret 2026: laporan 12 Maret tertulis tujuan Surabaya.
        $rows = [];
        foreach ([[9.5, 115.9, 'BITUNG'], [33.5, 420.2, 'BITUNG'], [56.5, 712.2, 'SURABAYA'], [80.5, 1013.0, 'BITUNG'], [104.5, 1317.5, 'BITUNG']] as $index => [$hours, $nm, $to]) {
            $rows[] = $this->row($index + 1, sprintf('2026-06-%02d', 10 + $index), ['destination' => $to,
                'steam_time' => $hours, 'steam_dist' => $nm, 'ship_speed' => round($nm / $hours, 2)]);
        }
        $result = $this->assess($rows);
        $chains = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'dugaan_kumulatif'));

        $this->assertCount(1, array_unique(array_column($result['rows_by_id'], 'segment_id')));
        $this->assertSame([[1, 2, 3, 4, 5]], array_column($chains, 'related_row_ids'));
        $this->assertNotNull($result['rows_by_id'][5]['speed_used']);
    }

    public function test_renamed_route_end_stays_in_the_passage_only_when_distance_to_go_falls_by_the_days_distance(): void
    {
        $result = $this->assess([
            $this->row(1, '2026-06-01', ['departure' => 'TRISAKTI BANJARMASIN', 'destination' => 'MAKASSAR', 'distance_to_go' => 500]),
            $this->row(2, '2026-06-02', ['departure' => 'BANJARMASIN', 'destination' => 'MAKASSAR', 'distance_to_go' => 260]),
            $this->row(3, '2026-06-03', ['departure' => 'BANJARMASIN', 'destination' => 'MAKASSAR', 'distance_to_go' => 20]),
            // Pola ASG 5 Des 2025: tujuan berganti, sisa jarak hampir tidak turun -> tujuan memang berubah.
            $this->row(10, '2026-06-01', ['vessel_id' => 'DIV', 'departure' => 'BANJARMASIN', 'destination' => 'SEMARANG', 'distance_to_go' => 196.5]),
            $this->row(11, '2026-06-02', ['vessel_id' => 'DIV', 'departure' => 'BANJARMASIN', 'destination' => 'JAKARTA', 'distance_to_go' => 185.1, 'steam_dist' => 211.4, 'ship_speed' => 8.81]),
            // Kedua ujung berganti: pelayaran berikutnya.
            $this->row(20, '2026-06-01', ['vessel_id' => 'NXT', 'distance_to_go' => 500]),
            $this->row(21, '2026-06-02', ['vessel_id' => 'NXT', 'departure' => 'SURABAYA', 'destination' => 'MAKASSAR', 'distance_to_go' => 260]),
            // Sisa jarak kosong: tidak ada bukti, tetap terpisah.
            $this->row(30, '2026-06-01', ['vessel_id' => 'NUL', 'distance_to_go' => null]),
            $this->row(31, '2026-06-02', ['vessel_id' => 'NUL', 'departure' => 'TANJUNG PRIOK', 'distance_to_go' => null]),
        ]);
        $segment = fn (int $id) => $result['rows_by_id'][$id]['segment_id'];
        $this->assertSame([$segment(1), $segment(1)], [$segment(2), $segment(3)]);
        $this->assertNotSame($segment(10), $segment(11));
        $this->assertNotSame($segment(20), $segment(21));
        $this->assertNotSame($segment(30), $segment(31));
        $renamed = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'nama_rute_berubah'));
        $this->assertSame([[2]], array_column($renamed, 'related_row_ids'));
        $this->assertSame(['TRISAKTI BANJARMASIN|MAKASSAR', 'BANJARMASIN|MAKASSAR'], $renamed[0]['evidence']['routes']);
        $this->assertSame([240.0, 240.0], [$renamed[0]['evidence']['drop'], $renamed[0]['evidence']['distance']]);
        $this->assertSame('TRISAKTI BANJARMASIN', $result['rows_by_id'][1]['source_departure']);
    }

    public function test_cumulative_chain_is_detected_across_a_renamed_departure(): void
    {
        // Pola AKA 19–20 Sep 2026: jam naik 24 dan jarak naik 180, sama dengan turunnya sisa jarak.
        $result = $this->assess([
            $this->row(1, '2026-06-19', ['departure' => 'TRISAKTI BANJARMASIN', 'destination' => 'MAKASSAR',
                'steam_time' => 17.3, 'steam_dist' => 135.8, 'ship_speed' => 7.85, 'distance_to_go' => 200.2]),
            $this->row(2, '2026-06-20', ['departure' => 'BANJARMASIN', 'destination' => 'MAKASSAR',
                'steam_time' => 41.3, 'steam_dist' => 315.8, 'ship_speed' => 7.65, 'distance_to_go' => 20.2]),
        ]);
        $chains = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'dugaan_kumulatif'));
        $this->assertSame([[1, 2]], array_column($chains, 'related_row_ids'));
        $this->assertSame(7.65, $result['rows_by_id'][2]['speed_used']);
    }

    public function test_distance_to_go_rising_inside_a_passage_and_a_copied_report_are_flagged(): void
    {
        $result = $this->assess([
            // Pola MAG 30 Mei 2026: 339 lalu 19.735 NM.
            $this->row(1, '2026-06-01', ['distance_to_go' => 339]),
            $this->row(2, '2026-06-02', ['distance_to_go' => 19735, 'steam_dist' => 239, 'ship_speed' => 9.96]),
            $this->row(3, '2026-06-03', ['distance_to_go' => 14, 'steam_dist' => 238, 'ship_speed' => 9.92]),
            // Pola ASR 3–4 Nov 2025: isian identik dengan hari sebelumnya.
            $this->row(10, '2026-06-01', ['vessel_id' => 'CPY', 'distance_to_go' => 347.9, 'steam_time' => 13.7, 'steam_dist' => 109.8, 'ship_speed' => 8.01]),
            $this->row(11, '2026-06-02', ['vessel_id' => 'CPY', 'distance_to_go' => 347.9, 'steam_time' => 13.7, 'steam_dist' => 109.8, 'ship_speed' => 8.01]),
            // Naik 12,7 NM (rute dihitung ulang) dan sisa jarak kosong tidak ditandai.
            $this->row(20, '2026-06-01', ['vessel_id' => 'SML', 'distance_to_go' => 191.3]),
            $this->row(21, '2026-06-02', ['vessel_id' => 'SML', 'distance_to_go' => 204, 'steam_dist' => 241]),
            $this->row(30, '2026-06-01', ['vessel_id' => 'NUL', 'distance_to_go' => null]),
            $this->row(31, '2026-06-02', ['vessel_id' => 'NUL', 'distance_to_go' => 80, 'steam_dist' => 239]),
        ]);
        $related = fn (string $code) => array_column(array_values(array_filter($result['findings'],
            fn ($finding) => $finding['code'] === $code)), 'related_row_ids');
        $this->assertSame([[1, 2]], $related('sisa_jarak_naik'));
        $this->assertSame([[11]], $related('laporan_tersalin'));
    }

    public function test_arrival_whose_route_differs_from_every_at_sea_report_inside_its_trip_is_flagged(): void
    {
        $arrival = fn (int $id, string $from, string $to, string $departed, string $arrived, array $extra = []) => array_replace(['id' => $id,
            'vessel_id' => 'FIX', 'departure_port' => $from, 'destination' => $to, 'departure_at' => $departed, 'arrival_at' => $arrived,
            'distance_nm' => 300.0, 'pairing_status' => 'terverifikasi', 'times_measured' => true], $extra);
        // Pola RAH 20 Okt 2025: laporan tiba SEMARANG → JAKARTA, laporan di laut TANJUNG EMAS → TANJUNG PRIOK.
        $result = (new AtSeaAssessment)->assess([
            $this->row(1, '2026-06-10', ['departure' => 'TANJUNG EMAS', 'destination' => 'TANJUNG PRIOK']),
            $this->row(2, '2026-06-20', ['departure' => 'SURABAYA', 'destination' => 'MAKASSAR']),
        ], [], Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'), [
            $arrival(100, 'SEMARANG', 'JAKARTA', '2026-06-10 07:12:00', '2026-06-11 06:54:00'),
            $arrival(101, 'SURABAYA', 'MAKASSAR', '2026-06-19 20:00:00', '2026-06-21 08:00:00'),
            $arrival(102, 'SEMARANG', 'JAKARTA', '2026-06-10 07:12:00', '2026-06-11 06:54:00', ['pairing_status' => 'perlu_ditinjau']),
            $arrival(103, 'SEMARANG', 'JAKARTA', '2026-06-09 07:00:00', '2026-06-11 07:00:00', ['distance_nm' => 5000.0]),
            $arrival(104, 'SEMARANG', 'JAKARTA', '2026-06-10 07:12:00', '2026-06-11 06:54:00', ['times_measured' => false]),
            $arrival(105, 'SEMARANG', 'JAKARTA', '2026-06-10 13:00:00', '2026-06-11 06:54:00'),
        ]);
        $found = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'rute_tiba_berbeda'));
        $this->assertSame([[1]], array_column($found, 'related_row_ids'));
        $this->assertSame([100, 'SEMARANG|JAKARTA', ['TANJUNG EMAS|TANJUNG PRIOK']],
            [$found[0]['evidence']['arrival_id'], $found[0]['evidence']['arrival_route'], $found[0]['evidence']['at_sea_routes']]);
    }

    public function test_hours_and_distance_are_not_summed_when_distance_over_hours_is_impossible(): void
    {
        $result = $this->assess([
            // Pola PNN 17 Jul 2026 (2.191 NM dalam 24 jam) dan ODI 30 Agu 2026 (494,4 NM dalam 12 jam).
            $this->row(1, '2026-06-01', ['steam_time' => 24, 'steam_dist' => 2191, 'ship_speed' => 91.29]),
            $this->row(2, '2026-06-02', ['vessel_id' => 'ODI', 'steam_time' => 12, 'steam_dist' => 494.4, 'ship_speed' => 0]),
            $this->row(3, '2026-06-03', ['vessel_id' => 'OKE']),
        ]);
        $rows = $result['rows_by_id'];

        $this->assertSame([false, false, false, false, true, true], [$rows[1]['hours_ok'], $rows[1]['distance_ok'],
            $rows[2]['hours_ok'], $rows[2]['distance_ok'], $rows[3]['hours_ok'], $rows[3]['distance_ok']]);
        $this->assertContains('Jarak ÷ jam di atas 25 knot, jadi jam atau jaraknya keliru.', $rows[1]['metric_reasons']['distance']);
    }

    public function test_fuel_is_split_into_mfo_and_hsd(): void
    {
        $row = $this->assess([$this->row(1, '2026-06-01', ['me_mfo' => 500, 'ae_mfo' => 100, 'boiler_mfo' => 10,
            'me_hsd' => 20, 'ae_hsd' => 30, 'boiler_hsd' => 5, 'genset_consum_hsd' => 15])])['rows_by_id'][1];

        $this->assertSame([610.0, 70.0], [$row['fuel_mfo'], $row['fuel_hsd']]);
        $this->assertSame([500.0, 20.0], [$row['fuel_me_mfo'], $row['fuel_me_hsd']]);
    }

    public function test_fuel_with_a_main_engine_finding_or_a_negative_part_is_not_valid(): void
    {
        $rows = $this->assess([
            $this->row(1, '2026-06-01', ['me_mfo' => 500, 'me_hsd' => 0]),
            // BBM mesin utama 0 padahal berlayar 24 jam dan 240 NM.
            $this->row(2, '2026-06-02', ['vessel_id' => 'ODI', 'me_mfo' => 0, 'me_hsd' => 0]),
            $this->row(3, '2026-06-03', ['vessel_id' => 'OKE', 'me_mfo' => 500, 'me_hsd' => 0, 'ae_hsd' => -5]),
        ])['rows_by_id'];

        $this->assertSame([true, false, false], [$rows[1]['fuel_ok'], $rows[2]['fuel_ok'], $rows[3]['fuel_ok']]);
    }

    public function test_short_report_is_not_called_impossible_because_its_hours_were_rounded(): void
    {
        $result = $this->assess([
            // 0,1 jam bisa berasal dari 0,149 jam: 2,6 NM ÷ 0,149 = 17,4 knot, wajar untuk kapal cepat.
            $this->row(1, '2026-06-01', ['steam_time' => 0.1, 'steam_dist' => 2.6, 'ship_speed' => 17.4]),
            // Kesalahan besar tetap tertangkap walau jam diberi kelonggaran pembulatan.
            $this->row(2, '2026-06-02', ['vessel_id' => 'ODI', 'steam_time' => 0.5, 'steam_dist' => 300, 'ship_speed' => 12]),
        ]);
        $rows = $result['rows_by_id'];

        $this->assertNotContains('Jarak ÷ jam di atas 25 knot, jadi jam atau jaraknya keliru.', $rows[1]['metric_reasons']['distance']);
        $this->assertSame([true, false], [$rows[1]['distance_ok'], $rows[2]['distance_ok']]);
    }

    public function test_arrival_with_a_midnight_time_is_not_trusted_as_a_trip_window(): void
    {
        // Pola ODI 19 Okt 2025: berangkat tercatat tepat 00.00, kemungkinan hanya tanggal; laporan siang itu milik pelayaran sebelumnya.
        $result = (new AtSeaAssessment)->assess([$this->row(1, '2026-06-10', ['departure' => 'MAKASSAR', 'destination' => 'AMBON'])], [],
            Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'), [['id' => 7, 'vessel_id' => 'FIX', 'departure_port' => 'AMBON',
                'destination' => 'SORONG', 'departure_at' => '2026-06-10 00:00:00', 'arrival_at' => '2026-06-11 12:00:00',
                'distance_nm' => 300.0, 'pairing_status' => 'terverifikasi', 'times_measured' => true]]);

        $this->assertSame([], array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'rute_tiba_berbeda')));
    }

    public function test_new_departure_name_after_a_recorded_departure_is_a_new_passage_not_a_rename(): void
    {
        // Pola PST 20–21 Nov 2025: tiba Baubau 15.30, berangkat lagi 10.00; sisa jarak ke Surabaya kebetulan menyambung.
        $result = $this->assess([
            $this->row(1, '2026-06-20', ['departure' => 'KENDARI', 'destination' => 'SURABAYA', 'distance_to_go' => 600]),
            $this->row(2, '2026-06-21', ['departure' => 'BAUBAU', 'destination' => 'SURABAYA', 'distance_to_go' => 360]),
        ], [['id' => 'departure-1', 'vessel_id' => 'FIX', 'date' => '2026-06-21', 'type' => 'departure', 'at' => '2026-06-21 10:00:00']]);

        $this->assertNotSame($result['rows_by_id'][1]['segment_id'], $result['rows_by_id'][2]['segment_id']);
        $this->assertSame([], array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'nama_rute_berubah')));
    }

    public function test_port_names_that_are_times_dates_or_positions_are_flagged_without_changing_the_route(): void
    {
        $result = $this->assess([
            $this->row(1, '2026-06-01', ['departure' => '00.30', 'destination' => 'DOBO']),
            $this->row(2, '2026-06-03', ['vessel_id' => 'OGO', 'departure' => '04 25 590 S / 107 02 210 E', 'destination' => 'BELAWAN']),
            $this->row(3, '2026-06-05', ['vessel_id' => 'OPA', 'departure' => '16 NM BARAT DAYA P.DEWAKANG', 'destination' => '07/2026']),
            // Nama berhuruf tanpa pola posisi tetap dianggap nama pelabuhan.
            $this->row(4, '2026-06-07', ['vessel_id' => 'TUA', 'departure' => 'TUAL S', 'destination' => 'SELAT PANJANG']),
        ]);
        $odd = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'nama_pelabuhan_tidak_wajar'));
        $this->assertSame([[1], [2], [3]], array_column($odd, 'related_row_ids'));
        $this->assertSame(['departure' => '16 NM BARAT DAYA P.DEWAKANG', 'destination' => '07/2026'], $odd[2]['evidence']['fields']);
        $this->assertSame('00.30|DOBO', $result['rows_by_id'][1]['route_key']);
    }

    public function test_zero_main_engine_fuel_while_sailing_is_flagged_but_missing_or_stationary_is_not(): void
    {
        $result = $this->assess([
            $this->row(1, '2026-06-01', ['me_mfo' => 0, 'me_hsd' => 0, 'distance_to_go' => 900]),
            $this->row(2, '2026-06-02', ['me_mfo' => 0, 'me_hsd' => null, 'distance_to_go' => 660]),
            $this->row(3, '2026-06-03', ['me_mfo' => 0, 'me_hsd' => 0, 'steam_dist' => 0, 'ship_speed' => 0, 'distance_to_go' => 660]),
            $this->row(4, '2026-06-04', ['me_mfo' => 4000, 'me_hsd' => 0, 'distance_to_go' => 420]),
        ]);
        $zero = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'bbm_me_nol_berlayar'));
        $this->assertSame([[1]], array_column($zero, 'related_row_ids'));
        $this->assertSame(0.0, $result['rows_by_id'][1]['me_fuel']);
        // Keterangan "dipakai di hitungan" ikut menyebut BBM, bukan hanya speed, jam, dan jarak.
        $this->assertSame(['Tidak dipakai: BBM.', ''], [$result['rows_by_id'][1]['usage'], $result['rows_by_id'][4]['usage']]);
        $this->assertNull($result['rows_by_id'][2]['me_fuel']);
    }

    public function test_main_engine_fuel_far_above_the_vessels_own_median_needs_ten_comparable_reports(): void
    {
        $rows = [];
        foreach (range(1, 10) as $day) {
            $rows[] = $this->row($day, sprintf('2026-06-%02d', $day), ['me_mfo' => 4800, 'me_hsd' => 0, 'distance_to_go' => 5000 - 240 * $day]);
        }
        // Pola OSI 24 Jun 2026: satu laporan sepuluh kali kebiasaan kapal itu.
        $rows[] = $this->row(11, '2026-06-11', ['me_mfo' => 48000, 'me_hsd' => 0, 'distance_to_go' => 2360]);
        foreach (range(1, 3) as $day) {
            $rows[] = $this->row(20 + $day, sprintf('2026-06-%02d', $day), ['vessel_id' => 'FEW',
                'me_mfo' => $day === 3 ? 90000 : 4800, 'me_hsd' => 0, 'distance_to_go' => 5000 - 240 * $day]);
        }
        $odd = array_values(array_filter($this->assess($rows)['findings'], fn ($finding) => $finding['code'] === 'bbm_me_tidak_biasa'));
        $this->assertSame([[11]], array_column($odd, 'related_row_ids'));
        $this->assertSame([2000.0, 200.0, 10.0, 11], [$odd[0]['evidence']['rate'], $odd[0]['evidence']['median'],
            $odd[0]['evidence']['ratio'], $odd[0]['evidence']['sample']]);
    }

    public function test_auxiliary_hsd_far_above_almost_every_other_report_leaves_out_only_its_hsd(): void
    {
        $rows = [];
        foreach (range(1, 20) as $day) {
            $rows[] = $this->row($day, sprintf('2026-06-%02d', $day), ['me_mfo' => 4800, 'me_hsd' => 0, 'ae_hsd' => 2000 + 50 * $day, 'distance_to_go' => 6000 - 240 * $day]);
        }
        // Pola HSJ 8 Sep 2026: HSD mesin bantu 24.011 L, padahal laporan lain 2.000–3.500 L (salah ketik digit).
        $rows[] = $this->row(21, '2026-06-21', ['me_mfo' => 4800, 'me_hsd' => 0, 'ae_hsd' => 24011, 'distance_to_go' => 960]);
        // Kapal dengan kurang dari 20 laporan tidak punya patokan.
        foreach (range(1, 3) as $day) {
            $rows[] = $this->row(30 + $day, sprintf('2026-06-%02d', $day), ['vessel_id' => 'FEW', 'me_mfo' => 4800, 'me_hsd' => 0,
                'ae_hsd' => $day === 3 ? 24011 : 2000, 'distance_to_go' => 5000 - 240 * $day]);
        }
        $result = $this->assess($rows);

        $odd = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'hsd_tidak_biasa'));
        $this->assertSame([[21]], array_column($odd, 'related_row_ids'));
        $this->assertSame([24011.0, 3000.0], [$odd[0]['evidence']['hsd'], $odd[0]['evidence']['p95']]);
        $this->assertSame([true, false], [$result['rows_by_id'][21]['fuel_ok'], $result['rows_by_id'][21]['hsd_ok']]);
        $this->assertSame('Tidak dipakai: HSD.', $result['rows_by_id'][21]['usage']);
        $this->assertSame([true, true], [$result['rows_by_id'][20]['hsd_ok'], $result['rows_by_id'][33]['hsd_ok']]);
    }

    public function test_one_report_with_far_more_reefers_than_every_other_report_leaves_out_only_its_reefer_count(): void
    {
        $rows = [];
        foreach (range(1, 20) as $day) {
            $rows[] = $this->row($day, sprintf('2026-06-%02d', $day), ['total_rf' => $day % 5, 'distance_to_go' => 6000 - 240 * $day]);
        }
        // Pola PAH 16 Jun 2026: 166 reefer, padahal laporan lain paling banyak 4 (salah ketik).
        $rows[] = $this->row(21, '2026-06-21', ['total_rf' => 166, 'distance_to_go' => 960]);
        // Muatan nyata berulang di beberapa laporan (pola TBE 42 reefer di 5 laporan): tidak ditandai.
        foreach (range(1, 20) as $day) {
            $rows[] = $this->row(40 + $day, sprintf('2026-06-%02d', $day), ['vessel_id' => 'TBE', 'total_rf' => $day <= 5 ? 42 : $day % 6,
                'distance_to_go' => 6000 - 240 * $day]);
        }
        $result = $this->assess($rows);

        $odd = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'reefer_tidak_biasa'));
        $this->assertSame([[21]], array_column($odd, 'related_row_ids'));
        $this->assertSame([166, 4], [$odd[0]['evidence']['reefers'], $odd[0]['evidence']['others_max']]);
        $this->assertSame([false, true, true], [$result['rows_by_id'][21]['reefer_ok'], $result['rows_by_id'][21]['fuel_ok'], $result['rows_by_id'][20]['reefer_ok']]);
        $this->assertSame('Tidak dipakai: jumlah reefer.', $result['rows_by_id'][21]['usage']);
        $this->assertTrue($result['rows_by_id'][41]['reefer_ok']);
    }

    public function test_main_engine_fuel_far_below_the_vessels_own_median_at_its_usual_speed_is_flagged_and_not_valid(): void
    {
        $rows = $this->usualFuelDays();
        // Salah digit: 20 L untuk sehari penuh. Bukan m³, karena 20.000 L juga jauh dari kebiasaan kapal.
        $rows[] = $this->row(11, '2026-06-11', ['me_mfo' => 20, 'me_hsd' => 0, 'distance_to_go' => 2360]);
        // Speed ditolak (0 padahal berjarak); laju diambil dari jarak ÷ jam = 10 knot.
        $rows[] = $this->row(12, '2026-06-12', ['ship_speed' => 0, 'me_mfo' => 20, 'me_hsd' => 0, 'distance_to_go' => 2120]);
        // Hari berangkat 8 jam juga diperiksa terhadap nilai tengah laporan 12–25 jam.
        $rows[] = $this->row(13, '2026-06-13', ['steam_time' => 8, 'steam_dist' => 80, 'me_mfo' => 8, 'me_hsd' => 0, 'distance_to_go' => 2040]);
        $result = $this->assess($rows);

        $low = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'bbm_me_sangat_rendah'));
        $this->assertSame([[11], [12], [13]], array_column($low, 'related_row_ids'));
        $this->assertSame([0.8, 200.0, 10.0, 10.0, 12], [$low[0]['evidence']['rate'], $low[0]['evidence']['median'],
            $low[0]['evidence']['speed'], $low[0]['evidence']['usual_speed'], $low[0]['evidence']['sample']]);
        $this->assertStringContainsString('240 kali lebih kecil', $low[0]['message']);
        $this->assertSame([true, false, false], [$result['rows_by_id'][1]['fuel_ok'], $result['rows_by_id'][11]['fuel_ok'], $result['rows_by_id'][12]['fuel_ok']]);
    }

    public function test_low_main_engine_fuel_is_not_flagged_when_slower_than_half_the_usual_speed_or_only_somewhat_low(): void
    {
        $rows = $this->usualFuelDays();
        // Separuh speed biasa pun masih butuh ±1/8 BBM (hukum baling-baling); di bawah separuh speed, BBM kecil bisa sah.
        $rows[] = $this->row(11, '2026-06-11', ['steam_dist' => 96, 'ship_speed' => 4, 'me_mfo' => 120, 'me_hsd' => 0, 'distance_to_go' => 2504]);
        // 1/7 nilai tengah: rendah, tetapi belum di bawah 1/8.
        $rows[] = $this->row(12, '2026-06-12', ['me_mfo' => 686, 'me_hsd' => 0, 'distance_to_go' => 2264]);

        $this->assertSame([], array_filter($this->assess($rows)['findings'], fn ($finding) => $finding['code'] === 'bbm_me_sangat_rendah'));
    }

    public function test_main_engine_fuel_written_in_cubic_metres_is_read_as_litres_when_that_matches_the_vessel(): void
    {
        $rows = $this->usualFuelDays();
        // Pola OGA Jul 2026: 4,8 ditulis untuk 4.800 L (m³ atau titik ribuan), juga pada hari berangkat 8 jam.
        $rows[] = $this->row(11, '2026-06-11', ['me_mfo' => 4.8, 'me_hsd' => 0, 'distance_to_go' => 2360]);
        $rows[] = $this->row(12, '2026-06-12', ['steam_time' => 8, 'steam_dist' => 80, 'me_mfo' => 1.6, 'me_hsd' => 0, 'distance_to_go' => 2280]);
        // Pola BGI: 98 bukan m³, karena 98.000 L jauh dari kebiasaan kapal; tetap ditandai rendah.
        $rows[] = $this->row(13, '2026-06-13', ['me_mfo' => 98, 'me_hsd' => 0, 'distance_to_go' => 2040]);
        $result = $this->assess($rows);

        $units = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'bbm_satuan'));
        $this->assertSame([[11], [12]], array_column($units, 'related_row_ids'));
        $this->assertStringContainsString('dibaca 4.800 L', $units[0]['message']);
        $rows = $result['rows_by_id'];
        $this->assertSame([4800.0, 1600.0, 98.0], [$rows[11]['fuel_me_mfo'], $rows[12]['fuel_me_mfo'], $rows[13]['fuel_me_mfo']]);
        $this->assertSame([4800.0, 4800.0], [$rows[11]['me_fuel'], $rows[11]['fuel_mfo']]);
        $this->assertSame([true, true, false], [$rows[11]['fuel_ok'], $rows[12]['fuel_ok'], $rows[13]['fuel_ok']]);
        $low = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'bbm_me_sangat_rendah'));
        $this->assertSame([[13]], array_column($low, 'related_row_ids'));
    }

    public function test_a_late_report_stored_under_the_next_date_returns_to_its_own_date(): void
    {
        // Pola HAY 16–17 Mar 2026: laporan 16 Mar dikirim pagi 17 Mar, lalu laporan 17 Mar menimpanya.
        $route = ['departure' => 'MAKASSAR', 'destination' => 'TIMIKA'];
        $before = $this->row(1, '2026-06-15', $route + ['distance_to_go' => 856]);
        $stored = $this->row(2, '2026-06-17', $route + ['steam_time' => 23, 'steam_dist' => 266.8, 'ship_speed' => 11.6, 'distance_to_go' => 307]);
        $late = $this->version(['tanggal' => '2026-06-17T00:58:00Z', 'steam_time' => '24', 'steam_dist' => '265', 'ship_speed' => '11.04', 'distance_to_go' => '592', 'me_mfo' => '9000']);
        $latest = $this->version(['tanggal' => '2026-06-17T11:23:00Z', 'steam_time' => '23', 'steam_dist' => '266.8', 'ship_speed' => '11.6', 'distance_to_go' => '307', 'me_mfo' => '8700']);

        $rows = array_column(AtSeaAssessment::lateReports([$before, $stored], [2 => [$late, $latest]]), null, 'id');

        $this->assertSame(['2026-06-16', '2026-06-17'], [$rows[-2]['report_date'], $rows[2]['report_date']]);
        $this->assertSame(['265', '592', '8700'], [$rows[-2]['steam_dist'], $rows[-2]['distance_to_go'], $rows[2]['me_mfo']]);
        $result = $this->assess(array_values($rows), [], '2026-06-15', '2026-06-30');
        // Tanggal 16 tidak lagi kosong dan ketiganya satu pelayaran.
        $this->assertSame(['laporan_telat'], array_column($result['findings'], 'code'));
        $this->assertSame([-2, 2], $result['findings'][0]['related_row_ids']);
        $this->assertStringContainsString('dikembalikan ke 2026-06-16', $result['findings'][0]['message']);
        $this->assertSame([9000.0, 265.0], [$result['rows_by_id'][-2]['fuel_me_mfo'], $result['rows_by_id'][-2]['nm']]);
        $this->assertCount(1, array_unique(array_column($result['rows_by_id'], 'segment_id')));
    }

    public function test_versions_that_correct_the_same_day_or_meet_a_filled_date_stay_where_they_are(): void
    {
        $versions = [2 => [$this->version(['distance_to_go' => '592', 'steam_dist' => '265']), $this->version(['distance_to_go' => '307', 'steam_dist' => '266.8'])]];
        // Tanggal sebelumnya sudah punya laporan: tidak ada yang dipindah.
        $filled = [$this->row(1, '2026-06-16', ['distance_to_go' => 592]), $this->row(2, '2026-06-17', ['distance_to_go' => 307, 'steam_dist' => 266.8])];
        $this->assertSame($filled, AtSeaAssessment::lateReports($filled, $versions));
        // Koreksi pada hari yang sama: sisa jarak tidak turun sebesar jarak versi lain.
        $alone = [$this->row(2, '2026-06-17', ['distance_to_go' => 307])];
        $corrections = [2 => [$this->version(['distance_to_go' => '307', 'me_mfo' => '8000']), $this->version(['distance_to_go' => '307', 'me_mfo' => '8700'])]];
        $this->assertSame($alone, AtSeaAssessment::lateReports($alone, $corrections));
    }

    public function test_a_vessel_that_mostly_writes_cubic_metres_keeps_its_litre_reports(): void
    {
        // Pola MEN Agt–Okt 2026: hampir semua laporan ditulis m³ (22,5), beberapa dalam liter.
        $rows = array_map(fn ($day) => $this->row($day, sprintf('2026-06-%02d', $day),
            ['me_mfo' => 22.5, 'me_hsd' => 0, 'distance_to_go' => 5000 - 240 * $day]), range(1, 10));
        $rows[] = $this->row(11, '2026-06-11', ['me_mfo' => 22000, 'me_hsd' => 0, 'distance_to_go' => 2360]);
        $rows[] = $this->row(12, '2026-06-12', ['me_mfo' => 21500, 'me_hsd' => 0, 'distance_to_go' => 2120]);
        $result = $this->assess($rows);

        $this->assertSame(['bbm_satuan' => 10], array_count_values(array_column($result['findings'], 'code')));
        $this->assertSame([22500.0, 22000.0], [$result['rows_by_id'][1]['fuel_me_mfo'], $result['rows_by_id'][11]['fuel_me_mfo']]);
        $this->assertTrue($result['rows_by_id'][11]['fuel_ok']);
    }

    /** Sepuluh hari berlayar 24 jam pada 10 knot dengan BBM M/E 200 L/jam. */
    private function usualFuelDays(): array
    {
        return array_map(fn ($day) => $this->row($day, sprintf('2026-06-%02d', $day),
            ['me_mfo' => 4800, 'me_hsd' => 0, 'distance_to_go' => 5000 - 240 * $day]), range(1, 10));
    }

    public function test_hours_equal_to_or_swapped_with_distance_are_explained_on_the_existing_finding(): void
    {
        $result = $this->assess([
            // Pola HSA 31 Mar 2026 dan MAR 8 Jun 2026.
            $this->row(1, '2026-06-01', ['steam_time' => 251.5, 'steam_dist' => 251.5, 'ship_speed' => 1]),
            $this->row(2, '2026-06-03', ['vessel_id' => 'MAR', 'steam_time' => 269, 'steam_dist' => 24, 'ship_speed' => 0.09]),
        ]);
        $first = fn (int $id) => current(array_filter($result['findings'], fn ($finding) => $finding['related_row_ids'] === [$id]));
        $this->assertSame('steam_time', $first(1)['code']);
        $this->assertStringContainsString('Jam sama persis dengan jarak', $first(1)['message']);
        $this->assertStringContainsString('11,21 knot', $first(2)['message']);
        $this->assertCount(1, array_filter($result['findings'], fn ($finding) => $finding['related_row_ids'] === [1]));
    }

    public function test_speed_difference_above_half_a_knot_is_held_even_at_small_precision(): void
    {
        $result = $this->assess([$this->row(1, '2026-06-01', ['ship_speed' => 10.5000005])]);
        $this->assertNull($result['rows_by_id'][1]['speed_used']);
        $this->assertContains('kecepatan_tidak_konsisten', array_column($result['findings'], 'code'));
        $exact = $this->assess([$this->row(2, '2026-06-01', ['ship_speed' => 1.1, 'steam_time' => 10, 'steam_dist' => 6])]);
        $this->assertSame(1.1, $exact['rows_by_id'][2]['speed_used']);
    }

    public function test_real_missing_fields_are_not_measured_zero_and_a_zero_duration_distance_is_held(): void
    {
        $result = $this->assess([
            $this->row(1, '2026-06-01', ['raw_payload' => ['id' => 'source-1', 'ship_speed' => 10, 'departure' => 'JAKARTA', 'destination' => 'SURABAYA']]),
            $this->row(2, '2026-06-02', ['steam_time' => 0, 'steam_dist' => 20, 'ship_speed' => 0]),
            $this->row(3, '2026-06-03', ['steam_time' => 0, 'steam_dist' => 0, 'ship_speed' => 0]),
        ]);
        $this->assertNull($result['rows_by_id'][1]['hours']);
        $this->assertNull($result['rows_by_id'][1]['nm']);
        $this->assertNull($result['rows_by_id'][1]['speed_used']);
        $this->assertFalse($result['rows_by_id'][2]['distance_ok']);
        $this->assertNotEmpty($result['rows_by_id'][2]['finding_ids']);
        $this->assertTrue($result['rows_by_id'][3]['hours_ok']);
        $this->assertTrue($result['rows_by_id'][3]['distance_ok']);
        $this->assertSame([], $result['rows_by_id'][3]['finding_ids']);
        $this->assertSame(0.0, $result['summary']['distance_known']);
        $this->assertNull($result['summary']['distance_total']);
    }

    public function test_cumulative_epsilon_is_limited_to_candidate_thresholds_and_two_rows_are_limited_evidence(): void
    {
        // Laporan siang ke siang berjarak 24 jam; pola kumulatif diterima pada kenaikan 22–26 jam.
        $result = $this->assess([
            $this->row(1, '2026-06-01', ['vessel_id' => 'LOW']),
            $this->row(2, '2026-06-02', ['vessel_id' => 'LOW', 'steam_time' => 45.9999995, 'steam_dist' => 459.999995]),
            $this->row(4, '2026-06-01', ['vessel_id' => 'HIGH']),
            $this->row(5, '2026-06-02', ['vessel_id' => 'HIGH', 'steam_time' => 50.0000005, 'steam_dist' => 500.000005]),
            $this->row(6, '2026-06-01', ['vessel_id' => 'OUTSIDE']),
            $this->row(7, '2026-06-02', ['vessel_id' => 'OUTSIDE', 'steam_time' => 50.000002, 'steam_dist' => 500.00002]),
            $this->row(8, '2026-06-01', ['vessel_id' => 'SMALL', 'steam_time' => 12, 'steam_dist' => 120]),
            $this->row(9, '2026-06-02', ['vessel_id' => 'SMALL', 'steam_time' => 26.5, 'steam_dist' => 265]),
        ]);
        $chains = array_column(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'dugaan_kumulatif'), null, 'vessel_id');
        $this->assertSame([1, 2], $chains['LOW']['related_row_ids']);
        $this->assertSame([4, 5], $chains['HIGH']['related_row_ids']);
        $this->assertSame('bukti_terbatas', $chains['HIGH']['evidence']['support']);
        $this->assertArrayNotHasKey('OUTSIDE', $chains);
        // Kenaikan 14,5 jam bukan pola siang-ke-siang: hanya ditandai lebih dari 25 jam, speed-nya tidak dipakai.
        $this->assertArrayNotHasKey('SMALL', $chains);
        $this->assertSame([10.0, null], [$result['rows_by_id'][6]['speed_used'], $result['rows_by_id'][9]['speed_used']]);
    }

    public function test_context_findings_and_negative_fuel_are_traceable_without_inflating_filtered_summary(): void
    {
        $result = $this->assess([
            $this->row(1, '2026-05-31', ['ship_speed' => 0]),
            $this->row(2, '2026-06-01', ['me_mfo' => -2, 'fuel' => 648]),
            $this->row(3, '2026-06-02', ['ship_speed' => 0]),
        ], [], '2026-06-01', '2026-06-01');
        $this->assertSame(['nilai_negatif'], array_column($result['findings'], 'code'));
        $this->assertSame(['me_mfo' => -2], $result['findings'][0]['evidence']['values']);
        $this->assertSame(648.0, $result['rows_by_id'][2]['fuel']);
        $this->assertSame(1, $result['summary']['rows_with_finding']);
        $filtered = (new AtSeaAssessment)->summarize($result['rows_by_id'], []);
        $this->assertSame(1, $filtered['rows_scanned']);
        $this->assertSame(0, $filtered['rows_with_finding']);
        $this->assertSame(0, $filtered['vessels_affected']);
        $this->assertSame([], $filtered['counts']);
    }

    public function test_summary_counts_reports_per_anomaly_type_and_per_vessel(): void
    {
        $summary = $this->assess([
            // AAA: satu rangkaian kumulatif = satu temuan, tiga laporan.
            $this->row(1, '2026-06-01', ['vessel_id' => 'AAA']),
            $this->row(2, '2026-06-02', ['vessel_id' => 'AAA', 'steam_time' => 48, 'steam_dist' => 480]),
            $this->row(3, '2026-06-03', ['vessel_id' => 'AAA', 'steam_time' => 72, 'steam_dist' => 720]),
            // BBB: satu laporan speed nol dan satu laporan tanpa catatan.
            $this->row(4, '2026-06-01', ['vessel_id' => 'BBB', 'ship_speed' => 0]),
            $this->row(5, '2026-06-02', ['vessel_id' => 'BBB']),
        ])['summary'];

        $this->assertSame(['dugaan_kumulatif', 'speed_nol_berjarak'], array_keys($summary['by_code']));
        $this->assertSame(['findings' => 1, 'reports' => 3, 'vessels' => ['AAA' => 3]], $summary['by_code']['dugaan_kumulatif']);
        $this->assertSame(['findings' => 1, 'reports' => 1, 'vessels' => ['BBB' => 1]], $summary['by_code']['speed_nol_berjarak']);
        $this->assertSame(['reports' => 3, 'flagged' => 3, 'codes' => ['dugaan_kumulatif' => 3]], $summary['by_vessel']['AAA']);
        $this->assertSame(['reports' => 2, 'flagged' => 1, 'codes' => ['speed_nol_berjarak' => 1]], $summary['by_vessel']['BBB']);
    }

    public function test_every_rule_explains_itself_in_plain_words(): void
    {
        $rules = $this->assess([])['rules'];

        $this->assertSame(['steam_time', 'dugaan_kumulatif', 'speed_nol_berjarak', 'kecepatan_tidak_konsisten', 'durasi_pendek',
            'jeda_laporan', 'laporan_telat', 'rute_berubah_sementara', 'nama_rute_berubah', 'sisa_jarak_naik', 'laporan_tersalin', 'nama_pelabuhan_tidak_wajar', 'rute_tiba_berbeda', 'bbm_satuan', 'bbm_me_nol_berlayar',
            'bbm_me_tidak_biasa', 'bbm_me_sangat_rendah', 'hsd_tidak_biasa', 'hsd_ae_kecil', 'reefer_tidak_biasa', 'kecepatan_di_luar_rentang', 'data_tidak_lengkap', 'nilai_negatif'], array_keys($rules));
        foreach ($rules as $code => $rule) {
            foreach (['label', 'short', 'meaning', 'treatment', 'effect'] as $key) {
                $this->assertNotSame('', trim((string) ($rule[$key] ?? '')), $code.'.'.$key);
            }
            $this->assertContains($rule['group'] ?? null, ['dibetulkan', 'tidak_dipakai', 'speed', 'catatan'], $code);
        }
        // Yang dibetulkan otomatis hanya yang angkanya bisa dibaca ulang dengan pasti.
        $this->assertSame(['dugaan_kumulatif', 'laporan_telat', 'bbm_satuan'], array_keys(array_filter($rules, fn ($rule) => $rule['group'] === 'dibetulkan')));
    }

    private function assess(array $rows, array $events = [], string $start = '2026-06-01', string $end = '2026-06-30'): array
    {
        return (new AtSeaAssessment)->assess($rows, $events, Carbon::parse($start), Carbon::parse($end));
    }

    /** Satu versi laporan mentah dari API (isian berupa teks), seperti di raw_payload._source_reports. */
    private function version(array $changes): array
    {
        return array_replace(['id' => 'v', 'tanggal' => '2026-06-17T11:00:00Z', 'vesselid' => 'FIX', 'departure' => 'makassar', 'destination' => 'timika',
            'steam_time' => '24', 'steam_dist' => '240', 'ship_speed' => '10', 'distance_to_go' => '500', 'me_mfo' => '8000', 'me_hsd' => '0'], $changes);
    }

    public function test_auxiliary_engine_hsd_far_below_its_usual_rate_leaves_out_only_its_hsd(): void
    {
        $rows = [];
        foreach (range(1, 12) as $day) {
            // Hari berlayar 24 jam: HSD A/E 2.400 L = 100 L per jam.
            $rows[] = $this->row($day, sprintf('2026-06-%02d', $day), ['me_mfo' => 4800, 'ae_hsd' => 2400, 'distance_to_go' => 6000 - 240 * $day]);
        }
        // Pola HSJ 11 Jan 2026: HSD A/E 2,24 L dalam 17 jam tanpa MFO A/E (kemungkinan 2,24 m³ = 2.240 L).
        $rows[] = $this->row(13, '2026-06-13', ['me_mfo' => 3400, 'ae_hsd' => 2.24, 'steam_time' => 17, 'steam_dist' => 170, 'distance_to_go' => 2950]);
        // A/E pindah ke MFO: HSD A/E 1 L wajar (pola SLA). HSD A/E 0 juga tidak ditandai: A/E bisa mati dan genset yang jalan.
        $rows[] = $this->row(14, '2026-06-14', ['me_mfo' => 4800, 'ae_hsd' => 1, 'ae_mfo' => 1200, 'distance_to_go' => 2710]);
        $rows[] = $this->row(15, '2026-06-15', ['me_mfo' => 4800, 'ae_hsd' => 0, 'genset_consum_hsd' => 900, 'distance_to_go' => 2470]);
        // Kapal dengan kurang dari 10 laporan berlayar 20–25 jam tidak punya patokan.
        foreach (range(1, 4) as $day) {
            $rows[] = $this->row(30 + $day, sprintf('2026-06-%02d', $day), ['vessel_id' => 'FEW', 'me_mfo' => 4800, 'ae_hsd' => $day === 4 ? 2 : 2400,
                'distance_to_go' => 5000 - 240 * $day]);
        }
        $result = $this->assess($rows);

        $low = array_values(array_filter($result['findings'], fn ($finding) => $finding['code'] === 'hsd_ae_kecil'));
        $this->assertSame([[13]], array_column($low, 'related_row_ids'));
        $this->assertSame([2.24, 17.0, 100.0, 12], [$low[0]['evidence']['ae_hsd'], $low[0]['evidence']['hours'], $low[0]['evidence']['usual_per_hour'], $low[0]['evidence']['sample']]);
        $this->assertSame([true, false], [$result['rows_by_id'][13]['fuel_ok'], $result['rows_by_id'][13]['hsd_ok']]);
        $this->assertSame('Tidak dipakai: HSD.', $result['rows_by_id'][13]['usage']);
        $this->assertSame([true, true, true], [$result['rows_by_id'][14]['hsd_ok'], $result['rows_by_id'][15]['hsd_ok'], $result['rows_by_id'][34]['hsd_ok']]);
    }

    public function test_propeller_slip_is_extracted_from_payload_and_ignores_non_numeric_placeholders(): void
    {
        $basePayload = ['steam_time' => '24', 'steam_dist' => '240', 'ship_speed' => '10', 'me_mfo' => '500', 'me_hsd' => '0'];
        $result = $this->assess([
            // Payload penuh dengan angka valid (termasuk negatif dan 0.00 asli).
            $this->row(1, '2026-06-01', ['prop_slip' => 12.34, 'raw_payload' => $basePayload + ['prop_slip' => '12.34', 'propeller_slip' => '12.34']]),
            $this->row(2, '2026-06-02', ['prop_slip' => -5.23, 'raw_payload' => $basePayload + ['prop_slip' => '-5.23', 'propeller_slip' => '-5.23']]),
            $this->row(3, '2026-06-03', ['prop_slip' => 0, 'raw_payload' => $basePayload + ['prop_slip' => '0', 'propeller_slip' => '0.00']]),
            // Pola gagal hitung API: propeller_slip "-¿" atau "NaN" sementara prop_slip tertulis "0" -> harus null.
            $this->row(4, '2026-06-04', ['prop_slip' => 0, 'raw_payload' => $basePayload + ['prop_slip' => '0', 'propeller_slip' => '-¿']]),
            $this->row(5, '2026-06-05', ['prop_slip' => 0, 'raw_payload' => $basePayload + ['prop_slip' => '0', 'propeller_slip' => 'NaN']]),
            // Payload kosong '{}': dibaca dari kolom DB prop_slip.
            $this->row(6, '2026-06-06', ['prop_slip' => 8.75, 'raw_payload' => '{}']),
            $this->row(7, '2026-06-07', ['prop_slip' => null, 'raw_payload' => '{}']),
        ]);

        $rows = $result['rows_by_id'];
        $this->assertSame([12.34, -5.23, 0.0, null, null, 8.75, null], [
            $rows[1]['prop_slip'], $rows[2]['prop_slip'], $rows[3]['prop_slip'],
            $rows[4]['prop_slip'], $rows[5]['prop_slip'], $rows[6]['prop_slip'], $rows[7]['prop_slip'],
        ]);
    }

    public function test_engine_telemetry_and_exhaust_min_max_are_extracted_from_payload_and_columns(): void
    {
        $basePayload = ['steam_time' => '24', 'steam_dist' => '240', 'ship_speed' => '10', 'me_mfo' => '500', 'me_hsd' => '0'];
        $result = $this->assess([
            // Dari payload Ramiris lengkap (format real ASN).
            $this->row(1, '2026-06-01', ['raw_payload' => $basePayload + [
                'exh_me_temp_unit_min_max' => '390/420',
                'load_me_ind' => '77',
                'me_tc_rpm' => '11600',
                'me_tc_no2_rpm' => '11800',
                'scav_air_press' => '0.5',
                'scav_air_temp' => '40',
                'sea_state' => 'Slight',
                'wind_direction' => 'NW',
                'force_wind_direction' => '17',
            ]]),
            // Urutan terbalik & pemisah tanda hubung dari kolom DB (payload tidak memuat key telemetri).
            $this->row(2, '2026-06-02', [
                'exh_me_temp_unit_min_max' => '415 - 385',
                'load_me_ind' => 72.5,
                'me_tc_rpm' => 11200,
                'me_tc_no2_rpm' => null,
                'scav_air_press' => 0.48,
                'raw_payload' => $basePayload,
            ]),
            // Nilai tunggal & tidak valid.
            $this->row(3, '2026-06-03', ['exh_me_temp_unit_min_max' => '400', 'raw_payload' => '{}']),
            $this->row(4, '2026-06-04', ['exh_me_temp_unit_min_max' => '0/0', 'raw_payload' => '{}']),
            $this->row(5, '2026-06-05', ['exh_me_temp_unit_min_max' => 'NaN', 'raw_payload' => '{}']),
        ]);

        $rows = $result['rows_by_id'];
        $this->assertSame(77.0, $rows[1]['load_me_ind']);
        $this->assertSame(11600.0, $rows[1]['me_tc_rpm']);
        $this->assertSame(11800.0, $rows[1]['me_tc_no2_rpm']);
        $this->assertSame(0.5, $rows[1]['scav_air_press']);
        $this->assertSame(40.0, $rows[1]['scav_air_temp']);
        $this->assertSame('390/420', $rows[1]['exh_me_temp_raw']);
        $this->assertSame(390.0, $rows[1]['exh_me_temp_min']);
        $this->assertSame(420.0, $rows[1]['exh_me_temp_max']);
        $this->assertSame('Slight', $rows[1]['sea_state']);
        $this->assertSame('NW', $rows[1]['wind_direction']);
        $this->assertSame('17', $rows[1]['force_wind_direction']);

        $this->assertSame(385.0, $rows[2]['exh_me_temp_min']);
        $this->assertSame(415.0, $rows[2]['exh_me_temp_max']);
        $this->assertSame(72.5, $rows[2]['load_me_ind']);
        $this->assertSame(11200.0, $rows[2]['me_tc_rpm']);
        $this->assertNull($rows[2]['me_tc_no2_rpm']);

        $this->assertSame([400.0, 400.0], [$rows[3]['exh_me_temp_min'], $rows[3]['exh_me_temp_max']]);
        $this->assertSame([null, null], [$rows[4]['exh_me_temp_min'], $rows[4]['exh_me_temp_max']]);
        $this->assertSame([null, null], [$rows[5]['exh_me_temp_min'], $rows[5]['exh_me_temp_max']]);
    }

    private function row(int $id, string $date, array $changes = []): array
    {
        return array_replace(['id' => $id, 'vessel_id' => 'FIX', 'report_date' => $date,
            'departure' => 'JAKARTA', 'destination' => 'SURABAYA', 'steam_time' => 24,
            'steam_dist' => 240, 'ship_speed' => 10, 'distance_to_go' => 500,
            'fuel' => 650, 'raw_payload' => '{}'], $changes);
    }
}
