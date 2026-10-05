<?php

// CLI-only, read-only smoke check against the real local database.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['session.driver' => 'array']);

use Illuminate\Support\Facades\DB;

$options = getopt('', ['page-only', 'max-seconds:', 'profile', 'services', 'export-browser', 'api-status', 'names', 'vessel:']);
if (isset($options['names'])) {
    foreach (['voyages' => ['departure_port', 'destination'], 'voyage_departure_reports' => ['destination'],
        'vessel_consumption_daily' => ['departure', 'destination']] as $table => $fields) {
        foreach ($fields as $field) {
            $ports = DB::table($table)->select($field)->distinct()->orderBy($field)->pluck($field)->all();
            echo json_encode(['table' => $table, 'field' => $field, 'ports' => $ports], JSON_UNESCAPED_UNICODE).PHP_EOL;
        }
    }
    foreach (['voyages', 'voyage_departure_reports', 'vessel_consumption_daily', 'vessels'] as $table) {
        echo json_encode(['table' => $table, 'vessel_ids' => DB::table($table)->distinct()->orderBy('vessel_id')->pluck('vessel_id')]).PHP_EOL;
    }
    exit(0);
}
if (isset($options['api-status'])) {
    echo json_encode(app(App\Services\BunkerApiStatus::class)->ping(), JSON_UNESCAPED_UNICODE).PHP_EOL;
    exit(0);
}
if (isset($options['services'])) {
    $start = Carbon\Carbon::today('Asia/Jakarta')->subYear()->addDay();
    $end = Carbon\Carbon::today('Asia/Jakarta')->endOfDay();
    $checks = [
        'reports' => fn () => app(App\Services\MaritimeReportService::class)->analyze(),
        'business' => fn () => app(App\Services\BusinessInsights::class)->fleet($start, $end),
        'management' => fn () => app(App\Services\ManagementInsights::class)->scope(null, $start, $end),
        'reconciliation' => fn () => app(App\Services\VoyageReconciliation::class)->fleetSummary($start, $end),
        'daily_flags' => fn () => app(App\Services\DailyAnomalyScan::class)->scan($start, $end),
        'inventory' => fn () => app(App\Services\InventoryReconciliation::class)->fleet($start, $end),
        'day_spine' => fn () => app(App\Services\OperationalDaySpine::class)->build($start, $end),
    ];
    foreach ($checks as $name => $check) {
        $started = microtime(true);
        $check();
        echo json_encode(['service' => $name, 'seconds' => round(microtime(true) - $started, 3)]).PHP_EOL;
    }
    exit(0);
}
$counts = [];
foreach (['voyages', 'voyage_departure_reports', 'vessel_consumption_daily', 'trips'] as $table) {
    $counts[$table] = DB::table($table)->count();
}
echo json_encode(['counts' => $counts,
    'reused_departure_groups' => DB::table('voyages')->whereNotNull('departure_payload')
        ->select('vessel_id', 'departure_at')->groupBy('vessel_id', 'departure_at')
        ->havingRaw('COUNT(*) > 1')->get()->count(),
    'daily_conflicting_snapshots' => DB::table('vessel_consumption_daily')
        ->whereRaw("JSON_EXTRACT(raw_payload, '$._selection.conflicting') = true")->count(),
]).PHP_EOL;
$sample = DB::table('vessel_consumption_daily')->where('vessel_id', 'SBR')
    ->where('report_date', '2025-08-01')->where('session_type', 'sea')->first();
if ($sample) {
    echo json_encode(['source_sample' => 'bunker_sea (1).json records 17-18',
        'me_mfo' => $sample->me_mfo, 'steam_time' => $sample->steam_time, 'me_rpm' => $sample->me_rpm]).PHP_EOL;
    if ((float) $sample->me_mfo !== 6820.0 || (float) $sample->steam_time !== 24.0) {
        throw new RuntimeException('Source sample remains double-counted.');
    }
}

