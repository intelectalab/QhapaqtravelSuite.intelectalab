<?php

use App\Domain\Crm\Support\ClientDocument;
use App\Domain\Crm\Support\LeadDuplicates;
use App\Domain\Crm\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function fase1pPhoneLead(string $phone, array $extra = []): array
{
    return ['given_names' => 'Prueba', 'paternal_surname' => 'Teléfono', 'phone' => $phone, 'channel' => 'web', 'source' => 'formulario_web', 'interest' => 'paquete', 'destination' => 'Cusco', ...$extra];
}

it('normaliza a E.164 con +51 por defecto y respeta el código de país escrito', function () {
    expect(PhoneNumber::e164('987 654 321'))->toBe('+51987654321')
        ->and(PhoneNumber::e164('+51 987 654 321'))->toBe('+51987654321')
        ->and(PhoneNumber::e164('51987654321'))->toBe('+51987654321')
        ->and(PhoneNumber::e164('0051 987654321'))->toBe('+51987654321')
        ->and(PhoneNumber::e164('01 705 3300'))->toBe('+5117053300')
        ->and(PhoneNumber::e164('+56 9 8765 4321'))->toBe('+56987654321')
        ->and(PhoneNumber::e164('56987654321', international: true))->toBe('+56987654321')
        ->and(PhoneNumber::e164('+49 171 5550102'))->toBe('+491715550102')
        ->and(PhoneNumber::e164(''))->toBeNull()
        ->and(PhoneNumber::e164(null))->toBeNull()
        ->and(ClientDocument::phoneNorm('+51 987 000 111'))->toBe('+51987000111')
        ->and(LeadDuplicates::phoneNorm('987000111'))->toBe('+51987000111');
});

it('dos números de países distintos con los mismos nueve dígitos no son duplicados', function () {
    actingAsSeed('U01');
    $digits = '9'.random_int(10000000, 99999999);

    $peru = $this->postJson('/api/v1/crm/leads', fase1pPhoneLead("+51 {$digits}"))->assertCreated()->json('data.code');
    $chile = $this->postJson('/api/v1/crm/leads', fase1pPhoneLead("+56 {$digits}"))->assertCreated()->json('data.code');

    expect(rowOf('crm_leads', $peru)->phone_norm)->toBe("+51{$digits}")
        ->and(rowOf('crm_leads', $chile)->phone_norm)->toBe("+56{$digits}")
        ->and(collect(withinTenant(tenantA(), fn () => app(LeadDuplicates::class)->find(null, "+56 {$digits}")))->pluck('code')->all())->toBe([$chile]);
});

it('dentro de Perú la detección de duplicados sigue igual aunque se escriba con o sin prefijo', function () {
    actingAsSeed('U01');
    $digits = '9'.random_int(10000000, 99999999);
    $first = $this->postJson('/api/v1/crm/leads', fase1pPhoneLead(substr($digits, 0, 3).' '.substr($digits, 3, 3).' '.substr($digits, 6)))->assertCreated()->json('data.code');

    $conflict = $this->postJson('/api/v1/crm/leads', fase1pPhoneLead("+51{$digits}"));
    expect($conflict)->toBeApiError(409, 'CRM-BR-04')
        ->and(collect($conflict->json('error.details.matches') ?? $conflict->json('details.matches') ?? [])->pluck('code')->all())->toContain($first);
});

it('el cliente guarda el teléfono en E.164 y avisa de otro cliente con el mismo número', function () {
    actingAsSeed('U01');
    $digits = '9'.random_int(10000000, 99999999);
    $base = ['kind' => 'persona', 'doc_type' => 'DNI', 'country' => 'Perú', 'given_names' => 'Prueba', 'paternal_surname' => 'Teléfono'];

    $code = $this->postJson('/api/v1/crm/clients', [...$base, 'doc_number' => (string) random_int(40000000, 49999999), 'phone' => $digits])->assertCreated()->json('data.code');
    expect(rowOf('crm_clients', $code)->phone_norm)->toBe("+51{$digits}");

    expect($this->postJson('/api/v1/crm/clients', [...$base, 'doc_number' => (string) random_int(40000000, 49999999), 'phone' => "+51 {$digits}"]))->toBeApiError(409, 'CRM-BR-17');
    $this->postJson('/api/v1/crm/clients', [...$base, 'doc_number' => (string) random_int(40000000, 49999999), 'phone' => "+57 {$digits}", 'email' => 'col.'.Str::lower(Str::random(8)).'@prueba.pe'])->assertCreated();
});

it('los teléfonos ya cargados quedaron en E.164', function () {
    $legacy = withinTenant(tenantA(), fn () => DB::table('crm_clients')->whereNotNull('phone_norm')->where('phone_norm', 'not like', '+%')->count()
        + DB::table('crm_leads')->whereNotNull('phone_norm')->where('phone_norm', 'not like', '+%')->count());
    $sample = withinTenant(tenantA(), fn () => DB::table('crm_clients')->where('phone', '999 102 334')->value('phone_norm'));

    expect($legacy)->toBe(0)->and($sample)->toBe('+51999102334');
});
