<?php

declare(strict_types=1);

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\InvoiceFollowUp;
use App\Domain\Finance\Actions\IssueAdjustmentNote;
use App\Domain\Finance\Actions\IssueInvoice;
use App\Domain\Finance\Actions\QueryFiscalStatus;
use App\Domain\Finance\Http\Controllers\Concerns\ResolvesActor;
use App\Domain\Finance\Http\Requests\InvoiceIssueRequest;
use App\Domain\Finance\Http\Requests\InvoiceStoreRequest;
use App\Domain\Finance\Support\InvoiceDirectory;
use App\Domain\Finance\Support\InvoiceRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class InvoiceController
{
    use ResolvesActor;

    public function index(Request $request, InvoiceDirectory $directory): JsonResponse
    {
        return response()->json($directory->list($this->actor($request), $request));
    }

    public function summary(InvoiceDirectory $directory): JsonResponse
    {
        return response()->json(['data' => $directory->summary()]);
    }

    public function show(Request $request, string $number, InvoiceDirectory $directory): JsonResponse
    {
        return response()->json(['data' => $directory->find($number, $this->actor($request))]);
    }

    public function draft(string $code, InvoiceRules $rules): JsonResponse
    {
        return response()->json(['data' => $rules->draft($code)]);
    }

    public function validateDraft(InvoiceIssueRequest $request, InvoiceRules $rules): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => $rules->check($data, $rules->receivable((string) $data['receivable_id']))]);
    }

    public function store(InvoiceStoreRequest $request, IssueInvoice $issue, IssueAdjustmentNote $notes): JsonResponse
    {
        $data = $request->validated();

        if ($request->isNote()) {
            $credit = $data['doc_type'] === IssueAdjustmentNote::CREDIT;
            $payload = ['reason_code' => $data['credit_note_reason_code'], 'amount' => $data['amount'] ?? null, 'detail' => $data['credit_note_reason'] ?? null];
            $number = $credit ? $notes->credit((string) $data['ref_invoice_id'], $payload, $this->actor($request)) : $notes->debit((string) $data['ref_invoice_id'], $payload, $this->actor($request));

            return response()->json(['data' => DB::table('fin_invoices')->where('number', $number)->first(['number', 'doc_type', 'status', 'currency', 'total_amount', 'issue_date'])], 202);
        }

        return response()->json(['data' => $issue($data, $this->actor($request))], 202);
    }

    public function statusCheck(Request $request, string $number, QueryFiscalStatus $query): JsonResponse
    {
        return response()->json(['data' => ['number' => $number, 'status' => $query($number, $this->actor($request))]]);
    }

    public function resend(Request $request, string $number, InvoiceFollowUp $followUp): JsonResponse
    {
        $data = $request->validate([
            'description' => ['nullable', 'string', 'min:3', 'max:500'],
            'fx_rate' => ['nullable', 'numeric', 'gt:0', 'lt:100'],
        ], ['description.*' => 'Revisa la descripción.', 'fx_rate.*' => 'Revisa el tipo de cambio.']);

        return response()->json(['data' => $followUp->resend($number, $data, $this->actor($request))]);
    }

    public function deliver(Request $request, string $number, InvoiceFollowUp $followUp): JsonResponse
    {
        $data = $request->validate(['email' => ['nullable', 'email', 'max:150']], ['email.*' => 'Revisa el correo.']);

        return response()->json(['data' => $followUp->deliver($number, $data['email'] ?? null, $this->actor($request))]);
    }

    public function xml(Request $request, string $number, InvoiceFollowUp $followUp): JsonResponse
    {
        return response()->json(['data' => $followUp->fiscalFile($number, 'xml', $this->actor($request))]);
    }

    public function cdr(Request $request, string $number, InvoiceFollowUp $followUp): JsonResponse
    {
        return response()->json(['data' => $followUp->fiscalFile($number, 'cdr', $this->actor($request))]);
    }

    public function void(Request $request, string $number, InvoiceFollowUp $followUp): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:100']], ['reason.*' => 'Explica el motivo de la baja (5 a 100 caracteres).']);

        return response()->json(['data' => $followUp->void($number, $data['reason'], $this->actor($request))]);
    }
}
