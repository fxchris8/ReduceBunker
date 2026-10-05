<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class VoyageReconciliation
{
    // Batas toleransi selisih total voyage vs total harian (30%).
    private const TOLERANCE = 0.30;

    public function forVoyage(int $voyageId): ?array
    {
        $voyage = DB::table('voyages')->where('id', $voyageId)->first();
        if (! $voyage) {
            return null;
        }
        $rows = $voyage->departure_at && $voyage->arrival_at
            ? DB::table('vessel_consumption_daily')->where('vessel_id', $voyage->vessel_id)
                ->where('session_type', 'sea')
                ->whereBetween('report_date', [substr($voyage->departure_at, 0, 10), substr($voyage->arrival_at, 0, 10)])
                ->orderBy('report_date')->get()->all()
            : [];

        return $this->compare($voyage, $rows);
    }

    private function compare(object $voyage, array $rows): array
    {

        $departure = $voyage->departure_at ? Carbon::parse($voyage->departure_at) : null;
        $arrival = $voyage->arrival_at ? Carbon::parse($voyage->arrival_at) : null;

        $engines = app(MaritimeReportService::class)->engineFuelTotal(
            json_decode($voyage->arrival_payload ?? '', true),
            json_decode($voyage->departure_payload ?? '', true)
        );
        $reported = [
            'me' => (float) $engines['me'],
            'ae' => (float) $engines['ae'],
            'other' => (float) $engines['other'],
            'mfo' => round((float) $voyage->total_mfo, 2),
            'hsd' => round((float) $voyage->total_hsd, 2),
        ];

        $calendar = [];
        if ($departure && $arrival && $arrival->gte($departure->copy()->startOfDay())) {
            $cursor = $departure->copy()->startOfDay();
            $end = $arrival->copy()->startOfDay();
            while ($cursor->lte($end)) {
                $calendar[] = $cursor->toDateString();
                $cursor->addDay();
            }
        }

        $present = collect($rows)->map(fn ($r) => substr((string) $r->report_date, 0, 10))->unique()->sort()->values()->all();
        $gap = array_values(array_diff($calendar, $present));

        $mfo = $hsd = $me = $ae = $other = 0.0;
        foreach ($rows as $r) {
            $mfo += (float) $r->me_mfo + (float) $r->ae_mfo + (float) $r->boiler_mfo;
            $hsd += (float) $r->me_hsd + (float) $r->ae_hsd + (float) $r->boiler_hsd + (float) $r->genset_consum_hsd;
            $me += (float) $r->me_mfo + (float) $r->me_hsd;
            $ae += (float) $r->ae_mfo + (float) $r->ae_hsd;
            $other += (float) $r->boiler_mfo + (float) $r->boiler_hsd + (float) $r->genset_consum_hsd;
        }
        $daily = [
            'rows' => count($rows), 'days' => count($present),
            'mfo' => round($mfo, 2), 'hsd' => round($hsd, 2),
            'me' => round($me, 2), 'ae' => round($ae, 2), 'other' => round($other, 2),
        ];

        $coverage = count($rows) === 0 ? 'none' : (count($present) < count($calendar) ? 'partial' : 'full');

        if ($coverage === 'none') {
            $verdict = 'tak dapat dibandingkan';
        } elseif ($coverage === 'partial') {
            // Cakupan parsial berarti tidak semua hari voyage punya laporan harian.
            // Menjawab "selaras" di atas data separuh akan terlalu optimistis.
            $verdict = 'data harian tidak lengkap';
        } else {
            $rep = $reported['mfo'] + $reported['hsd'];
            $sum = $daily['mfo'] + $daily['hsd'];
            $verdict = abs($rep - $sum) / max($rep, $sum, 1) <= self::TOLERANCE ? 'selaras' : 'perlu ditinjau';
        }

        return [
            'voyage_id' => (int) $voyage->id,
            'vessel_id' => $voyage->vessel_id,
            'route' => $voyage->departure_port.' → '.$voyage->destination,
            'departure_at' => $voyage->departure_at,
            'arrival_at' => $voyage->arrival_at,
            'reported' => $reported,
            'daily' => $daily,
            'coverage' => $coverage,
            'gap_days' => $gap,
            'verdict' => $verdict,
        ];
    }

    public function fleetSummary(Carbon $start, Carbon $end, int $limit = 200, ?string $vesselId = null, ?string $routeKey = null): array
    {
        $voyages = DB::table('voyages as v')->whereNotNull('v.departure_payload')
            ->where('v.distance_nm', '>', 0)->whereColumn('v.arrival_at', '>', 'v.departure_at')
            ->whereBetween('v.arrival_at', [$start->toDateTimeString(), $end->toDateTimeString()]);
        if ($vesselId) {
            $voyages->where('v.vessel_id', $vesselId);
        }
        if ($routeKey !== null && str_contains($routeKey, '|')) {
            [$origin, $destination] = explode('|', $routeKey, 2);
            $voyages->where('v.departure_port', $origin)->where('v.destination', $destination);
        }
        $voyages = $voyages->orderByDesc('v.arrival_at')->limit($limit)->get();
        $daily = $voyages->isEmpty() ? collect() : DB::table('vessel_consumption_daily')
            ->select(['vessel_id', 'report_date', 'me_mfo', 'ae_mfo', 'boiler_mfo',
                'me_hsd', 'ae_hsd', 'boiler_hsd', 'genset_consum_hsd'])
            ->where('session_type', 'sea')->whereIn('vessel_id', $voyages->pluck('vessel_id')->unique())
            ->whereBetween('report_date', [substr($voyages->min('departure_at'), 0, 10), substr($voyages->max('arrival_at'), 0, 10)])
            ->orderBy('report_date')->get()->groupBy('vessel_id');
        $validity = app(VoyageValidity::class);

        $selaras = $ditinjau = $tanpa = $tidakDinilai = $tidakLengkap = 0;
        $examples = [];
        foreach ($voyages as $v) {
            if ($validity->reason($v) !== null) {
                $tidakDinilai++;

                continue;
            }
            $from = substr($v->departure_at, 0, 10);
            $to = substr($v->arrival_at, 0, 10);
            $rows = ($daily->get($v->vessel_id) ?? collect())->filter(
                fn ($row) => $row->report_date >= $from && $row->report_date <= $to
            )->all();
            $r = $this->compare($v, $rows);
            if ($r['verdict'] === 'selaras') {
                $selaras++;
            } elseif ($r['verdict'] === 'perlu ditinjau') {
                $ditinjau++;
                if (count($examples) < 3) {
                    $rep = $r['reported']['mfo'] + $r['reported']['hsd'];
                    $sum = $r['daily']['mfo'] + $r['daily']['hsd'];
                    $examples[] = ['id' => $r['voyage_id'], 'vessel' => $r['vessel_id'],
                        'route' => $r['route'], 'selisih_pct' => round(abs($rep - $sum) / max($rep, $sum, 1) * 100, 1)];
                }
            } elseif ($r['verdict'] === 'data harian tidak lengkap') {
                $tidakLengkap++;
            } else {
                $tanpa++;
            }
        }

        return [
            'compared' => $voyages->count(), 'selaras' => $selaras, 'ditinjau' => $ditinjau,
            'tanpa_data' => $tanpa, 'tidak_dinilai' => $tidakDinilai,
            'data_tidak_lengkap' => $tidakLengkap,
            'examples' => $examples,
            'limit_applied' => $limit,
            'note' => 'Hanya voyage dengan cakupan laporan harian penuh yang diberi nilai "selaras". '
                .'Laporan harian bisa melintasi batas voyage dan voyage mencakup manuver, sehingga selisih '
                .'bukan vonis. Ringkasan dibatasi pada '.$limit.' voyage terbaru.',
        ];
    }
}
