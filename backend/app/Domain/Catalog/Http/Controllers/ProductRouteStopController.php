<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Http\Controllers;

use App\Domain\Catalog\Actions\ProductRouteStops;
use App\Domain\Catalog\Support\ProductSubresourceViews;
use App\Domain\Iam\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProductRouteStopController
{
    public function __construct(private readonly ProductSubresourceViews $views, private readonly ProductRouteStops $stops) {}

    public function index(string $code): JsonResponse
    {
        return $this->respond($code);
    }

    public function store(Request $request, string $code): JsonResponse
    {
        $this->stops->create($this->code($code), $this->lock($request), $this->actor($request), $this->data($request));

        return $this->respond($code, 201);
    }

    public function update(Request $request, string $code, string $stop): JsonResponse
    {
        $this->stops->update($this->code($code), $this->lock($request), $this->actor($request), $stop, $this->data($request));

        return $this->respond($code);
    }

    public function destroy(Request $request, string $code, string $stop): JsonResponse
    {
        $this->stops->delete($this->code($code), $this->lock($request), $this->actor($request), $stop);

        return $this->respond($code);
    }

    public function reorder(Request $request, string $code): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.ProductRouteStops::MAX], 'ids.*' => ['uuid', 'distinct']], ['ids.*' => 'Envía las paradas en el nuevo orden.']);
        $this->stops->reorder($this->code($code), $this->lock($request), $this->actor($request), $data['ids']);

        return $this->respond($code);
    }

    private function data(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ], [
            'name.*' => 'Escribe el nombre de la parada (de 2 a 120 caracteres).',
            'lat.required_with' => 'Con longitud, escribe también la latitud.',
            'lng.required_with' => 'Con latitud, escribe también la longitud.',
            'lat.*' => 'La latitud va de -90 a 90, con punto decimal.',
            'lng.*' => 'La longitud va de -180 a 180, con punto decimal.',
        ]);
    }

    private function respond(string $code, int $status = 200): JsonResponse
    {
        $product = $this->views->product($code);

        return response()->json(['data' => ['items' => $this->stops->list((string) $product->id), 'max' => ProductRouteStops::MAX], 'meta' => ['lock_version' => (int) $product->lock_version]], $status);
    }

    private function code(string $code): string
    {
        return (string) $this->views->product($code)->code;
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
