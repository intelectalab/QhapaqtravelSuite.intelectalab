<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Platform\Support\ProductName;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class LandingChatKnowledge
{
    public const CACHE_KEY = 'landing:chat:knowledge';

    private const TTL_SECONDS = 600;

    private const PRODUCT = [
        'que_es' => '{producto} es un software de gestión para agencias de viaje y operadores turísticos del Perú: consultas, cotizaciones, reservas, operación y cobranza en un solo sistema, con permisos por rol y auditoría.',
        'rutas_libres' => 'Rutas Libres es la vitrina pública de free tours: agencias y guías publican sus free tours sin costo. Una agencia que ya publica en Rutas Libres se suscribe a un plan sin crear otra cuenta y conserva sus tours, reservas y reseñas.',
        'alta' => 'El alta se hace en línea desde la página de planes. Para usar {producto} la agencia necesita un RUC activo; la factura de la suscripción se emite a ese RUC.',
        'seguridad' => 'Cada agencia trabaja en su propio espacio, aislado en la base de datos, con verificación en dos pasos y auditoría de cada cambio importante.',
    ];

    private const PAGES = [
        ['ruta' => '/software/modulos', 'contenido' => 'Módulos del sistema agrupados por área de trabajo.'],
        ['ruta' => '/software/planes', 'contenido' => 'Planes, precios en soles, comparativo de funciones y adicionales.'],
        ['ruta' => '/software/contacto', 'contenido' => 'Solicitar una demo o hablar con ventas.'],
        ['ruta' => '/software/blog', 'contenido' => 'Guías de ventas, SUNAT, operación, SEO e IA para agencias.'],
    ];

    private const LEGAL = [
        LandingLegalTexts::TERMS => 'Términos del servicio de {producto}',
        LandingLegalTexts::PRIVACY => 'Política de privacidad según la Ley 29733',
    ];

    public function __construct(private readonly LandingPlans $plans, private readonly LandingBlog $blog, private readonly LandingLegalTexts $legal) {}

    public function get(): array
    {
        return Cache::remember(self::CACHE_KEY, self::TTL_SECONDS, fn (): array => $this->build());
    }

    public function build(): array
    {
        $catalog = $this->plans->catalog();
        $plans = collect($catalog['plans']);
        $names = $plans->pluck('name', 'code');

        return [
            'producto' => array_map(ProductName::text(...), self::PRODUCT),
            'moneda' => 'Precios en soles (PEN), sin IGV. IGV '.rtrim(rtrim(number_format((float) $catalog['igv_pct'], 2, '.', ''), '0'), '.').' %.',
            'prueba' => ['dias' => (int) $catalog['trial']['days'], 'requiere_tarjeta' => (bool) $catalog['trial']['card_required']],
            'pago_anual' => 'El pago anual cubre 12 meses y se pagan '.(int) SignupQuote::ANNUAL_MONTHS_PAID.'.',
            'planes' => $plans->map(fn (array $plan): array => [
                'nombre' => $plan['name'],
                'precio_mensual' => $plan['price_month'],
                'precio_anual' => $plan['price_year'],
                'dias_de_prueba' => $plan['trial_days'],
                'soporte' => $plan['support_level'],
                'alta_en_linea' => (bool) $plan['self_service'],
                'limites' => collect($plan['limits'])->map(fn ($value) => $value ?? 'sin límite')->all(),
                'novedades_frente_al_anterior' => $plan['highlights'],
            ])->values()->all(),
            'funciones' => collect($catalog['features'])->map(fn (array $group): array => [
                'grupo' => $group['group'],
                'funciones' => collect($group['items'])->map(fn (array $item): array => [
                    'nombre' => $item['label'],
                    'planes' => collect($item['values'])->filter()->map(fn ($value, string $code): string => $names[$code].($value === 'incluido' || $value === true ? '' : ': '.(is_scalar($value) ? (string) $value : json_encode($value))))->values()->all(),
                ])->values()->all(),
            ])->values()->all(),
            'adicionales' => collect($catalog['addons'])->map(fn (array $addon): array => [
                'nombre' => $addon['label'],
                'por_plan' => collect($addon['plans'])->map(fn (array $offer, string $code): string => $names[$code].': '.match ($offer['status']) {
                    'included' => 'incluido',
                    'available' => $offer['price'] !== null ? 'S/ '.number_format((float) $offer['price'], 2).' al mes' : 'disponible',
                    default => 'no disponible',
                })->values()->all(),
            ])->values()->all(),
            'reglas_de_reserva' => collect($catalog['rules'])->map(fn (array $group): array => ['grupo' => $group['group'], 'reglas' => collect($group['rules'])->map(fn (array $rule): string => $rule['name'].($rule['from'] ? ' (desde '.$rule['from'].')' : ''))->values()->all()])->values()->all(),
            'articulos_del_blog' => collect($this->blog->list(['site' => LandingBlog::SITE])['items'])->take(12)->map(fn (array $post): array => ['titulo' => $post['title'], 'resumen' => $post['excerpt'], 'ruta' => $post['href']])->values()->all(),
            'preguntas_frecuentes' => $this->faq(),
            'paginas' => array_map(fn (array $page): array => [...$page, 'contenido' => ProductName::text($page['contenido'])], [...self::PAGES, ...$this->legalPages()]),
        ];
    }

    private function legalPages(): array
    {
        $status = $this->legal->status();

        return array_map(fn (string $document, string $text): array => ['ruta' => "/software/legal/{$document}", 'contenido' => $text.($status[$document]['provisional'] ? ' (versión provisional).' : " (versión {$status[$document]['version']}).")], array_keys(self::LEGAL), self::LEGAL);
    }

    private function faq(): array
    {
        return DB::connection('pgsql_platform')->table('platform_blog_posts')->where('site', LandingBlog::SITE)->where('status', 'publicado')->orderByDesc('published_at')->limit(12)->pluck('faq')
            ->flatMap(fn ($faq): array => array_values(array_filter((array) json_decode((string) $faq, true), fn ($item): bool => is_array($item) && filled($item['q'] ?? null) && filled($item['a'] ?? null))))
            ->take(40)->map(fn (array $item): array => ['pregunta' => (string) $item['q'], 'respuesta' => (string) $item['a']])->values()->all();
    }
}
