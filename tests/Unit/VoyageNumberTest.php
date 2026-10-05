<?php

namespace Tests\Unit;

use App\Services\VoyageNumber;
use Carbon\Carbon;
use Tests\TestCase;

class VoyageNumberTest extends TestCase
{
    public function test_repeated_voyage_across_legs_is_not_proof_of_duplicate_departure(): void
    {
        $this->assertSame([], app(VoyageNumber::class)->auditSequence([
            ['departed_at' => '2026-09-01 08:00:00', 'seq' => 19, 'year' => 2026],
            ['departed_at' => '2026-09-10 08:00:00', 'seq' => 19, 'year' => 2026],
        ]));
    }

    public function test_unrecognised_number_formats_are_preserved_without_inventing_a_sequence(): void
    {
        foreach (['45992', 'kapal2 catatan 19', '2026', '0', '19/abc/9999'] as $raw) {
            $parsed = app(VoyageNumber::class)->parse($raw, Carbon::parse('2026-09-17'));
            $this->assertNull($parsed['seq'], $raw);
            $this->assertSame(strtoupper($raw), $parsed['raw']);
        }
    }

    public function test_it_normalises_the_formats_people_actually_type(): void
    {
        $parser = app(VoyageNumber::class);
        $date = Carbon::parse('2026-09-17', 'Asia/Jakarta');

        $this->assertSame([19, 2026], $this->pair($parser->parse('19/2026', $date)));
        $this->assertSame([19, 2026], $this->pair($parser->parse('19', $date)), 'Tahun diisi dari tanggal keberangkatan');
        $this->assertSame([40, 2026], $this->pair($parser->parse('040', $date)), 'Nol di depan bukan bagian dari nomor');
        $this->assertSame([30, 2026], $this->pair($parser->parse('30/RUM/2026', $date)), 'Kode kapal ikut tersalin');
        $this->assertSame([9, 2026], $this->pair($parser->parse('09/2026', $date)));
    }

    public function test_it_reports_empty_and_unrecognised_input(): void
    {
        $parser = app(VoyageNumber::class);

        $this->assertNull($parser->parse(null)['seq']);
        $this->assertNull($parser->parse('  ')['seq']);
        $this->assertSame('kosong', $parser->parse('')['format']);
    }

    public function test_it_flags_a_non_monotonic_sequence(): void
    {
        $parser = app(VoyageNumber::class);
        $findings = $parser->auditSequence([
            ['departed_at' => '2026-09-01 08:00:00', 'seq' => 19, 'year' => 2026],
            ['departed_at' => '2026-09-10 08:00:00', 'seq' => 17, 'year' => 2026],
        ]);

        $this->assertCount(1, $findings);
        $this->assertSame('voyage_mundur', $findings[0]['type']);
        $this->assertStringContainsString('turun', $findings[0]['message']);
    }

    public function test_number_gap_is_a_review_hint_not_a_confirmed_missing_departure(): void
    {
        $parser = app(VoyageNumber::class);
        $findings = $parser->auditSequence([
            ['departed_at' => '2026-09-01 08:00:00', 'seq' => 19, 'year' => 2026],
            ['departed_at' => '2026-09-10 08:00:00', 'seq' => 25, 'year' => 2026],
        ]);

        $this->assertCount(1, $findings);
        $this->assertSame('voyage_lompat', $findings[0]['type']);
        $this->assertStringContainsString('tidak membuktikan keberangkatan hilang', $findings[0]['message']);
        $this->assertStringNotContainsString('5 keberangkatan', $findings[0]['message']);
    }

    public function test_it_does_not_compare_across_years(): void
    {
        $parser = app(VoyageNumber::class);
        $findings = $parser->auditSequence([
            ['departed_at' => '2025-12-20 08:00:00', 'seq' => 28, 'year' => 2025],
            ['departed_at' => '2026-01-10 08:00:00', 'seq' => 2, 'year' => 2026],
        ]);

        $this->assertSame([], $findings, 'Nomor voyage berulang tiap tahun, jadi turun tahun tidak boleh dianggap keliru');
    }

    public function test_unknown_year_does_not_create_a_sequence_warning(): void
    {
        $parser = app(VoyageNumber::class);
        $findings = $parser->auditSequence([
            ['departed_at' => '2026-09-01 08:00:00', 'seq' => 19, 'year' => null],
            ['departed_at' => '2026-09-10 08:00:00', 'seq' => 17, 'year' => null],
        ]);

        $this->assertSame([], $findings);
    }

    /** @return array{0: int|null, 1: int|null} */
    private function pair(array $parsed): array
    {
        return [$parsed['seq'], $parsed['year']];
    }
}
