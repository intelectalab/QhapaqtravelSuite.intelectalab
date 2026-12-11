"use client";

import { ArrowDown, ArrowUp, ExternalLink, History, Pencil, Plus, RotateCcw, Rocket, Search, Trash2, Undo2 } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import { useState, useTransition, type ReactNode } from "react";
import { discardSiteDraft, publishSite, restoreSiteVersion, saveLogoUsage } from "@/app/(backoffice)/admin/personalizacion/actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card, CardHeader } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { SwitchField } from "@/components/ui/SwitchField";
import { Select } from "@/components/ui/Select";
import { TextArea } from "@/components/ui/TextArea";
import { DateField } from "@/components/ui/DateField";
import { TextField } from "@/components/ui/TextField";
import { AuditTrail } from "@/features/admin/AdminParts";
import { ColorRole, PalettePicker, type ColorRoleKey, type ColorRoleSpec } from "@/features/admin/Branding";
import { cn } from "@/lib/cn";
import { formatDateTime } from "@/lib/format";
import { AGENCY_TOKEN, ANDES_SERIF, CARD_RATIO_CLASS, CORNER_RADII, defaultText, FONT_STACK, freeSectionLabel, isFreeSection, LOGO_HEIGHT, newFreeSection, SITE_PAGE_PATHS, TEXT_GROUPS, type CardAction, type CardField, type CardPlaceholder, type CardRatio, type FreeSectionType, type LogoSize, type SiteDesign, type SiteFooterColumn, type SiteImage, type SitePromo, type SiteSectionId, type SiteStyle } from "@/lib/site-design";
import { SITE_FONT_VARIABLES } from "@/lib/site-fonts";
import { SITE_TEXT, type SiteLocale } from "@/lib/site-i18n";
import { FreeSectionPanel } from "./FreeSectionPanel";
import { CharCount, ImagePicker, LinkListEditor, OptionTile, OrderedToggles, Segmented } from "./SiteControls";
import type { SiteSectionKey } from "./sections";
import type { StudioContext } from "./SiteStudio";

const SITE_COLORS: ColorRoleSpec[] = [
  { key: "brand", label: "Color principal", hint: "Botones de reservar y cotizar, el logo y los enlaces activos del menú.", presets: ["#e8a33d", "#b3263e", "#9f1d4f", "#c2410c", "#0f766e", "#1d4ed8", "#6d28d9", "#1f2937"] },
  { key: "accent", label: "Color de acento", hint: "Enlaces, iconos, etiquetas y el brillo del encabezado.", presets: ["#26357a", "#1e40af", "#0e7490", "#2c7a66", "#7a5af8", "#b45309", "#be185d"] },
  { key: "menu", label: "Color oscuro", hint: "Fondo del encabezado de la portada, del aviso superior y del pie.", presets: ["#141a33", "#0f172a", "#1c1917", "#14281f", "#2a1430", "#1e293b", "#3b0d18"] },
];

const SITE_ACTUAL_PALETTE = { brand: "#e8a33d", accent: "#26357a", menu: "#141a33" };

const SECTION_HINTS: Record<SiteSectionId, string> = {
  destinations: "Hasta 6 destinos con sus tours.",
  featured: "Los productos marcados como destacados.",
  promos: "Tus banners propios, si hay alguno vigente.",
  offers: "Promociones del catálogo con fecha de cierre.",
  departures: "Salidas grupales con cupos.",
  reasons: "Cuatro tarjetas de confianza.",
  reviews: "Reseñas verificadas y de plataformas.",
  newsletter: "Formulario para suscribirse.",
};

const FREE_HINTS: Record<FreeSectionType, string> = {
  texto_imagen: "Título, texto e imagen a un lado, con botón opcional.",
  testimonios: "Frases de clientes con nombre y origen.",
  llamada: "Franja de color con un mensaje y un botón.",
  ubicacion: "Dirección, indicaciones y botón para abrir el mapa.",
  servicios: "Tus tipos de viaje con cuántos ofreces y desde qué precio.",
  colecciones: "Los tours de una categoría de tu catálogo.",
  horarios_hoy: "Las salidas programadas para hoy, con hora y cupos.",
  prensa: "Notas de medios que hablaron de tu agencia.",
  clientes: "Logos o nombres de empresas y colegios que te eligen.",
  casos: "Viajes que organizaste, contados en pocas líneas.",
  mapa_rutas: "El recorrido de un producto, parada por parada, sobre el mapa.",
};

const OVERLAYS = [
  { value: "0", label: "Sin velo" },
  { value: "25", label: "Suave" },
  { value: "45", label: "Medio" },
  { value: "65", label: "Fuerte" },
];

const STYLE_HINTS: Record<SiteStyle, string> = {
  actual: "Portada nocturna, tarjetas suaves y letra moderna.",
  andes: "Editorial: títulos con serifa, buscador de vidrio y dorado para reservar.",
};

function StyleSample({ style }: { style: SiteStyle }) {
  const andes = style === "andes";
  return (
    <span className={cn("block overflow-hidden rounded-[12px] border border-line", andes ? "bg-[#f7f9fc]" : "bg-surface")}>
      <span className={cn("flex h-14 flex-col justify-center gap-1.5 px-3", andes ? "items-center bg-menu" : "bg-menu")}>
        <span className={cn("h-2 rounded-full bg-white/85", andes ? "w-24" : "w-20")} />
        <span className={cn("h-3.5 rounded-[6px]", andes ? "w-28 bg-white/90" : "w-16 bg-white/25")} />
      </span>
      <span className="flex items-center gap-2 px-3 py-2.5">
        <span className={cn("text-[15px] font-semibold leading-none text-fg", andes && "tracking-tight")} style={{ fontFamily: andes ? ANDES_SERIF : FONT_STACK.moderna }}>
          Cusco
        </span>
        <span className={cn("ml-auto h-4 w-12", andes ? "rounded-[6px] bg-[#f2b33d]" : "rounded-full bg-brand")} />
      </span>
    </span>
  );
}

export function SiteSectionForm({ section, studio }: { section: SiteSectionKey; studio: StudioContext }) {
  const forms: Record<SiteSectionKey, ReactNode> = {
    "sitio-logo": <BrandForm studio={studio} />,
    "sitio-estilo": <StyleForm studio={studio} />,
    "sitio-portada": <HeroForm studio={studio} />,
    "sitio-tarjetas": <CardsForm studio={studio} />,
    "sitio-secciones": <SectionsForm studio={studio} />,
    "sitio-banners": <BannersForm studio={studio} />,
    "sitio-menu": <MenuForm studio={studio} />,
    "sitio-textos": <TextsForm studio={studio} />,
    "sitio-buscadores": <SeoForm studio={studio} />,
    "sitio-publicar": <PublishForm studio={studio} />,
  };
  return <div className={cn("grid grid-cols-[minmax(0,1fr)] gap-4", SITE_FONT_VARIABLES)}>{forms[section]}</div>;
}

