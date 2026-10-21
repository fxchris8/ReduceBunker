<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Bahan halaman Pemeriksaan data, dihitung dari laporan tiba (voyages). Setiap angka disertai jumlah datanya. */
class ManagementInsights
{
    public function __construct(private VoyageValidity $validity) {}

    /**
     * Bahan halaman Pemeriksaan data: laporan yang dipakai, sambungan
     * Departure–Arrival, dan catatan kru.
     *
     * @return array<string, mixed>
     */
    public function scope(?string $vesselId, Carbon $start, Carbon $end): array
    {
        return [
            'quality' => $this->quality($vesselId, $start, $end),
            'pairing' => $this->pairing($vesselId, $start, $end),
            'remarks' => $this->remarks($vesselId, $start, $end),
        ];
    }

    private function legQuery(Carbon $start, Carbon $end, ?string $vesselId): Builder
    {
        return DB::table('voyages as v')
            ->where('v.arrival_at', '>=', $start->copy()->startOfDay()->toDateTimeString())
            ->where('v.arrival_at', '<=', $end->copy()->endOfDay()->toDateTimeString())
            ->when($vesselId, fn ($query) => $query->where('v.vessel_id', $vesselId));
    }

    /**
     * Ringkasan status penyatuan leg, memakai kolom pairing_status yang diisi
     * IntervalVoyageMatcher. Status pencocokan bukan verifikasi independen.
     *
     * @return array<string, mixed>
     */
    private function pairing(?string $vesselId, Carbon $start, Carbon $end): array
    {
        $rows = $this->legQuery($start, $end, $vesselId)
            ->get(['pairing_status', 'pairing_note', 'voyage_no', 'voyage_seq', 'voyage_year']);

        $labels = [
            IntervalVoyageMatcher::PAIRED => 'Pasangan berangkat–tiba ditemukan',
            IntervalVoyageMatcher::PAIRED_SUSPICIOUS => 'Perlu ditinjau',
            IntervalVoyageMatcher::NO_DEPARTURE_RECORDED => 'Belum ada laporan keberangkatan',
            IntervalVoyageMatcher::NO_DEPARTURE_YET => 'Keberangkatan berikutnya belum tercatat',
            IntervalVoyageMatcher::ARRIVAL_BEFORE_DEPARTURE => 'Kedatangan lebih awal dari keberangkatan',
            IntervalVoyageMatcher::DUPLICATE_ARRIVAL => 'Lebih dari satu laporan tiba dalam rentang yang sama',
            IntervalVoyageMatcher::UNASSIGNED => 'Belum dipasangkan',
        ];

        $grouped = $rows->groupBy(fn ($r) => $r->pairing_status ?: IntervalVoyageMatcher::UNASSIGNED)
            ->map(fn ($items, $status) => [
                'status' => $status,
                'label' => $labels[$status] ?? $status,
                'count' => $items->count(),
                'note' => $items->firstWhere(fn ($i) => $i->pairing_note)?->pairing_note,
            ])->sortByDesc('count')->values()->all();

        $voyageNumbers = $rows->filter(fn ($r) => $r->voyage_no !== null && trim((string) $r->voyage_no) !== '')
            ->map(fn ($r) => [
                'raw' => $r->voyage_no,
                'seq' => $r->voyage_seq === null ? null : (int) $r->voyage_seq,
                'year' => $r->voyage_year === null ? null : (int) $r->voyage_year,
            ])->unique('raw')->values()->all();

        return [
            'groups' => $grouped,
            'verified' => (int) $rows->where('pairing_status', IntervalVoyageMatcher::PAIRED)->count(),
            'total' => $rows->count(),
            'voyage_numbers' => $voyageNumbers,
            'voyage_number_note' => 'Nomor voyage sumber tidak bisa dibandingkan antar kapal dan dapat mencakup beberapa perjalanan antarpelabuhan. '
                .'Format yang dikenali dinormalisasi; tahun yang tidak ditulis diasumsikan dari tanggal keberangkatan. '
                .'Format lain disimpan apa adanya, tanpa mengarang urutan.',
        ];
    }

