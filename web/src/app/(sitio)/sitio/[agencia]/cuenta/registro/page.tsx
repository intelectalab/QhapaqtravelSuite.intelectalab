import type { Metadata } from "next";
import { RegisterForm } from "@/features/site/Account";
import { getSiteText, siteBase } from "@/lib/server/site";
import { siteHref } from "@/lib/site";
import { AuthFrame } from "../AuthFrame";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/cuenta/registro">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).account.register.metaTitle, robots: { index: false, follow: false } };
}

export default async function RegisterPage({ params }: PageProps<"/sitio/[agencia]/cuenta/registro">) {
  const { agencia } = await params;
  const [base, site] = await Promise.all([siteBase(agencia), getSiteText(agencia)]);
  const t = site.account;

  return (
    <AuthFrame eyebrow={t.eyebrow} title={t.register.title} description={t.register.description} perks={t.perks} footer={{ text: t.register.haveAccount, label: t.register.signInHere, href: siteHref(base, "/cuenta/ingresar") }}>
      <RegisterForm />
    </AuthFrame>
  );
}
