<?php

declare(strict_types=1);

namespace App\Aplicacion\Solicitudes\CasosUso;

use App\Dominio\Solicitudes\Repositorios\SolicitudRepositorioInterface;

final readonly class CrearSolicitud
{
    public function __construct(private SolicitudRepositorioInterface $solicitudes) {}

    /** @return array{id: int, asunto: string, created_at: string, updated_at: string, correlation_id: string} */
    public function execute(string $asunto): array
    {
        return $this->solicitudes->crear($asunto);
    }
}
