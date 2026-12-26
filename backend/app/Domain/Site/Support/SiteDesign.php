<?php

declare(strict_types=1);

namespace App\Domain\Site\Support;

use Illuminate\Support\Carbon;

final class SiteDesign
{
    public const FONTS = ['moderna' => 'Moderna', 'clasica' => 'Clásica', 'redondeada' => 'Redondeada', 'editorial' => 'Editorial'];

    public const CORNERS = ['suaves' => 'Suaves', 'rectas' => 'Rectas', 'redondeadas' => 'Muy redondeadas'];

    public const STYLES = ['actual' => 'Actual', 'andes' => 'Andes Clásico'];

    public const COLOR_SOURCES = ['panel' => 'Los mismos del panel', 'propios' => 'Colores propios del sitio'];

    public const HERO_STYLES = ['noche' => 'Noche andina', 'color' => 'Color sólido', 'imagen' => 'Imagen propia'];

    public const HERO_ALIGN = ['izquierda' => 'A la izquierda', 'centro' => 'Centrado'];

    public const ANNOUNCEMENT_MODES = ['cms' => 'El banner publicado en Páginas del sitio', 'propio' => 'Un aviso propio', 'oculto' => 'Sin aviso'];

    public const PROMO_TONES = ['marca' => 'Color principal', 'acento' => 'Color de acento', 'menu' => 'Color oscuro'];

    public const SECTIONS = [
        'destinations' => 'Destinos',
        'featured' => 'Tours y paquetes destacados',
        'promos' => 'Banners promocionales',
        'offers' => 'Ofertas vigentes',
        'departures' => 'Salidas grupales',
        'reasons' => 'Por qué elegirnos',
        'reviews' => 'Opiniones',
        'newsletter' => 'Boletín',
    ];

    public const FREE_TYPES = [
        'texto_imagen' => 'Texto con imagen',
        'testimonios' => 'Testimonios',
        'llamada' => 'Llamada a la acción',
        'ubicacion' => 'Ubicación',
        'servicios' => 'Servicios',
        'colecciones' => 'Colección del catálogo',
        'horarios_hoy' => 'Salidas de hoy',
        'prensa' => 'Prensa',
        'clientes' => 'Clientes',
        'casos' => 'Casos de viaje',
        'mapa_rutas' => 'Mapa de la ruta',
    ];

    public const TITLE_REQUIRED = ['texto_imagen', 'llamada', 'ubicacion'];

    public const ITEM_LIMITS = ['testimonios' => 6, 'prensa' => 6, 'casos' => 6, 'clientes' => 12];

    public const IMAGE_SIDES = ['izquierda' => 'Imagen a la izquierda', 'derecha' => 'Imagen a la derecha'];

    public const MAX_FREE_SECTIONS = 6;

    public const MAX_TESTIMONIALS = 6;

    public const MAX_ITEMS = 12;

    public const FREE_LIMITS = ['title' => 90, 'body' => 600, 'cta_label' => 30, 'quote' => 280, 'name' => 60, 'origin' => 60, 'address' => 160, 'category' => 80];

    public const NAV_LINKS = [
        'destinations' => 'Destinos',
        'tours' => 'Tours',
        'packages' => 'Paquetes',
        'experiences' => 'Experiencias',
        'transfers' => 'Traslados',
        'offers' => 'Ofertas',
        'tailored' => 'Viajes a medida',
        'contact' => 'Contacto',
        'blog' => 'Blog',
        'about' => 'Nosotros',
        'adventures' => 'Aventuras',
    ];

    public const NAV_HIDDEN = ['blog', 'about', 'adventures'];

    public const PAGES = [
        'destinations' => 'Destinos',
        'tours' => 'Tours y excursiones',
        'packages' => 'Paquetes y circuitos',
        'experiences' => 'Experiencias',
        'transfers' => 'Traslados',
        'offers' => 'Ofertas',
        'tailored' => 'Viajes a medida',
        'search' => 'Buscar por fecha',
        'contact' => 'Contacto',
        'about' => 'Nosotros',
        'blog' => 'Blog',
        'adventures' => 'Aventuras de viajeros',
        'account' => 'Mi cuenta',
        'manage' => 'Gestionar mi reserva',
        'changes' => 'Cambios y reembolsos',
        'claims' => 'Libro de Reclamaciones',
    ];

    public const FOOTER_COLUMNS = ['explore' => 'Explorar', 'help' => 'Ayuda'];

    public const FOOTER_DEFAULTS = [
        'explore' => ['destinations', 'tours', 'packages', 'experiences', 'offers', 'tailored', 'search'],
        'help' => ['account', 'manage', 'changes', 'contact', 'about', 'blog', 'adventures', 'claims'],
    ];

    public const MAX_NAV_CUSTOM = 4;

    public const MAX_FOOTER_LINKS = 10;

    public const LINK_LABEL_MAX = 30;

