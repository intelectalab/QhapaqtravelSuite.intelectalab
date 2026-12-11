<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Http\Controllers;

use App\Domain\Catalog\Actions\ProductSubresources;
use App\Domain\Catalog\Support\ProductSubresourceViews;
use App\Domain\Iam\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ProductExtrasController
{
    public function __construct(private readonly ProductSubresourceViews $views, private readonly ProductSubresources $subresources) {}

    public function reorderMedia(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:20'], 'ids.*' => ['uuid', 'distinct']], ['ids.*' => 'Envía las fotos en el nuevo orden.']);
        $code = $this->code($id);
        $this->subresources->reorderMedia($code, $this->lock($request), $this->actor($request), $data['ids']);
        $product = $this->views->product($code);

        return response()->json(['data' => $this->views->media($product), 'meta' => ['lock_version' => (int) $product->lock_version]]);
    }

    public function updateRelated(Request $request, string $id, string $relId): JsonResponse
    {
        $data = $request->validate(['relation' => ['required', Rule::in(ProductSubresources::RELATIONS)]], ['relation.*' => 'Elige el tipo de relación: '.implode(', ', ProductSubresources::RELATIONS).'.']);
        $code = $this->code($id);
        $this->subresources->changeRelation($code, $this->lock($request), $this->actor($request), $relId, $data['relation']);
        $product = $this->views->product($code);

        return response()->json(['data' => $this->views->related($product)['related'], 'meta' => ['lock_version' => (int) $product->lock_version]]);
    }

    public function updateConfigGroup(Request $request, string $id, string $groupId): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'options' => ['required', 'array', 'min:2', 'max:20'],
            'options.*.label' => ['required', 'string', 'min:1', 'max:80'],
            'options.*.price_delta' => ['nullable', 'numeric', 'min:-999999', 'max:999999'],
        ], ['name.*' => 'Escribe el nombre del grupo (hasta 60 caracteres).', 'options.min' => 'Un grupo necesita al menos 2 opciones.', 'options.*.label.*' => 'Cada opción necesita una etiqueta de hasta 80 caracteres.', 'options.*.price_delta.*' => 'La diferencia de precio debe ser un número.', 'options.*' => 'Revisa las opciones del grupo.']);
        $code = $this->code($id);
        $this->subresources->updateConfigGroup($code, $this->lock($request), $this->actor($request), $groupId, $data);
        $product = $this->views->product($code);

        return response()->json(['data' => collect($this->views->configGroups($product))->firstWhere('id', $groupId), 'meta' => ['lock_version' => (int) $product->lock_version]]);
    }

    private function code(string $id): string
    {
        return (string) $this->views->product($id)->code;
    }

    private function lock(Request $request): ?int
    {
        $value = $request->input('lock_version') ?? $request->header('If-Match');

        return $value === null || $value === '' ? null : (int) trim((string) $value, 'W/" ');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
