<?php

namespace Tests\Unit;

use App\Services\IntervalVoyageMatcher;
use Carbon\Carbon;
use Tests\TestCase;

class IntervalVoyageMatcherTest extends TestCase
{
    private function departure(string $vessel, string $at, string $id, string $destination = 'SURABAYA'): object
    {
        return (object) [
            'id' => $id, 'vessel_id' => $vessel, 'destination' => $destination,
            'departed_at' => Carbon::parse($at, 'Asia/Jakarta')->toDateTimeString(),
        ];
    }

    private function arrival(string $vessel, string $at, ?float $atSea = null, string $id = 'a'): object
    {
        return (object) [
            'id' => $id, 'vessel_id' => $vessel,
            'arrival_at' => Carbon::parse($at, 'Asia/Jakarta')->toDateTimeString(),
            'at_sea_hours' => $atSea,
        ];
    }

    public function test_arrival_is_matched_to_the_last_departure_before_it(): void
    {
        $matcher = app(IntervalVoyageMatcher::class);
        $result = $matcher->match(
            [$this->departure('AAA', '2026-09-01 08:00', 'd1')],
            [$this->arrival('AAA', '2026-09-02 12:00', 28)]
        );

        $this->assertSame('d1', $result['a']['departure']->id);
        $this->assertSame(IntervalVoyageMatcher::PAIRED, $result['a']['status']);
        $this->assertEqualsWithDelta(28, $result['a']['hours'], 0.01);
    }

    public function test_next_departure_bounds_the_interval(): void
    {
        // Datang 20 Sep berada di antara berangkat 17 Sep dan berangkat 22 Sep,
        // sehingga pasti milik keberangkatan pertama — bukan yang kedua.
        $matcher = app(IntervalVoyageMatcher::class);
        $result = $matcher->match(
            [
                $this->departure('AAA', '2026-09-17 19:00', 'd1'),
                $this->departure('AAA', '2026-09-22 08:00', 'd2'),
            ],
            [$this->arrival('AAA', '2026-09-20 00:36', 30)]
        );

        $this->assertSame('d1', $result['a']['departure']->id);
        $this->assertSame(IntervalVoyageMatcher::PAIRED, $result['a']['status']);
    }

    public function test_two_arrivals_in_one_interval_never_share_a_departure(): void
    {
        $matcher = app(IntervalVoyageMatcher::class);
        $result = $matcher->match(
            [$this->departure('AAA', '2026-09-01 08:00', 'd1')],
            [
                $this->arrival('AAA', '2026-09-02 12:00', 20, 'a1'),
                $this->arrival('AAA', '2026-09-02 18:00', 20, 'a2'),
            ]
        );

        $this->assertSame('d1', $result['a1']['departure']->id);
        $this->assertNull($result['a2']['departure']);
        $this->assertSame(IntervalVoyageMatcher::DUPLICATE_ARRIVAL, $result['a2']['status']);
    }

    public function test_overlapping_voyages_are_impossible(): void
    {
        // Dulu matcher lama menghasilkan voyage yang saling tumpang tindih.
        // Dengan pembagian interval, tiap keberangkatan hanya bisa dipakai satu
        // kedatangan, jadi tumpang tindih tidak mungkin terbentuk.
        $matcher = app(IntervalVoyageMatcher::class);
        $departures = [
            $this->departure('AAA', '2026-09-01 08:00', 'd1'),
            $this->departure('AAA', '2026-09-05 08:00', 'd2'),
            $this->departure('AAA', '2026-09-09 08:00', 'd3'),
        ];
        $arrivals = [
            $this->arrival('AAA', '2026-09-03 12:00', 20, 'a1'),
            $this->arrival('AAA', '2026-09-07 12:00', 20, 'a2'),
            $this->arrival('AAA', '2026-09-11 12:00', 20, 'a3'),
        ];

        $result = $matcher->match($departures, $arrivals);
        $used = array_values(array_map(fn ($r) => $r['departure']->id, $result));

        $this->assertSame(['d1', 'd2', 'd3'], $used);
        $this->assertCount(3, array_unique($used), 'Tidak boleh ada keberangkatan yang dipakai dua kali');
    }

    public function test_arrival_before_first_departure_is_flagged_not_guessed(): void
    {
        $matcher = app(IntervalVoyageMatcher::class);
        $result = $matcher->match(
            [$this->departure('AAA', '2026-09-10 08:00', 'd1')],
            [$this->arrival('AAA', '2026-09-01 12:00', 20)]
        );

        $this->assertNull($result['a']['departure']);
        $this->assertSame(IntervalVoyageMatcher::ARRIVAL_BEFORE_DEPARTURE, $result['a']['status']);
    }

    public function test_stale_departure_is_flagged_when_sailing_time_exceeds_calendar(): void
    {
        // Berangkat 25 Okt, datang 22 Sep, tapi kapal melaporkan 20 jam berlayar.
        // Selang waktu tetap menunjuk keberangkatan ini, tetapi hasilnya dicurigai.
        $matcher = app(IntervalVoyageMatcher::class);
        $result = $matcher->match(
            [$this->departure('AAA', '2026-08-20 08:00', 'd1')],
            [$this->arrival('AAA', '2026-09-22 12:00', 20)]
        );

        $this->assertSame('d1', $result['a']['departure']->id);
        $this->assertSame(IntervalVoyageMatcher::PAIRED_SUSPICIOUS, $result['a']['status']);
        $this->assertStringContainsString('belum terekam', $result['a']['note']);
    }

    public function test_excessive_port_wait_without_sailing_time_is_flagged(): void
    {
        $matcher = app(IntervalVoyageMatcher::class);
        $result = $matcher->match(
            [$this->departure('AAA', '2026-01-01 08:00', 'd1')],
            [$this->arrival('AAA', '2026-09-22 12:00', null)]
        );

        $this->assertSame(IntervalVoyageMatcher::PAIRED_SUSPICIOUS, $result['a']['status']);
    }

    public function test_vessels_do_not_interfere_with_each_other(): void
    {
        $matcher = app(IntervalVoyageMatcher::class);
        $result = $matcher->match(
            [
                $this->departure('AAA', '2026-09-01 08:00', 'dA'),
                $this->departure('BBB', '2026-09-20 08:00', 'dB'),
            ],
            [
                $this->arrival('AAA', '2026-09-02 12:00', 20, 'aA'),
                $this->arrival('BBB', '2026-09-21 12:00', 20, 'aB'),
            ]
        );

        $this->assertSame('dA', $result['aA']['departure']->id);
        $this->assertSame('dB', $result['aB']['departure']->id);
    }

    public function test_input_order_does_not_change_the_chronological_assignment(): void
    {
        $matcher = app(IntervalVoyageMatcher::class);
        $departures = [
            $this->departure('AAA', '2026-09-01 08:00', 'd1'),
            $this->departure('AAA', '2026-09-05 08:00', 'd2'),
        ];
        $arrivals = [
            $this->arrival('AAA', '2026-09-03 12:00', 20, 'a1'),
            $this->arrival('AAA', '2026-09-03 18:00', 20, 'a2'),
            $this->arrival('AAA', '2026-09-07 12:00', 20, 'a3'),
        ];
        $expected = $matcher->match($departures, $arrivals);
        $actual = $matcher->match(array_reverse($departures), array_reverse($arrivals));

        foreach ($expected as $id => $assignment) {
            $this->assertSame($assignment['departure']?->id, $actual[$id]['departure']?->id);
            $this->assertSame($assignment['status'], $actual[$id]['status']);
        }
    }
}
