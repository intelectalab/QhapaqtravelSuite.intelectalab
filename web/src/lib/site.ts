import type { SiteBannerData, SiteDesign } from "@/lib/site-design";
import type { GatewayInfo } from "@/lib/payment-gateway";
import type { TemplatePreview } from "@/lib/templatePreview";

export interface Money {
  amount: number;
  currency: string;
}

export interface Option {
  value: string;
  label: string;
  count?: number;
}

export interface SiteSede {
  id: string;
  name: string;
  city: string | null;
  address: string;
  phone: string | null;
  is_main: boolean;
}

export interface SiteProfile {
  agency: {
    subdomain: string;
    name: string;
    legal_name: string;
    ruc: string;
    initials: string;
    logo: string | null;
    address: string;
    phone: string | null;
    email: string | null;
    web: string | null;
    registry: string | null;
    emergency_phone?: string | null;
    payment_methods?: string[];
    whatsapp?: { number: string | null; url: string; source: "inbox" | "site" } | null;
  };
  hours?: { summary: { es: string; en: string }; open_now: boolean; next_open: string; timezone: string };
  branding: { brand: string; accent: string; menu: string };
  design: SiteDesign;
  preview?: boolean;
  templatePreview?: TemplatePreview;
  sedes: SiteSede[];
  fx: { rate: number; date: string } | null;
  currency?: SiteCurrencySettings;
  banner: SiteBannerData | null;
  policies: { cancel: string | null; modify: string | null; refund: string | null; hold_minutes: number };
  claims_days: number;
}

export const SITE_CURRENCY_COOKIE = "qts_site_currency";

export interface SiteCurrencyOption {
  code: string;
  name: string;
  symbol: string;
  charge: boolean;
  rate: number;
}

export interface SiteCurrencySettings {
  currencies: SiteCurrencyOption[];
  margin_pct: number;
  charge_multi: boolean;
  multicurrency?: boolean;
}

const PAYABLE_CURRENCIES = ["PEN", "USD"];

function payable(settings: SiteCurrencySettings): SiteCurrencyOption[] {
  return settings.multicurrency === false ? [] : settings.currencies.filter((item) => item.charge && PAYABLE_CURRENCIES.includes(item.code));
}

export function localCurrency(settings: SiteCurrencySettings | null | undefined, chosen: string | null): string | undefined {
  if (!settings || !chosen) return undefined;
  const options = payable(settings);
  return (options.find((item) => item.code === chosen) ?? options.find((item) => item.code === "USD"))?.code;
}

export function widgetCurrency(settings: SiteCurrencySettings | null | undefined, wanted: string): (SiteCurrencySettings & { selected: string; local: string }) | null {
  if (!settings) return null;
  const currencies = payable(settings);
  const selected = currencies.find((item) => item.code === wanted) ?? currencies[0];
  return selected ? { ...settings, currencies, selected: selected.code, local: selected.code } : null;
}

export function convertForDisplay(amount: number, from: string, to: string, settings: SiteCurrencySettings): number | null {
  if (from === to) return amount;
  const source = settings.currencies.find((item) => item.code === from)?.rate;
  const target = settings.currencies.find((item) => item.code === to)?.rate;
  if (!source || !target) return null;
  return ((amount * source) / target) * (1 + settings.margin_pct / 100);
}

export interface Rating {
  avg: number;
  count: number;
  verified: boolean;
}

export interface Departure {
  price_local?: Money | null;
  ref: string;
  date: string;
  time: string;
  capacity: number;
  sold: number;
  spots: number;
  guaranteed: boolean;
  meeting_point: string;
  status: string;
  price?: Money | null;
  bookable?: boolean;
  product?: { slug: string; name: string; destination: string };
}

export interface Promotion {
  name: string;
  kind: string;
  value: number;
  percent: boolean;
  code: string | null;
  min_pax: number | null;
  ends_at: string;
}

export interface SeasonTag {
  name: string;
  type?: string;
  factor: number;
  level: "alta" | "media" | "baja" | "especial";
}

export interface SiteImage {
  url: string;
  alt: string;
}

