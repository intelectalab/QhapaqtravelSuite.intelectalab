import type { CSSProperties } from "react";
import type { AuditEntry } from "@/lib/admin";
import type { SiteLocale, SiteText } from "@/lib/site-i18n";
import { inkFor, textOn } from "./contrast";

export type SiteFont = "moderna" | "clasica" | "redondeada" | "editorial";
export type SiteCorners = "suaves" | "rectas" | "redondeadas";

export type SiteStyle = "actual" | "andes";
export type SiteSectionId = "destinations" | "featured" | "promos" | "offers" | "departures" | "reasons" | "reviews" | "newsletter";
export type SiteNavLinkId = "destinations" | "tours" | "packages" | "experiences" | "transfers" | "offers" | "tailored" | "contact" | "blog" | "about" | "adventures";
export type SitePageId = SiteNavLinkId | "search" | "account" | "manage" | "changes" | "claims";
export type SiteFooterColumn = "explore" | "help";
export type FreeSectionType = "texto_imagen" | "testimonios" | "llamada" | "ubicacion" | "servicios" | "colecciones" | "horarios_hoy" | "prensa" | "clientes" | "casos" | "mapa_rutas";
export type ImageSide = "izquierda" | "derecha";

export interface SiteLocalized {
  es: string;
  en: string;
}

export interface SiteTestimonial {
  quote: SiteLocalized;
  name: string;
  origin: SiteLocalized;
  href?: string;
  image_id?: string | null;
}

export interface SiteFixedSection {
  id: SiteSectionId;
  visible: boolean;
}

export interface SiteFreeSection {
  id: string;
  visible: boolean;
  type: FreeSectionType;
  title: SiteLocalized;
  body: SiteLocalized;
  image_id: string | null;
  image_side: ImageSide;
  cta_label: SiteLocalized;
  cta_href: string;
  tone: PromoTone;
  items: SiteTestimonial[];
  address: string;
  lat: number | null;
  lng: number | null;
  category?: string;
  product?: string;
}

export type SiteHomeSection = SiteFixedSection | SiteFreeSection;

export type FreeLimit = "title" | "body" | "cta_label" | "quote" | "name" | "origin" | "address" | "category";

export interface SiteLink {
  id: string;
  visible: boolean;
  label?: { es: string; en: string };
  href?: string;
}

export interface ResolvedSiteLink {
  key: string;
  path: string;
  label: string;
  external: boolean;
}
export type SiteSocial = "facebook" | "instagram" | "tiktok" | "youtube" | "whatsapp";
export type PromoTone = "marca" | "acento" | "menu";
export type LogoSize = "pequeno" | "mediano" | "grande";
export type CardRatio = "panoramica" | "horizontal" | "cuadrada" | "vertical";
export type CardColumns = "3" | "4";
export type CardAction = "auto" | "salida" | "boton" | "nada";
export type CardPlaceholder = "ilustracion" | "color" | "logo";
export type CardField = "destination" | "category" | "rating" | "duration" | "modality" | "languages" | "list_price";

export interface SiteBrand {
  logo_light: string | null;
  logo_dark: string | null;
  favicon: string | null;
  logo_size: LogoSize;
  show_name: boolean;
}

export interface SiteCards {
  ratio: CardRatio;
  columns: CardColumns;
  tags: number;
  action: CardAction;
  placeholder: CardPlaceholder;
  fields: Record<CardField, boolean>;
}

export interface SitePromo {
  id: string;
  title: string;
  body: string;
  image_id: string | null;
  cta_label: string;
  cta_href: string;
  tone: PromoTone;
  starts_on: string | null;
  ends_on: string | null;
  visible: boolean;
}

export interface SiteAndesSettings {
  gold: string;
  serif_titles: boolean;
  mosaic: boolean;
}

export type SiteFooterPaymentMode = "auto" | "manual";

export interface SiteFooterPayments {
  mode: SiteFooterPaymentMode;
  methods: string[];
}

