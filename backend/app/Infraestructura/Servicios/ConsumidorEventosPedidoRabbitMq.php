<?php

declare(strict_types=1);

namespace App\Infraestructura\Servicios;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;

final readonly class ConsumidorEventosPedidoRabbitMq
{
    public function __construct(
        private ConexionEventosPedidoRabbitMq $conexion,
        private LiquidarEntregaEventoPedido $liquidacion,
    ) {}

    /**
     * @param  callable(string): void  $procesar
     * @param  callable(): bool  $detener
     */
    public function consumir(string $cola, callable $procesar, bool $unaVez, callable $detener): void
    {
        $this->conexion->conCanal(function (AMQPChannel $canal) use ($cola, $procesar, $unaVez, $detener): void {
            $canal->basic_qos(0, 1, false);
            $procesado = false;
            $canal->basic_consume($cola, '', false, false, false, false, function (AMQPMessage $entrega) use ($canal, $cola, $procesar, &$procesado): void {
                $this->liquidacion->manejar($canal, $entrega, $cola, $procesar);
                $procesado = true;
            });

            while ($canal->is_consuming() && ! $detener() && (! $unaVez || ! $procesado)) {
                try {
                    $canal->wait(null, false, 1.0);
                } catch (AMQPTimeoutException) {
                    if ($unaVez) {
                        break;
                    }
                }
            }
        });
    }
}
