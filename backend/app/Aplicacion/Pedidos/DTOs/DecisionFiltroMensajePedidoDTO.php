<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\DTOs;

final readonly class DecisionFiltroMensajePedidoDTO
{
    public function __construct(
        public bool $aceptado,
        public string $motivo,
    ) {}
}
