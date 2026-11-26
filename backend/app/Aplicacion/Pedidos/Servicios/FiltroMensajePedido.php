<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\Servicios;

use App\Aplicacion\Pedidos\DTOs\DecisionFiltroMensajePedidoDTO;
use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;
use App\Dominio\Pedidos\Servicios\EstadosPedido;

final class FiltroMensajePedido
{
    public function evaluar(MensajeEventoPedidoDTO $mensaje): DecisionFiltroMensajePedidoDTO
    {
        return match ($mensaje->estado) {
            EstadosPedido::PENDIENTE => new DecisionFiltroMensajePedidoDTO(false, 'estado_pendiente'),
            EstadosPedido::EN_PREPARACION, EstadosPedido::LISTO, EstadosPedido::ENTREGADO => new DecisionFiltroMensajePedidoDTO(true, 'estado_operativo'),
            default => new DecisionFiltroMensajePedidoDTO(false, 'estado_invalido'),
        };
    }
}
