<?php

declare(strict_types=1);

namespace App\Aplicacion\Observabilidad\Contratos;

interface SondaDisponibilidad
{
    public function disponible(): bool;
}
