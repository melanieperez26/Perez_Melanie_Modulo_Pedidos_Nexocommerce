<?php

declare(strict_types=1);

namespace App\Dominio\Pedidos\Servicios;

final class EstadosPedido
{
    public const PENDIENTE = 'PENDIENTE';

    public const EN_PREPARACION = 'EN_PREPARACION';

    public const LISTO = 'LISTO';

    public const ENTREGADO = 'ENTREGADO';

    private const SECUENCIA = [self::PENDIENTE, self::EN_PREPARACION, self::LISTO, self::ENTREGADO];

    public static function esValido(string $estado): bool
    {
        return in_array($estado, self::SECUENCIA, true);
    }

    public static function admite(string $actual, string $siguiente): bool
    {
        $indice = array_search($actual, self::SECUENCIA, true);

        return $indice !== false && (self::SECUENCIA[$indice + 1] ?? null) === $siguiente;
    }
}
