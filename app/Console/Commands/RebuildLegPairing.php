<?php

namespace App\Console\Commands;

use App\Services\SummaryReportService;
use App\Services\TripGrouper;
use App\Services\VoyageNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RebuildLegPairing extends Command
{
    protected $signature = 'bunker:rebuild-pairing';

    protected $description = 'Pasangkan kembali laporan Kedatangan dan Keberangkatan dengan aturan selang waktu, lalu periksa urutan nomor voyage';

    public function handle(SummaryReportService $summary, VoyageNumber $voyageNumber, TripGrouper $trips): int
    {
        $result = $summary->rebuildPairings();
        $trips->rebuild();
        $this->components->info('Voyage diperbarui: '.$result['updated']);

        $sequenceFindings = $this->auditVoyageNumbers($voyageNumber);

        $this->components->info('Status penyatuan:');
        foreach ($result['counts'] as $status => $n) {
            $this->line(sprintf('  %-34s %d', $status, $n));
        }

        $this->newLine();
        if ($sequenceFindings === []) {
            $this->components->info('Nomor yang dikenali: tidak ada indikasi urutan. Pengulangan dapat mencakup beberapa leg.');
        } else {
            $this->components->warn('Indikasi urutan nomor voyage untuk verifikasi, bukan kesalahan/laporan hilang yang terbukti:');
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
