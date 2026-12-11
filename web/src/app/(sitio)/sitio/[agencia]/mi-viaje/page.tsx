import type { Metadata } from "next";
import { TripLinkForm } from "@/features/site/Account";
import { getSiteText, siteBase } from "@/lib/server/site";
import { siteHref } from "@/lib/site";
import { AuthFrame } from "../cuenta/AuthFrame";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/mi-viaje">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).account.trip.metaTitle, robots: { index: false, follow: false } };
}

export default async function TripAccessPage({ params, searchParams }: PageProps<"/sitio/[agencia]/mi-viaje">) {
  const { agencia } = await params;
  const { vencido } = await searchParams;
  const [base, site] = await Promise.all([siteBase(agencia), getSiteText(agencia)]);
  const t = site.account;

  return (
    <AuthFrame eyebrow={t.trip.eyebrow} title={t.trip.title} description={t.trip.description} perks={t.perks} footer={{ text: t.trip.footer, label: t.signInToAccount, href: siteHref(base, "/cuenta/ingresar") }}>
      {vencido === "1" && <p className="mb-4 rounded-xl border border-[color-mix(in_srgb,var(--warn)_35%,transparent)] bg-[color-mix(in_srgb,var(--warn)_8%,var(--surface))] px-4 py-3 text-[13.5px] text-fg">{t.trip.expired}</p>}
      <TripLinkForm />
    </AuthFrame>
  );
}
