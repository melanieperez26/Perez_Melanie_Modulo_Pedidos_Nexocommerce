<?php

declare(strict_types=1);

use Illuminate\Foundation\Bootstrap\LoadConfiguration;

require_once __DIR__.'/../vendor/autoload.php';

foreach (['stream_socket_client', 'socket_connect', 'fsockopen', 'pfsockopen'] as $function) {
    if (function_exists($function)) {
        throw new RuntimeException("La suite CI requiere deshabilitar $function en este proceso PHP.");
    }
}

$cacheDirectory = 'bootstrap/cache/nexo-ci42-'.bin2hex(random_bytes(16));
$directory = dirname(__DIR__).'/'.$cacheDirectory;
if (! mkdir($directory, 0700)) {
    throw new RuntimeException('No se pudo crear el directorio de configuración temporal.');
}

register_shutdown_function(static function () use ($directory): void {
    foreach (['config.php', 'events.php', 'packages.php', 'routes.php', 'services.php'] as $file) {
        $path = $directory.DIRECTORY_SEPARATOR.$file;
        if (is_file($path)) {
            unlink($path);
        }
    }
    rmdir($directory);
});

// Laravel resuelve estas rutas relativas desde el backend en ambos sistemas.
foreach ([
    'APP_ENV' => 'testing',
    'APP_CONFIG_CACHE' => $cacheDirectory.DIRECTORY_SEPARATOR.'config.php',
    'APP_EVENTS_CACHE' => $cacheDirectory.DIRECTORY_SEPARATOR.'events.php',
    'APP_PACKAGES_CACHE' => $cacheDirectory.DIRECTORY_SEPARATOR.'packages.php',
    'APP_ROUTES_CACHE' => $cacheDirectory.DIRECTORY_SEPARATOR.'routes.php',
    'APP_SERVICES_CACHE' => $cacheDirectory.DIRECTORY_SEPARATOR.'services.php',
] as $name => $value) {
    putenv("$name=$value");
    $_ENV[$name] = $_SERVER[$name] = $value;
}

// Se carga solo la configuración PHP. Dotenv se omite al iniciar las pruebas con esta caché.
$app = require __DIR__.'/../bootstrap/app.php';
(new LoadConfiguration)->bootstrap($app);
$app['config']->set([
    'app.env' => 'testing',
    'app.debug' => false,
    'app.key' => 'base64:'.base64_encode(random_bytes(32)),
    'app.previous_keys' => [],
    'app.maintenance.driver' => 'file',
    'cache.default' => 'array',
    'database.default' => 'ci_disabled',
    'database.connections' => [],
    'database.redis' => [],
    'session.driver' => 'array',
    'queue.default' => 'sync',
    'mail.default' => 'array',
    'broadcasting.default' => 'null',
    'logging.default' => 'stderr',
    'services' => [],
]);

$cacheFile = $directory.DIRECTORY_SEPARATOR.'config.php';
$contents = '<?php return '.var_export($app['config']->all(), true).';';
if (file_put_contents($cacheFile, $contents, LOCK_EX) !== strlen($contents)) {
    throw new RuntimeException('No se pudo guardar la configuración aislada de CI.');
}
if (PHP_OS_FAMILY !== 'Windows' && ! chmod($cacheFile, 0600)) {
    throw new RuntimeException('No se pudieron restringir los permisos de la caché de CI.');
}

(new LoadConfiguration)->bootstrap($app);
if (! $app->configurationIsCached() || ! $app->environment('testing')
    || $app['config']->get('database.default') !== 'ci_disabled'
    || $app['config']->get('database.connections') !== []
    || $app['config']->has('services.rabbitmq')) {
    throw new RuntimeException('El entorno efectivo de CI permite una conexión no autorizada.');
}
