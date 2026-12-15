"use client";

import { ArrowRight, ArrowUpRight, Flag, MapPin, Navigation, Newspaper, Quote } from "lucide-react";
import Link from "next/link";
import { coordinatesLabel, LocationMap, PeruMapBackdrop } from "@/features/site/Content";
import { PriceTag, SectionHeading } from "@/features/site/Bits";
import { DepartureCard, ProductCard } from "@/features/site/Cards";
import { Scenery } from "@/features/site/Scenery";
import { SiteAnchor } from "@/features/site/SiteAnchor";
import { useSite } from "@/features/site/SiteContext";
import { cn } from "@/lib/cn";
import { siteHref, type Departure, type HomeData, type KindSummary, type SiteRoute } from "@/lib/site";
import { freeSectionLink, insidePeruMap, localized, mapsHref, peruMapPoint, productGridClass, routeOnPeruMap, SITE_PAGE_PATHS, siteImageHref, type PromoTone, type ResolvedSiteLink, type SiteFreeSection, type SitePageId } from "@/lib/site-design";
import { freeText } from "@/lib/site-free-i18n";

const TONES: Record<PromoTone, string> = {
  marca: "bg-brand text-brand-fg",
  acento: "bg-[var(--site-accent)] text-white",
  menu: "bg-menu text-white",
};

function initials(name: string): string {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]?.toUpperCase()).join("");
}

function FreeButton({ link, variant }: { link: ResolvedSiteLink; variant: "solid" | "light" }) {
  return (
    <SiteAnchor link={link} className={cn("group/button inline-flex w-fit items-center gap-2 rounded-control px-5 py-3 text-[14px] font-semibold transition hover:-translate-y-0.5", variant === "solid" ? "bg-brand text-brand-fg hover:shadow-[0_12px_26px_-14px_var(--brand)]" : "bg-white text-[#141a33] hover:shadow-[0_12px_26px_-12px_rgb(0_0_0/0.6)]")}>
      {link.label}
      <ArrowRight size={15} className="transition-transform group-hover/button:translate-x-1" />
    </SiteAnchor>
  );
}

function Paragraphs({ text, className }: { text: string; className?: string }) {
  return (
    <div className={cn("space-y-3", className)}>
      {text.split(/\n{2,}/).map((paragraph, index) => (
        <p key={index} className="whitespace-pre-line">
          {paragraph}
        </p>
      ))}
    </div>
  );
}

export function TextImageSection({ section }: { section: SiteFreeSection }) {
  const { locale, base } = useSite();
  const link = freeSectionLink(section, locale);
  const title = localized(section.title, locale);
  const right = section.image_side === "derecha";
  return (
    <section data-testid="site-free:texto_imagen" className={cn("grid items-center gap-8 lg:gap-14", section.image_id && "lg:grid-cols-2")}>
      {section.image_id && (
        <figure className={cn("lift group relative overflow-hidden rounded-card shadow-card", right && "lg:order-2")}>
          <span role="img" aria-label={title} className="block aspect-[4/3] bg-cover bg-center transition-transform duration-700 group-hover:scale-105" style={{ backgroundImage: `url(${siteImageHref(base, section.image_id)})` }} />
          <span aria-hidden className={cn("brand-line absolute bottom-0 h-1 w-1/3 transition-all duration-500 group-hover:w-full", right ? "right-0" : "left-0")} />
        </figure>
      )}
      <div className="max-w-[560px] animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]">
        <SectionHeading title={title} className="mb-4" />
        <Paragraphs text={localized(section.body, locale)} className="text-[15px] leading-relaxed text-fg-2" />
        {link && (
          <div className="mt-6">
            <FreeButton link={link} variant="solid" />
          </div>
        )}
      </div>
    </section>
  );
}

