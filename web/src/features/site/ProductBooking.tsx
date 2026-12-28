"use client";

import { BedDouble, CalendarDays, ChevronLeft, ChevronRight, Loader2, MessageSquareText, ShoppingBag, Tag, TicketPercent, TriangleAlert } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { createContext, useContext, useEffect, useMemo, useRef, useState, useTransition, type ReactNode } from "react";
import { addToCart, loadMonth, quoteProduct } from "@/app/(sitio)/sitio/[agencia]/actions";
import { cn } from "@/lib/cn";
import { trackSiteEvent } from "@/lib/site-analytics";
import { BOTTOM_BAR_INSET, useBottomInset } from "@/lib/useBottomInset";
import { capitalize, formatDate, formatMoney, monthName } from "@/lib/format";
import { listingQuery, NO_EXTRAS, type BookingConfig, type BookingExtras, type CalendarDay, type CalendarMonth, type PaymentMode, type ProductDetail, type Quote, type QuoteLine, type RangeSummary } from "@/lib/site";
import { QuoteLines, TripCategories } from "./QuoteLines";
import { Stepper } from "./SearchBar";
import { useSite } from "./SiteContext";
import { Referential, useLocalCurrency } from "./SiteMoney";

interface Pax {
  adults: number;
  children: number;
  infants: number;
}

interface BookingValue {
  slug: string;
  product: ProductDetail["product"];
  config: BookingConfig;
  extras: BookingExtras;
  setExtras: (extras: BookingExtras) => void;
  mode: PaymentMode | null;
  setMode: (mode: PaymentMode | null) => void;
  date: string | null;
  setDate: (date: string | null) => void;
  pax: Pax;
  setPax: (pax: Pax) => void;
  days: Map<string, CalendarDay>;
  months: CalendarMonth[];
  setMonths: (months: CalendarMonth[]) => void;
  ranges: RangeSummary[];
}

const BookingContext = createContext<BookingValue | null>(null);

export function useBooking(): BookingValue {
  const value = useContext(BookingContext);
  if (!value) throw new Error("BookingProvider requerido");
  return value;
}

const RANGE_DOT: Record<RangeSummary["status"], string> = {
  disponible: "bg-ok",
  cerrado: "bg-bad",
  agotado: "bg-fg-3",
};

function rangeDate(iso: string, locale: string): string {
  return new Intl.DateTimeFormat(locale, { day: "2-digit", month: "short", timeZone: "UTC" }).format(new Date(`${iso}T12:00:00Z`)).replace(/\./g, "");
}

const LEVEL_RING: Record<string, string> = {
  alta: "before:bg-t3",
  media: "before:bg-t1",
  baja: "before:bg-t4",
  especial: "before:bg-t2",
};

function compactMoney(amount: number, currency: string | null): string {
  const symbol = currency === "USD" ? "US$" : "S/";
  return `${symbol}${amount >= 1000 ? `${(amount / 1000).toFixed(1)}k` : Math.round(amount)}`;
}

export function fromPrice(product: Pick<ProductDetail["product"], "from" | "from_local" | "list">, currency: string | undefined): { amount: number; currency: string; list: number | null } | null {
  const local = currency ? product.from_local?.[currency] : undefined;
  return local ?? (product.from ? { ...product.from, list: product.list } : null);
}

