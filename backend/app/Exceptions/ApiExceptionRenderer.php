<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Domain\Help\Support\RuleHelp;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Http\Middleware\AssignCorrelationId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

final class ApiExceptionRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return null;
        }

        $cid = AssignCorrelationId::current();

        return match (true) {
            $e instanceof ValidationException => new JsonResponse([
                'message' => 'Los datos enviados no son válidos.',
                'errors' => $e->errors(),
                'correlation_id' => $cid,
            ], 422),

            $e instanceof ApiException => $this->fromApiException($e, $request, $cid),

            $e instanceof UnauthorizedException => $this->forbidden($request, $cid, null,
                'Su rol no tiene el permiso requerido para esta acción.', $e->getRequiredPermissions()),

            $e instanceof AuthorizationException => $this->forbidden($request, $cid, $e->response()?->code() === null ? null : (string) $e->response()->code(),
                $e->getMessage() !== 'This action is unauthorized.' ? $e->getMessage() : 'No tiene acceso a este recurso.'),

            $e instanceof AuthenticationException => $this->error(401, 'UNAUTHENTICATED', null, 'Sesión vencida o no válida. Inicie sesión nuevamente.', $cid),

            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => $this->notFound($request, $cid),

            $e instanceof ThrottleRequestsException => $this->error(429, 'RATE_LIMITED', null, 'Demasiadas solicitudes. Espere un momento.', $cid)
                ->withHeaders($e->getHeaders()),

            $e instanceof QueryException && $e->getCode() === '23505' => $this->error(409, 'CONFLICT', 'UNIQUE_VIOLATION',
                'El registro ya existe o fue creado por otra solicitud al mismo tiempo.', $cid),

            $e instanceof HttpExceptionInterface => $this->error($e->getStatusCode(), 'HTTP_ERROR', null, $e->getMessage() ?: 'Error de solicitud.', $cid),

            default => $this->error(500, 'SERVER_ERROR', null, 'Ocurrió un error inesperado. Código de seguimiento: '.$cid, $cid),
        };
    }

    private function fromApiException(ApiException $e, Request $request, string $cid): JsonResponse
    {
        if ($e->status === 404) {
            return $this->notFound($request, $cid);
        }

        $response = match ($e->status) {
            403 => $this->forbidden($request, $cid, $e->ruleCode, $e->getMessage(), $e->requiredPermissions, $e->details),
            422 => new JsonResponse(array_filter([
                'message' => $e->getMessage(),
                'code' => $e->ruleCode,
                'errors' => (object) [],
                'details' => $e->details ?: null,
                'correlation_id' => $cid,
            ], fn ($v) => $v !== null), 422),
            default => $this->error($e->status, $e->error, $e->ruleCode, $e->getMessage(), $cid, details: $e->details),
        };

        return $this->withHelp($response, $e, $request);
    }

    private function withHelp(JsonResponse $response, ApiException $e, Request $request): JsonResponse
    {
        if ($e->ruleCode === null && $e->helpSlug() === null) {
            return $response;
        }

        $help = app(RuleHelp::class)->forException($e, $request->user());

        if ($help === null) {
            return $response;
        }

        $body = $response->getData();
        $body->help = $help;

        return $response->setData($body);
    }

    private function forbidden(Request $request, string $cid, ?string $code, string $message, array $permissions = [], array $details = []): JsonResponse
    {
        $this->auditDenied($request, match (true) {
            $permissions !== [] => 'requiere '.implode(' | ', $permissions),
            $code !== null => $code,
            default => 'fuera del alcance del rol',
        });

        $response = $this->error(403, 'FORBIDDEN', $code, $message, $cid, $permissions, $details);
        $body = (array) $response->getData(true);
        $body['required_permissions'] = array_values($permissions !== [] ? $permissions : $this->routePermissions($request));

        return $response->setData($body);
    }

    private function routePermissions(Request $request): array
    {
        $route = $request->route();

        if (! $route instanceof Route) {
            return [];
        }

        return collect($route->gatherMiddleware())
            ->filter(fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'permission:'))
            ->flatMap(fn (string $middleware): array => explode('|', explode(',', substr($middleware, 11))[0]))
            ->unique()->values()->all();
    }

    private function notFound(Request $request, string $cid): JsonResponse
    {
        $this->auditDenied($request, 'recurso inexistente o de otro tenant');

        return $this->error(404, 'RESOURCE_NOT_FOUND', null, 'El recurso no existe.', $cid);
    }

    private function auditDenied(Request $request, string $after): void
    {
        $user = $request->user();

        try {
            app(AuditLogger::class)->logOutsideTransaction('Acceso', '/'.$request->path(), 'acceso_denegado',
                $user instanceof User ? (string) $user->getRoleNames()->first() : '', $after);
        } catch (Throwable $ignored) {
            report($ignored);
        }
    }

    private function error(int $status, string $error, ?string $code, string $message, string $cid, array $permissions = [], array $details = []): JsonResponse
    {
        return new JsonResponse(array_filter([
            'error' => $error,
            'code' => $code,
            'message' => $message,
            'required_permissions' => $permissions ?: null,
            'correlation_id' => $cid,
            'details' => $details ?: null,
        ], fn ($v) => $v !== null), $status);
    }
}