    /**
     * Ringkasan isi kolom REMARKS: Tahapan labuh, koreksi ROB manual, dan
     * suhu bantalan mesin. Kolom ini ditulis manusia dengan format berbeda
     * tiap kali, jadi hanya isi yang maknanya pasti yang ditafsirkan.
     *
     * @return array<string, mixed>
     */
    private function remarks(?string $vesselId, Carbon $start, Carbon $end): array
    {
        $parser = app(RemarksParser::class);
        $legs = $this->legQuery($start, $end, $vesselId)
            ->where(fn ($q) => $q->whereNotNull('remarks')->orWhereNotNull('remarks_duration'))
            ->orderBy('arrival_at')->get(['vessel_id', 'departure_port', 'destination', 'arrival_at',
                'remarks', 'remarks_duration']);

        $phaseCounts = [];
        $unknown = [];
        $robRevisions = [];
        $bearings = [];
        $oilTopups = 0.0;
        $withEvents = 0;

        foreach ($legs as $leg) {
            $parsed = $parser->parse(
                $leg->remarks,
                $leg->remarks_duration,
                $leg->arrival_at ? Carbon::parse($leg->arrival_at) : null
            );
            if ($parsed['events'] !== []) {
                $withEvents++;
            }
            foreach ($parsed['phases'] as $phase => $data) {
                $phaseCounts[$phase] = ['label' => $data['label'], 'count' => ($phaseCounts[$phase]['count'] ?? 0) + $data['count']];
            }
            foreach ($parsed['unknown_codes'] as $item) {
                $unknown[$item['code']] = ($unknown[$item['code']] ?? 0) + $item['count'];
            }
            foreach ($parsed['rob_revisions'] as $revision) {
                $robRevisions[] = ['vessel_id' => $leg->vessel_id,
                    'route' => $leg->departure_port.' → '.$leg->destination] + $revision;
            }
            if ($parsed['bearing_temperatures'] !== []) {
                $bearings[] = [
                    'vessel_id' => $leg->vessel_id,
                    'route' => $leg->departure_port.' → '.$leg->destination,
                    'arrival_at' => $leg->arrival_at,
                    'values' => $parsed['bearing_temperatures'],
                    'max' => max($parsed['bearing_temperatures']),
                ];
            }
            $oilTopups += $parsed['oil_topups_l'];
        }

        uasort($phaseCounts, fn ($a, $b) => $b['count'] <=> $a['count']);
        uasort($unknown, fn ($a, $b) => $b <=> $a);

        return [
            'legs_with_remarks' => $legs->count(),
            'legs_with_events' => $withEvents,
            'phases' => $phaseCounts,
            'unknown_codes' => array_map(fn ($code, $n) => ['code' => $code, 'count' => $n],
                array_keys($unknown), array_values($unknown)),
            'rob_revisions' => $robRevisions,
            'bearing_temperatures' => $bearings,
            'oil_topups_l' => round($oilTopups, 1),
            'note' => 'Singkatan ini belum dikenali, bukan berarti catatan kru salah. '
                .'Tanyakan artinya kepada kru atau mentor; catatan lengkap tetap bisa dibaca pada laporan sumber.',
        ];
    }

    /**
     * Berapa data yang dipakai, berapa yang dibuang, dan kenapa. Tanpa ini
     * manajemen tidak punya cara tahu seberapa yakin sebuah angka.
     *
     * @return array<string, mixed>
     */
    private function quality(?string $vesselId, Carbon $start, Carbon $end): array
    {
        $rows = $this->legQuery($start, $end, $vesselId)->get();
        $reasons = collect($this->validity->reasons($rows))->keyBy('code');

        $total = $rows->count();
        $excluded = (int) $reasons->sum('count');
        $used = max(0, $total - $excluded);

        return [
            'total' => $total,
            'used' => $used,
            'excluded' => $excluded,
            'used_pct' => $total > 0 ? round($used / $total * 100, 1) : null,
            'reasons' => $reasons->values()->all(),
            'sources' => $rows->groupBy('source')->map->count()->all(),
        ];
    }
}
