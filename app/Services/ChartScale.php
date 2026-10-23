<?php

namespace App\Services;

/**
 * Hitungan posisi grafik halaman analisis maritim, yang digambar dengan HTML dan SVG tanpa pustaka grafik:
 * garis bantu berangka bulat, posisi dalam persen, dan garis SVG di kotak 1000 × 1000.
 */
final class ChartScale
{
    /**
     * Garis bantu kelipatan 1, 2, 2,5, atau 5 × 10ⁿ yang menutup min..max dengan sekitar $count selang.
     *
     * @return array{lo: float, hi: float, ticks: list<float>}
     */
    public static function ticks(float $min, float $max, int $count = 4): array
    {
        if ($max - $min < 1e-9) {
            $pad = max(abs($max) * 0.1, 1.0) / 2;
            [$min, $max] = [$min - $pad, $max + $pad];
        }
        $raw = ($max - $min) / $count;
        $power = 10 ** floor(log10($raw));
        $step = $power * match (true) {
            $raw / $power <= 1 => 1,
            $raw / $power <= 2 => 2,
            $raw / $power <= 2.5 => 2.5,
            $raw / $power <= 5 => 5,
            default => 10,
        };
        $lo = floor($min / $step + 1e-9) * $step;
        $hi = ceil($max / $step - 1e-9) * $step;
        $ticks = [];
        for ($i = 0; $lo + $i * $step <= $hi + $step / 2; $i++) {
            $ticks[] = round($lo + $i * $step, 10);
        }

        return ['lo' => round($lo, 10), 'hi' => round($hi, 10), 'ticks' => $ticks];
    }

    /** Posisi nilai di antara lo dan hi, dalam persen (0 = lo, 100 = hi). */
    public static function share(float $value, float $lo, float $hi): float
    {
        return ($value - $lo) / ($hi - $lo) * 100;
    }

    /**
     * Garis SVG untuk kotak viewBox 0 0 1000 1000 (preserveAspectRatio none); titik null memutus garis.
     *
     * @param  list<?array{0: float, 1: float}>  $points  [kiri %, atas %]
     */
    public static function path(array $points): string
    {
        $parts = [];
        $pen = false;
        foreach ($points as $point) {
            if ($point === null) {
                $pen = false;

                continue;
            }
            $parts[] = ($pen ? 'L' : 'M').sprintf('%.1F %.1F', $point[0] * 10, $point[1] * 10);
            $pen = true;
        }

        return implode(' ', $parts);
    }
}
