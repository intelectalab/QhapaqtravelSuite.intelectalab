<?php

declare(strict_types=1);

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Actions\UpdateSettings;
use App\Domain\Admin\Support\Branding;
use App\Domain\Admin\Support\SettingsCatalog;
use App\Domain\Admin\Support\SettingsDirectory;
use App\Domain\B2bPortal\Support\B2bRuleDisclosure;
use App\Domain\Booking\Support\ConversionStatus;
use App\Domain\Catalog\Support\PricingPolicy;
use App\Domain\Catalog\Support\SitePhotoRule;
use App\Domain\Crm\Support\ClientLocale;
use App\Domain\Finance\Support\CreditNoteDefaults;
use App\Domain\Finance\Support\DebitNoteSettings;
use App\Domain\Growth\Marketplace\MarketplaceAgencySettings;
use App\Domain\Iam\Models\User;
use App\Domain\Operations\Support\OperationsSettings;
use App\Domain\Quotes\Support\ThirdPartyPricing;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SettingsController
{
    public function index(Request $request, SettingsDirectory $directory): JsonResponse
    {
        return response()->json(['data' => $directory->overview($this->user($request))]);
    }

    public function update(Request $request, string $section, UpdateSettings $update): JsonResponse
    {
        [$rules, $messages] = $this->rules($section);
        $data = $request->validate($rules, $messages);

        if ($section === 'channels') {
            $data = collect(SettingsCatalog::CHANNELS)->keys()->mapWithKeys(fn (string $key): array => [$key => $request->boolean($key)])->all();
        }

        if ($section === 'currency') {
            $data['price_with_tax'] = $request->boolean('price_with_tax');
            $data['charge_multi_currency'] = $request->boolean('charge_multi_currency');

            if ($request->has('foreign_zero_tax')) {
                $data['foreign_zero_tax'] = $request->boolean('foreign_zero_tax');
            }
        }

        $expected = $request->input('lock_version');
        $result = $update->section($section, $data, $this->user($request), is_numeric($expected) ? (int) $expected : null);

        $version = $section === 'agency' ? null : DB::table('sys_settings')->where('section', $section)->value('lock_version');

        return response()->json(['data' => ['section' => $section, 'changed' => $result['changed'], 'lock_version' => $version === null ? null : (int) $version], 'meta' => ['warnings' => $result['warnings']]]);
    }

    public function sequences(Request $request, SettingsDirectory $directory): JsonResponse
    {
        return response()->json($directory->sequencePage($request));
    }

    public function storeSequence(Request $request, UpdateSettings $update, SettingsDirectory $directory): JsonResponse
    {
        $data = $request->validate([
            'doc_type' => ['required', 'string', 'max:40'],
            'label' => ['nullable', 'string', 'max:60'],
            'series' => ['nullable', 'string', 'max:10'],
            ...$this->sequenceRules(''),
            'pad_width' => ['nullable', 'integer', 'between:3,10'],
            'year_reset' => ['nullable', 'boolean'],
        ], [...$this->sequenceMessages(''), 'doc_type.*' => 'Elige el tipo de documento.', 'pad_width.*' => 'Los dígitos van de 3 a 10.']);

        return response()->json(['data' => $directory->sequenceById($update->createSequence($data))], 201);
    }

    public function updateSequences(Request $request, UpdateSettings $update, SettingsDirectory $directory): JsonResponse
    {
        $batch = $request->has('sequences') ? 'sequences.*.' : (array_is_list($request->all()) && $request->all() !== [] ? '*.' : '');
        $data = $request->validate([
            ...($batch === 'sequences.*.' ? ['sequences' => ['required', 'array', 'min:1', 'max:30']] : []),
            $batch.'doc_type' => ['required', 'string', 'max:40'],
            $batch.'series' => ['nullable', 'string', 'max:10'],
            ...$this->sequenceRules($batch),
        ], [...$this->sequenceMessages($batch), $batch.'doc_type.*' => 'Indica la serie que cambias.']);
        $items = match ($batch) {
            'sequences.*.' => $data['sequences'],
            '*.' => $data,
            default => [$data],
        };
        $changed = $update->sequences($items);
        $rows = DB::table('sys_sequences')->whereIn('doc_type', $changed)->orderBy('label')->get()->map(fn (object $row): array => SettingsDirectory::sequence($row))->values();

        return response()->json(['data' => $batch === '' ? $rows->first() : $rows, 'meta' => ['changed' => $changed]]);
    }

    public function fxRates(Request $request, SettingsDirectory $directory): JsonResponse
    {
        return response()->json($directory->fxPage($request));
    }

    private function sequenceRules(string $prefix): array
    {
        return [
            $prefix.'prefix' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9-]*$/'],
            $prefix.'next_number' => [$prefix === '' ? 'nullable' : 'required', 'integer', 'min:1', 'max:999999999'],
        ];
    }

    private function sequenceMessages(string $prefix): array
    {
        return [
            $prefix.'prefix.required' => 'El prefijo no puede quedar vacío (CFG-BR-07).',
            $prefix.'prefix.regex' => 'Usa letras mayúsculas, números y guiones.',
            $prefix.'prefix.*' => 'Revisa el prefijo.',
            $prefix.'next_number.*' => 'El próximo número debe ser un entero positivo.',
        ];
    }

    public function branding(Request $request, Branding $branding): JsonResponse
    {
        return response()->json(['data' => $branding->overview($this->user($request))]);
    }

    public function saveBranding(Request $request, Branding $branding): JsonResponse
    {
        $hex = ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $data = $request->validate([
            'brand' => $hex,
            'accent' => $hex,
            'menu' => $hex,
            'tile_variant' => ['required', 'in:'.implode(',', array_keys(Branding::VARIANTS))],
        ], [
            'brand.*' => 'El color principal debe tener el formato #RRGGBB.',
            'accent.*' => 'El color de acento debe tener el formato #RRGGBB.',
            'menu.*' => 'El color del menú debe tener el formato #RRGGBB.',
            'tile_variant.*' => 'Elige un diseño de tarjeta.',
        ]);
        $data = array_map(fn (string $value): string => str_starts_with($value, '#') ? strtolower($value) : $value, $data);

        return response()->json(['data' => ['changed' => $branding->save($data)]]);
    }

    public function resetBranding(Request $request, Branding $branding): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], ['reason.*' => 'Cuéntanos por qué restableces la apariencia.']);
        $branding->reset($data['reason']);

        return response()->json(['data' => ['reset' => true]]);
    }

    private function rules(string $section): array
    {
        return match ($section) {
            'agency' => [[
                'commercial_name' => ['sometimes', 'required', 'string', 'max:120'],
                'logo_initials' => ['sometimes', 'required', 'string', 'max:3', 'regex:/^[A-Za-zÁÉÍÓÚÑáéíóúñ]{1,3}$/u'],
                'timezone' => ['sometimes', 'required', 'in:'.implode(',', SettingsCatalog::TIMEZONES)],
                'fiscal_address' => ['sometimes', 'required', 'string', 'max:250'],
                'legal_rep' => ['nullable', 'string', 'max:150'],
                'legal_name' => ['prohibited'],
                'ruc' => ['prohibited'],
                'country' => ['prohibited'],
            ], [
                'commercial_name.*' => 'El nombre comercial es obligatorio (CFG-BR-02).',
                'logo_initials.*' => 'Las iniciales del logo son obligatorias: hasta 3 letras (CFG-BR-02).',
                'timezone.*' => 'Elige una zona horaria de la lista.',
                'fiscal_address.*' => 'El domicilio fiscal es obligatorio.',
                'legal_name.prohibited' => 'La razón social la cambia la plataforma, porque requiere validación (CFG-BR-03).',
                'ruc.prohibited' => 'El RUC requiere validación de la plataforma (CFG-BR-03).',
                'country.prohibited' => 'El país requiere validación de la plataforma (CFG-BR-03).',
            ]],
            'general' => [[
                'email' => ['required', 'email', 'max:190'],
                'phone' => ['nullable', 'string', 'max:30'],
                'emergency_phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^\+?[\d\s().-]*$/', 'regex:/^\D*(\d\D*){7,15}$/'],
                'web' => ['nullable', 'string', 'max:190'],
                'address' => ['required', 'string', 'max:250'],
                'legal_rep' => ['nullable', 'string', 'max:150'],
                'mincetur_registry' => ['nullable', 'string', 'max:120'],
                'lang' => ['required', 'in:'.implode(',', array_keys(SettingsCatalog::LANGS))],
                'client_locale' => ['sometimes', 'required', 'in:'.implode(',', array_keys(ClientLocale::MODES))],
                'date_format' => ['required', 'in:'.implode(',', array_keys(SettingsCatalog::DATE_FORMATS))],
                'main_sede_id' => ['required', 'uuid', 'exists:iam_sedes,id'],
            ], [
                'email.*' => 'Escribe un correo válido.',
                'emergency_phone.*' => 'Escribe el teléfono de emergencias con 7 a 15 dígitos, por ejemplo +51 987 654 321.',
                'address.*' => 'El domicilio es obligatorio.',
                'lang.*' => 'Elige un idioma.',
                'client_locale.*' => 'Elige el idioma del portal y de los correos al cliente.',
                'date_format.*' => 'Elige un formato de fecha.',
                'main_sede_id.*' => 'Elige una sede activa como principal.',
            ]],
            'currency' => [[
                'base_currency' => ['required', 'in:PEN,USD'],
                'alt_currency' => ['required', 'in:'.implode(',', array_keys(SettingsCatalog::ALT_CURRENCIES))],
                'tax_pct' => ['required', 'integer', 'between:0,30'],
                'fx_source' => ['required', 'in:'.implode(',', SettingsCatalog::FX_SOURCES)],
                'rounding' => ['required', 'in:'.implode(',', array_keys(SettingsCatalog::ROUNDING))],
                'round_mode' => ['required', 'in:'.implode(',', array_keys(SettingsCatalog::ROUND_MODES))],
                'invoice_void_days' => ['sometimes', 'required', 'integer', 'between:1,30'],
                'cancel_note_total_reason' => ['sometimes', 'required', 'in:'.implode(',', CreditNoteDefaults::TOTAL_REASONS)],
                'cancel_note_partial_reason' => ['sometimes', 'required', 'in:'.implode(',', CreditNoteDefaults::PARTIAL_REASONS)],
                'cancel_note_unaccepted' => ['sometimes', 'required', 'in:'.implode(',', CreditNoteDefaults::UNACCEPTED)],
                'debit_note_series_invoice' => DebitNoteSettings::seriesRules('F'),
                'debit_note_series_receipt' => DebitNoteSettings::seriesRules('B'),
                'debit_note_reasons' => ['sometimes', 'required', 'array', 'min:1'],
                'debit_note_reasons.*' => ['required', 'in:'.implode(',', array_keys(DebitNoteSettings::CATALOG))],
                'debit_note_receivable' => ['sometimes', 'boolean'],
            ], [
                'debit_note_series_invoice.regex' => 'La serie de notas de débito de facturas empieza con F y tiene 4 caracteres, por ejemplo FD01.',
                'debit_note_series_receipt.regex' => 'La serie de notas de débito de boletas empieza con B y tiene 4 caracteres, por ejemplo BD01.',
                'debit_note_reasons.*' => 'Elige al menos un motivo de nota de débito del catálogo 10 de SUNAT.',
                'debit_note_receivable.*' => 'Indica si la nota de débito crea una cuenta por cobrar.',
                'cancel_note_total_reason.*' => 'Elige el motivo de la nota de crédito por cancelación total: 01 o 06.',
                'cancel_note_partial_reason.*' => 'Elige el motivo de la nota de crédito por cancelación parcial: 09 o 07.',
                'cancel_note_unaccepted.*' => 'Elige qué pasa si el comprobante aún no está aceptado por el OSE.',
                'base_currency.*' => 'Elige la moneda base.',
                'alt_currency.*' => 'Elige la moneda alterna.',
                'tax_pct.*' => 'El IGV debe estar entre 0 y 30 % (CFG-BR-04).',
                'fx_source.*' => 'Elige la fuente del tipo de cambio.',
                'rounding.*' => 'Elige el redondeo.',
                'round_mode.*' => 'Elige cómo redondear.',
                'invoice_void_days.*' => 'El plazo para dar de baja un comprobante va de 1 a 30 días.',
            ]],
            'policies' => [[
                'quote_validity_days' => ['required', 'integer', 'between:1,60'],
                'hold_minutes' => ['required', 'integer', 'between:5,1440'],
                'markup_pct' => ['required', 'integer', 'between:0,300'],
                'max_discount_pct' => ['required', 'integer', 'between:0,30'],
                'approval_margin_pct' => ['required', 'integer', 'between:0,80'],
                'discount_cap_pct' => ['required', 'integer', 'between:0,50', 'gte:max_discount_pct'],
                'advance_pct' => ['required', 'integer', 'between:0,100'],
                'balance_days_before' => ['required', 'integer', 'min:0', 'max:365'],
                'cancel_text' => ['required', 'string', 'max:1000'],
                'modify_text' => ['nullable', 'string', 'max:1000'],
                'noshow_text' => ['nullable', 'string', 'max:1000'],
                'refund_text' => ['nullable', 'string', 'max:1000'],
                'converted_status' => ['sometimes', 'required', 'in:'.implode(',', ConversionStatus::OPTIONS)],
                ThirdPartyPricing::MARKUP_KEY => ['sometimes', 'required', 'integer', 'between:0,'.ThirdPartyPricing::MAX_MARKUP],
                ThirdPartyPricing::PROVIDER_KEY => ['sometimes', 'nullable', 'uuid', 'exists:catalog_providers,id'],
            ], [
                'converted_status.*' => 'Elige el estado inicial de la reserva convertida.',
                ThirdPartyPricing::MARKUP_KEY.'.*' => 'El margen sobre la tarifa neta de terceros va de 0 a '.ThirdPartyPricing::MAX_MARKUP.' %.',
                ThirdPartyPricing::PROVIDER_KEY.'.*' => 'Elige un proveedor de tu catálogo.',
                'quote_validity_days.*' => 'La validez de la cotización va de 1 a 60 días (CFG-BR-09).',
                'hold_minutes.*' => 'El bloqueo de cupos va de 5 a 1 440 minutos (CFG-BR-09).',
                'markup_pct.*' => 'Revisa el margen sugerido.',
                'max_discount_pct.*' => 'El descuento máximo sin aprobación no puede superar el 30 % (CFG-BR-09).',
                'approval_margin_pct.*' => 'El margen mínimo sin aprobación va de 0 a 80 %.',
                'discount_cap_pct.*' => 'El tope de descuento con aprobación va de 0 a 50 % y no puede ser menor que el descuento sin aprobación.',
                'advance_pct.*' => 'El adelanto va de 0 a 100 %.',
                'balance_days_before.*' => 'Indica cuántos días antes vence el saldo.',
                'cancel_text.*' => 'La política de cancelación es obligatoria (CFG-BR-09).',
            ]],
            'operations' => [[
                'voucher_hours_before' => ['required', 'integer', 'min:0', 'max:720'],
                'assign_expiry_min' => ['required', 'integer', 'min:0', 'max:1440'],
                'checkin_tolerance_min' => ['required', 'integer', 'min:0', 'max:240'],
                'modify_min_hours' => ['required', 'integer', 'min:0', 'max:720'],
                'max_pax_per_guide' => ['required', 'integer', 'between:1,40'],
                'offline_sync_min' => ['required', 'integer', 'min:0', 'max:240'],
                'pay_reminder_days' => ['required', 'integer', 'min:0', 'max:60'],
                'trip_notice_hours' => ['required', 'integer', 'min:0', 'max:720'],
                'incident_escalate_min' => ['required', 'integer', 'min:0', 'max:1440'],
                'supplier_response_hours' => ['sometimes', 'required', 'integer', 'between:1,'.OperationsSettings::MAX_RESPONSE_HOURS],
                'noshow_notify_advisor' => ['sometimes', 'boolean'],
                'noshow_incident' => ['sometimes', 'boolean'],
                'rest_gap_mode' => ['sometimes', 'required', 'in:'.implode(',', OperationsSettings::REST_GAP_MODES)],
                'b2b_agreement_email' => ['sometimes', 'boolean'],
                'quote_offers_in_documents' => ['sometimes', 'boolean'],
                'portal_doc_notify' => ['sometimes', 'required', 'in:'.implode(',', OperationsSettings::PORTAL_DOC_NOTIFY)],
                'portal_doc_replace' => ['sometimes', 'boolean'],
                'qr_requires_in_progress' => ['sometimes', 'boolean'],
                'qr_offline' => ['sometimes', 'boolean'],
                'shared_auto_join' => ['sometimes', 'boolean'],
                'shared_split_language' => ['sometimes', 'boolean'],
                'docs_client_locale' => ['sometimes', 'boolean'],
                'shared_cutoff_hours' => ['sometimes', 'required', 'integer', 'between:0,'.OperationsSettings::MAX_SHARED_CUTOFF_HOURS],
                'schedule_warnings' => ['sometimes', 'boolean'],
                'schedule_default_min' => ['sometimes', 'required', 'integer', 'between:5,'.OperationsSettings::MAX_SCHEDULE_DEFAULT_MIN],
                'cash_advance_cap_pct' => ['sometimes', 'required', 'integer', 'between:0,'.OperationsSettings::MAX_CASH_ADVANCE_CAP_PCT],
                'b2b_white_label' => ['sometimes', 'boolean'],
                'cash_advance_in_profit' => ['sometimes', 'boolean'],
            ], [
                'cash_advance_in_profit.*' => 'Indica si los gastos rendidos de los viáticos entran al costo de la reserva.',
                'schedule_warnings.*' => 'Indica si se avisan los cruces de horario del itinerario.',
                'schedule_default_min.*' => 'La duración supuesta de un servicio va de 5 a '.OperationsSettings::MAX_SCHEDULE_DEFAULT_MIN.' minutos.',
                'cash_advance_cap_pct.*' => 'El tope del anticipo va de 0 a '.OperationsSettings::MAX_CASH_ADVANCE_CAP_PCT.' % del costo previsto.',
                'b2b_white_label.*' => 'Indica si las agencias aliadas descargan documentos con su marca.',
                'portal_doc_notify.*' => 'Elige a quién avisar cuando el cliente sube un documento.',
                'portal_doc_replace.*' => 'Indica si el cliente puede reemplazar un documento aprobado.',
                'qr_requires_in_progress.*' => 'Indica si el escáner QR exige el servicio en curso.',
                'qr_offline.*' => 'Indica si el escáner QR valida pases sin conexión.',
                'shared_auto_join.*' => 'Indica si las reservas compartidas se unen solas a su salida.',
                'shared_split_language.*' => 'Indica si el idioma separa las salidas compartidas.',
                'docs_client_locale.*' => 'Indica si el voucher y el itinerario salen en el idioma del cliente.',
                'shared_cutoff_hours.*' => 'La hora de corte de las salidas compartidas va de 0 a '.OperationsSettings::MAX_SHARED_CUTOFF_HOURS.' horas.',
                'max_pax_per_guide.*' => 'Los pasajeros por guía van de 1 a 40 (CFG-BR-10).',
                'supplier_response_hours.*' => 'El plazo de respuesta del proveedor va de 1 a '.OperationsSettings::MAX_RESPONSE_HOURS.' horas.',
                'rest_gap_mode.*' => 'Elige si la regla de las 6 horas bloquea o solo avisa.',
                'noshow_notify_advisor.*' => 'Indica si se avisa al asesor cuando un pasajero no se presenta.',
                'noshow_incident.*' => 'Indica si se abre una incidencia cuando un pasajero no se presenta.',                '*.required' => 'Completa todos los parámetros operativos (CFG-BR-10).',
                '*.*' => 'Los parámetros operativos son números enteros desde 0 (CFG-BR-10).',
            ]],
            'channels' => [[], []],
            'catalog' => [[
                'site_min_photos' => ['required', 'integer', 'between:0,'.SitePhotoRule::MAX_MINIMUM],
                B2bRuleDisclosure::KEY => ['sometimes', 'boolean'],
                'price_limits_mode' => ['sometimes', 'required', 'in:'.implode(',', PricingPolicy::LIMIT_MODES)],
                'b2b_net_follows_season' => ['sometimes', 'boolean'],
                'b2b_pvp_web_rules' => ['sometimes', 'boolean'],
                'quote_b2b_agency_rules' => ['sometimes', 'boolean'],
                MarketplaceAgencySettings::COMMISSION_KEY => ['sometimes', 'required', 'integer', 'between:0,40'],
                MarketplaceAgencySettings::CREDIT_DAYS_KEY => ['sometimes', 'required', 'integer', 'between:0,'.MarketplaceAgencySettings::MAX_CREDIT_DAYS],
            ], [
                MarketplaceAgencySettings::COMMISSION_KEY.'.*' => 'La comisión sugerida para el mercado entre agencias va de 0 % a 40 %.',
                MarketplaceAgencySettings::CREDIT_DAYS_KEY.'.*' => 'Los días de crédito del mercado entre agencias van de 0 a '.MarketplaceAgencySettings::MAX_CREDIT_DAYS.'.',
                'price_limits_mode.*' => 'Elige si el precio mínimo y máximo de las reglas de precio limitan la venta o solo el simulador.',
                'b2b_net_follows_season.*' => 'Indica si el neto de las agencias aliadas sigue la temporada.',
                'b2b_pvp_web_rules.*' => 'Indica si el precio sugerido de venta lleva las reglas del sitio web.',
                'quote_b2b_agency_rules.*' => 'Indica si la cotización para una agencia aliada usa las reglas del canal agencias.',
                B2bRuleDisclosure::KEY.'.*' => 'Indica si las agencias aliadas ven el nombre de la regla de precio.',
                'site_min_photos.*' => 'Las fotos mínimas para publicar en el sitio van de 0 a '.SitePhotoRule::MAX_MINIMUM.'.',
            ]],
            default => throw ApiException::notFound('La sección no existe.'),
        };
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