function StyleForm({ studio }: { studio: StudioContext }) {
  const { design, change, data, errors } = studio;
  const { catalog } = data;
  const own = design.theme.colors === "propios";
  const fontHints: Record<string, string> = { moderna: "Limpia y actual", clasica: "Con serifas, elegante", redondeada: "Cercana y amable", editorial: "De revista de viajes" };

  return (
    <>
      <Card>
        <CardHeader title="Estilo del sitio" subtitle="Cómo se ve todo el sitio. Tus colores, textos y secciones se mantienen al cambiarlo." />
        <div role="radiogroup" aria-label="Estilo del sitio" className="grid gap-2 sm:grid-cols-2">
          {catalog.styles.map((style) => (
            <OptionTile key={style.value} selected={design.theme.style === style.value} onClick={() => change((draft) => void (draft.theme.style = style.value))} title={style.label} hint={STYLE_HINTS[style.value]} testId={`site-style:${style.value}`}>
              <StyleSample style={style.value} />
            </OptionTile>
          ))}
        </div>
      </Card>

      {design.theme.style === "andes" && <AndesSettingsCard studio={studio} />}

      <Card>
        <CardHeader title="Colores del sitio" subtitle="Usa los mismos colores del panel o elige una paleta propia para tus clientes." />
        <Segmented
          label="Origen de los colores"
          value={design.theme.colors}
          options={catalog.color_sources}
          testId="site-colors-source"
          onChange={(value) =>
            change((draft) => {
              if (value === "propios" && draft.theme.colors === "panel") Object.assign(draft.theme, data.panel_colors);
              draft.theme.colors = value;
            })
          }
        />
        <div className="mt-4">
          <PalettePicker
            current={own ? { brand: design.theme.brand, accent: design.theme.accent, menu: design.theme.menu } : data.panel_colors}
            actual={SITE_ACTUAL_PALETTE}
            onPick={(colors) =>
              change((draft) => {
                Object.assign(draft.theme, colors);
                draft.theme.colors = "propios";
              })
            }
          />
        </div>
        {own ? (
          <div className="grid gap-3">
            {SITE_COLORS.map((role) => (
              <div key={role.key}>
                <ColorRole role={role} value={design.theme[role.key]} disabled={false} onChange={(value) => change((draft) => void (draft.theme[role.key as ColorRoleKey] = value))} />
                {errors[`theme.${role.key}`] && <p className="mt-1 text-[12px] font-semibold text-bad">{errors[`theme.${role.key}`]}</p>}
              </div>
            ))}
          </div>
        ) : (
          <div className="mt-4 flex items-center gap-3 rounded-[14px] border border-line p-3">
            <span className="flex -space-x-2">
              {(["brand", "accent", "menu"] as const).map((key) => (
                <span key={key} className="h-8 w-8 rounded-full border-2 border-surface" style={{ background: data.panel_colors[key] }} />
              ))}
            </span>
            <span className="min-w-0 flex-1 text-[12.5px] text-fg-3">El sitio usa los colores del panel. Si los cambias allá, el sitio cambia contigo.</span>
            <Link href="/admin/personalizacion?seccion=panel" className="text-[12.5px] font-semibold text-accent">
              Ir a colores del panel
            </Link>
          </div>
        )}
      </Card>

      <Card>
        <CardHeader title="Tipografía" subtitle="La letra de todo el sitio: títulos, textos y botones." />
        <div role="radiogroup" aria-label="Tipografía" className="grid grid-cols-2 gap-2">
          {catalog.fonts.map((font) => (
            <OptionTile key={font.value} selected={design.theme.font === font.value} onClick={() => change((draft) => void (draft.theme.font = font.value))} title={font.label} hint={fontHints[font.value]} testId={`site-font:${font.value}`}>
              <span className="text-[26px] font-semibold leading-none tracking-tight text-fg" style={{ fontFamily: FONT_STACK[font.value] }}>
                Aa Cusco
              </span>
            </OptionTile>
          ))}
        </div>
      </Card>

      <Card>
        <CardHeader title="Esquinas" subtitle="Qué tan redondeadas se ven las tarjetas, botones y campos." />
        <div role="radiogroup" aria-label="Esquinas" className="grid grid-cols-3 gap-2">
          {catalog.corners.map((corner) => (
            <OptionTile key={corner.value} selected={design.theme.corners === corner.value} onClick={() => change((draft) => void (draft.theme.corners = corner.value))} title={corner.label} testId={`site-corners:${corner.value}`}>
              <span className="flex h-12 items-end gap-1.5">
                <span className="h-12 w-12 border-2 border-accent/60 bg-[color-mix(in_srgb,var(--accent)_10%,transparent)]" style={{ borderRadius: CORNER_RADII[corner.value].card }} />
                <span className="h-5 w-10 bg-brand" style={{ borderRadius: CORNER_RADII[corner.value].control }} />
              </span>
            </OptionTile>
          ))}
        </div>
      </Card>
    </>
  );
}

function AndesSettingsCard({ studio }: { studio: StudioContext }) {
  const { design, change, data, errors } = studio;
  const { ink, defaults } = data.catalog.andes;
  const gold: ColorRoleSpec<"gold"> = { key: "gold", label: "Acción principal", hint: "Solo los botones Reservar, Cotizar a medida y Buscar, y el Libro de Reclamaciones del pie. El texto va en marrón oscuro.", presets: [defaults.gold, "#f5c04a", "#e9a23b", "#f0c75e", "#7dd3c0", "#fbd38d"], ink };
  return (
    <Card>
      <CardHeader title="Ajustes de Andes Clásico" subtitle="Lo que la plantilla te deja cambiar. Lo demás sigue tus colores y textos." />
      <div className="grid gap-3">
        <div>
          <ColorRole role={gold} value={design.andes.gold} disabled={false} onChange={(value) => change((draft) => void (draft.andes.gold = value))} />
          {errors["andes.gold"] && <p className="mt-1 text-[12px] font-semibold text-bad">{errors["andes.gold"]}</p>}
        </div>
        <div className="grid gap-3 rounded-[14px] border border-line p-3.5 sm:grid-cols-2">
          <SwitchField label="Títulos con serifa" name="andes-serif" checked={design.andes.serif_titles} onCheckedChange={(value) => change((draft) => void (draft.andes.serif_titles = value))} hint="Noto Serif en los títulos; los textos y botones siguen en tu letra." />
          <SwitchField label="Destinos en mosaico" name="andes-mosaic" checked={design.andes.mosaic} onCheckedChange={(value) => change((draft) => void (draft.andes.mosaic = value))} hint="Los dos primeros destinos más grandes. Apagado, todos del mismo tamaño." />
        </div>
      </div>
    </Card>
  );
}

