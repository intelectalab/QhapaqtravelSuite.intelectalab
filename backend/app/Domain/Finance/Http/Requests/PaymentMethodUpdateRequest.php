<?php

declare(strict_types=1);

namespace App\Domain\Finance\Http\Requests;

final class PaymentMethodUpdateRequest extends PaymentMethodStoreRequest
{
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'string', 'min:3', 'max:80'],
            'requires_reference' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
            ...$this->destinationRules(),
        ];
    }
}
