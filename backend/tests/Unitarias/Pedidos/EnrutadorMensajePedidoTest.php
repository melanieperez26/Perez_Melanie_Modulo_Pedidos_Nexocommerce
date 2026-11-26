<?php

declare(strict_types=1);

namespace Tests\Unitarias\Pedidos;

use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;
use App\Aplicacion\Pedidos\Servicios\EnrutadorMensajePedido;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EnrutadorMensajePedidoTest extends TestCase
{
    #[DataProvider('reglasDeEnrutamiento')]
    public function test_devuelve_un_unico_destino_por_tipo(string $tipo, string $estado, string $destino): void
    {
        $mensaje = new MensajeEventoPedidoDTO(
            '550e8400-e29b-41d4-a716-446655440000',
            '550e8400-e29b-41d4-a716-446655440001',
            $tipo,
            1,
            0,
            '2026-11-25T14:00:00Z',
            42,
            $estado,
        );

        $resultado = (new EnrutadorMensajePedido)->resolver($mensaje);

        $this->assertSame($destino, $resultado);
    }

    public static function reglasDeEnrutamiento(): iterable
    {
        yield 'produccion' => ['pedido.en_preparacion', 'EN_PREPARACION', 'pedidos.produccion'];
        yield 'entrega' => ['pedido.listo', 'LISTO', 'pedidos.entrega'];
        yield 'auditoria' => ['pedido.entregado', 'ENTREGADO', 'pedidos.auditoria'];
        yield 'tipo desconocido' => ['pedido.otro', 'LISTO', 'pedidos.no_enrutables'];
    }
}