export interface SiteDesign {
  theme: { colors: "panel" | "propios"; brand: string; accent: string; menu: string; font: SiteFont; corners: SiteCorners; style: SiteStyle };
  andes: SiteAndesSettings;
  hero: { style: "noche" | "color" | "imagen"; image_id: string | null; overlay: number; align: "izquierda" | "centro"; show_search: boolean; show_stats: boolean };
  sections: SiteHomeSection[];
  announcement: { mode: "cms" | "propio" | "oculto"; text: string; link_label: string; link_href: string };
  promos: SitePromo[];
  nav: { links: SiteLink[]; show_locale: boolean; show_theme: boolean; show_cart: boolean; show_quote: boolean };
  footer: { show_sedes: boolean; show_fx: boolean; social: Record<SiteSocial, string>; explore: SiteLink[]; help: SiteLink[]; payments?: SiteFooterPayments };
  seo: { title: string; description: string };
  texts: Partial<Record<SiteLocale, Record<string, string>>>;
  brand: SiteBrand;
  cards: SiteCards;
}

export interface SiteBannerData {
  title: string;
  body: string | null;
  link_label: string | null;
  link_href: string | null;
}

export interface SiteImage {
  id: string;
  name: string;
  mime: string;
  size: number;
  width: number | null;
  height: number | null;
  uploaded_at: string;
}

export interface SiteVersion {
  version: number;
  note: string | null;
  by: string | null;
  at: string;
}

interface Option<T extends string = string> {
  value: T;
  label: string;
}

export interface SiteDesignCatalog {
  fonts: Option<SiteFont>[];
  corners: Option<SiteCorners>[];
  styles: Option<SiteStyle>[];
  color_sources: Option<SiteDesign["theme"]["colors"]>[];
  hero_styles: Option<SiteDesign["hero"]["style"]>[];
  hero_align: Option<SiteDesign["hero"]["align"]>[];
  announcement_modes: Option<SiteDesign["announcement"]["mode"]>[];
  promo_tones: Option<PromoTone>[];
  sections: Option<SiteSectionId>[];
  free_section_types: Option<FreeSectionType>[];
  image_sides: Option<ImageSide>[];
  max_free_sections: number;
  max_testimonials: number;
  item_limits?: Partial<Record<FreeSectionType, number>>;
  free_limits: Record<FreeLimit, number>;
  nav_links: Option<SiteNavLinkId>[];
  site_pages: Option<SitePageId>[];
  footer_columns: Option<SiteFooterColumn>[];
  max_nav_custom: number;
  max_footer_links: number;
  link_label_max: number;
  social: Option<SiteSocial>[];
  footer_payment_modes?: Option<SiteFooterPaymentMode>[];
  footer_payment_methods?: Option[];
  texts: { key: string; max: number }[];
  max_promos: number;
  logo_sizes: Option<LogoSize>[];
  card_ratios: Option<CardRatio>[];
  card_columns: Option<CardColumns>[];
  card_actions: Option<CardAction>[];
  card_placeholders: Option<CardPlaceholder>[];
  card_fields: Option<CardField>[];
  max_card_tags: number;
  favicon_min_px: number;
  andes: { ink: string; min_contrast: number; defaults: SiteAndesSettings };
}

export interface SiteDesignOverview {
  draft: SiteDesign;
  published: SiteDesign | null;
  pending: string[];
  lock_version: number;
  published_version: number;
  published_at: string | null;
  draft_updated_at: string | null;
  panel_colors: { brand: string; accent: string; menu: string };
  site: { subdomain: string; name: string };
  images: SiteImage[];
  versions: SiteVersion[];
  catalog: SiteDesignCatalog;
  history: AuditEntry[];
  can_manage: boolean;
  issues?: Record<string, string>;
  collections?: { value: string; label: string; count: number }[];
  routes?: { value: string; label: string; count: number }[];
  logo_usage?: { use_in_documents: boolean };
}

export interface SitePreview {
  subdomain: string;
  design: SiteDesign;
  branding: { brand: string; accent: string; menu: string };
  banner: SiteBannerData | null;
}

