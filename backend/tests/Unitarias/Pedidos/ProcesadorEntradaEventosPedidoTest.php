<?php

declare(strict_types=1);

namespace Tests\Unitarias\Pedidos;

use App\Aplicacion\Pedidos\Contratos\PublicadorEventosPedidoInterface;
use App\Aplicacion\Pedidos\Excepciones\PublicacionEventoPedidoFallida;
use App\Aplicacion\Pedidos\Servicios\EnrutadorMensajePedido;
use App\Aplicacion\Pedidos\Servicios\FiltroMensajePedido;
use App\Aplicacion\Pedidos\Servicios\ProcesadorEntradaEventosPedido;
use App\Aplicacion\Pedidos\Servicios\ValidadorMensajeEventoPedido;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class ProcesadorEntradaEventosPedidoTest extends TestCase
{
    #[DataProvider('destinos')]
    public function test_publica_exclusivamente_al_destino_y_registra_la_decision(string $tipo, string $estado, string $destino, string $evento): void
    {
        $datos = $this->datos($tipo, $estado);
        $publicador = $this->createMock(PublicadorEventosPedidoInterface::class);
        $publicador->expects($this->once())->method('distribuir')->with($destino, $datos);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->with($evento, $this->callback(
            static fn (array $contexto): bool => $contexto['destino'] === $destino
                && $contexto['correlation_id'] === $datos['correlation_id'],
        ));

        $this->procesador($publicador, $logger)->procesar(json_encode($datos, JSON_THROW_ON_ERROR));
    }

    public static function destinos(): iterable
    {
        yield ['pedido.en_preparacion', 'EN_PREPARACION', 'pedidos.produccion', 'pedidos.eventos.enrutado'];
        yield ['pedido.listo', 'LISTO', 'pedidos.entrega', 'pedidos.eventos.enrutado'];
        yield ['pedido.entregado', 'ENTREGADO', 'pedidos.auditoria', 'pedidos.eventos.enrutado'];
        yield ['pedido.otro', 'LISTO', 'pedidos.no_enrutables', 'pedidos.eventos.tipo_desconocido'];
    }

    #[DataProvider('pendientesValidos')]
    public function test_filtra_antes_de_publicar_o_enrutar(string $tipo): void
    {
        $publicador = $this->createMock(PublicadorEventosPedidoInterface::class);
        $publicador->expects($this->never())->method('distribuir');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->with('pedidos.eventos.filtrado', $this->callback(
            static fn (array $contexto): bool => $contexto['motivo'] === 'estado_pendiente',
        ));

        $this->procesador($publicador, $logger)->procesar(json_encode($this->datos($tipo, 'PENDIENTE'), JSON_THROW_ON_ERROR));
    }

    public static function pendientesValidos(): iterable
    {
        yield 'creado' => ['pedido.creado'];
        yield 'desconocido' => ['pedido.otro'];
    }

    public function test_valida_antes_de_filtrar_y_publica_solamente_una_incidencia_sanitizada(): void
    {
        $datos = $this->datos('pedido.listo', 'PENDIENTE');
        $datos['campo_adicional'] = 'dato que no debe aparecer en registros';
        $incidencia = ['resultado' => 'contrato_invalido', 'motivo' => 'payload.estado no corresponde al tipo del evento.'];
        $publicador = $this->createMock(PublicadorEventosPedidoInterface::class);
        $publicador->expects($this->once())->method('distribuir')->with('pedidos.eventos.incidencias', $incidencia);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with('pedidos.eventos.contrato_invalido', $incidencia);
        $logger->expects($this->never())->method('info');

        $this->procesador($publicador, $logger)->procesar(json_encode($datos, JSON_THROW_ON_ERROR));
    }

    public function test_propaga_el_fallo_de_publicacion_sin_registrar_un_enrutamiento_exitoso(): void
    {
        $datos = $this->datos('pedido.listo', 'LISTO');
        $publicador = $this->createMock(PublicadorEventosPedidoInterface::class);
        $publicador->expects($this->once())->method('distribuir')->willThrowException(new PublicacionEventoPedidoFallida('timeout_amqp'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');

        $this->expectException(PublicacionEventoPedidoFallida::class);

        $this->procesador($publicador, $logger)->procesar(json_encode($datos, JSON_THROW_ON_ERROR));
    }

    private function procesador(PublicadorEventosPedidoInterface $publicador, LoggerInterface $logger): ProcesadorEntradaEventosPedido
    {
        return new ProcesadorEntradaEventosPedido(new ValidadorMensajeEventoPedido, new FiltroMensajePedido, new EnrutadorMensajePedido, $publicador, $logger);
    }

    private function datos(string $tipo, string $estado): array
    {
        return [
            'message_id' => '550e8400-e29b-41d4-a716-446655440000',
            'correlation_id' => '550e8400-e29b-41d4-a716-446655440001',
            'tipo' => $tipo,
            'version' => 1,
            'prioridad' => 0,
            'ocurrido_en' => '2026-11-25T14:00:00Z',
            'payload' => ['pedido_id' => 42, 'estado' => $estado],
        ];
    }
}
