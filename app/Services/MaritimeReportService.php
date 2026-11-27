<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MaritimeReportService
{
    public function __construct(private VoyageValidity $validity) {}

    /**
     * Bahan halaman Pemeriksaan data dan penanda di Data sumber: laporan tiba
     * yang belum lengkap beserta alasannya. Pemeriksaan At Sea ada di AtSeaAssessment.
     */
    public function analyze(array $filters = []): array
    {
        $end = Carbon::parse($filters['end_date'] ?? today('Asia/Jakarta')->toDateString())->endOfDay();
        $start = Carbon::parse($filters['start_date'] ?? $end->copy()->subMonthsNoOverflow(6)->addDay()->toDateString())->startOfDay();
        $specs = $this->shipParticulars();
        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
        $catalog = DB::table('voyages')->select('vessel_id')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->union(DB::table('vessel_consumption_daily')->select('vessel_id')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS))
            ->union(DB::table('vessels')->select('vessel_id')->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS))
            ->orderBy('vessel_id')->pluck('vessel_id')
            ->map(fn ($id) => ['id' => $id, 'name' => $names[$id] ?? $specs[$id]['name'] ?? $id])->all();
        $vesselId = MaritimeNames::vessel($filters['vessel_id'] ?? '') ?: null;
        if ($vesselId !== null && ! in_array($vesselId, array_column($catalog, 'id'), true)) {
            throw ValidationException::withMessages(['vessel_id' => 'Kapal yang dipilih tidak ditemukan. Pilih kapal dari daftar.']);
        }

        $quality = ['future_arrival' => 0, 'missing_departure' => 0, 'unmeasured_time' => 0, 'unreadable_port' => 0,
            'invalid_speed' => 0, 'suspect_rob_copy' => 0, 'zero_fuel' => 0];
        $anomalies = [];
        $sources = [];
        $rows = DB::table('voyages')->whereBetween('arrival_at', [$start, $end])
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->when($vesselId, fn ($query) => $query->where('vessel_id', $vesselId))->orderBy('arrival_at')->get();
        foreach ($rows as $row) {
            $reason = $this->validity->reason($row);
            if ($reason === null) {
                $sources[$row->source] = ($sources[$row->source] ?? 0) + 1;

                continue;
            }
            $quality[match ($reason['code']) {
                'kedatangan_di_masa_depan' => 'future_arrival',
                'jarak_kosong', 'kecepatan_tidak_masuk_akal' => 'invalid_speed',
                'bahan_bakar_nol' => 'zero_fuel',
                'konsumsi_sama_rob' => 'suspect_rob_copy',
                'waktu_belum_terukur' => 'unmeasured_time',
                'pelabuhan_belum_terbaca' => 'unreadable_port',
                default => 'missing_departure',
            }]++;
            $measured = $row->departure_at && $row->arrival_at && $this->validity->hasReportedEventTimes($row);
            $hours = $measured ? (strtotime((string) $row->arrival_at) - strtotime((string) $row->departure_at)) / 3600 : null;
            $anomalies[] = $this->anomaly($row, $reason['label'],
                $reason['label'].'. Laporan tiba ini belum lengkap menurut aturan pemeriksaan.',
                $hours > 0 ? (float) $row->distance_nm / $hours : null, $hours);
        }

        return ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'vessel_id' => $vesselId,
            'vessels' => $catalog, 'source_counts' => $sources, 'quality' => $quality, 'anomalies' => $anomalies];
    }

    public function voyageDetail(int $id): ?array
    {
        $row = DB::table('voyages')->where('id', $id)
            ->whereNotIn('vessel_id', MaritimeNames::EXCLUDED_VESSELS)
            ->first();
        if (! $row) {
            return null;
        }
        $departure = $row->departure_at ? Carbon::parse($row->departure_at) : null;
        $arrival = $row->arrival_at ? Carbon::parse($row->arrival_at) : null;
        $futureArrival = (bool) ($arrival && $arrival->gt(now()));
        $verified = (bool) ($row->departure_payload && $departure && $arrival
            && $arrival->gt($departure) && ! $futureArrival && $this->validity->hasReportedEventTimes($row));
        $hours = $verified ? $departure->diffInMinutes($arrival) / 60 : null;
        $distance = (float) $row->distance_nm;
        $speed = $verified && $hours > 0 ? $distance / $hours : null;
        $arrivalPayload = json_decode($row->arrival_payload ?? '', true);
        $departurePayload = json_decode($row->departure_payload ?? '', true);
        $engine = $this->engineFuelTotal($arrivalPayload, $departurePayload);
        $daily = [];
        if ($departure && $arrival) {
            $daily = DB::table('vessel_consumption_daily')->where('vessel_id', $row->vessel_id)
                ->whereBetween('report_date', [$departure->toDateString(), $arrival->toDateString()])
                ->orderBy('report_date')->orderBy('session_type')->get()->all();
        }
        $names = DB::table('vessels')->pluck('vessel_name', 'vessel_id')->all();
        $specs = $this->shipParticulars();

        return [
            'voyage' => $row, 'verified' => $verified, 'future_arrival' => $futureArrival,
            'reported_duration_hours' => is_array($arrivalPayload)
                ? $this->parseDecimal($arrivalPayload['DURATION AT SEA (HOURS)'] ?? null)
                : null,
            'vessel_name' => $names[$row->vessel_id] ?? $specs[$row->vessel_id]['name'] ?? $row->vessel_id,
            'hours' => $hours === null ? null : round($hours, 1),
            'speed_knots' => $speed === null ? null : round($speed, 1),
            'engine' => $engine,
            'arrival_payload' => is_array($arrivalPayload) ? $arrivalPayload : [],
            'departure_payload' => is_array($departurePayload) ? $departurePayload : [],
            'daily' => $daily,
        ];
    }

    private function anomaly(object $row, string $type, string $reason, ?float $speed = null, ?float $hours = null): array
    {
        return [
            'id' => $row->id, 'type' => $type, 'source' => $row->source ?? 'tidak tercatat', 'vessel' => $row->vessel_id,
            'route' => $row->departure_port.' → '.$row->destination,
            'departure' => $row->departure_at, 'arrival' => $row->arrival_at,
            'distance_nm' => $row->distance_nm, 'hours' => $hours, 'speed' => $speed,
            'reason' => $reason,
        ];
    }

    public function engineFuel(array $payload): array
    {
        // Kunci persis mengikuti importer (ImportBunkerExcel + SummaryReportService);
        // angka mengikuti number(): pemisah terakhir menang ('1.508,3' maupun '1,508.3' → 1508.3).
        $num = fn ($key) => $this->parseDecimal($payload[$key] ?? null) ?? 0.0;
        $sum = fn (array $keys) => round(array_sum(array_map($num, $keys)), 2);

        return [
            'me' => $sum(['M/E MFO CONSUMPTION AT SEA', 'M/E MFO CONSUMPTION AT MANEUVERING',
                'M/E HSD CONSUMPTION AT SEA', 'M/E HSD CONSUMPTION AT MANEUVERING']),
            'ae' => $sum(['A/E MFO CONSUMPTION AT SEA', 'A/E MFO CONSUMPTION AT MANEUVERING',
                'A/E HSD CONSUMPTION AT SEA', 'A/E HSD CONSUMPTION AT MANEUVERING']),
            'other' => $sum(['BOILER MFO CONSUMPTION AT SEA', 'BOILER MFO CONSUMPTION AT MANEUVERING',
                'BOILER HSD CONSUMPTION AT SEA', 'BOILER HSD CONSUMPTION AT MANEUVERING']),
        ];
    }

    private function parseDecimal(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return (float) $value;
        }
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

    public function engineFuelTotal(mixed ...$payloads): array
    {
        $total = ['me' => 0.0, 'ae' => 0.0, 'other' => 0.0];
        foreach ($payloads as $payload) {
            if (! is_array($payload)) {
                continue;
            }
            $engines = $this->engineFuel($payload);
            $total['me'] += $engines['me'];
            $total['ae'] += $engines['ae'];
            $total['other'] += $engines['other'];
        }

        return ['me' => round($total['me'], 2), 'ae' => round($total['ae'], 2), 'other' => round($total['other'], 2)];
    }

    private function shipParticulars(): array
    {
        $path = base_path('ship-particular.csv');
        if (! is_file($path) || ! ($handle = fopen($path, 'r'))) {
            return [];
        }
        $headers = fgetcsv($handle);
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        $ships = [];
        while (($values = fgetcsv($handle)) !== false) {
            if (count($values) !== count($headers)) {
                continue;
            }
            $row = array_combine($headers, $values);
            if (! $row || ! $row['vesselid']) {
                continue;
            }
            $power = strtoupper(str_replace(',', '', $row['vcmainpower'] ?? ''));
            $powerKw = (float) preg_replace('/[^0-9.]/', '', $power);
            if (str_contains($power, 'PS')) {
                $powerKw *= 0.7355;
            } elseif (str_contains($power, 'HP')) {
                $powerKw *= 0.7457;
            }
            $ships[strtoupper(trim($row['vesselid']))] = [
                'name' => $row['vesselname'], 'type' => $row['vesseltypeid'],
                'gt' => (float) $row['dblgrosstonnage'], 'power_kw' => round($powerKw),
            ];
        }
        fclose($handle);

        return $ships;
    }
}
