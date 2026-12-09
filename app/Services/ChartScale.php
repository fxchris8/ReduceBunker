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

    /**
     * Jumlah desimal minimum agar seluruh tick tampil akurat dan tidak bertabrakan (mendukung rasio sangat kecil seperti 0,000043).
     *
     * @param  list<float>  $ticks
     */
    public static function decimalsForTicks(array $ticks, int $maxDecimals = 7): int
    {
        $count = count($ticks);
        if ($count === 0) {
            return 0;
        }
        $minStep = INF;
        for ($i = 1; $i < $count; $i++) {
            $diff = abs($ticks[$i] - $ticks[$i - 1]);
            if ($diff > 1e-12 && $diff < $minStep) {
                $minStep = $diff;
            }
        }
        $tolerance = is_finite($minStep) ? max(1e-10, $minStep * 1e-4) : 1e-9;
        for ($decimals = 0; $decimals <= $maxDecimals; $decimals++) {
            $exact = true;
            $labels = [];
            foreach ($ticks as $tick) {
                if (abs($tick - round($tick, $decimals)) > $tolerance) {
                    $exact = false;

                    break;
                }
                $labels[] = number_format($tick, $decimals, '.', '');
            }
            if ($exact && count(array_unique($labels)) === $count) {
                return $decimals;
            }
        }

        return $maxDecimals;
    }

    /**
     * Path SVG tertutup untuk pita area antara garis atas dan garis bawah pada viewBox 0 0 1000 1000; titik null memutus segmen.
     *
     * @param  list<?array{0: float, 1: float}>  $upperPoints  [kiri %, atas %]
     * @param  list<?array{0: float, 1: float}>  $lowerPoints  [kiri %, atas %]
     */
    public static function areaPath(array $upperPoints, array $lowerPoints): string
    {
        $count = min(count($upperPoints), count($lowerPoints));
        $segments = [];
        $runUpper = [];
        $runLower = [];
        $flush = static function () use (&$segments, &$runUpper, &$runLower): void {
            if (count($runUpper) >= 2) {
                $parts = [];
                foreach ($runUpper as $idx => $pt) {
                    $parts[] = ($idx === 0 ? 'M' : 'L').sprintf('%.1F %.1F', $pt[0] * 10, $pt[1] * 10);
                }
                for ($j = count($runLower) - 1; $j >= 0; $j--) {
                    $pt = $runLower[$j];
                    $parts[] = 'L'.sprintf('%.1F %.1F', $pt[0] * 10, $pt[1] * 10);
                }
                $parts[] = 'Z';
                $segments[] = implode(' ', $parts);
            }
            $runUpper = [];
            $runLower = [];
        };

        for ($i = 0; $i < $count; $i++) {
            if ($upperPoints[$i] === null || $lowerPoints[$i] === null) {
                $flush();

                continue;
            }
            $runUpper[] = $upperPoints[$i];
            $runLower[] = $lowerPoints[$i];
        }
        $flush();

        return implode(' ', $segments);
    }

    /**
     * Indeks label tanggal yang dipilih merata pada sumbu X harian agar tidak saling menumpuk.
     *
     * @param  list<string>  $dates
     * @return list<int>
     */
    public static function dateTicks(array $dates, int $maxTicks = 8): array
    {
        $count = count($dates);
        if ($count === 0) {
            return [];
        }
        if ($maxTicks < 2) {
            return [0];
        }
        if ($count <= $maxTicks) {
            return range(0, $count - 1);
        }
        $indices = [];
        $step = ($count - 1) / ($maxTicks - 1);
        for ($k = 0; $k < $maxTicks; $k++) {
            $indices[] = (int) round($k * $step);
        }

        return array_values(array_unique($indices));
    }
}
