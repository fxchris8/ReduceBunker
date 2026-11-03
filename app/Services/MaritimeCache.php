<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Cache hitungan analisis maritim (store "maritime", folder sendiri). Kunci memuat VesselPassages::dataVersion(), jadi laporan baru
 * langsung memakai kunci baru. Driver file tidak menghapus file kedaluwarsa, maka file yang lebih tua dari sehari dibersihkan sesekali.
 */
final class MaritimeCache
{
    public const STORE = 'maritime';

    /** Satu dari sekian panggilan ikut membersihkan file lama. */
    private const PRUNE_CHANCE = 50;

    public static function remember(string $key, \Closure $callback): mixed
    {
        if (random_int(1, self::PRUNE_CHANCE) === 1) {
            self::prune();
        }

        return Cache::store(self::STORE)->remember($key, now()->addDay(), $callback);
    }

    /** Hapus file cache maritim yang lebih tua dari 26 jam. Hanya folder store ini, dan hanya bila drivernya file. */
    public static function prune(?Carbon $now = null): int
    {
        $config = config('cache.stores.'.self::STORE);
        if (($config['driver'] ?? null) !== 'file' || ! is_dir($config['path'])) {
            return 0;
        }
        $limit = ($now ?? Carbon::now())->copy()->subHours(26)->getTimestamp();
        $removed = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($config['path'], \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getMTime() < $limit && @unlink($file->getPathname())) {
                $removed++;
            }
        }

        return $removed;
    }
}
