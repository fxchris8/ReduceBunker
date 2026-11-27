<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pemindaian anomali untuk dokumen harian 14 (In Port) dan 16 (At Sea).
 *
 * Batas satu hari dan kesamaan periode speed hanya asumsi untuk pemeriksaan,
 * bukan bukti salah input. Catatan kru, slip, posisi kosong dan nilai nol
 * tidak cukup untuk menyimpulkan anomali operasional.
 */
class DailyAnomalyScan
{
    /**
     * @return array<string, mixed>
     */
    public function scan(Carbon $start, Carbon $end, ?string $vesselId = null, ?string $routeKey = null, ?array $assessment = null): array
    {
        $route = $this->splitRoute($routeKey);
        $query = DB::table('vessel_consumption_daily as d')
            ->select(['d.id', 'd.vessel_id', 'd.report_date', 'd.session_type', 'd.position',
                'd.me_mfo', 'd.me_hsd', 'd.ae_mfo', 'd.ae_hsd', 'd.boiler_mfo', 'd.boiler_hsd',
                'd.genset_consum_hsd', 'd.steam_time', 'd.steam_dist', 'd.ship_speed'])
            ->selectRaw("JSON_OBJECT('_selection', JSON_EXTRACT(d.raw_payload, '$._selection'),
                '_source_reports', JSON_EXTRACT(d.raw_payload, '$._source_reports')) AS raw_payload")
            ->whereNotIn('d.vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->whereBetween('d.report_date', [$start->toDateString(), $end->toDateString()]);
        if ($vesselId) {
            $query->where('d.vessel_id', $vesselId);
        }
        if ($route) {
            $query->whereExists(function ($sub) use ($route) {
                $sub->selectRaw('1')->from('voyages as rv')
                    ->whereColumn('rv.vessel_id', 'd.vessel_id')
                    ->where('rv.departure_port', $route['origin'])
                    ->where('rv.destination', $route['destination'])
                    ->whereNotNull('rv.departure_at')->whereNotNull('rv.arrival_at')
                    ->whereRaw('d.report_date BETWEEN DATE(rv.departure_at) AND DATE(rv.arrival_at)');
            });
        }

        $rows = $query->get();
        $assessment ??= app(AtSeaAssessment::class)->forPeriod($start, $end, $vesselId);
        $findings = array_values(array_filter($assessment['findings'], function ($finding) use ($assessment, $routeKey) {
            if (! $routeKey) {
                return true;
            }
            foreach ($finding['related_row_ids'] as $id) {
                if (($assessment['rows_by_id'][$id]['route_key'] ?? null) === MaritimeNames::route($routeKey)) {
                    return true;
                }
            }

            return false;
        }));
        $revisions = [];
        $observations = ['stationary_reports' => 0, 'zero_fuel_reports' => 0, 'missing_port_position' => 0];
        foreach ($rows as $row) {
            $payload = json_decode((string) $row->raw_payload, true) ?: [];
            if (! empty($payload['_selection']['conflicting'])) {
                $versions = $payload['_source_reports'] ?? [];
                $keys = array_unique(array_merge([], ...array_map('array_keys', $versions)));
                $changed = array_values(array_filter($keys, function ($key) use ($versions) {
                    if (in_array($key, ['id', 'tanggal'], true)) {
                        return false;
                    }

                    return count(array_unique(array_map(fn ($version) => json_encode($version[$key] ?? null), $versions))) > 1;
                }));
                $revisions[] = ['id' => $row->id, 'vessel_id' => $row->vessel_id,
                    'date' => substr((string) $row->report_date, 0, 10), 'session' => $row->session_type,
                    'versions' => count($versions), 'changed_fields' => $changed];
            }
            $fuel = array_sum(array_map(fn ($field) => (float) $row->$field,
                ['me_mfo', 'me_hsd', 'ae_mfo', 'ae_hsd', 'boiler_mfo', 'boiler_hsd', 'genset_consum_hsd']));
            $observations['zero_fuel_reports'] += $fuel == 0 ? 1 : 0;
            $observations['missing_port_position'] += $row->session_type === 'port' && empty($row->position) ? 1 : 0;
            $observations['stationary_reports'] += $row->session_type === 'sea'
                && $row->ship_speed !== null && (float) $row->ship_speed == 0
                && $row->steam_dist !== null && (float) $row->steam_dist == 0 ? 1 : 0;
            if ($row->session_type === 'port') {
                foreach ($this->checkRow($row) as $finding) {
                    $findings[] = $finding;
                }
            }
        }

        $counts = array_count_values(array_column($findings, 'code'));
        arsort($counts);

        $affected = [];
        foreach ($findings as $finding) {
            foreach ($finding['related_row_ids'] ?? [$finding['id']] as $id) {
                if ($finding['session'] !== 'sea' || ($assessment['rows_by_id'][$id]['in_period'] ?? false)) {
                    $affected[$finding['session'].'|'.$id] = true;
                }
            }
        }

        return [
            'documents' => 'In Port (14) dan At Sea (16)',
            'rows_scanned' => $rows->count(),
            'rows_with_finding' => count($affected),
            'total_findings' => count($findings),
            'counts' => $counts,
            'observations' => $observations,
            'findings' => $this->prioritise($findings),
            'revisions' => $revisions,
            'coverage_gap' => [
                'field' => 'ROB harian',
                'issue' => 'Nilai ROB HSD dan ROB MFO sudah tersimpan, tetapi data saat ini belum tentu '
                    .'memiliki dua tanggal berurutan untuk dibandingkan.',
                'consequence' => 'Selisih antara sounding dan pemakaian belum dapat dihitung dengan andal.',
            ],
        ];
    }

    /**
     * @return array{origin: string, destination: string}|null
     */
    private function splitRoute(?string $routeKey): ?array
    {
        if ($routeKey === null || ! str_contains($routeKey, '|')) {
            return null;
        }
        [$origin, $destination] = explode('|', $routeKey, 2);

        return ['origin' => $origin, 'destination' => $destination];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function checkRow(object $row): array
    {
        $out = [];
        $base = ['id' => $row->id, 'vessel_id' => $row->vessel_id, 'date' => substr((string) $row->report_date, 0, 10),
            'session' => $row->session_type];
        foreach (['steam_dist', 'ship_speed', 'me_mfo', 'me_hsd', 'ae_mfo', 'ae_hsd', 'boiler_mfo', 'boiler_hsd', 'genset_consum_hsd'] as $field) {
            if ($row->$field !== null && (float) $row->$field < 0) {
                $out[] = $base + ['code' => 'nilai_negatif', 'severity' => 'perlu_konfirmasi',
                    'message' => $field.' dilaporkan '.$this->num((float) $row->$field)
                        .'. Cek apakah angka ini koreksi atau memakai arti lain.'];
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $findings
     * @return array<int, array<string, mixed>>
     */
    private function prioritise(array $findings): array
    {
        $rank = ['tinggi' => 0, 'sedang' => 1, 'perlu_konfirmasi' => 2, 'rendah' => 3];
        usort($findings, fn ($a, $b) => [$rank[$a['severity']] ?? 9, $a['vessel_id'], $a['date']]
            <=> [$rank[$b['severity']] ?? 9, $b['vessel_id'], $b['date']]);

        return $findings;
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }
}
