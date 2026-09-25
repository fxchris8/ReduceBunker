<?php

namespace App\Console\Commands;

use App\Services\IntervalVoyageMatcher;
use App\Services\VoyageNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RebuildLegPairing extends Command
{
    protected $signature = 'bunker:rebuild-pairing';

    protected $description = 'Pasangkan kembali laporan Kedatangan dan Keberangkatan dengan aturan selang waktu, lalu periksa urutan nomor voyage';

    public function handle(IntervalVoyageMatcher $matcher, VoyageNumber $voyageNumber): int
    {
        $voyages = DB::table('voyages')->whereNotNull('arrival_at')->orderBy('arrival_at')->get();
        $departures = DB::table('voyage_departure_reports')->whereNotNull('departed_at')
            ->orderBy('departed_at')->get();

        $assignments = $matcher->match($departures->all(), $voyages->all());

        $counts = array_fill_keys([
            IntervalVoyageMatcher::PAIRED,
            IntervalVoyageMatcher::PAIRED_SUSPICIOUS,
            IntervalVoyageMatcher::NO_DEPARTURE_RECORDED,
            IntervalVoyageMatcher::NO_DEPARTURE_YET,
            IntervalVoyageMatcher::ARRIVAL_BEFORE_DEPARTURE,
            IntervalVoyageMatcher::DUPLICATE_ARRIVAL,
            IntervalVoyageMatcher::UNASSIGNED,
        ], 0);

        $updated = 0;
        foreach ($voyages as $voyage) {
            $assignment = $assignments[$voyage->id] ?? null;
            if ($assignment === null) {
                continue;
            }
            $departure = $assignment['departure'];
            $departureAt = $departure?->departed_at;
            $payload = $departure ? (json_decode((string) $departure->payload, true) ?: []) : [];

            $no = null;
            foreach ($payload as $key => $value) {
                if (strtolower(trim((string) $key)) === 'voyage') {
                    $no = $value;
                }
            }
            $parsed = $voyageNumber->parse($no, $departureAt ? \Carbon\Carbon::parse($departureAt) : \Carbon\Carbon::parse($voyage->arrival_at));

            $hours = $assignment['hours'];
            $distance = (float) $voyage->distance_nm;
            $atSea = $assignment['at_sea_hours'];
            $speedHours = ($atSea !== null && $atSea > 0) ? $atSea : $hours;

            // Update satu per satu: kolom id adalah auto-increment sehingga
            // upsert akan mencoba INSERT dan gagal karena source_key wajib diisi.
            DB::table('voyages')->where('id', $voyage->id)->update([
                'departure_at' => $departureAt,
                'duration_hours' => $hours ? round($hours, 2) : null,
                'average_speed_knots' => ($speedHours && $distance > 0) ? round($distance / $speedHours, 2) : null,
                'pairing_status' => $assignment['status'],
                'pairing_note' => $assignment['note'],
                'voyage_no' => $no === null ? null : strtoupper(trim((string) $no)),
                'voyage_seq' => $parsed['seq'],
                'voyage_year' => $parsed['year'],
                'updated_at' => now()->toDateTimeString(),
            ]);
            $updated++;
            $counts[$assignment['status']] = ($counts[$assignment['status']] ?? 0) + 1;
        }

        $this->components->info('Voyage diperbarui: '.$updated);

        $sequenceFindings = $this->auditVoyageNumbers($voyageNumber);

        $this->components->info('Status penyatuan:');
        foreach ($counts as $status => $n) {
            $this->line(sprintf('  %-34s %d', $status, $n));
        }

        $this->newLine();
        if ($sequenceFindings === []) {
            $this->components->info('Urutan nomor voyage: tidak ada lompatan atau pengulangan.');
        } else {
            $this->components->warn('Urutan nomor voyage perlu diperiksa:');
            foreach ($sequenceFindings as $finding) {
                $this->line('  '.$finding['vessel'].' '.$finding['at'].' — '.$finding['message']);
            }
        }

        return self::SUCCESS;
    }

    /** @return array<int, array<string, string>> */
    private function auditVoyageNumbers(VoyageNumber $voyageNumber): array
    {
        $rows = DB::table('voyages')
            ->whereNotNull('departure_at')->whereNotNull('voyage_seq')
            ->orderBy('vessel_id')->orderBy('departure_at')
            ->get(['vessel_id', 'departure_at', 'voyage_seq', 'voyage_year']);

        $out = [];
        foreach ($rows->groupBy('vessel_id') as $vesselId => $legs) {
            $prepared = $legs->map(fn ($l) => [
                'departed_at' => (string) $l->departure_at,
                'seq' => $l->voyage_seq === null ? null : (int) $l->voyage_seq,
                'year' => $l->voyage_year === null ? null : (int) $l->voyage_year,
            ])->values()->all();

            foreach ($voyageNumber->auditSequence($prepared) as $finding) {
                $out[] = ['vessel' => $vesselId] + $finding;
            }
        }

        return $out;
    }
}
