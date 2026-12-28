import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { CartSummary } from "@/features/site/Cart";
import { CheckoutWizard } from "@/features/site/CheckoutWizard";
import { TrackEvent } from "@/features/site/SiteAnalytics";
import { Breadcrumbs, PageHero } from "@/features/site/Hero";
import { capitalize, formatDate, formatMoney } from "@/lib/format";
import { accountFetch, accountToken, getCheckoutTerms, getSiteCart, getSiteProfile, getSiteText, siteBase, siteLocale } from "@/lib/server/site";
import { siteHref, type AccountMe } from "@/lib/site";
import { DATE_LOCALE } from "@/lib/site-i18n";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/checkout">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).checkout.metaTitle, robots: { index: false, follow: false } };
}

export default async function CheckoutPage({ params, searchParams }: PageProps<"/sitio/[agencia]/checkout">) {
  const [{ agencia }, { modo }] = await Promise.all([params, searchParams]);
  const [cart, base, terms, profile, me] = await Promise.all([getSiteCart(agencia), siteBase(agencia), getCheckoutTerms(agencia), getSiteProfile(agencia), accountToken(agencia).then((token) => (token ? accountFetch<AccountMe>(agencia, "/me") : null))]);
  if (!cart || cart.items.length === 0 || cart.items.some((item) => item.quote === null) || terms === null) redirect(siteHref(base, "/carrito"));
  const account = me?.ok ? me.data : null;
  const [site, locale] = await Promise.all([getSiteText(agencia), siteLocale()]);
  const t = site.checkout;

  return (
    <>
      <TrackEvent event="begin_checkout" params={{ items: cart.items.length, value: Number(terms.total), currency: terms.currency }} />
      <PageHero eyebrow={t.eyebrow} title={t.title} description={t.description}>
        <div className="mt-5">
          <Breadcrumbs items={[{ label: site.common.home, href: siteHref(base) }, { label: site.cart.crumb, href: siteHref(base, "/carrito") }, { label: t.title }]} />
        </div>
      </PageHero>
      <div className="mx-auto grid max-w-[1240px] gap-6 px-5 pt-10 sm:px-8 lg:grid-cols-[1fr_360px]">
        <CheckoutWizard terms={terms} walletPhone={profile.agency.phone} cart={cart} account={account} initialMode={typeof modo === "string" ? modo : undefined} loginHref={siteHref(base, "/cuenta/ingresar?next=/checkout")} />
        <aside data-testid="checkout-summary" data-total={Number(terms.total).toFixed(2)} className="grid gap-4 lg:sticky lg:top-24 lg:self-start">
          <ul className="grid gap-2">
            {cart.items.map((item) => (
              <li key={item.line} className="rounded-2xl border border-line bg-surface px-4 py-3 text-[13px]">
                <b className="block font-semibold text-fg">{item.product.name}</b>
                <span className="text-fg-3">{capitalize(formatDate(item.date, "long", DATE_LOCALE[locale]))}</span>
                {item.quote && <span className="float-right font-semibold tabular-nums text-fg">{formatMoney(item.quote.total, item.quote.currency)}</span>}
              </li>
            ))}
          </ul>
          <CartSummary cart={cart} />
        </aside>
      </div>
    </>
  );
}
