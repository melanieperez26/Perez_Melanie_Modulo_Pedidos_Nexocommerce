<?php

declare(strict_types=1);

namespace App\Infraestructura\Servicios;

use InvalidArgumentException;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Wire\AMQPTable;

final class TopologiaEventosPedido
{
    public const ENTRADA = 'pedidos.eventos.entrada';

    public const EXCHANGE = 'pedidos.eventos.distribucion';

    public const PRODUCCION = 'pedidos.produccion';

    public const ENTREGA = 'pedidos.entrega';

    public const AUDITORIA = 'pedidos.auditoria';

    public const NO_ENRUTABLES = 'pedidos.no_enrutables';

    public const INCIDENCIAS = 'pedidos.eventos.incidencias';

    private const CLAVES = [
        self::PRODUCCION => 'produccion',
        self::ENTREGA => 'entrega',
        self::AUDITORIA => 'auditoria',
        self::NO_ENRUTABLES => 'no_enrutables',
        self::INCIDENCIAS => 'incidencias',
    ];

    public static function clave(string $destino): string
    {
        return self::CLAVES[$destino] ?? throw new InvalidArgumentException('Destino fuera de la topologia 3.2.');
    }

    public function declarar(AMQPChannel $canal): void
    {
        $canal->exchange_declare(self::EXCHANGE, 'direct', false, true, false);

        foreach ([self::INCIDENCIAS, self::NO_ENRUTABLES] as $cola) {
            $canal->queue_declare($cola, false, true, false, false);
            $canal->queue_bind($cola, self::EXCHANGE, self::clave($cola));
        }

        $argumentos = new AMQPTable([
            'x-queue-type' => 'quorum',
            'x-delivery-limit' => 2,
            'x-dead-letter-exchange' => self::EXCHANGE,
            'x-dead-letter-routing-key' => self::clave(self::INCIDENCIAS),
        ]);

        foreach ([self::ENTRADA, self::PRODUCCION, self::ENTREGA, self::AUDITORIA] as $cola) {
            $canal->queue_declare($cola, false, true, false, false, arguments: $argumentos);
            if ($cola !== self::ENTRADA) {
                $canal->queue_bind($cola, self::EXCHANGE, self::clave($cola));
            }
        }
    }
}