export function TestimonialsSection({ section }: { section: SiteFreeSection }) {
  const { locale, t } = useSite();
  const items = section.items.filter((item) => localized(item.quote, locale) && item.name.trim());
  if (items.length === 0) return null;
  return (
    <section data-testid="site-free:testimonios">
      <SectionHeading eyebrow={t.content.testimonials} title={localized(section.title, locale) || t.content.testimonialsTitle} />
      <div className={cn("grid gap-4", items.length === 2 && "md:grid-cols-2", items.length >= 3 && "md:grid-cols-2 lg:grid-cols-3")}>
        {items.map((item, index) => (
          <figure key={index} className="lift group relative flex flex-col rounded-card border border-line bg-surface p-6 shadow-card animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]" style={{ animationDelay: `${index * 70}ms` }}>
            <Quote size={26} aria-hidden className="text-[color-mix(in_srgb,var(--brand)_55%,transparent)] transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110" />
            <blockquote className="mt-3 flex-1 text-[15px] leading-relaxed text-fg">{localized(item.quote, locale)}</blockquote>
            <figcaption className="mt-5 flex items-center gap-3 border-t border-line pt-4">
              <span aria-hidden className="grid h-10 w-10 flex-none place-items-center rounded-full bg-[color-mix(in_srgb,var(--t1)_12%,transparent)] text-[13px] font-bold text-t1 transition-colors group-hover:bg-brand group-hover:text-brand-fg">
                {initials(item.name)}
              </span>
              <span className="min-w-0">
                <b className="block truncate text-[14px] font-semibold text-fg">{item.name.trim()}</b>
                {localized(item.origin, locale) && <span className="block truncate text-[12.5px] text-fg-3">{localized(item.origin, locale)}</span>}
              </span>
            </figcaption>
          </figure>
        ))}
      </div>
    </section>
  );
}

export function CallToActionBand({ section }: { section: SiteFreeSection }) {
  const { locale } = useSite();
  const link = freeSectionLink(section, locale);
  const body = localized(section.body, locale);
  return (
    <section data-testid="site-free:llamada" className={cn("lift group relative isolate overflow-hidden rounded-card px-6 py-9 shadow-card sm:px-10 sm:py-11", TONES[section.tone])}>
      <span aria-hidden className="absolute -right-20 -top-24 -z-10 h-64 w-64 rounded-full bg-white/10 transition-transform duration-700 group-hover:scale-125" />
      <span aria-hidden className="absolute -bottom-28 right-24 -z-10 h-56 w-56 rounded-full bg-white/5 transition-transform duration-700 group-hover:-translate-x-6" />
      <div className="flex flex-col gap-6 md:flex-row md:items-center md:justify-between">
        <div className="max-w-[680px]">
          <h2 className="text-[26px] font-bold leading-tight tracking-tight sm:text-[32px]">{localized(section.title, locale)}</h2>
          {body && <p className="mt-2 text-[15px] leading-relaxed opacity-85">{body}</p>}
        </div>
        {link && <FreeButton link={link} variant="light" />}
      </div>
    </section>
  );
}

export function LocationSection({ section }: { section: SiteFreeSection }) {
  const { locale, t } = useSite();
  const title = localized(section.title, locale);
  const body = localized(section.body, locale);
  const located = section.lat !== null && section.lng !== null;
  const mapped = located && insidePeruMap(section.lat as number, section.lng as number);
  const directions: ResolvedSiteLink = { key: `${section.id}-mapa`, path: mapsHref(section), label: t.content.directions, external: true };
  return (
    <section data-testid="site-free:ubicacion" className={cn("grid items-stretch gap-5", mapped && "lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]")}>
      <div className="lift group flex flex-col justify-center rounded-card border border-line bg-surface p-6 shadow-card sm:p-9">
        <SectionHeading eyebrow={t.content.location} title={title} className="mb-4" />
        {body && <Paragraphs text={body} className="text-[15px] leading-relaxed text-fg-2" />}
        <p className="mt-5 flex items-start gap-3 rounded-2xl bg-surface-2 px-4 py-3.5 text-[14.5px] font-semibold text-fg">
          <MapPin size={18} className="mt-0.5 flex-none text-brand-ink transition-transform duration-300 group-hover:-translate-y-0.5" />
          <span className="select-text">
            {section.address}
            {located && !mapped && <span className="mt-0.5 block text-[12.5px] font-normal tabular-nums text-fg-3">{coordinatesLabel(section.lat as number, section.lng as number, t.content.west)}</span>}
          </span>
        </p>
        <SiteAnchor link={directions} className="group/button mt-5 inline-flex w-fit items-center gap-2 rounded-control border border-line px-4 py-2.5 text-[13.5px] font-semibold text-accent transition hover:-translate-y-0.5 hover:border-accent">
          <Navigation size={15} className="transition-transform group-hover/button:rotate-12" />
          {directions.label}
        </SiteAnchor>
      </div>
      {mapped && <LocationMap name={title || section.address} lat={section.lat as number} lng={section.lng as number} />}
    </section>
  );
}

