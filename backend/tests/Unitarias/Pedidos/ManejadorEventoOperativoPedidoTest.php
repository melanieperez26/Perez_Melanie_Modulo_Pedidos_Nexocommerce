<?php

declare(strict_types=1);

namespace Tests\Unitarias\Pedidos;

use App\Aplicacion\Pedidos\Excepciones\MensajeEventoPedidoInvalido;
use App\Aplicacion\Pedidos\Servicios\ManejadorEventoAuditoriaPedido;
use App\Aplicacion\Pedidos\Servicios\ManejadorEventoEntregaPedido;
use App\Aplicacion\Pedidos\Servicios\ManejadorEventoProduccionPedido;
use App\Aplicacion\Pedidos\Servicios\ValidadorMensajeEventoPedido;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class ManejadorEventoOperativoPedidoTest extends TestCase
{
    private const EVENTOS = [
        'pedido.en_preparacion' => 'EN_PREPARACION',
        'pedido.listo' => 'LISTO',
        'pedido.entregado' => 'ENTREGADO',
    ];

    #[DataProvider('consumidores')]
    public function test_registra_el_evento_propio(string $clase, string $consumidor, string $tipo): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->with('pedidos.eventos.procesado', [
            'message_id' => '550e8400-e29b-41d4-a716-446655440000',
            'correlation_id' => '550e8400-e29b-41d4-a716-446655440001',
            'pedido_id' => 42,
            'tipo' => $tipo,
            'estado' => self::EVENTOS[$tipo],
            'consumidor' => $consumidor,
            'resultado' => 'procesado',
        ]);

        (new $clase(new ValidadorMensajeEventoPedido, $logger))->procesar($this->mensaje($tipo));
    }

    #[DataProvider('eventosAjenos')]
    public function test_rechaza_los_eventos_de_otros_consumidores(string $clase, string $tipo): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');
        $this->expectException(MensajeEventoPedidoInvalido::class);

        (new $clase(new ValidadorMensajeEventoPedido, $logger))->procesar($this->mensaje($tipo));
    }

    public static function consumidores(): iterable
    {
        yield [ManejadorEventoProduccionPedido::class, 'produccion', 'pedido.en_preparacion'];
        yield [ManejadorEventoEntregaPedido::class, 'entrega', 'pedido.listo'];
        yield [ManejadorEventoAuditoriaPedido::class, 'auditoria', 'pedido.entregado'];
    }

    public static function eventosAjenos(): iterable
    {
        foreach (self::consumidores() as [$clase, $consumidor, $propio]) {
            foreach (array_diff(array_keys(self::EVENTOS), [$propio]) as $ajeno) {
                yield $consumidor.' rechaza '.$ajeno => [$clase, $ajeno];
            }
        }
    }

    private function mensaje(string $tipo): string
    {
        return json_encode([
            'message_id' => '550e8400-e29b-41d4-a716-446655440000',
            'correlation_id' => '550e8400-e29b-41d4-a716-446655440001',
            'tipo' => $tipo,
            'version' => 1,
            'prioridad' => 0,
            'ocurrido_en' => '2026-11-25T14:00:00Z',
            'payload' => ['pedido_id' => 42, 'estado' => self::EVENTOS[$tipo]],
        ], JSON_THROW_ON_ERROR);
    }
}
