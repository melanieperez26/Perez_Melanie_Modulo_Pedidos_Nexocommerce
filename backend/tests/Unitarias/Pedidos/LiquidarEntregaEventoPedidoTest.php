<?php

declare(strict_types=1);

namespace Tests\Unitarias\Pedidos;

use App\Aplicacion\Pedidos\Excepciones\MensajeEventoPedidoInvalido;
use App\Aplicacion\Pedidos\Excepciones\PublicacionEventoPedidoFallida;
use App\Infraestructura\Servicios\LiquidarEntregaEventoPedido;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class LiquidarEntregaEventoPedidoTest extends TestCase
{
    public function test_confirma_despues_de_terminar_el_procesamiento(): void
    {
        $pasos = [];
        $canal = $this->createMock(AMQPChannel::class);
        $canal->expects($this->never())->method('basic_reject');
        $canal->expects($this->once())->method('basic_ack')->with(7)->willReturnCallback(static function () use (&$pasos): void {
            $pasos[] = 'ack';
        });

        (new LiquidarEntregaEventoPedido(new NullLogger))->manejar(
            $canal,
            $this->entrega(false),
            'pedidos.eventos.entrada',
            static function (string $cuerpo) use (&$pasos): void {
                $pasos[] = $cuerpo;
            },
        );

        $this->assertSame(['cuerpo procesado', 'ack'], $pasos);
    }

    #[DataProvider('fallos')]
    public function test_no_confirma_un_fallo_y_aplica_el_reencolado_acotado(bool $redelivery, bool $permanente, bool $reencolar): void
    {
        $canal = $this->createMock(AMQPChannel::class);
        $canal->expects($this->never())->method('basic_ack');
        $canal->expects($this->once())->method('basic_reject')->with(7, $reencolar);
        $error = $permanente ? new MensajeEventoPedidoInvalido('tipo incorrecto') : new PublicacionEventoPedidoFallida('timeout_amqp');

        (new LiquidarEntregaEventoPedido(new NullLogger))->manejar(
            $canal,
            $this->entrega($redelivery),
            'pedidos.eventos.entrada',
            static function () use ($error): never {
                throw $error;
            },
        );
    }

    public static function fallos(): iterable
    {
        yield 'primer fallo transitorio' => [false, false, true];
        yield 'fallo transitorio repetido' => [true, false, false];
        yield 'error permanente' => [false, true, false];
    }

    private function entrega(bool $redelivery): AMQPMessage
    {
        $mensaje = new AMQPMessage('cuerpo procesado');
        $mensaje->setDeliveryInfo(7, $redelivery, '', 'pedidos.eventos.entrada');

        return $mensaje;
    }
}
