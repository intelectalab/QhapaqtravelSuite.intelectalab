"use client";

import { ArrowRight, MapPin, Navigation, Quote } from "lucide-react";
import { LocationMap } from "@/features/site/Content";
import { SectionHeading } from "@/features/site/Bits";
import { SiteAnchor } from "@/features/site/SiteAnchor";
import { useSite } from "@/features/site/SiteContext";
import { cn } from "@/lib/cn";
import { freeSectionLink, localized, mapsHref, siteImageHref, type PromoTone, type ResolvedSiteLink, type SiteFreeSection } from "@/lib/site-design";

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
  const mapped = section.lat !== null && section.lng !== null;
  const directions: ResolvedSiteLink = { key: `${section.id}-mapa`, path: mapsHref(section), label: t.content.directions, external: true };
  return (
    <section data-testid="site-free:ubicacion" className={cn("grid items-stretch gap-5", mapped && "lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]")}>
      <div className="lift group flex flex-col justify-center rounded-card border border-line bg-surface p-6 shadow-card sm:p-9">
        <SectionHeading eyebrow={t.content.location} title={title} className="mb-4" />
        {body && <Paragraphs text={body} className="text-[15px] leading-relaxed text-fg-2" />}
        <p className="mt-5 flex items-start gap-3 rounded-2xl bg-surface-2 px-4 py-3.5 text-[14.5px] font-semibold text-fg">
          <MapPin size={18} className="mt-0.5 flex-none text-brand-ink transition-transform duration-300 group-hover:-translate-y-0.5" />
          <span className="select-text">{section.address}</span>
        </p>
        <SiteAnchor link={directions} className="group/button mt-5 inline-flex w-fit items-center gap-2 rounded-control border border-line px-4 py-2.5 text-[13.5px] font-semibold text-accent transition hover:-translate-y-0.5 hover:border-accent">
          <Navigation size={15} className="transition-transform group-hover/button:rotate-12" />
          {directions.label}
        </SiteAnchor>
      </div>
      {section.lat !== null && section.lng !== null && <LocationMap name={title || section.address} lat={section.lat} lng={section.lng} />}
    </section>
  );
}

export function FreeSection({ section }: { section: SiteFreeSection }) {
  if (section.type === "texto_imagen") return <TextImageSection section={section} />;
  if (section.type === "testimonios") return <TestimonialsSection section={section} />;
  if (section.type === "llamada") return <CallToActionBand section={section} />;
  return <LocationSection section={section} />;
}