$user = App\Models\User::query()->first();
if (! $user) {
    throw new RuntimeException('An existing local user is required for the in-process rendering check.');
}
$vessel = DB::table('voyages')->orderByDesc('arrival_at')->value('vessel_id');
$leg = DB::table('voyages')->whereNotNull('departure_at')->orderByDesc('arrival_at')->first();
$primaryPath = '/report-analysis'.(isset($options['vessel']) ? '?scope=vessel&vessel_id='.urlencode($options['vessel']) : '');
$paths = [$primaryPath, '/report-analysis?scope=vessel&vessel_id='.urlencode($vessel ?? '')];
if ($leg) {
    $paths[] = '/report-analysis?scope=route&route_key='.urlencode($leg->departure_port.'|'.$leg->destination);
    $paths[] = '/report-analysis/voyage/'.$leg->id;
}
foreach (['voyage', 'departure', 'sea', 'port'] as $type) {
    $paths[] = '/report-analysis/data?type='.$type;
}
if (isset($options['page-only'])) {
    $paths = [$primaryPath];
}
foreach ($paths as $path) {
    Illuminate\Support\Facades\Auth::setUser($user);
    $request = Illuminate\Http\Request::create($path);
    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
    if (isset($options['profile'])) {
        DB::flushQueryLog();
        DB::enableQueryLog();
    }
    $started = microtime(true);
    $response = $kernel->handle($request);
    $view = $response->getOriginalContent();
    if ($view instanceof Illuminate\View\View && isset($view->getData()['insights'])) {
        $data = $view->getData();
        $summary = $data['analysis']['summary'];
        $business = $data['insights']['headline'];
        $management = $data['management']['headline'];
        $metrics = [
            'journeys' => [$summary['voyages'], $business['voyages'], $management['legs']],
            'distance_nm' => [$summary['distance_nm'], $business['total_nm'], $management['total_nm']],
            'avg_distance_nm' => [$summary['avg_distance_nm'], $business['avg_distance_nm'], $management['avg_distance_nm']],
            'speed_knots' => [$summary['speed_knots'], $business['avg_speed_knots'], $management['avg_speed_knots']],
            'liters_per_nm' => [$summary['liters_per_nm'], $business['avg_l_per_nm'], $management['avg_l_per_nm']],
        ];
        foreach ($metrics as $name => $values) {
            $values = array_map(fn ($value) => $value === null ? null : (float) $value, $values);
            if ($values[0] !== $values[1] || $values[0] !== $values[2]) {
                throw new RuntimeException('Summary mismatch: '.$name.' '.json_encode($values));
            }
        }
        echo json_encode(['consistent_summaries' => $path, 'metrics' => $metrics]).PHP_EOL;
    }
    if ($path === $primaryPath) {
        foreach (['Tidak ada tebakan.', 'Bahan bakar yang bisa dihemat', 'Kode event yang maknanya belum dikonfirmasi', 'laporan terburuk'] as $obsolete) {
            if (str_contains($response->getContent(), $obsolete)) {
                throw new RuntimeException('Unproven verdict remains in the management page: '.$obsolete);
            }
        }
        if (in_array('--export-browser', $argv, true)) {
            $fixtures = [];
            $params = ['scope' => $data['analysis']['scope'], 'start_date' => $data['analysis']['start_date'], 'end_date' => $data['analysis']['end_date']];
            if (isset($options['vessel'])) $params['vessel_id'] = $data['analysis']['vessel_id'];
            foreach (['journeys', 'distance', 'average_distance', 'speed', 'fuel', 'consumption', 'time', 'fuel_split', 'trend'] as $metric) {
                $datasets = [['page' => 1]];
                if ($metric === 'average_distance') $datasets[] = ['page' => 2];
                if ($metric === 'time') $datasets[] = ['dataset' => 'port'];
                if ($metric === 'trend') $datasets[] = ['dataset' => 'previous'];
                foreach ($datasets as $extra) {
                    $metricRequest = Illuminate\Http\Request::create('/report-analysis/metric', 'GET', $params + ['metric' => $metric] + $extra,
                        [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
                    Illuminate\Support\Facades\Auth::setUser($user);
                    $metricResponse = $kernel->handle($metricRequest);
                    if ($metricResponse->getStatusCode() !== 200) throw new RuntimeException('Metric rendering failed: '.$metric);
                    $key = $metric.'|'.($extra['dataset'] ?? 'voyages').'|'.($extra['page'] ?? 1);
                    $fixtures[$key] = $metricResponse->getContent();
                    $kernel->terminate($metricRequest, $metricResponse);
                }
            }
            // Temporary local browser artifact; not a route or authentication bypass.
            $html = str_replace('<head>', '<head><script>window.maritimeBrowserErrors=[];window.addEventListener("error",function(e){window.maritimeBrowserErrors.push(e.message);});</script>', $response->getContent());
            $mock = '<script>window.maritimeMetricFixtures='.json_encode($fixtures, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).';axios.get=function(url){var u=new URL(url,"http://localhost");if(u.pathname.endsWith("/api-status"))return Promise.resolve({data:{state:"offline",message:"Browser snapshot: company API not contacted."}});var key=u.searchParams.get("metric")+"|"+(u.searchParams.get("dataset")||"voyages")+"|"+(u.searchParams.get("page")||1);return window.maritimeMetricFixtures[key]?Promise.resolve({data:window.maritimeMetricFixtures[key]}):Promise.reject(new Error("Unexpected snapshot request"));};</script>';
            $html = preg_replace_callback('/<script>\s*\(function\s*\(\)\s*\{/', fn ($match) => $mock.$match[0], $html, 1);
            $probe = <<<'HTML'
<script>
setTimeout(async function () {
    var checks = [];
    var pause = function () { return new Promise(function (resolve) { setTimeout(resolve, 100); }); };
    var dialog = document.getElementById('metric-dialog');
    // Simulate the layout's target-level navigation listener. Metric dialogs
    // must intercept before it can replace the whole page.
    var globalNavigationAttempts = 0;
    document.querySelectorAll('[data-metric-link]').forEach(function(link){
        link.addEventListener('click', function(){globalNavigationAttempts++;});
    });
    var compact = ['data-checks', 'daily-activity', 'journey-history', 'more-analysis', 'vessel-status', 'analysis-glossary']
        .filter(function(id){return document.getElementById(id);})
        .every(function(id){return !document.getElementById(id).open;});
    var initialHeight = document.documentElement.scrollHeight;
    var stockJump = document.querySelector('[href="#inventory-title"]');
    if (stockJump) {
        stockJump.click();
        await pause();
        checks.push({stockJumpOpensActivity: document.getElementById('daily-activity').open});
        document.getElementById('daily-activity').open = false;
    }
    var navigation = [];
    for (var jump of document.querySelectorAll('#analysis-navigation [data-analysis-jump]')) {
        jump.click();
        await pause();
        var target = document.getElementById(jump.hash.slice(1));
        var ancestorsOpen = true;
        for (var ancestor = target; ancestor; ancestor = ancestor.parentElement) {
            if (ancestor.tagName === 'DETAILS' && !ancestor.open) ancestorsOpen = false;
        }
        navigation.push({label:jump.innerText, exists:!!target, visible:!!target && target.getBoundingClientRect().height > 0,
            ancestorsOpen:ancestorsOpen});
    }
    document.querySelectorAll('#maritime-analysis > details').forEach(function(el){el.open=false;});
    for (var link of document.querySelectorAll('[data-metric-link]')) {
        link.focus();
        link.click();
        await pause();
        var canvas = dialog.querySelector('[data-stat-chart]');
        var chart = canvas && window.Chart && Chart.getChart(canvas);
        var chartReady = !canvas || (!!chart && canvas.width > 0 && canvas.height > 0);
        var technical = dialog.querySelector('[data-technical-statistics]');
        var focusedReadings = Array.from(dialog.querySelectorAll('[data-distribution-reading]')).filter(function (reading) {
            for (var ancestor = reading; ancestor; ancestor = ancestor.parentElement) {
                if (ancestor.tagName === 'DETAILS' && !ancestor.open) return false;
            }
            return true;
        });
        checks.push({metric: new URL(link.href).searchParams.get('metric'), open: dialog.open,
            title: !!dialog.querySelector('#metric-detail-title'), chart: chartReady,
            explainsActualMetric: !!dialog.querySelector('[data-metric-reading]'),
            technicalStatisticsOptional: !technical || !technical.open,
            focusedReadingCount: focusedReadings.length,
            chartSize: canvas ? [canvas.width, canvas.height] : null,
            rows: !!dialog.querySelector('tbody tr'), error: dialog.innerText.includes('belum dapat dimuat')});
        if (new URL(link.href).searchParams.get('metric') === 'average_distance') {
            var next = Array.from(dialog.querySelectorAll('[data-metric-page]')).find(function (a) { return a.innerText.includes('Berikutnya'); });
            if (next) { next.click(); await pause(); checks.push({pagination: dialog.innerText.includes('Halaman 2 /')}); }
        }
        document.getElementById('metric-close').click();
        checks.push({closed: !dialog.open, focusReturned: document.activeElement === link});
    }
    var form = document.getElementById('sync-from').form;
    var submitted = false;
    form.addEventListener('submit', function(e){ e.preventDefault(); submitted = true; });
    document.getElementById('sync-period').value = '14';
    document.getElementById('sync-period').dispatchEvent(new Event('change'));
    checks.push({presetOnlyChangesDates: !submitted && document.getElementById('sync-period').value === '14',
        singleSubmit: form.querySelectorAll('button:not([type]), button[type="submit"]').length === 1});
    var canvases = Array.from(document.querySelectorAll('canvas[id^="chart"]'));
    var charts = canvases.map(function (el) {
        var chart = window.Chart && Chart.getChart(el);
        return {id: el.id, ready: !!chart, width: el.width, height: el.height,
            datasets: chart ? chart.data.datasets.length : 0};
    });
    window.scrollTo(0, 0);
    var result = document.createElement('output');
    result.id = 'maritime-browser-check';
    result.hidden = true;
    result.textContent = JSON.stringify({charts: charts, interactions: checks, navigation:navigation,
        initiallyCompact:compact, initialHeight:initialHeight, viewport:[innerWidth,innerHeight],
        globalNavigationAttempts:globalNavigationAttempts, horizontalOverflow:document.documentElement.scrollWidth > innerWidth,
        errors: window.maritimeBrowserErrors,
        practicalConsumption: document.querySelector('[href*="metric=consumption"]').innerText.includes('liter untuk setiap 100 mil laut'),
        plainLabel: document.body.innerText.includes('Perjalanan antarpelabuhan'),
        obsoleteLabel: document.body.innerText.includes('Total Leg')});
    document.body.appendChild(result);
}, 4000);
</script>
HTML;
            file_put_contents('/tmp/bunker-browser-analysis.html', str_replace('</body>', $probe.'</body>', $html));
            echo 'Browser artifact: /tmp/bunker-browser-analysis.html'.PHP_EOL;
        }
    }
    echo json_encode(['path' => $path, 'status' => $response->getStatusCode(),
        'seconds' => round(microtime(true) - $started, 3), 'bytes' => strlen($response->getContent())]).PHP_EOL;
    if ($response->getStatusCode() !== 200) {
        exit(1);
    }
    if (isset($options['profile'])) {
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();
        echo json_encode(['query_profile' => $path, 'count' => $queries->count(),
            'sql_ms' => round($queries->sum('time'), 2),
            'repeated' => $queries->groupBy('query')->map(function ($items, $sql) {
                preg_match('/from\s+`?(\w+)/i', $sql, $match);

                return ['table' => $match[1] ?? 'aggregate', 'count' => $items->count(),
                    'ms' => round($items->sum('time'), 2)];
            })->sortByDesc('ms')->take(5)->values()->all(),
        ]).PHP_EOL;
    }
    if (isset($options['max-seconds']) && microtime(true) - $started > (float) $options['max-seconds']) {
        throw new RuntimeException('Page exceeds requested runtime budget: '.$path);
    }
    $kernel->terminate($request, $response);
}
