<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class ObservarSonda
{
    public function handle(Request $request, Closure $next): Response
    {
        $inicio = hrtime(true);
        $fecha = now('UTC')->toISOString();
        $correlacion = $request->header('X-Correlation-ID');
        if (! Str::isUuid($correlacion)) {
            $correlacion = (string) Str::uuid();
        }

        $respuesta = $next($request);
        $respuesta->headers->set('X-Correlation-ID', $correlacion);
        $instancia = config('sondas.instance_id');
        if (! is_string($instancia) || preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/', $instancia) !== 1) {
            $instancia = null;
        }

        $datos = $respuesta instanceof JsonResponse ? $respuesta->getData(true) : [];
        if ($instancia !== null) {
            $respuesta->headers->set('X-Instance-ID', $instancia);
            if ($respuesta instanceof JsonResponse) {
                $respuesta->setData([...$datos, 'instance_id' => $instancia]);
            }
        }

        Log::info('http.sonda', [
            'fecha' => $fecha,
            'metodo' => $request->method(),
            'ruta' => $request->getPathInfo(),
            'correlation_id' => $correlacion,
            'instance_id' => $instancia,
            'codigo_http' => $respuesta->getStatusCode(),
            'resultado' => $datos['status'] ?? 'error',
            'duracion_ms' => round((hrtime(true) - $inicio) / 1_000_000, 3),
        ]);

        return $respuesta;
    }
}
