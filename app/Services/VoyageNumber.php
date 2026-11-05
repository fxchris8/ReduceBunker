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

        // Only documented formats are interpreted; an arbitrary number/date is not a voyage.
        if (! preg_match('/^(\d{1,4})(?:\/(?:[A-Z][A-Z0-9]*\/)?((?:19|20)\d{2}))?$/', $text, $match)
            || (int) $match[1] === 0
            || (! isset($match[2]) && (int) $match[1] >= 1900)) {
            return ['seq' => null, 'year' => null, 'raw' => $text, 'format' => 'tidak_dikenali'];
        }
        $seq = (int) $match[1];
        $year = isset($match[2]) ? (int) $match[2] : null;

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
     * Satu nomor dapat mencakup beberapa leg. Lompatan hanya indikasi untuk
     * menanyakan konvensi penomoran, bukan bukti data salah atau laporan hilang.
     *
     * @param  array<int, array{departed_at: string, seq: int|null, year: int|null}>  $departures  sudah terurut waktu
     * @return array<int, array{type: string, message: string, at: string, prev_seq: ?int, seq: ?int}>
     */
    public function auditSequence(array $departures): array
    {
        $findings = [];
        $previousByYear = [];

        foreach ($departures as $departure) {
            $seq = $departure['seq'];
            $year = $departure['year'];
            if ($seq === null || $year === null) {
                continue;
            }
            $previous = $previousByYear[$year] ?? null;
            $previousByYear[$year] = $departure;
            if ($previous === null) {
                continue;
            }
            $delta = $seq - $previous['seq'];
            if ($delta < 0) {
                $findings[] = ['type' => 'voyage_mundur', 'at' => $departure['departed_at'],
                    'prev_seq' => $previous['seq'], 'seq' => $seq,
                    'message' => 'Nomor voyage turun dari '.$previous['seq'].' menjadi '.$seq
                        .' pada tahun yang sama. Konfirmasi apakah ada reset atau konvensi penomoran lain; belum dinyatakan salah.'];
            } elseif ($delta > 1) {
                $findings[] = ['type' => 'voyage_lompat', 'at' => $departure['departed_at'],
                    'prev_seq' => $previous['seq'], 'seq' => $seq,
                    'message' => 'Nomor voyage lompat dari '.$previous['seq'].' menjadi '.$seq
                        .'; konfirmasi konvensi penomoran dan cakupan export. Lompatan tidak membuktikan keberangkatan hilang.'];
            }
        }

        return $findings;
    }
}
