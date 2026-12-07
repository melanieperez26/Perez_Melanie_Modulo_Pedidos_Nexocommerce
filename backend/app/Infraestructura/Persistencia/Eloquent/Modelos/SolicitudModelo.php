<?php

declare(strict_types=1);

namespace App\Infraestructura\Persistencia\Eloquent\Modelos;

use Illuminate\Database\Eloquent\Model;

final class SolicitudModelo extends Model
{
    protected $table = 'solicitudes';

    protected $fillable = ['asunto'];
}
