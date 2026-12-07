<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Aplicacion\Observabilidad\Contratos\SondaDisponibilidad;
use App\Infraestructura\Servicios\SondaPostgresLaboratorio;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class ObservabilidadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['sondas.instance_id' => null]);
        Log::spy();
    }

    public function test_health_conserva_el_contrato_y_no_consulta_la_sonda(): void
    {
        $this->mock(SondaDisponibilidad::class)->shouldNotReceive('disponible');

        $this->getJson('/api/health')->assertOk()->assertExactJson(['status' => 'ok'])
            ->assertHeaderMissing('X-Instance-ID');
    }

    public function test_health_incluye_instancia_configurada(): void
    {
        config(['sondas.instance_id' => 'backend-1']);

        $this->getJson('/api/health')->assertOk()
            ->assertExactJson(['status' => 'ok', 'instance_id' => 'backend-1'])
            ->assertHeader('X-Instance-ID', 'backend-1');
    }

    public function test_ready_responde_200_cuando_la_sonda_responde(): void
    {
        config(['sondas.instance_id' => 'backend-2']);
        $this->mock(SondaDisponibilidad::class)->shouldReceive('disponible')->once()->andReturnTrue();

        $this->getJson('/api/ready')->assertOk()
            ->assertExactJson(['status' => 'ready', 'instance_id' => 'backend-2'])
            ->assertHeader('X-Instance-ID', 'backend-2');
    }

    public function test_ready_responde_503_cuando_la_sonda_no_esta_disponible(): void
    {
        $this->mock(SondaDisponibilidad::class)->shouldReceive('disponible')->once()->andReturnFalse();

        $this->getJson('/api/ready')->assertStatus(503)->assertExactJson(['status' => 'not_ready'])
            ->assertHeaderMissing('X-Instance-ID');
    }

    public function test_ready_registra_un_error_sanitizado_con_la_correlacion_y_la_instancia(): void
    {
        config(['sondas.instance_id' => 'backend-2', 'app.debug' => true]);
        $interno = 'Detalle interno exclusivo del doble de PostgreSQL';
        $this->mock(SondaDisponibilidad::class)->shouldReceive('disponible')->once()
            ->andThrow(new RuntimeException($interno));

        $correlacion = (string) Str::uuid();
        $respuesta = $this->getJson('/api/ready?dato=omitido', ['X-Correlation-ID' => $correlacion]);
        $respuesta->assertStatus(503)->assertExactJson(['status' => 'not_ready', 'instance_id' => 'backend-2'])
            ->assertHeader('X-Instance-ID', 'backend-2')->assertHeader('X-Correlation-ID', $correlacion);

        Log::shouldHaveReceived('info')->once()->with('http.sonda', Mockery::on(
            static fn (array $contexto): bool => array_keys($contexto) === [
                'fecha', 'metodo', 'ruta', 'correlation_id', 'instance_id', 'codigo_http', 'resultado', 'duracion_ms',
            ]
                && str_ends_with($contexto['fecha'], 'Z')
                && $contexto['metodo'] === 'GET'
                && $contexto['ruta'] === '/api/ready'
                && $contexto['correlation_id'] === $respuesta->headers->get('X-Correlation-ID')
                && $contexto['instance_id'] === 'backend-2'
                && $contexto['codigo_http'] === 503
                && $contexto['resultado'] === 'not_ready'
                && is_float($contexto['duracion_ms'])
                && $contexto['duracion_ms'] >= 0
                && ! str_contains(json_encode($contexto, JSON_THROW_ON_ERROR), $interno),
        ));
    }

    #[DataProvider('cabecerasSinUuid')]
    public function test_health_genera_y_registra_uuid_cuando_falta_o_es_invalido(array $cabeceras): void
    {
        $respuesta = $this->getJson('/api/health', $cabeceras)->assertOk();
        $correlacion = $respuesta->headers->get('X-Correlation-ID');

        $this->assertTrue(Str::isUuid($correlacion));
        Log::shouldHaveReceived('info')->once()->with('http.sonda', Mockery::on(
            static fn (array $contexto): bool => $contexto['correlation_id'] === $correlacion
                && $contexto['instance_id'] === null
                && $contexto['codigo_http'] === 200
                && $contexto['resultado'] === 'ok',
        ));
    }

    public static function cabecerasSinUuid(): array
    {
        return [
            'ausente' => [[]],
            'inválida' => [['X-Correlation-ID' => 'no-es-uuid']],
        ];
    }

    public function test_la_sonda_real_queda_deshabilitada_en_testing(): void
    {
        config(['sondas.postgres.enabled' => true]);

        $this->assertFalse($this->app->make(SondaPostgresLaboratorio::class)->disponible());
    }

    public function test_la_correlacion_operativa_no_se_aplica_a_la_ruta_de_salud_v1(): void
    {
        $this->getJson('/api/v1/salud')->assertOk()->assertHeaderMissing('X-Correlation-ID');
        Log::shouldNotHaveReceived('info', ['http.sonda', Mockery::any()]);
    }
}