export const PREVIEW_COOKIE = "qts_site_preview";

export const PREVIEW_MESSAGE = "qts-site-preview";

export const AGENCY_TOKEN = "{agencia}";

export const FONT_STACK: Record<SiteFont, string> = {
  moderna: "var(--font-geist-sans), ui-sans-serif, system-ui, sans-serif",
  clasica: "var(--font-site-lora), Georgia, serif",
  redondeada: "var(--font-site-nunito), ui-rounded, system-ui, sans-serif",
  editorial: "var(--font-site-fraunces), Georgia, serif",
};

export const ANDES_SERIF = "var(--font-site-noto-serif), Georgia, serif";

export const CORNER_RADII: Record<SiteCorners, { card: string; tile: string; control: string }> = {
  suaves: { card: "20px", tile: "16px", control: "12px" },
  rectas: { card: "6px", tile: "6px", control: "4px" },
  redondeadas: { card: "30px", tile: "24px", control: "999px" },
};

export interface SiteThemeVars {
  brand: string;
  accent: string;
  menu: string;
  font: SiteFont;
  corners: SiteCorners;
}

export function siteThemeStyle(theme: SiteThemeVars): CSSProperties {
  const radii = CORNER_RADII[theme.corners];
  return {
    "--brand": theme.brand,
    "--brand-fg": textOn(theme.brand),
    "--brand-ink": inkFor(theme.brand, theme.accent),
    "--site-accent": theme.accent,
    "--menu": theme.menu,
    "--t1": theme.accent,
    "--radius-card": radii.card,
    "--radius-tile": radii.tile,
    "--radius-control": radii.control,
    "--site-font": FONT_STACK[theme.font],
    fontFamily: FONT_STACK[theme.font],
  } as CSSProperties;
}

export function andesStyle(andes: SiteAndesSettings | undefined): CSSProperties {
  return andes ? ({ "--andes-gold": andes.gold } as CSSProperties) : {};
}

export function siteImageHref(base: string, id: string): string {
  return `${base || ""}/imagen/${id}`;
}

export const DEFAULT_BRAND: SiteBrand = { logo_light: null, logo_dark: null, favicon: null, logo_size: "mediano", show_name: true };

export const DEFAULT_CARDS: SiteCards = { ratio: "panoramica", columns: "4", tags: 2, action: "auto", placeholder: "ilustracion", fields: { destination: true, category: true, rating: true, duration: true, modality: true, languages: true, list_price: true } };

export const LOGO_HEIGHT: Record<LogoSize, number> = { pequeno: 32, mediano: 40, grande: 52 };

export const CARD_RATIO_CLASS: Record<CardRatio, string> = { panoramica: "aspect-[16/10]", horizontal: "aspect-[4/3]", cuadrada: "aspect-square", vertical: "aspect-[4/5]" };

export function siteLogos(design: Pick<SiteDesign, "brand"> | null | undefined, base: string, fallback: string | null): { light: string | null; dark: string | null } {
  const brand = design?.brand ?? DEFAULT_BRAND;
  const light = brand.logo_light ? siteImageHref(base, brand.logo_light) : fallback;
  const dark = brand.logo_dark ? siteImageHref(base, brand.logo_dark) : light;
  return { light, dark };
}

export function productGridClass(cards: SiteCards | null | undefined): string {
  return (cards ?? DEFAULT_CARDS).columns === "4" ? "grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" : "grid gap-5 sm:grid-cols-2 lg:grid-cols-3";
}

export const SITE_PAGE_PATHS: Record<SitePageId, string> = {
  destinations: "/destinos",
  tours: "/tours?tipo=tours",
  packages: "/tours?tipo=paquetes",
  experiences: "/tours?tipo=experiencias",
  transfers: "/tours?tipo=traslados",
  offers: "/ofertas",
  tailored: "/viajes-a-medida",
  contact: "/contacto",
  blog: "/blog",
  about: "/nosotros",
  adventures: "/aventuras",
  search: "/buscar",
  account: "/cuenta",
  manage: "/cuenta/mi-reserva",
  changes: "/legal/cancelacion",
  claims: "/libro-reclamaciones",
};

