<?php

declare(strict_types=1);

namespace App\Infraestructura\Servicios;

use App\Aplicacion\Pedidos\Excepciones\MensajeEventoPedidoInvalido;
use App\Aplicacion\Pedidos\Excepciones\PublicacionEventoPedidoFallida;
use Illuminate\Support\Str;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class LiquidarEntregaEventoPedido
{
    public function __construct(private LoggerInterface $logger) {}

    /** @param callable(string): void $procesar */
    public function manejar(AMQPChannel $canal, AMQPMessage $entrega, string $cola, callable $procesar): void
    {
        $tag = $entrega->getDeliveryTag();
        try {
            $procesar($entrega->getBody());
        } catch (MensajeEventoPedidoInvalido $exception) {
            $this->logger->warning('pedidos.eventos.contrato_invalido', $this->contexto($entrega, $cola) + [
                'motivo' => $exception->getMessage(),
            ]);
            $canal->basic_reject($tag, false);

            return;
        } catch (Throwable $exception) {
            $reencolar = ! $entrega->isRedelivered();
            $falloTransporte = $exception instanceof PublicacionEventoPedidoFallida;
            $evento = $falloTransporte ? 'fallo_transporte' : 'fallo_procesamiento';
            $this->logger->error('pedidos.eventos.'.$evento, $this->contexto($entrega, $cola) + [
                'motivo' => $falloTransporte ? $exception->getMessage() : $exception::class,
                'reencolar' => $reencolar,
            ]);
            $canal->basic_reject($tag, $reencolar);

            return;
        }

        $canal->basic_ack($tag);
    }

    /** @return array<string, string> */
    private function contexto(AMQPMessage $entrega, string $cola): array
    {
        $propiedades = $entrega->get_properties();
        $contexto = ['cola' => $cola];

        foreach (['message_id', 'correlation_id'] as $campo) {
            if (Str::isUuid($propiedades[$campo] ?? null)) {
                $contexto[$campo] = $propiedades[$campo];
            }
        }

        return $contexto;
    }
}
