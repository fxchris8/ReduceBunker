<?php

namespace App\Http\Controllers;

use App\Models\Voyage;
use App\Services\ForecastService;
use Illuminate\Http\Request;
use Throwable;

class ForecastController extends Controller
{
    public function index(Request $request, ForecastService $forecast)
    {
        $prediction = null;
        $error = null;

        if ($request->isMethod('post')) {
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

        $routes = Voyage::query()
            ->selectRaw('departure_port, destination, ROUND(AVG(distance_nm), 2) AS distance_nm, COUNT(*) AS samples')
            ->whereNotNull('distance_nm')
            ->groupBy('departure_port', 'destination')
            ->orderByDesc('samples')
            ->limit(100)
            ->get();

        return view('pages.forecasting', [
            'prediction' => $prediction,
            'error' => $error,
            'routes' => $routes,
            'vessels' => Voyage::query()->distinct()->orderBy('vessel_id')->pluck('vessel_id'),
        ]);
    }

    public function train(ForecastService $forecast)
    {
        try {
            $metrics = $forecast->train();

            return back()->with('success', 'Model selesai dilatih dari '.$metrics['training_rows'].' voyage.');
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['training' => 'Training gagal: '.$exception->getMessage()]);
        }
    }
}
