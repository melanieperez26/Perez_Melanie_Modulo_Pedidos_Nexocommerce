# Prueba local de GET /api/health

La prueba usa PHP 8.5.13 con `sockets` habilitada para el proceso, escucha solo en `127.0.0.1:8010` y evita cargar el `.env` del backend. Usa caché y sesiones en memoria, cola síncrona y una conexión de base de datos inválida para detectar cualquier acceso accidental.

Guarda el código siguiente como `health.php` en una carpeta temporal vacía. El archivo `absent` de esa carpeta debe permanecer inexistente.

```php
<?php
foreach (array_keys(getenv()) as $name) {
    if (preg_match('/^(APP_|DB_|CACHE_|SESSION_|QUEUE_|MAIL_|RABBITMQ_|REDIS_|AWS_|GOOGLE_|MULTIMEDIA_|LOG_|BROADCAST_)/i', $name)) {
        putenv($name);
        unset($_ENV[$name], $_SERVER[$name]);
    }
}
foreach ([
    'APP_ENV' => 'local',
    'APP_DEBUG' => 'false',
    'APP_URL' => 'http://127.0.0.1:8010',
    'APP_CONFIG_CACHE' => __DIR__.'/no-config.php',
    'APP_ROUTES_CACHE' => __DIR__.'/no-routes.php',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'DB_CONNECTION' => 'disabled_for_health_test',
    'MAIL_MAILER' => 'array',
    'LOG_CHANNEL' => 'stderr',
] as $name => $value) {
    putenv("$name=$value");
    $_ENV[$name] = $_SERVER[$name] = $value;
}
if (PHP_SAPI === 'cli-server' && parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/api/health') {
    http_response_code(404);
    return;
}
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->useEnvironmentPath(__DIR__)->loadEnvironmentFrom('absent');
if (PHP_SAPI === 'cli') {
    exit($app->handleCommand(new Symfony\Component\Console\Input\ArgvInput()));
}
$app->handleRequest(Illuminate\Http\Request::capture());
```

Desde la carpeta `backend`, verifica que el puerto esté libre y ejecuta estos comandos en PowerShell. Ajusta `$runner` a la ruta del script temporal.

```powershell
$php = 'C:\tools\php85\php.exe'
$runner = 'C:\ruta\temporal\health.php'

netstat -ano -p tcp | Select-String ':8010\s'
& $php -d extension=sockets $runner route:list --path=api/health -vv
& $php -d extension=sockets -S 127.0.0.1:8010 $runner
```

En otra terminal ejecuta la solicitud. Debe devolver HTTP 200, `Content-Type: application/json` y el cuerpo exacto `{"status":"ok"}`.

```powershell
curl.exe --noproxy '*' --fail-with-body -sS -i --max-time 5 'http://127.0.0.1:8010/api/health'
```

También puedes usar Postman con `GET http://127.0.0.1:8010/api/health` sin autenticación. Al terminar, pulsa Ctrl+C en la terminal donde arrancaste PHP.