const KIND_PAGES: Record<string, SitePageId> = { tours: "tours", paquetes: "packages", experiencias: "experiences", traslados: "transfers" };

export function ServicesSection({ section, kinds }: { section: SiteFreeSection; kinds: KindSummary[] }) {
  const { locale, t, href } = useSite();
  const text = freeText(locale);
  if (kinds.length === 0) return null;
  return (
    <section data-testid="site-free:servicios">
      <SectionHeading eyebrow={text.services} title={localized(section.title, locale) || text.servicesTitle} description={localized(section.body, locale) || undefined} />
      <div className={cn("grid gap-4 sm:grid-cols-2", kinds.length >= 3 && "lg:grid-cols-3", kinds.length >= 4 && "xl:grid-cols-4")}>
        {kinds.map((kind, index) => (
          <Link key={kind.kind} href={href(SITE_PAGE_PATHS[KIND_PAGES[kind.kind] ?? "tours"])} className="lift group flex flex-col overflow-hidden rounded-card border border-line bg-surface shadow-card animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]" style={{ animationDelay: `${index * 70}ms` }}>
            <Scenery seed={kind.kind} image={kind.image} photoLabel={t.listing.kinds[kind.kind]?.title ?? kind.kind} className="aspect-[16/9]" />
            <span className="flex flex-1 flex-col gap-3 p-5">
              <span>
                <b className="block text-[16px] font-semibold text-fg transition-colors group-hover:text-brand-ink">{t.listing.kinds[kind.kind]?.title ?? kind.kind}</b>
                <span className="mt-1 block text-[13px] leading-relaxed text-fg-2">{t.listing.kinds[kind.kind]?.description}</span>
              </span>
              <span className="mt-auto flex items-end justify-between gap-3 border-t border-line pt-3">
                <PriceTag from={kind.from} />
                <span className="text-right text-[12px] text-fg-3">{text.products(kind.count)}</span>
              </span>
            </span>
          </Link>
        ))}
      </div>
    </section>
  );
}

export function CollectionSection({ section, collections }: { section: SiteFreeSection; collections: NonNullable<HomeData["collections"]> }) {
  const { locale, base, href, design } = useSite();
  const text = freeText(locale);
  const collection = collections.find((item) => item.category === section.category);
  if (!collection || collection.items.length === 0) return null;
  return (
    <section data-testid="site-free:colecciones">
      <SectionHeading eyebrow={text.collection} title={localized(section.title, locale) || collection.category} description={localized(section.body, locale) || undefined} action={<Link href={href("/tours")} className="inline-flex items-center gap-1.5 text-[13.5px] font-semibold text-accent transition hover:gap-2.5">{text.seeAll}<ArrowRight size={15} /></Link>} />
      <div className={productGridClass(design?.cards)}>
        {collection.items.map((product, index) => (
          <ProductCard key={product.slug} product={product} base={base} index={index} />
        ))}
      </div>
    </section>
  );
}

export function TodaySection({ section, departures }: { section: SiteFreeSection; departures: Departure[] }) {
  const { locale, base } = useSite();
  const text = freeText(locale);
  if (departures.length === 0) return null;
  return (
    <section data-testid="site-free:horarios_hoy">
      <SectionHeading eyebrow={text.today} title={localized(section.title, locale) || text.todayTitle} description={localized(section.body, locale) || undefined} />
      <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
        {departures.map((departure, index) => (
          <DepartureCard key={departure.ref} departure={departure} base={base} index={index} />
        ))}
      </div>
    </section>
  );
}

function ItemLogo({ id, name, className }: { id: string | null | undefined; name: string; className?: string }) {
  const { base } = useSite();
  if (!id) return null;
  return <span role="img" aria-label={name} className={cn("block bg-contain bg-center bg-no-repeat", className)} style={{ backgroundImage: `url(${siteImageHref(base, id)})` }} />;
}

