<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;

/**
 * Satu-satunya definisi "voyage yang layak dihitung".
 *
 * Sebelumnya tiga service memakai tiga definisi berbeda: BusinessInsights,
 * ManagementInsights, dan MaritimeReportService. Akibatnya satu halaman bisa
 * menampilkan angka L/NM yang berbeda untuk hal yang sama, dan متوسط
 *ManagementInsights bisa涉 memb Voyage yang tidak lolos keduanya.
 *
 * Semua predicate di sini memakai arrival_at sebagai penentu periode, dengan
 * klein: lebih sedikit angka daripada angka yang tidak bisa dipertanggungjawabkan.
 */
class VoyageValidity
{
    public const MIN_SPEED_KNOTS = 1;
    public const MAX_SPEED_KNOTS = 25;

    /**
     * Ekspresi SQL untuk voyage yang layak hitung. Alias kolom: v.
     * Mencakup arrival_at <= now(), jarak, waktu, dan bahan bakar.
     * Placeholder posisional, bukan bernama, karena query pemanggil sudah
     * memakai binding posisional untuk batas tanggal.
     */
    public function sql(string $alias = 'v'): string
    {
        return "({$alias}.distance_nm > 0
            AND {$alias}.departure_at IS NOT NULL
            AND {$alias}.arrival_at IS NOT NULL
            AND {$alias}.departure_payload IS NOT NULL
            AND COALESCE({$alias}.total_mfo, 0) + COALESCE({$alias}.total_hsd, 0) > 0
            AND {$alias}.distance_nm / NULLIF(TIMESTAMPDIFF(SECOND, {$alias}.departure_at, {$alias}.arrival_at) / 3600.0, 0)
                BETWEEN ? AND ?
            AND {$alias}.arrival_at <= ?)";
    }

    /**
     * @return array<int, mixed>
     */
    public function bindings(): array
    {
        return [self::MIN_SPEED_KNOTS, self::MAX_SPEED_KNOTS, now()->toDateTimeString()];
    }

    /**
     * Terapkan predicate ke query voyages. Memakai parameter bernama supaya
     * tidak bentrok dengan placeholder lain yang sudah ada di query.
     */
    public function apply(Builder $query, string $alias = 'v'): Builder
    {
        return $query->whereRaw($this->sql($alias), $this->bindings());
    }

    /**
     * Filter PHP untuk collection voyages, memakai aturan yang sama.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function filter($rows)
    {
        $now = now();

        return $rows->filter(function ($row) use ($now) {
            if ($row->departure_at === null || $row->arrival_at === null || $row->departure_payload === null) {
                return false;
            }
            if ((float) $row->distance_nm <= 0) {
                return false;
            }
            if ((float) ($row->total_mfo ?? 0) + (float) ($row->total_hsd ?? 0) <= 0) {
                return false;
            }
            $arrival = Carbon::parse($row->arrival_at);
            if ($arrival->gt($now)) {
                return false;
            }
            $hours = (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600;
            if ($hours <= 0) {
                return false;
            }

            return (float) $row->distance_nm / $hours >= self::MIN_SPEED_KNOTS
                && (float) $row->distance_nm / $hours <= self::MAX_SPEED_KNOTS;
        })->values();
    }

    /**
     * Pemisahan voyages yang tidak valid berdasarkan alasannya, untuk panel
     * keyakinan data. Baris hanya dihitung satu kali, pada alasan pertama
     * yang cocok, supaya jumlah alasan selalu sama dengan jumlah baris.
     *
     * @return array<int, array{code: string, label: string, count: int}>
     */
    public function reasons($rows): array
    {
        $now = now();
        $reasons = [];
        $bump = function (string $code, string $label) use (&$reasons) {
            $reasons[$code] ??= ['code' => $code, 'label' => $label, 'count' => 0];
            $reasons[$code]['count']++;
        };

        foreach ($rows as $row) {
            if (Carbon::parse($row->arrival_at)->gt($now)) {
                $bump('kedatangan_di_masa_depan', 'Kedatangan setelah hari ini');
            } elseif ($row->departure_at === null) {
                $bump('tidak_ada_keberangkatan', 'Laporan keberangkatan tidak ditemukan');
            } elseif ($row->departure_payload === null) {
                $bump('keberangkatan_tidak_terverifikasi', 'Durasi dan kecepatan belum bisa dipastikan');
            } elseif ((float) $row->distance_nm <= 0) {
                $bump('jarak_kosong', 'Jarak tempuh tidak tertulis');
            } elseif ((float) ($row->total_mfo ?? 0) + (float) ($row->total_hsd ?? 0) <= 0) {
                $bump('bahan_bakar_nol', 'Jumlah bahan bakar nol');
            } else {
                $hours = (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600;
                $speed = $hours > 0 ? (float) $row->distance_nm / $hours : 0;
                if ($speed < self::MIN_SPEED_KNOTS || $speed > self::MAX_SPEED_KNOTS) {
                    $bump('kecepatan_tidak_masuk_akal', 'Kecepatan di luar '.self::MIN_SPEED_KNOTS.'–'.self::MAX_SPEED_KNOTS.' knot');
                }
            }
        }

        return array_values($reasons);
    }
}