const visibleLinks = (ids: string[], hidden: string[] = []): SiteLink[] => ids.map((id) => ({ id, visible: !hidden.includes(id) }));

export const DEFAULT_NAV_LINKS = visibleLinks(["destinations", "tours", "packages", "experiences", "transfers", "offers", "tailored", "contact", "blog", "about", "adventures"], ["blog", "about", "adventures"]);

export const DEFAULT_FOOTER_LINKS: Record<SiteFooterColumn, SiteLink[]> = {
  explore: visibleLinks(["destinations", "tours", "packages", "experiences", "offers", "tailored", "search"]),
  help: visibleLinks(["account", "manage", "changes", "contact", "about", "blog", "adventures", "claims"]),
};

export function isSitePage(id: string): id is SitePageId {
  return Object.hasOwn(SITE_PAGE_PATHS, id);
}

export function newLinkId(): string {
  return `propio-${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
}

export function resolveSiteLinks(links: SiteLink[], locale: SiteLocale, labels: Partial<Record<SitePageId, string>>): ResolvedSiteLink[] {
  return links.flatMap((link) => {
    if (!link.visible) return [];
    if (isSitePage(link.id)) {
      const label = labels[link.id];
      return label ? [{ key: link.id, path: SITE_PAGE_PATHS[link.id], label, external: false }] : [];
    }
    const href = (link.href ?? "").trim();
    const label = (link.label?.[locale] || link.label?.es || "").trim();
    return label && href ? [{ key: link.id, path: href, label, external: href.startsWith("https://") }] : [];
  });
}

export function isFreeSection(section: SiteHomeSection): section is SiteFreeSection {
  return "type" in section;
}

export function newFreeSectionId(): string {
  return `libre-${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
}

const blank = (): SiteLocalized => ({ es: "", en: "" });

export function newTestimonial(): SiteTestimonial {
  return { quote: blank(), name: "", origin: blank(), href: "", image_id: null };
}

const FREE_STARTERS: Record<FreeSectionType, Partial<SiteFreeSection>> = {
  texto_imagen: { title: { es: "Quiénes somos", en: "Who we are" }, cta_label: blank(), cta_href: "" },
  testimonios: { items: [newTestimonial()] },
  llamada: { title: { es: "¿Listo para tu próximo viaje?", en: "Ready for your next trip?" }, cta_label: { es: "Cotizar mi viaje", en: "Plan my trip" }, cta_href: "/viajes-a-medida", tone: "menu" },
  ubicacion: { title: { es: "Visítanos", en: "Visit us" } },
  servicios: { title: { es: "Lo que hacemos", en: "What we do" } },
  colecciones: { category: "" },
  horarios_hoy: { title: { es: "Salidas de hoy", en: "Today's departures" } },
  mapa_rutas: { product: "" },
  prensa: { title: { es: "Hablan de nosotros", en: "In the press" }, items: [newTestimonial()] },
  clientes: { title: { es: "Confían en nosotros", en: "They trust us" }, items: [newTestimonial()] },
  casos: { title: { es: "Viajes que organizamos", en: "Trips we organized" }, items: [newTestimonial()] },
};

export const DATA_SECTIONS: FreeSectionType[] = ["servicios", "colecciones", "horarios_hoy", "mapa_rutas"];

export const ITEM_SECTIONS: FreeSectionType[] = ["testimonios", "prensa", "clientes", "casos"];

export function newFreeSection(type: FreeSectionType, id: string = newFreeSectionId()): SiteFreeSection {
  return { id, visible: true, type, title: blank(), body: blank(), image_id: null, image_side: "izquierda", cta_label: blank(), cta_href: "", tone: "marca", items: [], address: "", lat: null, lng: null, ...FREE_STARTERS[type] };
}

export function localized(value: SiteLocalized | null | undefined, locale: SiteLocale): string {
  return (value?.[locale] || value?.es || "").trim();
}

export function freeSectionLabel(section: SiteFreeSection, typeLabel: string): string {
  return section.title.es.trim() || (section.type === "colecciones" && section.category?.trim() ? `${typeLabel}: ${section.category.trim()}` : "") || (ITEM_SECTIONS.includes(section.type) && section.items[0]?.name.trim() ? `${typeLabel}: ${section.items.map((item) => item.name.trim()).filter(Boolean).join(", ")}` : typeLabel);
}

export function freeSectionLink(section: SiteFreeSection, locale: SiteLocale): ResolvedSiteLink | null {
  const label = localized(section.cta_label, locale);
  const path = section.cta_href.trim();
  return label && path ? { key: section.id, path, label, external: path.startsWith("https://") } : null;
}

export function freeSectionReady(section: SiteFreeSection, locale: SiteLocale): boolean {
  if (section.type === "texto_imagen") return Boolean(localized(section.title, locale) && localized(section.body, locale));
  if (section.type === "testimonios") return section.items.some((item) => localized(item.quote, locale) && item.name.trim());
  if (section.type === "llamada") return Boolean(localized(section.title, locale));
  if (section.type === "ubicacion") return Boolean(section.address.trim());
  if (section.type === "clientes") return section.items.some((item) => item.name.trim());
  if (section.type === "prensa" || section.type === "casos") return section.items.some((item) => localized(item.quote, locale) && item.name.trim());
  if (section.type === "colecciones") return Boolean(section.category?.trim());
  if (section.type === "mapa_rutas") return Boolean(section.product?.trim());
  return true;
}

export function routeOnPeruMap(stops: { lat: number | null; lng: number | null }[]): boolean {
  const located = stops.filter((stop) => stop.lat !== null && stop.lng !== null);
  return located.length >= 2 && located.every((stop) => insidePeruMap(stop.lat as number, stop.lng as number));
}

export function peruMapPoint(lat: number, lng: number): { x: number; y: number } {
  return { x: Math.min(96, Math.max(4, ((lng + 81.5) / 13) * 100)), y: Math.min(96, Math.max(4, (-lat / 18.5) * 100)) };
}

export function insidePeruMap(lat: number, lng: number): boolean {
  return lat >= -18.5 && lat <= 0 && lng >= -81.5 && lng <= -68.5;
}

export function mapsHref(section: Pick<SiteFreeSection, "address" | "lat" | "lng">): string {
  const query = section.lat !== null && section.lng !== null ? `${section.lat},${section.lng}` : section.address.trim();
  return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(query)}`;
}

export function footerPageLabels(t: SiteText): Record<SitePageId, string> {
  return { ...t.header.links, ...t.footer.exploreLinks, ...t.footer.helpLinks };
}

function fill(value: string, name: string): string {
  return value.split(AGENCY_TOKEN).join(name);
}

export function withTextOverrides(base: SiteText, overrides: Record<string, string> | undefined, name: string): SiteText {
  if (!overrides) return base;
  const entries = Object.entries(overrides).filter(([, value]) => value.trim() !== "");
  if (entries.length === 0) return base;
  const root: Record<string, unknown> = { ...base };
  for (const [path, value] of entries) {
    const keys = path.split(".");
    let node = root;
    let ok = true;
    for (const key of keys.slice(0, -1)) {
      const child = node[key];
      if (child === null || typeof child !== "object") {
        ok = false;
        break;
      }
      node[key] = { ...(child as Record<string, unknown>) };
      node = node[key] as Record<string, unknown>;
    }
    const leaf = keys[keys.length - 1];
    if (!ok || !(leaf in node)) continue;
    const text = fill(value, name);
    node[leaf] = typeof node[leaf] === "function" ? () => text : text;
  }
  return root as SiteText;
}

export function defaultText(base: SiteText, path: string): string {
  let node: unknown = base;
  for (const key of path.split(".")) {
    if (node === null || typeof node !== "object") return "";
    node = (node as Record<string, unknown>)[key];
  }
  if (typeof node === "function") return String((node as (value: string) => string)(AGENCY_TOKEN));
  return typeof node === "string" ? node : "";
}

export const TEXT_GROUPS: { title: string; hint: string; keys: { key: string; label: string; long?: boolean }[] }[] = [
  {
    title: "Cabecera y menú",
    hint: "La frase bajo el nombre de la agencia, el botón para cotizar y el nombre de cada enlace del menú.",
    keys: [
      { key: "header.tagline", label: "Frase bajo el nombre" },
      { key: "header.quote", label: "Botón para cotizar" },
      { key: "header.links.destinations", label: "Enlace a destinos" },
      { key: "header.links.tours", label: "Enlace a tours" },
      { key: "header.links.packages", label: "Enlace a paquetes" },
      { key: "header.links.experiences", label: "Enlace a experiencias" },
      { key: "header.links.transfers", label: "Enlace a traslados" },
      { key: "header.links.offers", label: "Enlace a ofertas" },
      { key: "header.links.tailored", label: "Enlace a viajes a medida" },
      { key: "header.links.contact", label: "Enlace a contacto" },
      { key: "header.links.blog", label: "Enlace al blog" },
      { key: "header.links.about", label: "Enlace a nosotros" },
      { key: "header.links.adventures", label: "Enlace a aventuras" },
    ],
  },
  {
    title: "Encabezado de la portada",
    hint: `Lo primero que lee el visitante. Escribe ${AGENCY_TOKEN} donde quieras que aparezca el nombre de la agencia.`,
    keys: [
      { key: "home.heroTitle", label: "Título principal" },
      { key: "home.heroBody", label: "Texto bajo el título", long: true },
    ],
  },
  {
    title: "Destinos",
    hint: "Encabezado del bloque de destinos de la portada.",
    keys: [
      { key: "home.destinations.eyebrow", label: "Etiqueta" },
      { key: "home.destinations.title", label: "Título" },
      { key: "home.destinations.description", label: "Descripción", long: true },
      { key: "home.destinations.more", label: "Enlace para ver más" },
    ],
  },
  {
    title: "Tours y paquetes destacados",
    hint: "Encabezado del bloque de productos recomendados.",
    keys: [
      { key: "home.featured.eyebrow", label: "Etiqueta" },
      { key: "home.featured.title", label: "Título" },
      { key: "home.featured.description", label: "Descripción", long: true },
      { key: "home.featured.more", label: "Enlace para ver más" },
    ],
  },
  {
    title: "Ofertas vigentes",
    hint: "Encabezado del bloque de promociones del catálogo.",
    keys: [
      { key: "home.offers.eyebrow", label: "Etiqueta" },
      { key: "home.offers.title", label: "Título" },
      { key: "home.offers.description", label: "Descripción", long: true },
    ],
  },
  {
    title: "Salidas grupales",
    hint: "Encabezado del bloque de próximas salidas con cupos.",
    keys: [
      { key: "home.departures.eyebrow", label: "Etiqueta" },
      { key: "home.departures.title", label: "Título" },
      { key: "home.departures.description", label: "Descripción", long: true },
      { key: "home.departures.more", label: "Enlace para ver más" },
    ],
  },
  {
    title: "Por qué elegirnos",
    hint: "Las cuatro tarjetas de confianza de la portada. Escribe {sedes}, {ciudades}, {registro}, {ruc}, {calificacion} u {opiniones} para que se llenen solos con tus datos.",
    keys: [
      { key: "home.priceTitle", label: "Precio por fecha: título" },
      { key: "home.priceText", label: "Precio por fecha: texto", long: true },
      { key: "home.teamTitle", label: "Equipo local: título" },
      { key: "home.teamText", label: "Equipo local: texto", long: true },
      { key: "home.formalTitle", label: "Agencia formal: título" },
      { key: "home.formalText", label: "Agencia formal: texto", long: true },
      { key: "home.reviewsTitle", label: "Opiniones: título" },
      { key: "home.reviewsText", label: "Opiniones: texto", long: true },
      { key: "home.reviewsEmpty", label: "Opiniones: texto sin reseñas", long: true },
    ],
  },
  {
    title: "Opiniones",
    hint: "Encabezado del bloque de reseñas.",
    keys: [
      { key: "home.reviews.eyebrow", label: "Etiqueta" },
      { key: "home.reviews.title", label: "Título" },
      { key: "home.reviews.description", label: "Descripción", long: true },
    ],
  },
  {
    title: "Boletín",
    hint: "La invitación a suscribirse al final de la portada.",
    keys: [
      { key: "newsletter.title", label: "Título" },
      { key: "newsletter.body", label: "Texto", long: true },
    ],
  },
  {
    title: "Pie de página",
    hint: "La presentación de la agencia y los títulos de las columnas.",
    keys: [
      { key: "footer.about", label: "Presentación de la agencia", long: true },
      { key: "footer.explore", label: "Título de la columna Explorar" },
      { key: "footer.help", label: "Título de la columna de ayuda" },
      { key: "footer.contactTitle", label: "Título de la columna de contacto" },
    ],
  },
  {
    title: "Enlaces del pie",
    hint: "El nombre de cada página en las columnas del pie. Es independiente del menú: puedes llamar «Tours» a un enlace arriba y «Tours y excursiones» abajo.",
    keys: [
      { key: "footer.exploreLinks.destinations", label: "Destinos" },
      { key: "footer.exploreLinks.tours", label: "Tours" },
      { key: "footer.exploreLinks.packages", label: "Paquetes" },
      { key: "footer.exploreLinks.experiences", label: "Experiencias" },
      { key: "footer.exploreLinks.transfers", label: "Traslados" },
      { key: "footer.exploreLinks.offers", label: "Ofertas" },
      { key: "footer.exploreLinks.tailored", label: "Viajes a medida" },
      { key: "footer.exploreLinks.search", label: "Buscar por fecha" },
      { key: "footer.helpLinks.account", label: "Mi cuenta" },
      { key: "footer.helpLinks.manage", label: "Gestionar mi reserva" },
      { key: "footer.helpLinks.changes", label: "Cambios y reembolsos" },
      { key: "footer.helpLinks.about", label: "Nosotros" },
      { key: "footer.helpLinks.blog", label: "Blog" },
      { key: "footer.helpLinks.adventures", label: "Aventuras de viajeros" },
      { key: "footer.helpLinks.contact", label: "Contacto" },
      { key: "footer.helpLinks.claims", label: "Libro de Reclamaciones" },
    ],
  },
  {
    title: "Tarjetas de tours",
    hint: "Las frases cortas que acompañan el precio y la fecha en cada tarjeta del catálogo.",
    keys: [
      { key: "cards.perPerson", label: "Bajo el precio por persona" },
      { key: "cards.perVehicle", label: "Bajo el precio de traslados" },
      { key: "cards.nextDeparture", label: "Próxima salida" },
      { key: "cards.daily", label: "Sale todos los días" },
      { key: "cards.confirmation", label: "Plazo de confirmación" },
      { key: "cards.noReviews", label: "Sin reseñas todavía" },
      { key: "cards.book", label: "Botón para reservar" },
    ],
  },
  {
    title: "Contacto",
    hint: "El encabezado de la página de contacto, los motivos del formulario y su botón.",
    keys: [
      { key: "contact.eyebrow", label: "Etiqueta" },
      { key: "contact.title", label: "Título" },
      { key: "contact.description", label: "Descripción", long: true },
      { key: "contact.channels", label: "Título de los canales" },
      { key: "contact.reasons.cotizar", label: "Motivo: cotizar" },
      { key: "contact.reasons.reserva", label: "Motivo: reserva" },
      { key: "contact.reasons.pagos", label: "Motivo: pagos" },
      { key: "contact.reasons.otro", label: "Motivo: otro" },
      { key: "contact.form.send", label: "Botón de enviar" },
    ],
  },
  {
    title: "Nosotros",
    hint: "El encabezado de la página Nosotros y los títulos de sus bloques. El texto principal se escribe en Páginas del sitio.",
    keys: [
      { key: "about.eyebrow", label: "Etiqueta" },
      { key: "about.title", label: "Título" },
      { key: "about.description", label: "Descripción", long: true },
      { key: "about.offices", label: "Título de las oficinas" },
      { key: "about.company", label: "Título de los datos de la empresa" },
      { key: "about.contact", label: "Título del contacto" },
    ],
  },
  {
    title: "Catálogo de tours",
    hint: "El encabezado del catálogo, el de cada tipo de producto y el mensaje cuando un filtro no encuentra nada.",
    keys: [
      { key: "listing.catalogEyebrow", label: "Etiqueta" },
      { key: "listing.allCatalog", label: "Título del catálogo completo" },
      { key: "listing.catalogDescription", label: "Descripción del catálogo", long: true },
      { key: "listing.kinds.tours.title", label: "Tours: título" },
      { key: "listing.kinds.tours.description", label: "Tours: descripción", long: true },
      { key: "listing.kinds.paquetes.title", label: "Paquetes: título" },
      { key: "listing.kinds.paquetes.description", label: "Paquetes: descripción", long: true },
      { key: "listing.kinds.experiencias.title", label: "Experiencias: título" },
      { key: "listing.kinds.experiencias.description", label: "Experiencias: descripción", long: true },
      { key: "listing.kinds.traslados.title", label: "Traslados: título" },
      { key: "listing.kinds.traslados.description", label: "Traslados: descripción", long: true },
      { key: "listing.emptyTitle", label: "Sin resultados: título" },
      { key: "listing.emptyBody", label: "Sin resultados: texto", long: true },
    ],
  },
  {
    title: "Destinos",
    hint: "El encabezado de la página de destinos y el aviso de los destinos sin salidas en línea.",
    keys: [
      { key: "destinations.eyebrow", label: "Etiqueta" },
      { key: "destinations.title", label: "Título" },
      { key: "destinations.description", label: "Descripción", long: true },
      { key: "destinations.tailoredTitle", label: "Destinos a medida: título" },
      { key: "destinations.tailoredBody", label: "Destinos a medida: texto", long: true },
      { key: "destinations.noProducts", label: "Destino sin salidas", long: true },
    ],
  },
  {
    title: "Ofertas",
    hint: "El encabezado de la página de ofertas, sus bloques y el mensaje cuando no hay promociones.",
    keys: [
      { key: "offers.eyebrow", label: "Etiqueta" },
      { key: "offers.title", label: "Título" },
      { key: "offers.description", label: "Descripción", long: true },
      { key: "offers.codesTitle", label: "Título de los códigos" },
      { key: "offers.departuresTitle", label: "Título de las salidas garantizadas" },
      { key: "offers.empty", label: "Sin promociones", long: true },
    ],
  },
  {
    title: "Blog",
    hint: "El encabezado del blog y el mensaje cuando todavía no hay artículos.",
    keys: [
      { key: "blog.eyebrow", label: "Etiqueta" },
      { key: "blog.title", label: "Título" },
      { key: "blog.description", label: "Descripción", long: true },
      { key: "blog.empty", label: "Sin artículos", long: true },
    ],
  },
  {
    title: "Widget de reservas",
    hint: "Lo que lee quien reserva desde el widget instalado en otra web. Los colores salen del widget y el logo, del sitio.",
    keys: [
      { key: "widget.eyebrow", label: "Etiqueta" },
      { key: "widget.catalogTitle", label: "Título del catálogo" },
      { key: "widget.continue", label: "Botón para continuar" },
      { key: "widget.handoffNote", label: "Aviso antes de pagar", long: true },
      { key: "widget.reviewsTitle", label: "Título de las reseñas" },
    ],
  },
];
