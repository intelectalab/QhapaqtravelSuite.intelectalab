import type { Metadata } from "next";
import { AccountNav, VerifyNotice } from "@/features/site/Account";
import { PageHero } from "@/features/site/Hero";
import { getSiteText, requireAccount } from "@/lib/server/site";
import type { AccountMe, AccountReceivables } from "@/lib/site";

export async function generateMetadata({ params }: LayoutProps<"/sitio/[agencia]/cuenta">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).account.eyebrow, robots: { index: false, follow: false } };
}

export default async function AccountLayout({ children, params }: LayoutProps<"/sitio/[agencia]/cuenta">) {
  const { agencia } = await params;
  const [me, receivables, site] = await Promise.all([requireAccount<AccountMe>(agencia, "/me"), requireAccount<AccountReceivables>(agencia, "/me/receivables?status=open"), getSiteText(agencia)]);
  const t = site.account;
  const due = receivables.items.filter((item) => item.can_pay).length;

  return (
    <>
      <PageHero eyebrow={t.eyebrow} title={t.hello(me.name.split(" ")[0])} description={me.passenger ? t.panelPassenger : t.panelDescription} />
      <div className="mx-auto grid max-w-[1240px] gap-6 px-5 pt-8 sm:px-8 lg:grid-cols-[240px_1fr]">
        <aside className="lg:sticky lg:top-24 lg:self-start">
          <AccountNav pending={due} />
        </aside>
        <div className="grid min-w-0 content-start gap-5">
          {!me.verified && <VerifyNotice email={me.login_email} />}
          {children}
        </div>
      </div>
    </>
  );
}