export interface ProductCard {
  image?: SiteImage | null;
  slug: string;
  name: string;
  summary: string | null;
  type: string;
  kind: string;
  category: string;
  destination: { name: string; slug: string | null };
  duration: string;
  days: number;
  modality: string;
  difficulty: string | null;
  languages: string[];
  rating: Rating | null;
  from_local?: Record<string, { amount: number; currency: string; list: number | null }>;
  from: Money | null;
  from_date?: string | null;
  from_season?: { name: string; factor: number; discount_pct?: number | null } | null;
  list: number | null;
  first_date: string | null;
  next_departure: Departure | null;
  daily: boolean;
  featured: boolean;
  tags: { key: string; label: string }[];
  on_date?: { date: string; spots: number | null; season: SeasonTag | null };
  promotion?: Promotion | null;
  content_locale?: string;
}

export interface DestinationCard {
  image?: SiteImage | null;
  slug: string;
  name: string;
  tagline: string | null;
  altitude: string | null;
  type: string;
  count: number;
  from: Money | null;
  content_locale?: string;
}

export interface Review {
  author: string;
  country: string | null;
  date: string;
  stars: number;
  title: string | null;
  body: string | null;
  reply: string | null;
  lang: string;
  source: string;
  verified: boolean;
  product: { name: string; slug: string } | null;
}

export interface ReviewBlock {
  average: number | null;
  count: number;
  verified: number;
  distribution: Record<string, number>;
  items: Review[];
}

export interface HomeData {
  search: { destinations: Option[]; kinds: Option[] };
  destinations: DestinationCard[];
  featured: ProductCard[];
  offers: ProductCard[];
  departures: Departure[];
  reviews: ReviewBlock;
  stats: { products: number; destinations: number; departures: number };
  kinds?: KindSummary[];
  collections?: { category: string; count: number; items: ProductCard[] }[];
  today?: Departure[];
  routes?: SiteRoute[];
}

export interface SiteRoute {
  slug: string;
  name: string;
  stops: { name: string; lat: number | null; lng: number | null }[];
}

export interface KindSummary {
  kind: string;
  count: number;
  from: Money | null;
  image: SiteImage | null;
}

export interface PostSummary {
  slug: string;
  title: string;
  excerpt: string;
  published_at: string | null;
  author: string | null;
  minutes: number;
  cover: { id: string; alt: string | null } | null;
  category?: { slug: string; name: string } | null;
  locale?: string;
  locales?: string[];
}

export interface PostCategory {
  slug: string;
  name: string;
  description: string | null;
  count: number;
}

export interface PostDetail extends PostSummary {
  body: string;
  seo: { title: string | null; description: string | null };
  related: PostSummary[];
}

export interface SitePage {
  slug: string;
  title: string;
  type: string;
  body: string;
  source: "cms" | "agency";
  updated_at: string | null;
  seo: { title: string | null; description: string | null };
}

export interface AboutData {
  slug: "nosotros";
  body: string | null;
  stats: { products: number; destinations: number; trips: number; rating: { avg: number; count: number } | null };
}

export interface OffersData {
  offers: ProductCard[];
  codes: { code: string; name: string; value: number; percent: boolean; ends_at: string; product: { slug: string; name: string } }[];
  departures: Departure[];
}

export interface DestinationDetail {
  destination: DestinationCard & {
    description: string | null;
    climate: string | null;
    lat: number | null;
    lng: number | null;
    faqs: { q: string; a: string }[];
    region: string;
  };
  months: { month: string; season: { name: string; level: SeasonTag["level"]; factor: number } | null }[];
  special: { name: string; from: string; to: string; factor: number }[];
  products: ProductCard[];
  reviews: ReviewBlock;
}

export interface ListingFacets {
  destinations: Option[];
  kinds: Option[];
  categories: Option[];
  difficulties: Option[];
  languages: Option[];
  modalities: Option[];
  durations: Option[];
  sorts: Option[];
}

export interface ListingData {
  items: ProductCard[];
  total: number;
  destination: { slug: string; name: string } | null;
  facets: ListingFacets;
  fx: number;
  nearby_dates?: { date: string; count: number }[];
}

export interface CalendarDay {
  date: string;
  status: string;
  label: string;
  sellable: boolean;
  price: number | null;
  child: number | null;
  list: number | null;
  currency: string | null;
  season: SeasonTag | null;
  spots: number | null;
  time: string | null;
  note: string | null;
}

export interface CalendarMonth {
  month: string;
  pax: number;
  days: CalendarDay[];
  min: number | null;
  currency: string | null;
}

