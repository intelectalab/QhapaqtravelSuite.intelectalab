import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";
import { LoginForm } from "@/features/site/Account";
import { accountToken, getSiteText, siteBase } from "@/lib/server/site";
import { siteHref } from "@/lib/site";
import { AuthFrame } from "../AuthFrame";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/cuenta/ingresar">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).account.login.metaTitle, robots: { index: false, follow: false } };
}

export default async function LoginPage({ params, searchParams }: PageProps<"/sitio/[agencia]/cuenta/ingresar">) {
  const { agencia } = await params;
  const query = await searchParams;
  const [base, site] = await Promise.all([siteBase(agencia), getSiteText(agencia)]);
  const t = site.account;
  if ((await accountToken(agencia)) && query.vencida !== "1") redirect(siteHref(base, "/cuenta"));
  const notice = query.vencida === "1" ? t.login.expired : query.salida === "1" ? t.login.loggedOut : undefined;

  return (
    <AuthFrame eyebrow={t.eyebrow} title={t.login.title} description={t.login.description} perks={t.perks} footer={{ text: t.login.noAccount, label: t.login.create, href: siteHref(base, "/cuenta/registro") }}>
      <LoginForm next={typeof query.next === "string" ? query.next : undefined} notice={notice} />
      <p className="mt-5 text-[13px] text-fg-3">
        {t.login.guest}{" "}
        <Link href={siteHref(base, "/cuenta/mi-reserva")} className="font-semibold text-accent hover:underline">
          {t.login.guestLink}
        </Link>
      </p>
      <p className="mt-2 text-[13px] text-fg-3">
        {t.login.group}{" "}
        <Link href={siteHref(base, "/mi-viaje")} className="font-semibold text-accent hover:underline">
          {t.login.groupLink}
        </Link>
      </p>
    </AuthFrame>
  );
}
