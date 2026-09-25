<?php

namespace App\Services;

class VoyageMatcher
{
    /**
     * Pasangkan departures ke arrivals secara kronologis dan eksklusif:
     * satu departure hanya dipakai satu arrival, dan tiap arrival memakai
     * departure terbaru yang masih masuk akal.
     *
     * Batas kelayakan memakai DURATION AT SEA (HOURS) dari laporan_arrival,
     * bukan tebakan jendela. Durasi kalender (berangkat→tiba) tidak mungkin
     * lebih pendek dari waktu berlayar, dan selisihnya hanya boleh berupa
     * waktu tunggu di pelabuhan. Tanpa ini, jendela lebar membuat kapal
     * berlayar 2 jam/km berpasangan dengan keberangkatan 25 hari lalu, dan
     * kecepatan turunannya meledak jadi 200 knot atau 0,3 knot.
     *
     * @param  array<int, array{key: string, at: \Carbon\Carbon, atSeaHours?: float|null}>  $departures
     * @param  array<int, array{key: string, at: \Carbon\Carbon, atSeaHours?: float|null}>  $arrivals
     * @param  int  $maxPortWaitHours  toleransi selisih kalender vs jam berlayar
     * @param  int  $maxWindowHours  plafon keras; dipakai saat arrival tidak melaporkan jam berlayar
     * @return array<string, ?string> arrivalKey => departureKey|null
     */
    public static function matchExclusive(
        array $departures,
        array $arrivals,
        int $maxPortWaitHours = 240,
        float $seaTimeTolerance = 0.9,
        int $maxWindowHours = 1080
    ): array {
        usort($departures, fn ($a, $b) => $a['at'] <=> $b['at']);
        usort($arrivals, fn ($a, $b) => $a['at'] <=> $b['at']);
        $used = [];
        $result = [];

        foreach ($arrivals as $arrival) {
            $best = null;
            foreach (array_reverse($departures) as $dep) {
                if (isset($used[$dep['key']])) {
                    continue;
                }
                $hours = $dep['at']->diffInMinutes($arrival['at'], false) / 60;
                if ($hours < 0 || $hours > $maxWindowHours) {
                    continue;
                }
                if (! self::plausible($hours, $arrival['atSeaHours'] ?? null, $maxPortWaitHours, $seaTimeTolerance)) {
                    continue;
                }
                $best = $dep;
                break;
            }
            $result[$arrival['key']] = $best['key'] ?? null;
            if ($best !== null) {
                $used[$best['key']] = true;
            }
        }

        return $result;
    }

    private static function plausible(float $calendarHours, ?float $atSeaHours, int $maxPortWaitHours, float $tolerance): bool
    {
        if ($atSeaHours === null || $atSeaHours <= 0) {
            return true;
        }

        return $calendarHours + 0.5 >= $atSeaHours * $tolerance
            && $calendarHours <= $atSeaHours + $maxPortWaitHours;
    }
}
