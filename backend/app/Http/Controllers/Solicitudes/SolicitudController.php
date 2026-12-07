<?php

declare(strict_types=1);

namespace App\Http\Controllers\Solicitudes;

use App\Aplicacion\Solicitudes\CasosUso\CrearSolicitud;
use App\Http\Controllers\Controller;
use App\Http\Requests\Solicitudes\CrearSolicitudRequest;
use Illuminate\Http\JsonResponse;

final class SolicitudController extends Controller
{
    public function store(CrearSolicitudRequest $request, CrearSolicitud $crearSolicitud): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $crearSolicitud->execute($request->validated('asunto')),
        ], 201);
    }
}
