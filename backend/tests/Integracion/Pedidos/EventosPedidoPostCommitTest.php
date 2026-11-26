<?php

declare(strict_types=1);

namespace Tests\Integracion\Pedidos;

use App\Aplicacion\Pedidos\Contratos\PublicadorEventosPedidoInterface;
use App\Aplicacion\Pedidos\DTOs\MensajeEventoPedidoDTO;
use App\Aplicacion\Pedidos\Excepciones\PublicacionEventoPedidoFallida;
use App\Infraestructura\Persistencia\Eloquent\Modelos\CategoriaModelo;
use App\Infraestructura\Persistencia\Eloquent\Modelos\DetalleModelo;
use App\Infraestructura\Persistencia\Eloquent\Modelos\ProductoModelo;
use App\Infraestructura\Persistencia\Eloquent\Modelos\UsuarioModelo;
use Illuminate\Database\Connection;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class EventosPedidoPostCommitTest extends TestCase
{
    private const BASE = 'nexocommerce_practica_individual_test';

    private const OBSERVADOR = 'observador_pedidos_32';

    private ?Connection $escritura = null;

    private Connection $observador;

    private ?UsuarioModelo $cliente = null;

    private ?UsuarioModelo $admin = null;

    private ?CategoriaModelo $categoria = null;

    private ?ProductoModelo $producto = null;

    private string $marca;

    private string $correlacion;

    private bool $fallarEnvio = false;

    /** @var list<array{mensaje: MensajeEventoPedidoDTO, estado_visible: ?string, avisos_visibles: int}> */
    private array $publicaciones = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue($this->app->environment('testing'));
        $this->assertSame('pgsql', config('database.default'));
        $config = (new ConfigurationUrlParser)->parseConfiguration(config('database.connections.pgsql'));
        $this->assertSame(['pgsql', '127.0.0.1', '5432', self::BASE], [
            $config['driver'] ?? null, $config['host'] ?? null, (string) ($config['port'] ?? ''), $config['database'] ?? null,
        ]);
        $this->assertFalse(isset($config['read']) || isset($config['write']));
        foreach (['PGHOSTADDR', 'PGSERVICE', 'PGOPTIONS'] as $variable) {
            $this->assertFalse(getenv($variable), "Variable PostgreSQL externa: {$variable}.");
        }

        $escritura = DB::connection('pgsql');
        $this->verificarIdentidad($escritura);
        config(['database.connections.'.self::OBSERVADOR => $config]);
        $this->observador = DB::connection(self::OBSERVADOR);
        $this->verificarIdentidad($this->observador);
        $this->assertNotSame($escritura->getPdo(), $this->observador->getPdo());
        $this->assertSame(0, $escritura->transactionLevel());

        $tablas = ['roles', 'usuarios', 'categorias', 'productos', 'detalles', 'carritos', 'detalles_carrito', 'pedidos', 'detalles_pedido', 'pagos', 'notificaciones'];
        $existentes = $escritura->table('information_schema.tables')->where('table_schema', 'public')->pluck('table_name')->all();
        $this->assertSame([], array_values(array_diff($tablas, $existentes)), 'El esquema existente debe estar completo.');
        $roles = $escritura->table('roles')->whereIn('nombre', ['CLIENTE', 'ADMIN'])->pluck('id', 'nombre');
        $this->assertCount(2, $roles, 'La base de pruebas debe contener los dos roles de referencia.');

        $publicador = $this->createMock(PublicadorEventosPedidoInterface::class);
        $publicador->expects($this->never())->method('distribuir');
        $publicador->method('publicarEvento')->willReturnCallback(function (MensajeEventoPedidoDTO $mensaje): void {
            $this->publicaciones[] = [
                'mensaje' => $mensaje,
                'estado_visible' => $this->observador->table('pedidos')->where('id', $mensaje->pedido_id)->value('estado'),
                'avisos_visibles' => $this->observador->table('notificaciones')->where('pedido_id', $mensaje->pedido_id)->count(),
            ];

            if ($this->fallarEnvio) {
                throw new PublicacionEventoPedidoFallida('fallo simulado');
            }
        });
        $this->app->instance(PublicadorEventosPedidoInterface::class, $publicador);

        $this->escritura = $escritura;
        $this->correlacion = (string) Str::uuid();
        $this->marca = 'test32-'.Str::uuid();
        $this->cliente = UsuarioModelo::factory()->verificado()->create([
            'correo' => $this->marca.'-cliente@example.test', 'rol_id' => $roles['CLIENTE'],
        ]);
        $this->admin = UsuarioModelo::factory()->verificado()->create([
            'correo' => $this->marca.'-admin@example.test', 'rol_id' => $roles['ADMIN'],
        ]);
        $this->categoria = CategoriaModelo::factory()->create(['nombre' => $this->marca]);
        $this->producto = ProductoModelo::factory()->create([
            'categoria_id' => $this->categoria->id, 'nombre' => $this->marca, 'precio_base' => '10.00',
        ]);
        DetalleModelo::factory()->create(['producto_id' => $this->producto->id, 'stock' => 5]);
        $this->autenticar($this->cliente);
        $this->postJson('/api/v1/carrito/items', ['producto_id' => $this->producto->id, 'cantidad' => 2])->assertCreated();
    }

    public function test_alta_y_transiciones_publican_solo_cambios_visibles_y_conservan_avisos(): void
    {
        $id = $this->crearPedido()->assertCreated()->assertJsonPath('data.estado', 'PENDIENTE')->json('data.id');
        $destinatarios = $this->destinatariosAlta();
        $this->assertPublicacion(0, $id, 'pedido.creado', 'PENDIENTE', count($destinatarios));
        $this->assertAvisos($id, 'PEDIDO_CREADO', $destinatarios);

        $this->aprobarPago($id);
        $this->autenticar($this->admin);
        foreach (['EN_PREPARACION', 'LISTO', 'ENTREGADO'] as $indice => $estado) {
            $this->cambiarEstado($id, $estado)->assertOk()->assertJsonPath('data.estado', $estado);
            $this->assertPublicacion($indice + 1, $id, 'pedido.'.strtolower($estado), $estado, count($destinatarios) + $indice + 1);
            $this->assertAvisos($id, 'PEDIDO_'.$estado, [$this->cliente->id]);
        }

        $this->assertCount(4, $this->publicaciones);
        $this->assertCount(4, array_unique(array_map(static fn (array $p): string => $p['mensaje']->message_id, $this->publicaciones)));
    }

    public function test_publica_una_vez_solo_despues_del_commit_externo_fisico(): void
    {
        $this->escritura->beginTransaction();
        $id = $this->crearPedido()->assertCreated()->json('data.id');
        $this->assertSame(1, $this->escritura->transactionLevel());
        $this->assertTrue($this->escritura->getPdo()->inTransaction());
        $this->assertSame([], $this->publicaciones);
        $this->assertFalse($this->observador->table('pedidos')->where('id', $id)->exists());
        $this->assertSame(0, $this->observador->table('notificaciones')->where('pedido_id', $id)->count());

        $this->escritura->commit();

        $this->assertFalse($this->escritura->getPdo()->inTransaction());
        $this->assertCount(1, $this->publicaciones);
        $this->assertPublicacion(0, $id, 'pedido.creado', 'PENDIENTE', count($this->destinatariosAlta()));
    }

    public function test_rollback_del_alta_descarta_pedido_avisos_stock_y_publicacion(): void
    {
        $this->escritura->beginTransaction();
        $id = $this->crearPedido()->assertCreated()->json('data.id');
        $this->assertAvisos($id, 'PEDIDO_CREADO', $this->destinatariosAlta());
        $this->assertSame(3, $this->escritura->table('detalles')->where('producto_id', $this->producto->id)->value('stock'));
        $this->escritura->rollBack();

        $this->assertSame([], $this->publicaciones);
        $this->assertFalse($this->observador->table('pedidos')->where('id', $id)->exists());
        $this->assertSame(0, $this->observador->table('notificaciones')->where('pedido_id', $id)->count());
        $this->assertSame(5, $this->observador->table('detalles')->where('producto_id', $this->producto->id)->value('stock'));
        $this->assertTrue($this->observador->table('detalles_carrito')->where('producto_id', $this->producto->id)->exists());
    }

    public function test_rollback_del_cambio_conserva_el_estado_y_solo_los_avisos_del_alta(): void
    {
        $id = $this->crearPedido()->assertCreated()->json('data.id');
        $this->aprobarPago($id);
        $this->autenticar($this->admin);

        $this->escritura->beginTransaction();
        $this->cambiarEstado($id, 'EN_PREPARACION')->assertOk();
        $this->assertAvisos($id, 'PEDIDO_EN_PREPARACION', [$this->cliente->id]);
        $this->assertSame('PENDIENTE', $this->observador->table('pedidos')->where('id', $id)->value('estado'));
        $this->escritura->rollBack();

        $this->assertCount(1, $this->publicaciones);
        $this->assertSame('PENDIENTE', $this->escritura->table('pedidos')->where('id', $id)->value('estado'));
        $this->assertAvisos($id, 'PEDIDO_EN_PREPARACION', []);
        $this->assertAvisos($id, 'PEDIDO_CREADO', $this->destinatariosAlta());
    }

    public function test_fallo_del_publicador_conserva_el_201_y_registra_el_fallo_post_commit(): void
    {
        $this->fallarEnvio = true;
        Log::spy();

        $id = $this->crearPedido()->assertCreated()->json('data.id');

        $this->assertCount(1, $this->publicaciones);
        $this->assertPublicacion(0, $id, 'pedido.creado', 'PENDIENTE', count($this->destinatariosAlta()));
        $this->assertAvisos($id, 'PEDIDO_CREADO', $this->destinatariosAlta());
        $mensaje = $this->publicaciones[0]['mensaje'];
        Log::shouldHaveReceived('error')->once()->with('pedidos.eventos.fallo_publicacion_post_commit', [
            'message_id' => $mensaje->message_id,
            'correlation_id' => $this->correlacion,
            'pedido_id' => $id,
            'tipo' => 'pedido.creado',
            'error' => PublicacionEventoPedidoFallida::class,
        ]);
    }

    public function test_rechazos_por_validacion_permiso_y_transicion_no_generan_mensajes_ni_avisos(): void
    {
        $this->postJson('/api/v1/pedidos', [])->assertUnprocessable();
        $this->assertSame([], $this->publicaciones);
        $this->assertFalse($this->escritura->table('pedidos')->where('usuario_id', $this->cliente->id)->exists());
        $id = $this->crearPedido()->assertCreated()->json('data.id');

        $this->cambiarEstado($id, 'EN_PREPARACION')->assertForbidden();
        $this->autenticar($this->admin);
        $this->cambiarEstado($id, 'NO_EXISTE')->assertUnprocessable();
        $this->cambiarEstado($id, 'LISTO')->assertBadRequest()->assertJsonPath('codigo_error', 'PED_ESTADO_INVALIDO');
        $this->cambiarEstado($id, 'EN_PREPARACION')->assertBadRequest()->assertJsonPath('codigo_error', 'PED_PAGO_NO_APROBADO');

        $this->assertCount(1, $this->publicaciones);
        $this->assertSame('PENDIENTE', $this->observador->table('pedidos')->where('id', $id)->value('estado'));
        $destinatarios = $this->destinatariosAlta();
        $this->assertAvisos($id, 'PEDIDO_CREADO', $destinatarios);
        $this->assertSame(count($destinatarios), $this->observador->table('notificaciones')->where('pedido_id', $id)->count());
    }

    protected function tearDown(): void
    {
        try {
            if ($this->escritura !== null) {
                if ($this->escritura->transactionLevel() > 0) {
                    $this->escritura->rollBack(0);
                }

                $this->escritura->transaction(function (): void {
                    if ($this->cliente !== null) {
                        $pedidos = $this->escritura->table('pedidos')->where('usuario_id', $this->cliente->id)->pluck('id');
                        $this->escritura->table('notificaciones')->whereIn('pedido_id', $pedidos)->delete();
                        $this->escritura->table('pedidos')->where('usuario_id', $this->cliente->id)->delete();
                        $this->escritura->table('carritos')->where('usuario_id', $this->cliente->id)->delete();
                        $this->escritura->table('usuarios')->where('id', $this->cliente->id)->where('correo', $this->marca.'-cliente@example.test')->delete();
                    }

                    if ($this->admin !== null) {
                        $this->escritura->table('usuarios')->where('id', $this->admin->id)->where('correo', $this->marca.'-admin@example.test')->delete();
                    }
                    if ($this->producto !== null) {
                        $this->escritura->table('productos')->where('id', $this->producto->id)->where('nombre', $this->marca)->delete();
                    }
                    if ($this->categoria !== null) {
                        $this->escritura->table('categorias')->where('id', $this->categoria->id)->where('nombre', $this->marca)->delete();
                    }
                });

                $this->assertSame(0, $this->observador->table('usuarios')->whereIn('correo', [
                    $this->marca.'-cliente@example.test', $this->marca.'-admin@example.test',
                ])->count());
                $this->assertFalse($this->observador->table('categorias')->where('nombre', $this->marca)->exists());
                DB::purge(self::OBSERVADOR);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function verificarIdentidad(Connection $conexion): void
    {
        $servidor = $conexion->selectOne('SELECT current_database() AS base, inet_server_addr() AS host, inet_server_port() AS puerto');
        $this->assertSame([self::BASE, '127.0.0.1', 5432], [$servidor->base, $servidor->host, (int) $servidor->puerto]);
    }

    private function autenticar(UsuarioModelo $usuario): void
    {
        Auth::forgetGuards();
        $this->actingAs($usuario, 'sanctum');
    }

    private function crearPedido(): TestResponse
    {
        return $this->postJson('/api/v1/pedidos', [
            'fecha_entrega' => now()->addDay()->toDateString(), 'total_esperado' => '20.00',
        ], ['X-Correlation-ID' => $this->correlacion]);
    }

    private function cambiarEstado(int $id, string $estado): TestResponse
    {
        return $this->patchJson("/api/v1/admin/pedidos/{$id}/estado", ['estado' => $estado], ['X-Correlation-ID' => $this->correlacion]);
    }

    private function aprobarPago(int $id): void
    {
        $this->escritura->table('pagos')->insert([
            'pedido_id' => $id, 'metodo' => 'PASARELA', 'estado' => 'APROBADO', 'monto' => '20.00',
            'creado_en' => now(), 'actualizado_en' => now(),
        ]);
    }

    /** @return list<int> */
    private function destinatariosAlta(): array
    {
        $admins = $this->escritura->table('usuarios')->where('rol_id', $this->admin->rol_id)->where('activo', true)->pluck('id')->all();

        return [$this->cliente->id, ...$admins];
    }

    /** @param list<int> $destinatarios */
    private function assertAvisos(int $id, string $tipo, array $destinatarios): void
    {
        $avisos = $this->escritura->table('notificaciones')->where('pedido_id', $id)->where('tipo', $tipo)->pluck('usuario_id')->all();
        sort($destinatarios);
        sort($avisos);
        $this->assertSame($destinatarios, $avisos);
    }

    private function assertPublicacion(int $indice, int $id, string $tipo, string $estado, int $avisos): void
    {
        $this->assertArrayHasKey($indice, $this->publicaciones);
        $publicacion = $this->publicaciones[$indice];
        $mensaje = $publicacion['mensaje'];
        $this->assertTrue(Str::isUuid($mensaje->message_id));
        $this->assertSame([$id, $tipo, $estado, $this->correlacion], [$mensaje->pedido_id, $mensaje->tipo, $mensaje->estado, $mensaje->correlation_id]);
        $this->assertSame($estado, $publicacion['estado_visible']);
        $this->assertSame($avisos, $publicacion['avisos_visibles']);
    }
}
