<?php

namespace Tests\Unit;

use App\Services\CrewNumbers;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class CrewNumbersTest extends TestCase
{
    public function test_majority_is_the_latest_run_of_months_with_half_the_reports_matching(): void
    {
        // Agustus tanpa laporan yang dicek tidak memutus deret Juli–September.
        $months = ['2026-05' => [5, 8], '2026-06' => [2, 9], '2026-07' => [8, 10], '2026-09' => [9, 10]];

        $this->assertSame(['from' => '2026-07', 'to' => '2026-09', 'to_end' => true], CrewNumbers::majority($months));
        $this->assertSame(['from' => '2026-07', 'to' => '2026-09', 'to_end' => false], CrewNumbers::majority($months + ['2026-10' => [1, 8]]));
        $this->assertSame(['from' => '2026-05', 'to' => '2026-05', 'to_end' => true], CrewNumbers::majority(['2026-05' => [4, 8]]));
        $this->assertNull(CrewNumbers::majority(['2026-05' => [1, 8]]));
    }

    public function test_age_handles_missing_future_and_valid_times(): void
    {
        $now = Carbon::parse('2026-11-01 15:50:00', 'Asia/Jakarta');

        $this->assertNull(CrewNumbers::age(null, $now));
        $this->assertNull(CrewNumbers::age('bukan tanggal', $now));
        $this->assertNull(CrewNumbers::age('0000-00-00 00:00:00', $now));
        $valid = CrewNumbers::age('2026-10-31 11:28:18', $now);
        $this->assertSame(['2026-10-31 11:28', 'Asia/Jakarta', '1 hari 4 jam yang lalu'],
            [$valid['at']->format('Y-m-d H:i'), $valid['at']->getTimezone()->getName(), $valid['ago']]);
        $this->assertSame('baru saja', CrewNumbers::age('2026-11-01 15:49:30', $now)['ago']);
        // Jam pengambilan di masa depan (jam server berbeda): jamnya tetap ditulis, tanpa "yang lalu".
        $this->assertNull(CrewNumbers::age('2026-11-02 08:00:00', $now)['ago']);
    }
}
