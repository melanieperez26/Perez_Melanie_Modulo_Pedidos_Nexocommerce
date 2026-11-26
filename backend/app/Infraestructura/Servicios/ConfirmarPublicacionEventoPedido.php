<?php

declare(strict_types=1);

namespace App\Infraestructura\Servicios;

use App\Aplicacion\Pedidos\Excepciones\PublicacionEventoPedidoFallida;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;

final class ConfirmarPublicacionEventoPedido
{
    public function publicar(AMQPChannel $canal, AMQPMessage $mensaje, string $exchange, string $clave, float $timeout): void
    {
        $confirmado = false;
        $rechazado = false;
        $devuelto = false;

        $canal->set_ack_handler(static function () use (&$confirmado): void {
            $confirmado = true;
        });
        $canal->set_nack_handler(static function () use (&$rechazado): void {
            $rechazado = true;
        });
        $canal->set_return_listener(static function () use (&$devuelto): void {
            $devuelto = true;
        });
        $canal->confirm_select();
        $canal->basic_publish($mensaje, $exchange, $clave, true);
        $canal->wait_for_pending_acks_returns($timeout);

        if ($devuelto || $rechazado || ! $confirmado) {
            $motivo = match (true) {
                $devuelto => 'publicacion_devuelta',
                $rechazado => 'publicacion_rechazada',
                default => 'sin_confirmacion',
            };

            throw new PublicacionEventoPedidoFallida($motivo);
        }
    }
}