export interface ItineraryDay {
  day: number;
  title: string;
  items: { time: string | null; activity: string; type: string | null; location: string | null }[];
}

export interface RangeSummary {
  code: string;
  from: string;
  to: string;
  status: "disponible" | "cerrado" | "agotado";
  note: string | null;
}

export interface ProductDetail {
  product: ProductCard & {
    description: string | null;
    seo: { title: string; description: string | null };
    pickup: string | null;
    group: { min: number; max: number };
    ages: { min: number; max: number; children: boolean; infants: boolean };
    pax_rules?: { adult_min_age: number; child_min_age: number; child_max_age: number; infant_max_age: number; infant_pays: boolean; children_ratio?: { adults: number; children: number } | null };
    advance_days: number;
    breadcrumbs: { name: string; slug: string }[];
    promotions: Promotion[];
    media: { url: string; alt: string }[];
  };
  itinerary: ItineraryDay[];
  inclusions: string[];
  exclusions: string[];
  requirements: { category: string | null; text: string }[];
  policies: Record<string, string>;
  faqs: { q: string; a: string }[];
  departures: Departure[];
  calendar: CalendarMonth[];
  ranges?: RangeSummary[];
  booking: BookingConfig;
  reviews: ReviewBlock;
  related: ProductCard[];
}

export type QuoteLineKind = "base" | "addon" | "lodging" | "surcharge" | "option" | "tour" | "transport";

export type TripCategory = "base" | "lodging" | "tour" | "transport" | "addon" | "surcharge";

export interface TripLeg {
  leg_id: string;
  city: string;
  nights: number;
  min_nights: number;
  max_nights: number;
  check_in: string | null;
  check_out: string | null;
}

export interface TripTransport {
  id: string;
  name: string;
  mode: string;
  mode_label: string;
  from_leg_id: string;
  to_leg_id: string | null;
  pricing: "pax" | "vehiculo";
  currency: string;
  price_adult: string | null;
  price_child: string | null;
  hours: string | null;
  vehicles: { name: string; max_pax: number; price: string }[];
}

export interface TripConfig {
  currency: string;
  legs: {
    id: string;
    city: string;
    nights: number;
    min_nights: number;
    max_nights: number;
    seasonal: boolean;
    tours: { id: string; name: string; day_offset: number; time: string; hours: string; currency: string; price_adult: string; price_child: string; min_age: number | null; children_rule?: "all" | "ask" | "none" }[];
    local: TripTransport[];
    arrivals: TripTransport[];
  }[];
}

export interface QuoteLine {
  key: string;
  kind: QuoteLineKind;
  label: string;
  qty: number;
  unit: string;
  amount: string;
  removable: boolean;
  removed: boolean;
  meta?: Record<string, unknown>;
}

export type PaymentMode = "total" | "adelanto" | "pagar_despues";

export interface LodgingChoice {
  leg_id: string;
  hotel_id: string;
  rooms: { type: string; qty: number }[];
}

export interface BookingExtras {
  addons: { id: string; qty?: number }[];
  lodging: LodgingChoice[];
  no_lodging: boolean;
  options: { group: string; label: string }[];
  removed: string[];
  nights?: Record<string, number>;
  tours?: string[];
  transport?: string[];
  tour_children?: Record<string, number>;
}

export const NO_EXTRAS: BookingExtras = { addons: [], lodging: [], no_lodging: false, options: [], removed: [], nights: {}, tours: [], transport: [] };

export interface Quote {
  date: string;
  currency: string;
  season: SeasonTag | null;
  lines: QuoteLine[];
  subtotal: string;
  discount: { label: string; amount: string; code: string | null } | null;
  adjustments?: { key: string; label: string; amount: string }[];
  total: string;
  list_total: string | null;
  tax?: { pct: string; included: boolean; taxable: string; tax: string; total: string } | null;
  own_price?: boolean;
  converted?: boolean;
  extras_total: string;
  extras: BookingExtras;
  modes: PaymentMode[];
  payment_mode: PaymentMode;
  deposit_pct: number;
  deposit: string;
  balance: string;
  balance_due: string | null;
  hold_hours: number | null;
  rooms: number;
  nights: number;
  warnings: string[];
  can_remove: boolean;
  spots: number | null;
  departure: Departure | null;
  pax: { adults: number; children: number; infants: number };
  quote_token?: string;
  legs?: TripLeg[];
  trip_end?: string | null;
  by_category?: Record<TripCategory, string> | null;
}

