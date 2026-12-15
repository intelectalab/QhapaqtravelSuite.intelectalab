<?php

use App\Domain\Landing\Support\LandingChatSettings;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Platform\Support\ProductName;
use Illuminate\Support\Facades\DB;

it('la consola lee la configuración de Kipu apagada por defecto', function () {
    actingAsPlatform();

    $data = $this->getJson('/api/v1/platform/landing/chat')->assertOk()->json('data');

    expect($data)->toMatchArray(['enabled' => false, 'status' => 'apagado', 'ai_ready' => true, 'max_messages' => 12, 'per_ip_hour' => 40, 'whatsapp' => null, 'sales_email' => null, 'retention_days' => 90])
        ->and($data['welcome'])->toBe(ProductName::text(LandingChatSettings::DEFAULTS['welcome']))->and($data['welcome'])->toContain('KipuControl');
});

it('la consola enciende a Kipu, guarda sus límites y audita cada cambio', function () {
    actingAsPlatform();
    $body = ['enabled' => true, 'welcome' => 'Hola, soy Kipu. ¿Qué quieres saber de KipuControl?', 'max_messages' => 8, 'per_ip_hour' => 30, 'whatsapp' => '+51 987 654 321', 'sales_email' => 'Ventas@KipuControl.com', 'retention_days' => 120];

    $data = $this->putJson('/api/v1/platform/landing/chat', $body)->assertOk()->json('data');

    expect($data)->toMatchArray(['enabled' => true, 'status' => 'activo', 'max_messages' => 8, 'per_ip_hour' => 30, 'whatsapp' => '51987654321', 'sales_email' => 'ventas@kipucontrol.com', 'retention_days' => 120])
        ->and(PlatformSettings::read(LandingChatSettings::KEY)['welcome'])->toBe($body['welcome']);

    $audit = DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity', 'Chatbot de la landing')->pluck('after_value', 'entity_id');
    expect($audit['Chatbot encendido'])->toBe('encendido')
        ->and($audit['Preguntas por conversación'])->toBe('8')
        ->and($audit['WhatsApp del equipo comercial'])->toBe('51987654321')
        ->and($audit['Días que se guardan las conversaciones'])->toBe('120');

    expect($this->putJson('/api/v1/platform/landing/chat', $body))->toBeApiError(422, 'CFG-BR-01');
    $this->getJson('/api/v1/public/landing/chat')->assertOk()->assertJsonPath('data.available', true)->assertJsonPath('data.welcome', $body['welcome'])->assertJsonPath('data.max_messages', 8);
});

it('valida la configuración de Kipu y no lo enciende sin la IA lista', function () {
    actingAsPlatform();
    $valid = ['enabled' => false, 'welcome' => 'Hola, soy Kipu.', 'max_messages' => 12, 'per_ip_hour' => 40];

    $this->putJson('/api/v1/platform/landing/chat', [...$valid, 'max_messages' => 100])->assertStatus(422)->assertJsonValidationErrors('max_messages');
    $this->putJson('/api/v1/platform/landing/chat', [...$valid, 'welcome' => 'Hola'])->assertStatus(422)->assertJsonValidationErrors('welcome');
    $this->putJson('/api/v1/platform/landing/chat', [...$valid, 'whatsapp' => 'llámame'])->assertStatus(422)->assertJsonValidationErrors('whatsapp');
    $this->putJson('/api/v1/platform/landing/chat', [...$valid, 'retention_days' => 7])->assertStatus(422)->assertJsonValidationErrors('retention_days');
    $this->putJson('/api/v1/platform/landing/chat', [...$valid, 'sales_email' => 'ventas'])->assertStatus(422)->assertJsonValidationErrors('sales_email');

    config(['integrations.drivers.landing_chat' => 'openai']);
    expect($this->putJson('/api/v1/platform/landing/chat', [...$valid, 'enabled' => true]))->toBeApiError(422, 'CFG-CHAT-01');
    expect(PlatformSettings::read(LandingChatSettings::KEY))->toBe([]);
});
