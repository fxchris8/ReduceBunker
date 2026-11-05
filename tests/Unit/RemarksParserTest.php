<?php

namespace Tests\Unit;

use App\Services\RemarksParser;
use Carbon\Carbon;
use Tests\TestCase;

class RemarksParserTest extends TestCase
{
    public function test_decimal_measurements_in_crew_notes_are_not_event_times(): void
    {
        foreach (['Tambah LO ME : 15.5 liter', 'Main Bearing Temperature: No.1 72.50 C', 'Konsumsi oli 15.50 liter'] as $note) {
            $parsed = $this->parser()->parse($note, null, Carbon::parse('2026-09-17'));
            $this->assertSame([], $parsed['events'], $note);
            $this->assertSame([], $parsed['unknown_codes'], $note);
        }
    }

    public function test_free_text_after_a_clock_time_is_not_an_unknown_event_code(): void
    {
        $parsed = $this->parser()->parse('12.00 LT: kapal menunggu jadwal sandar');

        $this->assertSame([], $parsed['unknown_codes']);
    }

    private function parser(): RemarksParser
    {
        return app(RemarksParser::class);
    }

    public function test_it_reads_the_day_and_time_format_people_actually_type(): void
    {
        // Contoh nyata dari laporan PNN, tanpa spasi setelah titik dua.
        $result = $this->parser()->parse(
            '17/22.54Lt : Ohn17/23.48Lt : SBE18/00.05Lt : Ob. Tg. Priok18/00.22Lt : Stby Jangkar18/00.40Lt : Tug On18/01.06Lt : First Line18/01.13Lt : Tug Off18/01.10Lt : Inposs18/01.15Lt : P. Off18/01.12Lt : FWE',
            null,
            Carbon::parse('2026-09-17', 'Asia/Jakarta')
        );

        $codes = array_column($result['events'], 'code');
        $this->assertContains('Stby Jangkar', $codes);
        $this->assertContains('First Line', $codes);
        $this->assertContains('Tug On', $codes);

        $byCode = [];
        foreach ($result['events'] as $event) {
            $byCode[$event['code']] = $event['time'];
        }
        // Jam yang tertulis mendahului kode event: 18/00.22 berarti "Stby
        // Jangkar terjadi pukul 00.22", bukan pada jam berikutnya.
        $this->assertSame('2026-09-18 00:22', $byCode['Stby Jangkar']);
        $this->assertSame('2026-09-18 00:40', $byCode['Tug On']);
        $this->assertSame('2026-09-18 01:06', $byCode['First Line']);
        $waiting = array_values(array_filter($result['events'], fn ($e) => $e['phase'] === 'menunggu_jangkar'));
        $this->assertCount(1, $waiting);
    }

    public function test_it_reads_the_time_only_format(): void
    {
        // "ARRIVAL ANCHORAGE AT SAMARINDA02.12 OHN02.54 SBE03.48 FWE"
        $result = $this->parser()->parse(
            'ARRIVAL ANCHORAGE AT SAMARINDA02.12 OHN02.54 SBE03.48 FWE',
            null,
            Carbon::parse('2026-09-17', 'Asia/Jakarta')
        );

        $this->assertSame('2026-09-17 02:12', $result['events'][0]['time']);
        $this->assertSame('2026-09-17 03:48', $result['events'][2]['time']);
    }

    public function test_it_labels_known_events_and_flags_the_rest_as_unconfirmed(): void
    {
        $result = $this->parser()->parse('02.12 OHN02.54 SBE03.48 FWE', null, Carbon::parse('2026-09-17'));

        $unknown = array_column($result['unknown_codes'], 'code');
        $this->assertContains('OHN', $unknown, 'Arti OHN belum pasti, jadi tidak boleh diklasifikasikan');
        $this->assertContains('SBE', $unknown);

        $fwe = array_values(array_filter($result['events'], fn ($e) => $e['code'] === 'FWE'));
        $this->assertTrue($fwe[0]['known']);
        $this->assertSame('Selesai penggunaan mesin untuk manuver', $fwe[0]['label']);
    }

    public function test_it_summarises_port_phases(): void
    {
        $result = $this->parser()->parse(
            '18/00.22Lt : Stby Jangkar18/00.40Lt : POB18/01.06Lt : Tug On18/01.13Lt : First Line',
            null,
            Carbon::parse('2026-09-17')
        );

        $this->assertArrayHasKey('menunggu_jangkar', $result['phases']);
        $this->assertArrayHasKey('berlabuh', $result['phases']);
        $this->assertSame('Tali pertama ke daratan', $result['phases']['berlabuh']['label']);
    }

    public function test_it_reads_a_rob_revision(): void
    {
        $result = $this->parser()->parse('-REVISI ROB HSDTANGGAL 31 JULI 2026 = 27458-REVISI ROB MFO TANGGAL 31 JULI 2026= 55164');

        $this->assertCount(2, $result['rob_revisions']);
        $this->assertSame('HSD', $result['rob_revisions'][0]['fuel']);
        $this->assertSame('2026-07-31', $result['rob_revisions'][0]['date']);
        $this->assertSame(27458.0, $result['rob_revisions'][0]['value']);
        $this->assertSame('MFO', $result['rob_revisions'][1]['fuel']);
        $this->assertSame(55164.0, $result['rob_revisions'][1]['value']);
    }

    public function test_it_reads_main_bearing_temperatures(): void
    {
        $result = $this->parser()->parse('Main Bearing Temperature:No.1 72No.2 76No.3 77No.4 75No.5 81');

        $this->assertSame([72.0, 76.0, 77.0, 75.0, 81.0], $result['bearing_temperatures']);
    }

    public function test_it_ignores_temperatures_that_are_not_plausible(): void
    {
        $result = $this->parser()->parse('Main Bearing Temperature:No.1 7No.2 900');

        $this->assertSame([], $result['bearing_temperatures'], 'Nilai di luar 40–150 derajat bukan suhu bantalan');
    }

    public function test_it_totals_lube_oil_topups(): void
    {
        $result = $this->parser()->parse('* Tambah LO AE : 15 liter* Tambah LO ME : 90 liter* Tambah LO HYD : 20 liter');

        $this->assertSame(125.0, $result['oil_topups_l']);
    }

    public function test_empty_and_dash_input_is_handled(): void
    {
        foreach ([null, '', '-'] as $input) {
            $result = $this->parser()->parse($input);
            $this->assertSame([], $result['events']);
            $this->assertSame([], $result['rob_revisions']);
            $this->assertSame(0.0, $result['oil_topups_l']);
        }
    }

    public function test_it_combines_both_remark_fields(): void
    {
        $result = $this->parser()->parse('ETB 18/12.00 LT', '06.12LT:OHN06.25LT:SYCRONTIME AND TEST TELEGRAP07.12LT:EOSV/SBE08.34LT:LEGO JANGKAR08.42LT:FWE');

        $this->assertSame('keduanya', $result['source']);
        $codes = array_column($result['events'], 'code');
        $this->assertContains('LEGO JANGKAR', $codes, 'Log di remarks_duration harus ikut terbaca');
        $this->assertContains('FWE', $codes);
    }
}
