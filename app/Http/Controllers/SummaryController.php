<?php

namespace App\Http\Controllers;

use App\Models\Vessel;
use App\Models\VesselConsumptionDaily;
use App\Models\VesselSisterType;
use App\Services\AtSeaAssessment;
use App\Services\BunkerAnalysisService;
use App\Services\ReportCoverage;
use App\Services\UnifiedReportSync;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SummaryController extends Controller
{
    private const EXCLUDED_VESSEL_IDS = ['DUM', 'ZZZ'];

    public function show(Request $request)
    {
        $request->validate([
            "report_month" => ["nullable", 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            "tab" => ["nullable", "in:monthly,sister"],
        ]);

        $activeTab = $request->input("tab", "monthly");

        $reportMonth = $request->input(
            "report_month",
            now("Asia/Jakarta")->format("Y-m"),
        );
        $monthStart = Carbon::createFromFormat(
            "!Y-m",
            $reportMonth,
            "Asia/Jakarta",
        )->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $consumptions = VesselConsumptionDaily::query()
            ->select("vessel_id")
            ->selectRaw("SUM(me_mfo) as me_mfo")
            ->selectRaw("SUM(me_hsd) as me_hsd")
            ->selectRaw("SUM(ae_mfo) as ae_mfo")
            ->selectRaw("SUM(ae_hsd) as ae_hsd")
            ->selectRaw("SUM(boiler_hsd) as boiler_hsd")
            ->selectRaw("SUM(boiler_mfo) as boiler_mfo")
            ->selectRaw("SUM(genset_consum_hsd) as genset_consum_hsd")
            ->selectRaw("COUNT(DISTINCT DATE(report_date)) as total_days")
            ->selectRaw("SUM(CASE WHEN LOWER(session_type) = 'sea' THEN LEAST(24.0, GREATEST(0.0, COALESCE(steam_time, 0))) ELSE 0 END) as eff_steam_time")
            ->selectRaw("SUM(CASE WHEN LOWER(session_type) = 'sea' AND COALESCE(steam_dist, 0) > 0 THEN COALESCE(steam_dist, 0) ELSE 0 END) as total_steam_dist")
            ->selectRaw("SUM(CASE WHEN LOWER(session_type) = 'sea' AND COALESCE(steam_dist, 0) > 0 THEN (CASE WHEN COALESCE(me_mfo, 0) > 0 THEN COALESCE(me_mfo, 0) ELSE COALESCE(me_hsd, 0) END) ELSE 0 END) as me_fuel_for_dist")
            ->selectRaw("MAX(synced_at) as last_synced_at")
            ->whereBetween("report_date", [
                $monthStart->toDateString(),
                $monthEnd->toDateString(),
            ])
            ->whereNotIn("vessel_id", self::EXCLUDED_VESSEL_IDS)
            ->groupBy("vessel_id")
            ->orderBy("vessel_id")
            ->get();

        $totalConsumption = [
            "me_mfo" => $consumptions->sum("me_mfo"),
            "me_hsd" => $consumptions->sum("me_hsd"),
            "ae_mfo" => $consumptions->sum("ae_mfo"),
            "ae_hsd" => $consumptions->sum("ae_hsd"),
            "boiler_hsd" => $consumptions->sum("boiler_hsd"),
            "boiler_mfo" => $consumptions->sum("boiler_mfo"),
            "genset_consum_hsd" => $consumptions->sum("genset_consum_hsd"),
        ];

        $totalMfo = (float) (
            $totalConsumption["me_mfo"] +
            $totalConsumption["ae_mfo"] +
            $totalConsumption["boiler_mfo"]
        );
        $totalHsd = (float) (
            $totalConsumption["me_hsd"] +
            $totalConsumption["ae_hsd"] +
            $totalConsumption["boiler_hsd"] +
            $totalConsumption["genset_consum_hsd"]
        );

        $mfoBreakdown = [
            "boiler" => (float) $totalConsumption["boiler_mfo"],
            "me" => (float) $totalConsumption["me_mfo"],
            "ae" => (float) $totalConsumption["ae_mfo"],
        ];

        $hsdBreakdown = [
            "boiler" => (float) $totalConsumption["boiler_hsd"],
            "me" => (float) $totalConsumption["me_hsd"],
            "ae" => (float) $totalConsumption["ae_hsd"],
            "genset" => (float) $totalConsumption["genset_consum_hsd"],
        ];

        $lastSyncedAt = VesselConsumptionDaily::query()
            ->whereBetween("report_date", [
                $monthStart->toDateString(),
                $monthEnd->toDateString(),
            ])
            ->max("synced_at");

        // All vessels ranked by MFO and HSD for selected month
        $vesselNames = Vessel::query()
            ->whereNotIn("vessel_id", self::EXCLUDED_VESSEL_IDS)
            ->pluck("vessel_name", "vessel_id")
            ->mapWithKeys(fn($name, $id) => [strtoupper(trim((string) $id)) => $name])
            ->all();

        // YTD monthly consumption (Jan to current report month)
        $year = $monthStart->year;
        $ytdChartData = $this->buildYtdChartData($monthStart, $monthEnd, $vesselNames);

        $vesselMetrics = $consumptions->map(function ($c) use ($vesselNames) {
            $vidKey = strtoupper(trim((string) $c->vessel_id));
            $totalMe = (float) ($c->me_mfo + $c->me_hsd);
            $totalAe = (float) ($c->ae_mfo + $c->ae_hsd + $c->genset_consum_hsd);
            $steamTime = (float) ($c->eff_steam_time ?? 0);
            $steamDist = (float) ($c->total_steam_dist ?? 0);
            $meFuelForDist = (float) ($c->me_fuel_for_dist ?? 0);
            $totalDays = (int) ($c->total_days ?? 0);

            $avgMePerHour = $steamTime > 0 ? round($totalMe / $steamTime, 2) : 0.0;

            return [
                "vessel_id" => $c->vessel_id,
                "vessel_name" => $vesselNames[$vidKey] ?? $c->vessel_id,
                "mfo" => (float) ($c->me_mfo + $c->ae_mfo + $c->boiler_mfo),
                "hsd" => (float) ($c->me_hsd + $c->ae_hsd + $c->boiler_hsd + $c->genset_consum_hsd),
                "avg_me_per_hour" => $avgMePerHour,
                "avg_me_per_day" => round($avgMePerHour * 24.0, 2),
                "avg_ae_per_day" => $totalDays > 0 ? round($totalAe / $totalDays, 2) : 0.0,
                "avg_l_nm" => $steamDist > 0 ? round($meFuelForDist / $steamDist, 2) : 0.0,
            ];
        });

        $rankMetric = fn(string $metricKey) => $vesselMetrics
            ->map(fn($item) => [
                "vessel_id" => $item["vessel_id"],
                "vessel_name" => $item["vessel_name"],
                "total" => $item[$metricKey],
            ])
            ->sortByDesc("total")
            ->values();

        $topVesselData = [];
        foreach (["mfo", "hsd", "avg_me_per_hour", "avg_me_per_day", "avg_ae_per_day", "avg_l_nm"] as $metricKey) {
            $ranked = $rankMetric($metricKey);
            $topVesselData[$metricKey] = $ranked->take(5)->all();
            $topVesselData["all_{$metricKey}"] = $ranked->all();
        }

        $nowJakarta = Carbon::now("Asia/Jakarta");
        $todayStr = $nowJakarta->toDateString();
        $isAdmin = Gate::allows("admin-access");

        $missingDates = [];
        if ($isAdmin) {
            $checkEnd = $monthEnd->copy()->startOfDay();
            if ($checkEnd->gt($nowJakarta)) {
                $checkEnd = $nowJakarta->copy()->startOfDay();
            }

            $existingDates = VesselConsumptionDaily::query()
                ->whereBetween("report_date", [$monthStart->toDateString(), $checkEnd->toDateString()])
                ->distinct()
                ->pluck("report_date")
                ->map(fn($d) => substr((string) $d, 0, 10))
                ->flip();

            for ($d = $monthStart->copy(); $d->lte($checkEnd); $d->addDay()) {
                $dStr = $d->toDateString();
                if ($d->isToday()) {
                    if ($nowJakarta->hour >= ReportCoverage::DAILY_SYNC_READY_HOUR && !isset($existingDates[$dStr])) {
                        $missingDates[] = $dStr;
                    }
                } else {
                    if (!isset($existingDates[$dStr])) {
                        $missingDates[] = $dStr;
                    }
                }
            }
        }

        $sisterAnalysisData = $this->buildSisterAnalysisData($monthStart, $monthEnd);

        return view("dashboard.index", [
            "activeTab" => $activeTab,
            "reportMonth" => $reportMonth,
            "reportMonthLabel" => $monthStart
                ->locale("id")
                ->translatedFormat("F Y"),
            "reportYear" => $year,
            "consumptions" => $consumptions,
            "vesselNames" => $vesselNames,
            "totalConsumption" => $totalConsumption,
            "totalMfo" => $totalMfo,
            "totalHsd" => $totalHsd,
            "mfoBreakdown" => $mfoBreakdown,
            "hsdBreakdown" => $hsdBreakdown,
            "ytdChartData" => $ytdChartData,
            "topVesselData" => $topVesselData,
            "sisterAnalysisData" => $sisterAnalysisData,
            "missingDates" => $missingDates,
            "canSyncToday" => !empty($missingDates),
            "lastSyncedAt" => $lastSyncedAt
                ? Carbon::parse($lastSyncedAt)->timezone("Asia/Jakarta")
                : null,
        ]);
    }

    public function dailyDetail(Request $request)
    {
        $request->validate([
            "vessel_id" => ["required", "string"],
            "report_month" => ["nullable", 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);

        $vesselId = $request->input("vessel_id");
        $reportMonth = $request->input(
            "report_month",
            now("Asia/Jakarta")->format("Y-m"),
        );
        $monthStart = Carbon::createFromFormat(
            "!Y-m",
            $reportMonth,
            "Asia/Jakarta",
        )->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $records = VesselConsumptionDaily::query()
            ->where("vessel_id", $vesselId)
            ->whereBetween("report_date", [
                $monthStart->toDateString(),
                $monthEnd->toDateString(),
            ])
            ->orderBy("report_date", "asc")
            ->orderBy("session_type", "asc")
            ->get();

        $fuelKeys = [
            "me_mfo",
            "me_hsd",
            "ae_mfo",
            "ae_hsd",
            "boiler_hsd",
            "boiler_mfo",
            "genset_consum_hsd",
        ];

        $dailyRows = $records->map(function ($record) use ($fuelKeys) {
            $session = strtolower($record->session_type);
            $row = [
                "id" => $record->id,
                "date" => $record->report_date->format("Y-m-d"),
                "date_label" => $record->report_date
                    ->locale("id")
                    ->translatedFormat("d M Y"),
                "session_type" => $session,
                "position_label" =>
                    $session === "sea"
                        ? "At Sea"
                        : ($session === "port"
                            ? "At Port"
                            : ucfirst($session)),
                "remarks" => $record->remarks ?: "-",
                "engine_daily_work" => $record->engine_daily_work ?: "-",
                "deck_daily_work" => $record->deck_daily_work ?: "-",
                "steam_time" => $session === "sea" ? (float) ($record->steam_time ?? 0) : 0.0,
            ];
            foreach ($fuelKeys as $key) {
                $row[$key] = (float) $record->{$key};
            }
            return $row;
        });

        $totals = [];
        foreach ($fuelKeys as $key) {
            $portSum = (float) $records
                ->where("session_type", "port")
                ->sum($key);
            $seaSum = (float) $records->where("session_type", "sea")->sum($key);
            $totals[$key] = [
                "port" => $portSum,
                "sea" => $seaSum,
                "total" => $portSum + $seaSum,
            ];
        }

        $seaSteamTime = (float) $records->where("session_type", "sea")->sum("steam_time");
        $totals["steam_time"] = [
            "port" => 0.0,
            "sea" => $seaSteamTime,
            "total" => $seaSteamTime,
        ];

        $summary = [
            "total_mfo" => (float) (
                ($totals["me_mfo"]["total"] ?? 0) +
                ($totals["ae_mfo"]["total"] ?? 0) +
                ($totals["boiler_mfo"]["total"] ?? 0)
            ),
            "total_hsd" => (float) (
                ($totals["me_hsd"]["total"] ?? 0) +
                ($totals["ae_hsd"]["total"] ?? 0) +
                ($totals["boiler_hsd"]["total"] ?? 0) +
                ($totals["genset_consum_hsd"]["total"] ?? 0)
            ),
            "mfo_breakdown" => [
                "boiler" => (float) ($totals["boiler_mfo"]["total"] ?? 0),
                "me" => (float) ($totals["me_mfo"]["total"] ?? 0),
                "ae" => (float) ($totals["ae_mfo"]["total"] ?? 0),
            ],
            "hsd_breakdown" => [
                "boiler" => (float) ($totals["boiler_hsd"]["total"] ?? 0),
                "me" => (float) ($totals["me_hsd"]["total"] ?? 0),
                "ae" => (float) ($totals["ae_hsd"]["total"] ?? 0),
                "genset" => (float) ($totals["genset_consum_hsd"]["total"] ?? 0),
            ],
        ];

        $averages = $this->calculateVesselAverages($records, $totals);

        return response()->json([
            "vessel_id" => $vesselId,
            "report_month" => $reportMonth,
            "report_month_label" => $monthStart
                ->locale("id")
                ->translatedFormat("F Y"),
            "daily_rows" => $dailyRows,
            "totals" => $totals,
            "summary" => $summary,
            "averages" => $averages,
            "vessel_ytd" => $this->getVesselYtdData($vesselId, $monthStart, $monthEnd),
        ]);
    }

    public function updateDailyDetail(Request $request)
    {
        $validated = $request->validate([
            "vessel_id" => ["required", "string"],
            "report_date" => ["required", "date_format:Y-m-d"],
            "session_type" => ["required", "in:port,sea"],
            "report_month" => ["required", 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            "me_mfo" => ["nullable", "numeric", "min:0"],
            "me_hsd" => ["nullable", "numeric", "min:0"],
            "ae_mfo" => ["nullable", "numeric", "min:0"],
            "ae_hsd" => ["nullable", "numeric", "min:0"],
            "boiler_hsd" => ["nullable", "numeric", "min:0"],
            "boiler_mfo" => ["nullable", "numeric", "min:0"],
            "genset_consum_hsd" => ["nullable", "numeric", "min:0"],
        ]);

        $vesselId = $validated["vessel_id"];
        $reportDate = $validated["report_date"];
        $reportMonth = $validated["report_month"];
        $sessionType = $validated["session_type"] ?? null;

        $fuelKeys = [
            'me_mfo', 'me_hsd', 'ae_mfo', 'ae_hsd',
            'boiler_hsd', 'boiler_mfo', 'genset_consum_hsd',
        ];

        $updateData = [
            'synced_at' => now(),
        ];
        foreach ($fuelKeys as $key) {
            if ($request->has($key)) {
                $updateData[$key] = (float) ($validated[$key] ?? 0);
            }
        }

        VesselConsumptionDaily::updateOrCreate(
            [
                'report_date' => $reportDate,
                'vessel_id' => $vesselId,
                'session_type' => $sessionType,
            ],
            $updateData
        );

        $monthStart = Carbon::createFromFormat(
            "!Y-m",
            $reportMonth,
            "Asia/Jakarta",
        )->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $records = VesselConsumptionDaily::query()
            ->where("vessel_id", $vesselId)
            ->whereBetween("report_date", [
                $monthStart->toDateString(),
                $monthEnd->toDateString(),
            ])
            ->get();

        $totals = [];
        $dashboardVesselTotals = [];
        foreach ($fuelKeys as $key) {
            $portSum = (float) $records->where("session_type", "port")->sum($key);
            $seaSum = (float) $records->where("session_type", "sea")->sum($key);
            $totals[$key] = [
                "port" => $portSum,
                "sea" => $seaSum,
                "total" => $portSum + $seaSum,
            ];
            $dashboardVesselTotals[$key] = $portSum + $seaSum;
        }

        $dashboardGrandTotals = [];
        foreach ($fuelKeys as $key) {
            $dashboardGrandTotals[$key] = (float) VesselConsumptionDaily::whereBetween(
                "report_date",
                [$monthStart->toDateString(), $monthEnd->toDateString()]
            )
                ->whereNotIn("vessel_id", self::EXCLUDED_VESSEL_IDS)
                ->sum($key);
        }

        $vesselSummary = [
            "total_mfo" => (float) (
                ($totals["me_mfo"]["total"] ?? 0) +
                ($totals["ae_mfo"]["total"] ?? 0) +
                ($totals["boiler_mfo"]["total"] ?? 0)
            ),
            "total_hsd" => (float) (
                ($totals["me_hsd"]["total"] ?? 0) +
                ($totals["ae_hsd"]["total"] ?? 0) +
                ($totals["boiler_hsd"]["total"] ?? 0) +
                ($totals["genset_consum_hsd"]["total"] ?? 0)
            ),
            "mfo_breakdown" => [
                "boiler" => (float) ($totals["boiler_mfo"]["total"] ?? 0),
                "me" => (float) ($totals["me_mfo"]["total"] ?? 0),
                "ae" => (float) ($totals["ae_mfo"]["total"] ?? 0),
            ],
            "hsd_breakdown" => [
                "boiler" => (float) ($totals["boiler_hsd"]["total"] ?? 0),
                "me" => (float) ($totals["me_hsd"]["total"] ?? 0),
                "ae" => (float) ($totals["ae_hsd"]["total"] ?? 0),
                "genset" => (float) ($totals["genset_consum_hsd"]["total"] ?? 0),
            ],
        ];

        $dashboardGrandSummary = [
            "total_mfo" => (float) (
                ($dashboardGrandTotals["me_mfo"] ?? 0) +
                ($dashboardGrandTotals["ae_mfo"] ?? 0) +
                ($dashboardGrandTotals["boiler_mfo"] ?? 0)
            ),
            "total_hsd" => (float) (
                ($dashboardGrandTotals["me_hsd"] ?? 0) +
                ($dashboardGrandTotals["ae_hsd"] ?? 0) +
                ($dashboardGrandTotals["boiler_hsd"] ?? 0) +
                ($dashboardGrandTotals["genset_consum_hsd"] ?? 0)
            ),
            "mfo_breakdown" => [
                "boiler" => (float) ($dashboardGrandTotals["boiler_mfo"] ?? 0),
                "me" => (float) ($dashboardGrandTotals["me_mfo"] ?? 0),
                "ae" => (float) ($dashboardGrandTotals["ae_mfo"] ?? 0),
            ],
            "hsd_breakdown" => [
                "boiler" => (float) ($dashboardGrandTotals["boiler_hsd"] ?? 0),
                "me" => (float) ($dashboardGrandTotals["me_hsd"] ?? 0),
                "ae" => (float) ($dashboardGrandTotals["ae_hsd"] ?? 0),
                "genset" => (float) ($dashboardGrandTotals["genset_consum_hsd"] ?? 0),
            ],
        ];

        $seaSteamTime = (float) $records->where("session_type", "sea")->sum("steam_time");
        $totals["steam_time"] = [
            "port" => 0.0,
            "sea" => $seaSteamTime,
            "total" => $seaSteamTime,
        ];

        $vesselAverages = $this->calculateVesselAverages($records, $totals);

        return response()->json([
            "success" => true,
            "message" => "Nilai konsumsi berhasil diperbarui.",
            "vessel_id" => $vesselId,
            "report_date" => $reportDate,
            "session_type" => $sessionType,
            "totals" => $totals,
            "summary" => $vesselSummary,
            "averages" => $vesselAverages,
            "vessel_ytd" => $this->getVesselYtdData($vesselId, $monthStart, $monthEnd),
            "dashboard_vessel_totals" => $dashboardVesselTotals,
            "dashboard_grand_totals" => $dashboardGrandTotals,
            "dashboard_grand_summary" => $dashboardGrandSummary,
            "ytd_chart_data" => $this->buildYtdChartData($monthStart, $monthEnd),
            "sister_analysis_data" => $this->buildSisterAnalysisData($monthStart, $monthEnd),
        ]);
    }

    public function exportDailyDetail(Request $request)
    {
        $request->validate([
            "vessel_id" => ["required", "string"],
            "report_month" => ["nullable", 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);

        $vesselId = $request->input("vessel_id");
        $reportMonth = $request->input(
            "report_month",
            now("Asia/Jakarta")->format("Y-m"),
        );
        $monthStart = Carbon::createFromFormat(
            "!Y-m",
            $reportMonth,
            "Asia/Jakarta",
        )->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $records = VesselConsumptionDaily::query()
            ->where("vessel_id", $vesselId)
            ->whereBetween("report_date", [
                $monthStart->toDateString(),
                $monthEnd->toDateString(),
            ])
            ->orderBy("report_date", "asc")
            ->orderBy("session_type", "asc")
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle("Daily Detail");

        $headers = [
            "No",
            "Tanggal",
            "Posisi",
            "Steam Time",
            "ME MFO",
            "ME HSD",
            "AE MFO",
            "AE HSD",
            "Boiler HSD",
            "Boiler MFO",
            "Genset Consumption",
            "Remarks",
            "Engine Daily Work",
            "Deck Daily Work",
        ];
        $sheet->fromArray($headers, null, "A1");

        $sheet->getStyle("A1:N1")->applyFromArray([
            "font" => ["bold" => true, "color" => ["rgb" => "FFFFFF"]],
            "fill" => [
                "fillType" => Fill::FILL_SOLID,
                "startColor" => ["rgb" => "1F2937"],
            ], // dark gray
            "alignment" => [
                "horizontal" => Alignment::HORIZONTAL_CENTER,
                "vertical" => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $rowIndex = 2;
        $fuelKeys = ['me_mfo', 'me_hsd', 'ae_mfo', 'ae_hsd', 'boiler_hsd', 'boiler_mfo', 'genset_consum_hsd'];

        foreach ($records as $idx => $row) {
            $session = strtolower($row->session_type);
            $posLabel = $session === 'sea' ? 'At Sea' : ($session === 'port' ? 'At Port' : ucfirst($session));

            $datarow = [
                $idx + 1,
                $row->report_date ? $row->report_date->format('d/m/Y') : '-',
                $posLabel,
                (float) ($row->steam_time ?? 0),
                (float) $row->me_mfo,
                (float) $row->me_hsd,
                (float) $row->ae_mfo,
                (float) $row->ae_hsd,
                (float) $row->boiler_hsd,
                (float) $row->boiler_mfo,
                (float) $row->genset_consum_hsd,
                $row->remarks ?: '-',
                $row->engine_daily_work ?: '-',
                $row->deck_daily_work ?: '-',
            ];
            $sheet->fromArray($datarow, null, "A{$rowIndex}");
            $rowIndex++;
        }

        $totalRow = [
            'Total Akumulasi', '', '',
            (float) $records->sum('steam_time'),
            (float) $records->sum('me_mfo'),
            (float) $records->sum('me_hsd'),
            (float) $records->sum('ae_mfo'),
            (float) $records->sum('ae_hsd'),
            (float) $records->sum('boiler_hsd'),
            (float) $records->sum('boiler_mfo'),
            (float) $records->sum('genset_consum_hsd'),
            '', '', ''
        ];
        $sheet->fromArray($totalRow, null, "A{$rowIndex}");
        $sheet->mergeCells("A{$rowIndex}:C{$rowIndex}");
        $sheet->getStyle("A{$rowIndex}:N{$rowIndex}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E0F2FE']],
        ]);

        foreach (range('A', 'N') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = "Detail_Konsumsi_{$vesselId}_{$reportMonth}.xlsx";

        return response()->streamDownload(function() use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function calculateVesselAverages($records, array $totals): array
    {
        $totalEffectiveSteamTime = 0.0;
        $totalSteamDist = 0.0;
        $totalMeFuelForDist = 0.0;
        $uniqueDates = [];

        foreach ($records as $record) {
            $dateKey = $record->report_date instanceof Carbon
                ? $record->report_date->toDateString()
                : substr((string) $record->report_date, 0, 10);
            $uniqueDates[$dateKey] = true;

            // Steam time & steam distance hanya berlaku saat kapal beroperasi di laut ("At Sea")
            if (strtolower((string) $record->session_type) === "sea") {
                $st = (float) ($record->steam_time ?? 0);
                $totalEffectiveSteamTime += min(24.0, $st);

                $dist = (float) ($record->steam_dist ?? 0);
                if ($dist > 0) {
                    $totalSteamDist += $dist;
                    $meMfo = (float) ($record->me_mfo ?? 0);
                    $meHsd = (float) ($record->me_hsd ?? 0);
                    // Sesuai ConsumptionController: jika me_mfo > 0 gunakan me_mfo, jika <= 0 gunakan me_hsd
                    $meFuel = $meMfo > 0 ? $meMfo : $meHsd;
                    $totalMeFuelForDist += $meFuel;
                }
            }
        }

        $totalDays = count($uniqueDates);
        $totalMe = (float) (($totals["me_mfo"]["total"] ?? 0) + ($totals["me_hsd"]["total"] ?? 0));
        $totalAe = (float) (
            ($totals["ae_mfo"]["total"] ?? 0) +
            ($totals["ae_hsd"]["total"] ?? 0) +
            ($totals["genset_consum_hsd"]["total"] ?? 0)
        );

        $avgMePerHour = $totalEffectiveSteamTime > 0 ? round($totalMe / $totalEffectiveSteamTime, 2) : 0.0;
        $avgMePerDay = round($avgMePerHour * 24.0, 2);
        $avgAePerDay = $totalDays > 0 ? round($totalAe / $totalDays, 2) : 0.0;
        $avgLNm = $totalSteamDist > 0 ? round($totalMeFuelForDist / $totalSteamDist, 2) : 0.0;

        return [
            "total_steam_time" => round($totalEffectiveSteamTime, 2),
            "total_steam_dist" => round($totalSteamDist, 2),
            "total_me_fuel_for_dist" => round($totalMeFuelForDist, 2),
            "total_days" => $totalDays,
            "total_me" => round($totalMe, 2),
            "total_ae" => round($totalAe, 2),
            "avg_me_per_hour" => $avgMePerHour,
            "avg_me_per_day" => $avgMePerDay,
            "avg_ae_per_day" => $avgAePerDay,
            "avg_l_nm" => $avgLNm,
        ];
    }

    private function getVesselYtdData(string $vesselId, Carbon $monthStart, Carbon $monthEnd): array
    {
        $year = $monthStart->year;
        $yearStart = Carbon::createFromDate($year, 1, 1, "Asia/Jakarta")->startOfDay();
        $ytdRecords = VesselConsumptionDaily::query()
            ->selectRaw('DATE_FORMAT(report_date, "%Y-%m") as ym')
            ->selectRaw('SUM(me_mfo) as me_mfo')
            ->selectRaw('SUM(ae_mfo) as ae_mfo')
            ->selectRaw('SUM(me_hsd) as me_hsd')
            ->selectRaw('SUM(ae_hsd) as ae_hsd')
            ->selectRaw('SUM(me_mfo + ae_mfo + boiler_mfo) as mfo')
            ->selectRaw('SUM(me_hsd + ae_hsd + boiler_hsd + genset_consum_hsd) as hsd')
            ->where("vessel_id", $vesselId)
            ->whereBetween("report_date", [
                $yearStart->toDateString(),
                $monthEnd->toDateString(),
            ])
            ->groupBy("ym")
            ->orderBy("ym")
            ->get()
            ->keyBy("ym");

        $labels = [];
        $metrics = [
            "mfo" => [],
            "hsd" => [],
            "me_mfo" => [],
            "ae_mfo" => [],
            "me_hsd" => [],
            "ae_hsd" => [],
        ];

        for ($m = 1; $m <= $monthStart->month; $m++) {
            $dt = Carbon::createFromDate($year, $m, 1, "Asia/Jakarta");
            $ym = $dt->format("Y-m");
            $labels[] = $dt->locale("id")->translatedFormat("M");
            $rec = $ytdRecords->get($ym);
            $metrics["mfo"][] = $rec ? (float) $rec->mfo : 0.0;
            $metrics["hsd"][] = $rec ? (float) $rec->hsd : 0.0;
            $metrics["me_mfo"][] = $rec ? (float) $rec->me_mfo : 0.0;
            $metrics["ae_mfo"][] = $rec ? (float) $rec->ae_mfo : 0.0;
            $metrics["me_hsd"][] = $rec ? (float) $rec->me_hsd : 0.0;
            $metrics["ae_hsd"][] = $rec ? (float) $rec->ae_hsd : 0.0;
        }

        return [
            "year" => $year,
            "labels" => $labels,
            "metrics" => $metrics,
        ];
    }

    private function buildYtdChartData(Carbon $monthStart, Carbon $monthEnd, array $vesselNames = []): array
    {
        $year = $monthStart->year;
        $yearStart = Carbon::createFromDate($year, 1, 1, "Asia/Jakarta")->startOfDay();
        $nowJakarta = Carbon::now("Asia/Jakarta");
        $currentYm = $nowJakarta->format("Y-m");

        $rawMonthly = VesselConsumptionDaily::query()
            ->select("vessel_id")
            ->selectRaw('DATE_FORMAT(report_date, "%Y-%m") as ym')
            ->selectRaw("MAX(DATE(report_date)) as max_report_date")
            ->selectRaw("SUM(COALESCE(me_mfo, 0)) as me_mfo")
            ->selectRaw("SUM(COALESCE(me_hsd, 0)) as me_hsd")
            ->selectRaw("SUM(COALESCE(ae_mfo, 0)) as ae_mfo")
            ->selectRaw("SUM(COALESCE(ae_hsd, 0)) as ae_hsd")
            ->selectRaw("SUM(COALESCE(boiler_hsd, 0)) as boiler_hsd")
            ->selectRaw("SUM(COALESCE(boiler_mfo, 0)) as boiler_mfo")
            ->selectRaw("SUM(COALESCE(genset_consum_hsd, 0)) as genset_consum_hsd")
            ->selectRaw("COUNT(DISTINCT DATE(report_date)) as total_days")
            ->selectRaw("SUM(CASE WHEN LOWER(session_type) = 'sea' THEN LEAST(24.0, GREATEST(0.0, COALESCE(steam_time, 0))) ELSE 0 END) as eff_steam_time")
            ->selectRaw("SUM(CASE WHEN LOWER(session_type) = 'sea' AND COALESCE(steam_dist, 0) > 0 THEN COALESCE(steam_dist, 0) ELSE 0 END) as total_steam_dist")
            ->selectRaw("SUM(CASE WHEN LOWER(session_type) = 'sea' AND COALESCE(steam_dist, 0) > 0 THEN (CASE WHEN COALESCE(me_mfo, 0) > 0 THEN COALESCE(me_mfo, 0) ELSE COALESCE(me_hsd, 0) END) ELSE 0 END) as me_fuel_for_dist")
            ->whereBetween("report_date", [
                $yearStart->toDateString(),
                $monthEnd->toDateString(),
            ])
            ->whereNotIn("vessel_id", self::EXCLUDED_VESSEL_IDS)
            ->groupBy("vessel_id", "ym")
            ->get();

        $monthBuckets = [];
        foreach ($rawMonthly as $row) {
            $ym = (string) $row->ym;
            $vidRaw = trim((string) $row->vessel_id);
            $vidKey = strtoupper($vidRaw);
            $meMfo = (float) $row->me_mfo;
            $meHsd = (float) $row->me_hsd;
            $aeMfo = (float) $row->ae_mfo;
            $aeHsd = (float) $row->ae_hsd;
            $boilerHsd = (float) $row->boiler_hsd;
            $boilerMfo = (float) $row->boiler_mfo;
            $gensetHsd = (float) $row->genset_consum_hsd;

            $mfo = $meMfo + $aeMfo + $boilerMfo;
            $hsd = $meHsd + $aeHsd + $boilerHsd + $gensetHsd;
            $totalMe = $meMfo + $meHsd;
            $totalAe = $aeMfo + $aeHsd + $gensetHsd;

            $totalDays = (int) $row->total_days;
            $steamTime = (float) $row->eff_steam_time;
            $steamDist = (float) $row->total_steam_dist;
            $meFuelForDist = (float) $row->me_fuel_for_dist;
            $rowMaxDate = $row->max_report_date ? substr((string) $row->max_report_date, 0, 10) : null;

            $avgMePerHour = $steamTime > 0 ? round($totalMe / $steamTime, 2) : 0.0;
            $avgAePerDay = $totalDays > 0 ? round($totalAe / $totalDays, 2) : 0.0;
            $avgLNm = $steamDist > 0 ? round($meFuelForDist / $steamDist, 2) : 0.0;

            if (!isset($monthBuckets[$ym])) {
                $monthBuckets[$ym] = [
                    "vessel_count" => 0,
                    "vessels" => [],
                    "max_report_date" => $rowMaxDate,
                    "mfo" => 0.0,
                    "hsd" => 0.0,
                    "me_mfo" => 0.0,
                    "ae_mfo" => 0.0,
                    "boiler_mfo" => 0.0,
                    "me_hsd" => 0.0,
                    "ae_hsd" => 0.0,
                    "boiler_hsd" => 0.0,
                    "genset_consum_hsd" => 0.0,
                    "rates_me_per_hour" => [],
                    "rates_ae_per_day" => [],
                    "rates_l_nm" => [],
                ];
            }

            if ($rowMaxDate && (!$monthBuckets[$ym]["max_report_date"] || $rowMaxDate > $monthBuckets[$ym]["max_report_date"])) {
                $monthBuckets[$ym]["max_report_date"] = $rowMaxDate;
            }

            if ($vidKey !== "" && !isset($monthBuckets[$ym]["vessels"][$vidKey])) {
                $monthBuckets[$ym]["vessel_count"]++;
                $monthBuckets[$ym]["vessels"][$vidKey] = [
                    "id" => $vidRaw,
                    "name" => $vesselNames[$vidKey] ?? $vidRaw,
                    "days" => $totalDays,
                ];
            } elseif ($vidKey !== "") {
                $monthBuckets[$ym]["vessels"][$vidKey]["days"] += $totalDays;
            }
            $monthBuckets[$ym]["mfo"] += $mfo;
            $monthBuckets[$ym]["hsd"] += $hsd;
            $monthBuckets[$ym]["me_mfo"] += $meMfo;
            $monthBuckets[$ym]["ae_mfo"] += $aeMfo;
            $monthBuckets[$ym]["boiler_mfo"] += $boilerMfo;
            $monthBuckets[$ym]["me_hsd"] += $meHsd;
            $monthBuckets[$ym]["ae_hsd"] += $aeHsd;
            $monthBuckets[$ym]["boiler_hsd"] += $boilerHsd;
            $monthBuckets[$ym]["genset_consum_hsd"] += $gensetHsd;

            if ($avgMePerHour > 0) {
                $monthBuckets[$ym]["rates_me_per_hour"][] = $avgMePerHour;
            }
            if ($avgAePerDay > 0) {
                $monthBuckets[$ym]["rates_ae_per_day"][] = $avgAePerDay;
            }
            if ($avgLNm > 0) {
                $monthBuckets[$ym]["rates_l_nm"][] = $avgLNm;
            }
        }

        $volumeMetricKeys = [
            "mfo",
            "hsd",
            "me_mfo",
            "ae_mfo",
            "boiler_mfo",
            "me_hsd",
            "ae_hsd",
            "boiler_hsd",
            "genset_consum_hsd",
        ];

        $sortedMasterNames = $vesselNames;
        ksort($sortedMasterNames);

        $ytdLabels = [];
        $ytdVesselCounts = [];
        $ytdVesselDetails = [];
        $partialFlags = [];
        $cutoffLabels = [];
        $metrics = [
            "mfo" => [],
            "hsd" => [],
            "me_mfo" => [],
            "ae_mfo" => [],
            "boiler_mfo" => [],
            "me_hsd" => [],
            "ae_hsd" => [],
            "boiler_hsd" => [],
            "genset_consum_hsd" => [],
            "avg_me_per_hour" => [],
            "avg_ae_per_day" => [],
            "avg_l_nm" => [],
        ];
        $projectedMetrics = array_fill_keys(array_keys($metrics), []);

        $prevMonthVessels = null;
        $prevMonthShort = null;

        for ($m = 1; $m <= $monthStart->month; $m++) {
            $dt = Carbon::createFromDate($year, $m, 1, "Asia/Jakarta");
            $ym = $dt->format("Y-m");
            $monthShort = $dt->locale("id")->translatedFormat("M");
            $monthFull = $dt->locale("id")->translatedFormat("F");
            $ytdLabels[] = $monthShort;

            $b = $monthBuckets[$ym] ?? null;
            $currVessels = $b ? ($b["vessels"] ?? []) : [];
            ksort($currVessels);

            $ytdVesselCounts[] = count($currVessels);

            $droppedVsPrev = [];
            $addedVsPrev = [];
            if ($prevMonthVessels !== null) {
                foreach ($prevMonthVessels as $vidKey => $prevItem) {
                    if (!isset($currVessels[$vidKey])) {
                        $droppedVsPrev[] = [
                            "id" => $prevItem["id"],
                            "name" => $prevItem["name"],
                            "prev_days" => $prevItem["days"],
                        ];
                    }
                }
                foreach ($currVessels as $vidKey => $currItem) {
                    if (!isset($prevMonthVessels[$vidKey])) {
                        $addedVsPrev[] = [
                            "id" => $currItem["id"],
                            "name" => $currItem["name"],
                            "days" => $currItem["days"],
                        ];
                    }
                }
            }

            $inactiveMaster = [];
            foreach ($sortedMasterNames as $vidKey => $vName) {
                if (!isset($currVessels[$vidKey])) {
                    $inactiveMaster[] = [
                        "id" => $vidKey,
                        "name" => $vName ?: $vidKey,
                    ];
                }
            }

            $ytdVesselDetails[] = [
                "month_short" => $monthShort,
                "month_full" => $monthFull,
                "ym" => $ym,
                "count" => count($currVessels),
                "prev_month_short" => $prevMonthShort,
                "prev_count" => $prevMonthVessels !== null ? count($prevMonthVessels) : null,
                "dropped" => $droppedVsPrev,
                "added" => $addedVsPrev,
                "active" => array_values($currVessels),
                "inactive_master" => $inactiveMaster,
            ];

            $prevMonthVessels = $currVessels;
            $prevMonthShort = $monthShort;

            $metrics["mfo"][] = $b ? round($b["mfo"], 2) : 0.0;
            $metrics["hsd"][] = $b ? round($b["hsd"], 2) : 0.0;
            $metrics["me_mfo"][] = $b ? round($b["me_mfo"], 2) : 0.0;
            $metrics["ae_mfo"][] = $b ? round($b["ae_mfo"], 2) : 0.0;
            $metrics["boiler_mfo"][] = $b ? round($b["boiler_mfo"], 2) : 0.0;
            $metrics["me_hsd"][] = $b ? round($b["me_hsd"], 2) : 0.0;
            $metrics["ae_hsd"][] = $b ? round($b["ae_hsd"], 2) : 0.0;
            $metrics["boiler_hsd"][] = $b ? round($b["boiler_hsd"], 2) : 0.0;
            $metrics["genset_consum_hsd"][] = $b ? round($b["genset_consum_hsd"], 2) : 0.0;

            $meHrList = $b["rates_me_per_hour"] ?? [];
            $aeDayList = $b["rates_ae_per_day"] ?? [];
            $lNmList = $b["rates_l_nm"] ?? [];

            $metrics["avg_me_per_hour"][] = count($meHrList) > 0
                ? round(array_sum($meHrList) / count($meHrList), 2)
                : 0.0;
            $metrics["avg_ae_per_day"][] = count($aeDayList) > 0
                ? round(array_sum($aeDayList) / count($aeDayList), 2)
                : 0.0;
            $metrics["avg_l_nm"][] = count($lNmList) > 0
                ? round(array_sum($lNmList) / count($lNmList), 2)
                : 0.0;

            // Detect current ongoing partial month & compute linear run-rate projection for volumes
            $isPartial = false;
            $cutoffLabel = null;
            $projectionFactor = null;
            if ($ym === $currentYm) {
                $cutoffDay = $b && $b["max_report_date"]
                    ? Carbon::parse($b["max_report_date"], "Asia/Jakarta")->day
                    : $nowJakarta->day;
                $daysInMonth = $dt->daysInMonth;
                if ($cutoffDay < $daysInMonth) {
                    $isPartial = true;
                    $cutoffLabel = "s/d {$cutoffDay} {$monthShort}";
                    if ($cutoffDay > 0) {
                        $projectionFactor = $daysInMonth / $cutoffDay;
                    }
                }
            }

            $partialFlags[] = $isPartial;
            $cutoffLabels[] = $cutoffLabel;

            $lastIdx = count($ytdLabels) - 1;
            foreach (array_keys($metrics) as $mk) {
                if ($isPartial && $projectionFactor && in_array($mk, $volumeMetricKeys, true) && $metrics[$mk][$lastIdx] > 0) {
                    $projectedMetrics[$mk][] = round($metrics[$mk][$lastIdx] * $projectionFactor, 2);
                } else {
                    $projectedMetrics[$mk][] = null;
                }
            }
        }

        return [
            "year" => $year,
            "labels" => $ytdLabels,
            "vessel_counts" => $ytdVesselCounts,
            "vessel_details" => $ytdVesselDetails,
            "partial_flags" => $partialFlags,
            "cutoff_labels" => $cutoffLabels,
            "mfo" => $metrics["mfo"],
            "hsd" => $metrics["hsd"],
            "metrics" => $metrics,
            "projected_metrics" => $projectedMetrics,
        ];
    }

    private function buildSisterAnalysisData(Carbon $monthStart, Carbon $monthEnd): array
    {
        $year = $monthStart->year;
        $reportMonth = $monthStart->format("Y-m");
        $yearStart = Carbon::createFromDate($year, 1, 1, "Asia/Jakarta")->startOfDay();

        $ytdMonths = [];
        $ytdLabels = [];
        for ($m = 1; $m <= $monthStart->month; $m++) {
            $dt = Carbon::createFromDate($year, $m, 1, "Asia/Jakarta");
            $ytdMonths[] = $dt->format("Y-m");
            $ytdLabels[] = $dt->locale("id")->translatedFormat("M");
        }

        $sisterTypes = VesselSisterType::with([
            "vessels" => fn($query) => $query->whereNotIn("vessel_id", self::EXCLUDED_VESSEL_IDS),
        ])
            ->orderBy("is_non_sister")
            ->orderBy("sort_order")
            ->orderBy("id")
            ->get();

        $rawMonthly = VesselConsumptionDaily::query()
            ->select("vessel_id")
            ->selectRaw('DATE_FORMAT(report_date, "%Y-%m") as ym')
            ->selectRaw("SUM(COALESCE(me_mfo, 0)) as me_mfo")
            ->selectRaw("SUM(COALESCE(me_hsd, 0)) as me_hsd")
            ->selectRaw("SUM(COALESCE(ae_mfo, 0)) as ae_mfo")
            ->selectRaw("SUM(COALESCE(ae_hsd, 0)) as ae_hsd")
            ->selectRaw("SUM(COALESCE(boiler_hsd, 0)) as boiler_hsd")
            ->selectRaw("SUM(COALESCE(boiler_mfo, 0)) as boiler_mfo")
            ->selectRaw("SUM(COALESCE(genset_consum_hsd, 0)) as genset_consum_hsd")
            ->selectRaw("COUNT(DISTINCT DATE(report_date)) as total_days")
            ->selectRaw("SUM(CASE WHEN LOWER(session_type) = 'sea' THEN LEAST(24.0, GREATEST(0.0, COALESCE(steam_time, 0))) ELSE 0 END) as eff_steam_time")
            ->selectRaw("SUM(CASE WHEN LOWER(session_type) = 'sea' AND COALESCE(steam_dist, 0) > 0 THEN COALESCE(steam_dist, 0) ELSE 0 END) as total_steam_dist")
            ->selectRaw("SUM(CASE WHEN LOWER(session_type) = 'sea' AND COALESCE(steam_dist, 0) > 0 THEN (CASE WHEN COALESCE(me_mfo, 0) > 0 THEN COALESCE(me_mfo, 0) ELSE COALESCE(me_hsd, 0) END) ELSE 0 END) as me_fuel_for_dist")
            ->whereBetween("report_date", [
                $yearStart->toDateString(),
                $monthEnd->toDateString(),
            ])
            ->whereNotIn("vessel_id", self::EXCLUDED_VESSEL_IDS)
            ->groupBy("vessel_id", "ym")
            ->get();

        $emptyMetrics = [
            "total_mfo" => 0.0,
            "total_hsd" => 0.0,
            "me_mfo" => 0.0,
            "me_hsd" => 0.0,
            "ae_mfo" => 0.0,
            "ae_hsd" => 0.0,
            "boiler_hsd" => 0.0,
            "boiler_mfo" => 0.0,
            "genset_consum_hsd" => 0.0,
            "total_me" => 0.0,
            "total_ae" => 0.0,
            "total_steam_time" => 0.0,
            "total_steam_dist" => 0.0,
            "me_fuel_for_dist" => 0.0,
            "total_days" => 0,
            "avg_me_per_hour" => 0.0,
            "avg_me_per_day" => 0.0,
            "avg_ae_per_day" => 0.0,
            "avg_l_nm" => 0.0,
            "tc1_rpm" => null,
            "tc2_rpm" => null,
            "scav_air_press" => null,
            "exh_me_temp_min" => null,
            "exh_me_temp_max" => null,
            "exh_me_temp_spread" => null,
            "has_data" => false,
        ];

        $vesselMonthMap = [];
        foreach ($rawMonthly as $row) {
            $vid = strtoupper(trim((string) $row->vessel_id));
            $ym = (string) $row->ym;

            $meMfo = round((float) $row->me_mfo, 2);
            $meHsd = round((float) $row->me_hsd, 2);
            $aeMfo = round((float) $row->ae_mfo, 2);
            $aeHsd = round((float) $row->ae_hsd, 2);
            $boilerHsd = round((float) $row->boiler_hsd, 2);
            $boilerMfo = round((float) $row->boiler_mfo, 2);
            $gensetHsd = round((float) $row->genset_consum_hsd, 2);

            $totalMfo = round($meMfo + $aeMfo + $boilerMfo, 2);
            $totalHsd = round($meHsd + $aeHsd + $boilerHsd + $gensetHsd, 2);
            $totalMe = round($meMfo + $meHsd, 2);
            $totalAe = round($aeMfo + $aeHsd + $gensetHsd, 2);

            $totalDays = (int) $row->total_days;
            $steamTime = round((float) $row->eff_steam_time, 2);
            $steamDist = round((float) $row->total_steam_dist, 2);
            $meFuelForDist = round((float) $row->me_fuel_for_dist, 2);

            $avgMePerHour = $steamTime > 0 ? round($totalMe / $steamTime, 2) : 0.0;
            $avgMePerDay = round($avgMePerHour * 24.0, 2);
            $avgAePerDay = $totalDays > 0 ? round($totalAe / $totalDays, 2) : 0.0;
            $avgLNm = $steamDist > 0 ? round($meFuelForDist / $steamDist, 2) : 0.0;

            $vesselMonthMap[$vid][$ym] = [
                "total_mfo" => $totalMfo,
                "total_hsd" => $totalHsd,
                "me_mfo" => $meMfo,
                "me_hsd" => $meHsd,
                "ae_mfo" => $aeMfo,
                "ae_hsd" => $aeHsd,
                "boiler_hsd" => $boilerHsd,
                "boiler_mfo" => $boilerMfo,
                "genset_consum_hsd" => $gensetHsd,
                "total_me" => $totalMe,
                "total_ae" => $totalAe,
                "total_steam_time" => $steamTime,
                "total_steam_dist" => $steamDist,
                "me_fuel_for_dist" => $meFuelForDist,
                "total_days" => $totalDays,
                "avg_me_per_hour" => $avgMePerHour,
                "avg_me_per_day" => $avgMePerDay,
                "avg_ae_per_day" => $avgAePerDay,
                "avg_l_nm" => $avgLNm,
                "tc1_rpm" => null,
                "tc2_rpm" => null,
                "scav_air_press" => null,
                "exh_me_temp_min" => null,
                "exh_me_temp_max" => null,
                "exh_me_temp_spread" => null,
                "has_data" => ($totalDays > 0 || $totalMfo > 0 || $totalHsd > 0),
            ];
        }

        $rawTelemetry = VesselConsumptionDaily::query()
            ->select("vessel_id", "me_tc_rpm", "me_tc_no2_rpm", "scav_air_press", "exh_me_temp_unit_min_max")
            ->selectRaw('DATE_FORMAT(report_date, "%Y-%m") as ym')
            ->whereRaw("LOWER(session_type) = 'sea'")
            ->whereBetween("report_date", [
                $yearStart->toDateString(),
                $monthEnd->toDateString(),
            ])
            ->whereNotIn("vessel_id", self::EXCLUDED_VESSEL_IDS)
            ->where(function ($query) {
                $query->where("me_tc_rpm", ">", 0)
                    ->orWhere("me_tc_no2_rpm", ">", 0)
                    ->orWhere("scav_air_press", ">", 0)
                    ->orWhere(function ($q) {
                        $q->whereNotNull("exh_me_temp_unit_min_max")
                            ->whereRaw("TRIM(exh_me_temp_unit_min_max) != ''");
                    });
            })
            ->get();

        $telemetrySamples = [];
        foreach ($rawTelemetry as $tRow) {
            $vid = strtoupper(trim((string) $tRow->vessel_id));
            $ym = (string) $tRow->ym;

            if (is_numeric($tRow->me_tc_rpm) && (float) $tRow->me_tc_rpm > 0.0) {
                $telemetrySamples[$vid][$ym]["tc1_rpm"][] = (float) $tRow->me_tc_rpm;
            }
            if (is_numeric($tRow->me_tc_no2_rpm) && (float) $tRow->me_tc_no2_rpm > 0.0) {
                $telemetrySamples[$vid][$ym]["tc2_rpm"][] = (float) $tRow->me_tc_no2_rpm;
            }
            if (is_numeric($tRow->scav_air_press)) {
                $scav = (float) $tRow->scav_air_press;
                if ($scav > 0.0 && $scav <= 10.0) {
                    $telemetrySamples[$vid][$ym]["scav_air_press"][] = $scav;
                }
            }
            if ($tRow->exh_me_temp_unit_min_max !== null && trim((string) $tRow->exh_me_temp_unit_min_max) !== "") {
                [$exhMin, $exhMax] = AtSeaAssessment::parseMinMax($tRow->exh_me_temp_unit_min_max);
                if ($exhMin !== null && $exhMax !== null) {
                    $telemetrySamples[$vid][$ym]["exh_me_temp_min"][] = $exhMin;
                    $telemetrySamples[$vid][$ym]["exh_me_temp_max"][] = $exhMax;
                    $telemetrySamples[$vid][$ym]["exh_me_temp_spread"][] = $exhMax - $exhMin;
                }
            }
        }

        $telemetryPrecision = [
            "tc1_rpm" => 0,
            "tc2_rpm" => 0,
            "scav_air_press" => 2,
            "exh_me_temp_min" => 0,
            "exh_me_temp_max" => 0,
            "exh_me_temp_spread" => 0,
        ];

        foreach ($telemetrySamples as $vid => $monthsData) {
            foreach ($monthsData as $ym => $samples) {
                if (!isset($vesselMonthMap[$vid][$ym])) {
                    $vesselMonthMap[$vid][$ym] = $emptyMetrics;
                }
                foreach ($telemetryPrecision as $tKey => $decimals) {
                    $median = $this->computeMedian($samples[$tKey] ?? []);
                    $vesselMonthMap[$vid][$ym][$tKey] = $median !== null ? round($median, $decimals) : null;
                }
            }
        }

        $volumeKeys = [
            "total_mfo",
            "total_hsd",
            "me_mfo",
            "me_hsd",
            "ae_mfo",
            "ae_hsd",
            "boiler_hsd",
            "boiler_mfo",
            "genset_consum_hsd",
            "total_me",
            "total_ae",
            "total_steam_time",
            "total_steam_dist",
        ];

        $rateKeys = [
            "avg_me_per_hour",
            "avg_me_per_day",
            "avg_ae_per_day",
            "avg_l_nm",
        ];

        $telemetryKeys = array_keys($telemetryPrecision);
        $telemetryDeviationKeys = [
            "tc1_rpm",
            "tc2_rpm",
            "scav_air_press",
            "exh_me_temp_max",
        ];

        $ytdMetricMap = [
            "mfo" => "total_mfo",
            "hsd" => "total_hsd",
            "me_mfo" => "me_mfo",
            "ae_mfo" => "ae_mfo",
            "me_hsd" => "me_hsd",
            "ae_hsd" => "ae_hsd",
            "avg_me_per_hour" => "avg_me_per_hour",
            "avg_ae_per_day" => "avg_ae_per_day",
            "avg_l_nm" => "avg_l_nm",
            "tc1_rpm" => "tc1_rpm",
            "tc2_rpm" => "tc2_rpm",
            "scav_air_press" => "scav_air_press",
            "exh_me_temp_max" => "exh_me_temp_max",
        ];

        $typesPayload = [];
        $regularTypesCount = 0;
        $activeRegularTypesCount = 0;
        $totalSisterVesselsCount = 0;
        $activeSisterVesselsCount = 0;
        $sisterTotalMfo = 0.0;
        $sisterTotalHsd = 0.0;
        $nonSisterTotalMfo = 0.0;
        $nonSisterTotalHsd = 0.0;

        foreach ($sisterTypes as $sisterType) {
            $isNonSister = (bool) $sisterType->is_non_sister;
            $vessels = $sisterType->vessels;
            $vesselCount = $vessels->count();
            $activeVesselCount = 0;

            $groupTotals = array_fill_keys($volumeKeys, 0.0);
            $groupTotals["total_days"] = 0;

            $rateBuckets = array_fill_keys($rateKeys, []);
            $telemetryBuckets = array_fill_keys($telemetryKeys, []);
            $hasTc2 = false;
            $hasEngineTelemetry = false;

            $vesselsPayload = [];

            foreach ($vessels as $vessel) {
                $vid = strtoupper(trim((string) $vessel->vessel_id));
                $currentMetrics = $vesselMonthMap[$vid][$reportMonth] ?? $emptyMetrics;

                if ($currentMetrics["has_data"]) {
                    $activeVesselCount++;
                }

                foreach ($volumeKeys as $vk) {
                    $groupTotals[$vk] = round($groupTotals[$vk] + (float) $currentMetrics[$vk], 2);
                }
                $groupTotals["total_days"] += (int) $currentMetrics["total_days"];

                foreach ($rateKeys as $rk) {
                    if ($currentMetrics[$rk] > 0) {
                        $rateBuckets[$rk][] = (float) $currentMetrics[$rk];
                    }
                }

                foreach ($telemetryKeys as $tk) {
                    if ($currentMetrics[$tk] !== null) {
                        $telemetryBuckets[$tk][] = (float) $currentMetrics[$tk];
                    }
                }

                if (
                    $currentMetrics["tc1_rpm"] !== null
                    || $currentMetrics["tc2_rpm"] !== null
                    || $currentMetrics["scav_air_press"] !== null
                    || $currentMetrics["exh_me_temp_max"] !== null
                ) {
                    $hasEngineTelemetry = true;
                }

                $vesselYtd = [];
                foreach ($ytdMetricMap as $ytdKey => $sourceKey) {
                    $isTelemetry = in_array($sourceKey, $telemetryKeys, true);
                    $series = [];
                    foreach ($ytdMonths as $ym) {
                        $mData = $vesselMonthMap[$vid][$ym] ?? $emptyMetrics;
                        if ($isTelemetry) {
                            $val = $mData[$sourceKey] !== null ? (float) $mData[$sourceKey] : null;
                            if ($sourceKey === "tc2_rpm" && $val !== null) {
                                $hasTc2 = true;
                            }
                            $series[] = $val;
                        } else {
                            $series[] = (float) $mData[$sourceKey];
                        }
                    }
                    $vesselYtd[$ytdKey] = $series;
                }

                $vesselsPayload[] = [
                    "vessel_id" => $vid,
                    "vessel_name" => $vessel->vessel_name,
                    "vc_main_power" => $vessel->vc_main_power,
                    "has_data" => $currentMetrics["has_data"],
                    "metrics" => $currentMetrics,
                    "deviations" => [],
                    "ytd" => $vesselYtd,
                ];
            }

            $groupAverages = [];
            foreach ($volumeKeys as $vk) {
                $groupAverages[$vk] = $activeVesselCount > 0
                    ? round($groupTotals[$vk] / $activeVesselCount, 2)
                    : 0.0;
            }
            $groupAverages["total_days"] = $activeVesselCount > 0
                ? round($groupTotals["total_days"] / $activeVesselCount, 1)
                : 0.0;

            foreach ($rateKeys as $rk) {
                $vals = $rateBuckets[$rk];
                $groupAverages[$rk] = count($vals) > 0
                    ? round(array_sum($vals) / count($vals), 2)
                    : 0.0;
            }

            foreach ($telemetryKeys as $tk) {
                $vals = $telemetryBuckets[$tk];
                $groupAverages[$tk] = count($vals) > 0
                    ? round(array_sum($vals) / count($vals), $telemetryPrecision[$tk])
                    : null;
            }

            $deviationKeys = array_merge($volumeKeys, $rateKeys);
            foreach ($vesselsPayload as &$vItem) {
                $devs = [];
                foreach ($deviationKeys as $dk) {
                    $vVal = (float) ($vItem["metrics"][$dk] ?? 0);
                    $gAvg = (float) ($groupAverages[$dk] ?? 0);
                    if ($vItem["has_data"] && $vVal > 0 && $gAvg > 0) {
                        $devs[$dk] = round((($vVal - $gAvg) / $gAvg) * 100.0, 1);
                    } else {
                        $devs[$dk] = null;
                    }
                }
                foreach ($telemetryDeviationKeys as $dk) {
                    $vVal = $vItem["metrics"][$dk] ?? null;
                    $gAvg = $groupAverages[$dk] ?? null;
                    if ($vVal !== null && $gAvg !== null && (float) $gAvg > 0.0) {
                        $devs[$dk] = round((((float) $vVal - (float) $gAvg) / (float) $gAvg) * 100.0, 1);
                    } else {
                        $devs[$dk] = null;
                    }
                }
                $vItem["deviations"] = $devs;
            }
            unset($vItem);

            // Group YTD series (total & average per active vessel per month)
            $ytdGroupTotal = [];
            $ytdGroupAvg = [];
            foreach ($ytdMetricMap as $ytdKey => $sourceKey) {
                $totalSeries = [];
                $avgSeries = [];
                $isRate = in_array($sourceKey, $rateKeys, true);
                $isTelemetry = in_array($sourceKey, $telemetryKeys, true);

                foreach ($ytdMonths as $mIdx => $ym) {
                    $mSum = 0.0;
                    $mCount = 0;
                    foreach ($vessels as $vessel) {
                        $vid = strtoupper(trim((string) $vessel->vessel_id));
                        $mData = $vesselMonthMap[$vid][$ym] ?? $emptyMetrics;
                        if ($isTelemetry) {
                            $val = $mData[$sourceKey];
                            if ($val !== null) {
                                $mSum += (float) $val;
                                $mCount++;
                            }
                        } else {
                            $val = (float) $mData[$sourceKey];
                            $mSum += $val;
                            if ($isRate) {
                                if ($val > 0) {
                                    $mCount++;
                                }
                            } else {
                                if ($mData["has_data"]) {
                                    $mCount++;
                                }
                            }
                        }
                    }

                    if ($isTelemetry) {
                        $totalSeries[] = null;
                        $avgSeries[] = $mCount > 0 ? round($mSum / $mCount, $telemetryPrecision[$sourceKey]) : null;
                    } else {
                        $totalSeries[] = round($mSum, 2);
                        $avgSeries[] = $mCount > 0 ? round($mSum / $mCount, 2) : 0.0;
                    }
                }

                $ytdGroupTotal[$ytdKey] = $totalSeries;
                $ytdGroupAvg[$ytdKey] = $avgSeries;
            }

            if (!$isNonSister) {
                $regularTypesCount++;
                if ($activeVesselCount > 0) {
                    $activeRegularTypesCount++;
                }
                $totalSisterVesselsCount += $vesselCount;
                $activeSisterVesselsCount += $activeVesselCount;
                $sisterTotalMfo = round($sisterTotalMfo + $groupTotals["total_mfo"], 2);
                $sisterTotalHsd = round($sisterTotalHsd + $groupTotals["total_hsd"], 2);
            } else {
                $nonSisterTotalMfo = round($nonSisterTotalMfo + $groupTotals["total_mfo"], 2);
                $nonSisterTotalHsd = round($nonSisterTotalHsd + $groupTotals["total_hsd"], 2);
            }

            $typesPayload[] = [
                "id" => $sisterType->id,
                "name" => $sisterType->name,
                "description" => $sisterType->description,
                "is_non_sister" => $isNonSister,
                "has_tc2" => $hasTc2,
                "has_engine_telemetry" => $hasEngineTelemetry,
                "vessel_count" => $vesselCount,
                "active_vessel_count" => $activeVesselCount,
                "totals" => $groupTotals,
                "averages" => $groupAverages,
                "mfo_breakdown" => [
                    "boiler" => $groupTotals["boiler_mfo"],
                    "me" => $groupTotals["me_mfo"],
                    "ae" => $groupTotals["ae_mfo"],
                ],
                "hsd_breakdown" => [
                    "boiler" => $groupTotals["boiler_hsd"],
                    "me" => $groupTotals["me_hsd"],
                    "ae" => $groupTotals["ae_hsd"],
                    "genset" => $groupTotals["genset_consum_hsd"],
                ],
                "ytd_group" => [
                    "total" => $ytdGroupTotal,
                    "avg" => $ytdGroupAvg,
                ],
                "vessels" => $vesselsPayload,
            ];
        }

        $regularActiveTypes = array_values(array_filter(
            $typesPayload,
            fn($t) => !$t["is_non_sister"] && $t["active_vessel_count"] > 0
        ));

        $highestMfoType = null;
        if (!empty($regularActiveTypes)) {
            $sortedByAvgMfo = $regularActiveTypes;
            usort($sortedByAvgMfo, fn($a, $b) => $b["averages"]["total_mfo"] <=> $a["averages"]["total_mfo"]);
            $top = $sortedByAvgMfo[0];
            if ($top["averages"]["total_mfo"] > 0) {
                $highestMfoType = [
                    "id" => $top["id"],
                    "name" => $top["name"],
                    "total_mfo" => $top["totals"]["total_mfo"],
                    "avg_mfo" => $top["averages"]["total_mfo"],
                ];
            }
        }

        $bestLnmType = null;
        $typesWithLnm = array_values(array_filter(
            $regularActiveTypes,
            fn($t) => $t["averages"]["avg_l_nm"] > 0
        ));
        if (!empty($typesWithLnm)) {
            usort($typesWithLnm, fn($a, $b) => $a["averages"]["avg_l_nm"] <=> $b["averages"]["avg_l_nm"]);
            $best = $typesWithLnm[0];
            $bestLnmType = [
                "id" => $best["id"],
                "name" => $best["name"],
                "avg_l_nm" => $best["averages"]["avg_l_nm"],
            ];
        }

        return [
            "year" => $year,
            "report_month" => $reportMonth,
            "report_month_label" => $monthStart->locale("id")->translatedFormat("F Y"),
            "ytd_labels" => $ytdLabels,
            "kpi" => [
                "total_sister_types" => $regularTypesCount,
                "active_sister_types" => $activeRegularTypesCount,
                "total_sister_vessels" => $totalSisterVesselsCount,
                "active_sister_vessels" => $activeSisterVesselsCount,
                "sister_total_mfo" => $sisterTotalMfo,
                "sister_total_hsd" => $sisterTotalHsd,
                "non_sister_total_mfo" => $nonSisterTotalMfo,
                "non_sister_total_hsd" => $nonSisterTotalHsd,
                "highest_mfo_type" => $highestMfoType,
                "best_lnm_type" => $bestLnmType,
            ],
            "types" => $typesPayload,
        ];
    }

    /**
     * @param  list<float>  $values
     */
    private function computeMedian(array $values): ?float
    {
        $count = count($values);
        if ($count === 0) {
            return null;
        }

        sort($values, SORT_NUMERIC);
        $middle = intdiv($count, 2);

        if ($count % 2 === 1) {
            return (float) $values[$middle];
        }

        return ((float) $values[$middle - 1] + (float) $values[$middle]) / 2.0;
    }

    public function exportMonthly(Request $request)
    {
        $request->validate([
            'report_month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);

        $reportMonth = $request->input('report_month', now('Asia/Jakarta')->format('Y-m'));
        $monthStart = Carbon::createFromFormat('!Y-m', $reportMonth, 'Asia/Jakarta')->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $monthLabel = $monthStart->locale('id')->translatedFormat('F Y');

        $consumptions = VesselConsumptionDaily::query()
            ->select('vessel_id')
            ->selectRaw('SUM(me_mfo) as me_mfo')
            ->selectRaw('SUM(me_hsd) as me_hsd')
            ->selectRaw('SUM(ae_mfo) as ae_mfo')
            ->selectRaw('SUM(ae_hsd) as ae_hsd')
            ->selectRaw('SUM(boiler_hsd) as boiler_hsd')
            ->selectRaw('SUM(boiler_mfo) as boiler_mfo')
            ->selectRaw('SUM(genset_consum_hsd) as genset_consum_hsd')
            ->whereBetween('report_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->whereNotIn('vessel_id', self::EXCLUDED_VESSEL_IDS)
            ->groupBy('vessel_id')
            ->orderBy('vessel_id')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Konsumsi Bulanan');

        // Judul Laporan
        $sheet->setCellValue('A1', 'LAPORAN KONSUMSI BUNKER - ' . strtoupper($monthLabel));
        $sheet->mergeCells('A1:I1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        // Header Kolom
        $headers = [
            'No', 'Vessel ID', 'ME MFO', 'ME HSD', 
            'AE MFO', 'AE HSD', 'Boiler HSD', 'Boiler MFO', 
            'Genset Consumption'
        ];
        $sheet->fromArray($headers, null, 'A3');
        $sheet->getStyle('A3:I3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F2937']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // Baris Data
        $rowIndex = 4;
        foreach ($consumptions as $idx => $c) {
            $row = [
                $idx + 1,
                $c->vessel_id,
                (float) $c->me_mfo,
                (float) $c->me_hsd,
                (float) $c->ae_mfo,
                (float) $c->ae_hsd,
                (float) $c->boiler_hsd,
                (float) $c->boiler_mfo,
                (float) $c->genset_consum_hsd,
            ];
            $sheet->fromArray($row, null, "A{$rowIndex}");
            $rowIndex++;
        }

        // Baris Total Akumulasi
        $totalRow = [
            'Total', '',
            (float) $consumptions->sum('me_mfo'),
            (float) $consumptions->sum('me_hsd'),
            (float) $consumptions->sum('ae_mfo'),
            (float) $consumptions->sum('ae_hsd'),
            (float) $consumptions->sum('boiler_hsd'),
            (float) $consumptions->sum('boiler_mfo'),
            (float) $consumptions->sum('genset_consum_hsd'),
        ];
        $sheet->fromArray($totalRow, null, "A{$rowIndex}");
        $sheet->mergeCells("A{$rowIndex}:B{$rowIndex}");
        $sheet->getStyle("A{$rowIndex}:I{$rowIndex}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E0F2FE']],
        ]);

        foreach (range('A', 'I') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $fileName = "Konsumsi_Bulanan_{$reportMonth}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function syncDate(Request $request, UnifiedReportSync $unifiedSync)
    {
        Gate::authorize('admin-access');

        $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $targetDate = Carbon::createFromFormat('Y-m-d', $request->input('date'), 'Asia/Jakarta')->startOfDay();
        $nowJakarta = Carbon::now('Asia/Jakarta');

        if ($targetDate->isToday() && $nowJakarta->hour < ReportCoverage::DAILY_SYNC_READY_HOUR) {
            return redirect()->back()->with('error', sprintf('Sinkronisasi manual untuk hari ini baru dapat dilakukan setelah pukul %02d:00 WIB.', ReportCoverage::DAILY_SYNC_READY_HOUR));
        }

        try {
            $result = $unifiedSync->run($targetDate, $targetDate);
            $docs = $result['documents'] ?? [];

            if ($docs !== [] && ($result['total_failed'] ?? 0) >= count($docs)) {
                $firstError = collect($docs)->pluck('error')->filter()->first() ?? 'Gagal menghubungi server API.';

                return redirect()->back()->with('error', 'Gagal sinkronisasi data dari API: ' . $firstError);
            }

            $stored = static fn (array $doc): int => ($doc['new'] ?? 0) + ($doc['updated'] ?? 0) + ($doc['unchanged'] ?? 0);
            $partialNote = ($result['total_failed'] ?? 0) > 0
                ? sprintf(' (%d dari %d jenis laporan gagal).', $result['total_failed'], count($docs))
                : '.';

            return redirect()->back()->with('success', sprintf(
                'Sinkronisasi tanggal %s selesai: %d Arrival, %d Departure, %d At Sea, %d In Port (%d baru, %d diperbarui)%s',
                $targetDate->format('d/m/Y'),
                $stored($docs['kedatangan'] ?? []),
                $stored($docs['keberangkatan'] ?? []),
                $stored($docs['di_laut'] ?? []),
                $stored($docs['di_pelabuhan'] ?? []),
                $result['total_new'] ?? 0,
                $result['total_updated'] ?? 0,
                $partialNote
            ));
        } catch (\Throwable $e) {
            report($e);

            return redirect()->back()->with('error', 'Gagal sinkronisasi data dari API: ' . $e->getMessage());
        }
    }
}
