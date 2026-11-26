<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\Servicios;

use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;

final readonly class ManejadorEventoAuditoriaPedido extends ManejadorEventoOperativoPedido
{
    protected const string TIPO = MensajeEventoPedidoDTO::PEDIDO_ENTREGADO;

    protected const string CONSUMIDOR = 'auditoria';
}