export function PressSection({ section }: { section: SiteFreeSection }) {
  const { locale } = useSite();
  const text = freeText(locale);
  const items = section.items.filter((item) => localized(item.quote, locale) && item.name.trim());
  if (items.length === 0) return null;
  return (
    <section data-testid="site-free:prensa">
      <SectionHeading eyebrow={text.press} title={localized(section.title, locale) || text.pressTitle} />
      <div className={cn("grid gap-4", items.length >= 2 && "md:grid-cols-2", items.length >= 3 && "lg:grid-cols-3")}>
        {items.map((item, index) => {
          const link: ResolvedSiteLink | null = item.href ? { key: `${section.id}-${index}`, path: item.href, label: text.readArticle, external: true } : null;
          return (
            <figure key={index} className="lift group flex flex-col rounded-card border border-line bg-surface p-6 shadow-card animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]" style={{ animationDelay: `${index * 70}ms` }}>
              <figcaption className="flex items-center gap-3">
                {item.image_id ? <ItemLogo id={item.image_id} name={item.name} className="h-8 w-24 opacity-80 grayscale transition group-hover:opacity-100 group-hover:grayscale-0" /> : <Newspaper size={20} className="text-brand-ink" />}
                <span className="min-w-0">
                  <b className="block truncate text-[13.5px] font-semibold text-fg">{item.name.trim()}</b>
                  {localized(item.origin, locale) && <span className="block truncate text-[12px] text-fg-3">{localized(item.origin, locale)}</span>}
                </span>
              </figcaption>
              <blockquote className="mt-4 flex-1 text-[16px] font-semibold leading-snug text-fg">{localized(item.quote, locale)}</blockquote>
              {link && (
                <SiteAnchor link={link} className="group/button mt-5 inline-flex w-fit items-center gap-1.5 text-[13px] font-semibold text-accent">
                  {link.label}
                  <ArrowUpRight size={14} className="transition-transform group-hover/button:-translate-y-0.5 group-hover/button:translate-x-0.5" />
                </SiteAnchor>
              )}
            </figure>
          );
        })}
      </div>
    </section>
  );
}

export function ClientsSection({ section }: { section: SiteFreeSection }) {
  const { locale } = useSite();
  const text = freeText(locale);
  const items = section.items.filter((item) => item.name.trim());
  if (items.length === 0) return null;
  return (
    <section data-testid="site-free:clientes">
      <SectionHeading eyebrow={text.clients} title={localized(section.title, locale) || text.clientsTitle} />
      <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
        {items.map((item, index) => {
          const body = item.image_id ? <ItemLogo id={item.image_id} name={item.name} className="h-12 w-full opacity-75 grayscale transition duration-300 group-hover:opacity-100 group-hover:grayscale-0" /> : <b className="line-clamp-2 text-center text-[14px] font-semibold text-fg-2 transition-colors group-hover:text-fg">{item.name.trim()}</b>;
          const card = "lift group grid h-24 place-items-center rounded-card border border-line bg-surface px-4 shadow-card";
          return (
            <li key={index} title={item.name.trim()} className="animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]" style={{ animationDelay: `${index * 50}ms` }}>
              {item.href ? (
                <SiteAnchor link={{ key: `${section.id}-${index}`, path: item.href, label: item.name, external: true }} className={card}>
                  {body}
                </SiteAnchor>
              ) : (
                <span className={card}>{body}</span>
              )}
            </li>
          );
        })}
      </ul>
    </section>
  );
}

export function CasesSection({ section }: { section: SiteFreeSection }) {
  const { locale, base } = useSite();
  const text = freeText(locale);
  const items = section.items.filter((item) => localized(item.quote, locale) && item.name.trim());
  if (items.length === 0) return null;
  return (
    <section data-testid="site-free:casos">
      <SectionHeading eyebrow={text.cases} title={localized(section.title, locale) || text.casesTitle} description={localized(section.body, locale) || undefined} />
      <div className={cn("grid gap-4", items.length >= 2 && "md:grid-cols-2", items.length >= 3 && "lg:grid-cols-3")}>
        {items.map((item, index) => (
          <article key={index} className="lift group flex flex-col overflow-hidden rounded-card border border-line bg-surface shadow-card animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]" style={{ animationDelay: `${index * 70}ms` }}>
            {item.image_id && <span role="img" aria-label={item.name} className="block aspect-[16/9] bg-cover bg-center transition-transform duration-700 group-hover:scale-105" style={{ backgroundImage: `url(${siteImageHref(base, item.image_id)})` }} />}
            <div className="flex flex-1 flex-col p-6">
              {localized(item.origin, locale) && <span className="w-fit rounded-full bg-[color-mix(in_srgb,var(--t1)_12%,transparent)] px-2.5 py-1 text-[11.5px] font-semibold text-t1">{localized(item.origin, locale)}</span>}
              <b className="mt-3 text-[16px] font-semibold text-fg">{item.name.trim()}</b>
              <Paragraphs text={localized(item.quote, locale)} className="mt-2 text-[14px] leading-relaxed text-fg-2" />
            </div>
          </article>
        ))}
      </div>
    </section>
  );
}

