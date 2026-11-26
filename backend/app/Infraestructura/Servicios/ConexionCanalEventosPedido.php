<?php

declare(strict_types=1);

namespace App\Infraestructura\Servicios;

use PhpAmqpLib\Channel\AMQPChannel;

interface ConexionCanalEventosPedido
{
    /**
     * @template T
     *
     * @param  callable(AMQPChannel): T  $operacion
     * @return T
     */
    public function conCanal(callable $operacion): mixed;
}
