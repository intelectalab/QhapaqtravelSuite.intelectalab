"use client";

import { CircleCheck, CreditCard, Gift, LockKeyhole, Search, Smartphone } from "lucide-react";
import { useActionState, useCallback, useRef, useState } from "react";
import { buyGiftCard, buyGiftCardWithGateway, giftCardBalance, openGiftPaymentSession, openLinkPaymentSession, payLink, payLinkWithGateway, type PublicStepResult } from "@/app/(sitio)/crecimiento-actions";
import { CardSurchargeNote } from "@/features/payments/CardSurchargeNote";
import { GatewayCardForm } from "@/features/payments/GatewayCardForm";
import { LOCAL_GATEWAY, type GatewayInfo, type PayResult } from "@/lib/payment-gateway";
import { Button } from "@/components/ui/Button";
import { DateField } from "@/components/ui/DateField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { FormError } from "@/features/auth/AuthForms";
import { GIFT_DELIVERY_HOUR, type PublicPayLink } from "@/lib/growth-ops";
import { cn } from "@/lib/cn";
import { formatDate, formatDateTime, formatMoney } from "@/lib/format";
import { tokenizeCard } from "@/lib/site";
import { useSite } from "@/features/site/SiteContext";

const initial: PublicStepResult = { message: null, done: false, data: null };

function CardFields({ installments }: { installments: number }) {
  const { t } = useSite();
  const text = t.payment;
  const [number, setNumber] = useState("");
  const card = tokenizeCard(number);
  return (
    <div className="grid gap-3 sm:grid-cols-2">
      <div className="sm:col-span-2">
        <TextField label={text.cardNumber} inputMode="numeric" autoComplete="cc-number" maxLength={23} value={number} onChange={(event) => setNumber(event.target.value.replace(/[^\d ]/g, ""))} placeholder="0000 0000 0000 0000" required />
      </div>
      <div className="sm:col-span-2">
        <TextField label={text.holder} autoComplete="cc-name" maxLength={80} required />
      </div>
      <TextField label={text.expiry} inputMode="numeric" autoComplete="cc-exp" maxLength={5} placeholder="08/29" required pattern="(0[1-9]|1[0-2])/\d{2}" />
      <TextField label={text.cvv} inputMode="numeric" autoComplete="cc-csc" maxLength={4} placeholder="123" required pattern="\d{3,4}" />
      {installments > 1 && (
        <div className="sm:col-span-2">
          <TextField label={t.payLink.installments(installments)} name="installments" type="number" min="1" max={installments} defaultValue="1" />
        </div>
      )}
      <input type="hidden" name="card_token" value={card.valid ? card.token : ""} />
      <p className="flex items-center gap-1.5 text-[12px] text-fg-3 sm:col-span-2">
        <LockKeyhole size={13} />
        {t.payLink.cardNote}
      </p>
    </div>
  );
}

function WalletFields({ label, hint }: { label: string; hint: string | null | undefined }) {
  return (
    <div className="grid gap-3 sm:grid-cols-2" data-testid="pay-wallet-fields">
      <TextField label={`Celular de ${label}`} name="phone" inputMode="numeric" autoComplete="tel-national" maxLength={9} pattern="9\d{8}" placeholder="987654321" required />
      <TextField label="Código de aprobación" name="otp" inputMode="numeric" autoComplete="one-time-code" maxLength={6} pattern="\d{6}" placeholder="123456" required />
      <p className="flex items-start gap-1.5 text-[12px] text-fg-3 sm:col-span-2">
        <Smartphone size={13} className="mt-0.5 flex-none" />
        {hint ?? `Genera el código de aprobación en tu app de ${label} y escríbelo aquí.`} El cobro se confirma al instante.
      </p>
    </div>
  );
}

