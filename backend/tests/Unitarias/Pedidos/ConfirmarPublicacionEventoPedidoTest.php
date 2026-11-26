<?php

declare(strict_types=1);

namespace Tests\Unitarias\Pedidos;

use App\Aplicacion\Pedidos\Excepciones\PublicacionEventoPedidoFallida;
use App\Infraestructura\Servicios\ConfirmarPublicacionEventoPedido;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfirmarPublicacionEventoPedidoTest extends TestCase
{
    #[DataProvider('respuestas')]
    public function test_evaluacion_de_confirmacion_y_publicacion_obligatoria(array $respuestas, ?string $error): void
    {
        $canal = $this->createMock(AMQPChannel::class);
        $mensaje = new AMQPMessage('{}');
        $handlers = [];
        foreach (['ack', 'nack', 'return'] as $respuesta) {
            $metodo = $respuesta === 'return' ? 'set_return_listener' : 'set_'.$respuesta.'_handler';
            $canal->expects($this->once())->method($metodo)->willReturnCallback(static function (callable $handler) use (&$handlers, $respuesta): void {
                $handlers[$respuesta] = $handler;
            });
        }
        $canal->expects($this->once())->method('confirm_select');
        $canal->expects($this->once())->method('basic_publish')->with($mensaje, 'pedidos.eventos.distribucion', 'entrega', true);
        $canal->expects($this->once())->method('wait_for_pending_acks_returns')->with(5.0)->willReturnCallback(
            static function () use (&$handlers, $respuestas): void {
                foreach ($respuestas as $respuesta) {
                    $handlers[$respuesta]();
                }
            },
        );
        if ($error !== null) {
            $this->expectException(PublicacionEventoPedidoFallida::class);
            $this->expectExceptionMessage($error);
        }

        (new ConfirmarPublicacionEventoPedido)->publicar($canal, $mensaje, 'pedidos.eventos.distribucion', 'entrega', 5.0);
    }

    public static function respuestas(): iterable
    {
        yield 'ack' => [['ack'], null];
        yield 'retorno mas ack' => [['return', 'ack'], 'publicacion_devuelta'];
        yield 'nack' => [['nack'], 'publicacion_rechazada'];
        yield 'sin confirmacion' => [[], 'sin_confirmacion'];
    }

    public function test_un_timeout_no_se_trata_como_confirmacion(): void
    {
        $canal = $this->createMock(AMQPChannel::class);
        $canal->expects($this->once())->method('wait_for_pending_acks_returns')->willThrowException(new AMQPTimeoutException('timeout'));
        $this->expectException(AMQPTimeoutException::class);

        (new ConfirmarPublicacionEventoPedido)->publicar($canal, new AMQPMessage('{}'), '', 'pedidos.eventos.entrada', 5.0);
    }
}
