<?php

declare(strict_types=1);

namespace App\Infraestructura\Persistencia\Eloquent\Repositorios;

use App\Dominio\Solicitudes\Eventos\SolicitudCreada;
use App\Dominio\Solicitudes\Repositorios\SolicitudRepositorioInterface;
use App\Infraestructura\Persistencia\Eloquent\ConexionSolicitudes;
use App\Infraestructura\Persistencia\Eloquent\Modelos\SolicitudModelo;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use RuntimeException;

final readonly class SolicitudRepositorioEloquent implements SolicitudRepositorioInterface
{
    public function __construct(private ConexionSolicitudes $solicitudes) {}

    public function crear(string $asunto): array
    {
        $conexion = $this->solicitudes->verificar();

        return $conexion->transaction(function () use ($conexion, $asunto): array {
            $solicitud = SolicitudModelo::on($conexion->getName())->create(['asunto' => $asunto]);
            if (! $solicitud->exists) {
                throw new RuntimeException('No se pudo persistir la solicitud.');
            }

            $evento = new SolicitudCreada(
                solicitud_id: (int) $solicitud->getKey(),
                fecha: $solicitud->created_at->toISOString(),
                correlation_id: (string) Str::uuid(),
            );
            $conexion->afterCommit(static function () use ($evento): void {
                Event::dispatch($evento);
            });

            return [
                'id' => $evento->solicitud_id,
                'asunto' => $solicitud->asunto,
                'created_at' => $evento->fecha,
                'updated_at' => $solicitud->updated_at->toISOString(),
                'correlation_id' => $evento->correlation_id,
            ];
        });
    }
}