export interface BookingAddon {
  id: string;
  name: string;
  category: string | null;
  price: string;
  currency: string;
  per: "pax" | "reserva";
  applies_to: string[];
  optional: boolean;
}

export interface BookingHotel {
  id: string;
  name: string;
  category: string | null;
  rooms: { type: string; capacity: number; price: string }[];
}

export interface BookingConfig {
  options: { group: string; options: { label: string; delta: string }[] }[];
  addons: BookingAddon[];
  lodging: { optional: boolean; currency: string; note: string | null; nights: number; legs: { id: string; city: string; nights: number; hotels: BookingHotel[] }[] } | null;
  pickup: { required: boolean; ask_flight: boolean; points: { label: string; kind: string; requires_address: boolean }[] } | null;
  payment: { modes: PaymentMode[]; deposit_pct: number; balance_due_days: number; hold_hours: number | null };
  can_remove: boolean;
  trip?: TripConfig | null;
}

export interface ReviewWidgetFeed {
  settings: { sources: string[]; min_rating: number; count: number; layout: "lista" | "cuadricula" };
  sources: { provider: string; name: string; rating: number | null; count: number }[];
  items: { id: string; author: string; date: string; rating: number; title: string | null; body: string | null; lang: string | null; url: string | null; product: string | null; source: { provider: string; name: string } }[];
}

export interface FormOptions {
  sedes: Option[];
  search: { destinations: Option[]; kinds: Option[] };
}

export interface SiteFormState {
  status: "idle" | "error" | "done";
  message?: string;
  errors?: Record<string, string>;
  data?: Record<string, unknown>;
}

export const IDLE: SiteFormState = { status: "idle" };

export const LISTING_KEYS = ["destino", "tipo", "fecha", "viajeros", "duracion", "precio_min", "precio_max", "categoria", "dificultad", "idioma", "modalidad", "orden", "q"] as const;

export type ListingKey = (typeof LISTING_KEYS)[number];

export const SEASON_LABEL: Record<SeasonTag["level"], string> = {
  alta: "Temporada alta",
  media: "Temporada media",
  baja: "Temporada baja",
  especial: "Fecha especial",
};

export const SEASON_TONE: Record<SeasonTag["level"], "t3" | "t1" | "t4" | "t2"> = {
  alta: "t3",
  media: "t1",
  baja: "t4",
  especial: "t2",
};

export const LANGUAGE_LABEL: Record<string, string> = { ES: "Español", EN: "Inglés", DE: "Alemán", FR: "Francés", PT: "Portugués", IT: "Italiano" };

const PHOTO_KEY = /^upload:([0-9a-f-]{36})$/i;

export function resolvePhotoKeys<T>(data: T, base: string): T {
  if (typeof data === "string") {
    const match = PHOTO_KEY.exec(data);
    return (match ? siteHref(base, `/foto/${match[1]}`) : data) as T;
  }
  if (Array.isArray(data)) return data.map((item) => resolvePhotoKeys(item, base)) as T;
  if (data !== null && typeof data === "object") return Object.fromEntries(Object.entries(data).map(([key, value]) => [key, resolvePhotoKeys(value, base)])) as T;
  return data;
}

export function siteHref(base: string, path = ""): string {
  const clean = path.startsWith("/") || path === "" ? path : `/${path}`;
  return `${base}${clean}` || "/";
}

export function hueFor(seed: string): number {
  let hash = 0;
  for (const char of seed) hash = (hash * 31 + char.charCodeAt(0)) % 360;
  return hash;
}

export function listingQuery(params: Partial<Record<ListingKey, string>>): string {
  const query = new URLSearchParams();
  for (const key of LISTING_KEYS) {
    const value = params[key];
    if (value) query.set(key, value);
  }
  const text = query.toString();
  return text ? `?${text}` : "";
}

export function pickListing(search: Record<string, string | string[] | undefined>): Partial<Record<ListingKey, string>> {
  const picked: Partial<Record<ListingKey, string>> = {};
  for (const key of LISTING_KEYS) {
    const value = search[key];
    const single = Array.isArray(value) ? value[0] : value;
    if (single) picked[key] = single;
  }
  return picked;
}

