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
}
