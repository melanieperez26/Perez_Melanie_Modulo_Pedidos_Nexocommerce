<?php

declare(strict_types=1);

namespace Tests\Unitarias\Pedidos;

use App\Aplicacion\Pedidos\Contratos\PublicadorEventosPedidoInterface;
use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;
use App\Aplicacion\Pedidos\Excepciones\PublicacionEventoPedidoFallida;
use App\Aplicacion\Pedidos\Listeners\PublicarEventoPedidoTrasCommit;
use App\Dominio\Notificaciones\Eventos\EstadoPedidoCambiado;
use App\Dominio\Notificaciones\Eventos\PedidoCreado;
use App\Dominio\Notificaciones\Repositorios\NotificacionRepositorioInterface;
use App\Providers\AppServiceProvider;
use DateTimeImmutable;
use Illuminate\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class PublicarEventoPedidoTrasCommitTest extends TestCase
{
    private const CORRELACION = '550e8400-e29b-41d4-a716-446655440001';

    #[DataProvider('eventos')]
    public function test_publica_el_contrato_del_evento_solo_tras_el_commit(PedidoCreado|EstadoPedidoCambiado $evento, string $metodo, string $tipo, string $estado): void
    {
        $inicio = new DateTimeImmutable;
        $pedidos = [];
        $publicador = $this->createMock(PublicadorEventosPedidoInterface::class);
        $publicador->expects($this->once())->method('publicarEvento')->willReturnCallback(
            static function (MensajeEventoPedidoDTO $mensaje) use (&$pedidos): void {
                $pedidos[] = $mensaje->toArray();
            },
        );
        $conexion = $this->conexion();
        $solicitud = Request::create('/', server: ['HTTP_X_CORRELATION_ID' => self::CORRELACION]);
        $listener = $this->listener($conexion, $publicador, $solicitud);

        $conexion->beginTransaction();
        $listener->$metodo($evento);
        $finEvento = new DateTimeImmutable;
        $solicitud->headers->remove('X-Correlation-ID');
        $this->assertSame([], $pedidos);
        $conexion->commit();

        $mensaje = $pedidos[0];
        $this->assertSame([
            'message_id' => $mensaje['message_id'],
            'correlation_id' => self::CORRELACION,
            'tipo' => $tipo,
            'version' => 1,
            'prioridad' => 0,
            'ocurrido_en' => $mensaje['ocurrido_en'],
            'payload' => ['pedido_id' => 42, 'estado' => $estado],
        ], $mensaje);
        $this->assertTrue(Str::isUuid($mensaje['message_id']));
        $ocurrido = new DateTimeImmutable($mensaje['ocurrido_en']);
        $this->assertGreaterThanOrEqual($inicio, $ocurrido);
        $this->assertLessThanOrEqual($finEvento, $ocurrido);
    }

    public static function eventos(): iterable
    {
        yield 'creado' => [new PedidoCreado(42, 7), 'pedidoCreado', 'pedido.creado', 'PENDIENTE'];
        yield 'preparacion' => [new EstadoPedidoCambiado(42, 7, 'EN_PREPARACION'), 'estadoPedidoCambiado', 'pedido.en_preparacion', 'EN_PREPARACION'];
        yield 'listo' => [new EstadoPedidoCambiado(42, 7, 'LISTO'), 'estadoPedidoCambiado', 'pedido.listo', 'LISTO'];
        yield 'entregado' => [new EstadoPedidoCambiado(42, 7, 'ENTREGADO'), 'estadoPedidoCambiado', 'pedido.entregado', 'ENTREGADO'];
    }

    public function test_genera_identificadores_si_la_correlacion_falta_o_es_invalida(): void
    {
        $mensajes = [];
        $publicador = $this->createMock(PublicadorEventosPedidoInterface::class);
        $publicador->expects($this->exactly(2))->method('publicarEvento')->willReturnCallback(
            static function (MensajeEventoPedidoDTO $mensaje) use (&$mensajes): void {
                $mensajes[] = $mensaje;
            },
        );
        $conexion = $this->conexion();
        $solicitud = Request::create('/');
        $listener = $this->listener($conexion, $publicador, $solicitud);

        $conexion->beginTransaction();
        $listener->pedidoCreado(new PedidoCreado(42, 7));
        $solicitud->headers->set('X-Correlation-ID', 'correlacion-invalida');
        $listener->pedidoCreado(new PedidoCreado(43, 7));
        $conexion->commit();

        foreach ($mensajes as $mensaje) {
            $this->assertTrue(Str::isUuid($mensaje->correlation_id));
            $this->assertTrue(Str::isUuid($mensaje->message_id));
        }
        $this->assertNotSame($mensajes[0]->message_id, $mensajes[1]->message_id);
        $this->assertNotSame($mensajes[0]->correlation_id, $mensajes[1]->correlation_id);
    }

    public function test_descarta_el_callback_al_revertir_y_no_publica_sin_transaccion(): void
    {
        $publicador = $this->createMock(PublicadorEventosPedidoInterface::class);
        $publicador->expects($this->never())->method('publicarEvento');
        $conexion = $this->conexion();
        $listener = $this->listener($conexion, $publicador, Request::create('/'));

        $listener->pedidoCreado(new PedidoCreado(42, 7));
        $conexion->beginTransaction();
        $listener->pedidoCreado(new PedidoCreado(43, 7));
        $conexion->rollBack();
        $conexion->beginTransaction();
        $conexion->commit();

        $this->assertSame(0, $conexion->transactionLevel());
    }

    public function test_espera_el_commit_externo_despues_de_un_commit_anidado(): void
    {
        $conexion = $this->conexion();
        $publicado = false;
        $publicador = $this->createMock(PublicadorEventosPedidoInterface::class);
        $publicador->expects($this->once())->method('publicarEvento')->willReturnCallback(static function () use (&$publicado): void {
            $publicado = true;
        });

        $conexion->beginTransaction();
        $conexion->beginTransaction();
        $this->listener($conexion, $publicador, Request::create('/'))->pedidoCreado(new PedidoCreado(42, 7));
        $conexion->commit();
        $this->assertFalse($publicado);
        $conexion->commit();

        $this->assertTrue($publicado);
    }

    public function test_registra_un_fallo_post_commit_sin_propagar_la_excepcion(): void
    {
        $enviado = null;
        $publicador = $this->createMock(PublicadorEventosPedidoInterface::class);
        $publicador->expects($this->once())->method('publicarEvento')->willReturnCallback(
            static function (MensajeEventoPedidoDTO $mensaje) use (&$enviado): never {
                $enviado = $mensaje;

                throw new PublicacionEventoPedidoFallida('mensaje interno de transporte');
            },
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with(
            'pedidos.eventos.fallo_publicacion_post_commit',
            $this->callback(static function (array $contexto) use (&$enviado): bool {
                return $contexto === [
                    'message_id' => $enviado->message_id,
                    'correlation_id' => self::CORRELACION,
                    'pedido_id' => 42,
                    'tipo' => 'pedido.creado',
                    'error' => PublicacionEventoPedidoFallida::class,
                ];
            }),
        );
        $conexion = $this->conexion();
        $solicitud = Request::create('/', server: ['HTTP_X_CORRELATION_ID' => self::CORRELACION]);

        $conexion->beginTransaction();
        $this->listener($conexion, $publicador, $solicitud, $logger)->pedidoCreado(new PedidoCreado(42, 7));
        $conexion->commit();

        $this->assertSame(0, $conexion->transactionLevel());
    }

    public function test_el_registro_real_conserva_los_avisos_sin_duplicarlos(): void
    {
        $conexion = $this->conexion();
        $pasos = [];
        $publicador = $this->createMock(PublicadorEventosPedidoInterface::class);
        $publicador->expects($this->exactly(2))->method('publicarEvento')->willReturnCallback(
            static function (MensajeEventoPedidoDTO $mensaje) use (&$pasos): void {
                $pasos[] = $mensaje->tipo;
            },
        );
        $notificaciones = $this->createMock(NotificacionRepositorioInterface::class);
        $notificaciones->expects($this->once())->method('administradoresActivos')->willReturn([9]);
        $notificaciones->expects($this->exactly(3))->method('guardar')->willReturnCallback(
            static function (int $usuario, ?int $pedido, ?int $pago, string $tipo) use (&$pasos): void {
                $pasos[] = [$usuario, $pedido, $tipo];
            },
        );
        $contenedor = new Container;
        $eventos = new Dispatcher($contenedor);
        $contenedor->instance('events', $eventos);
        $contenedor->instance(NotificacionRepositorioInterface::class, $notificaciones);
        $contenedor->instance(PublicarEventoPedidoTrasCommit::class, $this->listener($conexion, $publicador, Request::create('/')));
        $anterior = Event::getFacadeApplication();
        Event::clearResolvedInstance('events');
        Event::setFacadeApplication($contenedor);

        try {
            (new AppServiceProvider($contenedor))->boot();
            $conexion->beginTransaction();
            $eventos->dispatch(new PedidoCreado(42, 7));
            $eventos->dispatch(new EstadoPedidoCambiado(42, 7, 'LISTO'));
            $avisos = [[7, 42, 'PEDIDO_CREADO'], [9, 42, 'PEDIDO_CREADO'], [7, 42, 'PEDIDO_LISTO']];
            $this->assertSame($avisos, $pasos);
            $conexion->commit();

            $this->assertSame([...$avisos, 'pedido.creado', 'pedido.listo'], $pasos);
        } finally {
            Event::clearResolvedInstance('events');
            Event::setFacadeApplication($anterior);
        }
    }

    private function conexion(): Connection
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('beginTransaction')->willReturn(true);
        $pdo->method('commit')->willReturn(true);
        $pdo->method('inTransaction')->willReturn(true);
        $pdo->method('rollBack')->willReturn(true);
        $conexion = new Connection($pdo, config: ['name' => 'simulada']);
        $conexion->setTransactionManager(new DatabaseTransactionsManager);

        return $conexion;
    }

    private function listener(Connection $conexion, PublicadorEventosPedidoInterface $publicador, Request $solicitud, ?LoggerInterface $logger = null): PublicarEventoPedidoTrasCommit
    {
        $resolutor = $this->createStub(ConnectionResolverInterface::class);
        $resolutor->method('connection')->willReturn($conexion);

        return new PublicarEventoPedidoTrasCommit($resolutor, $solicitud, $publicador, $logger ?? new NullLogger);
    }
}
