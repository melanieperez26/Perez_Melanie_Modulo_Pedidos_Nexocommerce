<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Infraestructura\Servicios\ConexionEventosPedidoRabbitMq;
use App\Infraestructura\Servicios\TopologiaEventosPedido;
use Illuminate\Console\Command;
use Throwable;

final class DeclararTopologiaEventosPedidoCommand extends Command
{
    protected $signature = 'laboratorio:declarar-topologia-eventos-pedido';

    protected $description = 'Declara la topologia RabbitMQ de la practica 3.2';

    public function handle(ConexionEventosPedidoRabbitMq $conexion, TopologiaEventosPedido $topologia): int
    {
        try {
            $conexion->conCanal($topologia->declarar(...));
        } catch (Throwable) {
            $this->components->error('No se pudo declarar la topologia 3.2. Verifique la conexion, los permisos y las declaraciones existentes.');

            return self::FAILURE;
        }

        $this->components->info('Topologia 3.2 declarada.');

        return self::SUCCESS;
    }
}
