<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Infraestructura\Servicios\ConsumidorEventosPedidoRabbitMq;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;
use Throwable;

abstract class ComandoConsumirEventosPedido extends Command
{
    /** @param callable(string): void $procesar */
    protected function ejecutar(ConsumidorEventosPedidoRabbitMq $consumidor, LoggerInterface $logger, string $cola, callable $procesar): int
    {
        $detener = false;
        if (function_exists('pcntl_signal') && defined('SIGINT') && defined('SIGTERM')) {
            $this->trap([SIGINT, SIGTERM], static function () use (&$detener): void {
                $detener = true;
            });
        }

        $unaVez = (bool) $this->option('once');
        try {
            $consumidor->consumir($cola, $procesar, $unaVez, static function () use (&$detener): bool {
                return $detener;
            });
        } catch (Throwable $exception) {
            $logger->error('pedidos.eventos.fallo_transporte', ['cola' => $cola, 'error' => $exception::class]);
            $this->components->error('El consumidor perdio la conexion o no pudo abrir la cola.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
