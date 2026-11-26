<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Aplicacion\Pedidos\Servicios\ProcesadorEntradaEventosPedido;
use App\Infraestructura\Servicios\ConsumidorEventosPedidoRabbitMq;
use App\Infraestructura\Servicios\TopologiaEventosPedido;
use Psr\Log\LoggerInterface;

final class ConsumirEntradaEventosPedidoCommand extends ComandoConsumirEventosPedido
{
    protected $signature = 'laboratorio:consumir-eventos-pedido-entrada {--once : Espera hasta un segundo para procesar como maximo una entrega}';

    protected $description = 'Consume la cola entrada de la practica 3.2';

    public function handle(ConsumidorEventosPedidoRabbitMq $consumidor, ProcesadorEntradaEventosPedido $manejador, LoggerInterface $logger): int
    {
        return $this->ejecutar($consumidor, $logger, TopologiaEventosPedido::ENTRADA, $manejador->procesar(...));
    }
}
