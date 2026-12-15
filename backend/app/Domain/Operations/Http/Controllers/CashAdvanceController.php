<?php

declare(strict_types=1);

namespace App\Domain\Operations\Http\Controllers;

use App\Domain\Finance\Support\TreasuryDirectory;
use App\Domain\Iam\Models\User;
use App\Domain\Operations\Actions\CashAdvanceWorkflow;
use App\Domain\Operations\Support\CashAdvanceDirectory;
use App\Domain\Operations\Support\EvidenceStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

final class CashAdvanceController
{
    public function __construct(private readonly CashAdvanceWorkflow $workflow, private readonly CashAdvanceDirectory $directory) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['abiertos', ...array_keys(CashAdvanceDirectory::STATUSES)])],
            'guide' => ['nullable', 'uuid'],
            'q' => ['nullable', 'string', 'max:80'],
        ], ['status.*' => 'El estado del viático no es válido.', 'guide.*' => 'Elige un guía de la lista.']);

        return response()->json(['data' => [...$this->directory->list($filters), 'can' => $this->can($request)]]);
    }

    public function options(): JsonResponse
    {
        return response()->json(['data' => $this->directory->options()]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => [...$this->directory->detail($id), 'can' => $this->can($request)]]);
    }

    private function can(Request $request): array
    {
        $user = $this->user($request);

        return ['deliver' => $user->can('finance.treasury'), 'expenses' => $user->can('operations.assign') || $user->can('finance.treasury')];
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'guide_id' => ['required', 'uuid'],
            'order' => ['nullable', 'required_without:shared_departure', 'string', 'max:30'],
            'shared_departure' => ['nullable', 'string', 'max:30'],
            'service_date' => ['nullable', 'date_format:Y-m-d'],
            'account' => ['required', 'string', 'max:30'],
            'currency' => ['required', Rule::in(['PEN', 'USD'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'expected_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'purpose' => ['required', 'string', 'min:3', 'max:200'],
            'note' => ['nullable', 'string', 'max:300'],
            'acknowledge' => ['sometimes', 'boolean'],
        ], [
            'guide_id.*' => 'Elige el guía que recibe el viático.',
            'order.*' => 'Elige la orden operativa o la salida compartida.',
            'service_date.*' => 'La fecha de la salida no es válida.',
            'account.*' => 'Elige la cuenta de donde sale el efectivo.',
            'currency.*' => 'La moneda es PEN o USD.',
            'amount.*' => 'Escribe el importe entregado (mayor que cero).',
            'expected_amount.*' => 'El costo previsto debe ser un importe válido.',
            'purpose.*' => 'Escribe para qué es el viático (de 3 a 200 caracteres).',
            'note.*' => 'La nota admite hasta 300 caracteres.',
        ]);

        return response()->json(['data' => $this->directory->detail($this->workflow->deliver($data, $this->user($request)))], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['sometimes', 'required', 'string', 'min:3', 'max:200'],
            'note' => ['sometimes', 'nullable', 'string', 'max:300'],
            'expected_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'service_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
        ], [
            'purpose.*' => 'Escribe para qué es el viático (de 3 a 200 caracteres).',
            'note.*' => 'La nota admite hasta 300 caracteres.',
            'expected_amount.*' => 'El costo previsto debe ser un importe válido.',
            'service_date.*' => 'La fecha de la salida no es válida.',
        ]);
        $this->workflow->update($id, $data, $this->user($request));

        return response()->json(['data' => $this->directory->detail($id)]);
    }

    public function storeExpense(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(CashAdvanceDirectory::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'receipt_type' => ['nullable', Rule::in(array_keys(TreasuryDirectory::RECEIPTS))],
            'series_number' => ['nullable', 'string', 'max:40'],
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'file' => ['nullable', 'file', 'max:'.intdiv(EvidenceStore::MAX_BYTES, 1024), 'mimetypes:'.implode(',', array_keys(EvidenceStore::MIME))],
        ], [
            'category.*' => 'Elige la categoría del gasto.',
            'description.*' => 'El detalle admite hasta 200 caracteres.',
            'amount.*' => 'Escribe el importe del gasto (mayor que cero).',
            'spent_on.*' => 'La fecha del gasto no puede ser futura.',
            'receipt_type.*' => 'Elige el tipo de comprobante de la lista.',
            'series_number.*' => 'La serie y número admite hasta 40 caracteres.',
            'supplier_name.*' => 'El proveedor admite hasta 150 caracteres.',
            'file.max' => 'El comprobante debe pesar como máximo 10 MB.',
            'file.*' => 'El comprobante debe ser una imagen (JPG, PNG, WEBP o HEIC) o un PDF.',
        ]);
        $file = $request->file('file');
        $this->workflow->addExpense($id, collect($data)->except('file')->all(), $this->user($request), $file instanceof UploadedFile ? $file : null);

        return response()->json(['data' => $this->directory->detail($id)], 201);
    }

    public function destroyExpense(Request $request, string $expense): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.*' => 'Explica por qué se retira el gasto (mínimo 5 caracteres).']);
        $this->workflow->removeExpense($expense, $data['reason'], $this->user($request));

        return response()->json(['data' => ['removed' => true]]);
    }

    public function settle(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'account' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['account.*' => 'Elige la cuenta donde entra o sale el saldo.', 'note.*' => 'La nota admite hasta 300 caracteres.']);
        $this->workflow->settle($id, $data, $this->user($request));

        return response()->json(['data' => $this->directory->detail($id)]);
    }

    public function void(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.*' => 'Explica por qué se anula el viático (mínimo 5 caracteres).']);
        $this->workflow->void($id, $data['reason'], $this->user($request));

        return response()->json(['data' => $this->directory->detail($id)]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
