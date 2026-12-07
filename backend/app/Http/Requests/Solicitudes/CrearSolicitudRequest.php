<?php

declare(strict_types=1);

namespace App\Http\Requests\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

final class CrearSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app()->environment('local', 'testing');
    }

    public function rules(): array
    {
        return ['asunto' => ['required', 'string', 'max:255']];
    }
}
