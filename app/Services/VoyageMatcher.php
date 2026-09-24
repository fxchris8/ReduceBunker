<?php

namespace App\Services;

class VoyageMatcher
{
    /**
     * Pasangkan departures ke arrivals secara kronologis dan eksklusif:
     * satu departure hanya dipakai satu arrival. Tiap arrival memakai
     * departure terbaru dalam jendela (paling plausibel = pelayaran
     * terakhir sebelum tiba); arrival kemudian yang kehabisan pasangan
     * tetap null (jujur). Jendela 0–720 jam (30 hari) seperti aturan lama.
     * Keterbatasan: tanpa nomor voyage, kasus ambigu (satu departure jadi
     * satu-satunya opsi arrival kemudian) tak dapat diputuskan sempurna.
     *
     * @param  array<int, array{key: string, at: \Carbon\Carbon}>  $departures
     * @param  array<int, array{key: string, at: \Carbon\Carbon}>  $arrivals
     * @return array<string, ?string> arrivalKey => departureKey|null
     */
    public static function matchExclusive(array $departures, array $arrivals, int $windowHours = 720): array
    {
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
                if ($hours >= 0 && $hours <= $windowHours) {
                    $best = $dep;
                    break;
                }
            }
            $result[$arrival['key']] = $best['key'] ?? null;
            if ($best !== null) {
                $used[$best['key']] = true;
            }
        }

        return $result;
    }
}