function HeroForm({ studio }: { studio: StudioContext }) {
  const { design, change, data, errors, imageHref } = studio;
  const { hero } = design;
  const swatch: Record<SiteDesign["hero"]["style"], string> = {
    noche: "bg-[radial-gradient(120px_60px_at_80%_0%,color-mix(in_srgb,var(--accent)_70%,transparent),transparent),radial-gradient(100px_60px_at_0%_100%,color-mix(in_srgb,var(--brand)_55%,transparent),transparent)] bg-[#141a33]",
    color: "bg-[#141a33]",
    imagen: "bg-[linear-gradient(135deg,#5b7553,#c69c6d_55%,#7a8fa6)]",
  };

  return (
    <>
      <Card>
        <CardHeader title="Fondo del encabezado" subtitle="Lo primero que ve el visitante al entrar a tu sitio." />
        <div role="radiogroup" aria-label="Fondo del encabezado" className="grid grid-cols-3 gap-2">
          {data.catalog.hero_styles.map((style) => (
            <OptionTile key={style.value} selected={hero.style === style.value} onClick={() => change((draft) => void (draft.hero.style = style.value))} title={style.label} testId={`site-hero-style:${style.value}`}>
              <span className={cn("h-14 rounded-[10px]", swatch[style.value])} />
            </OptionTile>
          ))}
        </div>
        {hero.style === "imagen" && (
          <div className="mt-4 grid gap-4">
            <ImagePicker
              label="Imagen de la portada"
              value={hero.image_id}
              onChange={(id) => change((draft) => void (draft.hero.image_id = id))}
              images={data.images}
              onImagesChange={(images) => studio.setData({ ...data, images })}
              imageHref={imageHref}
              testId="site-hero-image"
            />
            {errors["hero.image_id"] && <p className="-mt-2 text-[12px] font-semibold text-bad">{errors["hero.image_id"]}</p>}
            <Segmented label="Velo oscuro sobre la imagen" hint="Ayuda a que el título se lea bien sobre fotos claras." value={String(hero.overlay)} options={OVERLAYS.some((item) => item.value === String(hero.overlay)) ? OVERLAYS : [...OVERLAYS, { value: String(hero.overlay), label: `${hero.overlay} %` }]} onChange={(value) => change((draft) => void (draft.hero.overlay = Number(value)))} testId="site-hero-overlay" />
          </div>
        )}
      </Card>

      <Card>
        <CardHeader title="Contenido del encabezado" subtitle="Textos, alineación y lo que acompaña al título." />
        <div className="grid gap-4">
          <OverrideField studio={studio} locale="es" item={{ key: "home.heroTitle", label: "Título principal" }} />
          <OverrideField studio={studio} locale="es" item={{ key: "home.heroBody", label: "Texto bajo el título", long: true }} />
          <Segmented label="Alineación" value={hero.align} options={data.catalog.hero_align} onChange={(value) => change((draft) => void (draft.hero.align = value))} testId="site-hero-align" />
          <SwitchField label="Mostrar el buscador de tours" hint="Destino, fecha y viajeros, directo en la portada." name="show_search" checked={hero.show_search} onCheckedChange={(checked) => change((draft) => void (draft.hero.show_search = checked))} />
          <SwitchField label="Mostrar las cifras del catálogo" hint="Cuántos productos, destinos y salidas tienes publicados." name="show_stats" checked={hero.show_stats} onCheckedChange={(checked) => change((draft) => void (draft.hero.show_stats = checked))} />
          <p className="text-[12.5px] text-fg-3">
            Para escribir estos textos en inglés, ve a <Link href="/admin/personalizacion?seccion=sitio-textos" className="font-semibold text-accent">Textos</Link>.
          </p>
        </div>
      </Card>
    </>
  );
}

const LOGO_NOTE = "SVG, PNG o WebP con fondo transparente, de hasta 4 MB. Mejor horizontal, de 400 px de ancho o más. Del SVG quitamos scripts y enlaces externos.";

const CARD_FIELD_HINTS: Record<CardField, string> = {
  destination: "La etiqueta con el destino en la esquina de la foto.",
  category: "Aventura, Cultural, Naturaleza y las demás del catálogo.",
  rating: "El promedio y la cantidad de reseñas, o «Aún sin reseñas».",
  duration: "Horas o días del tour.",
  modality: "Compartido o privado.",
  languages: "Los idiomas en que se guía el tour.",
  list_price: "El precio tachado cuando hay una oferta.",
};

const CARD_ACTION_HINTS: Record<CardAction, string> = {
  auto: "Actual muestra la próxima salida; Andes Clásico, el botón.",
  salida: "La fecha más cercana o «Todos los días».",
  boton: "Un botón con el color principal.",
  nada: "La tarjeta termina en el precio.",
};

const PLACEHOLDER_HINTS: Record<CardPlaceholder, string> = {
  ilustracion: "Montañas dibujadas con un tono distinto por tour.",
  color: "Un degradado con tus colores.",
  logo: "Tu logo centrado sobre tus colores.",
};

function LogoStrip({ logo, name, showName, size, dark }: { logo: string | null; name: string; showName: boolean; size: LogoSize; dark: boolean }) {
  return (
    <span className={cn("flex h-[68px] items-center gap-2.5 rounded-[12px] border px-4", dark ? "border-transparent bg-menu" : "border-line bg-surface")}>
      {logo ? (
        <Image src={logo} alt="" unoptimized width={480} height={160} className="w-auto max-w-[180px] object-contain" style={{ height: LOGO_HEIGHT[size] }} />
      ) : (
        <span className="grid h-10 w-10 place-items-center rounded-xl bg-brand text-[13px] font-bold text-brand-fg">{name.slice(0, 2).toUpperCase()}</span>
      )}
      {(showName || !logo) && <b className={cn("truncate text-[15px] font-bold tracking-tight", dark ? "text-white" : "text-fg")}>{name}</b>}
    </span>
  );
}

function BrandForm({ studio }: { studio: StudioContext }) {
  const { design, change, data, imageHref } = studio;
  const { brand } = design;
  const gallery = { images: data.images, onImagesChange: (images: SiteImage[]) => studio.setData({ ...data, images }), imageHref };
  const light = brand.logo_light ? imageHref(brand.logo_light) : null;
  const dark = brand.logo_dark ? imageHref(brand.logo_dark) : light;

  return (
    <>
      <Card>
        <CardHeader title="Logo" subtitle="Aparece en la cabecera, en el pie de página y cuando alguien comparte tu sitio." action={<InfoTip>Sin logo, el sitio muestra las iniciales de la agencia sobre el color principal. Las iniciales se cambian en Configuración.</InfoTip>} />
        <div className="grid gap-2 sm:grid-cols-2">
          <LogoStrip logo={light} name={data.site.name} showName={brand.show_name} size={brand.logo_size} dark={false} />
          <LogoStrip logo={dark} name={data.site.name} showName={brand.show_name} size={brand.logo_size} dark />
        </div>
        <div className="mt-4 grid gap-5">
          <ImagePicker label="Logo para fondos claros" value={brand.logo_light} onChange={(id) => change((draft) => void (draft.brand.logo_light = id))} {...gallery} fit="contain" note={LOGO_NOTE} vector testId="site-logo-light" />
          <ImagePicker label="Logo para fondos oscuros" hint="Se usa en el pie de página y en modo oscuro. Si no subes uno, se usa el de fondos claros." value={brand.logo_dark} onChange={(id) => change((draft) => void (draft.brand.logo_dark = id))} {...gallery} fit="contain" backdrop="oscuro" note={LOGO_NOTE} vector testId="site-logo-dark" />
          <Segmented label="Tamaño del logo" value={brand.logo_size} options={data.catalog.logo_sizes} onChange={(value) => change((draft) => void (draft.brand.logo_size = value))} testId="site-logo-size" />
          <SwitchField label="Mostrar el nombre junto al logo" hint="Apágalo si tu logo ya incluye el nombre de la agencia." name="show_name" checked={brand.show_name} onCheckedChange={(checked) => change((draft) => void (draft.brand.show_name = checked))} />
        </div>
      </Card>

      <LogoUsageCard studio={studio} />

      <Card>
        <CardHeader title="Favicon" subtitle="El icono pequeño de la pestaña del navegador y de los favoritos." />
        <span className="mb-4 flex w-fit items-center gap-2 rounded-t-[10px] border border-b-0 border-line bg-surface-2 px-3 py-2 text-[12px] text-fg-2">
          {brand.favicon ? <span className="h-4 w-4 rounded-[3px] bg-cover bg-center" style={{ backgroundImage: `url(${imageHref(brand.favicon)})` }} /> : <span className="h-4 w-4 rounded-[3px] bg-brand" />}
          {data.site.name}
        </span>
        <ImagePicker label="Imagen del favicon" value={brand.favicon} onChange={(id) => change((draft) => void (draft.brand.favicon = id))} {...gallery} fit="contain" note={`Cuadrada, de ${data.catalog.favicon_min_px} × ${data.catalog.favicon_min_px} px o más. SVG o PNG con fondo transparente se ve mejor.`} vector testId="site-favicon" />
      </Card>
    </>
  );
}

