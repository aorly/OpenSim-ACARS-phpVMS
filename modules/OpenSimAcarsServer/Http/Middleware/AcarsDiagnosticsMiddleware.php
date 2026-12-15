<?php

namespace Modules\OpenSimAcarsServer\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\OpenSimAcarsServer\Services\AcarsDiagnostics;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AcarsDiagnosticsMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            $status = $exception instanceof ValidationException ? 422 : ($exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500);
            app(AcarsDiagnostics::class)->observe($request, $status);
            throw $exception;
        }
        app(AcarsDiagnostics::class)->observe($request, $response->getStatusCode());
        return $response;
    }
}
