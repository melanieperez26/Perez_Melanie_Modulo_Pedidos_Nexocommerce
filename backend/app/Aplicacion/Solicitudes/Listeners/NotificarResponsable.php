<?php

declare(strict_types=1);

namespace App\Aplicacion\Solicitudes\Listeners;

use App\Dominio\Solicitudes\Eventos\SolicitudCreada;
use Illuminate\Support\Facades\Log;

final class NotificarResponsable
{
    public function handle(SolicitudCreada $evento): void
    {
        Log::channel('solicitudes_notificaciones')->info('Notificación al responsable simulada.', [
            'evento' => class_basename($evento),
            'consumidor' => class_basename(self::class),
            'solicitud_id' => $evento->solicitud_id,
            'fecha' => $evento->fecha,
            'correlation_id' => $evento->correlation_id,
            'simulada' => true,
        ]);
    }
}