function LogoUsageCard({ studio }: { studio: StudioContext }) {
  const { data, setData } = studio;
  const enabled = data.logo_usage?.use_in_documents ?? true;
  const [message, setMessage] = useState<string | null>(null);
  const [busy, start] = useTransition();
  const toggle = (checked: boolean) =>
    start(async () => {
      const result = await saveLogoUsage(checked);
      setMessage(result.message);
      if (result.ok) setData({ ...data, logo_usage: { use_in_documents: checked } });
    });

  return (
    <Card>
      <CardHeader title="Logo fuera del sitio" subtitle="Cotizaciones, vouchers, reportes y los portales de clientes, agencias y proveedores." action={<InfoTip>Se usa el logo de la versión publicada, no el del borrador. Si no hay logo publicado o apagas esta opción, esos documentos y portales muestran las iniciales de la agencia. El cambio se guarda al instante y queda en el historial.</InfoTip>} />
      <SwitchField label="Usar el logo del sitio en documentos y portales" hint={enabled ? "Encendido: los PDF y los portales llevan tu logo." : "Apagado: los PDF y los portales llevan las iniciales."} name="logo_use_in_documents" checked={enabled} disabled={busy || !data.can_manage} onCheckedChange={toggle} />
      {message && <p className="mt-2 text-[12.5px] font-semibold text-bad">{message}</p>}
    </Card>
  );
}

function CardSample({ ratio, placeholder }: { ratio: CardRatio; placeholder?: CardPlaceholder }) {
  const fill: Record<CardPlaceholder, string> = {
    ilustracion: "bg-[linear-gradient(160deg,#28456b,#4f7fa8_55%,#f2c38b)]",
    color: "bg-[linear-gradient(140deg,var(--brand),color-mix(in_srgb,var(--accent)_80%,var(--brand)))]",
    logo: "bg-[linear-gradient(140deg,var(--brand),color-mix(in_srgb,var(--accent)_80%,var(--brand)))]",
  };
  return (
    <span className="grid h-[104px] place-items-center">
      <span className="block w-16 overflow-hidden rounded-[8px] border border-line bg-surface">
        <span className={cn("grid place-items-center", CARD_RATIO_CLASS[ratio], fill[placeholder ?? "ilustracion"])}>
          {placeholder === "logo" && <span className="h-2.5 w-7 rounded-full bg-white/85" />}
        </span>
        <span className="block space-y-1 p-1.5">
          <span className="block h-1.5 w-10 rounded-full bg-fg/25" />
          <span className="block h-1.5 w-6 rounded-full bg-fg/15" />
        </span>
      </span>
    </span>
  );
}

function CardsForm({ studio }: { studio: StudioContext }) {
  const { design, change, data } = studio;
  const { cards } = design;
  const { catalog } = data;
  const tagOptions = Array.from({ length: catalog.max_card_tags + 1 }, (_, count) => ({ value: String(count), label: count === 0 ? "Ninguna" : String(count) }));
  const shown = catalog.card_fields.filter((field) => cards.fields[field.value]).length;

  return (
    <>
      <Card>
        <CardHeader title="Forma de la tarjeta" subtitle="Cómo se ven los tours en la portada, el catálogo, los destinos y la lista de deseos." />
        <p className="mb-2 text-[13px] font-semibold text-fg">Proporción de la foto</p>
        <div role="radiogroup" aria-label="Proporción de la foto" className="grid grid-cols-4 gap-2">
          {catalog.card_ratios.map((ratio) => (
            <OptionTile key={ratio.value} selected={cards.ratio === ratio.value} onClick={() => change((draft) => void (draft.cards.ratio = ratio.value))} title={ratio.label} testId={`site-card-ratio:${ratio.value}`}>
              <CardSample ratio={ratio.value} />
            </OptionTile>
          ))}
        </div>
        <div className="mt-4">
          <Segmented label="Tarjetas por fila en pantallas grandes" hint="En celulares y tabletas se acomodan solas." value={cards.columns} options={catalog.card_columns} onChange={(value) => change((draft) => void (draft.cards.columns = value))} testId="site-card-columns" />
        </div>
      </Card>

      <Card>
        <CardHeader title="Qué muestra cada tarjeta" subtitle={`${shown} de ${catalog.card_fields.length} datos visibles. El nombre del tour y el precio siempre se muestran.`} />
        <div className="grid gap-3">
          {catalog.card_fields.map((field) => (
            <SwitchField key={field.value} label={field.label} hint={CARD_FIELD_HINTS[field.value]} name={`card_${field.value}`} checked={cards.fields[field.value]} onCheckedChange={(checked) => change((draft) => void (draft.cards.fields[field.value] = checked))} />
          ))}
        </div>
        <div className="mt-5 grid gap-4">
          <Segmented label="Etiquetas sobre la foto" hint="Oferta, Salida garantizada, Últimos cupos o Destacado, en ese orden de importancia." value={String(cards.tags)} options={tagOptions} onChange={(value) => change((draft) => void (draft.cards.tags = Number(value)))} testId="site-card-tags" />
          <Segmented label="Al final de la tarjeta" hint={CARD_ACTION_HINTS[cards.action]} value={cards.action} options={catalog.card_actions} onChange={(value) => change((draft) => void (draft.cards.action = value))} testId="site-card-action" />
        </div>
      </Card>

      <Card>
        <CardHeader title="Tours sin foto" subtitle="Qué se ve en lugar de la foto mientras el tour no tiene una en el catálogo." />
        <div role="radiogroup" aria-label="Tours sin foto" className="grid grid-cols-3 gap-2">
          {catalog.card_placeholders.map((placeholder) => (
            <OptionTile key={placeholder.value} selected={cards.placeholder === placeholder.value} onClick={() => change((draft) => void (draft.cards.placeholder = placeholder.value))} title={placeholder.label} hint={PLACEHOLDER_HINTS[placeholder.value]} testId={`site-card-placeholder:${placeholder.value}`}>
              <CardSample ratio="horizontal" placeholder={placeholder.value} />
            </OptionTile>
          ))}
        </div>
        <p className="mt-4 text-[12.5px] text-fg-3">
          Las frases «por persona» o «Próxima salida» se cambian en <Link href="/admin/personalizacion?seccion=sitio-textos" className="font-semibold text-accent">Textos</Link>.
        </p>
      </Card>
    </>
  );
}

