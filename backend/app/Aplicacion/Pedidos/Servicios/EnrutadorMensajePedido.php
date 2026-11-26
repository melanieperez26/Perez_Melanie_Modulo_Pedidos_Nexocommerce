<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\Servicios;

use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;

final class EnrutadorMensajePedido
{
    public function resolver(MensajeEventoPedidoDTO $mensaje): string
    {
        return match ($mensaje->tipo) {
            MensajeEventoPedidoDTO::PEDIDO_EN_PREPARACION => 'pedidos.produccion',
            MensajeEventoPedidoDTO::PEDIDO_LISTO => 'pedidos.entrega',
            MensajeEventoPedidoDTO::PEDIDO_ENTREGADO => 'pedidos.auditoria',
            default => 'pedidos.no_enrutables',
        };
    }
}
