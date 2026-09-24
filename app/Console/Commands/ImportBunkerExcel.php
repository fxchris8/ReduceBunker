<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use App\Services\VoyageMatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

class ImportBunkerExcel extends Command
{
    protected $signature = 'bunker:import-excel
        {--arrival=summary_report_ALL_FIELDS_Arrival.xlsx}
        {--departure=summary_report_ALL_FIELDS_departure.xlsx}
        {--consumption=vessel_consumption_20260918_140657.xlsx}
        {--voyages-only : Refresh only Arrival voyages and their matched Departure}
        {--departures-only : Import only Departure reports for Maritime Analysis}';

    protected $description = 'Import sample Arrival, Departure, At Sea, and In Port reports';

    public function handle(): int
    {
        ini_set('memory_limit', '512M');

        try {
            $departurePath = $this->resolvePath((string) $this->option('departure'));
            $departures = $this->departureIndex($this->rows($departurePath));
            if ($this->option('departures-only')) {
                $this->info('Imported '.$this->importDepartureReports($departures).' Departure reports.');

                return self::SUCCESS;
            }

            $arrivalPath = $this->resolvePath((string) $this->option('arrival'));
            $voyageCount = $this->importVoyages($this->rows($arrivalPath), $departures);
            if ($this->option('voyages-only')) {
                $this->info("Refreshed {$voyageCount} Arrival voyages without changing daily reports.");

                return self::SUCCESS;
            }

            $consumptionPath = $this->resolvePath((string) $this->option('consumption'));
            $dailyCount = $this->importDailyConsumption($consumptionPath);
            $departureCount = $this->importDepartureReports($departures);

            $this->info("Imported {$voyageCount} voyages, {$dailyCount} daily condition reports, and {$departureCount} Departure reports.");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function resolvePath(string $path): string
    {
        $resolved = str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path)
            ? $path
            : base_path($path);

        if (! is_file($resolved)) {
            throw new \RuntimeException("Excel file not found: {$resolved}");
        }

        return $resolved;
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $path, ?string $sheetName = null): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $workbook = $reader->load($path);
        $sheet = $sheetName ? $workbook->getSheetByName($sheetName) : $workbook->getActiveSheet();

        if (! $sheet) {
            throw new \RuntimeException("Sheet {$sheetName} not found in {$path}");
        }

        $values = $sheet->toArray(null, true, true, false);
        $workbook->disconnectWorksheets();
        $headers = array_map(fn ($value) => trim((string) $value), array_shift($values) ?? []);

        return array_values(array_filter(array_map(function (array $row) use ($headers): array {
            $row = array_pad($row, count($headers), null);

            return array_combine($headers, array_slice($row, 0, count($headers))) ?: [];
        }, $values), fn (array $row) => collect($row)->contains(fn ($value) => $value !== null && $value !== '')));
    }

    /** @return array<string, array<string, array<int, array<string, mixed>>>> */
    private function departureIndex(array $rows): array
    {
        $index = [];

        foreach ($rows as $row) {
            $vessel = $this->text($row['vesselid'] ?? null);
            $destination = $this->port($row['DESTINATION'] ?? null);
            $departedAt = $this->date($row['FULL AWAY'] ?? $row['DATE'] ?? null);

            if ($vessel === '' || $destination === '' || ! $departedAt) {
                continue;
            }

            $row['_departure_at'] = $departedAt;
            $index[$vessel][$destination][] = $row;
        }

        foreach ($index as &$destinations) {
            foreach ($destinations as &$reports) {
                usort($reports, fn (array $a, array $b) => $a['_departure_at'] <=> $b['_departure_at']);
            }
        }

        return $index;
    }