function SectionsForm({ studio }: { studio: StudioContext }) {
  const { design, change, data, errors } = studio;
  const { catalog } = data;
  const [editing, setEditing] = useState<string | null>(null);
  const [open, setOpen] = useState(false);
  const fixedLabels = Object.fromEntries(catalog.sections.map((item) => [item.value, item.label])) as Record<SiteSectionId, string>;
  const typeLabels = Object.fromEntries(catalog.free_section_types.map((item) => [item.value, item.label])) as Record<FreeSectionType, string>;
  const labels = Object.fromEntries(design.sections.map((section) => [section.id, isFreeSection(section) ? freeSectionLabel(section, typeLabels[section.type]) : fixedLabels[section.id]]));
  const hints = Object.fromEntries(design.sections.map((section) => [section.id, isFreeSection(section) ? `Sección libre · ${typeLabels[section.type]}` : SECTION_HINTS[section.id]]));
  const hidden = design.sections.filter((section) => !section.visible).length;
  const free = design.sections.filter(isFreeSection).length;
  const full = free >= catalog.max_free_sections;
  const failing = (index: number) => Object.keys(errors).some((key) => key.startsWith(`sections.${index}.`));
  const edit = (id: string) => {
    setEditing(id);
    setOpen(true);
  };
  const add = (type: FreeSectionType) => {
    const section = newFreeSection(type);
    change((draft) => void draft.sections.push(section));
    edit(section.id);
  };
  const remove = (id: string) => {
    setOpen(false);
    change((draft) => void (draft.sections = draft.sections.filter((section) => section.id !== id)));
  };

  return (
    <Card>
      <CardHeader
        title="Secciones de la portada"
        subtitle={`${hidden === 0 ? "Todas visibles" : hidden === 1 ? "1 oculta" : `${hidden} ocultas`} · ${free} de ${catalog.max_free_sections} secciones libres. Súbelas o bájalas para cambiar el orden.`}
        action={<InfoTip>Las secciones fijas toman su contenido del catálogo y no aparecen si no tienen nada que mostrar, por ejemplo sin ofertas vigentes. Las secciones libres las escribes tú, en español e inglés, y se ubican donde quieras entre las fijas.</InfoTip>}
      />
      <OrderedToggles
        items={design.sections}
        labels={labels}
        hints={hints}
        testId="site-sections"
        onChange={(items) => change((draft) => void (draft.sections = items))}
        actions={(section, index) =>
          isFreeSection(section) ? (
            <>
              <button type="button" onClick={() => edit(section.id)} aria-label={`Editar ${labels[section.id]}`} title={failing(index) ? "Tiene datos por completar" : "Editar la sección"} data-testid={`site-sections:${section.id}:edit`} className={cn("grid h-8 w-8 flex-none place-items-center rounded-lg transition", failing(index) ? "bg-[color-mix(in_srgb,var(--bad)_12%,transparent)] text-bad" : "text-fg-3 hover:bg-surface-2 hover:text-fg")}>
                <Pencil size={14} />
              </button>
              <button type="button" onClick={() => remove(section.id)} aria-label={`Quitar ${labels[section.id]}`} title="Quitar de la portada" data-testid={`site-sections:${section.id}:remove`} className="grid h-8 w-8 flex-none place-items-center rounded-lg text-fg-3 transition hover:bg-[color-mix(in_srgb,var(--bad)_10%,transparent)] hover:text-bad">
                <Trash2 size={14} />
              </button>
            </>
          ) : null
        }
      />
      <div className="mt-3 flex flex-wrap items-center gap-2">
        <Select value="" options={catalog.free_section_types.map((type) => ({ value: type.value, label: type.label, hint: FREE_HINTS[type.value] }))} placeholder={full ? `Tope de ${catalog.max_free_sections} secciones libres` : "Agregar una sección libre"} disabled={full} ariaLabel="Agregar una sección libre" testId="site-sections:add" onChange={(value) => value && add(value as FreeSectionType)} className="min-w-[240px] flex-1" />
        <span className="text-[12px] text-fg-3">Se agrega al final; súbela a donde quieras.</span>
      </div>
      {errors.sections && <p className="mt-2 text-[12.5px] font-semibold text-bad">{errors.sections}</p>}
      <FreeSectionPanel
        studio={studio}
        sectionId={editing}
        open={open}
        onClose={() => {
          setOpen(false);
          if (editing) studio.reveal(editing);
        }}
        onRemove={remove}
      />
    </Card>
  );
}

function promoState(promo: SitePromo): { label: string; tone: "ok" | "warn" | "mute" } {
  const today = new Date().toISOString().slice(0, 10);
  if (!promo.visible) return { label: "Oculto", tone: "mute" };
  if (promo.starts_on && promo.starts_on > today) return { label: "Programado", tone: "warn" };
  if (promo.ends_on && promo.ends_on < today) return { label: "Vencido", tone: "mute" };
  return { label: "Visible ahora", tone: "ok" };
}

