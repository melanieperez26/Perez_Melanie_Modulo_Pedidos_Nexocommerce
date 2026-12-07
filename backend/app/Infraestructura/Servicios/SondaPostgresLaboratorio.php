<?php

declare(strict_types=1);

namespace App\Infraestructura\Servicios;

use App\Aplicacion\Observabilidad\Contratos\SondaDisponibilidad;
use PDO;

final class SondaPostgresLaboratorio implements SondaDisponibilidad
{
    public function disponible(): bool
    {
        if (app()->environment('testing') || config('sondas.postgres.enabled') !== true) {
            return false;
        }

        $base = config('sondas.postgres.database');
        $usuario = config('sondas.postgres.username');
        $archivo = config('sondas.postgres.password_file');
        if (! $this->identificadorValido($base) || ! $this->identificadorValido($usuario)
            || ! is_string($archivo) || $archivo === '' || ! is_file($archivo)) {
            return false;
        }

        $secreto = @file_get_contents($archivo, false, null, 0, 4096);
        if ($secreto === false || ($clave = rtrim($secreto, "\r\n")) === '' || strlen($secreto) === 4096) {
            return false;
        }

        // El destino es el servicio Docker de esta práctica. hostaddr evita un valor heredado de libpq.
        $ip = gethostbyname('postgres');
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }

        $pdo = new PDO(
            "pgsql:host=postgres;hostaddr={$ip};port=5432;dbname={$base};sslmode=prefer;options='-c statement_timeout=1500'",
            $usuario,
            $clave,
            [PDO::ATTR_TIMEOUT => 2, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        return (string) $pdo->query('SELECT 1')->fetchColumn() === '1';
    }

    private function identificadorValido(mixed $valor): bool
    {
        return is_string($valor) && preg_match('/\A[a-z][a-z0-9_]{0,62}\z/', $valor) === 1;
    }
}
