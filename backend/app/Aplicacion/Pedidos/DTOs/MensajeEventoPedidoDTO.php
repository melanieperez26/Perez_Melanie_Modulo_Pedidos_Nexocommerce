<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\DTOs;

final readonly class MensajeEventoPedidoDTO
{
    public const VERSION = 1;

    public const PEDIDO_CREADO = 'pedido.creado';

    public const PEDIDO_EN_PREPARACION = 'pedido.en_preparacion';

    public const PEDIDO_LISTO = 'pedido.listo';

    public const PEDIDO_ENTREGADO = 'pedido.entregado';

    public function __construct(
        public string $message_id,
        public string $correlation_id,
        public string $tipo,
        public int $version,
        public int $prioridad,
        public string $ocurrido_en,
        public int $pedido_id,
        public string $estado,
    ) {}

    /**
     * @return array{message_id: string, correlation_id: string, tipo: string, version: int, prioridad: int, ocurrido_en: string, payload: array{pedido_id: int, estado: string}}
     */
    public function toArray(): array
    {
        return [
            'message_id' => $this->message_id,
            'correlation_id' => $this->correlation_id,
            'tipo' => $this->tipo,
            'version' => $this->version,
            'prioridad' => $this->prioridad,
            'ocurrido_en' => $this->ocurrido_en,
            'payload' => [
                'pedido_id' => $this->pedido_id,
                'estado' => $this->estado,
            ],
        ];
    }
}