function BannersForm({ studio }: { studio: StudioContext }) {
  const { design, change, data, errors, imageHref } = studio;
  const { announcement, promos } = design;
  const max = data.catalog.max_promos;

  const addPromo = () =>
    change((draft) => {
      draft.promos.push({ id: `promo-${Date.now().toString(36)}`, title: "Nueva promoción", body: "", image_id: null, cta_label: "Ver ofertas", cta_href: "/ofertas", tone: "marca", starts_on: null, ends_on: null, visible: true });
      const index = draft.sections.findIndex((section) => section.id === "promos");
      if (index >= 0) draft.sections[index].visible = true;
    });

  const movePromo = (index: number, delta: number) =>
    change((draft) => {
      const [item] = draft.promos.splice(index, 1);
      draft.promos.splice(index + delta, 0, item);
    });

  return (
    <>
      <Card>
        <CardHeader title="Aviso superior" subtitle="La franja delgada sobre el menú, en todas las páginas del sitio." />
        <div className="grid gap-4">
          <Segmented label="Qué mostrar" value={announcement.mode} options={data.catalog.announcement_modes.map((mode) => ({ ...mode, label: { cms: "Banner del CMS", propio: "Aviso propio", oculto: "Nada" }[mode.value] }))} onChange={(value) => change((draft) => void (draft.announcement.mode = value))} testId="site-announcement-mode" />
          {announcement.mode === "cms" && (
            <p className="text-[12.5px] text-fg-3">
              Se muestra el banner vigente publicado para el canal Web en <Link href="/canales/cms" className="font-semibold text-accent">CMS</Link>. Si no hay ninguno, no aparece la franja.
            </p>
          )}
          {announcement.mode === "propio" && (
            <>
              <TextField label="Texto del aviso" name="announcement_text" value={announcement.text} maxLength={140} onChange={(event) => change((draft) => void (draft.announcement.text = event.target.value))} error={errors["announcement.text"]} hint={<CharCount value={announcement.text} max={140} />} placeholder="Feriado largo: 10 % de descuento en tours a Cusco" />
              <div className="grid gap-3 sm:grid-cols-2">
                <TextField label="Texto del enlace" name="announcement_link_label" value={announcement.link_label} maxLength={40} onChange={(event) => change((draft) => void (draft.announcement.link_label = event.target.value))} error={errors["announcement.link_label"]} placeholder="Ver ofertas" />
                <TextField label="A dónde lleva" name="announcement_link_href" value={announcement.link_href} maxLength={200} onChange={(event) => change((draft) => void (draft.announcement.link_href = event.target.value))} error={errors["announcement.link_href"]} placeholder="/ofertas" />
              </div>
            </>
          )}
        </div>
      </Card>

      <Card>
        <CardHeader
          title="Banners promocionales"
          subtitle={promos.length === 0 ? "Tarjetas grandes en la portada para campañas, temporadas o productos estrella." : `${promos.length} de ${max} banners. Se muestran en la portada, en la posición de la sección «Banners promocionales».`}
          action={
            <Button size="sm" icon={<Plus size={14} />} onClick={addPromo} disabled={promos.length >= max} data-testid="site-promo-add">
              Agregar
            </Button>
          }
        />
        {errors.promos && <p className="mb-3 text-[12.5px] font-semibold text-bad">{errors.promos}</p>}
        <div className="grid gap-3">
          {promos.map((promo, index) => {
            const state = promoState(promo);
            const field = (name: string) => errors[`promos.${index}.${name}`];
            const set = (recipe: (item: SitePromo) => void) => change((draft) => recipe(draft.promos[index]));
            return (
              <details key={promo.id} open={index === promos.length - 1} className="group rounded-[16px] border border-line bg-surface open:shadow-card" data-testid={`site-promo:${index}`}>
                <summary className="flex cursor-pointer list-none items-center gap-3 px-3.5 py-3">
                  <span className={cn("h-10 w-14 flex-none rounded-[10px] bg-cover bg-center", !promo.image_id && { marca: "bg-brand", acento: "bg-accent", menu: "bg-menu" }[promo.tone])} style={promo.image_id ? { backgroundImage: `url(${imageHref(promo.image_id)})` } : undefined} />
                  <span className="min-w-0 flex-1">
                    <b className="block truncate text-[13.5px] font-semibold">{promo.title || "Sin título"}</b>
                    <span className="block truncate text-[12px] text-fg-3">{promo.starts_on || promo.ends_on ? `${promo.starts_on ?? "Ya"} → ${promo.ends_on ?? "sin fin"}` : "Sin fechas: se muestra siempre"}</span>
                  </span>
                  <Badge tone={state.tone}>{state.label}</Badge>
                </summary>
                <div className="grid gap-3.5 border-t border-line px-3.5 pb-4 pt-3.5">
                  <TextField label="Título" name={`promo_${index}_title`} value={promo.title} maxLength={80} onChange={(event) => set((item) => void (item.title = event.target.value))} error={field("title")} hint={<CharCount value={promo.title} max={80} />} />
                  <TextArea label="Texto" name={`promo_${index}_body`} rows={2} value={promo.body} maxLength={200} onChange={(event) => set((item) => void (item.body = event.target.value))} error={field("body")} />
                  <ImagePicker label="Imagen de fondo (opcional)" hint="Sin imagen, el banner usa el color elegido abajo." value={promo.image_id} onChange={(id) => set((item) => void (item.image_id = id))} images={data.images} onImagesChange={(images) => studio.setData({ ...data, images })} imageHref={imageHref} testId={`site-promo-image:${index}`} />
                  <Segmented label="Color" value={promo.tone} options={data.catalog.promo_tones} onChange={(value) => set((item) => void (item.tone = value))} />
                  <div className="grid gap-3 sm:grid-cols-2">
                    <TextField label="Texto del botón" name={`promo_${index}_cta_label`} value={promo.cta_label} maxLength={30} onChange={(event) => set((item) => void (item.cta_label = event.target.value))} error={field("cta_label")} placeholder="Reservar ahora" />
                    <TextField label="A dónde lleva" name={`promo_${index}_cta_href`} value={promo.cta_href} maxLength={200} onChange={(event) => set((item) => void (item.cta_href = event.target.value))} error={field("cta_href")} placeholder="/tours/machu-picchu" />
                    <DateField label="Desde" name={`promo_${index}_starts_on`} value={promo.starts_on} onChange={(next) => set((item) => void (item.starts_on = next))} error={field("starts_on")} />
                    <DateField label="Hasta" name={`promo_${index}_ends_on`} value={promo.ends_on} onChange={(next) => set((item) => void (item.ends_on = next))} error={field("ends_on")} />
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <SwitchField label="Visible" name={`promo_${index}_visible`} checked={promo.visible} onCheckedChange={(checked) => set((item) => void (item.visible = checked))} />
                    <span className="ml-auto flex items-center gap-1">
                      <Button size="sm" variant="ghost" iconOnly label="Subir" icon={<ArrowUp size={14} />} disabled={index === 0} onClick={() => movePromo(index, -1)} />
                      <Button size="sm" variant="ghost" iconOnly label="Bajar" icon={<ArrowDown size={14} />} disabled={index === promos.length - 1} onClick={() => movePromo(index, 1)} />
                      <Button size="sm" variant="ghost" icon={<Trash2 size={14} />} onClick={() => change((draft) => void draft.promos.splice(index, 1))} data-testid={`site-promo-remove:${index}`}>
                        Quitar
                      </Button>
                    </span>
                  </div>
                </div>
              </details>
            );
          })}
        </div>
      </Card>
    </>
  );
}

