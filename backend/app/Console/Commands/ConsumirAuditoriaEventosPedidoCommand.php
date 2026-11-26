<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Aplicacion\Pedidos\Servicios\ManejadorEventoAuditoriaPedido;
use App\Infraestructura\Servicios\ConsumidorEventosPedidoRabbitMq;
use App\Infraestructura\Servicios\TopologiaEventosPedido;
use Psr\Log\LoggerInterface;

final class ConsumirAuditoriaEventosPedidoCommand extends ComandoConsumirEventosPedido
{
    protected $signature = 'laboratorio:consumir-pedidos-auditoria {--once : Espera hasta un segundo para procesar como maximo una entrega}';

    protected $description = 'Consume la cola auditoria de la practica 3.2';

    public function handle(ConsumidorEventosPedidoRabbitMq $consumidor, ManejadorEventoAuditoriaPedido $manejador, LoggerInterface $logger): int
    {
        return $this->ejecutar($consumidor, $logger, TopologiaEventosPedido::AUDITORIA, $manejador->procesar(...));
    }
}
