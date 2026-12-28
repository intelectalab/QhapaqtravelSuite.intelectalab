"use client";

import { MapPin, ShieldCheck } from "lucide-react";
import Image from "next/image";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { startWidgetHandoff } from "@/app/(sitio)/widget/actions";
import { widgetTouch } from "@/lib/attribution";
import { widgetCurrency, type ProductDetail, type Quote, type SiteCurrencySettings, type WidgetConfig } from "@/lib/site";
import { siteLogos } from "@/lib/site-design";
import { RatingLine } from "./Bits";
import { BookingCustomizer } from "./BookingCustomizer";
import { AvailabilityCalendar, BookingPanel, BookingProvider, type BookingSelection } from "./ProductBooking";
import { SiteProvider, useSite } from "./SiteContext";
import { CurrencyOptions } from "./SiteMoney";

type WidgetEvent = "kipucontrol:ready" | "kipucontrol:resize" | "kipucontrol:date_selected" | "kipucontrol:quote" | "kipucontrol:checkout";

function parentOrigin(verified: string[]): string | null {
  if (typeof window === "undefined" || window.parent === window) return null;
  const ancestors = window.location.ancestorOrigins;
  const raw = ancestors && ancestors.length > 0 ? ancestors[0] : document.referrer;
  if (!raw) return null;
  try {
    const origin = new URL(raw).origin;
    const host = new URL(origin).hostname;
    return origin === window.location.origin || verified.includes(host) ? origin : null;
  } catch {
    return null;
  }
}

export function useWidgetEvents(verified: string[]) {
  const origin = useRef<string | null>(null);
  useEffect(() => {
    origin.current = parentOrigin(verified);
  }, [verified]);
  return useCallback((type: WidgetEvent, detail: Record<string, unknown>) => {
    const target = origin.current ?? parentOrigin(verified);
    if (target) window.parent.postMessage({ type, detail }, target);
  }, [verified]);
}

export function WidgetFrame({ verified, children }: { verified: string[]; children: React.ReactNode }) {
  const emit = useWidgetEvents(verified);
  const root = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const node = root.current;
    if (!node) return;
    const observer = new ResizeObserver(() => emit("kipucontrol:resize", { height: Math.ceil(node.getBoundingClientRect().height) }));
    observer.observe(node);
    return () => observer.disconnect();
  }, [emit]);
  return (
    <div ref={root} className="mx-auto w-full max-w-[1080px] px-4 py-5 sm:px-6">
      {children}
    </div>
  );
}

export function WidgetBooking({ config, detail, widgetKey, currency, currencySettings, reviews }: { config: WidgetConfig; detail: ProductDetail; widgetKey: string | undefined; currency: string; currencySettings: SiteCurrencySettings | null; reviews: boolean }) {
  const site = useSite();
  const { t, locale } = site;
  const [chosen, setChosen] = useState(currency);
  const money = useMemo(() => widgetCurrency(currencySettings, chosen), [currencySettings, chosen]);
  const active = money?.selected ?? chosen;
  const emit = useWidgetEvents(config.domains);
  const product = detail.product;
  const lastDate = useRef<string | null>(null);

  useEffect(() => {
    emit("kipucontrol:ready", { product: config.product?.code ?? null, currency, lang: locale });
  }, [emit, config.product, currency, locale]);

  const onQuote = useCallback((quote: Quote, selection: BookingSelection) => {
    if (lastDate.current !== selection.date) {
      lastDate.current = selection.date;
      emit("kipucontrol:date_selected", { date: selection.date });
    }
    emit("kipucontrol:quote", { total: Number(quote.total), currency: quote.currency, date: selection.date, adults: selection.adults, children: selection.children, infants: selection.infants, rooms: quote.rooms, nights: quote.nights, addons: quote.extras.addons.length, payment_mode: quote.payment_mode });
  }, [emit]);

  const onReserve = useCallback(async (selection: BookingSelection) => {
    const origin = parentOrigin(config.domains);
    const touch = widgetTouch(window.location.href, new Date());
    const result = await startWidgetHandoff(widgetKey, { product: selection.product, date: selection.date, adults: selection.adults, children: selection.children, infants: selection.infants, lang: locale, currency: active, origin, extras: selection.extras, payment_mode: selection.payment_mode, attribution: touch ? { first: touch, last: touch } : null });
    if (!result.ok || !result.handoff) return { ok: false, message: result.message };
    emit("kipucontrol:checkout", { handoffId: result.handoff.code, total: Number(result.handoff.total), currency: result.handoff.currency });
    window.open(result.handoff.checkout_url, window.parent === window ? "_self" : "_top");
    return { ok: true, message: null };
  }, [config.domains, widgetKey, locale, active, emit]);

  return (
    <SiteProvider value={{ ...site, currency: money }}>
      <BookingProvider detail={detail}>
        <header className="mb-5 flex flex-wrap items-end justify-between gap-3">
          <div className="min-w-0">
            <p className="text-[12px] font-semibold text-fg-3">{t.widget.eyebrow}</p>
            <h1 className="mt-0.5 text-[22px] font-bold leading-tight tracking-tight text-fg sm:text-[26px]">{product.name}</h1>
            <p className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-[12.5px] text-fg-3">
              <span className="inline-flex items-center gap-1.5">
                <MapPin size={13} />
                {product.destination.name}
              </span>
              {reviews && product.rating && <RatingLine rating={product.rating} compact />}
            </p>
          </div>
          {money && money.currencies.length > 1 && <CurrencyOptions options={money.currencies} selected={money.selected} onSelect={setChosen} testId="widget-currency" className="flex h-10 rounded-xl" optionClassName="rounded-[9px] px-3 text-[12px]" />}
        </header>
        <div className="grid grid-cols-[minmax(0,1fr)] gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
          <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-5">
            <div id="calendario">
              <AvailabilityCalendar />
            </div>
            <BookingCustomizer />
          </div>
          <div className="lg:sticky lg:top-4 lg:self-start">
            <BookingPanel onReserve={onReserve} onQuote={onQuote} reserveLabel={t.widget.continue} />
          </div>
        </div>
        <WidgetSignature name={config.agency.name} />
      </BookingProvider>
    </SiteProvider>
  );
}

export function WidgetSignature({ name }: { name: string }) {
  const { t, design, base } = useSite();
  const logo = siteLogos(design, base, null).light;
  return (
    <p className="mt-5 flex items-center justify-center gap-2 text-[11.5px] text-fg-3">
      {logo ? <Image src={logo} alt={name} unoptimized width={240} height={80} className="h-5 w-auto max-w-[96px] object-contain" /> : <ShieldCheck size={13} />}
      {t.widget.poweredBy(name)}
    </p>
  );
}
