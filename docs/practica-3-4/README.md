# Práctica individual 3.4 — Arquitecturas reactivas y de eventos

El objetivo es persistir una solicitud mediante `POST /api/solicitudes`, emitir `SolicitudCreada` después del commit y rastrear dos reacciones independientes mediante el mismo UUID.

## Requisitos

- PowerShell y las dependencias del backend instaladas en `vendor`.
- PHP compatible con `^8.3`. La práctica se verificó con PHP 8.5.13 y SQLite 3.54.1.
- Extensiones `sockets` y `pdo_sqlite`. Los comandos las cargan para cada proceso. No es necesario cambiar `php.ini`.

## Preparación y arranque

Desde la raíz del repositorio, entra a `backend`. Ajusta `$php` a tu instalación. Crea una carpeta temporal nueva y guarda allí el script de la sección siguiente como `demostracion.php`.

```powershell
Set-Location backend
$php = 'C:\tools\php85\php.exe'
$temporal = Join-Path $env:TEMP ('nexo-practica34-postman-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $temporal | Out-Null
$runner = Join-Path $temporal 'demostracion.php'
```

En una instalación nueva, crea el archivo SQLite y ejecuta únicamente la migración de solicitudes. Si el archivo ya existe, consérvalo y verifica que corresponde a esta práctica antes de usarlo. El argumento `--migrar` ejecuta el comando Artisan `migrate --database=sqlite_practica34 --path=database/migrations/practica-3-4/2026_12_06_000000_create_solicitudes_table.php --no-interaction` dentro del entorno aislado.

```powershell
if (Test-Path -LiteralPath 'database/practica_34.sqlite') {
    throw 'La base ya existe. Verifica su origen antes de reutilizarla.'
}
New-Item -ItemType File -Path 'database/practica_34.sqlite' -ErrorAction Stop | Out-Null
& $php -d extension=sockets -d extension=pdo_sqlite $runner --migrar
if ($LASTEXITCODE -ne 0) { throw 'Falló la migración de solicitudes.' }
```

Para una demostración nueva, el comando sin argumentos comprueba el driver, el archivo, la migración, la tabla vacía y la ruta registrada. Confirma que el puerto está libre antes del arranque y detén el servidor con Ctrl+C al terminar.

```powershell
& $php -d extension=sockets -d extension=pdo_sqlite $runner
if ($LASTEXITCODE -ne 0) { throw 'Falló la verificación previa.' }
netstat -ano -p tcp | Select-String ':8034\s'
& $php -d extension=sockets -d extension=pdo_sqlite -S 127.0.0.1:8034 $runner
```

## Script temporal

El script arranca Laravel en `local` sin cargar el `.env` del backend. Usa cachés de arranque en el directorio temporal, caché de aplicación y sesiones en memoria, cola síncrona y solo la conexión SQLite dedicada. El servidor atiende únicamente el POST de la demostración.

