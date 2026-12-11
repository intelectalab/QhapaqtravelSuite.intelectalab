import { CheckCircle2, CircleAlert } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { getSiteText, sendSite, siteBase } from "@/lib/server/site";
import { siteHref } from "@/lib/site";
import { AuthFrame } from "../AuthFrame";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/cuenta/verificar">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).account.verify.metaTitle, robots: { index: false, follow: false } };
}

export default async function VerifyPage({ params, searchParams }: PageProps<"/sitio/[agencia]/cuenta/verificar">) {
  const { agencia } = await params;
  const query = await searchParams;
  const [base, site] = await Promise.all([siteBase(agencia), getSiteText(agencia)]);
  const t = site.account;
  const email = typeof query.email === "string" ? query.email : "";
  const token = typeof query.token === "string" ? query.token : "";
  const result = email && token ? await sendSite<{ email: string }>(agencia, "/auth/email/verify", { email, token }) : null;
  const ok = result?.ok === true;

  return (
    <AuthFrame eyebrow={t.eyebrow} title={ok ? t.verify.okTitle : t.verify.failTitle} description={ok ? t.verify.okDescription : t.verify.failDescription} perks={t.perks}>
      <div className="flex items-start gap-3">
        {ok ? <CheckCircle2 size={26} className="flex-none text-ok" /> : <CircleAlert size={26} className="flex-none text-bad" />}
        <div className="text-[14px] leading-relaxed text-fg-2">
          <p>{ok ? t.verify.confirmed(result?.data?.email ?? email) : (result?.error?.message ?? t.verify.openFull)}</p>
          <Link href={siteHref(base, "/cuenta")} className="mt-4 inline-flex h-11 items-center rounded-control bg-brand px-5 text-[14px] font-semibold text-brand-fg transition hover:brightness-110">
            {t.verify.goAccount}
          </Link>
        </div>
      </div>
    </AuthFrame>
  );
}
