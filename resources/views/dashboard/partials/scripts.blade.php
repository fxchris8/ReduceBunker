<script>
    window.__DASHBOARD_CONFIG__ = @js([
        'activeTab' => $activeTab ?? 'monthly',
        'canEdit' => auth()->check() && auth()->user()->can('admin-access'),
        'mainSummary' => [
            'total_mfo' => $totalMfo,
            'total_hsd' => $totalHsd,
            'mfo_breakdown' => $mfoBreakdown,
            'hsd_breakdown' => $hsdBreakdown,
        ],
        'ytdChartData' => $ytdChartData,
        'topVesselData' => $topVesselData,
        'sisterData' => $sisterAnalysisData ?? ['types' => [], 'kpi' => [], 'ytd_labels' => []],
        'reportMonth' => $reportMonth,
        'dailyDetailUrl' => route('dashboard.daily-detail'),
        'dailyDetailUpdateUrl' => route('dashboard.daily-detail.update'),
        'defaultVesselCount' => $consumptions->count(),
    ]);
</script>
<script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"
        integrity="sha384-vsrfeLOOY6KuIYKDlmVH5UiBmgIdB1oEf7p01YgWHuqmOHfZr374+odEv96n9tNC"
        crossorigin="anonymous"
        referrerpolicy="no-referrer"></script>
<script defer src="{{ asset('js/dashboard.js') }}?v={{ filemtime(public_path('js/dashboard.js')) }}"></script>
