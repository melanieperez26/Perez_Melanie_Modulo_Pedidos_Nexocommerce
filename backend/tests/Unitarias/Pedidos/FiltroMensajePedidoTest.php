<?php

declare(strict_types=1);

namespace Tests\Unitarias\Pedidos;

use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;
use App\Aplicacion\Pedidos\Servicios\FiltroMensajePedido;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FiltroMensajePedidoTest extends TestCase
{
    #[DataProvider('estados')]
    public function test_decide_por_estado_sin_cambiar_el_mensaje(string $tipo, string $estado, bool $aceptado, string $motivo): void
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
        $datosOriginales = $mensaje->toArray();

        $decision = (new FiltroMensajePedido)->evaluar($mensaje);

        $this->assertSame($aceptado, $decision->aceptado);
        $this->assertSame($motivo, $decision->motivo);
        $this->assertSame($datosOriginales, $mensaje->toArray());
    }

    public static function estados(): iterable
    {
        yield 'pendiente' => ['pedido.creado', 'PENDIENTE', false, 'estado_pendiente'];
        yield 'en preparacion' => ['pedido.en_preparacion', 'EN_PREPARACION', true, 'estado_operativo'];
        yield 'listo' => ['pedido.listo', 'LISTO', true, 'estado_operativo'];
        yield 'entregado' => ['pedido.entregado', 'ENTREGADO', true, 'estado_operativo'];
        yield 'tipo desconocido operativo' => ['pedido.otro', 'LISTO', true, 'estado_operativo'];
        yield 'estado invalido en DTO directo' => ['pedido.otro', 'INVALIDO', false, 'estado_invalido'];
    }
}
