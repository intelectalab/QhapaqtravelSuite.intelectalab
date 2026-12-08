<?php

declare(strict_types=1);

use App\Domain\Iam\Models\Role;
use App\Domain\Shared\Sequences\DefaultSequences;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('tenant_backups queda aislada por RLS', function () {
    $codeA = 'RSP-T'.Str::upper(Str::random(6));
    $codeB = 'RSP-T'.Str::upper(Str::random(6));

    withinTenant(tenantA(), fn () => DB::table('tenant_backups')->insert(['code' => $codeA, 'trigger' => 'manual', 'status' => 'en_cola']));
    withinTenant(tenantB(), fn () => DB::table('tenant_backups')->insert(['code' => $codeB, 'trigger' => 'manual', 'status' => 'en_cola']));

    $visible = withinTenant(tenantA(), fn () => DB::table('tenant_backups')->whereIn('code', [$codeA, $codeB])->pluck('code')->all());

    expect($visible)->toBe([$codeA]);
});

it('platform_backups solo la usa la conexión de plataforma', function () {
    $id = DB::connection('pgsql_platform')->table('platform_backups')->insertGetId(['kind' => 'diaria', 'status' => 'procesando', 'remote_status' => 'sin_destino']);

    expect(DB::connection('pgsql_platform')->table('platform_backups')->where('id', $id)->exists())->toBeTrue()
        ->and(fn () => withinTenant(tenantA(), fn () => DB::table('platform_backups')->count()))->toThrow(QueryException::class);
});

it('Tenant Admin tiene admin.backups.manage y Ventas no', function () {
    expect(withinTenant(tenantA(), fn () => Role::query()->where('name', 'tenant_admin')->first()->hasPermissionTo('admin.backups.manage')))->toBeTrue()
        ->and(withinTenant(tenantA(), fn () => Role::query()->where('name', 'sales')->first()->hasPermissionTo('admin.backups.manage')))->toBeFalse();
});

it('la serie RSP está registrada para los respaldos de la agencia', function () {
    expect(DefaultSequences::SERIES['tenant_backup'] ?? [])
        ->toMatchArray(['prefix' => 'RSP-', 'table' => 'tenant_backups']);
});
