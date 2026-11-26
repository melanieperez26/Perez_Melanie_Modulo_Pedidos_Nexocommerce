<?php

declare(strict_types=1);

namespace App\Infraestructura\Servicios;

use App\Aplicacion\Pedidos\Contratos\PublicadorEventosPedidoInterface;
use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;
use App\Aplicacion\Pedidos\Excepciones\PublicacionEventoPedidoFallida;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

final readonly class PublicadorEventosPedidoRabbitMq implements PublicadorEventosPedidoInterface
{
    public function __construct(
        private ConexionCanalEventosPedido $conexion,
        private ConfirmarPublicacionEventoPedido $confirmacion,
    ) {}

    public function publicarEvento(MensajeEventoPedidoDTO $mensaje): void
    {
        $this->publicar('', TopologiaEventosPedido::ENTRADA, $mensaje->toArray());
    }

    public function distribuir(string $destino, array $datos): void
    {
        $this->publicar(TopologiaEventosPedido::EXCHANGE, TopologiaEventosPedido::clave($destino), $datos);
    }

    /** @param array<string, mixed> $datos */
    private function publicar(string $exchange, string $clave, array $datos): void
    {
        try {
            $propiedades = [
                'content_type' => 'application/json',
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            ];
            foreach (['message_id', 'correlation_id'] as $campo) {
                if (isset($datos[$campo])) {
                    $propiedades[$campo] = $datos[$campo];
                }
            }

            $mensaje = new AMQPMessage(json_encode($datos, JSON_THROW_ON_ERROR), $propiedades);
            $this->conexion->conCanal(fn (AMQPChannel $canal) => $this->confirmacion->publicar(
                $canal,
                $mensaje,
                $exchange,
                $clave,
                (float) config('services.rabbitmq.confirm_timeout', 5),
            ));
        } catch (PublicacionEventoPedidoFallida $exception) {
            throw $exception;
        } catch (AMQPTimeoutException $exception) {
            throw new PublicacionEventoPedidoFallida('timeout_amqp', previous: $exception);
        } catch (Throwable $exception) {
            throw new PublicacionEventoPedidoFallida('error_amqp', previous: $exception);
        }
    }
}
