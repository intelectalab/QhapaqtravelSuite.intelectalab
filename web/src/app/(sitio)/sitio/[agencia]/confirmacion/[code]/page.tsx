import { CalendarDays, CheckCircle2, CircleDashed, Clock3, Receipt, Ticket, UsersRound } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { StatusBadge } from "@/components/ui/Badge";
import { siteStatusLabel } from "@/lib/site-values";
import { DownloadButton } from "@/components/ui/DownloadButton";
import { HoldTimer } from "@/features/site/Cart";
import { PageHero } from "@/features/site/Hero";
import { OrderPayment } from "@/features/site/PayButton";
import { parseGatewayInfo } from "@/lib/payment-gateway";
import { TrackEvent } from "@/features/site/SiteAnalytics";
import { TransferProofUpload } from "@/features/site/TransferProof";
import { uploadOrderProof } from "@/app/(sitio)/sitio/[agencia]/transfer-actions";
import { cn } from "@/lib/cn";
import { capitalize, formatDate, formatDateTime, formatMoney } from "@/lib/format";
import { getSiteOrder, getSiteProfile, getSiteText, siteBase, siteLocale } from "@/lib/server/site";
import { siteHref } from "@/lib/site";
import { DATE_LOCALE } from "@/lib/site-i18n";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/confirmacion/[code]">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).confirmation.metaTitle, robots: { index: false, follow: false } };
}

