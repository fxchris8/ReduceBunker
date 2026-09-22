<?php

namespace App\Http\Controllers;

use App\Services\MaritimeReportService;
use Illuminate\Http\Request;

class ReportAnalysisController extends Controller
{
    public function index(Request $request, MaritimeReportService $service)
    {
        $vesselId = $request->input('vessel_id', 'RET');
        $startDate = $request->input('start_date', '2025-09-01');
        $endDate = $request->input('end_date', '2026-09-22');

        $analysis = $service->analyze($vesselId, $startDate, $endDate);

        return view('pages.report_analysis', [
            'analysis' => $analysis,
            'vessels' => $analysis['vessels_catalog'],
            'currentVesselId' => $vesselId,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);
    }

    public function reload(MaritimeReportService $service)
    {
        $success = $service->rebuildCache();

        if ($success) {
            return redirect()->route('report.analysis')
                ->with('success', 'Data laporan maritim 4-fase berhasil diperbarui dari sumber data Excel!');
        }

        return redirect()->route('report.analysis')
            ->with('error', 'Gagal memperbarui data laporan maritim. Periksa file sumber data Excel.');
    }
}
