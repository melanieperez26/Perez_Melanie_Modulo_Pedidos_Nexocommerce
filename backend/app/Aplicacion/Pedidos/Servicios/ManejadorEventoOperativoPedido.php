<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\Servicios;

use App\Aplicacion\Pedidos\Excepciones\MensajeEventoPedidoInvalido;
use Psr\Log\LoggerInterface;

abstract readonly class ManejadorEventoOperativoPedido
{
    protected const string TIPO = '';

    protected const string CONSUMIDOR = '';

    public function __construct(
        private ValidadorMensajeEventoPedido $validador,
        private LoggerInterface $logger,
    ) {}

    final public function procesar(string $cuerpo): void
    {
        $mensaje = $this->validador->validar($cuerpo);
        if ($mensaje->tipo !== static::TIPO) {
            throw new MensajeEventoPedidoInvalido('El tipo no corresponde al consumidor.');
        }

        $this->logger->info('pedidos.eventos.procesado', [
            'message_id' => $mensaje->message_id,
            'correlation_id' => $mensaje->correlation_id,
            'pedido_id' => $mensaje->pedido_id,
            'tipo' => $mensaje->tipo,
            'estado' => $mensaje->estado,
            'consumidor' => static::CONSUMIDOR,
            'resultado' => 'procesado',
        ]);
    }
}
