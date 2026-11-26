<?php

declare(strict_types=1);

namespace App\Infraestructura\Servicios;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use RuntimeException;
use Throwable;

final class ConexionEventosPedidoRabbitMq implements ConexionCanalEventosPedido
{
    /** @template T
     * @param  callable(AMQPChannel): T  $operacion
     * @return T
     */
    public function conCanal(callable $operacion): mixed
    {
        $config = config('services.rabbitmq');
        if (empty($config['host']) || empty($config['user']) || empty($config['password']) || ($config['vhost'] ?? '') === '') {
            throw new RuntimeException('Configuracion AMQP incompleta.');
        }

        $conexion = null;
        $canal = null;
        try {
            $conexion = new AMQPStreamConnection(
                host: $config['host'],
                port: $config['port'],
                user: $config['user'],
                password: $config['password'],
                vhost: $config['vhost'],
                connection_timeout: $config['connection_timeout'],
                read_write_timeout: max(65, $config['connection_timeout'], $config['confirm_timeout'] + 1),
                heartbeat: 30,
                channel_rpc_timeout: 5,
            );
            $canal = $conexion->channel();

            return $operacion($canal);
        } finally {
            try {
                $canal?->close();
            } catch (Throwable) {
                // El cierre no cambia el resultado de la operacion ya confirmada.
            }

            try {
                $conexion?->close();
            } catch (Throwable) {
                // La conexion puede haberse perdido antes del cierre.
            }
        }
    }
}
