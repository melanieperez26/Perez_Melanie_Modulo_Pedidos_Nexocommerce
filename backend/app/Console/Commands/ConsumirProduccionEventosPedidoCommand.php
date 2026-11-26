<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Aplicacion\Pedidos\Servicios\ManejadorEventoProduccionPedido;
use App\Infraestructura\Servicios\ConsumidorEventosPedidoRabbitMq;
use App\Infraestructura\Servicios\TopologiaEventosPedido;
use Psr\Log\LoggerInterface;

final class ConsumirProduccionEventosPedidoCommand extends ComandoConsumirEventosPedido
{
    protected $signature = 'laboratorio:consumir-pedidos-produccion {--once : Espera hasta un segundo para procesar como maximo una entrega}';

    protected $description = 'Consume la cola produccion de la practica 3.2';

    public function handle(ConsumidorEventosPedidoRabbitMq $consumidor, ManejadorEventoProduccionPedido $manejador, LoggerInterface $logger): int
    {
        return $this->ejecutar($consumidor, $logger, TopologiaEventosPedido::PRODUCCION, $manejador->procesar(...));
    }
}
