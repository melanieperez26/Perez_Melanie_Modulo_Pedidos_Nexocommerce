<?php

declare(strict_types=1);

namespace Tests\Unitarias\Pedidos;

use App\Infraestructura\Servicios\TopologiaEventosPedido;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Wire\AMQPTable;
use PHPUnit\Framework\TestCase;

final class TopologiaEventosPedidoTest extends TestCase
{
    public function test_declara_solo_la_topologia_durable_de_la_practica_32(): void
    {
        $canal = $this->createMock(AMQPChannel::class);
        $canal->expects($this->once())->method('exchange_declare')->with('pedidos.eventos.distribucion', 'direct', false, true, false);
        $colas = [];
        $bindings = [];
        $canal->expects($this->exactly(6))->method('queue_declare')->willReturnCallback(
            function (string $cola, bool $pasiva, bool $durable, bool $exclusiva, bool $autoDelete, bool $noWait = false, AMQPTable|array $argumentos = []) use (&$colas): void {
                $this->assertSame([false, true, false, false, false], [$pasiva, $durable, $exclusiva, $autoDelete, $noWait]);
                $colas[$cola] = $argumentos instanceof AMQPTable ? $argumentos->getNativeData() : $argumentos;
            },
        );
        $canal->expects($this->exactly(5))->method('queue_bind')->willReturnCallback(
            function (string $cola, string $exchange, string $clave) use (&$bindings): void {
                $this->assertSame('pedidos.eventos.distribucion', $exchange);
                $bindings[$cola] = $clave;
            },
        );

        (new TopologiaEventosPedido)->declarar($canal);

        $argumentosTrabajo = [
            'x-queue-type' => 'quorum',
            'x-delivery-limit' => 2,
            'x-dead-letter-exchange' => 'pedidos.eventos.distribucion',
            'x-dead-letter-routing-key' => 'incidencias',
        ];
        $this->assertSame([
            'pedidos.eventos.incidencias' => [],
            'pedidos.no_enrutables' => [],
            'pedidos.eventos.entrada' => $argumentosTrabajo,
            'pedidos.produccion' => $argumentosTrabajo,
            'pedidos.entrega' => $argumentosTrabajo,
            'pedidos.auditoria' => $argumentosTrabajo,
        ], $colas);
        $this->assertSame([
            'pedidos.eventos.incidencias' => 'incidencias',
            'pedidos.no_enrutables' => 'no_enrutables',
            'pedidos.produccion' => 'produccion',
            'pedidos.entrega' => 'entrega',
            'pedidos.auditoria' => 'auditoria',
        ], $bindings);
    }
}
