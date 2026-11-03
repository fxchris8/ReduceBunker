<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SsoController;
use App\Http\Controllers\BunkerController;
use App\Http\Controllers\ConsumptionController;
use App\Http\Controllers\ConsumptionEmailController;
use App\Http\Controllers\SummaryController;
// use App\Http\Controllers\DetailController;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\POController;
use App\Http\Controllers\BaselineController;
use App\Http\Controllers\FuelBaselineController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ReportAnalysisController;
use App\Http\Controllers\VesselSisterController;
use App\Http\Middleware\CompressHtml;
use App\Http\Middleware\EnsureSsoSessionIsFresh;

Route::middleware('guest')->group(function () {
    Route::get('/login', [SsoController::class, 'showLogin'])->name('login');
    Route::get('/auth/callback', [SsoController::class, 'handleCallback'])->name('sso.callback');
    Route::post('/auth/dev-bypass', [SsoController::class, 'devBypassLogin'])->name('sso.dev-bypass');
});

// Portal launches this route even when a different Bunker user is still signed in.
Route::get('/auth/sso', [SsoController::class, 'redirectToSso'])->name('sso.redirect');

Route::post('/logout', [SsoController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', EnsureSsoSessionIsFresh::class])->group(function () {
    Route::get('/menu', [BunkerController::class, 'index'])->name('menu');

    Route::any('/consumption-analysis', [ConsumptionController::class, 'show'])->name('pages.consumption');
    Route::post('/send-email/send', [ConsumptionEmailController::class, 'sendEmail'])->name('send.email');

    Route::any('/', [SummaryController::class, 'show'])->name('dashboard');
    Route::get('/dashboard/daily-detail', [SummaryController::class, 'dailyDetail'])->name('dashboard.daily-detail');
    Route::get("/dashboard/daily-detail/export", [SummaryController::class, 'exportDailyDetail'])->name('dashboard.daily-detail.export');
    Route::get("/dashboard/export", [SummaryController::class, 'exportMonthly'])->name('dashboard.export');
    
    // Route::get('/details/me-hsd-maneuvering/{sessionType}', [DetailController::class, 'mehsd'])->name('details.mehsd');
    // Route::get('/details/excess-time/{sessionType}', [DetailController::class, 'time'])->name('details.time');
    // Route::get('/details/bl-me-hsd-maneuvering/{sessionType}', [DetailController::class, 'bl_mehsd'])->name('details.bl_mehsd');
    // Route::get('/details/bl-me-mfo/{sessionType}', [DetailController::class, 'bl_memfo'])->name('details.bl_memfo');
    // Route::get('/details/bl-ae/{sessionType}', [DetailController::class, 'bl_ae'])->name('details.bl_ae');

    Route::any('/refueling-planning', [PlanningController::class, 'show'])->name('po.planning');
    Route::match(['get', 'post'], '/report-analysis', [ReportAnalysisController::class, 'index'])->middleware(CompressHtml::class)->name('report.analysis');
    Route::get('/report-analysis/data', [ReportAnalysisController::class, 'data'])->middleware(CompressHtml::class)->name('report.analysis.data');
    Route::get('/report-analysis/checks', [ReportAnalysisController::class, 'checks'])->middleware(CompressHtml::class)->name('report.analysis.checks');
    Route::get('/report-analysis/checks/export', [ReportAnalysisController::class, 'exportChecks'])->name('report.analysis.checks.export');
    Route::get('/report-analysis/api-status', [ReportAnalysisController::class, 'apiStatus'])->name('report.analysis.api-status');
    Route::get('/report-analysis/voyage/{id}', [ReportAnalysisController::class, 'show'])->middleware(CompressHtml::class)->name('report.analysis.voyage');
    Route::post('/refueling/download', [PlanningController::class, 'download'])->name('file.refueling.download');

    Route::get('/po', [POController::class, 'index'])->name('po.po_dashboard');
    Route::get('/po/create', [POController::class, 'create'])->name('po.create');
    Route::post('/po/store', [POController::class, 'store'])->name('po.store');
    Route::get('/po/monitoring', [POController::class, 'edit'])->name('po.monitoring');

    Route::get('/get-po/{kode_po}', [POController::class, 'getPo'])
        ->where('kode_po', '.*');
    Route::post('/po/monitoring/update', [POController::class, 'update'])->name('po.monitoring.update');

    Route::get('/search', [POController::class, 'search'])->name('dashboard.search');

    Route::post('/upload-file', [POController::class, 'uploadFile'])->name('upload.file');

    Route::get('/baseline-analysis', [BaselineController::class, 'index'])->name('po.baseline');
    Route::any('/baseline-analysis/{vessel}', [BaselineController::class, 'detail'])->name('po.baseline.detail');

    Route::resource('/fuel-baseline', FuelBaselineController::class)->except(['show']);
    Route::get('/vessel-sisters', [VesselSisterController::class, 'index'])->name('vessel-sisters.index');

    Route::middleware('can:admin-access')->group(function () {
        Route::post('/vessel-sisters/types', [VesselSisterController::class, 'storeType'])->name('vessel-sisters.types.store');
        Route::put('/vessel-sisters/types/{sisterType}', [VesselSisterController::class, 'updateType'])->name('vessel-sisters.types.update');
        Route::delete('/vessel-sisters/types/{sisterType}', [VesselSisterController::class, 'destroyType'])->name('vessel-sisters.types.destroy');
        Route::post('/vessel-sisters/vessels', [VesselSisterController::class, 'storeVessel'])->name('vessel-sisters.vessels.store');
        Route::patch('/vessel-sisters/vessels/{vessel}/move', [VesselSisterController::class, 'moveVessel'])->name('vessel-sisters.vessels.move');
        Route::delete('/vessel-sisters/vessels/{vessel}/unassign', [VesselSisterController::class, 'unassignVessel'])->name('vessel-sisters.vessels.unassign');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}/role', [UserController::class, 'updateRole'])->name('users.updateRole');
        Route::post('/dashboard/daily-detail/update', [SummaryController::class, 'updateDailyDetail'])->name('dashboard.daily-detail.update');
        Route::post('/dashboard/sync-date', [SummaryController::class, 'syncDate'])->name('dashboard.sync-date');
        Route::post('/report-analysis/sync-all', [ReportAnalysisController::class, 'syncAll'])->name('report.analysis.sync-all');
        Route::get('/report-analysis/sync-status/{id}', [ReportAnalysisController::class, 'syncStatus'])->whereUuid('id')->name('report.analysis.sync-status');
        Route::get('/report-analysis/names', [ReportAnalysisController::class, 'names'])->middleware(CompressHtml::class)->name('report.analysis.names');
        Route::post('/report-analysis/names', [ReportAnalysisController::class, 'confirmName'])->name('report.analysis.names.confirm');
        Route::post('/report-analysis/sync-daily', [ReportAnalysisController::class, 'syncDaily'])->name('report.analysis.sync-daily');
        Route::post('/report-analysis/apply-baseline', [ReportAnalysisController::class, 'applyBaseline'])->name('report.analysis.apply-baseline');
        Route::get('/fuel-baseline/preview-maritime', [FuelBaselineController::class, 'previewMaritime'])->name('fuel-baseline.preview-maritime');
        Route::post('/fuel-baseline/pull-maritime', [FuelBaselineController::class, 'pullMaritime'])->name('fuel-baseline.pull-maritime');
    });
});
