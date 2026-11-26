<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\Servicios;

use App\Aplicacion\Pedidos\Contratos\PublicadorEventosPedidoInterface;
use App\Aplicacion\Pedidos\Excepciones\MensajeEventoPedidoInvalido;
use Psr\Log\LoggerInterface;

final readonly class ProcesadorEntradaEventosPedido
{
    public function __construct(
        private ValidadorMensajeEventoPedido $validador,
        private FiltroMensajePedido $filtro,
        private EnrutadorMensajePedido $enrutador,
        private PublicadorEventosPedidoInterface $publicador,
        private LoggerInterface $logger,
    ) {}

    public function procesar(string $cuerpo): void
    {
        try {
            $mensaje = $this->validador->validar($cuerpo);
        } catch (MensajeEventoPedidoInvalido $exception) {
            $incidencia = ['resultado' => 'contrato_invalido', 'motivo' => $exception->getMessage()];
            $this->logger->warning('pedidos.eventos.contrato_invalido', $incidencia);
            $this->publicador->distribuir('pedidos.eventos.incidencias', $incidencia);

            return;
        }

        $contexto = [
            'message_id' => $mensaje->message_id,
            'correlation_id' => $mensaje->correlation_id,
            'pedido_id' => $mensaje->pedido_id,
            'estado' => $mensaje->estado,
        ];

        $decision = $this->filtro->evaluar($mensaje);
        if (! $decision->aceptado) {
            $this->logger->info('pedidos.eventos.filtrado', $contexto + ['motivo' => $decision->motivo]);

            return;
        }

        $destino = $this->enrutador->resolver($mensaje);
        $this->publicador->distribuir($destino, $mensaje->toArray());
        if ($destino === 'pedidos.no_enrutables') {
            $this->logger->info('pedidos.eventos.tipo_desconocido', $contexto + ['destino' => $destino]);

            return;
        }

        $this->logger->info('pedidos.eventos.enrutado', $contexto + ['tipo' => $mensaje->tipo, 'destino' => $destino]);
    }
}
