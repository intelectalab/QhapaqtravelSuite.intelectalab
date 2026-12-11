import type { Metadata } from "next";
import { LookupForm } from "@/features/site/Account";
import { getSiteText, siteBase } from "@/lib/server/site";
import { siteHref } from "@/lib/site";
import { AuthFrame } from "../AuthFrame";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/cuenta/mi-reserva">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).account.lookup.metaTitle, robots: { index: false, follow: false } };
}

export default async function LookupPage({ params }: PageProps<"/sitio/[agencia]/cuenta/mi-reserva">) {
  const { agencia } = await params;
  const [base, site] = await Promise.all([siteBase(agencia), getSiteText(agencia)]);
  const t = site.account;

  return (
    <AuthFrame eyebrow={t.lookup.eyebrow} title={t.lookup.title} description={t.lookup.description} perks={t.perks} footer={{ text: t.lookup.all, label: t.signInToAccount, href: siteHref(base, "/cuenta/ingresar") }}>
      <LookupForm />
    </AuthFrame>
  );
}
