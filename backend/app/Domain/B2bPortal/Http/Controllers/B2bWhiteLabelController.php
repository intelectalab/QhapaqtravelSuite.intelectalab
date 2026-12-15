<?php

declare(strict_types=1);

namespace App\Domain\B2bPortal\Http\Controllers;

use App\Domain\B2bPortal\Support\B2bAccount;
use App\Domain\B2bPortal\Support\B2bWhiteLabel;
use App\Domain\Channels\Support\ChannelKit;
use App\Domain\Iam\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

final class B2bWhiteLabelController
{
    public function __construct(private readonly B2bWhiteLabel $brand, private readonly ChannelKit $kit) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->brand->profile($this->account($request))]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'min:2', 'max:120'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'emergency_phone' => ['nullable', 'string', 'max:40'],
            'remove_logo' => ['sometimes', 'boolean'],
            'logo' => ['nullable', 'file', 'max:'.B2bWhiteLabel::MAX_LOGO_KB, 'mimetypes:'.implode(',', array_keys(B2bWhiteLabel::MIME))],
        ], [
            'name.*' => 'El nombre de tu marca va de 2 a 120 caracteres.',
            'color.*' => 'El color se escribe como #RRGGBB.',
            'phone.*' => 'El teléfono admite hasta 40 caracteres.',
            'email.*' => 'Escribe un correo válido.',
            'emergency_phone.*' => 'El teléfono de emergencias admite hasta 40 caracteres.',
            'logo.max' => 'El logo debe pesar como máximo 1 MB.',
            'logo.*' => 'El logo debe ser una imagen PNG o JPG.',
        ]);
        $logo = $request->file('logo');

        return response()->json(['data' => $this->brand->save($this->account($request), collect($data)->except('logo')->all(), $logo instanceof UploadedFile ? $logo : null)]);
    }

    public function voucher(Request $request, string $code): Response
    {
        return $this->brand->voucher($this->account($request), $code);
    }

    public function itinerary(Request $request, string $code): Response
    {
        return $this->brand->itinerary($this->account($request), $code);
    }

    private function account(Request $request): B2bAccount
    {
        $user = $request->user();
        assert($user instanceof User);

        return B2bAccount::of($user, $this->kit->today());
    }
}
