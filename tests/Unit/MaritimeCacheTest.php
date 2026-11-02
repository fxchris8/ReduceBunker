<?php

namespace Tests\Unit;

use App\Services\MaritimeCache;
use Carbon\Carbon;
use Tests\TestCase;

class MaritimeCacheTest extends TestCase
{
    public function test_prune_removes_only_maritime_cache_files_older_than_a_day(): void
    {
        $dir = sys_get_temp_dir().'/maritime-cache-'.bin2hex(random_bytes(4));
        mkdir($dir.'/ab/cd', 0777, true);
        config(['cache.stores.maritime' => ['driver' => 'file', 'path' => $dir]]);
        $now = Carbon::parse('2026-11-01 12:00:00');
        file_put_contents($old = $dir.'/ab/cd/old', 'x');
        file_put_contents($fresh = $dir.'/ab/cd/fresh', 'x');
        touch($old, $now->copy()->subHours(30)->getTimestamp());
        touch($fresh, $now->copy()->subHours(3)->getTimestamp());

        $this->assertSame(1, MaritimeCache::prune($now));
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($fresh);

        unlink($fresh);
        rmdir($dir.'/ab/cd');
        rmdir($dir.'/ab');
        rmdir($dir);
    }
}