```php
<?php

declare(strict_types=1);

foreach ([
    'APP_ENV' => 'local',
    'APP_DEBUG' => 'false',
    'APP_URL' => 'http://127.0.0.1:8034',
    'APP_CONFIG_CACHE' => __DIR__.'/config.php',
    'APP_ROUTES_CACHE' => __DIR__.'/routes.php',
    'APP_EVENTS_CACHE' => __DIR__.'/events.php',
    'APP_PACKAGES_CACHE' => __DIR__.'/packages.php',
    'APP_SERVICES_CACHE' => __DIR__.'/services.php',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array',
    'BROADCAST_CONNECTION' => 'null',
    'LOG_CHANNEL' => 'stderr',
    'DB_CONNECTION' => 'sqlite_practica34',
] as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $_SERVER[$key] = $value;
}
if (PHP_SAPI === 'cli-server' && ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/api/solicitudes')) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo '{"message":"Ruta no disponible en la demostracion"}';
    return;
}
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->addAbsoluteCachePathPrefix(__DIR__);
$app->useEnvironmentPath(__DIR__)->loadEnvironmentFrom('entorno-inexistente');
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, static function ($app): void {
    $config = $app['config'];
    $nombre = 'sqlite_practica34';
    if (! $app->environment('local') || $config->get('database.default') !== $nombre) {
        throw new RuntimeException('Entorno de demostracion inesperado');
    }
    $config->set('database.connections', [$nombre => $config->get("database.connections.$nombre")]);
});
if (PHP_SAPI === 'cli') {
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    $connection = $app->make(App\Infraestructura\Persistencia\Eloquent\ConexionSolicitudes::class)->verificar();
    $pdo = $connection->getPdo();
    if (($argv[1] ?? '') === '--migrar') {
        $code = $kernel->call('migrate', [
            '--database' => $connection->getName(),
            '--path' => ['database/migrations/practica-3-4/2026_12_06_000000_create_solicitudes_table.php'],
            '--no-interaction' => true,
        ]);
        echo $kernel->output();
        exit($code);
    }
    $pdo->exec('PRAGMA query_only = ON');
    if (($argv[1] ?? '') === '--consultar') {
        echo json_encode($pdo->query('SELECT id, asunto, created_at, updated_at FROM solicitudes ORDER BY id')->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL;
        exit(0);
    }
    $count = (int) $pdo->query('SELECT COUNT(*) FROM solicitudes')->fetchColumn();
    $migrations = $pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
    if ($count !== 0 || $migrations !== ['2026_12_06_000000_create_solicitudes_table']) {
        throw new RuntimeException('La base no coincide con la demostracion vacia');
    }
    echo 'Driver: '.$pdo->getAttribute(PDO::ATTR_DRIVER_NAME).PHP_EOL;
    echo json_encode($pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_SLASHES).PHP_EOL;
    echo 'Migracion exclusiva, solicitudes: '.$count.PHP_EOL;
    $code = $kernel->call('route:list', ['--path' => 'api/solicitudes', '-vv' => true]);
    echo $kernel->output();
    exit($code);
}
$app->handleRequest(Illuminate\Http\Request::capture());
```

## Solicitudes y verificación

En Postman, envía dos peticiones `POST http://127.0.0.1:8034/api/solicitudes` con `Content-Type: application/json` y `Accept: application/json`. Usa un cuerpo por petición.

```json
{"asunto":"Solicitud de información sobre un pedido personalizado"}
```

```json
{"asunto":"Solicitud de actualización del catálogo de productos"}
```

Las dos peticiones de la demostración devolvieron `201 Created`. Guarda el `data.correlation_id` de cada respuesta. En otra terminal, desde `backend`, usa las mismas rutas de `$php` y `$runner` para listar la persistencia y ubicar una coincidencia en cada log por UUID.

```powershell
& $php -d extension=sockets -d extension=pdo_sqlite $runner --consultar
$ids = @('<UUID de la primera respuesta>', '<UUID de la segunda respuesta>')
Select-String -LiteralPath 'storage/logs/solicitudes-auditoria.log' -SimpleMatch -Pattern $ids
Select-String -LiteralPath 'storage/logs/solicitudes-notificaciones.log' -SimpleMatch -Pattern $ids
```

La consulta activa `PRAGMA query_only`. Los logs deben coincidir en `solicitud_id`, `fecha` y `correlation_id`. El registro de notificación indica `simulada: true`. Los archivos SQLite y los logs son locales y están excluidos de Git.

## Suite exclusiva

Desde `backend`:

```powershell
& $php -d extension=sockets -d extension=pdo_sqlite vendor/bin/phpunit --configuration phpunit.practica34.xml --testdox
```

Resultado observado: **9 pruebas y 112 aserciones exitosas**. La suite usa SQLite en memoria o un archivo temporal, valida la visibilidad desde una segunda conexión y cubre validación, commit, rollback, fallo de inserción y correlación.

## Publicación posterior al commit

El repositorio registra `afterCommit` en la misma conexión SQLite que inserta la solicitud. El callback emite el evento al confirmar la transacción externa. Un fallo de inserción o un rollback impide la emisión. `RegistrarAuditoria` y `NotificarResponsable` son listeners síncronos con registros separados. Una excepción posterior al commit puede interrumpir el despacho y dejar la fila ya confirmada.
