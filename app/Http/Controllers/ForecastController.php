<?php

namespace App\Http\Controllers;

use App\Models\Voyage;
use App\Services\ForecastService;
use App\Services\MaritimeReportService;
use App\Services\MaritimeNames;
use Illuminate\Http\Request;
use Throwable;

class ForecastController extends Controller
{
    public function index(Request $request, ForecastService $forecast, MaritimeReportService $reports)
    {
        $prediction = null;
        $dailyPrediction = null;
        $error = null;

        if ($request->isMethod('post')) {
            if ($request->input('form') === 'daily') {
                $dailyInput = $request->validate([
                    'vessel_id' => ['required', 'string', 'max:20'],
                    'ship_speed' => ['required', 'numeric', 'min:6', 'max:20'],
                    'steam_time' => ['required', 'numeric', 'min:5', 'max:48'],
                    'planned_month' => ['nullable', 'integer', 'between:1,12'],
                ]);

                try {
                    $dailyPrediction = $forecast->predictDaily([
                        'vessel_id' => strtoupper(trim($dailyInput['vessel_id'])),
                        'ship_speed' => (float) $dailyInput['ship_speed'],
                        'steam_time' => (float) $dailyInput['steam_time'],
                        'month' => (int) ($dailyInput['planned_month'] ?? now()->month),
                    ]);
                    $dailyPrediction['planned_month'] = (int) ($dailyInput['planned_month'] ?? now()->month);
                } catch (Throwable $exception) {
                    report($exception);
                    $error = 'Model harian belum tersedia. Latih dulu lewat tombol di atas.';
                }
            } else {
                $input = $request->validate([
                'vessel_id' => ['required', 'string', 'max:20'],
                'departure_port' => ['required', 'string', 'max:255'],
                'destination' => ['required', 'string', 'max:255', 'different:departure_port'],
                'distance_nm' => ['required', 'numeric', 'gt:0', 'max:20000'],
                'planned_speed' => ['required', 'numeric', 'min:6', 'max:20'],
                'planned_month' => ['nullable', 'integer', 'between:1,12'],
                'rob_mfo' => ['nullable', 'numeric', 'min:0'],
                'rob_hsd' => ['nullable', 'numeric', 'min:0'],
            ]);
            $input['departure_port'] = MaritimeNames::port($input['departure_port']);
            $input['destination'] = MaritimeNames::port($input['destination']);
            if ($input['departure_port'] === $input['destination']) {
                throw \Illuminate\Validation\ValidationException::withMessages(['destination' => 'Asal dan tujuan baku harus berbeda.']);
            }

            try {
                $prediction = $forecast->predict([
                    'vessel_id' => strtoupper(trim($input['vessel_id'])),
                    'departure_port' => strtoupper(trim($input['departure_port'])),
                    'destination' => strtoupper(trim($input['destination'])),
                    'distance_nm' => (float) $input['distance_nm'],
                    'month' => (int) ($input['planned_month'] ?? now()->month),
                ]);
                $prediction['additional_mfo_p90'] = isset($input['rob_mfo'])
                    ? max(0, ceil(($prediction['total_mfo']['p90'] - $input['rob_mfo']) / 1000) * 1000) : null;
                $prediction['additional_hsd_p90'] = isset($input['rob_hsd'])
                    ? max(0, ceil(($prediction['total_hsd']['p90'] - $input['rob_hsd']) / 1000) * 1000) : null;
                $prediction['sea_crosscheck'] = null;
                try {
                    $seaDay = $forecast->predictDaily([
                        'vessel_id' => strtoupper(trim($input['vessel_id'])),
                        'ship_speed' => (float) $input['planned_speed'],
                        'steam_time' => 24,
                        'month' => (int) ($input['planned_month'] ?? now()->month),
                    ]);
                    $seaDays = (float) $input['distance_nm'] / (float) $input['planned_speed'] / 24;
                    $prediction['sea_crosscheck'] = [
                        'planned_speed' => (float) $input['planned_speed'],
                        'planned_month' => (int) ($input['planned_month'] ?? now()->month),
                        'sea_hours' => round($seaDays * 24, 1),
                        'mfo_p50' => round($seaDay['mfo']['p50'] * $seaDays),
                        'hsd_p50' => round($seaDay['hsd']['p50'] * $seaDays),
                        'mfo_p90' => round($seaDay['mfo']['p90'] * $seaDays),
                        'hsd_p90' => round($seaDay['hsd']['p90'] * $seaDays),
                    ];
                $prediction['engine_reference'] = $this->engineReference(
                    $reports,
                    strtoupper(trim($input['vessel_id'])),
                    strtoupper(trim($input['departure_port'])),
                    strtoupper(trim($input['destination']))
                );
                } catch (Throwable $exception) {
                    report($exception);
                }
            } catch (Throwable $exception) {
                report($exception);
                $error = 'Forecast belum tersedia. Pastikan model sudah dilatih dan layanan forecast aktif.';
            }
            }
        }

        $validity = app(\App\Services\VoyageValidity::class);
        $routes = Voyage::query()->whereRaw($validity->sql('voyages'), $validity->bindings())
            ->selectRaw('departure_port, destination, ROUND(AVG(distance_nm), 2) AS distance_nm, COUNT(*) AS samples')
            ->whereNotNull('distance_nm')->whereNotNull('departure_payload')
            ->groupBy('departure_port', 'destination')
            ->orderByDesc('samples')
            ->limit(100)
            ->get();

        return view('pages.forecasting', [
            'prediction' => $prediction,
            'dailyPrediction' => $dailyPrediction,
            'error' => $error,
            'routes' => $routes,
            'vessels' => Voyage::query()->distinct()->orderBy('vessel_id')->pluck('vessel_id'),
        ]);
    }

    private function engineReference(MaritimeReportService $reports, string $vesselId, string $origin, string $destination): array
    {
        $history = Voyage::query()->where('vessel_id', $vesselId)->where('departure_port', $origin)
            ->where('destination', $destination)->whereNotNull('departure_payload')
            ->where('arrival_at', '<=', today('Asia/Jakarta')->endOfDay()->toDateTimeString())
            ->orderByDesc('arrival_at')->limit(200)->get();
        $total = ['me' => 0.0, 'ae' => 0.0, 'other' => 0.0];
        foreach ($history as $row) {
            $toArray = fn ($value) => is_array($value) ? $value : (json_decode($value ?? '', true) ?: []);
            $engines = $reports->engineFuelTotal($toArray($row->arrival_payload), $toArray($row->departure_payload));
            $total['me'] += $engines['me'];
            $total['ae'] += $engines['ae'];
            $total['other'] += $engines['other'];
        }
        $count = $history->count();

        return ['me' => $count > 0 ? round($total['me'] / $count) : 0,
            'ae' => $count > 0 ? round($total['ae'] / $count) : 0,
            'other' => $count > 0 ? round($total['other'] / $count) : 0,
            'samples' => $count];
    }

    public function train(Request $request, ForecastService $forecast)
    {
        try {
            $metrics = $forecast->train();

            return back()->with('success', 'Model dilatih dari '.$metrics['training_rows'].' voyage dan '.$metrics['daily_training_rows'].' laporan At Sea. Periksa hasil validasi sebelum digunakan.');
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['training' => 'Training gagal: '.$exception->getMessage()]);
        }
    }
}
