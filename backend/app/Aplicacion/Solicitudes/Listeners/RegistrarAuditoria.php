<?php

declare(strict_types=1);

namespace App\Aplicacion\Solicitudes\Listeners;

use App\Dominio\Solicitudes\Eventos\SolicitudCreada;
use Illuminate\Support\Facades\Log;

final class RegistrarAuditoria
{
    public function handle(SolicitudCreada $evento): void
    {
        Log::channel('solicitudes_auditoria')->info('Solicitud registrada en auditoría.', [
            'evento' => class_basename($evento),
            'consumidor' => class_basename(self::class),
            'solicitud_id' => $evento->solicitud_id,
            'fecha' => $evento->fecha,
            'correlation_id' => $evento->correlation_id,
            'accion' => 'registrar_auditoria',
        ]);
    }
}