export function PublicPayView({ agencia, token, link, gateway = LOCAL_GATEWAY }: { agencia: string; token: string; link: PublicPayLink; gateway?: GatewayInfo }) {
  const { t, dateLocale } = useSite();
  const text = t.payLink;
  const [method, setMethod] = useState(link.methods[0]?.key ?? "card");
  const [state, run, pending] = useActionState(payLink.bind(null, agencia, token), initial);
  const [gatewayPaid, setGatewayPaid] = useState<string | null>(null);
  const [email, setEmail] = useState("");
  const receipt = email.trim() || null;
  const openSession = useCallback(() => openLinkPaymentSession(agencia, token, receipt), [agencia, token, receipt]);
  const onToken = useCallback(async (card: string, sessionId: string): Promise<PayResult> => payLinkWithGateway(agencia, token, { card_token: card, session_id: sessionId, email: receipt }), [agencia, token, receipt]);
  const surcharge = method === "card" ? (link.card_surcharge ?? null) : null;
  const charged = formatMoney(surcharge?.total ?? link.amount, link.currency);
  const viaGateway = method === "card" && gateway.embedded;
  const selected = link.methods.find((item) => item.key === method);
  const withCode = selected?.flow === "codigo";
  const paid = link.status === "pagado" || state.data?.result === "aprobado" || gatewayPaid !== null;

  return (
    <div className="mx-auto grid w-full max-w-[560px] gap-5 px-4 py-10">
      <div className="rounded-2xl border border-line bg-surface px-5 py-5 shadow-card">
        <p className="text-[12.5px] font-semibold text-fg-3">{link.agency}</p>
        <h1 className="mt-1 text-[22px] font-semibold tracking-tight">{link.concept}</h1>
        <p className="text-[13px] text-fg-2">{link.reservation ? `${link.reservation.title} · ${link.reservation.code}` : link.code}{link.client_name ? ` · ${link.client_name}` : ""}</p>
        <p className="mt-4 font-mono text-[30px] font-bold tracking-tight">{formatMoney(link.amount, link.currency)}</p>
        <p className="text-[12.5px] text-fg-3">{paid ? text.paid(link.paid_at ? formatDateTime(link.paid_at, true, dateLocale) : null) : link.status === "activo" ? text.expires(formatDateTime(link.expires_at, true, dateLocale)) : link.status_label}</p>
      </div>

      {paid ? (
        <div className="grid justify-items-center gap-2 rounded-2xl bg-[color-mix(in_srgb,var(--ok)_10%,var(--surface))] px-5 py-8 text-center">
          <CircleCheck size={36} className="text-ok" />
          <p className="text-[15px] font-semibold">{text.received}</p>
          <p className="text-[13px] text-fg-2">{gatewayPaid || state.data?.message || text.receivedBody}</p>
        </div>
      ) : link.status !== "activo" ? (
        <p className="rounded-2xl bg-surface-2 px-5 py-6 text-center text-[13.5px] text-fg-2">{link.status === "vencido" ? text.expired : text.unavailable}</p>
      ) : state.data?.result === "pendiente" ? (
        <div className="grid gap-2 rounded-2xl bg-surface-2 px-5 py-6 text-center">
          <Smartphone size={28} className="mx-auto text-accent" />
          <p className="text-[14px] font-semibold">{text.inApp}</p>
          <p className="text-[13px] text-fg-2">{state.data.message}</p>
          <p className="font-mono text-[12px] text-fg-3">{text.reference(String(state.data.gateway_session ?? ""))}</p>
        </div>
      ) : (
        <form action={run} className="grid gap-4 rounded-2xl border border-line bg-surface px-5 py-5 shadow-card">
          <FormError message={state.message} />
          <div role="radiogroup" aria-label={t.payment.methodsAria} className="grid grid-cols-2 gap-2 sm:grid-cols-3">
            {link.methods.map((option) => (
              <button key={option.key} type="button" role="radio" aria-checked={method === option.key} onClick={() => setMethod(option.key)} className={cn("lift flex flex-col items-center gap-1.5 rounded-2xl border px-3 py-3 text-[13px] font-semibold transition", method === option.key ? "border-brand bg-[color-mix(in_srgb,var(--brand)_8%,var(--surface))] text-fg" : "border-line text-fg-2")}>
                {option.key === "card" ? <CreditCard size={18} /> : <Smartphone size={18} />}
                {option.label}
              </button>
            ))}
          </div>
          <input type="hidden" name="method" value={method} />
          {viaGateway ? null : method === "card" ? <CardFields installments={link.installments_max} /> : withCode ? <WalletFields key={method} label={selected?.label ?? ""} hint={selected?.hint} /> : <p className="rounded-xl bg-surface-2 px-3.5 py-3 text-[13px] text-fg-2">{text.redirect(selected?.label ?? "")}</p>}
          {surcharge && <CardSurchargeNote>{t.checkout.surcharge(formatMoney(surcharge.amount, link.currency), charged)}</CardSurchargeNote>}
          <TextField label={text.receiptEmail} name="email" type="email" maxLength={190} value={email} onChange={(event) => setEmail(event.target.value)} />
          {viaGateway ? <GatewayCardForm info={gateway} amountLabel={charged} openSession={openSession} onToken={onToken} onPaid={(message) => setGatewayPaid(message ?? text.received)} /> : <Button type="submit" variant="primary" disabled={pending}>{pending ? text.processing : t.checkout.payNow(charged)}</Button>}
        </form>
      )}
    </div>
  );
}

