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
        'ae_hsd_at_manoeuvring' => ['A/E HSD CONSUMPTION AT MANEUVERING'],
        'boiler_mfo_at_manoeuvring' => ['BOILER MFO CONSUMPTION AT MANEUVERING'],
        'boiler_hsd_at_manoeuvring' => ['BOILER HSD CONSUMPTION AT MANEUVERING'],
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
        'ae_mfo_at_manoeuvring' => ['A/E MFO CONSUMPTION AT MANEUVERING'],
        'ae_hsd_at_manoeuvring' => ['A/E HSD CONSUMPTION AT MANEUVERING'],
        'boiler_mfo_at_manoeuvring' => ['BOILER MFO CONSUMPTION AT MANEUVERING'],
        'boiler_hsd_at_manoeuvring' => ['BOILER HSD CONSUMPTION AT MANEUVERING'],
        'voyage_no' => ['VOYAGE'],
    ];

    private const UPSERT_CHUNK = 1000;

    public function __construct(
        private IntervalVoyageMatcher $matcher,
        private VoyageNumber $voyageNumber,
        private VoyageValidity $validity,
    ) {}

    public function syncForDate(Carbon $date): array
    {
        $departures = $this->fetch($date, $date, (int) config('services.bunker_api.noon_departure_id', 12));
        $arrivals = $this->fetch($date, $date, (int) config('services.bunker_api.noon_arrival_id', 13));
        $depResult = $this->ingestDocument($departures, (int) config('services.bunker_api.noon_departure_id', 12));
        $stored = $this->ingestDocument($arrivals, (int) config('services.bunker_api.noon_arrival_id', 13));
        $stored['stored'] = $stored['new'] + $stored['updated'] + $stored['unchanged'];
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
        if (! in_array($reportId, [
            (int) config('services.bunker_api.noon_arrival_id', 13),
            (int) config('services.bunker_api.noon_departure_id', 12),
        ], true)) {
            throw new RuntimeException('Jenis noon report tidak dikenal.');
        }

        return DB::transaction(function () use ($rows, $reportId) {
            $result = $reportId === (int) config('services.bunker_api.noon_arrival_id', 13)
                ? $this->storeArrivals($rows)
                : $this->storeDepartures($rows);

            return ['fetched' => count($rows), 'new' => $result['new'], 'updated' => $result['updated'],
                'unchanged' => $result['unchanged'], 'skipped' => $result['skipped'] ?? 0];
        }, 3);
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

        $data = $response->json('data');
        if (! $response->successful() || ! is_array($data) || ! array_is_list($data)) {
            throw new RuntimeException("Gagal mengambil summary report {$reportId}.");
        }

        return Eav::pivot($data);
    }

    /**
     * @return array{stored: int, new: int}
     */
    private function storeDepartures(array $rows): array
    {
        $now = now()->toDateTimeString();
        $records = [];
        $skipped = 0;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                $skipped++;

                continue;
            }
            $vessel = $this->text($this->value($row, 'vesselid'));
            $destination = $this->port($this->value($row, 'DESTINATION'));
            $departedAt = $this->parseSourceDate($this->value($row, 'FULL AWAY', 'DATE', 'tanggal'));

            if ($vessel === '' || $destination === '' || ! $departedAt) {
                $skipped++;

                continue;
            }

            $records[] = [
                'source_key' => hash('sha256', "{$vessel}|{$destination}|{$departedAt->toIso8601String()}"),
                'vessel_id' => $vessel,
                'destination' => $destination,
                'departed_at' => $departedAt->toDateTimeString(),
                'payload' => $this->sourcePayload($row, 'FULL AWAY', 'DATE'),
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
            $this->rebuildPairings(array_unique(array_column($records, 'vessel_id')));
        }

        return ['stored' => count($records), 'new' => $new, 'updated' => $updated, 'unchanged' => $unchanged,
            'skipped' => $skipped];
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
            if (! is_array($row)) {
                $skipped++;

                continue;
            }
            $vessel = $this->text($this->value($row, 'vesselid'));
            $origin = $this->port($this->value($row, 'DEPARTURE PORT', 'departure'));
            $destination = $this->port($this->value($row, 'DESTINATION'));
            $arrivalAt = $this->parseSourceDate($this->value($row, 'ARRIVAL DATE', 'DATE', 'tanggal'));

            if ($vessel === '' || $origin === '' || $destination === '' || ! $arrivalAt) {
                $skipped++;

                continue;
            }

            $distance = $this->number($this->value($row, 'TOTAL STEAM. DIST.', 'steam_dist'));
            $prepared[] = ['index' => $index, 'row' => $row, 'vessel' => $vessel,
                'origin' => $origin, 'destination' => $destination, 'arrivalAt' => $arrivalAt,
                'distance' => $distance];
        }

        if ($prepared === []) {
            return ['stored' => 0, 'skipped' => $skipped, 'new' => 0, 'updated' => 0, 'unchanged' => 0];
        }

        foreach ($prepared as $item) {
            $row = $item['row'];
            $vessel = $item['vessel'];
            $origin = $item['origin'];
            $destination = $item['destination'];
            $arrivalAt = $item['arrivalAt'];
            $distance = $item['distance'];

            $record = [
                'source_key' => hash('sha256', "{$vessel}|{$origin}|{$destination}|{$arrivalAt->toIso8601String()}"),
                'vessel_id' => $vessel,
                'departure_port' => $origin,
                'destination' => $destination,
                'arrival_at' => $arrivalAt->toDateTimeString(),
                'distance_nm' => $distance,
                'rob_mfo' => $this->number($this->value($row, 'ROB MFO', 'rob_mfo')),
                'rob_hsd' => $this->number($this->value($row, 'ROB HSD', 'rob_hsd')),
                'source' => 'api',
                'arrival_payload' => $this->sourcePayload($row, 'ARRIVAL DATE', 'DATE'),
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

            $records[] = array_merge($record, $this->pairedFields((object) $record, [
                'departure' => null, 'hours' => null,
                'status' => IntervalVoyageMatcher::UNASSIGNED,
                'note' => 'Belum ada laporan keberangkatan yang bisa dipasangkan.',
            ]));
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
            $updateColumns = array_merge([
                'departure_at', 'duration_hours', 'distance_nm', 'average_speed_knots', 'total_mfo',
                'total_hsd', 'rob_mfo', 'rob_hsd', 'arrival_payload', 'departure_payload', 'updated_at',
                'pairing_status', 'pairing_note', 'voyage_seq', 'voyage_year', 'source',
            ], array_keys(self::ARRIVAL_FIELDS), array_keys(self::DEPARTURE_FIELDS));
            foreach (array_chunk($records, self::UPSERT_CHUNK) as $chunk) {
                DB::table('voyages')->upsert($chunk, ['source_key'], $updateColumns);
            }
            $this->rebuildPairings(array_unique(array_column($records, 'vessel_id')));
        }

        return ['stored' => count($records), 'skipped' => $skipped, 'new' => $new,
            'updated' => $updated, 'unchanged' => $unchanged];
    }

    /**
     * Pair against the complete stored timeline, not just the latest API batch.
     * Only changed derived fields are written. All ingestion/rebuild paths use
     * this calculation so late reports and revisions cannot leave stale fuel.
     *
     * @return array{updated: int, counts: array<string, int>}
     */
    public function rebuildPairings(?array $vessels = null): array
    {
        return DB::transaction(function () use ($vessels) {
            $departureQuery = DB::table('voyage_departure_reports')->whereNotNull('departed_at');
            $voyageQuery = DB::table('voyages')->whereNotNull('arrival_at');
            if ($vessels !== null) {
                $departureQuery->whereIn('vessel_id', $vessels);
                $voyageQuery->whereIn('vessel_id', $vessels);
            }
            $departures = $departureQuery->orderBy('vessel_id')->orderBy('departed_at')->lockForUpdate()->get();
            $voyages = $voyageQuery->orderBy('vessel_id')->orderBy('arrival_at')->lockForUpdate()->get();
            $assignments = $this->matcher->match($departures->all(), $voyages->all());
            $counts = [];
            $updated = 0;
            foreach ($voyages as $voyage) {
                $assignment = $assignments[$voyage->id];
                $counts[$assignment['status']] = ($counts[$assignment['status']] ?? 0) + 1;
                $fields = $this->pairedFields($voyage, $assignment);
                $changed = array_filter($fields, function ($value, $column) use ($voyage) {
                    $current = $voyage->{$column};
                    if ($current === null || $value === null) {
                        return $current !== $value;
                    }

                    return $column === 'departure_payload'
                        ? $this->payloadChanged($current, $value)
                        : $current != $value;
                }, ARRAY_FILTER_USE_BOTH);
                if ($changed !== []) {
                    DB::table('voyages')->where('id', $voyage->id)
                        ->update($changed + ['updated_at' => now()->toDateTimeString()]);
                    $updated++;
                }
            }

            return ['updated' => $updated, 'counts' => $counts];
        }, 3);
    }

    private function pairedFields(object $voyage, array $assignment): array
    {
        $departure = $assignment['departure'];
        $arrivalPayload = json_decode((string) $voyage->arrival_payload, true) ?: [];
        $departurePayload = $departure ? (json_decode((string) $departure->payload, true) ?: []) : [];
        $speedRow = (object) [
            'departure_at' => $departure?->departed_at, 'arrival_at' => $voyage->arrival_at,
            'distance_nm' => $voyage->distance_nm, 'at_sea_hours' => $voyage->at_sea_hours,
            'arrival_payload' => $voyage->arrival_payload, 'departure_payload' => $departure?->payload,
        ];
        $speed = $this->validity->speedKnots($speedRow);
        $no = $this->textValue($this->value($departurePayload, 'VOYAGE')) ?: null;
        $parsed = $this->voyageNumber->parse($no, Carbon::parse($departure?->departed_at ?? $voyage->arrival_at));
        $fields = [
            'departure_at' => $departure?->departed_at,
            'departure_payload' => $departure?->payload,
            'duration_hours' => $assignment['hours'] !== null && $this->validity->hasReportedEventTimes($speedRow)
                ? round($assignment['hours'], 2) : null,
            'average_speed_knots' => $speed !== null ? round($speed, 2) : null,
            'pairing_status' => $assignment['status'], 'pairing_note' => $assignment['note'],
            'voyage_no' => $no, 'voyage_seq' => $parsed['seq'], 'voyage_year' => $parsed['year'],
        ];
        // Legacy hand-entered rows without source fields cannot be reconstructed.
        if ($arrivalPayload === []) {
            return $fields;
        }
        foreach (['MFO', 'HSD'] as $fuel) {
            $arrivalKeys = $departureKeys = [];
            foreach (['M/E', 'A/E', 'BOILER'] as $engine) {
                $arrivalKeys[] = "{$engine} {$fuel} CONSUMPTION AT SEA";
                $arrivalKeys[] = $departureKeys[] = "{$engine} {$fuel} CONSUMPTION AT MANEUVERING";
            }
            $fields['total_'.strtolower($fuel)] = $this->sum($arrivalPayload, $arrivalKeys)
                + $this->sum($departurePayload, $departureKeys);
        }
        foreach (self::DEPARTURE_FIELDS as $column => [$field]) {
            if ($column !== 'voyage_no') {
                $fields[$column] = ($this->number($this->value($arrivalPayload, $field)) ?? 0)
                    + ($this->number($this->value($departurePayload, $field)) ?? 0);
            }
        }

        return $fields;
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

    private function sourcePayload(array $row, string ...$timeFields): string
    {
        $event = $this->value($row, ...$timeFields);
        $dateOnly = preg_match('/^(?:\d{4}-\d{2}-\d{2}|\d{1,2}[-\/]\d{1,2}[-\/]\d{4})$/D', trim((string) $event));
        if ($event === null || $dateOnly) {
            $row['_event_time_unmeasured'] = true;
            $row['_event_time_basis'] = $event === null ? 'submission_timestamp' : 'date_only';
        }

        return json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function parseSourceDate(mixed $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        $raw = trim((string) $value);
        $raw = preg_replace_callback('/\b(\d{1,2})\s*:\s*(\d{1,2})(?=\s|$)/',
            fn ($match) => sprintf('%02d:%02d', $match[1], $match[2]), $raw);
        foreach (['d-m-Y H:i:s', 'd-m-Y H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'Y-m-d H:i:s', 'Y-m-d', 'd-m-Y', 'd/m/Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $raw, 'Asia/Jakarta');
                $errors = Carbon::getLastErrors();

                return $errors && ($errors['warning_count'] || $errors['error_count']) ? null : $date;
            } catch (Throwable) {
            }
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?$/D', $raw)) {
            return null;
        }
        try {
            $date = Carbon::parse($raw, 'Asia/Jakarta');
            $errors = Carbon::getLastErrors();

            return $errors && ($errors['warning_count'] || $errors['error_count']) ? null : $date->setTimezone('Asia/Jakarta');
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
        return MaritimeNames::port($value);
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