function MenuForm({ studio }: { studio: StudioContext }) {
  const { design, change, data, errors } = studio;
  const { catalog } = data;
  const [column, setColumn] = useState<SiteFooterColumn>("explore");
  const custom = design.texts.es ?? {};
  const navPages = catalog.nav_links.map((item) => ({ value: item.value, label: custom[`header.links.${item.value}`] || item.label, hint: SITE_PAGE_PATHS[item.value] }));
  const footerPages = catalog.site_pages.map((item) => ({ value: item.value, label: custom[`footer.${item.value in SITE_TEXT.es.footer.exploreLinks ? "exploreLinks" : "helpLinks"}.${item.value}`] || item.label, hint: SITE_PAGE_PATHS[item.value] }));
  const payments = design.footer.payments ?? { mode: "auto", methods: [] };
  const columnTitle = (key: SiteFooterColumn) => custom[`footer.${key}`] || defaultText(SITE_TEXT.es, `footer.${key}`);
  const toggles: { key: keyof Omit<SiteDesign["nav"], "links">; label: string; hint: string }[] = [
    { key: "show_quote", label: "Botón para cotizar", hint: "Lleva al formulario de viajes a medida." },
    { key: "show_cart", label: "Carrito", hint: "Apágalo si no vendes en línea." },
    { key: "show_locale", label: "Cambio de idioma", hint: "Español e inglés." },
    { key: "show_theme", label: "Modo claro y oscuro", hint: "El visitante elige cómo ver el sitio." },
  ];
  return (
    <>
      <Card>
        <CardHeader
          title="Enlaces del menú"
          subtitle="Ordénalos, escóndelos o suma enlaces propios. El nombre de las páginas del sitio se cambia en Textos."
          action={<InfoTip>Blog, Nosotros y Aventuras empiezan ocultos: muéstralos con el ojo. Un enlace propio lleva a una página de tu sitio o a otra web; las direcciones externas se abren en otra pestaña.</InfoTip>}
        />
        <LinkListEditor items={design.nav.links} pages={navPages} testId="site-nav-links" errors={errors} errorPrefix="nav.links" maxCustom={catalog.max_nav_custom} maxItems={catalog.nav_links.length + catalog.max_nav_custom} labelMax={catalog.link_label_max} onChange={(items) => change((draft) => void (draft.nav.links = items))} />
      </Card>
      <Card>
        <CardHeader
          title="Columnas del pie de página"
          subtitle="Elige qué páginas aparecen en cada columna, en qué orden, y suma enlaces propios."
          action={<InfoTip>El Libro de Reclamaciones, la razón social, el RUC y las páginas legales se muestran siempre, aunque los quites de una columna: son obligatorios por ley. Una columna sin enlaces no se muestra.</InfoTip>}
        />
        <div className="grid gap-4">
          <Segmented label="Columna" value={column} options={catalog.footer_columns.map((item) => ({ value: item.value, label: columnTitle(item.value) }))} onChange={setColumn} testId="site-footer-column" />
          <LinkListEditor key={column} items={design.footer[column]} pages={footerPages} pickPages testId={`site-footer-${column}`} errors={errors} errorPrefix={`footer.${column}`} maxCustom={catalog.max_footer_links} maxItems={catalog.max_footer_links} labelMax={catalog.link_label_max} onChange={(items) => change((draft) => void (draft.footer[column] = items))} />
          <p className="text-[12.5px] text-fg-3">
            El título de cada columna se cambia en <Link href="/admin/personalizacion?seccion=sitio-textos" className="font-semibold text-accent">Textos</Link>.
          </p>
        </div>
      </Card>
      <Card>
        <CardHeader title="Botones de la cabecera" />
        <div className="grid gap-3.5">
          {toggles.map((toggle) => (
            <SwitchField key={toggle.key} label={toggle.label} hint={toggle.hint} name={toggle.key} checked={design.nav[toggle.key]} onCheckedChange={(checked) => change((draft) => void (draft.nav[toggle.key] = checked))} />
          ))}
        </div>
      </Card>
      <Card>
        <CardHeader title="Datos del pie de página" subtitle="El Libro de Reclamaciones y los datos legales siempre se muestran: son obligatorios." />
        <div className="grid gap-3.5">
          <SwitchField label="Mostrar las sedes" hint="Nombre y dirección de cada sede activa." name="show_sedes" checked={design.footer.show_sedes} onCheckedChange={(checked) => change((draft) => void (draft.footer.show_sedes = checked))} />
          <SwitchField label="Mostrar el tipo de cambio" hint="El dólar del día, útil si vendes en soles y dólares." name="show_fx" checked={design.footer.show_fx} onCheckedChange={(checked) => change((draft) => void (draft.footer.show_fx = checked))} />
        </div>
      </Card>
      <Card>
        <CardHeader
          title="Medios de pago del pie"
          subtitle="Los sellos de pago que ve el visitante al final de cada página."
          action={<InfoTip>En automático se muestran solo los que aceptas de verdad: la tarjeta si tienes una pasarela activa, y la transferencia, Yape o Plin si están activos en Finanzas › Tesorería › Medios de cobro. A mano eliges tú cuáles mostrar; si no marcas ninguno, el bloque no aparece.</InfoTip>}
        />
        <div className="grid gap-3.5">
          <Segmented label="Qué medios mostrar" value={payments.mode} options={catalog.footer_payment_modes ?? []} onChange={(mode) => change((draft) => void (draft.footer.payments = { mode, methods: draft.footer.payments?.methods ?? [] }))} testId="site-footer-payments-mode" />
          {payments.mode === "manual" &&
            (catalog.footer_payment_methods ?? []).map((method) => (
              <SwitchField
                key={method.value}
                label={method.label}
                name={`payment_${method.value}`}
                checked={payments.methods.includes(method.value)}
                onCheckedChange={(checked) => change((draft) => void (draft.footer.payments = { mode: "manual", methods: (catalog.footer_payment_methods ?? []).map((item) => item.value).filter((value) => (value === method.value ? checked : (draft.footer.payments?.methods ?? []).includes(value))) }))}
              />
            ))}
        </div>
      </Card>
      <Card>
        <CardHeader title="Redes sociales" subtitle="Solo aparecen las que completes. Pega el enlace completo, empezando con https://." />
        <div className="grid gap-3">
          {data.catalog.social.map((network) => (
            <TextField key={network.value} label={network.label} name={`social_${network.value}`} value={design.footer.social[network.value]} maxLength={200} placeholder={network.value === "whatsapp" ? "https://wa.me/51999999999" : `https://${network.value}.com/tu-agencia`} onChange={(event) => change((draft) => void (draft.footer.social[network.value] = event.target.value.trim()))} error={errors[`footer.social.${network.value}`]} />
          ))}
        </div>
      </Card>
    </>
  );
}

function OverrideField({ studio, locale, item }: { studio: StudioContext; locale: SiteLocale; item: { key: string; label: string; long?: boolean } }) {
  const { design, change, data, errors } = studio;
  const max = data.catalog.texts.find((text) => text.key === item.key)?.max ?? 200;
  const value = design.texts[locale]?.[item.key] ?? "";
  const placeholder = defaultText(SITE_TEXT[locale], item.key);
  const set = (next: string) =>
    change((draft) => {
      const texts = { ...(draft.texts[locale] ?? {}) };
      if (next === "") delete texts[item.key];
      else texts[item.key] = next;
      draft.texts[locale] = texts;
    });
  const error = errors[`texts.${locale}.${item.key}`];
  const hint = (
    <span className="flex items-center gap-2">
      <CharCount value={value} max={max} />
      {value !== "" && (
        <button type="button" onClick={() => set("")} className="inline-flex items-center gap-1 font-semibold text-accent">
          <Undo2 size={12} /> Usar el texto original
        </button>
      )}
    </span>
  );
  const props = { label: item.label, name: `text_${locale}_${item.key}`, value, placeholder, maxLength: max, error, hint };
  return item.long ? <TextArea {...props} rows={3} onChange={(event) => set(event.target.value)} /> : <TextField {...props} onChange={(event) => set(event.target.value)} />;
}

function TextsForm({ studio }: { studio: StudioContext }) {
  const [locale, setLocale] = useState<SiteLocale>("es");
  const [query, setQuery] = useState("");
  const texts = studio.design.texts[locale] ?? {};
  const changed = Object.keys(texts).length;
  const wanted = query.trim().toLowerCase();
  const groups = TEXT_GROUPS.map((group) => ({ ...group, keys: group.keys.filter((item) => !wanted || `${group.title} ${item.label} ${texts[item.key] ?? ""} ${defaultText(SITE_TEXT[locale], item.key)}`.toLowerCase().includes(wanted)) })).filter((group) => group.keys.length > 0);

  return (
    <>
      <Card>
        <CardHeader title="Textos del sitio" subtitle={changed === 0 ? "Todos los textos son los originales. Escribe solo los que quieras cambiar; el resto se queda igual." : `${changed === 1 ? "1 texto personalizado" : `${changed} textos personalizados`} en ${locale === "es" ? "español" : "inglés"}.`} />
        <div className="grid gap-3">
          <Segmented label="Idioma" value={locale} options={[{ value: "es", label: "Español" }, { value: "en", label: "Inglés" }]} onChange={setLocale} testId="site-texts-locale" />
          <TextField label="Buscar un texto" name="text_search" icon={<Search size={16} />} value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Título, ofertas, pie…" />
          <p className="text-[12.5px] text-fg-3">El texto gris es el original. Usa {AGENCY_TOKEN} para insertar el nombre de tu agencia.</p>
        </div>
      </Card>
      {groups.map((group) => (
        <Card key={group.title}>
          <CardHeader title={group.title} subtitle={group.hint} />
          <div className="grid gap-3.5">
            {group.keys.map((item) => (
              <OverrideField key={`${locale}-${item.key}`} studio={studio} locale={locale} item={item} />
            ))}
          </div>
        </Card>
      ))}
      {groups.length === 0 && <p className="px-1 text-[13px] text-fg-3">Ningún texto coincide con «{query.trim()}».</p>}
    </>
  );
}

