<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;

/**
 * Satu-satunya definisi "voyage yang layak dihitung".
 *
 * Cohort ditentukan oleh tanggal Arrival. Pengecualian untuk tinjauan adalah
 * kebijakan analisis sementara, bukan bukti bahwa laporan kapal salah.
 */
class VoyageValidity
{
    public const MIN_SPEED_KNOTS = 1;

    public const MAX_SPEED_KNOTS = 25;

    public const SUSPECT_ROB_COPY_MIN_LITERS = 10000;

    /**
     * Ekspresi SQL untuk voyage yang layak hitung. Alias kolom: v.
     * Mencakup arrival_at <= now(), jarak, waktu, dan bahan bakar.
     * Placeholder posisional, bukan bernama, karena query pemanggil sudah
     * memakai binding posisional untuk batas tanggal.
     */
    public function sql(string $alias = 'v'): string
    {
        return "({$alias}.distance_nm > 0
            AND {$alias}.departure_port REGEXP '[A-Za-z]'
            AND {$alias}.destination REGEXP '[A-Za-z]'
            AND {$alias}.departure_at IS NOT NULL
            AND {$alias}.arrival_at IS NOT NULL
            AND {$alias}.departure_payload IS NOT NULL
            AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT({$alias}.arrival_payload, '$._event_time_unmeasured')), 'false') <> 'true'
            AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT({$alias}.departure_payload, '$._event_time_unmeasured')), 'false') <> 'true'
            AND COALESCE({$alias}.total_mfo, 0) + COALESCE({$alias}.total_hsd, 0) > 0
            AND NOT (COALESCE({$alias}.hsd_at_sea, 0) >= ".self::SUSPECT_ROB_COPY_MIN_LITERS."
                AND {$alias}.rob_hsd IS NOT NULL
                AND ABS(COALESCE({$alias}.hsd_at_sea, 0) - {$alias}.rob_hsd) < 0.01)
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
     * Terapkan predicate ke query voyages dengan binding posisional.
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
        return $rows->filter(fn ($row) => $this->reason($row) === null)->values();
    }

    public function speedHours(object $row): ?float
    {
        if (empty($row->departure_at) || empty($row->arrival_at) || ! $this->hasReportedEventTimes($row)) {
            return null;
        }
        $distance = (float) ($row->distance_nm ?? 0);
        $calendar = (strtotime((string) $row->arrival_at) - strtotime((string) $row->departure_at)) / 3600;
        if ($distance <= 0 || $calendar <= 0) {
            return null;
        }
        $reported = (float) ($row->at_sea_hours ?? 0);
        if ($reported > 0) {
            $reportedSpeed = $distance / $reported;
            if ($reportedSpeed >= self::MIN_SPEED_KNOTS && $reportedSpeed <= self::MAX_SPEED_KNOTS) {
                return $reported;
            }
        }

        return $calendar;
    }

    public function speedKnots(object $row): ?float
    {
        $hours = $this->speedHours($row);

        return $hours && $hours > 0 ? (float) $row->distance_nm / $hours : null;
    }

    public function hasReportedEventTimes(object $row): bool
    {
        foreach (['arrival_payload', 'departure_payload'] as $field) {
            $payload = json_decode((string) ($row->$field ?? ''), true) ?: [];
            if (! empty($payload['_event_time_unmeasured'])) {
                return false;
            }
        }

        return true;
    }

    public function speedHoursSql(string $alias = 'v'): string
    {
        return "CASE WHEN COALESCE({$alias}.at_sea_hours, 0) > 0
            AND {$alias}.distance_nm / NULLIF({$alias}.at_sea_hours, 0)
                BETWEEN ".self::MIN_SPEED_KNOTS.' AND '.self::MAX_SPEED_KNOTS."
            THEN {$alias}.at_sea_hours
            ELSE TIMESTAMPDIFF(SECOND, {$alias}.departure_at, {$alias}.arrival_at) / 3600.0 END";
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
        $reasons = [];
        foreach ($rows as $row) {
            $reason = $this->reason($row);
            if ($reason !== null) {
                $reasons[$reason['code']] ??= $reason + ['count' => 0];
                $reasons[$reason['code']]['count']++;
            }
        }

        return array_values($reasons);
    }

    /** @return array{code: string, label: string}|null */
    public function reason(object $row): ?array
    {
        $code = match (true) {
            empty($row->arrival_at) => 'tidak_ada_kedatangan',
            Carbon::parse($row->arrival_at)->gt(now()) => 'kedatangan_di_masa_depan',
            ! preg_match('/[A-Za-z]/', $row->departure_port ?? '') || ! preg_match('/[A-Za-z]/', $row->destination ?? '') => 'pelabuhan_belum_terbaca',
            empty($row->departure_at) => 'tidak_ada_keberangkatan',
            $row->departure_payload === null => 'keberangkatan_tidak_terverifikasi',
            ! $this->hasReportedEventTimes($row) => 'waktu_belum_terukur',
            (float) $row->distance_nm <= 0 => 'jarak_kosong',
            (float) ($row->total_mfo ?? 0) + (float) ($row->total_hsd ?? 0) <= 0 => 'bahan_bakar_nol',
            default => null,
        };
        if ($code === null) {
            $hours = (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600;
            $speed = $hours > 0 ? (float) $row->distance_nm / $hours : 0;
            if ($speed < self::MIN_SPEED_KNOTS || $speed > self::MAX_SPEED_KNOTS) {
                $code = 'kecepatan_tidak_masuk_akal';
            } elseif ((float) ($row->hsd_at_sea ?? 0) >= self::SUSPECT_ROB_COPY_MIN_LITERS
                && ($row->rob_hsd ?? null) !== null
                && abs((float) $row->hsd_at_sea - (float) $row->rob_hsd) < 0.01) {
                $code = 'konsumsi_sama_rob';
            }
        }
        $labels = [
            'tidak_ada_kedatangan' => 'Waktu kedatangan belum tersedia',
            'pelabuhan_belum_terbaca' => 'Nama pelabuhan belum terbaca: angka/tanggal saja tidak dipakai sebagai rute',
            'kedatangan_di_masa_depan' => 'Kedatangan setelah waktu sekarang',
            'tidak_ada_keberangkatan' => 'Laporan keberangkatan tidak ditemukan',
            'keberangkatan_tidak_terverifikasi' => 'Payload Departure belum tersedia',
            'waktu_belum_terukur' => 'Jam kejadian tidak tersedia: hanya tanggal atau timestamp submit, bukan bukti laporan salah',
            'jarak_kosong' => 'Jarak positif belum tersedia',
            'bahan_bakar_nol' => 'Total konsumsi positif belum tersedia (bukan bukti salah)',
            'kecepatan_tidak_masuk_akal' => 'Speed kalender di luar batas tinjauan '.self::MIN_SPEED_KNOTS.'–'.self::MAX_SPEED_KNOTS.' knot',
            'konsumsi_sama_rob' => 'HSD M/E sama dengan ROB: angka ditahan untuk verifikasi, belum dinyatakan salah',
        ];

        return $code === null ? null : ['code' => $code, 'label' => $labels[$code]];
    }
}
