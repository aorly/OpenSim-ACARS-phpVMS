<?php

namespace Modules\OpenSimAcarsServer\Providers;

use App\Services\ModuleService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\OpenSimAcarsServer\Http\Controllers\Admin\AcarsAdminController;
use Modules\OpenSimAcarsServer\Http\Controllers\Api\BootstrapController;
use Modules\OpenSimAcarsServer\Http\Controllers\Api\DispatchController;
use Modules\OpenSimAcarsServer\Http\Controllers\Api\FlightController;
use Modules\OpenSimAcarsServer\Http\Controllers\Api\SceneryController;
use Modules\OpenSimAcarsServer\Http\Controllers\Web\AcarsDebriefController;
use Modules\OpenSimAcarsServer\Http\Controllers\Web\AcarsNavigraphController;
use Modules\OpenSimAcarsServer\Http\Controllers\Web\AcarsProfileController;
use Modules\OpenSimAcarsServer\Http\Middleware\AcarsCorsMiddleware;
use Modules\OpenSimAcarsServer\Http\Middleware\AcarsMaintenanceMiddleware;
use Modules\OpenSimAcarsServer\Http\Middleware\AcarsDiagnosticsMiddleware;
use Modules\OpenSimAcarsServer\Http\Controllers\Admin\AcarsManagementController;
use Modules\OpenSimAcarsServer\Console\CheckUpdates;
use Modules\OpenSimAcarsServer\Console\RestoreUpdate;

class OpenSimAcarsServerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/config.php', 'jetsgoacars');
    }

    public function boot(): void
    {
        // These modules register the same flight endpoints. Fail before adding duplicate routes.
        if ($this->app->bound('modules')) {
            foreach (['JetsGoAcars', 'OpenSimAcars'] as $other) {
                $module = $this->app->make('modules')->find($other);
                if ($module && $module->isEnabled()) {
                    throw new \LogicException("Disable {$other} before enabling OpenSimAcarsServer.");
                }
            }
        }

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'jetsgoacars');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        if ($this->app->runningInConsole()) {
            $this->commands([CheckUpdates::class, RestoreUpdate::class]);
        }
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
            $schedule->command('acars:check-updates')->everySixHours()->withoutOverlapping();
        });

        $prefix = trim((string) config('jetsgoacars.api_prefix', 'api/v1/acars'), '/');

        Route::middleware([AcarsCorsMiddleware::class, 'api', 'api.auth', AcarsMaintenanceMiddleware::class, AcarsDiagnosticsMiddleware::class])
            ->prefix($prefix)
            ->name('jetsgoacars.api.')
            ->group(function () {
                Route::get('/bootstrap', [BootstrapController::class, 'bootstrap'])->name('bootstrap');
                Route::get('/rules', [BootstrapController::class, 'rules'])->name('rules');
                Route::get('/airac/manifest', [BootstrapController::class, 'airacManifest'])->name('airac.manifest');
                Route::get('/airac/pack', [BootstrapController::class, 'airacPack'])->name('airac.pack');
                Route::get('/dispatch/active', [DispatchController::class, 'active'])->name('dispatch.active');
                Route::get('/stand', [SceneryController::class, 'nearestStand'])->name('stand.nearest');
                Route::get('/pilot/scenery', [SceneryController::class, 'list'])->name('pilot.scenery.list');
                Route::post('/pilot/scenery', [SceneryController::class, 'sync'])->name('pilot.scenery');

                Route::post('/flights/start', [FlightController::class, 'start'])->name('flights.start');
                Route::post('/flights/{pirep_id}/position', [FlightController::class, 'position'])->name('flights.position');
                Route::post('/flights/{pirep_id}/finish', [FlightController::class, 'finish'])->name('flights.finish');
                Route::post('/flights/{pirep_id}/cancel', [FlightController::class, 'cancel'])->name('flights.cancel');
            });

        Route::middleware(['web', 'auth', AcarsMaintenanceMiddleware::class])
            ->prefix('acars')
            ->name('jetsgoacars.')
            ->group(function () {
                Route::get('/download', [AcarsProfileController::class, 'download'])->name('download');
                Route::get('/debrief/{pirep_id}', [AcarsDebriefController::class, 'show'])->name('debrief.show');
                Route::get('/profile/scenery/data', [AcarsProfileController::class, 'sceneryData'])->name('profile.scenery.data');
                Route::get('/profile/scenery', [AcarsProfileController::class, 'scenery'])->name('profile.scenery');
                Route::get('/navigraph', [AcarsNavigraphController::class, 'index'])->name('navigraph.index');
                Route::get('/navigraph/connect', [AcarsNavigraphController::class, 'connect'])->name('navigraph.connect');
                Route::get('/navigraph/callback', [AcarsNavigraphController::class, 'callback'])->name('navigraph.callback');
                Route::post('/navigraph/disconnect', [AcarsNavigraphController::class, 'disconnect'])->name('navigraph.disconnect');
            });

        // Keep existing forms working. Named links and new forms use the canonical URL.
        $adminRoutes = static function () {
            Route::get('/', [AcarsAdminController::class, 'index'])->name('index');
            Route::post('/updates/check', [AcarsManagementController::class, 'check'])->middleware('throttle:6,1')->name('updates.check');
            Route::post('/updates/install', [AcarsManagementController::class, 'install'])->middleware('throttle:2,1')->name('updates.install');
            Route::post('/updates/rollback', [AcarsManagementController::class, 'rollback'])->middleware('throttle:2,1')->name('updates.rollback');
            Route::post('/install', [AcarsAdminController::class, 'install'])->name('install');
            Route::get('/rules/export', [AcarsAdminController::class, 'exportRules'])->name('rules.export');
            Route::post('/briefings/reconcile', [AcarsAdminController::class, 'reconcileBriefings'])->name('briefings.reconcile');
            Route::post('/rules/seed', [AcarsAdminController::class, 'seedDefaults'])->name('rules.seed');
            Route::post('/rules', [AcarsAdminController::class, 'storeRule'])->name('rules.store');
            Route::post('/rules/{rule}/toggle', [AcarsAdminController::class, 'toggleRule'])->name('rules.toggle');
            Route::delete('/rules/{rule}', [AcarsAdminController::class, 'deleteRule'])->name('rules.delete');
            Route::post('/branding', [AcarsAdminController::class, 'saveBranding'])->name('branding.save');
            Route::post('/discord', [AcarsAdminController::class, 'saveDiscord'])->name('discord.save');
        };
        $adminMiddleware = ['web', 'auth', 'role:admin', AcarsMaintenanceMiddleware::class];
        Route::middleware($adminMiddleware)
            ->prefix('admin/jetsgo-acars')
            ->name('legacy.jetsgoacars.admin.')
            ->group($adminRoutes);
        Route::middleware($adminMiddleware)
            ->prefix('admin/opensim-acars-server')
            ->name('jetsgoacars.admin.')
            ->group($adminRoutes);

        app(ModuleService::class)->addFrontendLink('My scenery', '/acars/profile/scenery', 'bi bi-map', true);
        app(ModuleService::class)->addAdminLink('OpenSim ACARS', '/admin/opensim-acars-server', 'pe-7s-radio');
    }
}