function SeoForm({ studio }: { studio: StudioContext }) {
  const { design, change, data, errors } = studio;
  const name = data.site.name;
  const title = design.seo.title || `${name} · ${defaultText(SITE_TEXT.es, "header.tagline")}`;
  const description = design.seo.description || "Tours, paquetes y experiencias con precio por fecha y reserva en línea.";
  return (
    <>
      <Card>
        <CardHeader title="Cómo te ven en Google" subtitle="El título y la descripción que muestran los buscadores y las redes cuando alguien comparte tu sitio." />
        <div className="grid gap-4">
          <TextField label="Título" name="seo_title" value={design.seo.title} maxLength={70} placeholder={title} onChange={(event) => change((draft) => void (draft.seo.title = event.target.value))} error={errors["seo.title"]} hint={<CharCount value={design.seo.title} max={70} />} />
          <TextArea label="Descripción" name="seo_description" rows={3} value={design.seo.description} maxLength={160} placeholder={description} onChange={(event) => change((draft) => void (draft.seo.description = event.target.value))} error={errors["seo.description"]} hint={<CharCount value={design.seo.description} max={160} />} />
        </div>
      </Card>
      <Card>
        <CardHeader title="Así se vería en el buscador" />
        <div className="rounded-[14px] border border-line bg-white p-4 text-left font-[Arial,sans-serif] dark:bg-surface-2" data-testid="site-seo-preview">
          <p className="truncate text-[12px] text-[#4d5156] dark:text-fg-3">{data.site.subdomain}.kipucontrol.com</p>
          <p className="mt-0.5 truncate text-[18px] leading-snug text-[#1a0dab] dark:text-[#8ab4f8]">{title}</p>
          <p className="mt-0.5 line-clamp-2 text-[13px] leading-snug text-[#4d5156] dark:text-fg-2">{description}</p>
        </div>
      </Card>
    </>
  );
}

function PublishForm({ studio }: { studio: StudioContext }) {
  const { data, pending, load, status, showIssues } = studio;
  const [note, setNote] = useState("");
  const [confirmDiscard, setConfirmDiscard] = useState(false);
  const [feedback, setFeedback] = useState<{ ok: boolean; text: string } | null>(null);
  const [busy, start] = useTransition();
  const home = `/sitio/${data.site.subdomain}`;
  const busySaving = status === "saving" || status === "dirty";

  const run = (action: () => Promise<{ ok: true; overview: typeof data; message: string } | { ok: false; message: string; issues?: Record<string, string> }>, after?: () => void) =>
    start(async () => {
      const result = await action();
      if (result.ok) {
        load(result.overview);
        after?.();
      } else if (result.issues) {
        showIssues(result.issues);
      }
      setFeedback({ ok: result.ok, text: result.message });
    });

  return (
    <>
      <Card>
        <CardHeader title={pending.length === 0 ? "Tu sitio está al día" : "Cambios listos para publicar"} subtitle={data.published_at ? `Última publicación: versión ${data.published_version}, ${formatDateTime(data.published_at)}.` : "Aún no publicas cambios: tus clientes ven el diseño original."} />
        {pending.length > 0 && (
          <ul className="mb-4 flex flex-wrap gap-1.5" data-testid="site-pending">
            {pending.map((area) => (
              <li key={area} className="rounded-full bg-[color-mix(in_srgb,var(--warn)_14%,transparent)] px-2.5 py-1 text-[12px] font-semibold text-warn">
                {area}
              </li>
            ))}
          </ul>
        )}
        <div className="grid gap-3">
          <TextField label="Nota de la publicación (opcional)" name="publish_note" value={note} maxLength={200} onChange={(event) => setNote(event.target.value)} placeholder="Campaña de feriado largo" hint="Te ayuda a reconocer esta versión en el historial." />
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="primary" icon={<Rocket size={15} />} disabled={pending.length === 0 || busy || busySaving} onClick={() => run(() => publishSite(note), () => setNote(""))} data-testid="site-publish">
              {busySaving ? "Guardando…" : "Publicar cambios"}
            </Button>
            {pending.length > 0 && !confirmDiscard && (
              <Button icon={<RotateCcw size={15} />} disabled={busy} onClick={() => setConfirmDiscard(true)} data-testid="site-discard">
                Descartar borrador
              </Button>
            )}
            {confirmDiscard && (
              <span className="flex flex-wrap items-center gap-2 rounded-[12px] bg-[color-mix(in_srgb,var(--bad)_8%,transparent)] px-3 py-1.5 text-[12.5px]">
                Se perderán los cambios sin publicar.
                <Button size="sm" disabled={busy} onClick={() => run(discardSiteDraft, () => setConfirmDiscard(false))} data-testid="site-discard-confirm">
                  Sí, descartar
                </Button>
                <Button size="sm" variant="ghost" onClick={() => setConfirmDiscard(false)}>
                  Cancelar
                </Button>
              </span>
            )}
            <Link href={home} target="_blank" className="ml-auto inline-flex items-center gap-1.5 text-[13px] font-semibold text-accent">
              Ver el sitio publicado <ExternalLink size={13} />
            </Link>
          </div>
          {feedback && <p className={cn("text-[13px] font-semibold", feedback.ok ? "text-ok" : "text-bad")} data-testid="site-publish-feedback">{feedback.text}</p>}
        </div>
      </Card>

      <Card>
        <CardHeader title="Versiones publicadas" subtitle="Recupera una versión anterior: se copia al borrador para que la revises antes de volver a publicarla." />
        {data.versions.length === 0 ? (
          <p className="text-[13px] text-fg-3">Cada vez que publiques, la versión quedará guardada aquí.</p>
        ) : (
          <ol className="grid grid-cols-1 gap-2" data-testid="site-versions">
            {data.versions.map((version) => (
              <li key={version.version} className="flex min-w-0 items-center gap-3 rounded-[14px] border border-line px-3 py-2.5 transition hover:border-[color-mix(in_srgb,var(--accent)_30%,transparent)]">
                <span className="grid h-8 w-10 flex-none place-items-center rounded-lg bg-surface-2 text-[12px] font-bold text-fg-2">v{version.version}</span>
                <span className="min-w-0 flex-1 text-[12.5px]">
                  <b className="block truncate font-semibold text-fg">{version.note ?? "Sin nota"}</b>
                  <span className="text-fg-3">{[version.by, formatDateTime(version.at)].filter(Boolean).join(" · ")}</span>
                </span>
                {version.version === data.published_version ? (
                  <span className="flex-none"><Badge tone="ok">En línea</Badge></span>
                ) : (
                  <Button size="sm" icon={<History size={14} />} disabled={busy} onClick={() => run(() => restoreSiteVersion(version.version))}>
                    Recuperar
                  </Button>
                )}
              </li>
            ))}
          </ol>
        )}
      </Card>

      <AuditTrail entries={data.history} empty="El sitio web aún no tiene cambios registrados." />
    </>
  );
}
