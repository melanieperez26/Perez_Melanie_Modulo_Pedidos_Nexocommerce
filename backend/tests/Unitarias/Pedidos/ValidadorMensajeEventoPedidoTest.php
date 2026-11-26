<?php

declare(strict_types=1);

namespace Tests\Unitarias\Pedidos;

use App\Aplicacion\Pedidos\Excepciones\MensajeEventoPedidoInvalido;
use App\Aplicacion\Pedidos\Servicios\ValidadorMensajeEventoPedido;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidadorMensajeEventoPedidoTest extends TestCase
{
    private const MENSAJE = [
        'message_id' => '550e8400-e29b-41d4-a716-446655440000',
        'correlation_id' => '550e8400-e29b-41d4-a716-446655440001',
        'tipo' => 'pedido.listo',
        'version' => 1,
        'prioridad' => 0,
        'ocurrido_en' => '2026-11-25T14:00:00Z',
        'payload' => ['pedido_id' => 42, 'estado' => 'LISTO'],
    ];

    #[DataProvider('contratosValidos')]
    public function test_valida_y_conserva_los_campos_del_contrato(string $tipo, string $estado, int $prioridad, string $fecha): void
    {
        $datos = array_replace_recursive(self::MENSAJE, [
            'tipo' => $tipo,
            'prioridad' => $prioridad,
            'ocurrido_en' => $fecha,
            'payload' => ['estado' => $estado],
        ]);

        $mensaje = (new ValidadorMensajeEventoPedido)->validar(json_encode($datos, JSON_THROW_ON_ERROR));

        $this->assertSame($datos, $mensaje->toArray());
    }

    public static function contratosValidos(): iterable
    {
        yield 'creado' => ['pedido.creado', 'PENDIENTE', 0, '2026-11-25T14:00:00Z'];
        yield 'en preparacion' => ['pedido.en_preparacion', 'EN_PREPARACION', 9, '2026-11-25T09:00:00.123-05:00'];
        yield 'listo' => ['pedido.listo', 'LISTO', 4, '2024-02-29T14:00:00Z'];
        yield 'entregado' => ['pedido.entregado', 'ENTREGADO', 4, '2026-11-25T14:00:00+00:00'];
        yield 'tipo desconocido' => ['pedido.otro', 'LISTO', 4, '2026-11-25T14:00:00Z'];
    }

    #[DataProvider('camposObligatorios')]
    public function test_rechaza_cada_campo_obligatorio_ausente(string $campo, ?string $anidado = null): void
    {
        $datos = self::MENSAJE;
        if ($anidado === null) {
            unset($datos[$campo]);
        } else {
            unset($datos[$campo][$anidado]);
        }

        $this->expectException(MensajeEventoPedidoInvalido::class);

        (new ValidadorMensajeEventoPedido)->validar(json_encode($datos, JSON_THROW_ON_ERROR));
    }

    public static function camposObligatorios(): iterable
    {
        foreach (array_keys(self::MENSAJE) as $campo) {
            yield $campo => [$campo];
        }

        yield 'payload.pedido_id' => ['payload', 'pedido_id'];
        yield 'payload.estado' => ['payload', 'estado'];
    }

    #[DataProvider('camposInvalidos')]
    public function test_rechaza_tipos_valores_y_combinaciones_invalidas(array $cambios, string $campo): void
    {
        $datos = array_replace(self::MENSAJE, $cambios);

        $this->expectException(MensajeEventoPedidoInvalido::class);
        $this->expectExceptionMessage($campo);

        (new ValidadorMensajeEventoPedido)->validar(json_encode($datos, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    public static function camposInvalidos(): iterable
    {
        yield 'message_id malformado' => [['message_id' => 'sin-uuid'], 'message_id'];
        yield 'correlation_id malformado' => [['correlation_id' => 'sin-uuid'], 'correlation_id'];
        yield 'tipo numerico' => [['tipo' => 15], 'tipo'];
        yield 'tipo vacio' => [['tipo' => '  '], 'tipo'];
        yield 'version como cadena' => [['version' => '1'], 'version'];
        yield 'version decimal' => [['version' => 1.0], 'version'];
        yield 'version no soportada' => [['version' => 2], 'version'];
        yield 'prioridad negativa' => [['prioridad' => -1], 'prioridad'];
        yield 'prioridad mayor que nueve' => [['prioridad' => 10], 'prioridad'];
        yield 'prioridad decimal' => [['prioridad' => 1.5], 'prioridad'];
        yield 'prioridad como cadena' => [['prioridad' => '0'], 'prioridad'];
        yield 'fecha imposible' => [['ocurrido_en' => '2026-02-29T14:00:00Z'], 'ocurrido_en'];
        yield 'hora imposible' => [['ocurrido_en' => '2026-11-25T25:00:00Z'], 'ocurrido_en'];
        yield 'fecha sin zona' => [['ocurrido_en' => '2026-11-25T14:00:00'], 'ocurrido_en'];
        yield 'zona invalida' => [['ocurrido_en' => '2026-11-25T14:00:00+05:60'], 'ocurrido_en'];
        yield 'payload como lista' => [['payload' => [42, 'LISTO']], 'payload'];
        yield 'pedido no positivo' => [['payload' => ['pedido_id' => 0, 'estado' => 'LISTO']], 'payload.pedido_id'];
        yield 'pedido como cadena' => [['payload' => ['pedido_id' => '42', 'estado' => 'LISTO']], 'payload.pedido_id'];
        yield 'estado invalido' => [['payload' => ['pedido_id' => 42, 'estado' => 'CANCELADO']], 'payload.estado debe ser'];

        foreach (['pedido.creado', 'pedido.en_preparacion', 'pedido.listo', 'pedido.entregado'] as $tipo) {
            $estado = $tipo === 'pedido.listo' ? 'ENTREGADO' : 'LISTO';

            yield $tipo.' incoherente' => [
                ['tipo' => $tipo, 'payload' => ['pedido_id' => 42, 'estado' => $estado]],
                'payload.estado no corresponde',
            ];
        }
    }

    public function test_rechaza_un_cuerpo_malformado(): void
    {
        $this->expectException(MensajeEventoPedidoInvalido::class);
        $this->expectExceptionMessage('JSON valido');

        (new ValidadorMensajeEventoPedido)->validar('{');
    }

    public function test_rechaza_una_raiz_que_no_es_objeto(): void
    {
        $this->expectException(MensajeEventoPedidoInvalido::class);
        $this->expectExceptionMessage('objeto JSON');

        (new ValidadorMensajeEventoPedido)->validar('[]');
    }
}
