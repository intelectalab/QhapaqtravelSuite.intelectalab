import { CalendarClock, FileWarning, History } from "lucide-react";
import { ProductText } from "@/components/shell/BrandMark";
import Link from "next/link";
import type { ReactNode } from "react";
import { cn } from "@/lib/cn";
import { slugify } from "@/lib/landing-content";
import { LEGAL_PAGES, legalDate, legalHref, originalLegal, type LegalKey, type PublishedLegal } from "./content/legal";
import { LegalSections } from "./LegalSections";
import { PageHero } from "./Section";

function Note({ icon, children }: { icon: ReactNode; children: ReactNode }) {
  return (
    <div role="note" className="mb-3 flex gap-3 rounded-[6px] border border-[color-mix(in_srgb,var(--warn)_40%,transparent)] bg-[color-mix(in_srgb,var(--warn)_10%,var(--surface))] p-4 last-of-type:mb-0">
      {icon}
      <p className="text-[15px] leading-relaxed text-fg-2">{children}</p>
    </div>
  );
}

export function LegalDocument({ text, current }: { text: PublishedLegal; current: LegalKey }) {
  const announced = text.upcoming?.version === text.version;
  return (
    <>
      <PageHero eyebrow="Legal" title={text.title} description={<ProductText text={text.summary} />} />
      <div className="mx-auto grid max-w-[1152px] gap-10 px-5 border-t border-line py-10 sm:px-8 sm:py-12 lg:grid-cols-[260px_minmax(0,1fr)]">
        <aside className="lg:sticky lg:top-24 lg:self-start">
          <nav aria-label="Documentos legales" className="grid gap-1 rounded-[6px] border border-line bg-surface p-2">
            {LEGAL_PAGES.map((page) => (
              <Link key={page.href} href={page.href} aria-current={page.key === current ? "page" : undefined} className={cn("rounded-[6px] px-3 py-2 text-[15px] font-semibold transition", page.key === current ? "bg-surface-2 text-fg" : "text-fg-2 hover:bg-surface-2 hover:text-fg")}>
                {page.label}
              </Link>
            ))}
          </nav>
          <ol className="mt-4 hidden gap-1 px-2 lg:grid">
            {text.sections.map((section, index) => (
              <li key={section.title}>
                <a href={`#${slugify(section.title)}`} className="flex gap-2 rounded-[6px] px-1.5 py-1 text-[14px] text-fg-3 transition hover:text-fg">
                  <span className="font-mono">{index + 1}.</span>
                  {section.title}
                </a>
              </li>
            ))}
          </ol>
        </aside>
        <div className="min-w-0 max-w-[760px]">
          {text.provisional && (
            <Note icon={<FileWarning size={20} className="mt-0.5 flex-none text-warn" />}>
              <b className="text-fg">Texto provisional, pendiente de revisión legal.</b> Este documento resume cómo funciona hoy <ProductText text="{producto}" />. Su versión final la aprobará la gerencia con su asesoría legal antes del lanzamiento comercial.
            </Note>
          )}
          {!text.is_current && (
            <Note icon={<History size={20} className="mt-0.5 flex-none text-warn" />}>
              <b className="text-fg">{announced ? `Esta versión rige desde el ${legalDate(text.effective_on)}.` : "Esta versión ya no está vigente."}</b>{" "}
              <Link href={legalHref(current)} className="font-semibold text-accent hover:underline">
                Lee la versión {text.current_version}, vigente hoy
              </Link>
              .
            </Note>
          )}
          {text.is_current && text.upcoming && (
            <Note icon={<CalendarClock size={20} className="mt-0.5 flex-none text-warn" />}>
              <b className="text-fg">Cambia el {legalDate(text.upcoming.effective_on)}.</b> {text.upcoming.note}{" "}
              <Link href={legalHref(current, text.upcoming.version)} className="font-semibold text-accent hover:underline">
                Lee la versión {text.upcoming.version}
              </Link>
              .
            </Note>
          )}
          <p className="mt-6 font-mono text-[14px] text-fg-3">
            Versión {text.version}
            {text.provisional ? " provisional" : ""}, {text.effective_on === originalLegal(current).effective_on ? "actualizado el" : "vigente desde el"} {legalDate(text.effective_on)}
          </p>
          <LegalSections sections={text.sections} />
        </div>
      </div>
    </>
  );
}
