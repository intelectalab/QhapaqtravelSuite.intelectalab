import type { Metadata } from "next";
import { ForgotForm } from "@/features/site/Account";
import { getSiteText, siteBase } from "@/lib/server/site";
import { siteHref } from "@/lib/site";
import { AuthFrame } from "../AuthFrame";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/cuenta/recuperar">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).account.forgot.metaTitle, robots: { index: false, follow: false } };
}

export default async function ForgotPage({ params }: PageProps<"/sitio/[agencia]/cuenta/recuperar">) {
  const { agencia } = await params;
  const [base, site] = await Promise.all([siteBase(agencia), getSiteText(agencia)]);
  const t = site.account;

  return (
    <AuthFrame eyebrow={t.eyebrow} title={t.forgot.title} description={t.forgot.description} perks={t.perks} footer={{ text: t.forgot.remembered, label: t.forgot.back, href: siteHref(base, "/cuenta/ingresar") }}>
      <ForgotForm />
    </AuthFrame>
  );
}
