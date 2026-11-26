<?php

declare(strict_types=1);

namespace App\Aplicacion\Pedidos\Servicios;

use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;
use App\Aplicacion\Pedidos\Excepciones\MensajeEventoPedidoInvalido;
use App\Dominio\Pedidos\Servicios\EstadosPedido;
use Illuminate\Support\Str;
use JsonException;
use stdClass;

final class ValidadorMensajeEventoPedido
{
    private const ESTADOS_POR_TIPO = [
        MensajeEventoPedidoDTO::PEDIDO_CREADO => EstadosPedido::PENDIENTE,
        MensajeEventoPedidoDTO::PEDIDO_EN_PREPARACION => EstadosPedido::EN_PREPARACION,
        MensajeEventoPedidoDTO::PEDIDO_LISTO => EstadosPedido::LISTO,
        MensajeEventoPedidoDTO::PEDIDO_ENTREGADO => EstadosPedido::ENTREGADO,
    ];

    public function validar(string $cuerpo): MensajeEventoPedidoDTO
    {
        try {
            $datos = json_decode($cuerpo, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new MensajeEventoPedidoInvalido('El cuerpo no contiene JSON valido.', previous: $exception);
        }

        if (! $datos instanceof stdClass) {
            throw new MensajeEventoPedidoInvalido('El mensaje debe ser un objeto JSON.');
        }

        if (! Str::isUuid($datos->message_id ?? null) || ! Str::isUuid($datos->correlation_id ?? null)) {
            throw new MensajeEventoPedidoInvalido('message_id y correlation_id deben ser UUID.');
        }

        if (! is_string($datos->tipo ?? null) || trim($datos->tipo) === '') {
            throw new MensajeEventoPedidoInvalido('tipo debe ser una cadena no vacia.');
        }

        if (($datos->version ?? null) !== MensajeEventoPedidoDTO::VERSION) {
            throw new MensajeEventoPedidoInvalido('version debe ser el entero 1.');
        }

        if (! is_int($datos->prioridad ?? null) || $datos->prioridad < 0 || $datos->prioridad > 9) {
            throw new MensajeEventoPedidoInvalido('prioridad debe ser un entero entre 0 y 9.');
        }

        if (! is_string($datos->ocurrido_en ?? null) || ! $this->esFechaIso8601($datos->ocurrido_en)) {
            throw new MensajeEventoPedidoInvalido('ocurrido_en debe ser una fecha ISO 8601 valida con zona horaria.');
        }

        $payload = $datos->payload ?? null;
        if (! $payload instanceof stdClass) {
            throw new MensajeEventoPedidoInvalido('payload debe ser un objeto JSON.');
        }

        if (! is_int($payload->pedido_id ?? null) || $payload->pedido_id < 1) {
            throw new MensajeEventoPedidoInvalido('payload.pedido_id debe ser un entero positivo.');
        }

        if (! is_string($payload->estado ?? null) || ! EstadosPedido::esValido($payload->estado)) {
            throw new MensajeEventoPedidoInvalido('payload.estado debe ser un estado valido de pedidos.');
        }

        $estadoEsperado = self::ESTADOS_POR_TIPO[$datos->tipo] ?? null;
        if ($estadoEsperado !== null && $payload->estado !== $estadoEsperado) {
            throw new MensajeEventoPedidoInvalido('payload.estado no corresponde al tipo del evento.');
        }

        return new MensajeEventoPedidoDTO(
            $datos->message_id,
            $datos->correlation_id,
            $datos->tipo,
            $datos->version,
            $datos->prioridad,
            $datos->ocurrido_en,
            $payload->pedido_id,
            $payload->estado,
        );
    }

    private function esFechaIso8601(string $valor): bool
    {
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d+)?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)\z/', $valor)) {
            return false;
        }

        $fecha = date_parse($valor);

        return $fecha['error_count'] === 0 && $fecha['warning_count'] === 0;
    }
}