const AMOUNTS = ["100", "200", "300", "500"];

const GIFT_FIELDS = ["amount", "currency", "buyer_name", "buyer_email", "recipient_name", "recipient_email", "message", "deliver_at"];

export function GiftShopView({ agencia, agency, gateway = LOCAL_GATEWAY }: { agencia: string; agency: string; gateway?: GatewayInfo }) {
  const { t, dateLocale } = useSite();
  const text = t.gift;
  const [amount, setAmount] = useState("200");
  const [currency, setCurrency] = useState("PEN");
  const [submitted, run, pending] = useActionState(buyGiftCard.bind(null, agencia), initial);
  const [bought, setBought] = useState<PublicStepResult | null>(null);
  const formRef = useRef<HTMLFormElement>(null);
  const state = bought ?? submitted;
  const values = () => Object.fromEntries(GIFT_FIELDS.map((field) => [field, String(new FormData(formRef.current ?? undefined).get(field) ?? "").trim() || null]));
  const openSession = useCallback(async () => {
    if (formRef.current && !formRef.current.reportValidity()) return { ok: false as const, message: text.completeFirst };
    const data = values();
    return openGiftPaymentSession(agencia, { ...data, amount: String(data.amount ?? ""), currency: String(data.currency ?? "PEN"), buyer_email: String(data.buyer_email ?? "") });
  }, [agencia, text.completeFirst]);
  const onToken = useCallback(async (card: string, sessionId: string): Promise<PayResult> => {
    const result = await buyGiftCardWithGateway(agencia, { ...values(), card_token: card, session_id: sessionId });
    if (result.ok) setBought({ message: null, done: true, data: result.data ?? null });
    return result;
  }, [agencia]);
  const [balance, check, checking] = useActionState(giftCardBalance.bind(null, agencia), initial);

  return (
    <div className="mx-auto grid w-full max-w-[980px] gap-6 px-4 py-10 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
      <section className="grid gap-4 rounded-2xl border border-line bg-surface px-5 py-6 shadow-card">
        <div>
          <span className="inline-flex items-center gap-1.5 rounded-full bg-[color-mix(in_srgb,var(--brand)_10%,transparent)] px-3 py-1 text-[12px] font-semibold text-brand-ink"><Gift size={13} />{text.badge}</span>
          <h1 className="mt-2 text-[24px] font-semibold tracking-tight">{text.title(agency)}</h1>
          <p className="text-[13.5px] text-fg-2">{text.body}</p>
        </div>
        {state.done && state.data ? (
          <div className="grid gap-2 rounded-2xl bg-[color-mix(in_srgb,var(--ok)_10%,var(--surface))] px-5 py-6">
            <p className="flex items-center gap-2 text-[15px] font-semibold"><CircleCheck size={18} className="text-ok" />{text.ready(String(state.data.code ?? ""))}</p>
            <p className="font-mono text-[20px] font-bold tracking-wider">{state.data.redeem_code}</p>
            <p className="text-[13px] text-fg-2">{formatMoney(state.data.amount ?? "0", state.data.currency ?? "PEN")} · {text.expires(formatDate(state.data.expires_at ?? "", "short", dateLocale))}. {state.data.message}</p>
          </div>
        ) : (
          <form ref={formRef} action={run} className="grid gap-4">
            <FormError message={state.message} />
            <div className="flex flex-wrap gap-2">
              {AMOUNTS.map((value) => (
                <button key={value} type="button" onClick={() => setAmount(value)} className={cn("lift rounded-xl border px-4 py-2 font-mono text-[14px] font-semibold transition", amount === value ? "border-brand bg-[color-mix(in_srgb,var(--brand)_8%,var(--surface))]" : "border-line text-fg-2")}>
                  {formatMoney(value, currency)}
                </button>
              ))}
              {["PEN", "USD"].map((value) => (
                <button key={value} type="button" onClick={() => setCurrency(value)} className={cn("rounded-xl border px-3 py-2 text-[12.5px] font-semibold transition", currency === value ? "border-brand text-fg" : "border-line text-fg-3")}>{value === "PEN" ? t.payment.soles : t.payment.dollars}</button>
              ))}
            </div>
            <TextField label={text.amount} name="amount" type="number" min="20" max="20000" step="0.01" value={amount} onChange={(event) => setAmount(event.target.value)} required />
            <input type="hidden" name="currency" value={currency} />
            <div className="grid gap-3 sm:grid-cols-2">
              <TextField label={text.buyerName} name="buyer_name" required minLength={3} maxLength={160} />
              <TextField label={text.buyerEmail} name="buyer_email" type="email" required maxLength={190} />
              <TextField label={text.recipientName} name="recipient_name" maxLength={160} />
              <TextField label={text.recipientEmail} name="recipient_email" type="email" maxLength={190} />
            </div>
            <TextArea label={text.message} name="message" rows={3} maxLength={500} />
            <DateField label={text.deliverAt} name="deliver_at" disablePast hint={text.deliverHint(GIFT_DELIVERY_HOUR)} />
            {gateway.embedded ? (
              <GatewayCardForm info={gateway} amountLabel={formatMoney(amount || "0", currency)} openSession={openSession} onToken={onToken} />
            ) : (
              <>
                <CardFields installments={1} />
                <Button type="submit" variant="primary" disabled={pending}>{pending ? t.payLink.processing : text.buy(formatMoney(amount || "0", currency))}</Button>
              </>
            )}
          </form>
        )}
      </section>
      <aside className="grid content-start gap-3 rounded-2xl border border-line bg-surface px-5 py-6 shadow-card">
        <h2 className="flex items-center gap-2 text-[15px] font-semibold"><Search size={16} />{text.balanceTitle}</h2>
        <form action={check} className="grid gap-3">
          <FormError message={balance.done ? null : balance.message} />
          <TextField label={text.code} name="redeem_code" required placeholder="XXXX-XXXX-XXXX-XXXX" autoComplete="off" />
          <Button type="submit" variant="secondary" disabled={checking}>{checking ? text.checking : text.check}</Button>
        </form>
        {balance.done && balance.data && (
          <div className="rounded-xl bg-surface-2 px-4 py-3 text-[13px]">
            <p className="font-mono text-[20px] font-bold">{formatMoney(balance.data.balance ?? "0", balance.data.currency ?? "PEN")}</p>
            <p className="text-fg-2">{text.balanceLine(String(balance.data.status_label ?? ""), formatMoney(balance.data.initial_amount ?? "0", balance.data.currency ?? "PEN"), formatDate(balance.data.expires_at ?? "", "short", dateLocale))}</p>
          </div>
        )}
      </aside>
    </div>
  );
}
