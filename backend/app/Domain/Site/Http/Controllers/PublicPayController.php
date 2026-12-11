<?php

declare(strict_types=1);

namespace App\Domain\Site\Http\Controllers;

use App\Domain\Finance\Actions\GiftCards;
use App\Domain\Finance\Actions\PaymentLinks;
use App\Domain\Site\Support\CardPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PublicPayController
{
    public function show(string $token, PaymentLinks $links): JsonResponse
    {
        return response()->json(['data' => $links->publicView($token)]);
    }

    public function checkout(Request $request, string $token, PaymentLinks $links): JsonResponse
    {
        $data = $request->validate([
            'method' => ['required', 'in:'.implode(',', array_keys(PaymentLinks::METHODS))],
            'card_token' => ['required_if:method,card', 'nullable', 'string', 'max:20000'],
            'session_id' => ['nullable', 'string', 'max:800'],
            'installments' => ['nullable', 'integer', 'between:1,24'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'regex:/^9\d{8}$/'],
            'otp' => ['nullable', 'string', 'regex:/^\d{6}$/'],
        ], [
            'method.*' => 'Elige un medio de pago.',
            'phone.*' => 'Escribe tu celular de 9 dígitos, sin espacios.',
            'otp.*' => 'El código de aprobación tiene 6 dígitos.',
            'card_token.*' => 'Completa los datos de la tarjeta.',
            'installments.*' => 'Elige de 1 a 24 cuotas.',
            'email.*' => 'Escribe un correo válido para enviarte el comprobante.',
        ]);

        return response()->json(['data' => $links->checkout($token, $data)]);
    }

    public function buyGiftCard(Request $request, GiftCards $cards): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'currency' => ['required', 'in:PEN,USD'],
            'buyer_name' => ['required', 'string', 'min:3', 'max:160'],
            'buyer_email' => ['required', 'email:rfc', 'max:190'],
            'recipient_name' => ['nullable', 'string', 'max:160'],
            'recipient_email' => ['nullable', 'email:rfc', 'max:190'],
            'message' => ['nullable', 'string', 'max:500'],
            'deliver_at' => ['nullable', 'date'],
            'card_token' => ['required', 'string', 'max:20000'],
            'session_id' => ['nullable', 'string', 'max:800'],
        ], GiftCards::messages());

        return response()->json(['data' => $cards->purchase($data)]);
    }

    public function linkSession(Request $request, string $token, PaymentLinks $links): JsonResponse
    {
        $data = $request->validate(['email' => ['nullable', 'email:rfc', 'max:190']], ['email.*' => 'Escribe un correo válido para enviarte el comprobante.']);

        return response()->json(['data' => $links->paymentSession($token, $data['email'] ?? null)], 201);
    }

    public function giftCardSession(Request $request, GiftCards $cards): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'currency' => ['required', 'in:PEN,USD'],
            'buyer_email' => ['required', 'email:rfc', 'max:190'],
            'buyer_name' => ['nullable', 'string', 'max:160'],
            'recipient_name' => ['nullable', 'string', 'max:160'],
            'recipient_email' => ['nullable', 'email:rfc', 'max:190'],
            'message' => ['nullable', 'string', 'max:500'],
            'deliver_at' => ['nullable', 'date'],
        ], GiftCards::messages());

        return response()->json(['data' => $cards->paymentSession($data)], 201);
    }

    public function gateway(CardPayments $cards): JsonResponse
    {
        return response()->json(['data' => $cards->info()]);
    }

    public function giftCardBalance(Request $request, GiftCards $cards): JsonResponse
    {
        $data = $request->validate(['redeem_code' => ['required', 'string', 'min:12', 'max:40']], GiftCards::messages());

        return response()->json(['data' => $cards->balance($data['redeem_code'])]);
    }
}
