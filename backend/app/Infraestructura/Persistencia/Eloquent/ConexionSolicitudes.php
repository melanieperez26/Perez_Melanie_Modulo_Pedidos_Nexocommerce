<?php

declare(strict_types=1);

namespace App\Infraestructura\Persistencia\Eloquent;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

final class ConexionSolicitudes
{
    public const LOCAL = 'sqlite_practica34';

    public const PRUEBAS = 'sqlite_practica34_test';

    public function __construct(private readonly ?string $archivoTemporalPruebas = null) {}

    public function nombre(): string
    {
        return app()->environment('testing') ? self::PRUEBAS : self::LOCAL;
    }

    public function verificar(): Connection
    {
        $nombre = $this->nombre();
        $rutaEsperada = $nombre === self::PRUEBAS
            ? ($this->archivoTemporalPruebas ?? ':memory:')
            : database_path('practica_34.sqlite');
        $config = config("database.connections.{$nombre}", []);

        if (($config['driver'] ?? null) !== 'sqlite' || ($config['url'] ?? null) !== null
            || ($config['database'] ?? null) !== $rutaEsperada || isset($config['read']) || isset($config['write'])) {
            throw new RuntimeException('Configuración SQLite inesperada para solicitudes.');
        }

        if ($rutaEsperada !== ':memory:' && ! $this->esArchivoAutorizado($nombre, $rutaEsperada)) {
            throw new RuntimeException('El archivo SQLite de solicitudes no está en la ruta autorizada.');
        }

        $conexion = DB::connection($nombre);
        if ($conexion->getDriverName() !== 'sqlite' || $conexion->getDatabaseName() !== $rutaEsperada) {
            throw new RuntimeException('La conexión resuelta de solicitudes no coincide con la configuración.');
        }

        $pdo = $conexion->getPdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            throw new RuntimeException('El controlador de solicitudes no es SQLite.');
        }

        $rutaAbierta = $pdo->query('PRAGMA database_list')->fetch(PDO::FETCH_ASSOC);
        $archivo = $rutaAbierta['file'] ?? null;
        if (($rutaAbierta['name'] ?? null) !== 'main' || ($rutaEsperada === ':memory:'
            ? $archivo !== ''
            : (! is_string($archivo) || $archivo === '' || realpath($archivo) !== realpath($rutaEsperada)))) {
            throw new RuntimeException('SQLite abrió una base distinta de la autorizada para solicitudes.');
        }

        return $conexion;
    }

    private function esArchivoAutorizado(string $nombre, string $ruta): bool
    {
        if ($nombre === self::LOCAL) {
            return realpath($ruta) === realpath(base_path()).DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'practica_34.sqlite';
        }

        $directorio = dirname($ruta);

        return realpath($ruta) === $ruta
            && dirname($directorio) === realpath(sys_get_temp_dir())
            && preg_match('/^nexo-practica34-[a-f0-9]{32}$/D', basename($directorio)) === 1
            && basename($ruta) === 'solicitudes.sqlite';
    }
}