    private function importDepartureReports(array $departures): int
    {
        $now = now()->toDateTimeString();
        $records = [];
        foreach ($departures as $vessel => $destinations) {
            foreach ($destinations as $destination => $reports) {
                foreach ($reports as $report) {
                    $departedAt = $report['_departure_at'];
                    $sourceKey = hash('sha256', "{$vessel}|{$destination}|{$departedAt->toIso8601String()}");
                    $records[$sourceKey] = [
                        'source_key' => $sourceKey,
                        'vessel_id' => $vessel,
                        'destination' => $destination,
                        'departed_at' => $departedAt->toDateTimeString(),
                        'payload' => json_encode($this->withoutInternalKeys($report), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }
        foreach (array_chunk(array_values($records), 500) as $chunk) {
            DB::table('voyage_departure_reports')->upsert($chunk, ['source_key'], ['payload', 'updated_at']);
        }

        return count($records);
    }

    private function importVoyages(array $arrivals, array $departures): int
    {
        $now = now()->toDateTimeString();
        $records = [];

        foreach ($arrivals as $index => $arrival) {
            $vessel = $this->text($arrival['vesselid'] ?? null);
            $origin = $this->port($arrival['DEPARTURE PORT'] ?? null);
            $destination = $this->port($arrival['DESTINATION'] ?? null);
            $arrivalAt = $this->date($arrival['ARRIVAL DATE'] ?? null);

            if ($vessel === '' || $origin === '' || $destination === '') {
                continue;
            }

            $prepared[] = ['index' => $index, 'arrival' => $arrival, 'vessel' => $vessel,
                'origin' => $origin, 'destination' => $destination, 'arrivalAt' => $arrivalAt];
        }

        $matched = [];
        foreach (collect($prepared)->groupBy(fn ($item) => $item['vessel'].'|'.$item['destination']) as $groupKey => $group) {
            [$vessel, $destination] = explode('|', $groupKey, 2);
            $candidates = $departures[$vessel][$destination] ?? [];
            $depItems = [];
            foreach ($candidates as $di => $candidate) {
                $depItems[] = ['key' => (string) $di, 'at' => $candidate['_departure_at']];
            }
            $arrItems = [];
            foreach ($group as $item) {
                if ($item['arrivalAt']) {
                    $arrItems[] = ['key' => (string) $item['index'], 'at' => $item['arrivalAt']];
                }
            }
            foreach (VoyageMatcher::matchExclusive($depItems, $arrItems) as $arrivalKey => $depKey) {
                if ($depKey !== null) {
                    $matched[$arrivalKey] = $candidates[(int) $depKey];
                }
            }
        }

        foreach ($prepared as $item) {
            $arrival = $item['arrival'];
            $vessel = $item['vessel'];
            $origin = $item['origin'];
            $destination = $item['destination'];
            $arrivalAt = $item['arrivalAt'];

            $departure = $matched[(string) $item['index']] ?? null;
            $departureAt = $departure['_departure_at'] ?? null;
            $duration = $departureAt && $arrivalAt ? $departureAt->diffInMinutes($arrivalAt) / 60 : null;
            $distance = $this->number($arrival['TOTAL STEAM. DIST.'] ?? null);
            $speed = $duration && $duration > 0 && $distance ? $distance / $duration : null;

            $totalMfo = $this->sum($arrival, [
                'M/E MFO CONSUMPTION AT SEA', 'M/E MFO CONSUMPTION AT MANEUVERING',
                'A/E MFO CONSUMPTION AT SEA', 'A/E MFO CONSUMPTION AT MANEUVERING',
                'BOILER MFO CONSUMPTION AT SEA', 'BOILER MFO CONSUMPTION AT MANEUVERING',
            ]) + $this->sum($departure, [
                'M/E MFO CONSUMPTION AT MANEUVERING', 'A/E MFO CONSUMPTION AT MANEUVERING',
                'BOILER MFO CONSUMPTION AT MANEUVERING',
            ]);
            $totalHsd = $this->sum($arrival, [
                'M/E HSD CONSUMPTION AT SEA', 'A/E HSD CONSUMPTION AT SEA',
                'A/E HSD CONSUMPTION AT MANEUVERING', 'BOILER HSD CONSUMPTION AT SEA',
                'BOILER HSD CONSUMPTION AT MANEUVERING',
            ]) + $this->sum($departure, [
                'M/E HSD CONSUMPTION AT MANEUVERING', 'A/E HSD CONSUMPTION AT MANEUVERING',
            ]);

            $sourceTime = $arrivalAt?->toIso8601String() ?: (string) ($arrival['tanggal'] ?? '');
            $records[] = [
                'source_key' => hash('sha256', implode('|', [$vessel, $origin, $destination, $sourceTime])),
                'vessel_id' => $vessel,
                'departure_port' => $origin,
                'destination' => $destination,
                'departure_at' => $departureAt?->toDateTimeString(),
                'arrival_at' => $arrivalAt?->toDateTimeString(),
                'duration_hours' => $duration ? round($duration, 2) : null,
                'distance_nm' => $distance,
                'average_speed_knots' => $speed ? round($speed, 2) : null,
                'total_mfo' => round($totalMfo, 2),
                'total_hsd' => round($totalHsd, 2),
                'rob_mfo' => $this->number($arrival['ROB MFO'] ?? null),
                'rob_hsd' => $this->number($arrival['ROB HSD'] ?? null),
                'source' => 'excel',
                'arrival_payload' => json_encode($arrival, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'departure_payload' => $departure ? json_encode($this->withoutInternalKeys($departure), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($records, 500) as $chunk) {
            DB::table('voyages')->upsert($chunk, ['source_key'], [
                'departure_at', 'arrival_at', 'duration_hours', 'distance_nm', 'average_speed_knots',
                'total_mfo', 'total_hsd', 'rob_mfo', 'rob_hsd', 'arrival_payload',
                'departure_payload', 'updated_at',
            ]);
        }

        return count($records);
    }

    private function importDailyConsumption(string $path): int
    {
        $count = 0;
        $now = now()->toDateTimeString();

        foreach (['Port' => 'port', 'Sea' => 'sea'] as $sheet => $sessionType) {
            $records = [];

            foreach ($this->rows($path, $sheet) as $row) {
                $reportDate = $this->date($row['report_date'] ?? null);
                $vessel = $this->text($row['vessel_id'] ?? null);

                if (! $reportDate || $vessel === '') {
                    continue;
                }

                $steamTime = $this->number($row['steam_time'] ?? null) ?? 0;
                $steamDist = $this->number($row['steam_dist'] ?? null);
                $records[] = [
                    'report_date' => $reportDate->toDateString(),
                    'vessel_id' => $vessel,
                    'session_type' => $sessionType,
                    'me_mfo' => $this->number($row['me_mfo'] ?? null) ?? 0,
                    'me_hsd' => $this->number($row['me_hsd'] ?? null) ?? 0,
                    'ae_mfo' => $this->number($row['ae_mfo'] ?? null) ?? 0,
                    'ae_hsd' => $this->number($row['ae_hsd'] ?? null) ?? 0,
                    'boiler_hsd' => $this->number($row['boiler_hsd'] ?? null) ?? 0,
                    'boiler_mfo' => $this->number($row['boiler_mfo'] ?? null) ?? 0,
                    'genset_consum_hsd' => $this->number($row['genset_consum_hsd'] ?? null) ?? 0,
                    'deck_daily_work' => $row['deck_daily_work'] ?? null,
                    'engine_daily_work' => $row['engine_daily_work'] ?? null,
                    'remarks' => $row['remarks'] ?? null,
                    'steam_time' => $steamTime,
                    'steam_dist' => $steamDist,
                    'ship_speed' => $this->number($row['ship_speed'] ?? null) ?? $this->derivedSpeed($steamDist, $steamTime),
                    'position' => $row['position'] ?? null,
                    'duration_manuev' => $this->number($row['duration_manuev'] ?? null) ?? 0,
                    'ae_paralel_duration' => $this->number($row['ae_paralel_duration'] ?? null) ?? 0,
                    'raw_payload' => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                    'synced_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($records, 500) as $chunk) {
                DB::table('vessel_consumption_daily')->upsert($chunk, ['report_date', 'vessel_id', 'session_type'], [
                    'me_mfo', 'me_hsd', 'ae_mfo', 'ae_hsd', 'boiler_hsd', 'boiler_mfo',
                    'genset_consum_hsd', 'deck_daily_work', 'engine_daily_work', 'remarks',
                    'steam_time', 'steam_dist', 'ship_speed', 'position', 'duration_manuev',
                    'ae_paralel_duration', 'raw_payload', 'synced_at', 'updated_at',
                ]);
            }

            $count += count($records);
        }

        return $count;
    }

    private function date(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))
                ->timezone('Asia/Jakarta');
        }

        foreach (['d-m-Y H:i', 'd/m/Y H:i', 'd-m-Y', 'd/m/Y', 'Y-m-d H:i:s', 'Y-m-d'] as $format) {
            try {
                return Carbon::createFromFormat($format, trim((string) $value), 'Asia/Jakarta');
            } catch (Throwable) {
            }
        }

        try {
            return Carbon::parse((string) $value)->timezone('Asia/Jakarta');
        } catch (Throwable) {
            return null;
        }
    }

    private function text(mixed $value): string
    {
        return strtoupper(trim((string) $value));
    }

    private function port(mixed $value): string
    {
        $port = preg_replace('/\s+/', ' ', $this->text($value)) ?: '';

        return match ($port) {
            'MAKASAR' => 'MAKASSAR',
            'BAU BAU' => 'BAUBAU',
            'KUALATANJUNG' => 'KUALA TANJUNG',
            default => $port,
        };
    }

    // ponytail: fallback dist/time; API EAV yang kirim SHIP SPEED asli tetap menang
    private function derivedSpeed(?float $dist, ?float $time): ?float
    {
        if (! $dist || ! $time) {
            return null;
        }

        $speed = round($dist / $time, 2);

        return $speed >= 1 && $speed <= 40 ? $speed : null;
    }

    private function number(mixed $value): ?float    {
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

    private function sum(?array $row, array $keys): float
    {
        if (! $row) {
            return 0;
        }

        return array_sum(array_map(fn (string $key) => $this->number($row[$key] ?? null) ?? 0, $keys));
    }

    private function withoutInternalKeys(array $row): array
    {
        unset($row['_departure_at']);

        return $row;
    }
}
