import { CircleCheckBig, Hourglass } from "lucide-react";
import Link from "next/link";
import { StatusBadge } from "@/components/ui/Badge";
import { siteStatusLabel } from "@/lib/site-values";
import { EmptyState } from "@/components/ui/EmptyState";
import { OrderPayment } from "@/features/site/PayButton";
import { cn } from "@/lib/cn";
import { formatDate, formatMoney } from "@/lib/format";
import { getSitePaymentGateway, getSiteProfile, getSiteText, requireAccount, siteBase, siteLocale } from "@/lib/server/site";
import { siteHref, type AccountMe, type AccountReceivables } from "@/lib/site";
import { DATE_LOCALE } from "@/lib/site-i18n";

export default async function AccountPaymentsPage({ params }: PageProps<"/sitio/[agencia]/cuenta/pagos">) {
  const { agencia } = await params;
  const [data, me, profile, base, gateway, site, locale] = await Promise.all([requireAccount<AccountReceivables>(agencia, "/me/receivables?status=open"), requireAccount<AccountMe>(agencia, "/me"), getSiteProfile(agencia), siteBase(agencia), getSitePaymentGateway(agencia), getSiteText(agencia), siteLocale()]);
  const t = site.account.payments;
  const pay = site.checkout.payNow;
  const payable = data.totals.payable.filter((money) => Number(money.amount) > 0);
  const pending = data.totals.pending.filter((money) => Number(money.amount) > 0);
  const tours = data.by_tour ?? [];

  return (
    <>
      <div>
        <h2 className="text-[20px] font-bold tracking-tight text-fg">{t.title}</h2>
        <p className="text-[13px] text-fg-3">{t.description}</p>
      </div>

      {me.passenger ? (
        <div className="rounded-card border border-line bg-surface p-6 shadow-card">
          <EmptyState icon={<CircleCheckBig size={22} />} title={t.passengerTitle} description={t.passengerBody} />
        </div>
      ) : data.items.length === 0 ? (
        <div className="rounded-card border border-line bg-surface p-6 shadow-card">
          <EmptyState icon={<CircleCheckBig size={22} />} title={t.clearTitle} description={t.clearBody} />
        </div>
      ) : (
        <>
          <div className="grid gap-3 sm:grid-cols-2">
            <div className="lift rounded-card border border-line bg-surface p-4 shadow-card">
              <span className="text-[12.5px] font-semibold text-fg-3">{t.toPay}</span>
              <b className="mt-1 block text-[20px] font-bold text-fg">{payable.length > 0 ? payable.map((money) => formatMoney(money.amount, money.currency)).join(" + ") : formatMoney(0)}</b>
            </div>
            <div className="lift rounded-card border border-line bg-surface p-4 shadow-card">
              <span className="inline-flex items-center gap-1.5 text-[12.5px] font-semibold text-fg-3">
                <Hourglass size={13} />
                {t.validating}
              </span>
              <b className="mt-1 block text-[20px] font-bold text-fg">{pending.length > 0 ? pending.map((money) => formatMoney(money.amount, money.currency)).join(" + ") : "—"}</b>
            </div>
          </div>

          {tours.length > 1 && (
            <div className="lift rounded-card border border-line bg-surface p-4 shadow-card">
              <span className="text-[12.5px] font-semibold text-fg-3">{t.perTour}</span>
              <ul className="mt-2 grid gap-1.5">
                {tours.map((tour) => (
                  <li key={tour.code} className="flex items-center justify-between gap-3 rounded-xl px-2.5 py-1.5 text-[13.5px] transition-colors hover:bg-surface-2">
                    <span className="min-w-0 truncate text-fg-2">
                      {tour.title} <span className="text-fg-3">· {tour.code}</span>
                    </span>
                    <b className="flex-none font-semibold text-fg">{tour.amounts.map((money) => formatMoney(money.amount, money.currency)).join(" + ")}</b>
                  </li>
                ))}
              </ul>
              {data.split_hint && <p className="mt-2.5 text-[13px] text-fg-2">{data.split_hint}</p>}
            </div>
          )}

          <ul className="grid gap-4">
            {data.items.map((item) => {
              const overdue = item.status === "vencida";
              return (
                <li key={item.code} className={cn("rounded-card border bg-surface p-5 shadow-card", overdue ? "border-[color-mix(in_srgb,var(--bad)_35%,transparent)]" : "border-line")}>
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0">
                      <span className="text-[12px] font-semibold text-fg-3">
                        {item.code} ·{" "}
                        <Link href={siteHref(base, `/cuenta/reservas/${item.reservation}`)} className="text-accent hover:underline">
                          {item.reservation}
                        </Link>
                      </span>
                      <h3 className="text-[15.5px] font-bold tracking-tight text-fg">{item.concept}</h3>
                      <p className="text-[13px] text-fg-2">
                        {item.reservation_title} · {t.due(overdue, formatDate(item.due_date, "short", DATE_LOCALE[locale]))}
                      </p>
                    </div>
                    <div className="text-right">
                      <StatusBadge status={item.status} label={siteStatusLabel(locale, item.status)} />
                      <b className="mt-1.5 block text-[17px] font-bold text-fg">{item.can_pay ? formatMoney(item.payable, item.currency) : t.toValidate}</b>
                      <span className="text-[12px] text-fg-3">
                        {t.of(formatMoney(item.amount, item.currency))}
                        {Number(item.paid) > 0 ? t.paidSoFar(formatMoney(item.paid, item.currency)) : ""}
                      </span>
                    </div>
                  </div>
                  {Number(item.pending) > 0 && (
                    <p className="mt-3 rounded-xl bg-[color-mix(in_srgb,var(--info)_8%,var(--surface))] px-3.5 py-2.5 text-[13px] text-fg-2">
                      {t.pending(formatMoney(item.pending, item.currency), item.can_pay)}
                    </p>
                  )}
                  {item.can_pay && (
                    <details className="group mt-4 rounded-xl border border-line">
                      <summary className="flex h-12 cursor-pointer list-none items-center justify-between px-4 text-[14px] font-semibold text-fg">
                        {pay(formatMoney(item.payable, item.currency))}
                        <span className="text-[12.5px] font-medium text-fg-3 group-open:hidden">{data.methods.map((method) => site.payment.methods[method.value] ?? method.label).join(" · ")}</span>
                      </summary>
                      <div className="border-t border-line p-4">
                        <OrderPayment target="receivable" surcharge={item.card_surcharge} currency={item.currency} code={item.code} label={pay(formatMoney(item.payable, item.currency))} amountLabel={formatMoney(item.payable, item.currency)} methods={data.methods} accounts={data.bank_accounts} walletPhone={profile.agency.phone} gateway={gateway} />
                      </div>
                    </details>
                  )}
                </li>
              );
            })}
          </ul>
        </>
      )}
    </>
  );
}
