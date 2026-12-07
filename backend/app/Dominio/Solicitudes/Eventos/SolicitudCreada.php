<?php

declare(strict_types=1);

namespace App\Dominio\Solicitudes\Eventos;

final readonly class SolicitudCreada
{
    public function __construct(
        public int $solicitud_id,
        public string $fecha,
        public string $correlation_id,
    ) {}
}
