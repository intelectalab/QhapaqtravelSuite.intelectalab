<?php

declare(strict_types=1);

namespace App\Domain\Finance\Http\Requests;

use App\Domain\Finance\Support\InvoiceRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InvoiceIssueRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'receivable_id' => ['required', 'string', 'max:40'],
            'doc_type' => ['required', Rule::in(InvoiceRules::ISSUABLE)],
            'customer_doc_type' => ['required', Rule::in(InvoiceRules::DOC_TYPES)],
            'customer_doc_number' => ['required', 'string', 'max:20'],
            'customer_name' => ['required', 'string', 'max:200'],
            'customer_address' => ['nullable', 'string', 'max:255'],
            'domiciled' => ['required', 'boolean'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'fx_rate' => ['nullable', 'numeric', 'gt:0', 'lt:100'],
            'description' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'receivable_id.*' => 'Elige la cuenta por cobrar.',
            'doc_type.*' => 'Elige factura o boleta.',
            'customer_doc_type.*' => 'Elige el tipo de documento del cliente.',
            'customer_doc_number.*' => 'Escribe el número de documento.',
            'customer_name.*' => 'Escribe la razón social o el nombre.',
            'domiciled.*' => 'Indica si el cliente está domiciliado en el Perú.',
            'amount.*' => 'El importe debe ser mayor que cero.',
            'fx_rate.*' => 'Revisa el tipo de cambio.',
            'description.*' => 'Escribe la descripción del servicio.',
        ];
    }
}
