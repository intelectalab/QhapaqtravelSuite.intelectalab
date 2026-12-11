import { Clock4, Compass, MessagesSquare } from "lucide-react";
import type { Metadata } from "next";
import { TailorMadeForm } from "@/features/site/Forms";
import { Breadcrumbs, PageHero } from "@/features/site/Hero";
import { getSiteDestinations, getSiteText, siteBase } from "@/lib/server/site";
import { pickListing, siteHref } from "@/lib/site";

const STEP_ICONS = [MessagesSquare, Compass, Clock4];

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/viajes-a-medida">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).tailored.eyebrow };
}

export default async function TailorMadePage({ params, searchParams }: PageProps<"/sitio/[agencia]/viajes-a-medida">) {
  const [{ agencia }, search] = await Promise.all([params, searchParams]);
  const [{ items }, base, site] = await Promise.all([getSiteDestinations(agencia), siteBase(agencia), getSiteText(agencia)]);
  const t = site.tailored;
  const picked = pickListing(search);
  const producto = typeof search.producto === "string" ? search.producto : undefined;

  return (
    <>
      <PageHero eyebrow={t.eyebrow} title={t.title} description={t.description}>
        <div className="mt-5">
          <Breadcrumbs items={[{ label: site.common.home, href: siteHref(base) }, { label: t.eyebrow }]} />
        </div>
      </PageHero>
      <div className="mx-auto grid max-w-[1240px] gap-8 px-5 pt-10 sm:px-8 lg:grid-cols-[1fr_320px]">
        <TailorMadeForm destinations={items.map((item) => ({ value: item.slug, label: item.name }))} initial={{ destino: picked.destino, fecha: picked.fecha, viajeros: picked.viajeros, producto }} />
        <aside className="grid gap-3 lg:sticky lg:top-24 lg:self-start">
          {t.steps.map(({ title, text }, index) => {
            const Icon = STEP_ICONS[index] ?? Compass;
            return (
              <div key={title} className="lift flex gap-3 rounded-card border border-line bg-surface p-4 shadow-card animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]" style={{ animationDelay: `${index * 70}ms` }}>
                <span className="grid h-10 w-10 flex-none place-items-center rounded-xl bg-[color-mix(in_srgb,var(--brand)_10%,transparent)] text-brand-ink">
                  <Icon size={18} />
                </span>
                <span>
                  <b className="block text-[14px] font-semibold text-fg">{title}</b>
                  <span className="text-[13px] leading-relaxed text-fg-2">{text}</span>
                </span>
              </div>
            );
          })}
        </aside>
      </div>
    </>
  );
}
