<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Iam\Http\Requests\LoginRequest;
use App\Domain\Iam\Http\Requests\MfaVerifyRequest;
use App\Domain\Iam\Models\AccessToken;
use App\Domain\Iam\Support\AccessMap;
use App\Domain\Iam\Support\UserPreferences;
use App\Domain\Platform\Actions\ChangeTenantStatus;
use App\Domain\Platform\Actions\ManageTenant;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Actions\ProvisionTenant;
use App\Domain\Platform\Actions\UpdatePlan;
use App\Domain\Platform\Http\Requests\PlanUpdateRequest;
use App\Domain\Platform\Http\Requests\TenantProvisionRequest;
use App\Domain\Platform\Http\Requests\TenantStatusRequest;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Support\PlanCatalog;
use App\Domain\Platform\Support\PlatformAccess;
use App\Domain\Platform\Support\PlatformBranding;
use App\Domain\Platform\Support\ProvisionOptions;
use App\Domain\Platform\Support\TenantDirectory;
use App\Domain\Platform\Support\TenantHealth;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PlatformController
{
    public function __construct(private readonly PlatformSession $session) {}

    public function login(LoginRequest $request): JsonResponse
    {
        return response()->json(['data' => [...$this->session->login((string) $request->input('email'), (string) $request->input('password')), 'realm' => 'platform']]);
    }

    public function health(TenantHealth $health): JsonResponse
    {
        $rows = $health->all();

        return response()->json(['data' => $rows, 'meta' => ['kpis' => $health->kpis($rows)]]);
    }

    public function verifyMfa(MfaVerifyRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->session->verifyMfa($this->user($request), $this->token($request), (string) $request->input('code'))]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->session->logout($this->user($request), $this->token($request));

        return response()->json(['data' => ['message' => 'Cerraste sesión.']]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return response()->json(['data' => [
            'id' => $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->roleName(),
            'role_label' => $user->roleLabel(),
            'permissions' => $user->platformPermissions(),
            'home' => $user->home(),
            'branding' => app(PlatformBranding::class)->current(),
            'preferences' => UserPreferences::present($user),
            'console_access' => PlatformAccess::for($user),
            'agency_access' => app(AccessMap::class)->outsideAgency(),
        ]]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(UserPreferences::themeRules(), UserPreferences::messages());
        $user->update(['preferences' => ['theme' => $data['theme']]]);

        return response()->json(['data' => UserPreferences::present($user)]);
    }

    public function startMfaSetup(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->session->startMfaSetup($this->user($request))]);
    }

    public function confirmMfaSetup(MfaVerifyRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->session->confirmMfaSetup($this->user($request), $this->token($request), (string) $request->input('code'))]);
    }

    public function tenants(TenantDirectory $directory): JsonResponse
    {
        return response()->json(['data' => $directory->all()]);
    }

    public function provision(TenantProvisionRequest $request, ProvisionTenant $provision): JsonResponse
    {
        $tenant = $provision($request->validated(), $this->user($request));

        return response()->json(['data' => ['code' => $tenant->code]], 201);
    }

    public function validateStep(TenantProvisionRequest $request, ProvisionTenant $provision): JsonResponse
    {
        $provision->validate($request->validated());

        return response()->json(['data' => ['valid' => true]]);
    }

    public function provisionOptions(ProvisionOptions $options): JsonResponse
    {
        return response()->json(['data' => $options->all()]);
    }

    public function tenant(string $id, TenantDirectory $directory): JsonResponse
    {
        return response()->json(['data' => $directory->find($id) ?? throw ApiException::notFound('La agencia no existe.')]);
    }

    public function changePlan(string $id, Request $request, ManageTenant $manage, TenantDirectory $directory): JsonResponse
    {
        $data = $this->planChange($request, true);
        $tenant = $this->tenantModel($id, $directory);
        $result = $manage->changePlan($tenant, $data['plan'], $data['reason'] ?? null, $this->user($request), $data['cycle'] ?? null, $data['effective'] ?? null);

        return response()->json(['data' => $directory->find($tenant->code), 'meta' => ['change' => $result]]);
    }

    public function previewPlanChange(string $id, Request $request, ManageTenant $manage, TenantDirectory $directory): JsonResponse
    {
        $data = $this->planChange($request, false);

        return response()->json(['data' => $manage->previewPlan($this->tenantModel($id, $directory), $data['plan'], $data['cycle'] ?? null, $data['effective'] ?? null)]);
    }

    public function voidScheduledPlan(string $id, Request $request, ManageTenant $manage, TenantDirectory $directory): JsonResponse
    {
        $tenant = $this->tenantModel($id, $directory);
        $manage->voidScheduledPlan($tenant, $this->user($request));

        return response()->json(['data' => $directory->find($tenant->code)]);
    }

    private function planChange(Request $request, bool $withReason): array
    {
        return $request->validate([
            'plan' => ['required', 'string', 'max:20'],
            'cycle' => ['nullable', 'in:monthly,annual'],
            'effective' => ['nullable', 'in:immediate,next_cycle'],
            ...($withReason ? ['reason' => ['nullable', 'string', 'max:500']] : []),
        ], [
            'plan.required' => 'Elige el nuevo plan.',
            'cycle.in' => 'Elige el ciclo de pago: mensual o anual.',
            'effective.in' => 'Elige cuándo rige el cambio: de inmediato o al cierre del ciclo.',
        ]);
    }

    public function updateTenant(string $id, TenantProvisionRequest $request, ManageTenant $manage, TenantDirectory $directory): JsonResponse
    {
        $tenant = $directory->locate($id) ?? throw ApiException::notFound('La agencia no existe.');
        $manage->update($tenant, $request->validated(), $this->user($request));

        return response()->json(['data' => $directory->find($tenant->code)]);
    }

    public function plans(PlanCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->all()]);
    }

    public function plan(string $code, PlanCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->find($code) ?? throw ApiException::notFound('El plan no existe.')]);
    }

    public function updatePlan(string $code, PlanUpdateRequest $request, PlanCatalog $catalog, UpdatePlan $update): JsonResponse
    {
        $plan = $catalog->model($code) ?? throw ApiException::notFound('El plan no existe.');
        $update($plan, $request->validated(), $this->user($request));

        return response()->json(['data' => $catalog->find($plan->code)]);
    }

    public function suspend(string $id, TenantStatusRequest $request, ChangeTenantStatus $change, TenantDirectory $directory): JsonResponse
    {
        $change->suspend($this->tenantModel($id, $directory), (string) $request->input('reason'), $this->user($request));

        return response()->json(['data' => $directory->find($id)]);
    }

    public function reactivate(string $id, TenantStatusRequest $request, ChangeTenantStatus $change, TenantDirectory $directory): JsonResponse
    {
        $change->reactivate($this->tenantModel($id, $directory), (string) $request->input('reason'), $this->user($request));

        return response()->json(['data' => $directory->find($id)]);
    }

    private function tenantModel(string $id, TenantDirectory $directory): Tenant
    {
        return $directory->locate($id) ?? throw ApiException::notFound('La agencia no existe.');
    }

    private function user(Request $request): PlatformUser
    {
        $user = $request->user();
        assert($user instanceof PlatformUser);

        return $user;
    }

    private function token(Request $request): AccessToken
    {
        $token = $this->user($request)->currentAccessToken();
        assert($token instanceof AccessToken);

        return $token;
    }
}
