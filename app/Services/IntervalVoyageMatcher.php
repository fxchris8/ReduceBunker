<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Kandidat pasangan Kedatangan (13) dan Keberangkatan (12) berdasarkan
 * urutan waktu, tujuan dan batas tinjauan yang tersedia. Laporan hilang atau
 * revisi dapat mengubah kandidat; bukan verifikasi identitas perjalanan.
 * Satu Departure tidak boleh dipakai dua Arrival. Nama status lama tetap
 * dipertahankan untuk kompatibilitas, bukan klaim konfirmasi dari mentor.
 */
class IntervalVoyageMatcher
{
    public const PAIRED = 'terverifikasi';

    public const PAIRED_SUSPICIOUS = 'perlu_ditinjau';

    public const NO_DEPARTURE_RECORDED = 'belum_ada_keberangkatan';

    public const NO_DEPARTURE_YET = 'keberangkatan_tersimpan_belum_ada';

    public const ARRIVAL_BEFORE_DEPARTURE = 'kedatangan_sebelum_keberangkatan';

    public const DUPLICATE_ARRIVAL = 'kedatangan_ganda';

    public const UNASSIGNED = 'belum_dipasangkan';

    public function __construct(private VoyageValidity $validity) {}

    /**
     * @param  array<int, object>  $departures  baris voyage_departure_reports
     * @param  array<int, object>  $arrivals  baris noon arrival, sudah diurut waktu
     * @return array<int, array{departure: ?object, status: string, note: string, hours: ?float, at_sea_hours: ?float}>
     */
    public function match(array $departures, array $arrivals): array
    {
        $byVessel = [];

        foreach ($departures as $departure) {
            if ($departure->departed_at === null) {
                continue;
            }
            $byVessel[$departure->vessel_id][] = $departure;
        }

        $result = [];
        foreach ($byVessel as &$legs) {
            usort($legs, fn ($a, $b) => strtotime($a->departed_at) <=> strtotime($b->departed_at));
        }
        unset($legs);

        $byVesselArrivals = [];
        foreach ($arrivals as $arrival) {
            $byVesselArrivals[$arrival->vessel_id][] = $arrival;
        }

        foreach ($byVesselArrivals as $vesselId => $vesselArrivals) {
            usort($vesselArrivals, fn ($a, $b) => strtotime($a->arrival_at) <=> strtotime($b->arrival_at)
                ?: strcmp((string) $a->id, (string) $b->id));
            $legs = $byVessel[$vesselId] ?? [];
            $taken = [];

            foreach ($vesselArrivals as $arrival) {
                $result[$arrival->id] = $this->assign($arrival, $legs, $taken);
                if ($result[$arrival->id]['departure'] !== null) {
                    $taken[$this->key($result[$arrival->id]['departure'])] = true;
                }
            }
        }

        return $result;
    }

    /**
     * Kunci stabil untuk menandai keberangkatan yang sudah terpakai.
     * spl_object_id tidak boleh dipakai: PHP memakai ulang nilai itu setelah
     * objeknya dibuang, sehingga dua keberangkatan berbeda bisa terbaca sama.
     */
    private function key(object $departure): string
    {
        return isset($departure->id) && $departure->id !== null
            ? 'id:'.$departure->id
            : 'at:'.$departure->departed_at.'|'.($departure->destination ?? '');
    }

    /**
     * @param  array<int, object>  $legs
     * @param  array<int, bool>  $taken
     * @return array{departure: ?object, status: string, note: string, hours: ?float, at_sea_hours: ?float}
     */
    private function assign(object $arrival, array $legs, array $taken): array
    {
        $arrivalAt = Carbon::parse($arrival->arrival_at);
        $atSea = $arrival->at_sea_hours !== null ? (float) $arrival->at_sea_hours : null;

        $candidate = null;
        $nextDeparture = null;
        foreach ($legs as $leg) {
            $departedAt = Carbon::parse($leg->departed_at);
            if ($departedAt->lte($arrivalAt)) {
                // Terus memperbarui: yang dicari adalah keberangkatan TERAKHIR
                // sebelum kedatangan, bukan yang pertama.
                $candidate = $leg;
                $nextDeparture = null;
            } elseif ($nextDeparture === null) {
                $nextDeparture = $leg;
                break;
            }
        }

        if ($candidate === null) {
            if ($legs === []) {
                return ['departure' => null, 'status' => self::NO_DEPARTURE_RECORDED,
                    'note' => 'Belum ada satu pun laporan keberangkatan untuk kapal ini, jadi kedatangan '
                    .'tidak bisa dipasangkan. Setelah laporan keberangkatan masuk, voyage ini akan terpasang otomatis.',
                    'hours' => null, 'at_sea_hours' => $atSea];
            }

            return ['departure' => null, 'status' => self::ARRIVAL_BEFORE_DEPARTURE,
                'note' => 'Kedatangannya lebih awal daripada keberangkatan mana pun yang tercatat untuk kapal ini. '
                    .'Periksa tanggal laporan.', 'hours' => null, 'at_sea_hours' => $atSea];
        }

        if (isset($taken[$this->key($candidate)])) {
            return ['departure' => null, 'status' => self::DUPLICATE_ARRIVAL,
                'note' => 'Keberangkatan pada '.Carbon::parse($candidate->departed_at)->toDateTimeString()
                    .' sudah dipakai kedatangan lain. Salah satu tanggal laporan keliru.',
                'hours' => null, 'at_sea_hours' => $atSea];
        }

        $hours = Carbon::parse($candidate->departed_at)->diffInMinutes($arrivalAt) / 60;
        $note = 'Dipasangkan oleh selang waktu: keberangkatan terakhir sebelum kedatangan, '
            .'dan keberangkatan berikutnya belum terjadi.';
        $status = self::PAIRED;

        if ($atSea !== null && $atSea > 0) {
            if ($hours + 0.5 < $atSea * 0.9) {
                $status = self::PAIRED_SUSPICIOUS;
                $note = 'Selang waktu menunjuk keberangkatan ini, tetapi durasi kalender '.$this->num($hours)
                    .' jam lebih pendek dari jam berlayar '.$this->num($atSea)
                    .' jam yang dilaporkan. Kemungkinan ada keberangkatan yang belum terekam di antaranya.';
            } elseif ($hours > $atSea + 240) {
                $status = self::PAIRED_SUSPICIOUS;
                $note = 'Selang waktu menunjuk keberangkatan ini, tetapi ada '.$this->num($hours - $atSea)
                    .' jam menunggu di pelabuhan, jauh lebih lama dari jeda yang wajar. '
                    .'Kemungkinan ada keberangkatan yang belum terekam di antaranya.';
            }
        } elseif ($hours > 24 * 45) {
            $status = self::PAIRED_SUSPICIOUS;
            $note = 'Selang waktu menunjuk keberangkatan ini, tetapi jaraknya '.$this->num($hours)
                .' jam tanpa laporan jam berlayar. Periksa apakah ada keberangkatan yang belum terekam.';
        }

        return ['departure' => $candidate, 'status' => $status, 'note' => $note,
            'hours' => $hours, 'at_sea_hours' => $atSea];
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',');
    }
}
