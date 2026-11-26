<?php

declare(strict_types=1);

namespace Tests\Unitarias\Pedidos;

use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;
use App\Infraestructura\Servicios\ConexionCanalEventosPedido;
use App\Infraestructura\Servicios\ConfirmarPublicacionEventoPedido;
use App\Infraestructura\Servicios\PublicadorEventosPedidoRabbitMq;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\TestCase;

final class PublicadorEventosPedidoRabbitMqTest extends TestCase
{
    public function test_publica_en_la_entrada_y_conserva_los_identificadores_en_amqp_y_json(): void
    {
        $mensaje = new MensajeEventoPedidoDTO(
            '550e8400-e29b-41d4-a716-446655440000',
            '550e8400-e29b-41d4-a716-446655440001',
            'pedido.creado',
            1,
            0,
            '2026-11-25T20:00:00Z',
            42,
            'PENDIENTE',
        );
        $confirmar = null;
        $canal = $this->createMock(AMQPChannel::class);
        $canal->expects($this->once())->method('set_ack_handler')->willReturnCallback(static function (callable $handler) use (&$confirmar): void {
            $confirmar = $handler;
        });
        $canal->expects($this->once())->method('basic_publish')->with(
            $this->callback(static function (AMQPMessage $entrega) use ($mensaje): bool {
                return json_decode($entrega->getBody(), true, flags: JSON_THROW_ON_ERROR) === $mensaje->toArray()
                    && $entrega->get('message_id') === $mensaje->message_id
                    && $entrega->get('correlation_id') === $mensaje->correlation_id
                    && $entrega->get('delivery_mode') === 2;
            }),
            '',
            'pedidos.eventos.entrada',
            true,
        );
        $canal->expects($this->once())->method('wait_for_pending_acks_returns')->with(5.0)->willReturnCallback(
            static function () use (&$confirmar): void {
                $confirmar();
            },
        );
        $conexion = $this->createMock(ConexionCanalEventosPedido::class);
        $conexion->expects($this->once())->method('conCanal')->willReturnCallback(static fn (callable $operacion) => $operacion($canal));
        $anterior = Container::getInstance();
        $contenedor = new Container;
        $contenedor->instance('config', new Repository(['services.rabbitmq.confirm_timeout' => 5]));
        Container::setInstance($contenedor);

        try {
            (new PublicadorEventosPedidoRabbitMq($conexion, new ConfirmarPublicacionEventoPedido))->publicarEvento($mensaje);
        } finally {
            Container::setInstance($anterior);
        }
    }
}
