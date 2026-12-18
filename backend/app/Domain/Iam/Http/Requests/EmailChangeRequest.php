<?php

declare(strict_types=1);

namespace App\Domain\Iam\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class EmailChangeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'regex:/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/', 'max:190'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Escribe el correo nuevo.',
            'email.regex' => 'Escribe un correo válido, por ejemplo nombre@agencia.pe.',
            'email.max' => 'El correo es demasiado largo.',
            'reason.required' => 'Escribe el motivo.',
            'reason.min' => 'Explica el motivo con un poco más de detalle.',
        ];
    }
}
