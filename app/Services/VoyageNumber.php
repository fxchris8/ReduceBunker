<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Nomor voyage dari laporan Departure, dinormalisasi.
 *
 * Isian berasal dari humans, jadi formatnya tidak seragam. Contoh nyata:
 * "19/2026", "19", "040", "30/RUM/2026", "09/2026". Semuanya sebenarnya
 * pasangan urutan dan tahun; yang membedakan hanya nol di depan dan kode
 * kapal yang ikut tersalin.
 *
 * Nomor voyage bukan kunci join. Ia penghitung berjalan per kapal, berbeda
 * antar kapal, dan berulang tiap tahun — voyage 19 pada satu kapal tidak
 * berkaitan dengan voyage 19 pada kapal lain. Karena itu pemakaiannya di sini
 * hanya untuk memeriksa kelengkapan urutan, bukan untuk dipasangkan.
 */
class VoyageNumber
{
    /**
     * @return array{seq: int|null, year: int|null, raw: string, format: string}
     */
    public function parse(mixed $raw, ?Carbon $contextDate = null): array
    {
        $text = strtoupper(trim((string) $raw));
        if ($text === '') {
            return ['seq' => null, 'year' => null, 'raw' => '', 'format' => 'kosong'];
        }

        $year = null;
        $seq = null;
        $format = 'lainnya';

        if (preg_match('/(\d{4})/', $text, $m)) {
            $year = (int) $m[1];
        }

        // Semua kelompok angka; kelompok pertama yang bukan tahun adalah urutan.
        preg_match_all('/\d+/', $text, $all);
        $groups = $all[0] ?? [];
        foreach ($groups as $group) {
            if (strlen($group) === 4 && (int) $group >= 1900 && (int) $group <= 2100) {
                continue;
            }
            $seq = (int) $group;
            break;
        }

        // "040" → 40. Nol di depan dibaca sebagai nomor dengan nol, bukan octal.
        $format = match (true) {
            $seq === null => 'tidak_dikenali',
            $year === null && $contextDate !== null => 'urutan_tahun_diasumsikan',
            $year === null => 'urutan_tanpa_tahun',
            preg_match('/^[0-9]+\/[A-Z0-9]+\/[0-9]{4}$/', $text) === 1 => 'kode_kapal_tertanam',
            preg_match('/^[0-9]{2,3}$/', $text) === 1 => 'nol_di_depan',
            default => 'standar',
        };

        if ($year === null && $contextDate !== null) {
            $year = (int) $contextDate->format('Y');
        }

        return ['seq' => $seq, 'year' => $year, 'raw' => $text, 'format' => $format];
    }

    /**
     * Periksa urutan nomor voyage satu kapal.
     *
     * Karena humans yang mengisi, lompatan ke bawah berarti ada yang salah
     * ketik, lompatan ke atas berarti ada keberangkatan yang belum terekam,
     * dan nomor yang turun dalam tahun yang sama berarti isian keliru.
     *
     * @param  array<int, array{departed_at: string, seq: int|null, year: int|null}>  $departures  sudah terurut waktu
     * @return array<int, array{type: string, message: string, at: string, prev_seq: ?int, seq: ?int}>
     */
    public function auditSequence(array $departures): array
    {
        $findings = [];
        $seen = [];

        foreach ($departures as $departure) {
            $seq = $departure['seq'];
            $year = $departure['year'];
            if ($seq === null) {
                continue;
            }
            $bucketKey = ($year ?? 0).'|'.$seq;
            if (isset($seen[$bucketKey])) {
                $findings[] = ['type' => 'voyage_ganda', 'at' => $departure['departed_at'],
                    'prev_seq' => $seq, 'seq' => $seq,
                    'message' => 'Nomor voyage '.$seq.' muncul lebih dari sekali pada tahun '.($year ?? 'tidak diketahui').'.'];
            }
            $seen[$bucketKey] = true;

            $previous = null;
            foreach ($departures as $candidate) {
                if ($candidate['departed_at'] >= $departure['departed_at']) {
                    break;
                }
                if ($candidate['seq'] !== null && ($candidate['year'] ?? null) === $year) {
                    $previous = $candidate;
                }
            }
            if ($previous === null) {
                continue;
            }
            $delta = $seq - $previous['seq'];
            if ($delta < 0) {
                $findings[] = ['type' => 'voyage_mundur', 'at' => $departure['departed_at'],
                    'prev_seq' => $previous['seq'], 'seq' => $seq,
                    'message' => 'Nomor voyage turun dari '.$previous['seq'].' menjadi '.$seq
                        .' pada tahun yang sama. Salah satu isian keliru.'];
            } elseif ($delta > 1) {
                $findings[] = ['type' => 'voyage_lompat', 'at' => $departure['departed_at'],
                    'prev_seq' => $previous['seq'], 'seq' => $seq,
                    'message' => 'Nomor voyage lompat dari '.$previous['seq'].' menjadi '.$seq
                        .'; ada '.($delta - 1).' keberangkatan yang belum terekam.'];
            }
        }

        return $findings;
    }
}
