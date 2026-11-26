<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Aplicacion\Pedidos\Servicios\ManejadorEventoEntregaPedido;
use App\Infraestructura\Servicios\ConsumidorEventosPedidoRabbitMq;
use App\Infraestructura\Servicios\TopologiaEventosPedido;
use Psr\Log\LoggerInterface;

final class ConsumirEntregaEventosPedidoCommand extends ComandoConsumirEventosPedido
{
    protected $signature = 'laboratorio:consumir-pedidos-entrega {--once : Espera hasta un segundo para procesar como maximo una entrega}';

    protected $description = 'Consume la cola entrega de la practica 3.2';

    public function handle(ConsumidorEventosPedidoRabbitMq $consumidor, ManejadorEventoEntregaPedido $manejador, LoggerInterface $logger): int
    {
        return $this->ejecutar($consumidor, $logger, TopologiaEventosPedido::ENTREGA, $manejador->procesar(...));
    }
}
