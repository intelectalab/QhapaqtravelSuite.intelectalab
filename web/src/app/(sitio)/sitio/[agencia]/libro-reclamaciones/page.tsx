import { BookOpenText } from "lucide-react";
import type { Metadata } from "next";
import { ClaimForm } from "@/features/site/Forms";
import { Breadcrumbs, PageHero } from "@/features/site/Hero";
import { getSiteProfile, getSiteText, siteBase } from "@/lib/server/site";
import { siteHref } from "@/lib/site";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/libro-reclamaciones">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).claims.metaTitle };
}

export default async function ClaimBookPage({ params }: PageProps<"/sitio/[agencia]/libro-reclamaciones">) {
  const { agencia } = await params;
  const [profile, base, site] = await Promise.all([getSiteProfile(agencia), siteBase(agencia), getSiteText(agencia)]);
  const t = site.claims;
  const sedes = profile.sedes.map((sede) => ({ value: sede.id, label: sede.name }));

  return (
    <>
      <PageHero eyebrow={t.eyebrow} title={t.title} description={t.description(profile.agency.legal_name, profile.agency.ruc, profile.claims_days)}>
        <div className="mt-5">
          <Breadcrumbs items={[{ label: site.common.home, href: siteHref(base) }, { label: t.title }]} />
        </div>
      </PageHero>
      <div className="mx-auto grid max-w-[1240px] gap-8 px-5 pt-10 sm:px-8 lg:grid-cols-[1fr_320px]">
        <ClaimForm sedes={sedes} responseDays={profile.claims_days} />
        <aside className="lg:sticky lg:top-24 lg:self-start">
          <div className="rounded-card border border-line bg-surface p-5 shadow-card">
            <BookOpenText size={22} className="text-brand-ink" />
            <h2 className="mt-3 text-[15px] font-semibold text-fg">{t.provider}</h2>
            <dl className="mt-2 grid gap-1.5 text-[13px] text-fg-2">
              <dt className="text-fg-3">{t.legalName}</dt>
              <dd className="font-semibold text-fg">{profile.agency.legal_name}</dd>
              <dt className="mt-1 text-fg-3">{t.ruc}</dt>
              <dd className="font-semibold text-fg">{profile.agency.ruc}</dd>
              <dt className="mt-1 text-fg-3">{t.address}</dt>
              <dd>{profile.agency.address}</dd>
            </dl>
            <p className="mt-4 rounded-xl bg-surface-2 px-3 py-2.5 text-[12.5px] leading-relaxed text-fg-2">{t.note}</p>
          </div>
        </aside>
      </div>
    </>
  );
}