export function daysUntil(iso: string, from = new Date()): number {
  const target = new Date(`${iso}T23:59:59-05:00`).getTime();
  return Math.max(0, Math.ceil((target - from.getTime()) / 86_400_000));
}

export interface CartLine {
  line: number;
  product: { slug: string; name: string };
  date: string;
  pax: { adults: number; children: number; infants: number };
  source: "sitio" | "widget";
  quote: Omit<Quote, "pax"> | null;
  error: string | null;
  cancellation: string | null;
  hold: { ref: string; status: "hold" | "expirada"; expires_at: string } | null;
}

export interface SiteCart {
  code: string | null;
  lock_version?: number;
  promo: string | null;
  items: CartLine[];
  totals: { currency: string; subtotal: string; discount: string; total: string }[];
  hold_minutes: number;
  fx: number;
}

export function cartCurrency(cart: Pick<SiteCart, "totals"> | null | undefined): string | null {
  return cart?.totals[0]?.currency ?? null;
}

export interface CardSurcharge {
  amount: string;
  total: string;
}

export interface CheckoutTerms {
  currency: string;
  total: string;
  modes: { value: "total" | "adelanto" | "pagar_despues"; label: string; amount: string; balance?: string; balance_due?: string; pct?: number; hold_hours?: number; hold_until?: string; card_surcharge?: CardSurcharge | null }[];
  adelanto_unavailable: string | null;
  methods: { value: string; label: string; currency?: string | null; available?: boolean; note?: string | null }[];
  bank_accounts: { bank: string | null; name: string; currency: string; account_number: string; cci: string | null }[];
  gateway?: GatewayInfo;
  group: { adt: number; chd: number; inf: number };
  first_date: string;
  companions: { when: string; require_document: boolean };
  altitude: { product: string; max_altitude: number }[];
  items: {
    line: number;
    product: { id: string; slug: string; name: string; min_age: number };
    date: string;
    pax: { adt: number; chd: number; inf: number };
    total: string;
    deposit_pct: number;
    deposit: string;
    balance_due: string;
    payment_note: string | null;
    pickup: { points: { label: string; kind: string; requires_address: boolean }[]; ask_flight: boolean; text: string | null } | null;
    comments: number | null;
    cancellation: { text: string; tiers: string } | null;
  }[];
}

export const TEST_CARDS: Record<string, "ok" | "51"> = { "4111111111111111": "ok", "5555555555554444": "ok", "378282246310005": "ok", "36227206271667": "ok", "4000000000000002": "51" };

export function tokenizeCard(raw: string): { token: string; masked: string; valid: boolean } {
  const digits = raw.replace(/\D/g, "");
  let sum = 0;
  for (let i = 0; i < digits.length; i++) {
    let digit = Number(digits[digits.length - 1 - i]);
    if (i % 2 === 1) {
      digit *= 2;
      if (digit > 9) digit -= 9;
    }
    sum += digit;
  }
  const valid = digits.length >= 13 && digits.length <= 19 && sum % 10 === 0;
  const last4 = digits.slice(-4).padStart(4, "0");
  const code = TEST_CARDS[digits] ?? "14";
  return { token: `tok_${code}_${last4}`, masked: `•••• ${last4}`, valid };
}

export interface SiteOrder {
  code: string;
  status: string;
  ordered_at: string;
  customer: { name: string; email: string };
  total: string;
  discount: string;
  currency: string;
  hold_expires_at: string | null;
  pay_mode: "total" | "anticipo";
  deposit_pct: number;
  amount_due_now: string;
  balance_due_date: string | null;
  pay_later?: boolean;
  due: string;
  card_surcharge?: CardSurcharge | null;
  methods: { value: string; label: string }[];
  gateway?: GatewayInfo;
  bank_accounts: CheckoutTerms["bank_accounts"];
  proof?: { uploaded_at: string; file_name: string; count: number } | null;
  auto_cancel_at?: string | null;
  passengers: { name: string; type: string }[];
  attempts: { at: string; method: string; card: string | null; operation: string | null; result: "aprobado" | "rechazado" | "por_validar"; code: string | null; message: string | null; amount: string | null; currency: string | null }[];
  reservations: {
    code: string;
    status: string;
    title: string;
    date: string;
    total: string;
    currency: string;
    services: { name: string; date: string; time: string | null; pax: number; status: string; confirmation: string | null }[];
    receivables: { code: string; kind: string; concept: string; amount: string; paid: string; currency: string; status: string; due_date: string }[];
    vouchers: { code: string; label: string; date: string; status: string }[];
  }[];
}

