<?php

namespace Modules\OpenSimAcarsServer\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\OpenSimAcarsServer\Services\AcarsManagementStore;

class AcarsMaintenanceMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->routeIs('legacy.jetsgoacars.admin.index')) {
            return redirect()->route('jetsgoacars.admin.index', $request->query());
        }
        if ($request->routeIs(
            'jetsgoacars.admin.updates.install',
            'jetsgoacars.admin.updates.rollback',
            'legacy.jetsgoacars.admin.updates.install',
            'legacy.jetsgoacars.admin.updates.rollback'
        )) {
            return $next($request);
        }
        $store = app(AcarsManagementStore::class);
        try {
            $lock = $store->lock(false);
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => 'ACARS maintenance in progress. Retain your recording and retry shortly.'], 503)->header('Retry-After', '60');
        }
        try {
            if (!$request->routeIs('jetsgoacars.admin.index') && in_array($store->read('installation')['status'] ?? '', ['installing', 'recovery_required'], true)) {
                return response()->json(['message' => 'ACARS maintenance requires administrator recovery. Keep your local recording.'], 503)->header('Retry-After', '60');
            }
            return $next($request);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