function RouteStops({ route, linked }: { route: SiteRoute; linked: boolean }) {
  const { locale, t } = useSite();
  const text = freeText(locale);
  const last = route.stops.length - 1;
  return (
    <ol className="relative grid gap-1">
      {route.stops.map((stop, index) => {
        const located = stop.lat !== null && stop.lng !== null;
        const directions: ResolvedSiteLink = { key: `ruta-${index}`, path: mapsHref({ address: stop.name, lat: stop.lat, lng: stop.lng }), label: t.content.directions, external: true };
        return (
          <li key={`${stop.name}-${index}`} className="group/stop relative flex gap-4 pb-4 last:pb-0 animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]" style={{ animationDelay: `${index * 60}ms` }}>
            {index < last && <span aria-hidden className="absolute left-[15px] top-8 h-[calc(100%-2rem)] w-0.5 bg-[color-mix(in_srgb,var(--brand)_30%,transparent)]" />}
            <span className={cn("relative grid h-8 w-8 flex-none place-items-center rounded-full text-[12.5px] font-bold transition-transform duration-300 group-hover/stop:scale-110", index === 0 || index === last ? "bg-brand text-brand-fg" : "border-2 border-brand bg-surface text-brand-ink")}>
              {index === last ? <Flag size={14} /> : index + 1}
            </span>
            <span className="min-w-0 pt-1">
              {(index === 0 || index === last) && <span className="block text-[11.5px] font-semibold text-fg-3">{index === 0 ? text.start : text.end}</span>}
              <b className="block text-[15px] font-semibold text-fg">{stop.name}</b>
              {located && !linked && <span className="block text-[12px] tabular-nums text-fg-3">{coordinatesLabel(stop.lat as number, stop.lng as number, t.content.west)}</span>}
              {!linked && (
                <SiteAnchor link={directions} className="group/button mt-1.5 inline-flex w-fit items-center gap-1.5 text-[12.5px] font-semibold text-accent">
                  <Navigation size={13} className="transition-transform group-hover/button:rotate-12" />
                  {directions.label}
                </SiteAnchor>
              )}
            </span>
          </li>
        );
      })}
    </ol>
  );
}

function RouteSketch({ route }: { route: SiteRoute }) {
  const { locale } = useSite();
  const text = freeText(locale);
  const points = route.stops.flatMap((stop, index) => (stop.lat !== null && stop.lng !== null ? [{ index, name: stop.name, ...peruMapPoint(stop.lat, stop.lng) }] : []));
  const last = route.stops.length - 1;
  return (
    <figure data-testid="site-route-map" className="lift relative overflow-hidden rounded-card border border-line bg-surface p-5 shadow-card">
      <div className="relative aspect-[4/5] overflow-hidden rounded-2xl bg-[color-mix(in_srgb,var(--t1)_7%,var(--surface))]">
        <PeruMapBackdrop>
          <polyline points={points.map((point) => `${point.x},${point.y}`).join(" ")} fill="none" stroke="var(--brand)" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" strokeDasharray="6 5" vectorEffect="non-scaling-stroke" className="motion-safe:animate-[fade-in_900ms_ease-out_backwards]" />
        </PeruMapBackdrop>
        {points.map((point) => (
          <span key={point.index} title={point.name} className="group/dot absolute grid -translate-x-1/2 -translate-y-1/2 place-items-center" style={{ left: `${point.x}%`, top: `${point.y}%` }}>
            {point.index === 0 && <span className="absolute h-8 w-8 animate-ping rounded-full bg-[color-mix(in_srgb,var(--brand)_35%,transparent)]" />}
            <span className={cn("relative grid h-6 w-6 place-items-center rounded-full border-2 border-surface text-[10.5px] font-bold shadow transition-transform duration-300 group-hover/dot:scale-125", point.index === 0 || point.index === last ? "bg-brand text-brand-fg" : "bg-surface text-brand-ink")}>{point.index + 1}</span>
            <span className="pointer-events-none absolute top-7 whitespace-nowrap rounded-md bg-[#141a33] px-2 py-1 text-[11.5px] font-semibold text-white opacity-0 transition-opacity group-hover/dot:opacity-100">{point.name}</span>
          </span>
        ))}
      </div>
      <figcaption className="mt-3 flex items-center justify-between gap-2 text-[12.5px] text-fg-3">
        <span>{text.sketch}</span>
        <span className="tabular-nums">{text.stops(route.stops.length)}</span>
      </figcaption>
    </figure>
  );
}