export default async function ConfirmationPage({ params }: PageProps<"/sitio/[agencia]/confirmacion/[code]">) {
  const { agencia, code } = await params;
  const [order, base, profile, site, locale] = await Promise.all([getSiteOrder(agencia, code), siteBase(agencia), getSiteProfile(agencia), getSiteText(agencia), siteLocale()]);
  const t = site.confirmation;
  const dateLocale = DATE_LOCALE[locale];
  const day = (iso: string) => formatDate(iso, "short", dateLocale);
  const moment = (iso: string) => formatDateTime(iso, true, dateLocale);
  const paid = order.status === "confirmado";
  const rejected = order.status === "pago_rechazado";
  const closed = order.status === "cancelado" || order.status === "expirado";
  const balance = paid && Number(order.due) > 0;
  const canPay = Number(order.due) > 0 && ["pago_pendiente", "pago_rechazado", "confirmado"].includes(order.status);
  const groupSize = Math.max(0, ...order.reservations.flatMap((reservation) => reservation.services.map((service) => service.pax)));
  const pendingTravelers = order.status === "cancelado" ? 0 : Math.max(0, groupSize - order.passengers.length);
  const steps = [
    { label: t.steps.created, done: true },
    { label: t.steps.paid, done: paid },
    { label: t.steps.services, done: paid && order.reservations.every((r) => ["confirmada", "en_operacion", "completada", "reprogramada"].includes(r.status)) },
    { label: t.steps.vouchers, done: order.reservations.some((r) => r.vouchers.length > 0) },
  ];

  return (
    <>
      <TrackEvent event={paid ? "purchase" : "purchase_pending"} params={{ transaction_id: order.code, value: Number(order.total), currency: order.currency }} />
      <PageHero
        eyebrow={t.order(order.code)}
        title={paid ? t.paidTitle : closed ? (order.status === "expirado" ? t.expiredTitle : t.cancelledTitle) : order.status === "pago_por_validar" ? t.validatingTitle : t.readyTitle}
        description={
          paid
            ? t.paidBody(order.customer.email)
            : closed
              ? t.closedBody
              : order.status === "pago_por_validar"
                ? order.proof
                  ? t.proofBody
                  : t.operationBody
                : t.readyBody
        }
      />
      <div className="mx-auto grid max-w-[1240px] gap-6 px-5 pt-10 sm:px-8 lg:grid-cols-[1fr_340px]">
        <div className="grid gap-5">
          {order.status === "pago_por_validar" && (
            <section className="rounded-card border border-[color-mix(in_srgb,var(--info)_35%,transparent)] bg-[color-mix(in_srgb,var(--info)_8%,var(--surface))] p-5">
              <h2 className="text-[16px] font-semibold text-fg">{order.proof ? t.proofTitle : t.validatingTitle}</h2>
              <p className="mt-1.5 text-[13.5px] leading-relaxed text-fg-2">
                {order.proof ? t.proofDetail : t.operationDetail}
                {order.auto_cancel_at && t.autoCancel(moment(order.auto_cancel_at))}
              </p>
              <div className="mt-4">
                <TransferProofUpload action={uploadOrderProof.bind(null, agencia, order.code)} uploadedAt={order.proof?.uploaded_at ?? null} />
              </div>
            </section>
          )}

          {canPay && (
            <section className={cn("rounded-card border p-5", rejected ? "border-[color-mix(in_srgb,var(--bad)_35%,transparent)] bg-[color-mix(in_srgb,var(--bad)_6%,var(--surface))]" : "border-[color-mix(in_srgb,var(--warn)_35%,transparent)] bg-[color-mix(in_srgb,var(--warn)_8%,var(--surface))]")}>
              <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-[16px] font-semibold text-fg">{balance ? t.balanceTitle : rejected ? t.rejectedTitle : t.completeTitle}</h2>
                {!balance && order.hold_expires_at && <HoldTimer until={order.hold_expires_at} />}
              </div>
              <p className="mt-1.5 text-[13.5px] leading-relaxed text-fg-2">
                {balance
                  ? t.balanceBody(formatMoney(order.due, order.currency), order.balance_due_date ? day(order.balance_due_date) : null)
                  : rejected
                    ? `${order.attempts[0]?.message ?? t.bankRejected}${t.rejectedBody}`
                    : order.pay_later
                      ? t.laterBody(order.hold_expires_at ? moment(order.hold_expires_at) : "", formatMoney(order.due, order.currency))
                      : t.pendingBody(formatMoney(order.due, order.currency), order.pay_mode === "anticipo")}
              </p>
              <div className="mt-4">
                <OrderPayment surcharge={order.card_surcharge} currency={order.currency} code={order.code} label={site.checkout.payNow(formatMoney(order.due, order.currency))} amountLabel={formatMoney(order.due, order.currency)} methods={order.methods} accounts={order.bank_accounts} walletPhone={profile.agency.phone} gateway={parseGatewayInfo(order.gateway)} />
              </div>
            </section>
          )}

          {order.reservations.map((reservation, index) => (
            <article key={reservation.code} className="rounded-card border border-line bg-surface p-5 shadow-card animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]" style={{ animationDelay: `${index * 60}ms` }}>
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <span className="text-[12px] font-semibold text-fg-3">{t.reservation(reservation.code)}</span>
                  <h2 className="text-[17px] font-bold tracking-tight text-fg">{reservation.title}</h2>
                  <p className="mt-0.5 inline-flex items-center gap-1.5 text-[13px] text-fg-2">
                    <CalendarDays size={14} className="text-fg-3" />
                    {capitalize(formatDate(reservation.date, "long", dateLocale))}
                  </p>
                </div>
                <StatusBadge status={reservation.status} label={siteStatusLabel(locale, reservation.status)} />
              </div>
              <ul className="mt-4 grid gap-2">
                {reservation.services.map((service) => (
                  <li key={`${service.name}-${service.date}`} className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[13px]">
                    <span>
                      {service.name}
                      <span className="text-fg-3">
                        {" "}
                        · {t.spots(service.pax)}
                        {service.time && ` · ${service.time} h`}
                      </span>
                    </span>
                    <span className="text-[12px] font-semibold text-fg-2">{service.confirmation ? t.confirmed(service.confirmation) : t.toConfirm}</span>
                  </li>
                ))}
              </ul>
              <ul className="mt-3 grid gap-1.5">
                {reservation.receivables.map((receivable) => (
                  <li key={receivable.code} className="flex flex-wrap items-center justify-between gap-2 text-[13px] text-fg-2">
                    <span className="inline-flex items-center gap-1.5">
                      <Receipt size={14} className="text-fg-3" />
                      {t.dueOn(receivable.code, day(receivable.due_date))}
                    </span>
                    <span className="tabular-nums">
                      {t.paidOf(formatMoney(receivable.paid, receivable.currency), formatMoney(receivable.amount, receivable.currency))}
                    </span>
                  </li>
                ))}
              </ul>
              {reservation.vouchers.length > 0 && (
                <div className="mt-4 border-t border-line pt-4">
                  <h3 className="text-[13.5px] font-semibold text-fg">{t.vouchers}</h3>
                  <ul className="mt-2 grid gap-2">
                    {reservation.vouchers.map((voucher) => (
                      <li key={voucher.code} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line px-3.5 py-2.5 text-[13px] transition-colors hover:bg-surface-2">
                        <span className="inline-flex min-w-0 items-center gap-2">
                          <Ticket size={15} className="flex-none text-fg-3" />
                          <span className="min-w-0">
                            <span className="block truncate font-medium text-fg">{voucher.label}</span>
                            <span className="text-[12px] text-fg-3">
                              {voucher.code} · {day(voucher.date)}
                            </span>
                          </span>
                        </span>
                        <DownloadButton href={`/sitio/${agencia}/confirmacion/${order.code}/vouchers/${voucher.code}`} label={t.download} size="sm" />
                      </li>
                    ))}
                  </ul>
                </div>
              )}
            </article>
          ))}
        </div>

        <aside className="grid gap-4 lg:sticky lg:top-24 lg:self-start">
          <div className="rounded-card border border-line bg-surface p-5 shadow-card">
            <h2 className="text-[15px] font-semibold text-fg">{t.nextTitle}</h2>
            <ol className="mt-4 grid gap-3">
              {steps.map((step) => (
                <li key={step.label} className={cn("flex items-center gap-2.5 text-[13.5px]", step.done ? "text-fg" : "text-fg-3")}>
                  {step.done ? <CheckCircle2 size={17} className="text-ok" /> : <CircleDashed size={17} />}
                  {step.label}
                </li>
              ))}
            </ol>
          </div>
          {pendingTravelers > 0 && (
            <div className="rounded-card border border-line bg-surface p-5 shadow-card">
              <h2 className="flex items-center gap-2 text-[15px] font-semibold text-fg">
                <UsersRound size={17} className="text-t1" />
                {t.companionsTitle}
              </h2>
              <p className="mt-2 text-[13px] text-fg-2">
                {t.companionsBody(pendingTravelers)}
              </p>
              <Link href={siteHref(base, "/mi-viaje")} className="mt-3 inline-flex h-10 w-full items-center justify-center rounded-control bg-brand text-[13.5px] font-semibold text-brand-fg transition hover:brightness-110">
                {t.companionsAction}
              </Link>
            </div>
          )}
          {order.attempts.length > 0 && (
            <div className="rounded-card border border-line bg-surface p-5 shadow-card">
              <h2 className="text-[15px] font-semibold text-fg">{t.payments}</h2>
              <ul className="mt-3 grid gap-2">
                {order.attempts.map((attempt) => (
                  <li key={attempt.at} className="rounded-xl bg-surface-2 px-3 py-2 text-[12.5px]">
                    <span className="flex items-center justify-between gap-2">
                      <b className="font-semibold text-fg">{attempt.method}{attempt.card ? ` ${attempt.card}` : ""}</b>
                      <span className={cn("font-semibold", attempt.result === "aprobado" ? "text-ok" : attempt.result === "rechazado" ? "text-bad" : "text-warn")}>{t.results[attempt.result] ?? t.results.por_validar}</span>
                    </span>
                    <span className="text-fg-3">{moment(attempt.at)}{attempt.amount ? ` · ${formatMoney(attempt.amount, attempt.currency ?? order.currency)}` : ""}{attempt.operation ? ` · ${t.operation(attempt.operation)}` : ""}</span>
                  </li>
                ))}
              </ul>
            </div>
          )}
          <div className="rounded-card border border-line bg-surface p-5 text-[13px] shadow-card">
            <div className="flex justify-between text-fg-2">
              <span>{t.total}</span>
              <b className="text-[18px] tabular-nums text-fg">{formatMoney(order.total, order.currency)}</b>
            </div>
            {Number(order.discount) > 0 && <p className="mt-1 text-right text-ok">{t.discounts(formatMoney(order.discount, order.currency))}</p>}
            <p className="mt-3 inline-flex items-center gap-1.5 text-fg-3">
              <Clock3 size={13} />
              {t.createdAt(moment(order.ordered_at))}
            </p>
          </div>
          <Link href={siteHref(base, "/tours")} className="inline-flex h-11 items-center justify-center rounded-control border border-line text-[14px] font-semibold text-fg transition hover:bg-surface-2">
            {site.cart.keepExploring}
          </Link>
        </aside>
      </div>
    </>
  );
}
