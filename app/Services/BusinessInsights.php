<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;
use MathPHP\Statistics\Average;
use MathPHP\Statistics\Descriptive;

/**
 * Ringkasan bisnis dari keempat dokumen laporan maritim.
 * Semua angka memakai data yang sudah lolos validasi (voyage dengan jam
 * keberangkatan & kedatangan yang masuk akal; laporan harian yang ada).
 */
class BusinessInsights
{
    private const MAX_PORT_STAY_HOURS = 24 * 60;

    private const MIN_VOYAGES_FOR_EFFICIENCY = 5;

    public function __construct(private VoyageValidity $validity) {}

    /**
     * @param  string|null  $vesselId  Batasi ke satu kapal. Kalau halaman sedang
     *                                 menampilkan scope kapal, ringkasan tidak boleh
     *                                 diam-diam menampilkan angka seluruh armada.
     * @param  string|null  $routeKey  "asal|tujuan". Tanpa ini, memilih filter
     *                                 rute hanya mengubah tampilan, bukan angkanya.
     * @return array<string, mixed>
     */
    public function fleet(Carbon $start, Carbon $end, ?string $vesselId = null, ?string $routeKey = null): array
    {
        $route = $this->splitRoute($routeKey);
        $allVoyages = $this->validVoyages($start, $end, $vesselId);
        $voyages = $route ? $this->validVoyages($start, $end, $vesselId, $route) : $allVoyages;
        $previous = $this->validVoyages($start->copy()->subDays((int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1), $start->copy()->subDay(), $vesselId, $route);
        $portStays = $this->portStays($allVoyages, $route);

        return [
            'scope' => $this->scopeLabel($vesselId, $route),
            'headline' => $this->headline($voyages),
            'routes' => $this->routes($voyages),
            'vessel_routes' => $this->vesselRoutes($voyages),
            'ports' => $portStays,
            'fuel_split' => $this->fuelSplit($start, $end, $vesselId, $route),
            'efficiency' => $vesselId === null ? $this->efficiency($voyages) : [],
            'time_split' => $this->timeSplit($voyages, $this->portStayRows($allVoyages, $route)),
            'trend' => $this->trend($voyages, $previous),
            'advanced' => $this->advanced($voyages, $previous),
        ];
    }

    /** @return array{origin: string, destination: string}|null */
    private function splitRoute(?string $routeKey): ?array
    {
        if ($routeKey === null || ! str_contains($routeKey, '|')) {
            return null;
        }
        [$origin, $destination] = explode('|', $routeKey, 2);

        return ['origin' => MaritimeNames::port($origin), 'destination' => MaritimeNames::port($destination)];
    }

    /** @return array<string, string> */
    private function scopeLabel(?string $vesselId, ?array $route): array
    {
        if ($vesselId && $route) {
            return ['type' => 'vessel_route', 'vessel_id' => $vesselId,
                'text' => 'Kapal '.$vesselId.' pada rute '.$route['origin'].' → '.$route['destination']];
        }
        if ($vesselId) {
            return ['type' => 'vessel', 'vessel_id' => $vesselId, 'text' => 'Kapal '.$vesselId];
        }
        if ($route) {
            return ['type' => 'route', 'text' => 'Seluruh armada pada rute '.$route['origin'].' → '.$route['destination']];
        }

        return ['type' => 'fleet', 'text' => 'Seluruh armada'];
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function validVoyages(Carbon $start, Carbon $end, ?string $vesselId = null, ?array $route = null)
    {
        $query = DB::table('voyages as v')
            ->where('v.arrival_at', '>=', $start->copy()->startOfDay()->toDateTimeString())
            ->where('v.arrival_at', '<=', min($end->copy()->endOfDay(), now())->toDateTimeString())
            ->orderBy('v.vessel_id')->orderBy('v.arrival_at');

        if ($vesselId) {
            $query->where('v.vessel_id', $vesselId);
        }
        if ($route) {
            $query->where('v.departure_port', $route['origin'])->where('v.destination', $route['destination']);
        }

        return $this->validity->filter($query->get());
    }

    private function headline($voyages): array
    {
        $distance = (float) $voyages->sum('distance_nm');
        $fuel = (float) $voyages->sum(function ($row) {
            return (float) $row->total_mfo + (float) $row->total_hsd;
        });
        $atSea = 0.0;
        $speedHoursMissing = 0;
        foreach ($voyages as $row) {
            $hours = $this->validity->speedHours($row);
            if ($hours === null) {
                continue;
            }
            $atSea += $hours;
            $reported = (float) ($row->at_sea_hours ?? 0);
            $reportedSpeed = $reported > 0 ? (float) $row->distance_nm / $reported : 0;
            if ($reported <= 0 || $reportedSpeed < VoyageValidity::MIN_SPEED_KNOTS || $reportedSpeed > VoyageValidity::MAX_SPEED_KNOTS) {
                $speedHoursMissing++;
            }
        }
        $calendar = (float) $voyages->sum(function ($row) {
            return (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600;
        });
        $speedBasis = $speedHoursMissing === 0 ? 'jam_berlayar' : ($atSea > 0 ? 'campuran_kalender' : 'tidak_ada_waktu');

        return [
            'voyages' => $voyages->count(),
            'total_nm' => round($distance, 1),
            'avg_distance_nm' => $voyages->isNotEmpty() ? round($distance / $voyages->count(), 2) : null,
            'total_hours' => round($calendar, 1),
            'total_fuel_l' => round($fuel),
            'avg_l_per_nm' => $distance > 0 ? round($fuel / $distance, 2) : null,
            'avg_speed_knots' => $atSea > 0 ? round($distance / $atSea, 1) : null,
            'at_sea_hours' => round($atSea, 1),
            'speed_basis' => $speedBasis,
            'speed_fallback_legs' => $speedHoursMissing,
        ];
    }

    private function routes($voyages): array
    {
        return $voyages->groupBy(fn ($row) => $row->departure_port.'|'.$row->destination)
            ->map(function ($rows, $key) {
                [$origin, $destination] = explode('|', $key, 2);
                $stats = $this->aggregate($rows);

                return ['origin' => $origin, 'destination' => $destination, ...$stats];
            })
            ->sortByDesc('voyages')->values()->all();
    }

    private function vesselRoutes($voyages): array
    {
        return $voyages->groupBy(fn ($row) => $row->vessel_id.'|'.$row->departure_port.'|'.$row->destination)
            ->map(function ($rows, $key) {
                [$vesselId, $origin, $destination] = explode('|', $key, 3);
                $stats = $this->aggregate($rows);

                return ['vessel_id' => $vesselId, 'origin' => $origin, 'destination' => $destination, ...$stats];
            })
            ->filter(fn ($row) => $row['voyages'] > 0)
            ->sortByDesc('voyages')->values()->all();
    }

    /** @return array{voyages:int,total_nm:float,total_hours:float,avg_hours:float,min_hours:float,max_hours:float,avg_speed_knots:float,avg_l_per_nm:float,total_fuel_l:float} */
    private function aggregate($rows): array
    {
        $hours = $rows->map(fn ($row) => (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600)->all();
        $atSea = $rows->map(fn ($row) => $this->validity->speedHours($row) ?? 0)->all();
        $speedFallback = $rows->filter(function ($row) {
            $reported = (float) ($row->at_sea_hours ?? 0);
            $reportedSpeed = $reported > 0 ? (float) $row->distance_nm / $reported : 0;

            return $reported <= 0 || $reportedSpeed < VoyageValidity::MIN_SPEED_KNOTS
                || $reportedSpeed > VoyageValidity::MAX_SPEED_KNOTS;
        })->count();
        $atSeaTotal = array_sum($atSea);
        $nm = (float) $rows->sum('distance_nm');
        $fuel = (float) $rows->sum(fn ($row) => (float) $row->total_mfo + (float) $row->total_hsd);
        $totalHours = array_sum($hours);

        return [
            'voyages' => $rows->count(),
            'total_nm' => round($nm, 1),
            'total_hours' => round($totalHours, 1),
            'avg_hours' => round($totalHours / max(1, count($hours)), 1),
            'min_hours' => $hours ? round(min($hours), 1) : 0,
            'max_hours' => $hours ? round(max($hours), 1) : 0,
            'at_sea_hours' => round($atSeaTotal, 1),
            'speed_basis' => $speedFallback === 0 ? 'jam_berlayar' : 'campuran_kalender',
            'speed_fallback_legs' => $speedFallback,
            'avg_speed_knots' => $atSeaTotal > 0 ? round($nm / $atSeaTotal, 1) : null,
            'avg_l_per_nm' => $nm > 0 ? round($fuel / $nm, 2) : null,
            'total_fuel_l' => round($fuel),
        ];
    }

    /**
     * Lama di pelabuhan = antara tiba di satu pelabuhan dan berangkat lagi.
     * Ini waktu kalender (termasukMU, bongkar muat, menunggu) — bukan jam tambatan saja.
     */
    private function portStays($voyages, ?array $route = null): array
    {
        return collect($this->portStayRows($voyages, $route))->groupBy('port')->map(function ($rows, $port) {
            $total = $rows->sum('hours');
            $avg = $rows->avg('hours');

            return ['port' => $port, 'calls' => $rows->count(),
                'total_hours' => round($total, 1),
                'avg_hours' => round($avg, 1), 'avg_days' => round($avg / 24, 1),
                'max_hours' => round($rows->max('hours'), 1)];
        })->sortByDesc('calls')->values()->all();
    }

    private function portStayRows($voyages, ?array $route = null): array
    {
        $byVessel = $voyages->groupBy('vessel_id');
        $stays = [];
        foreach ($byVessel as $vesselRows) {
            $sorted = $vesselRows->sortBy('arrival_at')->values();
            for ($i = 0; $i < $sorted->count() - 1; $i++) {
                $arrival = $sorted[$i];
                $next = $sorted[$i + 1];
                if ($route && ($arrival->departure_port !== $route['origin'] || $arrival->destination !== $route['destination'])) {
                    continue;
                }
                $hours = (strtotime($next->departure_at) - strtotime($arrival->arrival_at)) / 3600;
                if ($arrival->destination === $next->departure_port && $hours > 0 && $hours <= self::MAX_PORT_STAY_HOURS) {
                    $stays[] = ['port' => $arrival->destination, 'hours' => $hours, 'vessel_id' => $arrival->vessel_id,
                        'arrival_id' => $arrival->id, 'next_id' => $next->id,
                        'arrival_at' => $arrival->arrival_at, 'next_departure_at' => $next->departure_at];
                }
            }
        }
        return $stays;
    }

    private function dailyQuery(Carbon $start, Carbon $end, ?string $vesselId, ?array $route)
    {
        $query = DB::table('vessel_consumption_daily as d')
            ->whereBetween('d.report_date', [$start->toDateString(), $end->toDateString()]);
        if ($vesselId) {
            $query->where('d.vessel_id', $vesselId);
        }
        if ($route) {
            $query->whereExists(function ($sub) use ($route) {
                $sub->selectRaw('1')->from('voyages as rv')
                    ->whereColumn('rv.vessel_id', 'd.vessel_id')
                    ->where('rv.departure_port', $route['origin'])->where('rv.destination', $route['destination'])
                    ->whereNotNull('rv.departure_at')->whereNotNull('rv.arrival_at')
                    ->whereRaw('d.report_date BETWEEN DATE(rv.departure_at) AND DATE(rv.arrival_at)');
            });
        }

        return $query;
    }

    private function fuelSplit(Carbon $start, Carbon $end, ?string $vesselId = null, ?array $route = null): array
    {
        $sum = function (string $session) use ($start, $end, $vesselId, $route) {
            $query = $this->dailyQuery($start, $end, $vesselId, $route)->where('d.session_type', $session);

            return $query->selectRaw('COALESCE(SUM(d.me_mfo+d.ae_mfo+d.boiler_mfo),0) mfo,
                COALESCE(SUM(d.me_hsd+d.ae_hsd+d.boiler_hsd+d.genset_consum_hsd),0) hsd,
                COUNT(*) reports')->first();
        };

        $sea = $sum('sea');
        $port = $sum('port');
        // Persentase tanpa laporan sama sekali berarti "tidak ada data", bukan nol.
        $pct = fn (float $part, float $whole, int $reports): ?float => $reports > 0 && $whole > 0
            ? round($part / $whole * 100, 1) : null;

        $seaTotal = (float) $sea->mfo + (float) $sea->hsd;
        $portTotal = (float) $port->mfo + (float) $port->hsd;

        return [
            'at_sea' => ['mfo' => round((float) $sea->mfo), 'hsd' => round((float) $sea->hsd),
                'total' => round($seaTotal), 'reports' => (int) $sea->reports],
            'in_port' => ['mfo' => round((float) $port->mfo), 'hsd' => round((float) $port->hsd),
                'total' => round($portTotal), 'reports' => (int) $port->reports],
            'sea_pct' => $pct($seaTotal, $seaTotal + $portTotal, (int) $sea->reports + (int) $port->reports),
        ];
    }

    private function efficiency($voyages): array
    {
        $fleetRate = $this->headline($voyages)['avg_l_per_nm'];
        if ($voyages->isEmpty() || ! $fleetRate) {
            return [];
        }

        return $voyages->groupBy('vessel_id')->map(function ($rows, $vesselId) use ($fleetRate) {
            $stats = $this->aggregate($rows);
            $rate = $stats['avg_l_per_nm'];

            return ['vessel_id' => $vesselId, 'voyages' => $stats['voyages'],
                'l_per_nm' => $rate,
                'vs_fleet_pct' => $rate === null ? null : round(($rate / $fleetRate - 1) * 100, 1)];
        })->filter(fn ($row) => $row['voyages'] >= self::MIN_VOYAGES_FOR_EFFICIENCY && $row['l_per_nm'] !== null)
            ->sortBy('vs_fleet_pct')->values()->all();
    }

    private function timeSplit($voyages, ?array $portStays = null): array
    {
        $voyageHours = (float) $voyages->sum(function ($row) {
            return (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600;
        });
        $portStays ??= $this->portStayRows($voyages);
        $portHours = (float) collect($portStays)->sum('hours');
        $total = $voyageHours + $portHours;

        return [
            'voyage_hours' => round($voyageHours),
            'port_hours' => round($portHours),
            'port_calls' => count($portStays),
            'voyage_pct' => $total > 0 && count($portStays) > 0 ? round($voyageHours / $total * 100, 1) : null,
            'note' => 'Waktu perjalanan adalah waktu kalender sejak berangkat sampai tiba, jadi sudah mencakup kemungkinan waktu tunggu dan operasi di pelabuhan.',
        ];
    }

    private function trend($current, $previous): array
    {
        $now = $this->headline($current)['avg_l_per_nm'];
        $before = $this->headline($previous)['avg_l_per_nm'];
        $nowCount = $current->count();
        $beforeCount = $previous->count();

        // Bandingkan hanya bila periode sebelumnya cukup terisi. Tanpa ini, satu
        // periode dengan sedikit kapal membuat "turun 29%" yang menyesatkan.
        $comparable = $beforeCount >= max(5, (int) ($nowCount * 0.6));

        return [
            'l_per_nm_now' => $now,
            'l_per_nm_previous' => $before,
            'change_pct' => ($now && $before && $comparable) ? round(($now / $before - 1) * 100, 1) : null,
            'voyages_now' => $nowCount,
            'voyages_previous' => $beforeCount,
            'comparable' => $comparable,
            'note' => $comparable
                ? null
                : 'Periode sebelumnya belum terisi penuh, jadi perbandingan belum bisa dipakai untuk menilai perubahan.',
        ];
    }

    /** All contributing rows, not the main page's latest-50 preview. */
    public function metricDetail(string $metric, Carbon $start, Carbon $end, ?string $vesselId, ?string $routeKey,
        string $dataset = 'voyages', int $page = 1): array
    {
        $route = $this->splitRoute($routeKey);
        $all = $this->validVoyages($start, $end, $vesselId);
        $rows = $route ? $all->filter(fn ($row) => $row->departure_port === $route['origin'] && $row->destination === $route['destination'])->values() : $all;
        $headline = $this->headline($rows);
        $previousStart = $start->copy()->subDays((int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
        $previousEnd = $start->copy()->subDay();
        $previous = $this->validVoyages($previousStart, $previousEnd, $vesselId, $route);
        $portRows = $this->portStayRows($all, $route);
        $timeSplit = $this->timeSplit($rows, $portRows);
        $fuelSplit = $this->fuelSplit($start, $end, $vesselId, $route);
        $trend = $this->trend($rows, $previous);
        $advanced = $this->advanced($rows, $previous);
        $histogramLabel = match ($metric) {
            'fuel' => 'Konsumsi perjalanan (L)', 'consumption', 'trend' => 'Intensitas per perjalanan (L/NM)',
            'time' => 'Durasi kalender (jam)', 'speed' => 'Kecepatan turunan (knot)', default => 'Jarak (NM)',
        };
        $histogram = collect($advanced['distributions'])->firstWhere('label', $histogramLabel)['histogram'] ?? null;
        $titles = ['journeys' => 'Perjalanan antarpelabuhan', 'distance' => 'Total jarak',
            'average_distance' => 'Rata-rata jarak per perjalanan', 'speed' => 'Rata-rata kecepatan',
            'fuel' => 'Total bahan bakar perjalanan', 'consumption' => 'Berapa BBM untuk jarak yang sama?',
            'time' => 'Waktu perjalanan dibanding jeda pelabuhan', 'fuel_split' => 'BBM harian: di laut atau di pelabuhan?',
            'trend' => 'Apakah BBM per jarak berubah dari periode sebelumnya?'];
        $formula = match ($metric) {
            'journeys' => 'Jumlah Arrival yang memenuhi aturan ringkasan pada kapal/rute dan periode terpilih.',
            'distance' => 'Σ TOTAL STEAM. DIST. pada Arrival. Tidak ditambah lagi dengan STEAM DIST harian At Sea.',
            'average_distance' => 'Σ TOTAL STEAM. DIST. Arrival ÷ jumlah perjalanan yang sama. Setiap perjalanan berbobot sama.',
            'speed' => 'Σ jarak Arrival (NM) ÷ Σ jam basis kecepatan. Jam dari DURATION AT SEA (HOURS); fallback ke (ARRIVAL DATE − FULL AWAY) jika tidak memenuhi batas tinjauan 1–25 knot. Bukan ship_speed sumber atau rata-rata aritmetika speed tiap baris.',
            'fuel' => 'Σ konsumsi M/E + A/E + boiler, MFO dan HSD di Arrival, ditambah manuver Departure kandidat. ROB bukan konsumsi. Laporan harian tidak ditambahkan lagi.',
            'consumption' => 'Σ bahan bakar perjalanan (L) ÷ Σ jarak perjalanan yang sama (NM). Bukan rata-rata sederhana L/NM tiap baris.',
            'time' => 'Σ durasi kalender perjalanan ÷ (Σ durasi kalender perjalanan + Σ interval pelabuhan teramati) × 100%. Interval hanya di antara perjalanan berurutan dengan pelabuhan tersambung dan jeda positif ≤60 hari; bukan utilisasi armada atau jam layar murni.',
            'fuel_split' => 'Σ konsumsi snapshot At Sea ÷ (Σ At Sea + Σ In Port) × 100%. Terpisah dari total bahan bakar Arrival/Departure. Pada filter rute: snapshot pada tanggal kapal melewati perjalanan rute ini; hari batas dapat mencakup rute lain, sehingga bukan atribusi konsumsi eksklusif rute.',
            'trend' => '(L/NM periode ini ÷ L/NM periode sebelumnya − 1) × 100%. Panjang periode sama; ditampilkan hanya bila jumlah perjalanan sebelumnya ≥ max(5, 60% jumlah periode ini). Kapal/rute/muatan belum tentu setara.',
        };
        $raw = ['distance_nm' => (float) $rows->sum('distance_nm'), 'journeys' => $rows->count(),
            'fuel_l' => (float) $rows->sum(fn ($row) => (float) $row->total_mfo + (float) $row->total_hsd),
            'speed_hours' => (float) $rows->sum(fn ($row) => $this->validity->speedHours($row) ?? 0)];
        if ($metric === 'fuel_split') {
            $rows = $this->dailyQuery($start, $end, $vesselId, $route)->orderByDesc('d.report_date')->orderBy('d.id')->get();
            $dataset = 'daily';
        } elseif ($metric === 'time' && $dataset === 'port') {
            $rows = collect($portRows)->sortByDesc('arrival_at')->values();
        } else {
            $rows = $metric === 'trend' && $dataset === 'previous' ? $previous : $rows;
            $rows = $rows->sortByDesc('arrival_at')->values()->map(function ($row) {
                $row->speed_hours = $this->validity->speedHours($row);
                $row->speed_basis = $row->speed_hours === (float) ($row->at_sea_hours ?? 0) ? 'DURATION AT SEA' : 'Kalender (fallback)';
                $row->average_speed_knots = $this->validity->speedKnots($row);
                $row->calendar_hours = (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600;

                return $row;
            });
        }
        return ['metric' => $metric, 'title' => $titles[$metric], 'formula' => $formula,
            'scope' => $this->scopeLabel($vesselId, $route)['text'], 'start' => $start->toDateString(), 'end' => $end->toDateString(),
            'previous_start' => $previousStart->toDateString(), 'previous_end' => $previousEnd->toDateString(),
            'headline' => $headline, 'raw' => $raw, 'fuel_split' => $fuelSplit, 'time_split' => $timeSplit, 'trend' => $trend,
            'advanced' => $advanced, 'histogram' => $metric === 'fuel_split' ? null : $histogram,
            'dataset' => $dataset,
            'rows' => new LengthAwarePaginator($rows->forPage($page, 25)->values(), $rows->count(), 25, $page,
                ['path' => request()->url(), 'query' => request()->query()]),
        ];
    }

    private function advanced($current, $previous): array
    {
        $quantile = fn (array $values, float $q): ?float => $values ? Descriptive::percentile($values, $q * 100) : null;
        $distributions = [];
        foreach (['Jarak (NM)' => fn ($row) => (float) $row->distance_nm,
            'Durasi kalender (jam)' => fn ($row) => (strtotime($row->arrival_at) - strtotime($row->departure_at)) / 3600,
            'Konsumsi perjalanan (L)' => fn ($row) => (float) $row->total_mfo + (float) $row->total_hsd,
            'Kecepatan turunan (knot)' => fn ($row) => $this->validity->speedKnots($row),
            'Intensitas per perjalanan (L/NM)' => fn ($row) => ((float) $row->total_mfo + (float) $row->total_hsd) / $row->distance_nm] as $label => $value) {
            $values = $current->map($value)->all();
            $mean = $values ? Average::mean($values) : null;
            $sd = count($values) > 1 ? Descriptive::standardDeviation($values) : null;
            $p25 = $quantile($values, .25);
            $p75 = $quantile($values, .75);
            $histogram = null;
            if ($values) {
                $min = min($values);
                $max = max($values);
                $bins = $min === $max ? 1 : min(20, max(5, (int) ceil(log(count($values), 2) + 1)));
                $width = $bins > 1 ? ($max - $min) / $bins : 1;
                $counts = array_fill(0, $bins, 0);
                $labels = [];
                foreach ($values as $x) {
                    $counts[min($bins - 1, (int) floor(($x - $min) / $width))]++;
                }
                for ($i = 0; $i < $bins; $i++) {
                    $labels[] = $bins === 1 ? number_format($min, 2, ',', '.')
                        : number_format($min + $i * $width, 1, ',', '.').'–'.number_format($min + ($i + 1) * $width, 1, ',', '.');
                }
                $histogram = ['labels' => $labels, 'counts' => $counts, 'unit' => $label];
            }
            $distributions[] = ['label' => $label, 'n' => count($values), 'p10' => $quantile($values, .1),
                'median' => $quantile($values, .5), 'p90' => $quantile($values, .9),
                'mean' => $mean, 'sd' => $sd, 'p25' => $p25, 'p75' => $p75,
                'iqr' => $p75 === null ? null : $p75 - $p25,
                'cv_pct' => $mean > 0 && $sd !== null ? $sd / $mean * 100 : null, 'histogram' => $histogram,
                'min' => $values ? min($values) : null, 'max' => $values ? max($values) : null];
        }
        $key = fn ($row) => $row->vessel_id.'|'.$row->departure_port.'|'.$row->destination;
        $previousGroups = $previous->groupBy($key);
        $groups = [];
        foreach ($current->groupBy($key) as $groupKey => $rows) {
            $prior = $previousGroups->get($groupKey);
            // Exploratory comparison: at least three observations on each side.
            if ($rows->count() < 3 || ! $prior || $prior->count() < 3) continue;
            $now = $this->headline($rows);
            $before = $this->headline($prior);
            $nm = (float) $rows->sum('distance_nm');
            $fuel = (float) $rows->sum(fn ($row) => (float) $row->total_mfo + (float) $row->total_hsd);
            $priorNm = (float) $prior->sum('distance_nm');
            $priorFuel = (float) $prior->sum(fn ($row) => (float) $row->total_mfo + (float) $row->total_hsd);
            [$vessel, $origin, $destination] = explode('|', $groupKey, 3);
            $groups[] = ['vessel' => $vessel, 'origin' => $origin, 'destination' => $destination,
                'current_n' => $now['voyages'], 'previous_n' => $before['voyages'], 'nm' => $nm,
                'current_lnm' => $fuel / $nm, 'previous_lnm' => $priorFuel / $priorNm,
                'fuel' => $fuel, 'reference_fuel' => $nm * $priorFuel / $priorNm];
        }
        $matchedNm = array_sum(array_column($groups, 'nm'));
        $matchedFuel = array_sum(array_column($groups, 'fuel'));
        $referenceFuel = array_sum(array_column($groups, 'reference_fuel'));
        $totalNm = (float) $current->sum('distance_nm');

        return ['distributions' => $distributions,
            'matched' => ['groups' => $groups, 'group_count' => count($groups),
                'coverage_nm_pct' => $totalNm > 0 ? $matchedNm / $totalNm * 100 : null,
                'current_lnm' => $matchedNm > 0 ? $matchedFuel / $matchedNm : null,
                'reference_lnm' => $matchedNm > 0 ? $referenceFuel / $matchedNm : null,
                'change_pct' => $referenceFuel > 0 ? ($matchedFuel / $referenceFuel - 1) * 100 : null],
            'note' => 'Pembanding memakai kapal dan rute yang sama, minimal 3 perjalanan per periode, dengan bobot jarak periode kini. Muatan, cuaca dan operasi belum dikendalikan; perubahan bukan bukti penghematan atau pemborosan. P10–P90 adalah sebaran historis, bukan interval prediksi.',
        ];
    }
}
