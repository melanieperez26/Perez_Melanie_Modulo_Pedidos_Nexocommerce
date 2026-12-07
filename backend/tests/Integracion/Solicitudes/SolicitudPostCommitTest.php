<?php

declare(strict_types=1);

namespace Tests\Integracion\Solicitudes;

use App\Aplicacion\Solicitudes\Listeners\NotificarResponsable;
use App\Aplicacion\Solicitudes\Listeners\RegistrarAuditoria;
use App\Dominio\Solicitudes\Eventos\SolicitudCreada;
use App\Infraestructura\Persistencia\Eloquent\ConexionSolicitudes;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Str;
use Monolog\Formatter\JsonFormatter;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class SolicitudPostCommitTest extends TestCase
{
    private const AUDITORIA = 'solicitudes_auditoria';

    private const NOTIFICACIONES = 'solicitudes_notificaciones';

    private string $directorio;

    private ?Connection $escritura = null;

    private ?PDO $observador = null;

    /** @var list<SolicitudCreada> */
    private array $eventos = [];

    protected function setUp(): void
    {
        if (getenv('PRACTICA34_TEST_SUITE') !== '1') {
            $this->markTestSkipped('Esta suite requiere phpunit.practica34.xml.');
        }

        parent::setUp();
    }

    public function createApplication(): Application
    {
        $directorio = realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'nexo-practica34-'.bin2hex(random_bytes(16));
        if (! mkdir($directorio, 0700)) {
            throw new RuntimeException('No se pudo crear el directorio temporal de pruebas.');
        }
        $this->directorio = $directorio;
        foreach ([
            'APP_CONFIG_CACHE' => 'config.php',
            'APP_EVENTS_CACHE' => 'events.php',
            'APP_PACKAGES_CACHE' => 'packages.php',
            'APP_ROUTES_CACHE' => 'routes.php',
            'APP_SERVICES_CACHE' => 'services.php',
        ] as $variable => $archivo) {
            $ruta = $directorio.DIRECTORY_SEPARATOR.$archivo;
            putenv("$variable=$ruta");
            $_ENV[$variable] = $_SERVER[$variable] = $ruta;
        }

        $app = require __DIR__.'/../../../bootstrap/app.php';
        $app->addAbsoluteCachePathPrefix($directorio.DIRECTORY_SEPARATOR);
        $app->useEnvironmentPath($directorio);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $config = $app['config'];
            $nombre = ConexionSolicitudes::PRUEBAS;
            if (! $app->environment('testing') || $config->get('database.default') !== $nombre) {
                throw new RuntimeException('Ejecute con phpunit.practica34.xml.');
            }
            $config->set('database.connections', [$nombre => $config->get("database.connections.$nombre")]);
            $config->set('logging.default', 'null');
            foreach ([self::AUDITORIA, self::NOTIFICACIONES] as $canal) {
                $config->set("logging.channels.$canal.path", $this->rutaLog($canal));
                $config->set("logging.channels.$canal.formatter", JsonFormatter::class);
            }
        });

        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_cp01_crea_solicitud_y_registra_ambas_reacciones(): void
    {
        $this->prepararBase();
        $datos = $this->crearSolicitud('Solicitud de prueba');

        $this->assertDatabaseHas('solicitudes', ['id' => $datos['id'], 'asunto' => 'Solicitud de prueba'], ConexionSolicitudes::PRUEBAS);
        $this->assertTrue(Str::isUuid($datos['correlation_id']));
        $this->assertCount(1, $this->eventos);
        $this->verificarReacciones([$datos]);
    }

    #[DataProvider('asuntosInvalidos')]
    public function test_cp02_rechaza_asuntos_invalidos_sin_efectos(array $payload): void
    {
        $this->prepararBase();

        $this->postJson('/api/solicitudes', $payload)->assertUnprocessable()->assertJsonValidationErrors('asunto');

        $this->assertSame(0, $this->escritura->table('solicitudes')->count());
        $this->verificarSinReacciones();
    }

    public static function asuntosInvalidos(): array
    {
        return [
            'ausente' => [[]],
            'vacío' => [['asunto' => '']],
            'numérico' => [['asunto' => 42]],
            '256 caracteres' => [['asunto' => str_repeat('a', 256)]],
        ];
    }

    public function test_cp03_y_cp04_solo_emite_cuando_el_observador_ve_el_commit_real(): void
    {
        $this->prepararBase(enArchivo: true);
        $visibleDuranteDespacho = [];
        $this->app['events']->listen(SolicitudCreada::class, function (SolicitudCreada $evento) use (&$visibleDuranteDespacho): void {
            $visibleDuranteDespacho[] = $this->asuntoVisible($evento->solicitud_id);
        });

        $this->escritura->beginTransaction();
        $datos = $this->crearSolicitud('Commit externo');

        $this->assertTrue($this->escritura->getPdo()->inTransaction());
        $this->assertSame('Commit externo', $this->escritura->table('solicitudes')->where('id', $datos['id'])->value('asunto'));
        $this->assertFalse($this->asuntoVisible($datos['id']));
        $this->assertSame([], $visibleDuranteDespacho);
        $this->verificarSinReacciones();

        $this->escritura->commit();

        $this->assertFalse($this->escritura->getPdo()->inTransaction());
        $this->assertSame(['Commit externo'], $visibleDuranteDespacho);
        $this->assertSame('Commit externo', $this->asuntoVisible($datos['id']));
        $this->assertCount(1, $this->eventos);
        $this->verificarReacciones([$datos]);
    }

    public function test_cp05_el_rollback_descarta_el_callback_incluso_tras_otro_commit(): void
    {
        $this->prepararBase(enArchivo: true);
        $this->escritura->beginTransaction();
        $revertida = $this->crearSolicitud('Solicitud revertida');

        $this->assertTrue($this->escritura->getPdo()->inTransaction());
        $this->assertSame('Solicitud revertida', $this->escritura->table('solicitudes')->where('id', $revertida['id'])->value('asunto'));
        $this->verificarSinReacciones();

        $this->escritura->rollBack();

        $this->assertFalse($this->escritura->getPdo()->inTransaction());
        $this->assertSame(0, $this->escritura->table('solicitudes')->count());
        $this->assertFalse($this->asuntoVisible($revertida['id']));
        $this->verificarSinReacciones();

        $confirmada = $this->crearSolicitud('Solicitud posterior');
        $this->assertNotSame($revertida['correlation_id'], $confirmada['correlation_id']);
        $this->assertCount(1, $this->eventos);
        $this->verificarReacciones([$confirmada]);
    }

    public function test_cp06_fallo_real_de_insercion_no_emite_el_evento(): void
    {
        $this->prepararBase(enArchivo: true);
        $this->escritura->unprepared(<<<'SQL'
            CREATE TRIGGER forzar_fallo BEFORE INSERT ON solicitudes
            BEGIN
                SELECT RAISE(ABORT, 'fallo_controlado_cp06');
            END
            SQL);
        $this->withoutExceptionHandling();

        try {
            $this->postJson('/api/solicitudes', ['asunto' => 'Inserción fallida']);
            $this->fail('SQLite debía rechazar el INSERT.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('fallo_controlado_cp06', $exception->getMessage());
            $this->assertStringStartsWith('insert into "solicitudes"', $exception->getSql());
        }

        $this->assertFalse($this->escritura->getPdo()->inTransaction());
        $this->assertSame(0, $this->escritura->table('solicitudes')->count());
        $this->assertSame(0, (int) $this->observador->query('SELECT count(*) FROM solicitudes')->fetchColumn());
        $this->verificarSinReacciones();
    }

    public function test_cp07_dos_solicitudes_tienen_trazabilidad_independiente(): void
    {
        $this->prepararBase();
        $primera = $this->crearSolicitud('Primera solicitud');
        $segunda = $this->crearSolicitud('Segunda solicitud');

        $this->assertNotSame($primera['id'], $segunda['id']);
        $this->assertTrue(Str::isUuid($primera['correlation_id']));
        $this->assertTrue(Str::isUuid($segunda['correlation_id']));
        $this->assertNotSame($primera['correlation_id'], $segunda['correlation_id']);
        $this->assertSame(2, $this->escritura->table('solicitudes')->count());
        $this->assertCount(2, $this->eventos);
        $this->verificarReacciones([$primera, $segunda]);
    }

    private function prepararBase(bool $enArchivo = false): void
    {
        if ($enArchivo) {
            $ruta = $this->directorio.DIRECTORY_SEPARATOR.'solicitudes.sqlite';
            $archivo = fopen($ruta, 'xb');
            if ($archivo === false) {
                throw new RuntimeException('No se pudo crear el archivo SQLite temporal.');
            }
            fclose($archivo);
            config(['database.connections.'.ConexionSolicitudes::PRUEBAS.'.database' => $ruta]);
            $this->app->instance(ConexionSolicitudes::class, new ConexionSolicitudes($ruta));
        }

        $this->escritura = $this->app->make(ConexionSolicitudes::class)->verificar();
        if ($enArchivo) {
            $this->observador = new PDO('sqlite:'.$ruta);
            $this->assertNotSame($this->escritura->getPdo(), $this->observador);
            $this->assertSame('sqlite', $this->observador->getAttribute(PDO::ATTR_DRIVER_NAME));
            $this->assertSame($ruta, realpath($this->observador->query('PRAGMA database_list')->fetchColumn(2)));
        }

        $migracion = require database_path('migrations/practica-3-4/2026_12_06_000000_create_solicitudes_table.php');
        $migracion->up();
        $this->app['events']->listen(SolicitudCreada::class, function (SolicitudCreada $evento): void {
            $this->eventos[] = $evento;
        });
    }

    private function crearSolicitud(string $asunto): array
    {
        return $this->postJson('/api/solicitudes', ['asunto' => $asunto])->assertCreated()->json('data');
    }

    private function asuntoVisible(int $id): string|false
    {
        $consulta = $this->observador->prepare('SELECT asunto FROM solicitudes WHERE id = ?');
        $consulta->execute([$id]);
        $asunto = $consulta->fetchColumn();
        $consulta->closeCursor();

        return $asunto;
    }

    private function rutaLog(string $canal): string
    {
        return $this->directorio.DIRECTORY_SEPARATOR.$canal.'.log';
    }

    private function contextos(string $canal): array
    {
        $ruta = $this->rutaLog($canal);
        if (! is_file($ruta)) {
            return [];
        }

        return array_map(
            static fn (string $linea): array => json_decode($linea, true, 512, JSON_THROW_ON_ERROR)['context'],
            file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
        );
    }

    private function verificarSinReacciones(): void
    {
        $this->assertSame([], $this->eventos);
        $this->assertSame([], $this->contextos(self::AUDITORIA));
        $this->assertSame([], $this->contextos(self::NOTIFICACIONES));
    }

    private function verificarReacciones(array $solicitudes): void
    {
        $auditoria = $this->contextos(self::AUDITORIA);
        $notificaciones = $this->contextos(self::NOTIFICACIONES);
        $this->assertCount(count($solicitudes), $auditoria);
        $this->assertCount(count($solicitudes), $notificaciones);

        foreach ($solicitudes as $indice => $datos) {
            $evento = $this->eventos[$indice];
            $this->assertSame([
                'solicitud_id' => $datos['id'],
                'fecha' => $datos['created_at'],
                'correlation_id' => $datos['correlation_id'],
            ], get_object_vars($evento));
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z$/D', $evento->fecha);
            $comun = [
                'solicitud_id' => $evento->solicitud_id,
                'fecha' => $evento->fecha,
                'correlation_id' => $evento->correlation_id,
            ];
            $this->assertSame([
                'evento' => 'SolicitudCreada',
                'consumidor' => class_basename(RegistrarAuditoria::class),
                ...$comun,
                'accion' => 'registrar_auditoria',
            ], $auditoria[$indice]);
            $this->assertSame([
                'evento' => 'SolicitudCreada',
                'consumidor' => class_basename(NotificarResponsable::class),
                ...$comun,
                'simulada' => true,
            ], $notificaciones[$indice]);
        }
    }

    protected function tearDown(): void
    {
        try {
            if ($this->escritura?->transactionLevel() > 0) {
                $this->escritura->rollBack(0);
            }
            $this->observador = null;
            if ($this->escritura !== null) {
                $this->app['db']->purge(ConexionSolicitudes::PRUEBAS);
                $this->escritura = null;
            }
            foreach ([self::AUDITORIA, self::NOTIFICACIONES] as $canal) {
                $this->app?->make('log')->forgetChannel($canal);
            }
        } finally {
            parent::tearDown();
            if (isset($this->directorio)) {
                foreach (glob($this->directorio.DIRECTORY_SEPARATOR.'*') as $archivo) {
                    unlink($archivo);
                }
                rmdir($this->directorio);
            }
        }
    }
}
