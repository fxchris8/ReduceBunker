<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SummaryReportService
{
    /**
     * Pemetaan field noon report 13 ke kolom voyages. Nilai diambil dari baris
     * Arrival; kolom "AT MANEUVERING" juga menyumbang angka dari baris
     * Departure karena manuver keberangkatan terjadi sebelum kapal berlayar.
     *
     * @var array<string, array{0: string, 1?: string}>
     */
    private const ARRIVAL_FIELDS = [
        'at_sea_hours' => ['DURATION AT SEA (HOURS)'],
        'mfo_at_sea' => ['M/E MFO CONSUMPTION AT SEA'],
        'mfo_at_manoeuvring' => ['M/E MFO CONSUMPTION AT MANEUVERING'],
        'hsd_at_sea' => ['M/E HSD CONSUMPTION AT SEA'],
        'hsd_at_manoeuvring' => ['M/E HSD CONSUMPTION AT MANEUVERING'],
        'ae_mfo_at_sea' => ['A/E MFO CONSUMPTION AT SEA'],
        'ae_hsd_at_sea' => ['A/E HSD CONSUMPTION AT SEA'],
        'boiler_mfo_at_sea' => ['BOILER MFO CONSUMPTION AT SEA'],
        'boiler_hsd_at_sea' => ['BOILER HSD CONSUMPTION AT SEA'],
        'ae_mfo_at_manoeuvring' => ['A/E MFO CONSUMPTION AT MANEUVERING'],
        'boiler_mfo_at_manoeuvring' => ['BOILER MFO CONSUMPTION AT MANEUVERING'],
        'total_wbt' => ['TOTAL WBT'],
        'fresh_water' => ['FRESH WATER'],
        'me_sump_cm' => ['SOUNDINGAN M/E SUMPTANK (CM)'],
        'me_sump_liter' => ['SOUNDINGAN M/E SUMPTANK (LITER)'],
        'rob_ae_lo' => ['ROB A/E LO'],
        'rob_me_lo' => ['ROB M/E LO'],
        'rob_cyl_oil' => ['ROB M/E CYLINDER OIL'],
        'rob_hydraulic_lo' => ['ROB LO HYDROLIC'],
        'remarks' => ['REMARKS'],
        'remarks_duration' => ['REMARKS (DURATION)'],
    ];

    private const DEPARTURE_FIELDS = [
        'mfo_at_manoeuvring' => ['M/E MFO CONSUMPTION AT MANEUVERING'],
        'hsd_at_manoeuvring' => ['M/E HSD CONSUMPTION AT MANEUVERING'],
        'voyage_no' => ['VOYAGE'],
    ];

    public function __construct(
        private IntervalVoyageMatcher $matcher,
        private VoyageNumber $voyageNumber,
    ) {}

    public function syncForDate(Carbon $date): array
    {
        $departures = $this->fetch($date, $date, (int) config('services.bunker_api.noon_departure_id', 12));
        $arrivals = $this->fetch($date, $date, (int) config('services.bunker_api.noon_arrival_id', 13));
        $depResult = $this->storeDepartures($departures);
        $stored = $this->storeArrivals($arrivals);
        Log::info('Summary noon synchronized.', ['date' => $date->toDateString(),
            'departures_fetched' => count($departures), 'departures_new' => $depResult['new'],
            'arrivals_fetched' => count($arrivals),
            'arrivals_stored' => $stored['stored'], 'arrivals_skipped' => $stored['skipped'],
            'arrivals_new' => $stored['new']]);

        return ['departures' => count($departures), 'departures_new' => $depResult['new'],
            'arrivals' => $stored['stored'], 'arrivals_skipped' => $stored['skipped'],
            'arrivals_new' => $stored['new']];
    }

    /**
     * Sinkron satu jenis dokumen (12=Departure / 13=Arrival) untuk satu tanggal.
     *
     * @return array{fetched: int, new: int, updated: int, unchanged: int, skipped: int}
     */
    public function syncDocumentForDate(Carbon $date, int $reportId): array
    {
        return $this->ingestDocument($this->fetch($date, $date, $reportId), $reportId);
    }

    /**
     * Simpan baris noon report yang sudah di-pivot. Dipakai oleh sync API dan
     * oleh import file JSON, sehingga kedua jalur memakai validasi yang sama.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{fetched: int, new: int, updated: int, unchanged: int, skipped: int}
     */
    public function ingestDocument(array $rows, int $reportId): array
    {
        if ($reportId === (int) config('services.bunker_api.noon_arrival_id', 13)) {
            $result = $this->storeArrivals($rows);

            return ['fetched' => count($rows), 'new' => $result['new'],
                'updated' => $result['updated'], 'unchanged' => $result['unchanged'],
                'skipped' => $result['skipped']];
        }

        $result = $this->storeDepartures($rows);

        return ['fetched' => count($rows), 'new' => $result['new'], 'updated' => $result['updated'],
            'unchanged' => $result['unchanged'], 'skipped' => 0];
    }

    private function fetch(Carbon $from, Carbon $to, int $reportId, ?string $vesselCode = null): array
    {
        $body = [
            'tanggal_start' => $from->format('d/m/Y'),
            'tanggal_end' => $to->format('d/m/Y'),
            'report_id' => (string) $reportId,
        ];
        if ($vesselCode !== null && $vesselCode !== '') {
            $body['vessel_code'] = $vesselCode;
        }
        $response = Http::connectTimeout(10)
            ->timeout(120)
            ->acceptJson()
            ->withBody(json_encode($body, JSON_THROW_ON_ERROR), 'application/json')
            ->get(config('services.bunker_api.base_url').'/get-summary-noon-report');

        if (! $response->successful() || ! is_array($response->json('data'))) {
            throw new RuntimeException("Gagal mengambil summary report {$reportId}.");
        }

        return Eav::pivot($response->json('data'));
    }

    /**
     * @return array{stored: int, new: int}
     */
    private function storeDepartures(array $rows): array
    {
        $now = now()->toDateTimeString();
        $records = [];

        foreach ($rows as $row) {
            $vessel = $this->text($this->value($row, 'vesselid'));
            $destination = $this->port($this->value($row, 'DESTINATION'));
            $departedAt = $this->date($this->value($row, 'FULL AWAY', 'DATE', 'tanggal'));

            if ($vessel === '' || $destination === '' || ! $departedAt) {
                continue;
            }

            $records[] = [
                'source_key' => hash('sha256', "{$vessel}|{$destination}|{$departedAt->toIso8601String()}"),
                'vessel_id' => $vessel,
                'destination' => $destination,
                'departed_at' => $departedAt->toDateTimeString(),
                'payload' => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $new = $updated = $unchanged = 0;
        if ($records !== []) {
            $keys = array_column($records, 'source_key');
            $existingRows = DB::table('voyage_departure_reports')->whereIn('source_key', $keys)
                ->pluck('payload', 'source_key')->all();
            foreach ($records as $record) {
                if (! array_key_exists($record['source_key'], $existingRows)) {
                    $new++;
                } elseif ($this->payloadChanged($existingRows[$record['source_key']], $record['payload'])) {
                    $updated++;
                } else {
                    $unchanged++;
                }
            }
            DB::table('voyage_departure_reports')->upsert($records, ['source_key'], ['payload', 'updated_at']);
        }

        return ['stored' => count($records), 'new' => $new, 'updated' => $updated, 'unchanged' => $unchanged];
    }

    /**
     * Bandingkan isi payload secara semantik: kolom JSON MySQL menata ulang key
     * dan format spasi saat dibaca, jadi perbandingan string mentah selalu beda.
     */
    private function payloadChanged(?string $existingJson, string $newJson): bool
    {
        $canonical = function (?string $json): string {
            $decoded = json_decode((string) $json, true);
            if (! is_array($decoded)) {
                return (string) $decoded;
            }
            $sort = function (array $data) use (&$sort): array {
                ksort($data);
                foreach ($data as $key => $value) {
                    if (is_array($value)) {
                        $data[$key] = $sort($value);
                    }
                }

                return $data;
            };

            return json_encode($sort($decoded), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        };

        return $canonical($existingJson) !== $canonical($newJson);
    }

    /**
     * @return array{stored: int, skipped: int, new: int}
     */
    private function storeArrivals(array $rows): array
    {
        $now = now()->toDateTimeString();
        $records = [];
        $skipped = 0;

        $prepared = [];
        foreach ($rows as $index => $row) {
            $vessel = $this->text($this->value($row, 'vesselid'));
            $origin = $this->port($this->value($row, 'DEPARTURE PORT', 'departure'));
            $destination = $this->port($this->value($row, 'DESTINATION'));
            $arrivalAt = $this->date($this->value($row, 'ARRIVAL DATE', 'DATE', 'tanggal'));

            if ($vessel === '' || $origin === '' || $destination === '' || ! $arrivalAt) {
                $skipped++;
                continue;
            }

            $distance = $this->number($this->value($row, 'TOTAL STEAM. DIST.', 'steam_dist'));
            if (! $this->passesGuard($arrivalAt, $distance)) {
                $skipped++;
                continue;
            }

            $prepared[] = ['index' => $index, 'row' => $row, 'vessel' => $vessel,
                'origin' => $origin, 'destination' => $destination, 'arrivalAt' => $arrivalAt,
                'distance' => $distance];
        }

        if ($prepared === []) {
            return ['stored' => 0, 'skipped' => $skipped, 'new' => 0, 'updated' => 0, 'unchanged' => 0];
        }

        // Penyatuan memakai aturan selang waktu: untuk satu kapal, kedatangan
        // pasti milik keberangkatan terakhir sebelum dirinya, selama keberangkatan
        // berikutnya belum terjadi. Tidak ada lagi pencarian dengan jendela waktu
        // dan pencocokan tujuan, yang dulu membuat kapal berlayar 2 jam
        // dipasangkan dengan keberangkatan 25 hari lalu.
        $earliest = collect($prepared)->min('arrivalAt');
        $departures = DB::table('voyage_departure_reports')
            ->where('departed_at', '>=', $earliest->copy()->subYear()->toDateTimeString())
            ->orderBy('departed_at')->get();

        $arrivalRows = [];
        foreach ($prepared as $item) {
            $arrivalRows[] = (object) [
                'id' => (int) $item['index'],
                'vessel_id' => $item['vessel'],
                'arrival_at' => $item['arrivalAt']->toDateTimeString(),
                'at_sea_hours' => $this->number($this->value($item['row'], 'DURATION AT SEA (HOURS)')),
            ];
        }
        $matchResult = $this->matcher->match($departures->all(), $arrivalRows);
        $matched = [];
        foreach ($matchResult as $index => $assignment) {
            $matched[(string) $index] = $assignment;
        }

        foreach ($prepared as $item) {
            $row = $item['row'];
            $vessel = $item['vessel'];
            $origin = $item['origin'];
            $destination = $item['destination'];
            $arrivalAt = $item['arrivalAt'];
            $assignment = $matched[(string) $item['index']] ?? null;
            $departure = $assignment['departure'] ?? null;
            $departureAt = $departure ? Carbon::parse($departure->departed_at) : null;
            $departurePayload = $departure ? (json_decode($departure->payload, true) ?: []) : [];
            $duration = $departureAt ? $departureAt->diffInMinutes($arrivalAt) / 60 : null;
            $distance = $item['distance'];
            $atSeaHours = $this->number($this->value($row, 'DURATION AT SEA (HOURS)'));
            // Kecepatan memakai waktu di laut, bukan kalender. Durasi kalender
            // mencakup menunggu jangkar, pilot, dan antre, sehingga
            // kecepatan turunan dari kalender bisa 0,3 knot sampai 200 knot.
            $speedHours = $atSeaHours && $atSeaHours > 0 ? $atSeaHours : $duration;

            $record = [
                'source_key' => hash('sha256', "{$vessel}|{$origin}|{$destination}|{$arrivalAt->toIso8601String()}"),
                'vessel_id' => $vessel,
                'departure_port' => $origin,
                'destination' => $destination,
                'departure_at' => $departureAt?->toDateTimeString(),
                'arrival_at' => $arrivalAt->toDateTimeString(),
                'duration_hours' => $duration ? round($duration, 2) : null,
                'distance_nm' => $distance,
                'average_speed_knots' => $speedHours && $distance ? round($distance / $speedHours, 2) : null,
                'total_mfo' => $this->sum($row, ['M/E MFO CONSUMPTION AT SEA', 'M/E MFO CONSUMPTION AT MANEUVERING', 'A/E MFO CONSUMPTION AT SEA', 'A/E MFO CONSUMPTION AT MANEUVERING', 'BOILER MFO CONSUMPTION AT SEA', 'BOILER MFO CONSUMPTION AT MANEUVERING'])
                    + $this->sum($departurePayload, ['M/E MFO CONSUMPTION AT MANEUVERING', 'A/E MFO CONSUMPTION AT MANEUVERING', 'BOILER MFO CONSUMPTION AT MANEUVERING']),
                'total_hsd' => $this->sum($row, ['M/E HSD CONSUMPTION AT SEA', 'A/E HSD CONSUMPTION AT SEA', 'A/E HSD CONSUMPTION AT MANEUVERING', 'BOILER HSD CONSUMPTION AT SEA', 'BOILER HSD CONSUMPTION AT MANEUVERING'])
                    + $this->sum($departurePayload, ['M/E HSD CONSUMPTION AT MANEUVERING', 'A/E HSD CONSUMPTION AT MANEUVERING']),
                'rob_mfo' => $this->number($this->value($row, 'ROB MFO', 'rob_mfo')),
                'rob_hsd' => $this->number($this->value($row, 'ROB HSD', 'rob_hsd')),
                'source' => 'api',
                'arrival_payload' => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'departure_payload' => $departure?->payload,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            foreach (self::ARRIVAL_FIELDS as $column => [$field]) {
                if (in_array($column, ['remarks', 'remarks_duration', 'voyage_no'], true)) {
                    $record[$column] = $this->textValue($this->value($row, $field)) ?: null;

                    continue;
                }
                $record[$column] = $this->number($this->value($row, $field));
            }

            foreach (self::DEPARTURE_FIELDS as $column => [$field]) {
                $value = $this->value($departurePayload, $field);
                $record[$column] = $column === 'voyage_no'
                    ? ($this->textValue($value) ?: null)
                    : (($this->number($value) ?? 0) + (float) ($record[$column] ?? 0));
            }

            $voyageNo = $this->voyageNumber->parse($record['voyage_no'] ?? null, $departureAt ?? $arrivalAt);
            $record['voyage_seq'] = $voyageNo['seq'];
            $record['voyage_year'] = $voyageNo['year'];
            $record['pairing_status'] = $assignment['status'] ?? IntervalVoyageMatcher::UNASSIGNED;
            $record['pairing_note'] = $assignment['note'] ?? 'Belum ada laporan keberangkatan yang bisa dipasangkan.';

            $records[] = $record;
        }

        $new = $updated = $unchanged = 0;
        if ($records !== []) {
            $keys = array_column($records, 'source_key');
            $existingRows = DB::table('voyages')->whereIn('source_key', $keys)
                ->pluck('arrival_payload', 'source_key')->all();
            foreach ($records as $record) {
                if (! array_key_exists($record['source_key'], $existingRows)) {
                    $new++;
                } elseif ($this->payloadChanged($existingRows[$record['source_key']], $record['arrival_payload'])) {
                    $updated++;
                } else {
                    $unchanged++;
                }
            }
            DB::table('voyages')->upsert($records, ['source_key'], array_merge([
                'departure_at', 'duration_hours', 'distance_nm', 'average_speed_knots', 'total_mfo',
                'total_hsd', 'rob_mfo', 'rob_hsd', 'arrival_payload', 'departure_payload', 'updated_at',
                'pairing_status', 'pairing_note', 'voyage_seq', 'voyage_year',
            ], array_keys(self::ARRIVAL_FIELDS), array_keys(self::DEPARTURE_FIELDS)));
        }

        return ['stored' => count($records), 'skipped' => $skipped, 'new' => $new,
            'updated' => $updated, 'unchanged' => $unchanged];
    }

    /**
     * Saring nilai yang tidak mungkin terjadi secara fisik. Inioformasi dari
     * API, jadi bukan error parsing — lebih aman dilewati daripada dipakai
     * menghitung L/NM dan membuat seluruh rata-rata armada menyimpang.
     */
    private function passesGuard(Carbon $arrivalAt, ?float $distance): bool
    {
        if ($arrivalAt->gt(today('Asia/Jakarta')->endOfDay())) {
            return false;
        }
        if ($arrivalAt->lt(Carbon::parse('2015-01-01', 'Asia/Jakarta'))) {
            return false;
        }
        if ($distance !== null && ($distance <= 0 || $distance > 5000)) {
            return false;
        }

        return true;
    }

    private function value(array $row, string ...$names): mixed
    {
        $normalized = array_change_key_case($row, CASE_LOWER);

        foreach ($names as $name) {
            $key = strtolower($name);
            if (array_key_exists($key, $normalized)) {
                return $normalized[$key];
            }
        }

        return null;
    }

    private function date(mixed $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        foreach (['d-m-Y H:i', 'd/m/Y H:i', 'Y-m-d H:i:s', 'Y-m-d'] as $format) {
            try {
                return Carbon::createFromFormat($format, trim((string) $value), 'Asia/Jakarta');
            } catch (Throwable) {
            }
        }

        try {
            return Carbon::parse((string) $value, 'Asia/Jakarta');
        } catch (Throwable) {
            return null;
        }
    }

    private function text(mixed $value): string
    {
        return strtoupper(trim((string) $value));
    }

    private function textValue(mixed $value): string
    {
        return trim((string) $value);
    }

    private function port(mixed $value): string
    {
        return match (preg_replace('/\s+/', ' ', $this->text($value)) ?: '') {
            'MAKASAR' => 'MAKASSAR',
            'BAU BAU' => 'BAUBAU',
            'KUALATANJUNG' => 'KUALA TANJUNG',
            default => preg_replace('/\s+/', ' ', $this->text($value)) ?: '',
        };
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        // Pemisah terakhir menang: '1.508,3' (ID) dan '1,508.3' (US) → 1508.3.
        $value = trim((string) $value);
        $lastComma = strrpos($value, ',');
        $lastDot = strrpos($value, '.');
        if ($lastComma !== false && ($lastDot === false || $lastComma > $lastDot)) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } else {
            $value = str_replace(',', '', $value);
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function sum(array $row, array $keys): float
    {
        return array_sum(array_map(fn ($key) => $this->number($this->value($row, $key)) ?? 0, $keys));
    }
}
