<?php

declare(strict_types=1);

use App\Infraestructura\Persistencia\Eloquent\ConexionSolicitudes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function getConnection(): string
    {
        return app(ConexionSolicitudes::class)->nombre();
    }

    public function up(): void
    {
        app(ConexionSolicitudes::class)->verificar()->getSchemaBuilder()->create('solicitudes', function (Blueprint $table): void {
            $table->id();
            $table->string('asunto', 255);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        app(ConexionSolicitudes::class)->verificar()->getSchemaBuilder()->dropIfExists('solicitudes');
    }
};
