<?php

use App\Domain\Iam\Models\Role;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function f4aNewAdvisor(string $role = 'sales'): User
{
    $user = withinTenant(tenantA(), function () use ($role): User {
        $user = User::query()->create([
            'code' => 'UF4A-'.Str::upper(Str::random(5)),
            'name' => 'Asesora nueva '.Str::random(4),
            'email' => 'f4a.'.Str::lower(Str::random(10)).'@prueba.pe',
            'sede_id' => DB::table('iam_sedes')->orderBy('created_at')->value('id'),
            'status' => 'activo',
            'password' => 'Clave-de-prueba-2026',
            'mfa_enabled' => false,
            'mfa_required' => false,
        ]);
        $user->syncRoles([Role::query()->where('name', $role)->firstOrFail()]);

        return $user;
    });

    return actingAsUser($user, tenantA());
}

function f4aDid(User $user, string $entity, string $action): void
{
    withinTenant(tenantA(), fn () => app(AuditLogger::class)->log($entity, 'F4A-'.Str::random(6), $action, actor: $user));
}

function f4aLeadPayload(): array
{
    return [
        'name' => 'Primeros pasos '.Str::random(5),
        'email' => 'f4a.'.Str::lower(Str::random(10)).'@prueba.pe',
        'channel' => 'web',
        'source' => 'formulario_web',
        'interest' => 'paquete',
        'destination' => 'Cusco',
        'travel_date' => '2026-10-20',
        'pax' => 2,
    ];
}

it('un asesor nuevo ve sus primeros pasos con su artículo y leer la ayuda no marca nada', function () {
    f4aNewAdvisor();

    $this->getJson('/api/v1/help/articles/crm-leads')->assertOk();
    $this->postJson('/api/v1/help/signals', ['kind' => 'article', 'slug' => 'crm-leads', 'seconds' => 60])->assertStatus(202);
    $data = $this->getJson('/api/v1/help/first-steps')->assertOk()->json('data');

    expect(collect($data['steps'])->pluck('key')->all())->toBe(['lead', 'calificar', 'cotizar', 'enviar', 'convertir'])
        ->and($data['done'])->toBe(0)
        ->and($data['total'])->toBe(5)
        ->and($data['steps'][0]['help']['slug'])->toBe('crm-leads')
        ->and($data['steps'][0]['href'])->toBe('/crm/leads/nuevo');
});

it('un paso se marca cuando el usuario hace la acción de verdad', function () {
    f4aNewAdvisor();

    $this->postJson('/api/v1/crm/leads', f4aLeadPayload())->assertCreated();

    $steps = collect($this->getJson('/api/v1/help/first-steps')->assertOk()->json('data.steps'))->keyBy('key');

    expect($steps['lead']['done'])->toBeTrue()
        ->and($steps['calificar']['done'])->toBeFalse();
});

it('lo que hizo otra persona no marca los pasos de quien empieza', function () {
    f4aDid(seedUser('U03'), 'Lead', 'crear');
    f4aNewAdvisor();

    expect($this->getJson('/api/v1/help/first-steps')->assertOk()->json('data.done'))->toBe(0);
});

it('cada rol ve sus propios pasos y la administración no tiene lista', function () {
    f4aNewAdvisor('operations');
    $operations = collect($this->getJson('/api/v1/help/first-steps')->assertOk()->json('data.steps'))->pluck('key')->all();

    f4aNewAdvisor('finance');
    $finance = collect($this->getJson('/api/v1/help/first-steps')->assertOk()->json('data.steps'))->pluck('key')->all();

    actingAsSeed('U01');
    $this->getJson('/api/v1/help/first-steps')->assertOk()->assertJsonPath('data', null);

    expect($operations)->toContain('asignar')->not->toContain('lead')
        ->and($finance)->toContain('pago')->not->toContain('asignar')
        ->and(count($operations))->toBeGreaterThanOrEqual(4)->toBeLessThanOrEqual(6)
        ->and(count($finance))->toBeGreaterThanOrEqual(4)->toBeLessThanOrEqual(6);
});

it('descartar la lista la quita para siempre y queda auditado', function () {
    $user = f4aNewAdvisor();

    $this->postJson('/api/v1/help/first-steps/dismiss')->assertOk();
    $this->getJson('/api/v1/help/first-steps')->assertOk()->assertJsonPath('data', null);
    $this->postJson('/api/v1/help/first-steps/dismiss')->assertOk();
    config(['first_steps.roles.sales' => ['lead', 'calificar', 'cotizar', 'enviar', 'convertir', 'pago']]);

    $this->getJson('/api/v1/help/first-steps')->assertOk()->assertJsonPath('data', null);
    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Primeros pasos')->where('action', 'descartar')->where('actor_id', $user->getKey())->count()))->toBe(1);
});

it('la lista desaparece al completarse y no vuelve aunque cambien los pasos', function () {
    $user = f4aNewAdvisor();

    foreach ([['Lead', 'crear'], ['Lead', 'calificar'], ['Cotización', 'crear'], ['Cotización', 'enviar'], ['Reserva', 'crear_desde_cotizacion']] as [$entity, $action]) {
        f4aDid($user, $entity, $action);
    }

    $this->getJson('/api/v1/help/first-steps')->assertOk()->assertJsonPath('data', null);
    config(['first_steps.roles.sales' => ['lead', 'calificar', 'cotizar', 'enviar', 'convertir', 'aplicar_cobro']]);

    $this->getJson('/api/v1/help/first-steps')->assertOk()->assertJsonPath('data', null);
    expect(withinTenant(tenantA(), fn () => DB::table('help_first_steps')->where('user_id', $user->getKey())->value('completed_at')))->not->toBeNull();
});
