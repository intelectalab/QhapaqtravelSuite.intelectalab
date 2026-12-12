<?php

declare(strict_types=1);

namespace App\Domain\Finance\Http\Requests;

use App\Domain\Finance\Actions\IssueAdjustmentNote;
use App\Domain\Finance\Support\DebitNoteSettings;
use App\Domain\Finance\Support\InvoiceDirectory;
use App\Domain\Finance\Support\InvoiceRules;
use Illuminate\Validation\Rule;

final class InvoiceStoreRequest extends InvoiceIssueRequest
{
    public function isNote(): bool
    {
        return in_array($this->input('doc_type'), InvoiceRules::NOTES, true);
    }

    public function rules(): array
    {
        $issueOnly = 'exclude_if:doc_type,'.implode(',', InvoiceRules::NOTES);
        $noteOnly = 'exclude_unless:doc_type,'.implode(',', InvoiceRules::NOTES);
        $reasons = match ($this->input('doc_type')) {
            IssueAdjustmentNote::CREDIT => InvoiceDirectory::CREDIT_REASONS,
            IssueAdjustmentNote::DEBIT => app(DebitNoteSettings::class)->reasons(),
            default => InvoiceDirectory::CREDIT_REASONS + DebitNoteSettings::CATALOG,
        };
        $issue = collect(parent::rules())->except(['doc_type', 'amount'])->map(fn (array $rules): array => [$issueOnly, ...$rules])->all();

        return [
            'doc_type' => ['required', Rule::in([...InvoiceRules::ISSUABLE, ...InvoiceRules::NOTES])],
            ...$issue,
            'amount' => ['required_unless:doc_type,'.IssueAdjustmentNote::CREDIT, 'nullable', 'numeric', 'gt:0'],
            'ref_invoice_id' => [$noteOnly, 'required', 'string', 'max:40'],
            'credit_note_reason_code' => [$noteOnly, 'required', Rule::in(array_keys($reasons))],
            'credit_note_reason' => [$noteOnly, 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'ref_invoice_id.*' => 'Indica el comprobante que modifica.',
            'credit_note_reason_code.*' => $this->input('doc_type') === IssueAdjustmentNote::DEBIT ? 'Elige uno de los motivos de nota de débito que tu agencia habilitó en Configuración › Moneda e impuestos.' : 'Elige el motivo de la nota de crédito.',
        ];
    }
}
