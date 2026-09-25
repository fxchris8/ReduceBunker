<?php

namespace Tests\Unit;

use App\Services\VoyageMatcher;
use Carbon\Carbon;
use Tests\TestCase;

class VoyageMatcherTest extends TestCase
{
    public function test_matching_is_exclusive_and_chronological(): void
    {
        $d = fn ($k, $t) => ['key' => $k, 'at' => Carbon::parse($t, 'Asia/Jakarta')];
        $a = fn ($k, $t) => ['key' => $k, 'at' => Carbon::parse($t, 'Asia/Jakarta')];
        $result = VoyageMatcher::matchExclusive(
            [$d('dep1', '2025-09-19 16:48'), $d('dep2', '2025-10-17 17:54')],
            [$a('arr1', '2025-09-20 06:58'), $a('arr2', '2025-09-27 08:54'), $a('arr3', '2025-10-18 08:00')]
        );
        $this->assertSame('dep1', $result['arr1']);
        $this->assertNull($result['arr2']);
        $this->assertSame('dep2', $result['arr3']);
    }

    public function test_departure_after_arrival_or_outside_window_is_ignored(): void
    {
        $d = fn ($k, $t) => ['key' => $k, 'at' => Carbon::parse($t, 'Asia/Jakarta')];
        $a = fn ($k, $t) => ['key' => $k, 'at' => Carbon::parse($t, 'Asia/Jakarta')];
        $result = VoyageMatcher::matchExclusive(
            [$d('late', '2025-09-21 00:00'), $d('old', '2025-01-01 00:00')],
            [$a('arr', '2025-09-20 06:58')]
        );
        $this->assertNull($result['arr']);
    }

    public function test_stale_departure_is_rejected_when_arrival_reports_sailing_hours(): void
    {
        // Tiba 22 Sep, laporan arrival menyatakan 20 jam berlayar. Hanya
        // keberangkatan 21 Sep yang masuk akal; keberangkatan 25 Okt (25 hari
        // lalu) dulu terpasang dan menghasilkan kecepatan 0,3 knot.
        $result = VoyageMatcher::matchExclusive(
            [
                ['key' => 'stale', 'at' => Carbon::parse('2025-10-25 00:00', 'Asia/Jakarta')],
                ['key' => 'fresh', 'at' => Carbon::parse('2025-09-21 00:00', 'Asia/Jakarta')],
            ],
            [['key' => 'arr', 'at' => Carbon::parse('2025-09-22 12:00', 'Asia/Jakarta'), 'atSeaHours' => 20.0]]
        );

        $this->assertSame('fresh', $result['arr']);
    }

    public function test_arrival_without_any_plausible_departure_stays_unpaired(): void
    {
        $result = VoyageMatcher::matchExclusive(
            [['key' => 'stale', 'at' => Carbon::parse('2025-08-01 00:00', 'Asia/Jakarta')]],
            [['key' => 'arr', 'at' => Carbon::parse('2025-09-22 12:00', 'Asia/Jakarta'), 'atSeaHours' => 20.0]]
        );

        $this->assertNull($result['arr'], 'Lebih baik null daripada pasangan yang pasti salah');
    }

    public function test_departure_inside_sailing_window_is_accepted(): void
    {
        $result = VoyageMatcher::matchExclusive(
            [['key' => 'ok', 'at' => Carbon::parse('2025-09-21 14:00', 'Asia/Jakarta')]],
            [['key' => 'arr', 'at' => Carbon::parse('2025-09-22 12:00', 'Asia/Jakarta'), 'atSeaHours' => 20.0]]
        );

        $this->assertSame('ok', $result['arr']);
    }
}
