<?php

namespace App\Http\Controllers;

use App\Models\Voyage;
use App\Services\ForecastService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class ForecastController extends Controller
{
    public function index(Request $request, ForecastService $forecast)
    {
        $prediction = null;
        $dailyPrediction = null;
        $error = null;

        if ($request->isMethod('post')) {
            if ($request->input('form') === 'daily') {
                $dailyInput = $request->validate([
                    'vessel_id' => ['required', 'string', 'max:20'],
                    'ship_speed' => ['required', 'numeric', 'min:1', 'max:40'],
                    'steam_time' => ['required', 'numeric', 'gt:0', 'max:48'],
                ]);

                try {
                    $dailyPrediction = $forecast->predictDaily([
                        'vessel_id' => strtoupper(trim($dailyInput['vessel_id'])),
                        'ship_speed' => (float) $dailyInput['ship_speed'],
                        'steam_time' => (float) $dailyInput['steam_time'],
                        'month' => now()->month,
                    ]);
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
                'rob_mfo' => ['nullable', 'numeric', 'min:0'],
                'rob_hsd' => ['nullable', 'numeric', 'min:0'],
            ]);

            try {
                $prediction = $forecast->predict([
                    'vessel_id' => strtoupper(trim($input['vessel_id'])),
                    'departure_port' => strtoupper(trim($input['departure_port'])),
                    'destination' => strtoupper(trim($input['destination'])),
                    'distance_nm' => (float) $input['distance_nm'],
                    'month' => now()->month,
                ]);
                $prediction['recommended_mfo'] = max(0, ceil(($prediction['total_mfo']['p90'] - ($input['rob_mfo'] ?? 0)) / 1000) * 1000);
                $prediction['recommended_hsd'] = max(0, ceil(($prediction['total_hsd']['p90'] - ($input['rob_hsd'] ?? 0)) / 1000) * 1000);
            } catch (Throwable $exception) {
                report($exception);
                $error = 'Forecast belum tersedia. Pastikan model sudah dilatih dan layanan forecast aktif.';
            }
            }
        }

        $routes = Voyage::query()
            ->selectRaw('departure_port, destination, ROUND(AVG(distance_nm), 2) AS distance_nm, COUNT(*) AS samples')
            ->whereNotNull('distance_nm')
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
            'reportAnalysis' => DB::table('vessel_consumption_daily')
                ->selectRaw("vessel_id,
                    SUM(session_type = 'sea') AS sea_days,
                    SUM(session_type = 'port') AS port_days,
                    ROUND(SUM(IF(session_type = 'sea', me_mfo + ae_mfo + boiler_mfo, 0))) AS sea_mfo,
                    ROUND(SUM(IF(session_type = 'sea', me_hsd + ae_hsd, 0))) AS sea_hsd,
                    ROUND(AVG(IF(session_type = 'sea', ship_speed, NULL)), 1) AS avg_speed")
                ->groupBy('vessel_id')
                ->orderByDesc('sea_mfo')
                ->limit(15)
                ->get(),
            'voyageCounts' => Voyage::query()
                ->selectRaw('vessel_id, COUNT(*) AS c')
                ->groupBy('vessel_id')
                ->pluck('c', 'vessel_id'),
        ]);
    }

    public function train(Request $request, ForecastService $forecast)
    {
        try {
            if ($request->input('scope') === 'daily') {
                $metrics = $forecast->trainDaily();

                return back()->with('success', 'Model harian selesai dilatih dari '.$metrics['training_rows'].' report.');
            }

            $metrics = $forecast->train();

            return back()->with('success', 'Model selesai dilatih dari '.$metrics['training_rows'].' voyage.');
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['training' => 'Training gagal: '.$exception->getMessage()]);
        }
    }
}
