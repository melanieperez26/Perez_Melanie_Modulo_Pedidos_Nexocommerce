<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\Contratos;

use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;

interface PublicadorEventosPedidoInterface
{
    public function publicarEvento(MensajeEventoPedidoDTO $mensaje): void;

    /** @param array<string, mixed> $datos */
    public function distribuir(string $destino, array $datos): void;
}
