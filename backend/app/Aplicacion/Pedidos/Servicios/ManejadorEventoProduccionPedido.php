<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\Servicios;

use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;

final readonly class ManejadorEventoProduccionPedido extends ManejadorEventoOperativoPedido
{
    protected const string TIPO = MensajeEventoPedidoDTO::PEDIDO_EN_PREPARACION;

    protected const string CONSUMIDOR = 'produccion';
}
