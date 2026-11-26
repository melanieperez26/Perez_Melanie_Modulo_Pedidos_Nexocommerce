<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\Listeners;

use App\Aplicacion\Pedidos\Contratos\PublicadorEventosPedidoInterface;
use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;
use App\Dominio\Notificaciones\Eventos\EstadoPedidoCambiado;
use App\Dominio\Notificaciones\Eventos\PedidoCreado;
use App\Dominio\Pedidos\Servicios\EstadosPedido;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class PublicarEventoPedidoTrasCommit
{
    public function __construct(
        private ConnectionResolverInterface $conexiones,
        private Request $solicitud,
        private PublicadorEventosPedidoInterface $publicador,
        private LoggerInterface $logger,
    ) {}

    public function pedidoCreado(PedidoCreado $evento): void
    {
        $this->programar($evento->pedidoId, MensajeEventoPedidoDTO::PEDIDO_CREADO, EstadosPedido::PENDIENTE);
    }

    public function estadoPedidoCambiado(EstadoPedidoCambiado $evento): void
    {
        $tipo = match ($evento->estado) {
            EstadosPedido::EN_PREPARACION => MensajeEventoPedidoDTO::PEDIDO_EN_PREPARACION,
            EstadosPedido::LISTO => MensajeEventoPedidoDTO::PEDIDO_LISTO,
            EstadosPedido::ENTREGADO => MensajeEventoPedidoDTO::PEDIDO_ENTREGADO,
            default => null,
        };

        if ($tipo !== null) {
            $this->programar($evento->pedidoId, $tipo, $evento->estado);
        }
    }

    private function programar(int $pedidoId, string $tipo, string $estado): void
    {
        $conexion = $this->conexiones->connection();
        if ($conexion->transactionLevel() === 0) {
            return;
        }

        $correlationId = $this->solicitud->header('X-Correlation-ID');
        $mensaje = new MensajeEventoPedidoDTO(
            message_id: (string) Str::uuid(),
            correlation_id: Str::isUuid($correlationId) ? $correlationId : (string) Str::uuid(),
            tipo: $tipo,
            version: MensajeEventoPedidoDTO::VERSION,
            prioridad: 0,
            ocurrido_en: (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'),
            pedido_id: $pedidoId,
            estado: $estado,
        );

        $conexion->afterCommit(fn () => $this->publicar($mensaje));
    }

    private function publicar(MensajeEventoPedidoDTO $mensaje): void
    {
        try {
            $this->publicador->publicarEvento($mensaje);
        } catch (Throwable $exception) {
            $this->logger->error('pedidos.eventos.fallo_publicacion_post_commit', [
                'message_id' => $mensaje->message_id,
                'correlation_id' => $mensaje->correlation_id,
                'pedido_id' => $mensaje->pedido_id,
                'tipo' => $mensaje->tipo,
                'error' => $exception::class,
            ]);
        }
    }
}
