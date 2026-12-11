<?php

declare(strict_types=1);

namespace App\Domain\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PaymentMethodStoreRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'min:3', 'max:80'],
            'requires_reference' => ['sometimes', 'boolean'],
            ...$this->destinationRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'label.required' => 'Escribe el nombre del medio de cobro.',
            'label.min' => 'El nombre debe tener al menos 3 caracteres.',
            'label.max' => 'El nombre no puede pasar de 80 caracteres.',
            'destination.*' => 'Elige a qué cuenta llega este medio.',
            'bank.*' => 'Elige el banco que recibe este medio.',
            'currency.*' => 'La moneda de la cuenta es soles, dólares o la del cobro.',
        ];
    }

    protected function destinationRules(): array
    {
        return [
            'destination' => ['sometimes', 'nullable', 'in:bank,gateway,petty_cash,none'],
            'bank' => ['nullable', 'required_if:destination,bank', 'string', 'max:40'],
            'currency' => ['nullable', 'in:PEN,USD'],
        ];
    }
}