export function RouteMapSection({ section, routes }: { section: SiteFreeSection; routes: SiteRoute[] }) {
  const { locale, base } = useSite();
  const text = freeText(locale);
  const route = routes.find((item) => item.slug === section.product);
  if (!route || route.stops.length < 2) return null;
  const mapped = routeOnPeruMap(route.stops);
  const first = route.stops[0];
  const start: ResolvedSiteLink = { key: `${section.id}-inicio`, path: mapsHref({ address: first.name, lat: first.lat, lng: first.lng }), label: text.startDirections, external: true };
  const body = localized(section.body, locale);
  return (
    <section data-testid="site-free:mapa_rutas" className={cn("grid items-start gap-5", mapped && "lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]")}>
      <div className="lift flex flex-col rounded-card border border-line bg-surface p-6 shadow-card sm:p-9">
        <SectionHeading eyebrow={text.route} title={localized(section.title, locale) || route.name} className="mb-4" />
        {body && <Paragraphs text={body} className="mb-5 text-[15px] leading-relaxed text-fg-2" />}
        <RouteStops route={route} linked={mapped} />
        <div className="mt-6 flex flex-wrap items-center gap-3 border-t border-line pt-5">
          {mapped && (
            <SiteAnchor link={start} className="group/button inline-flex w-fit items-center gap-2 rounded-control border border-line px-4 py-2.5 text-[13.5px] font-semibold text-accent transition hover:-translate-y-0.5 hover:border-accent">
              <Navigation size={15} className="transition-transform group-hover/button:rotate-12" />
              {start.label}
            </SiteAnchor>
          )}
          <Link href={siteHref(base, `/tours/${route.slug}`)} className="inline-flex items-center gap-1.5 text-[13.5px] font-semibold text-accent transition hover:gap-2.5" aria-label={`${text.seeTrip}: ${route.name}`}>
            {text.seeTrip}
            <ArrowRight size={15} />
          </Link>
          {!mapped && <span className="ml-auto inline-flex items-center gap-1.5 text-[12.5px] text-fg-3"><MapPin size={13} />{text.stops(route.stops.length)}</span>}
        </div>
      </div>
      {mapped && <RouteSketch route={route} />}
    </section>
  );
}

export function FreeSection({ section, data }: { section: SiteFreeSection; data?: Pick<HomeData, "kinds" | "collections" | "today" | "routes"> }) {
  if (section.type === "texto_imagen") return <TextImageSection section={section} />;
  if (section.type === "testimonios") return <TestimonialsSection section={section} />;
  if (section.type === "llamada") return <CallToActionBand section={section} />;
  if (section.type === "servicios") return <ServicesSection section={section} kinds={data?.kinds ?? []} />;
  if (section.type === "colecciones") return <CollectionSection section={section} collections={data?.collections ?? []} />;
  if (section.type === "horarios_hoy") return <TodaySection section={section} departures={data?.today ?? []} />;
  if (section.type === "prensa") return <PressSection section={section} />;
  if (section.type === "clientes") return <ClientsSection section={section} />;
  if (section.type === "casos") return <CasesSection section={section} />;
  if (section.type === "mapa_rutas") return <RouteMapSection section={section} routes={data?.routes ?? []} />;
  return <LocationSection section={section} />;
}
