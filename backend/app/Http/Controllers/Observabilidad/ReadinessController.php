<?php

declare(strict_types=1);

namespace App\Http\Controllers\Observabilidad;

use App\Aplicacion\Observabilidad\Contratos\SondaDisponibilidad;
use Illuminate\Http\JsonResponse;
use Throwable;

final class ReadinessController
{
    public function __invoke(SondaDisponibilidad $sonda): JsonResponse
    {
        try {
            $disponible = $sonda->disponible();
        } catch (Throwable) {
            // El controlador traduce errores de la sonda sin exponer datos de conexión.
            $disponible = false;
        }

        return response()->json(['status' => $disponible ? 'ready' : 'not_ready'], $disponible ? 200 : 503);
    }
}