export interface ChatMessage {
  from: "contacto" | "asesor" | "sistema";
  author: string | null;
  body: string;
  at: string;
}

export function cartCookie(agencia: string): string {
  return `kipucontrol_cart_${agencia}`;
}

export function orderCookie(code: string): string {
  return `kipucontrol_order_${code}`;
}

export const SITE_COUNTRIES = ["Perú", "Argentina", "Bolivia", "Brasil", "Chile", "Colombia", "Ecuador", "México", "Estados Unidos", "Canadá", "España", "Francia", "Alemania", "Reino Unido", "Italia", "Otro"].map((value) => ({ value, label: value }));

export const SITE_DOC_TYPES = [{ value: "DNI", label: "DNI" }, { value: "CE", label: "Carné ext." }, { value: "Pasaporte", label: "Pasaporte" }];

export const WISHLIST_STORAGE_KEY = "qts_site_wishlist";

export function accountCookie(agencia: string): string {
  return `kipucontrol_account_${agencia}`;
}

export interface AccountMoney {
  currency: string;
  amount: string;
}

export interface AccountMe {
  code: string;
  name: string;
  email: string | null;
  login_email: string;
  phone: string | null;
  country: string | null;
  city: string | null;
  document: string | null;
  birth_date: string | null;
  locale: string;
  verified: boolean;
  newsletter: boolean;
  passenger: boolean;
  arco_types: { value: string; label: string; days: number }[];
  arco_requests: { code: string; subject: string; status: string; due_date: string | null; created_at: string; resolution: string | null }[];
  portal_url: string;
}

export interface AccountReservation {
  code: string;
  title: string;
  status: string;
  from: string;
  to: string;
  total: string;
  currency: string;
  balance: AccountMoney[];
  vouchers: number;
  order: string | null;
}

export interface AccountReceivable {
  code: string;
  kind: string;
  concept: string;
  reservation: string;
  reservation_title: string;
  amount: string;
  paid: string;
  pending: string;
  payable: string;
  card_surcharge?: CardSurcharge | null;
  currency: string;
  due_date: string;
  status: string;
  can_pay: boolean;
}

export interface AccountVoucher {
  code: string;
  label: string;
  date: string;
  status: string;
  reservation: string;
}

export interface AccountReservationDetail {
  code: string;
  title: string;
  status: string;
  from: string;
  to: string;
  total: string;
  currency: string;
  order: string | null;
  services: { name: string; date: string; time: string | null; pax: number; status: string; confirmation: string | null }[];
  passengers: { name: string; type: string; pending: boolean; lead: boolean }[];
  receivables: AccountReceivable[];
  vouchers: AccountVoucher[];
  payments: { code: string; method: string; amount: string; currency: string; status: string; date: string; proof_at?: string | null; can_upload_proof?: boolean }[];
}

export interface AccountReceivables {
  items: AccountReceivable[];
  totals: { payable: AccountMoney[]; pending: AccountMoney[] };
  by_tour?: { code: string; title: string; amounts: AccountMoney[] }[];
  split_hint?: string;
  methods: { value: string; label: string }[];
  bank_accounts: CheckoutTerms["bank_accounts"];
}

export interface WidgetConfig {
  agency: { subdomain: string; name: string };
  product: { code: string; slug: string; name: string } | null;
  defaults: { lang: "es" | "en"; currency: "PEN" | "USD"; theme: string; radius: number; reviews: boolean };
  products: { code: string; slug: string; name: string; category: string; destination: string }[];
  domains: string[];
  site_url: string;
}

export interface WidgetHandoff {
  code: string;
  total: string;
  currency: string;
  expires_at: string;
  checkout_url: string;
}

export interface ReviewInvite {
  code: string;
  agency: string;
  traveler: string;
  trip: { code: string; title: string; from: string | null; to: string | null };
  expires_at: string;
  subratings: { key: string; label: string }[];
  items: { product: { code: string; name: string }; date: string; eligible: boolean; reason: string | null; review: { code: string; stars: number; title: string; status: string } | null }[];
}
