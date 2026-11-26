<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\Servicios;

use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;

final readonly class ManejadorEventoEntregaPedido extends ManejadorEventoOperativoPedido
{
    protected const string TIPO = MensajeEventoPedidoDTO::PEDIDO_LISTO;

    protected const string CONSUMIDOR = 'entrega';
}