function shiftMonth(month: string, delta: number): string {
  const [year, m] = month.split("-").map(Number);
  const date = new Date(Date.UTC(year, m - 1 + delta, 1));
  return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, "0")}`;
}

export function initialExtras(config: BookingConfig | undefined, seats: number): BookingExtras {
  if (!config) return NO_EXTRAS;
  const lodging = config.lodging && !config.lodging.optional
    ? config.lodging.legs.flatMap((leg) => {
        const pick = leg.hotels.flatMap((hotel) => hotel.rooms.filter((room) => room.capacity >= 2).map((room) => ({ hotel, room }))).sort((a, b) => Number(a.room.price) - Number(b.room.price))[0];
        return pick ? [{ leg_id: leg.id, hotel_id: pick.hotel.id, rooms: [{ type: pick.room.type, qty: Math.max(1, Math.ceil(seats / pick.room.capacity)) }] }] : [];
      })
    : [];
  return { ...NO_EXTRAS, lodging, no_lodging: Boolean(config.lodging?.optional), options: config.options.map((group) => ({ group: group.group, label: group.options[0]?.label ?? "" })).filter((option) => option.label !== "") };
}

export function BookingProvider({ detail, initialDate, children }: { detail: ProductDetail; initialDate?: string; children: ReactNode }) {
  const product = detail.product;
  const [months, setMonths] = useState<CalendarMonth[]>(detail.calendar);
  const days = useMemo(() => new Map(months.flatMap((month) => month.days.map((day) => [day.date, day] as const))), [months]);
  const initial = initialDate && days.get(initialDate)?.sellable ? initialDate : null;
  const [date, setDate] = useState<string | null>(initial);
  const [pax, setPax] = useState<Pax>({ adults: Math.max(1, Math.min(2, product.group.max)), children: 0, infants: 0 });
  const config = detail.booking;
  const [extras, setExtras] = useState<BookingExtras>(() => initialExtras(config, Math.max(1, Math.min(2, product.group.max))));
  const [mode, setMode] = useState<PaymentMode | null>(null);

  return <BookingContext.Provider value={{ slug: product.slug, product, config, extras, setExtras, mode, setMode, date, setDate, pax, setPax, days, months, setMonths, ranges: detail.ranges ?? [] }}>{children}</BookingContext.Provider>;
}

export function AvailabilityCalendar() {
  const { agencia, t, dateLocale, locale } = useSite();
  const { slug, date, setDate, pax, months, setMonths, ranges } = useBooking();
  const [index, setIndex] = useState(0);
  const [loading, startLoading] = useTransition();
  const [notice, setNotice] = useState<string | null>(null);
  const currency = useLocalCurrency();
  const seats = Math.min(CALENDAR_MAX_SEATS, Math.max(1, pax.adults + pax.children));
  const wanted = `${seats}|${currency ?? ""}`;
  const lastWanted = useRef(wanted);

  useEffect(() => {
    if (lastWanted.current === wanted) return;
    const timer = setTimeout(() => {
      lastWanted.current = wanted;
      setNotice(null);
      startLoading(async () => {
        const loaded = await Promise.all(months.map((month) => loadMonth(agencia, slug, month.month, seats, currency)));
        if (lastWanted.current !== wanted) return;
        setMonths(loaded.map((month, i) => month ?? months[i]));
      });
    }, QUOTE_DELAY);
    return () => clearTimeout(timer);
  }, [wanted, seats, currency, agencia, slug, months, setMonths]);

  const visible = months.slice(index, index + 2);
  const go = (delta: number) => {
    const target = index + delta;
    if (target < 0) return;
    if (target + 1 < months.length) {
      setIndex(target);
      return;
    }
    startLoading(async () => {
      const next = await loadMonth(agencia, slug, shiftMonth(months[months.length - 1].month, 1), seats, currency);
      if (next) {
        setMonths([...months, next]);
        setIndex(target);
      }
    });
  };

  return (
    <div data-testid="bk-calendar" className="rounded-card border border-line bg-surface p-4 shadow-card sm:p-5">
      <div className="mb-4 flex items-center justify-between gap-3">
        <p className="text-[13px] text-fg-2">
          {t.booking.pricePerAdult} <b className="text-fg">{t.booking.travelers(seats)}</b>
        </p>
        <div className="flex items-center gap-1">
          {loading && <Loader2 size={16} className="animate-spin text-fg-3" />}
          <button type="button" onClick={() => go(-1)} disabled={index === 0 || loading} aria-label={t.booking.prevMonth} className="grid h-9 w-9 place-items-center rounded-xl border border-line text-fg-2 transition hover:border-accent hover:text-accent disabled:opacity-40">
            <ChevronLeft size={17} />
          </button>
          <button type="button" onClick={() => go(1)} disabled={loading || index >= 10} aria-label={t.booking.nextMonth} data-testid="bk-month-next" className="grid h-9 w-9 place-items-center rounded-xl border border-line text-fg-2 transition hover:border-accent hover:text-accent disabled:opacity-40">
            <ChevronRight size={17} />
          </button>
        </div>
      </div>
      <div className={cn("grid gap-6 transition-opacity md:grid-cols-2", loading && "opacity-60")}>
        {visible.map((month) => (
          <MonthGrid
            key={month.month}
            month={month}
            selected={date}
            onSelect={(day) => {
              trackSiteEvent("select_date", { item_id: slug, date: day.date, adults: pax.adults, children: pax.children, available: day.sellable, source: "ficha" });
              setNotice(day.sellable ? null : t.booking.dayNotice(capitalize(formatDate(day.date, "long", dateLocale)), day.label, day.spots));
              if (day.sellable) setDate(day.date);
            }}
          />
        ))}
      </div>
      {notice && (
        <p data-testid="bk-day-notice" role="status" className="mt-3 flex items-start gap-1.5 rounded-xl bg-surface-2 px-3 py-2 text-[12.5px] text-fg-2">
          <TriangleAlert size={14} className="mt-0.5 flex-none text-warn" />
          {notice}
        </p>
      )}
      <ul className="mt-5 flex flex-wrap gap-x-4 gap-y-2 border-t border-line pt-4 text-[11.5px] text-fg-3">
        {(["baja", "media", "alta", "especial"] as const).map((level) => (
          <li key={level} className={cn("relative inline-flex items-center pl-3.5 before:absolute before:left-0 before:top-1/2 before:h-2 before:w-2 before:-translate-y-1/2 before:rounded-full", LEVEL_RING[level])}>
            {t.seasons[level]}
          </li>
        ))}
        <li className="inline-flex items-center gap-1.5">
          <span className="h-2 w-2 rounded-full bg-warn" />
          {t.booking.lastSpots}
        </li>
        <li className="inline-flex items-center gap-1.5">
          <span className="h-2 w-4 rounded-full bg-surface-2" />
          {t.booking.unavailable}
        </li>
      </ul>
      {ranges.length > 0 && (
        <div data-testid="bk-ranges-summary" className="mt-3 border-t border-line pt-3">
          <p className="mb-2 text-[11.5px] font-semibold text-fg-2">{t.booking.rangesTitle}</p>
          <ul className="flex flex-wrap gap-1.5">
            {ranges.map((range) => (
              <li key={range.code} data-testid={`bk-range:${range.code}`} title={range.note ?? undefined} className="inline-flex max-w-full items-center gap-1.5 whitespace-nowrap rounded-full border border-line px-2.5 py-1 text-[11.5px] text-fg-2 transition hover:border-accent">
                <span className={cn("h-1.5 w-1.5 flex-none rounded-full", RANGE_DOT[range.status])} />
                <b className="font-semibold text-fg">{t.booking.rangeStatus[range.status]}</b>
                {t.booking.rangeSpan(rangeDate(range.from, dateLocale), rangeDate(range.to, dateLocale))}
                {range.note && locale === "es" && <span className="min-w-0 truncate text-fg-3">· {range.note}</span>}
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}

const SOLD_OUT = ["agotado", "sin_cupo"];

const PAX_LIMITS = { adults: 40, children: 20, infants: 10 };

const QUOTE_DELAY = 250;

const CALENDAR_MAX_SEATS = 40;

function MonthGrid({ month, selected, onSelect }: { month: CalendarMonth; selected: string | null; onSelect: (day: CalendarDay) => void }) {
  const first = new Date(`${month.month}-01T12:00:00`);
  const { t, dateLocale } = useSite();
  const offset = (first.getDay() + 6) % 7;
  return (
    <div>
      <div className="mb-2 flex items-baseline justify-between">
        <b className="text-[14.5px] font-semibold text-fg">
          {capitalize(monthName(month.month, dateLocale))} {month.month.slice(0, 4)}
        </b>
        {month.min !== null && <span className="text-[11.5px] text-fg-3">{t.booking.monthFrom(formatMoney(month.min, month.currency ?? "PEN"))}</span>}
      </div>
      <div className="grid grid-cols-7 gap-1 text-center text-[10.5px] font-semibold text-fg-3">
        {t.booking.weekdays.map((day, i) => (
          <span key={`${day}-${i}`} className="py-1">
            {day}
          </span>
        ))}
        {Array.from({ length: offset }, (_, i) => (
          <span key={`blank-${i}`} />
        ))}
        {month.days.map((day) => {
          const active = selected === day.date;
          const level = day.season?.level ?? "media";
          return (
            <button
              key={day.date}
              type="button"
              data-testid={`bk-day:${day.date}`}
              data-status={day.status}
              disabled={!day.sellable && !SOLD_OUT.includes(day.status)}
              aria-disabled={!day.sellable}
              onClick={() => onSelect(day)}
              title={day.sellable ? `${formatDate(day.date, "long", dateLocale)} · ${day.season?.name ?? ""}${day.spots !== null ? t.booking.daySpots(day.spots) : ""}` : `${day.label}${day.note ? ` · ${day.note}` : ""}`}
              className={cn(
                "relative flex h-[50px] flex-col items-center justify-center rounded-xl border text-[12.5px] transition",
                "before:absolute before:left-1/2 before:top-1 before:h-1 before:w-1 before:-translate-x-1/2 before:rounded-full",
                day.sellable ? cn(active ? "border-accent bg-accent text-white" : "border-line bg-surface", "hover:-translate-y-0.5 hover:border-accent hover:shadow-[0_8px_16px_-12px_var(--accent)]", LEVEL_RING[level]) : "cursor-not-allowed border-transparent bg-surface-2/60 text-fg-3/60 line-through decoration-fg-3/30",
              )}
            >
              <b className="font-semibold leading-none">{Number(day.date.slice(8))}</b>
              {day.sellable && day.price !== null && <span className={cn("mt-0.5 text-[9.5px] font-medium leading-none tabular-nums", active ? "text-white/85" : "text-fg-3")}>{compactMoney(day.price, day.currency)}</span>}
              {day.sellable && day.status === "pocos" && <span className="absolute right-1 top-1 h-1.5 w-1.5 rounded-full bg-warn" />}
            </button>
          );
        })}
      </div>
    </div>
  );
}

export interface BookingSelection {
  product: string;
  date: string;
  adults: number;
  children: number;
  infants: number;
  promo?: string;
  extras?: BookingExtras;
  payment_mode?: PaymentMode;
  quote_token?: string;
}

export function BookingPanel({ promoHint, onReserve, reserveLabel, onQuote }: { promoHint?: string | null; onReserve?: (selection: BookingSelection) => Promise<{ ok: boolean; message: string | null }>; reserveLabel?: string; onQuote?: (quote: Quote, selection: BookingSelection) => void }) {
  const { agencia, href, t, dateLocale } = useSite();
  const router = useRouter();
  const { slug, product, date, pax, setPax, days, extras, setExtras, mode, setMode, config } = useBooking();
  const [quote, setQuote] = useState<Quote | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [paxErrors, setPaxErrors] = useState<string[]>([]);
  const latestQuote = useRef(0);
  const [quotedFor, setQuotedFor] = useState("");
  const [promo, setPromo] = useState("");
  const [appliedPromo, setAppliedPromo] = useState("");
  const [quoting, startQuote] = useTransition();
  const [adding, startAdding] = useTransition();
  const day = date ? days.get(date) : undefined;
  const seats = pax.adults + pax.children;
  const ages = product.pax_rules ?? { adult_min_age: 12, child_min_age: Math.max(2, product.ages.min), child_max_age: 11, infant_max_age: 1, infant_pays: false };
  const ratio = product.pax_rules?.children_ratio ?? null;

  const currency = useLocalCurrency();
  const choice = JSON.stringify([date, pax, appliedPromo, extras, mode, currency]);

  useEffect(() => {
    if (!date) return;
    const ticket = ++latestQuote.current;
    const timer = setTimeout(() => {
      startQuote(async () => {
        const result = await quoteProduct(agencia, slug, { date, ...pax, promo: appliedPromo || undefined, extras, payment_mode: mode ?? undefined, currency }).catch(() => ({ quote: null, error: t.booking.blocked.retry, paxErrors: [] }));
        if (ticket !== latestQuote.current) return;
        setQuote(result.quote);
        setQuotedFor(choice);
        setError(result.error);
        setPaxErrors(result.paxErrors);
        if (result.quote) onQuote?.(result.quote, { product: slug, date, ...pax, extras });
      });
    }, QUOTE_DELAY);
    return () => clearTimeout(timer);
  }, [agencia, slug, date, pax, appliedPromo, extras, mode, currency, choice, onQuote, t.booking.blocked.retry]);

  const toggleLine = (line: QuoteLine) => setExtras({ ...extras, removed: line.removed ? extras.removed.filter((key) => key !== line.key) : [...extras.removed, line.key] });

  const reserve = () => {
    if (!date) return;
    startAdding(async () => {
      const selection: BookingSelection = { product: slug, date, ...pax, promo: appliedPromo || undefined, extras: current?.extras ?? extras, payment_mode: mode ?? undefined, quote_token: current?.quote_token };
      if (onReserve) {
        const result = await onReserve(selection);
        if (!result.ok) setError(result.message ?? t.booking.blocked.retry);
        return;
      }
      const result = await addToCart(agencia, { product: selection.product, date: selection.date, adults: selection.adults, children: selection.children, infants: selection.infants, promo: selection.promo, extras: selection.extras, quote_token: selection.quote_token });
      if (result.ok) trackSiteEvent("add_to_cart", { item_id: slug, date, adults: pax.adults, children: pax.children, value: current ? Number(current.total) : null, currency: current?.currency ?? null });
      if (result.ok) router.push(href("/carrito"));
      else setError(result.message);
    });
  };

  const tailorQuery = listingQuery({ destino: product.destination.slug ?? undefined, fecha: date ?? undefined, viajeros: String(seats) });
  const tailorHref = href(`/viajes-a-medida${tailorQuery}${tailorQuery ? "&" : "?"}producto=${slug}`);
  const current = date && quote?.date === date ? quote : null;
  const payMode = mode && current?.modes.includes(mode) ? mode : current?.payment_mode;

  const settled = quotedFor === choice;
  const blocked = adding || quoting || !settled || !date ? null : seats === 0 ? t.booking.blocked.travelers : day && !day.sellable ? (SOLD_OUT.includes(day.status) ? t.booking.blocked.seats(day.spots ?? 0, seats) : t.booking.blocked.day(day.label)) : error ? t.booking.blocked.review : !current ? t.booking.blocked.retry : null;

  const from = fromPrice(product, currency);
  const listPrice = day?.sellable ? day.list : (from?.list ?? null);
  const listCurrency = day?.sellable ? (day.currency ?? "PEN") : (from?.currency ?? "PEN");

  return (
    <div id="reservar" className="rounded-card border border-line bg-surface p-5 shadow-[0_24px_50px_-30px_rgb(14_17_32/0.45)]">
      <div className="flex items-baseline justify-between gap-2">
        <span>
          <span className="block text-[11.5px] font-medium text-fg-3">{day?.sellable ? t.booking.dayPrice : t.common.from}</span>
          <span className="flex flex-wrap items-baseline gap-x-2">
            <b className="text-[26px] font-bold tracking-tight text-fg">{day?.sellable && day.price !== null ? formatMoney(day.price, day.currency ?? "PEN") : from ? formatMoney(from.amount, from.currency) : "—"}</b>
            {listPrice ? <s data-testid="site-list-price" className="text-[14px] text-fg-3">{formatMoney(listPrice, listCurrency)}</s> : null}
          </span>
        </span>
        {day?.season && <span className="rounded-full bg-surface-2 px-2.5 py-1 text-[11.5px] font-semibold text-fg-2">{t.seasons[day.season.level]}</span>}
      </div>
      {!day?.sellable && product.from && product.from_date && <p data-testid="site-from-when" className="mt-1 text-[12px] leading-snug text-fg-3">{t.booking.fromWhen(formatDate(product.from_date, "long", dateLocale), product.from_season?.name ?? null, product.from_season?.discount_pct ?? null)}</p>}

      <a href="#calendario" className="mt-4 flex h-12 items-center gap-3 rounded-control border border-line px-3.5 transition hover:border-accent">
        <CalendarDays size={17} className="text-brand-ink" />
        <span className="min-w-0 flex-1">
          <span className="block text-[11px] font-semibold text-fg-3">{t.booking.date}</span>
          <span className={cn("block truncate text-[14px]", date ? "font-semibold text-fg" : "text-fg-3")}>{date ? capitalize(formatDate(date, "long", dateLocale)) : t.booking.pickDay}</span>
        </span>
        {day?.time && <span className="text-[12px] text-fg-3">{day.time} h</span>}
      </a>

      <div className="mt-3 divide-y divide-line rounded-control border border-line">
        <PaxRow kind="adt" label={t.booking.adults} hint={t.booking.adultsHint(ages.adult_min_age)} value={pax.adults} min={0} max={PAX_LIMITS.adults} onChange={(adults) => setPax({ ...pax, adults })} />
        {product.ages.children && <PaxRow kind="chd" label={t.booking.children} hint={t.booking.childrenHint(ages.child_min_age, ages.child_max_age)} value={pax.children} min={0} max={PAX_LIMITS.children} onChange={(children) => setPax({ ...pax, children })} />}
        {product.ages.infants && <PaxRow kind="inf" label={t.booking.infants} hint={t.booking.infantsHint(ages.infant_max_age, ages.infant_pays)} value={pax.infants} min={0} max={PAX_LIMITS.infants} onChange={(infants) => setPax({ ...pax, infants })} />}
      </div>
      <p className="mt-2 text-[11.5px] text-fg-3">
        {t.booking.group(product.group.min, product.group.max)}{product.ages.min > 0 ? t.booking.minAge(product.ages.min) : ""}{product.ages.children && ratio && ratio.children > 0 ? t.booking.childRatio(ratio.adults, ratio.children) : ""}.
      </p>

      <form
        className="mt-3 flex gap-2"
        onSubmit={(event) => {
          event.preventDefault();
          if (promo.trim() !== "") trackSiteEvent("apply_promo", { item_id: slug, promotion_code: promo.trim().toUpperCase() });
          setAppliedPromo(promo.trim().toUpperCase());
        }}
      >
        <label className="flex h-10 min-w-0 flex-1 items-center gap-2 rounded-control border border-line px-3 focus-within:border-accent">
          <TicketPercent size={15} className="text-fg-3" />
          <span className="sr-only">{t.booking.promo}</span>
          <input value={promo} onChange={(event) => setPromo(event.target.value)} placeholder={promoHint ? t.booking.promoExample(promoHint) : t.booking.promo} className="h-full min-w-0 flex-1 bg-transparent text-[13px] uppercase outline-none placeholder:normal-case placeholder:text-fg-3" />
        </label>
        <button type="submit" className="h-10 rounded-control bg-surface-2 px-3 text-[12.5px] font-semibold text-fg-2 transition hover:bg-accent hover:text-white">
          {t.common.apply}
        </button>
      </form>

      <div className="mt-4 min-h-[76px]">
        {!date && <p className="rounded-xl bg-surface-2 px-3.5 py-3 text-[13px] text-fg-2">{t.booking.pickDate}</p>}
        {date && quoting && !current && (
          <p className="flex items-center gap-2 text-[13px] text-fg-3">
            <Loader2 size={15} className="animate-spin" />
            {t.booking.calculating}
          </p>
        )}
        {date && error && paxErrors.length > 0 && (
          <ul data-testid="bk-pax-error" className="grid gap-1 rounded-xl bg-[color-mix(in_srgb,var(--bad)_8%,transparent)] px-3.5 py-3 text-[13px] text-bad">
            {paxErrors.map((message) => (
              <li key={message}>{message}</li>
            ))}
          </ul>
        )}
        {date && error && paxErrors.length === 0 && <p className="rounded-xl bg-[color-mix(in_srgb,var(--bad)_8%,transparent)] px-3.5 py-3 text-[13px] text-bad">{error}</p>}
        {current && !error && (
          <dl className={cn("grid gap-1.5 text-[13px] transition-opacity", quoting && "opacity-60")}>
            <QuoteLines lines={current.lines} currency={current.currency} onToggle={current.can_remove ? toggleLine : undefined} subtotal={current.subtotal} />
            {current.rooms > 0 && (
              <p className="flex items-center gap-1.5 text-[12px] text-fg-3">
                <BedDouble size={13} />
                <span>
                  <b data-testid="bk-rooms-total" className="font-semibold text-fg-2">{current.rooms}</b> {t.booking.roomsUnit(current.rooms)} · <b data-testid="bk-nights-total" className="font-semibold text-fg-2">{current.nights}</b> {t.booking.nightsUnit(current.nights)}
                </span>
              </p>
            )}
            {config.trip && current.by_category && <TripCategories categories={current.by_category} currency={current.currency} />}
            {current.discount && (
              <div className="flex justify-between gap-3 text-ok">
                <dt className="inline-flex items-center gap-1.5">
                  <Tag size={13} />
                  {current.discount.label}
                </dt>
                <dd className="tabular-nums">− {formatMoney(current.discount.amount, current.currency)}</dd>
              </div>
            )}
            {(current.adjustments ?? []).filter((adjustment) => adjustment.key !== "promo").map((adjustment) => (
              <div key={adjustment.key} data-testid={`site-adjustment:${adjustment.key}`} className={cn("flex justify-between gap-3", Number(adjustment.amount) < 0 ? "text-ok" : "text-fg-2")}>
                <dt>{adjustment.label}</dt>
                <dd className="tabular-nums">{Number(adjustment.amount) < 0 ? "− " : "+ "}{formatMoney(Math.abs(Number(adjustment.amount)), current.currency)}</dd>
              </div>
            ))}
            <div className="mt-1 flex items-baseline justify-between gap-3 border-t border-line pt-2.5">
              <dt className="font-semibold text-fg">
                {t.common.total} <span data-testid="bk-currency" data-currency={current.currency} className="text-[11.5px] font-normal text-fg-3">{current.currency}</span>
              </dt>
              <dd className="text-right">
                {current.list_total !== null && <s className="mr-2 text-[12px] text-fg-3">{formatMoney(current.list_total, current.currency)}</s>}
                <b data-testid="bk-total" data-amount={Number(current.total).toFixed(2)} className="text-[20px] font-bold tabular-nums text-fg">{formatMoney(current.total, current.currency)}</b>
                <Referential amount={current.total} currency={current.currency} />
                {current.tax?.included && Number(current.tax.tax) > 0 && <span data-testid="site-tax-included" className="block text-[11.5px] text-fg-3">{t.common.taxIncluded(current.tax.pct, formatMoney(current.tax.tax, current.currency))}</span>}
              </dd>
            </div>
            {current.modes.length > 0 && (
              <div className="mt-1 grid gap-2">
                <div role="radiogroup" aria-label={t.booking.payment} className="flex flex-wrap gap-1.5">
                  {current.modes.map((value) => (
                    <button key={value} type="button" role="radio" aria-checked={payMode === value} data-testid={`bk-pay-mode:${value}`} onClick={() => setMode(value)} className={cn("rounded-full border px-3 py-1 text-[12px] font-semibold transition", payMode === value ? "border-accent bg-accent text-white" : "border-line text-fg-2 hover:border-accent hover:text-accent")}>
                      {value === "adelanto" ? t.booking.modes.adelanto(config.payment.deposit_pct) : value === "pagar_despues" ? t.booking.modes.pagar_despues(config.payment.hold_hours) : t.booking.modes.total}
                    </button>
                  ))}
                </div>
                {current.payment_mode !== "total" && (
                  <p className="text-[12px] text-fg-2">
                    <span data-testid="bk-deposit" data-amount={Number(current.deposit).toFixed(2)}>{t.booking.depositNow(formatMoney(current.deposit, current.currency))}</span>
                    {Number(current.balance) > 0 && <span data-testid="bk-balance" data-amount={Number(current.balance).toFixed(2)} className="block text-fg-3">{current.balance_due ? <span data-testid="bk-balance-due" data-amount={Number(current.balance).toFixed(2)} data-due={current.balance_due}>{t.booking.balanceDue(formatMoney(current.balance, current.currency), formatDate(current.balance_due, "long", dateLocale))}</span> : t.booking.balancePending(formatMoney(current.balance, current.currency))}</span>}
                  </p>
                )}
              </div>
            )}
            {current.warnings.length > 0 && (
              <div data-testid="bk-warning" className="grid gap-1">
                {current.warnings.map((warning) => (
                  <p key={warning} className="flex items-start gap-1.5 text-[12px] text-warn">
                    <TriangleAlert size={13} className="mt-0.5 flex-none" />
                    {warning}
                  </p>
                ))}
              </div>
            )}
            {appliedPromo && !current.discount && <p className="text-[12px] text-warn">{t.booking.promoInvalid(appliedPromo)}</p>}
          </dl>
        )}
      </div>

      <button type="button" onClick={reserve} disabled={!current || !settled || Boolean(error) || adding || Boolean(blocked)} aria-describedby={blocked ? "bk-blocked-reason" : undefined} data-site-cta data-testid="bk-continue" className="mt-4 inline-flex h-12 w-full items-center justify-center gap-2 rounded-control bg-brand text-[15px] font-semibold text-brand-fg shadow-[0_10px_24px_-12px_var(--brand)] transition hover:-translate-y-0.5 hover:brightness-110 disabled:pointer-events-none disabled:opacity-50">
        {adding ? <Loader2 size={17} className="animate-spin" /> : <ShoppingBag size={17} />}
        {reserveLabel ?? t.booking.reserve}
      </button>
      {blocked && (
        <p id="bk-blocked-reason" data-testid="bk-blocked-reason" role="status" className="mt-2 flex items-start gap-1.5 text-[12px] leading-snug text-fg-2">
          <TriangleAlert size={13} className="mt-0.5 flex-none text-warn" />
          {blocked}
        </p>
      )}
      {!onReserve && (
        <Link href={tailorHref} className="mt-2 inline-flex h-11 w-full items-center justify-center gap-2 rounded-control border border-line text-[14px] font-semibold text-fg transition hover:bg-surface-2">
          <MessageSquareText size={16} />
          {t.common.tailor}
        </Link>
      )}
      <p className="mt-3 text-center text-[11.5px] text-fg-3">{onReserve ? t.widget.handoffNote : t.booking.holdNote}</p>
    </div>
  );
}

function PaxRow({ kind, label, hint, value, min, max, onChange }: { kind: "adt" | "chd" | "inf"; label: string; hint: string; value: number; min: number; max: number; onChange: (value: number) => void }) {
  const { t } = useSite();
  return (
    <div className="flex items-center justify-between gap-3 px-3.5 py-2.5">
      <span>
        <b className="block text-[13.5px] font-semibold text-fg">{label}</b>
        <span data-testid={`bk-pax-age-label:${kind}`} className="text-[11.5px] text-fg-3">{hint}</span>
      </span>
      <Stepper value={value} min={min} max={max} onChange={onChange} label={label.toLowerCase()} removeLabel={t.common.remove(label.toLowerCase())} addLabel={t.common.add(label.toLowerCase())} testId={kind} />
    </div>
  );
}

export function MobileBookingBar() {
  const { t, dateLocale } = useSite();
  const { product, date, days } = useBooking();
  const day = date ? days.get(date) : undefined;
  const from = fromPrice(product, useLocalCurrency());
  const price = day?.sellable && day.price !== null ? formatMoney(day.price, day.currency ?? "PEN") : from ? formatMoney(from.amount, from.currency) : null;
  const bar = useRef<HTMLDivElement>(null);
  useBottomInset(bar, BOTTOM_BAR_INSET);
  return (
    <div ref={bar} className="fixed inset-x-0 bottom-[var(--site-consent-h,0px)] z-30 border-t border-line bg-surface/95 px-4 py-3 backdrop-blur lg:hidden">
      <div className="mx-auto flex max-w-[640px] items-center justify-between gap-3">
        <span className="leading-tight">
          <span className="block text-[11px] text-fg-3">{day?.sellable ? formatDate(day.date, "short", dateLocale) : t.common.from}</span>
          <b className="text-[17px] font-bold text-fg">{price ?? "—"}</b>
        </span>
        <a href="#reservar" data-site-cta className="inline-flex h-11 items-center rounded-control bg-brand px-5 text-[14px] font-semibold text-brand-fg">
          {date ? t.booking.viewTotal : t.booking.chooseDate}
        </a>
      </div>
    </div>
  );
}