    public const SOCIAL = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'whatsapp' => 'WhatsApp'];

    public const LOGO_SIZES = ['pequeno' => 'Pequeño', 'mediano' => 'Mediano', 'grande' => 'Grande'];

    public const CARD_RATIOS = ['panoramica' => 'Panorámica', 'horizontal' => 'Horizontal', 'cuadrada' => 'Cuadrada', 'vertical' => 'Vertical'];

    public const CARD_COLUMNS = ['3' => 'Tres por fila', '4' => 'Cuatro por fila'];

    public const CARD_ACTIONS = ['auto' => 'Según el estilo', 'salida' => 'Próxima salida', 'boton' => 'Botón para reservar', 'nada' => 'Solo el precio'];

    public const CARD_PLACEHOLDERS = ['ilustracion' => 'Ilustración de paisaje', 'color' => 'Color de la marca', 'logo' => 'Tu logo sobre color'];

    public const CARD_FIELDS = [
        'destination' => 'Destino sobre la foto',
        'category' => 'Categoría',
        'rating' => 'Estrellas y reseñas',
        'duration' => 'Duración',
        'modality' => 'Modalidad',
        'languages' => 'Idiomas',
        'list_price' => 'Precio antes de la oferta',
    ];

    public const MAX_CARD_TAGS = 3;

    public const FAVICON_MIN_PX = 48;

    public const LOCALES = ['es', 'en'];

    public const TEXTS = [
        'header.tagline' => 60,
        'header.quote' => 30,
        'header.links.destinations' => 30,
        'header.links.tours' => 30,
        'header.links.packages' => 30,
        'header.links.experiences' => 30,
        'header.links.transfers' => 30,
        'header.links.offers' => 30,
        'header.links.tailored' => 30,
        'header.links.contact' => 30,
        'header.links.blog' => 30,
        'header.links.about' => 30,
        'header.links.adventures' => 30,
        'home.heroTitle' => 90,
        'home.heroBody' => 240,
        'home.destinations.eyebrow' => 40,
        'home.destinations.title' => 90,
        'home.destinations.description' => 200,
        'home.destinations.more' => 40,
        'home.featured.eyebrow' => 40,
        'home.featured.title' => 90,
        'home.featured.description' => 200,
        'home.featured.more' => 40,
        'home.offers.eyebrow' => 40,
        'home.offers.title' => 90,
        'home.offers.description' => 200,
        'home.departures.eyebrow' => 40,
        'home.departures.title' => 90,
        'home.departures.description' => 200,
        'home.departures.more' => 40,
        'home.priceTitle' => 60,
        'home.priceText' => 200,
        'home.teamTitle' => 60,
        'home.teamText' => 200,
        'home.formalTitle' => 60,
        'home.formalText' => 200,
        'home.reviewsTitle' => 60,
        'home.reviewsText' => 200,
        'home.reviewsEmpty' => 200,
        'home.reviews.eyebrow' => 40,
        'home.reviews.title' => 90,
        'home.reviews.description' => 200,
        'newsletter.title' => 90,
        'newsletter.body' => 240,
        'footer.about' => 240,
        'footer.explore' => 40,
        'footer.help' => 40,
        'footer.contactTitle' => 40,
        'footer.exploreLinks.destinations' => 30,
        'footer.exploreLinks.tours' => 30,
        'footer.exploreLinks.packages' => 30,
        'footer.exploreLinks.experiences' => 30,
        'footer.exploreLinks.transfers' => 30,
        'footer.exploreLinks.offers' => 30,
        'footer.exploreLinks.tailored' => 30,
        'footer.exploreLinks.search' => 30,
        'footer.helpLinks.account' => 30,
        'footer.helpLinks.manage' => 30,
        'footer.helpLinks.changes' => 30,
        'footer.helpLinks.about' => 30,
        'footer.helpLinks.blog' => 30,
        'footer.helpLinks.adventures' => 30,
        'footer.helpLinks.contact' => 30,
        'footer.helpLinks.claims' => 30,
        'cards.perPerson' => 30,
        'cards.perVehicle' => 30,
        'cards.nextDeparture' => 30,
        'cards.daily' => 30,
        'cards.confirmation' => 30,
        'cards.noReviews' => 30,
        'cards.book' => 20,
        'contact.eyebrow' => 30,
        'contact.title' => 90,
        'contact.description' => 240,
        'contact.channels' => 40,
        'contact.reasons.cotizar' => 40,
        'contact.reasons.reserva' => 40,
        'contact.reasons.pagos' => 40,
        'contact.reasons.otro' => 40,
        'contact.form.send' => 30,
        'about.eyebrow' => 30,
        'about.title' => 90,
        'about.description' => 240,
        'about.offices' => 40,
        'about.company' => 40,
        'about.contact' => 40,
        'listing.catalogEyebrow' => 30,
        'listing.allCatalog' => 90,
        'listing.catalogDescription' => 240,
        'listing.kinds.tours.title' => 60,
        'listing.kinds.tours.description' => 200,
        'listing.kinds.paquetes.title' => 60,
        'listing.kinds.paquetes.description' => 200,
        'listing.kinds.experiencias.title' => 60,
        'listing.kinds.experiencias.description' => 200,
        'listing.kinds.traslados.title' => 60,
        'listing.kinds.traslados.description' => 200,
        'listing.emptyTitle' => 90,
        'listing.emptyBody' => 240,
        'destinations.eyebrow' => 30,
        'destinations.title' => 90,
        'destinations.description' => 240,
        'destinations.tailoredTitle' => 90,
        'destinations.tailoredBody' => 240,
        'destinations.noProducts' => 240,
        'offers.eyebrow' => 30,
        'offers.title' => 90,
        'offers.description' => 240,
        'offers.codesTitle' => 60,
        'offers.departuresTitle' => 60,
        'offers.empty' => 240,
        'blog.eyebrow' => 30,
        'blog.title' => 90,
        'blog.description' => 240,
        'blog.empty' => 200,
        'widget.eyebrow' => 30,
        'widget.catalogTitle' => 60,
        'widget.continue' => 30,
        'widget.handoffNote' => 200,
        'widget.reviewsTitle' => 60,
    ];

    public const MAX_PROMOS = 6;

    public const ANDES_INK = '#2a1e00';

    public const ANDES_MIN_CONTRAST = 4.5;

    private const LINK = '/^(\/[^\s]*|https:\/\/[^\s]+)$/u';

    private const CUSTOM_LINK = '/^propio-[a-z0-9]{1,24}$/';

    private const FREE_SECTION = '/^libre-[a-z0-9]{1,24}$/';

    public static function defaults(): array
    {
        return [
            'theme' => ['colors' => 'panel', 'brand' => '#e8a33d', 'accent' => '#26357a', 'menu' => '#141a33', 'font' => 'moderna', 'corners' => 'suaves', 'style' => 'actual'],
            'andes' => ['gold' => '#f2b33d', 'serif_titles' => true, 'mosaic' => true],
            'hero' => ['style' => 'noche', 'image_id' => null, 'overlay' => 45, 'align' => 'izquierda', 'show_search' => true, 'show_stats' => true],
            'sections' => array_map(fn (string $id): array => ['id' => $id, 'visible' => true], array_keys(self::SECTIONS)),
            'announcement' => ['mode' => 'cms', 'text' => '', 'link_label' => '', 'link_href' => ''],
            'promos' => [],
            'nav' => [
                'links' => array_map(fn (string $id): array => ['id' => $id, 'visible' => ! in_array($id, SiteNavDefaults::hidden(), true)], array_keys(self::NAV_LINKS)),
                'show_locale' => true,
                'show_theme' => true,
                'show_cart' => true,
                'show_quote' => true,
            ],
            'footer' => [
                'show_sedes' => true,
                'show_fx' => true,
                'social' => array_fill_keys(array_keys(self::SOCIAL), ''),
                'explore' => array_map(fn (string $id): array => ['id' => $id, 'visible' => true], self::FOOTER_DEFAULTS['explore']),
                'help' => array_map(fn (string $id): array => ['id' => $id, 'visible' => true], self::FOOTER_DEFAULTS['help']),
                'payments' => ['mode' => 'auto', 'methods' => []],
            ],
            'seo' => ['title' => '', 'description' => ''],
            'texts' => ['es' => (object) [], 'en' => (object) []],
            'brand' => ['logo_light' => null, 'logo_dark' => null, 'favicon' => null, 'logo_size' => 'mediano', 'show_name' => true],
            'cards' => [
                'ratio' => 'panoramica',
                'columns' => '4',
                'tags' => 2,
                'action' => 'auto',
                'placeholder' => 'ilustracion',
                'fields' => array_fill_keys(array_keys(self::CARD_FIELDS), true),
            ],
        ];
    }

    public static function rules(): array
    {
        $hex = ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $link = ['nullable', 'string', 'max:200', 'regex:'.self::LINK];
        $in = fn (array $options): string => 'in:'.implode(',', array_keys($options));

        $rules = [
            'design' => ['required', 'array'],
            'design.theme' => ['required', 'array'],
            'design.theme.colors' => ['required', $in(self::COLOR_SOURCES)],
            'design.theme.brand' => $hex,
            'design.theme.accent' => $hex,
            'design.theme.menu' => $hex,
            'design.theme.font' => ['required', $in(self::FONTS)],
            'design.theme.corners' => ['required', $in(self::CORNERS)],
            'design.theme.style' => ['sometimes', 'required', $in(self::STYLES)],
            'design.andes' => ['sometimes', 'array'],
            'design.andes.gold' => ['sometimes', 'required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'design.andes.serif_titles' => ['sometimes', 'required', 'boolean'],
            'design.andes.mosaic' => ['sometimes', 'required', 'boolean'],
            'design.hero' => ['required', 'array'],
            'design.hero.style' => ['required', $in(self::HERO_STYLES)],
            'design.hero.image_id' => ['nullable', 'uuid', 'required_if:design.hero.style,imagen'],
            'design.hero.overlay' => ['required', 'integer', 'between:0,85'],
            'design.hero.align' => ['required', $in(self::HERO_ALIGN)],
            'design.hero.show_search' => ['required', 'boolean'],
            'design.hero.show_stats' => ['required', 'boolean'],
            'design.sections' => ['required', 'array', 'min:'.count(self::SECTIONS), 'max:'.(count(self::SECTIONS) + self::MAX_FREE_SECTIONS)],
            'design.sections.*' => ['array'],
            'design.sections.*.id' => ['required', 'string', 'distinct', 'regex:/^('.implode('|', array_keys(self::SECTIONS)).'|libre-[a-z0-9]{1,24})$/'],
            'design.sections.*.visible' => ['required', 'boolean'],
            'design.sections.*.type' => ['sometimes', 'required', $in(self::FREE_TYPES)],
            'design.sections.*.image_id' => ['nullable', 'uuid'],
            'design.sections.*.image_side' => ['sometimes', 'required', $in(self::IMAGE_SIDES)],
            'design.sections.*.cta_href' => $link,
            'design.sections.*.tone' => ['sometimes', 'required', $in(self::PROMO_TONES)],
            'design.sections.*.items' => ['sometimes', 'array', 'max:'.self::MAX_ITEMS],
            'design.sections.*.items.*' => ['array'],
            'design.sections.*.items.*.name' => ['nullable', 'string', 'max:'.self::FREE_LIMITS['name']],
            'design.sections.*.items.*.href' => ['nullable', 'string', 'max:200', 'regex:/^https:\/\/[^\s]+$/u'],
            'design.sections.*.items.*.image_id' => ['nullable', 'uuid'],
            'design.sections.*.category' => ['nullable', 'string', 'max:'.self::FREE_LIMITS['category']],
            'design.sections.*.product' => ['nullable', 'string', 'max:160'],
            'design.sections.*.address' => ['nullable', 'string', 'max:'.self::FREE_LIMITS['address']],
            'design.sections.*.lat' => ['nullable', 'numeric', 'between:-90,90'],
            'design.sections.*.lng' => ['nullable', 'numeric', 'between:-180,180'],
            'design.announcement' => ['required', 'array'],
            'design.announcement.mode' => ['required', $in(self::ANNOUNCEMENT_MODES)],
            'design.announcement.text' => ['nullable', 'string', 'max:140', 'required_if:design.announcement.mode,propio'],
            'design.announcement.link_label' => ['nullable', 'string', 'max:40', 'required_with:design.announcement.link_href'],
            'design.announcement.link_href' => $link,
            'design.promos' => ['present', 'array', 'max:'.self::MAX_PROMOS],
            'design.promos.*.id' => ['required', 'string', 'max:40', 'distinct'],
            'design.promos.*.title' => ['required', 'string', 'max:80'],
            'design.promos.*.body' => ['nullable', 'string', 'max:200'],
            'design.promos.*.image_id' => ['nullable', 'uuid'],
            'design.promos.*.cta_label' => ['nullable', 'string', 'max:30', 'required_with:design.promos.*.cta_href'],
            'design.promos.*.cta_href' => $link,
            'design.promos.*.tone' => ['required', $in(self::PROMO_TONES)],
            'design.promos.*.starts_on' => ['nullable', 'date_format:Y-m-d'],
            'design.promos.*.ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:design.promos.*.starts_on'],
            'design.promos.*.visible' => ['required', 'boolean'],
            'design.nav' => ['required', 'array'],
            'design.nav.links' => ['required', 'array', 'max:'.(count(self::NAV_LINKS) + self::MAX_NAV_CUSTOM)],
            'design.nav.show_locale' => ['required', 'boolean'],
            'design.nav.show_theme' => ['required', 'boolean'],
            'design.nav.show_cart' => ['required', 'boolean'],
            'design.nav.show_quote' => ['required', 'boolean'],
            'design.footer' => ['required', 'array'],
            'design.footer.show_sedes' => ['required', 'boolean'],
            'design.footer.show_fx' => ['required', 'boolean'],
            'design.footer.social' => ['present', 'array'],
            'design.footer.explore' => ['sometimes', 'array', 'max:'.self::MAX_FOOTER_LINKS],
            'design.footer.help' => ['sometimes', 'array', 'max:'.self::MAX_FOOTER_LINKS],
            'design.footer.payments' => ['sometimes', 'array'],
            'design.footer.payments.mode' => ['sometimes', 'required', $in(SitePaymentMethods::MODES)],
            'design.footer.payments.methods' => ['sometimes', 'array'],
            'design.footer.payments.methods.*' => ['string', 'distinct', $in(CheckoutTerms::METHODS)],
            'design.seo' => ['required', 'array'],
            'design.seo.title' => ['nullable', 'string', 'max:70'],
            'design.seo.description' => ['nullable', 'string', 'max:160'],
            'design.texts' => ['present', 'array'],
            'design.brand' => ['sometimes', 'array'],
            'design.brand.logo_light' => ['nullable', 'uuid'],
            'design.brand.logo_dark' => ['nullable', 'uuid'],
            'design.brand.favicon' => ['nullable', 'uuid'],
            'design.brand.logo_size' => ['sometimes', 'required', $in(self::LOGO_SIZES)],
            'design.brand.show_name' => ['sometimes', 'required', 'boolean'],
            'design.cards' => ['sometimes', 'array'],
            'design.cards.ratio' => ['sometimes', 'required', $in(self::CARD_RATIOS)],
            'design.cards.columns' => ['sometimes', 'required', $in(self::CARD_COLUMNS)],
            'design.cards.tags' => ['sometimes', 'required', 'integer', 'between:0,'.self::MAX_CARD_TAGS],
            'design.cards.action' => ['sometimes', 'required', $in(self::CARD_ACTIONS)],
            'design.cards.placeholder' => ['sometimes', 'required', $in(self::CARD_PLACEHOLDERS)],
            'design.cards.fields' => ['sometimes', 'array'],
        ];

        foreach (array_keys(self::CARD_FIELDS) as $field) {
            $rules["design.cards.fields.{$field}"] = ['sometimes', 'required', 'boolean'];
        }

        foreach (['title' => 'design.sections.*.title', 'body' => 'design.sections.*.body', 'cta_label' => 'design.sections.*.cta_label', 'quote' => 'design.sections.*.items.*.quote', 'origin' => 'design.sections.*.items.*.origin'] as $field => $path) {
            $rules[$path] = ['sometimes', 'array'];

            foreach (self::LOCALES as $locale) {
                $rules["{$path}.{$locale}"] = ['nullable', 'string', 'max:'.self::FREE_LIMITS[$field]];
            }
        }

        foreach (['design.nav.links' => self::NAV_LINKS, 'design.footer.explore' => self::PAGES, 'design.footer.help' => self::PAGES] as $list => $pages) {
            $rules["{$list}.*"] = ['array'];
            $rules["{$list}.*.id"] = ['required', 'string', 'distinct', 'regex:/^('.implode('|', array_keys($pages)).'|propio-[a-z0-9]{1,24})$/'];
            $rules["{$list}.*.visible"] = ['required', 'boolean'];
            $rules["{$list}.*.label"] = ['sometimes', 'array'];
            $rules["{$list}.*.label.es"] = ['nullable', 'string', 'max:'.self::LINK_LABEL_MAX];
            $rules["{$list}.*.label.en"] = ['nullable', 'string', 'max:'.self::LINK_LABEL_MAX];
            $rules["{$list}.*.href"] = $link;
        }

        foreach (array_keys(self::SOCIAL) as $network) {
            $rules["design.footer.social.{$network}"] = ['nullable', 'string', 'max:200', 'regex:/^https:\/\/[^\s]+$/u'];
        }

        foreach (self::LOCALES as $locale) {
            $rules["design.texts.{$locale}"] = ['nullable', 'array'];
        }

        return $rules;
    }

    public static function messages(): array
    {
        return [
            'design.theme.*.regex' => 'Los colores deben tener el formato #RRGGBB.',
            'design.andes.gold.regex' => 'El color de la acción principal debe tener el formato #RRGGBB.',
            'design.hero.image_id.required_if' => 'Sube o elige la imagen de la portada.',
            'design.hero.overlay.*' => 'El oscurecido de la imagen va de 0 a 85 %.',
            'design.announcement.text.required_if' => 'Escribe el texto del aviso.',
            'design.announcement.text.max' => 'El aviso admite hasta 140 caracteres.',
            'design.announcement.link_label.required_with' => 'Ponle un texto al enlace del aviso.',
            'design.announcement.link_href.regex' => 'El enlace debe empezar con / (una página del sitio) o con https://.',
            'design.promos.max' => 'Puedes tener hasta '.self::MAX_PROMOS.' banners.',
            'design.promos.*.title.required' => 'Cada banner necesita un título.',
            'design.promos.*.title.max' => 'El título del banner admite hasta 80 caracteres.',
            'design.promos.*.body.max' => 'El texto del banner admite hasta 200 caracteres.',
            'design.promos.*.cta_label.required_with' => 'Ponle un texto al botón del banner.',
            'design.promos.*.cta_href.regex' => 'El enlace del banner debe empezar con / o con https://.',
            'design.promos.*.ends_on.after_or_equal' => 'El banner no puede terminar antes de empezar.',
            'design.footer.social.*.regex' => 'Las redes sociales deben ser enlaces https://.',
            'design.nav.links.max' => 'El menú admite hasta '.self::MAX_NAV_CUSTOM.' enlaces propios.',
            'design.footer.explore.max' => 'Cada columna del pie admite hasta '.self::MAX_FOOTER_LINKS.' enlaces.',
            'design.footer.help.max' => 'Cada columna del pie admite hasta '.self::MAX_FOOTER_LINKS.' enlaces.',
            'design.*.*.*.id.regex' => 'Ese enlace no existe en el sitio.',
            'design.*.*.*.id.distinct' => 'Ese enlace ya está en la lista.',
            'design.*.*.*.label.*.max' => 'El texto del enlace admite hasta '.self::LINK_LABEL_MAX.' caracteres.',
            'design.*.*.*.href.regex' => 'El enlace debe empezar con / (una página del sitio) o con https://.',
            'design.sections.min' => 'Envía todas las secciones de la portada.',
            'design.sections.max' => 'La portada admite hasta '.self::MAX_FREE_SECTIONS.' secciones libres.',
            'design.sections.*.id.regex' => 'Esa sección no existe en la portada.',
            'design.sections.*.id.distinct' => 'Esa sección ya está en la portada.',
            'design.sections.*.type.in' => 'Ese tipo de sección no existe.',
            'design.sections.*.image_id.uuid' => 'Elige una imagen de la galería.',
            'design.sections.*.cta_href.regex' => 'El enlace del botón debe empezar con / (una página del sitio) o con https://.',
            'design.sections.*.items.max' => 'Cada sección admite hasta '.self::MAX_ITEMS.' elementos.',
            'design.sections.*.items.*.href.*' => 'El enlace debe ser una dirección completa con https://.',
            'design.sections.*.items.*.image_id.uuid' => 'Elige una imagen de la galería.',
            'design.sections.*.category.max' => 'La categoría admite hasta '.self::FREE_LIMITS['category'].' caracteres.',
            'design.sections.*.product.*' => 'Elige un producto de tu catálogo.',
            'design.sections.*.title.*.max' => 'El título admite hasta '.self::FREE_LIMITS['title'].' caracteres.',
            'design.sections.*.body.*.max' => 'El texto admite hasta '.self::FREE_LIMITS['body'].' caracteres.',
            'design.sections.*.cta_label.*.max' => 'El texto del botón admite hasta '.self::FREE_LIMITS['cta_label'].' caracteres.',
            'design.sections.*.items.*.quote.*.max' => 'El testimonio admite hasta '.self::FREE_LIMITS['quote'].' caracteres.',
            'design.sections.*.items.*.name.max' => 'El nombre admite hasta '.self::FREE_LIMITS['name'].' caracteres.',
            'design.sections.*.items.*.origin.*.max' => 'El origen admite hasta '.self::FREE_LIMITS['origin'].' caracteres.',
            'design.sections.*.address.max' => 'La dirección admite hasta '.self::FREE_LIMITS['address'].' caracteres.',
            'design.sections.*.lat.*' => 'La latitud va de -90 a 90, con punto decimal.',
            'design.sections.*.lng.*' => 'La longitud va de -180 a 180, con punto decimal.',
            'design.seo.title.max' => 'El título para buscadores admite hasta 70 caracteres.',
            'design.seo.description.max' => 'La descripción para buscadores admite hasta 160 caracteres.',
            'design.brand.*.uuid' => 'Elige una imagen de la galería.',
            'design.cards.tags.*' => 'Las tarjetas muestran de 0 a '.self::MAX_CARD_TAGS.' etiquetas.',
        ];
    }

    public static function textErrors(array $texts): array
    {
        $errors = [];

        foreach ($texts as $locale => $values) {
            if (! in_array($locale, self::LOCALES, true)) {
                $errors["design.texts.{$locale}"] = ['Ese idioma no está disponible en el sitio.'];

                continue;
            }

            foreach ((array) $values as $key => $value) {
                if (! array_key_exists((string) $key, self::TEXTS)) {
                    $errors["design.texts.{$locale}.{$key}"] = ['Ese texto no se puede personalizar.'];
                } elseif (! is_string($value) && $value !== null) {
                    $errors["design.texts.{$locale}.{$key}"] = ['El texto debe ser una frase.'];
                } elseif (is_string($value) && mb_strlen($value) > self::TEXTS[$key]) {
                    $errors["design.texts.{$locale}.{$key}"] = ['Este texto admite hasta '.self::TEXTS[$key].' caracteres.'];
                }
            }
        }

        return $errors;
    }

    public static function linkErrors(array $design): array
    {
        $errors = [];
        $lists = ['nav.links' => $design['nav']['links'] ?? [], 'footer.explore' => $design['footer']['explore'] ?? [], 'footer.help' => $design['footer']['help'] ?? []];

        foreach ($lists as $path => $items) {
            $custom = 0;

            foreach ((array) $items as $index => $item) {
                $item = (array) $item;

                if (preg_match(self::CUSTOM_LINK, (string) ($item['id'] ?? '')) !== 1) {
                    continue;
                }

                $custom++;

                if (trim((string) (((array) ($item['label'] ?? []))['es'] ?? '')) === '') {
                    $errors["design.{$path}.{$index}.label.es"] = ['Escribe el texto del enlace.'];
                }

                if (trim((string) ($item['href'] ?? '')) === '') {
                    $errors["design.{$path}.{$index}.href"] = ['Escribe a dónde lleva el enlace.'];
                }
            }

            if ($path === 'nav.links' && $custom > self::MAX_NAV_CUSTOM) {
                $errors['design.nav.links'] = ['El menú admite hasta '.self::MAX_NAV_CUSTOM.' enlaces propios.'];
            }
        }

        return $errors;
    }

    public static function sectionErrors(array $design): array
    {
        $errors = [];
        $free = 0;

        foreach ((array) ($design['sections'] ?? []) as $index => $section) {
            $section = (array) $section;

            if (preg_match(self::FREE_SECTION, (string) ($section['id'] ?? '')) !== 1) {
                continue;
            }

            $free++;
            $type = (string) ($section['type'] ?? '');

            if (! array_key_exists($type, self::FREE_TYPES)) {
                $errors["design.sections.{$index}.type"] = ['Elige qué tipo de sección es.'];

                continue;
            }

            $limit = self::ITEM_LIMITS[$type] ?? null;

            if ($limit !== null && count((array) ($section['items'] ?? [])) > $limit) {
                $errors["design.sections.{$index}.items"] = ["Esta sección admite hasta {$limit} elementos."];
            }
        }

        if ($free > self::MAX_FREE_SECTIONS) {
            $errors['design.sections'] = ['La portada admite hasta '.self::MAX_FREE_SECTIONS.' secciones libres.'];
        }

        return $errors;
    }

    public static function sectionIssues(array $design, bool $onlyVisible = false): array
    {
        $errors = [];

        foreach ((array) ($design['sections'] ?? []) as $index => $section) {
            $section = (array) $section;
            $type = (string) ($section['type'] ?? '');

            if (preg_match(self::FREE_SECTION, (string) ($section['id'] ?? '')) !== 1 || ! array_key_exists($type, self::FREE_TYPES) || ($onlyVisible && ! (bool) ($section['visible'] ?? true))) {
                continue;
            }

            $at = "design.sections.{$index}";
            $filled = fn (mixed $value): bool => trim((string) $value) !== '';
            $spanish = fn (string $field): string => (string) (((array) ($section[$field] ?? []))['es'] ?? '');

            if (in_array($type, self::TITLE_REQUIRED, true) && ! $filled($spanish('title'))) {
                $errors["{$at}.title.es"] = ['Escribe el título de la sección.'];
            }

            if ($type === 'colecciones' && ! $filled($section['category'] ?? '')) {
                $errors["{$at}.category"] = ['Elige la categoría del catálogo que quieres mostrar.'];
            }

            if ($type === 'mapa_rutas' && ! $filled($section['product'] ?? '')) {
                $errors["{$at}.product"] = ['Elige el producto cuyo recorrido quieres mostrar.'];
            }

            if (isset(self::ITEM_LIMITS[$type]) && $type !== 'testimonios') {
                $items = (array) ($section['items'] ?? []);

                if ($items === []) {
                    $errors["{$at}.items"] = [$type === 'clientes' ? 'Agrega al menos un cliente.' : ($type === 'prensa' ? 'Agrega al menos una nota de prensa.' : 'Agrega al menos un caso.')];
                }

                foreach ($items as $position => $item) {
                    $item = (array) $item;

                    if (! $filled($item['name'] ?? '')) {
                        $errors["{$at}.items.{$position}.name"] = [$type === 'prensa' ? 'Escribe el nombre del medio.' : ($type === 'clientes' ? 'Escribe el nombre del cliente.' : 'Escribe quién viajó.')];
                    }

                    if ($type !== 'clientes' && ! $filled(((array) ($item['quote'] ?? []))['es'] ?? '')) {
                        $errors["{$at}.items.{$position}.quote.es"] = [$type === 'prensa' ? 'Escribe el titular o la frase de la nota.' : 'Cuenta en pocas líneas cómo fue el viaje.'];
                    }
                }
            }

            if ($type === 'texto_imagen') {
                if (! $filled($spanish('body'))) {
                    $errors["{$at}.body.es"] = ['Escribe el texto de la sección.'];
                }

                if (! $filled($section['image_id'] ?? '')) {
                    $errors["{$at}.image_id"] = ['Sube o elige la imagen de la sección.'];
                }
            }

            if (in_array($type, ['texto_imagen', 'llamada'], true)) {
                $label = $filled($spanish('cta_label'));
                $href = $filled($section['cta_href'] ?? '');

                if (($type === 'llamada' || $href) && ! $label) {
                    $errors["{$at}.cta_label.es"] = ['Ponle un texto al botón.'];
                }

                if (($type === 'llamada' || $label) && ! $href) {
                    $errors["{$at}.cta_href"] = ['Escribe a dónde lleva el botón.'];
                }
            }

            if ($type === 'testimonios') {
                $items = (array) ($section['items'] ?? []);

                if ($items === []) {
                    $errors["{$at}.items"] = ['Agrega al menos un testimonio.'];
                }

                foreach ($items as $position => $item) {
                    $item = (array) $item;

                    if (! $filled(((array) ($item['quote'] ?? []))['es'] ?? '')) {
                        $errors["{$at}.items.{$position}.quote.es"] = ['Escribe lo que dijo el viajero.'];
                    }

                    if (! $filled($item['name'] ?? '')) {
                        $errors["{$at}.items.{$position}.name"] = ['Escribe el nombre del viajero.'];
                    }
                }
            }

            if ($type === 'ubicacion') {
                if (! $filled($section['address'] ?? '')) {
                    $errors["{$at}.address"] = ['Escribe la dirección.'];
                }

                if ($filled($section['lat'] ?? '') !== $filled($section['lng'] ?? '')) {
                    $errors["{$at}.".($filled($section['lat'] ?? '') ? 'lng' : 'lat')] = ['Escribe la latitud y la longitud, o deja las dos vacías.'];
                }
            }
        }

        return $errors;
    }

    public static function withoutPrefix(array $errors): array
    {
        $result = [];

        foreach ($errors as $key => $messages) {
            $result[(string) preg_replace('/^design\./', '', (string) $key)] = (string) (((array) $messages)[0] ?? '');
        }

        return $result;
    }

    public static function andesErrors(array $andes): array
    {
        $gold = (string) ($andes['gold'] ?? '');

        if (preg_match('/^#[0-9a-fA-F]{6}$/', $gold) !== 1 || self::contrast($gold, self::ANDES_INK) >= self::ANDES_MIN_CONTRAST) {
            return [];
        }

        return ['design.andes.gold' => ['Ese color es muy oscuro para el texto del botón. Elige un tono más claro para que se lea bien.']];
    }

    public static function contrast(string $first, string $second): float
    {
        $light = max(self::luminance($first), self::luminance($second));
        $dark = min(self::luminance($first), self::luminance($second));

        return round(($light + 0.05) / ($dark + 0.05), 2);
    }

    public static function normalize(array $design): array
    {
        $defaults = self::defaults();
        $andes = [...$defaults['andes'], ...array_intersect_key((array) ($design['andes'] ?? []), $defaults['andes'])];
        $andes['gold'] = strtolower((string) $andes['gold']);
        $andes['serif_titles'] = (bool) $andes['serif_titles'];
        $andes['mosaic'] = (bool) $andes['mosaic'];
        $theme = [...$defaults['theme'], ...array_intersect_key((array) ($design['theme'] ?? []), $defaults['theme'])];

        foreach (['brand', 'accent', 'menu'] as $color) {
            $theme[$color] = strtolower((string) $theme[$color]);
        }

        $hero = [...$defaults['hero'], ...array_intersect_key((array) ($design['hero'] ?? []), $defaults['hero'])];
        $hero['overlay'] = (int) $hero['overlay'];
        $hero['image_id'] = $hero['image_id'] ?: null;

        foreach (['show_search', 'show_stats'] as $flag) {
            $hero[$flag] = (bool) $hero[$flag];
        }

        $announcement = [...$defaults['announcement'], ...array_intersect_key((array) ($design['announcement'] ?? []), $defaults['announcement'])];
        $announcement = array_map(fn (mixed $value): string => trim((string) $value), $announcement);

        $brand = [...$defaults['brand'], ...array_intersect_key((array) ($design['brand'] ?? []), $defaults['brand'])];

        foreach (['logo_light', 'logo_dark', 'favicon'] as $image) {
            $brand[$image] = $brand[$image] ?: null;
        }

        $brand['logo_size'] = array_key_exists((string) $brand['logo_size'], self::LOGO_SIZES) ? (string) $brand['logo_size'] : $defaults['brand']['logo_size'];
        $brand['show_name'] = (bool) $brand['show_name'];

        $nav = (array) ($design['nav'] ?? []);
        $footer = (array) ($design['footer'] ?? []);
        $social = [];

        foreach (array_keys(self::SOCIAL) as $network) {
            $social[$network] = trim((string) ($footer['social'][$network] ?? ''));
        }

        return [
            'theme' => $theme,
            'andes' => $andes,
            'hero' => $hero,
            'sections' => self::homeSections((array) ($design['sections'] ?? [])),
            'announcement' => $announcement,
            'promos' => array_values(array_map(fn (array $promo): array => [
                'id' => (string) $promo['id'],
                'title' => trim((string) $promo['title']),
                'body' => trim((string) ($promo['body'] ?? '')),
                'image_id' => ($promo['image_id'] ?? null) ?: null,
                'cta_label' => trim((string) ($promo['cta_label'] ?? '')),
                'cta_href' => trim((string) ($promo['cta_href'] ?? '')),
                'tone' => (string) $promo['tone'],
                'starts_on' => ($promo['starts_on'] ?? null) ?: null,
                'ends_on' => ($promo['ends_on'] ?? null) ?: null,
                'visible' => (bool) $promo['visible'],
            ], array_slice((array) ($design['promos'] ?? []), 0, self::MAX_PROMOS))),
            'nav' => [
                'links' => self::links((array) ($nav['links'] ?? []), self::NAV_LINKS, array_keys(self::NAV_LINKS), self::MAX_NAV_CUSTOM, count(self::NAV_LINKS) + self::MAX_NAV_CUSTOM),
                'show_locale' => (bool) ($nav['show_locale'] ?? true),
                'show_theme' => (bool) ($nav['show_theme'] ?? true),
                'show_cart' => (bool) ($nav['show_cart'] ?? true),
                'show_quote' => (bool) ($nav['show_quote'] ?? true),
            ],
            'footer' => [
                'show_sedes' => (bool) ($footer['show_sedes'] ?? true),
                'show_fx' => (bool) ($footer['show_fx'] ?? true),
                'social' => $social,
                'explore' => self::links((array) ($footer['explore'] ?? $defaults['footer']['explore']), self::PAGES, [], self::MAX_FOOTER_LINKS, self::MAX_FOOTER_LINKS),
                'help' => self::links((array) ($footer['help'] ?? $defaults['footer']['help']), self::PAGES, [], self::MAX_FOOTER_LINKS, self::MAX_FOOTER_LINKS),
                'payments' => self::footerPayments((array) ($footer['payments'] ?? [])),
            ],
            'seo' => ['title' => trim((string) ($design['seo']['title'] ?? '')), 'description' => trim((string) ($design['seo']['description'] ?? ''))],
            'texts' => self::texts((array) ($design['texts'] ?? [])),
            'brand' => $brand,
            'cards' => self::cards((array) ($design['cards'] ?? [])),
        ];
    }

    public static function footerPayments(array $payments): array
    {
        $chosen = array_map('strval', (array) ($payments['methods'] ?? []));

        return [
            'mode' => array_key_exists((string) ($payments['mode'] ?? ''), SitePaymentMethods::MODES) ? (string) $payments['mode'] : 'auto',
            'methods' => array_values(array_filter(array_keys(CheckoutTerms::METHODS), fn (string $method): bool => in_array($method, $chosen, true))),
        ];
    }

    public static function cards(array $cards): array
    {
        $defaults = self::defaults()['cards'];
        $pick = fn (string $key, array $options): string => array_key_exists((string) ($cards[$key] ?? ''), $options) ? (string) $cards[$key] : $defaults[$key];
        $fields = [];

        foreach (array_keys(self::CARD_FIELDS) as $field) {
            $fields[$field] = (bool) ($cards['fields'][$field] ?? true);
        }

        return [
            'ratio' => $pick('ratio', self::CARD_RATIOS),
            'columns' => $pick('columns', self::CARD_COLUMNS),
            'tags' => max(0, min(self::MAX_CARD_TAGS, (int) ($cards['tags'] ?? $defaults['tags']))),
            'action' => $pick('action', self::CARD_ACTIONS),
            'placeholder' => $pick('placeholder', self::CARD_PLACEHOLDERS),
            'fields' => $fields,
        ];
    }

    public static function fill(?array $stored): array
    {
        if ($stored === null || $stored === []) {
            return self::defaults();
        }

        $merged = array_replace_recursive(self::defaults(), $stored);
        $merged['sections'] = $stored['sections'] ?? self::defaults()['sections'];
        $merged['promos'] = $stored['promos'] ?? [];
        $merged['nav']['links'] = $stored['nav']['links'] ?? self::defaults()['nav']['links'];
        $merged['footer']['explore'] = $stored['footer']['explore'] ?? self::defaults()['footer']['explore'];
        $merged['footer']['help'] = $stored['footer']['help'] ?? self::defaults()['footer']['help'];
        $merged['texts'] = $stored['texts'] ?? [];

        return self::normalize($merged);
    }

    public static function forVisitors(array $design, Carbon $today): array
    {
        $date = $today->toDateString();
        $design['promos'] = array_values(array_filter($design['promos'], fn (array $promo): bool => $promo['visible']
            && ($promo['starts_on'] === null || $promo['starts_on'] <= $date)
            && ($promo['ends_on'] === null || $promo['ends_on'] >= $date)));
        $design['sections'] = array_values(array_filter($design['sections'], fn (array $section): bool => ! isset($section['type']) || $section['visible']));

        return $design;
    }

    public static function images(array $design): array
    {
        $brand = (array) ($design['brand'] ?? []);
        $items = array_merge([], ...array_map(fn (mixed $section): array => array_column((array) (((array) $section)['items'] ?? []), 'image_id'), array_values((array) ($design['sections'] ?? []))));

        return array_values(array_unique(array_filter([$design['hero']['image_id'] ?? null, ...array_column($design['promos'] ?? [], 'image_id'), ...array_column($design['sections'] ?? [], 'image_id'), ...$items, $brand['logo_light'] ?? null, $brand['logo_dark'] ?? null, $brand['favicon'] ?? null])));
    }

    public static function fixedSections(array $sections): array
    {
        return array_values(array_map(fn (array $section): array => ['id' => $section['id'], 'visible' => $section['visible']], array_filter($sections, fn (array $section): bool => ! isset($section['type']))));
    }

    public static function reorderFixed(array $sections, array $fixed): array
    {
        $queue = array_values(array_filter($fixed, fn (array $section): bool => array_key_exists((string) ($section['id'] ?? ''), self::SECTIONS)));
        $result = [];

        foreach ($sections as $section) {
            if (isset($section['type'])) {
                $result[] = $section;

                continue;
            }

            $next = array_shift($queue);

            if ($next !== null) {
                $result[] = ['id' => (string) $next['id'], 'visible' => (bool) $next['visible']];
            }
        }

        return self::homeSections([...$result, ...$queue]);
    }

    public static function areas(array $before, array $after): array
    {
        $labels = ['theme' => 'Marca y estilo', 'andes' => 'Ajustes de Andes Clásico', 'hero' => 'Portada', 'sections' => 'Secciones de la portada', 'announcement' => 'Aviso superior', 'promos' => 'Banners', 'nav' => 'Menú', 'footer' => 'Pie de página', 'seo' => 'Buscadores', 'texts' => 'Textos', 'brand' => 'Logo y favicon', 'cards' => 'Tarjetas de tours'];
        $changed = [];

        foreach ($labels as $key => $label) {
            if (json_encode($before[$key] ?? null) !== json_encode($after[$key] ?? null)) {
                $changed[] = $label;
            }
        }

        return $changed;
    }

    public static function catalog(): array
    {
        $options = fn (array $map): array => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($map), $map);

        return [
            'fonts' => $options(self::FONTS),
            'corners' => $options(self::CORNERS),
            'styles' => $options(self::STYLES),
            'color_sources' => $options(self::COLOR_SOURCES),
            'hero_styles' => $options(self::HERO_STYLES),
            'hero_align' => $options(self::HERO_ALIGN),
            'announcement_modes' => $options(self::ANNOUNCEMENT_MODES),
            'promo_tones' => $options(self::PROMO_TONES),
            'sections' => $options(self::SECTIONS),
            'free_section_types' => $options(self::FREE_TYPES),
            'image_sides' => $options(self::IMAGE_SIDES),
            'max_free_sections' => self::MAX_FREE_SECTIONS,
            'max_testimonials' => self::MAX_TESTIMONIALS,
            'item_limits' => self::ITEM_LIMITS,
            'free_limits' => self::FREE_LIMITS,
            'nav_links' => $options(self::NAV_LINKS),
            'site_pages' => $options(self::PAGES),
            'footer_columns' => $options(self::FOOTER_COLUMNS),
            'max_nav_custom' => self::MAX_NAV_CUSTOM,
            'max_footer_links' => self::MAX_FOOTER_LINKS,
            'link_label_max' => self::LINK_LABEL_MAX,
            'social' => $options(self::SOCIAL),
            'footer_payment_modes' => $options(SitePaymentMethods::MODES),
            'footer_payment_methods' => $options(CheckoutTerms::METHODS),
            'texts' => array_map(fn (string $key, int $max): array => ['key' => $key, 'max' => $max], array_keys(self::TEXTS), self::TEXTS),
            'max_promos' => self::MAX_PROMOS,
            'logo_sizes' => $options(self::LOGO_SIZES),
            'card_ratios' => $options(self::CARD_RATIOS),
            'card_columns' => $options(self::CARD_COLUMNS),
            'card_actions' => $options(self::CARD_ACTIONS),
            'card_placeholders' => $options(self::CARD_PLACEHOLDERS),
            'card_fields' => $options(self::CARD_FIELDS),
            'max_card_tags' => self::MAX_CARD_TAGS,
            'favicon_min_px' => self::FAVICON_MIN_PX,
            'andes' => ['ink' => self::ANDES_INK, 'min_contrast' => self::ANDES_MIN_CONTRAST, 'defaults' => self::defaults()['andes']],
        ];
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private static function homeSections(array $items): array
    {
        $fixed = array_keys(self::SECTIONS);
        $seen = [];
        $result = [];
        $free = 0;

        foreach ($items as $item) {
            $item = (array) $item;
            $id = (string) ($item['id'] ?? '');

            if (isset($seen[$id])) {
                continue;
            }

            if (in_array($id, $fixed, true)) {
                $seen[$id] = true;
                $result[] = ['id' => $id, 'visible' => (bool) ($item['visible'] ?? true)];

                continue;
            }

            if ($free < self::MAX_FREE_SECTIONS && preg_match(self::FREE_SECTION, $id) === 1 && array_key_exists((string) ($item['type'] ?? ''), self::FREE_TYPES)) {
                $seen[$id] = true;
                $free++;
                $result[] = self::freeSection($item);
            }
        }

        foreach ($fixed as $id) {
            if (! isset($seen[$id])) {
                $result[] = ['id' => $id, 'visible' => true];
            }
        }

        return $result;
    }

    private static function freeSection(array $item): array
    {
        $pair = fn (mixed $value): array => ['es' => trim((string) (((array) $value)['es'] ?? '')), 'en' => trim((string) (((array) $value)['en'] ?? ''))];
        $coordinate = fn (mixed $value): ?float => is_numeric($value) ? round((float) $value, 6) : null;
        $pick = fn (string $key, array $options, string $default): string => array_key_exists((string) ($item[$key] ?? ''), $options) ? (string) $item[$key] : $default;

        return [
            'id' => (string) $item['id'],
            'visible' => (bool) ($item['visible'] ?? true),
            'type' => (string) $item['type'],
            'title' => $pair($item['title'] ?? []),
            'body' => $pair($item['body'] ?? []),
            'image_id' => ($item['image_id'] ?? null) ?: null,
            'image_side' => $pick('image_side', self::IMAGE_SIDES, 'izquierda'),
            'cta_label' => $pair($item['cta_label'] ?? []),
            'cta_href' => trim((string) ($item['cta_href'] ?? '')),
            'tone' => $pick('tone', self::PROMO_TONES, 'marca'),
            'items' => array_values(array_map(fn (mixed $entry): array => [
                'quote' => $pair(((array) $entry)['quote'] ?? []),
                'name' => trim((string) (((array) $entry)['name'] ?? '')),
                'origin' => $pair(((array) $entry)['origin'] ?? []),
                'href' => trim((string) (((array) $entry)['href'] ?? '')),
                'image_id' => (((array) $entry)['image_id'] ?? null) ?: null,
            ], array_slice((array) ($item['items'] ?? []), 0, self::ITEM_LIMITS[(string) $item['type']] ?? self::MAX_TESTIMONIALS))),
            'address' => trim((string) ($item['address'] ?? '')),
            'lat' => $coordinate($item['lat'] ?? null),
            'lng' => $coordinate($item['lng'] ?? null),
            'category' => trim((string) ($item['category'] ?? '')),
            'product' => trim((string) ($item['product'] ?? '')),
        ];
    }

    private static function links(array $items, array $pages, array $required, int $maxCustom, int $max): array
    {
        $seen = [];
        $result = [];
        $custom = 0;

        foreach ($items as $item) {
            $item = (array) $item;
            $id = (string) ($item['id'] ?? '');

            if (isset($seen[$id])) {
                continue;
            }

            if (array_key_exists($id, $pages)) {
                $seen[$id] = true;
                $result[] = ['id' => $id, 'visible' => (bool) ($item['visible'] ?? true)];

                continue;
            }

            $label = (array) ($item['label'] ?? []);
            $link = [
                'id' => $id,
                'visible' => (bool) ($item['visible'] ?? true),
                'label' => ['es' => trim((string) ($label['es'] ?? '')), 'en' => trim((string) ($label['en'] ?? ''))],
                'href' => trim((string) ($item['href'] ?? '')),
            ];

            if ($custom < $maxCustom && preg_match(self::CUSTOM_LINK, $id) === 1 && $link['label']['es'] !== '' && preg_match(self::LINK, $link['href']) === 1) {
                $seen[$id] = true;
                $custom++;
                $result[] = $link;
            }
        }

        foreach ($required as $id) {
            if (! isset($seen[$id])) {
                $result[] = ['id' => $id, 'visible' => ! in_array($id, SiteNavDefaults::hidden(), true)];
            }
        }

        return array_slice($result, 0, $max);
    }

    private static function texts(array $texts): array
    {
        $result = [];

        foreach (self::LOCALES as $locale) {
            $values = [];

            foreach ((array) ($texts[$locale] ?? []) as $key => $value) {
                $value = trim((string) $value);

                if ($value !== '' && array_key_exists((string) $key, self::TEXTS)) {
                    $values[(string) $key] = $value;
                }
            }

            ksort($values);
            $result[$locale] = $values === [] ? (object) [] : $values;
        }

        return $result;
    }
}
