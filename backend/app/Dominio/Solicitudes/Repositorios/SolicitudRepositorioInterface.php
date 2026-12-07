<?php

declare(strict_types=1);

namespace App\Dominio\Solicitudes\Repositorios;

interface SolicitudRepositorioInterface
{
    /** @return array{id: int, asunto: string, created_at: string, updated_at: string, correlation_id: string} */
    public function crear(string $asunto): array;
}
