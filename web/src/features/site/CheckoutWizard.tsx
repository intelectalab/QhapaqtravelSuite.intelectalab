"use client";

import { ArrowLeft, ArrowRight, Clock, Loader2, Lock, LogIn, Mountain, UserRound } from "lucide-react";
import Link from "next/link";
import { useActionState, useCallback, useMemo, useState, useTransition } from "react";
import { placeOrder, validateCheckoutStep } from "@/app/(sitio)/sitio/[agencia]/actions";
import { Captcha } from "@/components/ui/Captcha";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { SelectField } from "@/components/ui/SelectField";
import { StepIndicator } from "@/components/ui/StepIndicator";
import { TextArea } from "@/components/ui/TextArea";
import { DateField } from "@/components/ui/DateField";
import { DateTimeField } from "@/components/ui/DateTimeField";
import { TextField } from "@/components/ui/TextField";
import { cn } from "@/lib/cn";
import { capitalize, formatDate, formatDateTime, formatMoney } from "@/lib/format";
import { IDLE, SITE_DOC_TYPES, type AccountMe, type CheckoutTerms, type SiteCart } from "@/lib/site";
import { siteCountries } from "@/lib/site-values";
import { trackSiteEvent } from "@/lib/site-analytics";
import { CartItemLines } from "./Cart";
import { CheckBox, FieldError, FormAlert } from "./FormBits";
import { CardSurchargeNote } from "@/features/payments/CardSurchargeNote";
import { PaymentFields, type PaymentValue } from "./PaymentFields";
import { AttributionField } from "./AttributionCapture";
import { useSite } from "./SiteContext";

type Buyer = Record<"name" | "email" | "phone" | "country" | "doc_type" | "doc_number" | "birth_date" | "diet" | "billing_type" | "ruc" | "business_name" | "fiscal_address", string>;
type Traveler = Record<"first_name" | "last_name" | "birth_date" | "doc_type" | "doc_number" | "nationality" | "diet", string>;
type Line = Record<"pickup_point" | "pickup_address" | "pickup_flight" | "pickup_arrival" | "comments", string> & { line: number };

const emptyTraveler = (): Traveler => ({ first_name: "", last_name: "", birth_date: "", doc_type: "Pasaporte", doc_number: "", nationality: "Perú", diet: "" });

function Panel({ title, hint, children }: { title: string; hint?: string; children: React.ReactNode }) {
  return (
    <section className="rounded-card border border-line bg-surface p-5 shadow-card animate-[rise-in_320ms_cubic-bezier(0.22,1,0.36,1)_backwards]">
      <h2 className="text-[16px] font-semibold text-fg">{title}</h2>
      {hint && <p className="mt-0.5 text-[12.5px] text-fg-3">{hint}</p>}
      <div className="mt-4 grid gap-4">{children}</div>
    </section>
  );
}

export function CheckoutWizard({ terms, walletPhone, cart, account = null, loginHref, initialMode }: { terms: CheckoutTerms; walletPhone: string | null; cart?: SiteCart; account?: AccountMe | null; loginHref?: string; initialMode?: string }) {
  const { agencia, name: agencyName, t, dateLocale, locale } = useSite();
  const countries = siteCountries(locale);
  const text = t.checkout;
  const options = (labels: Record<string, string>) => Object.entries(labels).map(([value, label]) => ({ value, label }));
  const docTypes = SITE_DOC_TYPES.map((option) => ({ ...option, label: t.claims.docTypes[option.value] ?? option.label }));
  const travelersNeeded = terms.group.adt + terms.group.chd + terms.group.inf;
  const travelerTypes = useMemo(() => [...Array(terms.group.adt).fill("adt"), ...Array(terms.group.chd).fill("chd"), ...Array(terms.group.inf).fill("inf")] as string[], [terms.group]);
  const hasExtras = terms.items.some((item) => item.pickup !== null || item.comments !== null);
  const keys = ["comprador", "pasajeros", ...(hasExtras ? ["recojo"] : []), "revision", "pago"];
  const steps = keys.map((key) => text.steps[key]);
  const required = terms.companions.when === "al_reservar";

  const [step, setStep] = useState(0);
  const [reached, setReached] = useState(0);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState<string | undefined>();
  const [checking, startCheck] = useTransition();
  const [buyer, setBuyer] = useState<Buyer>({ name: account?.name ?? "", email: account?.email ?? account?.login_email ?? "", phone: account?.phone ?? "", country: account?.country ?? "Perú", doc_type: "DNI", doc_number: "", birth_date: account?.birth_date ?? "", diet: "", billing_type: "Boleta", ruc: "", business_name: "", fiscal_address: "" });
  const [buyerTravels, setBuyerTravels] = useState(true);
  const [travelers, setTravelers] = useState<Traveler[]>(() => travelerTypes.map(() => emptyTraveler()));
  const [lines, setLines] = useState<Line[]>(() => terms.items.map((item) => ({ line: item.line, pickup_point: "", pickup_address: "", pickup_flight: "", pickup_arrival: "", comments: "" })));
  const [consents, setConsents] = useState({ terms: false, privacy: false, marketing: false, altitude_accepted: false });
  const altitude = terms.altitude ?? [];
  const [mode, setMode] = useState<string>(terms.modes.find((option) => option.value === initialMode)?.value ?? terms.modes[0]?.value ?? "total");
  const [payment, setPayment] = useState<PaymentValue>({ method: "tarjeta", ready: false });
  const [state, action, pending] = useActionState(placeOrder.bind(null, agencia), IDLE);
  const onPayment = useCallback((value: PaymentValue) => setPayment(value), []);
  const later = mode === "pagar_despues";
  const laterMode = terms.modes.find((option) => option.value === "pagar_despues");

  const setBuyerField = (field: keyof Buyer) => (value: string) => setBuyer((current) => ({ ...current, [field]: value }));
  const setTraveler = (index: number, field: keyof Traveler, value: string) => setTravelers((current) => current.map((row, position) => (position === index ? { ...row, [field]: value } : row)));
  const setLine = (index: number, field: keyof Omit<Line, "line">, value: string) => setLines((current) => current.map((row, position) => (position === index ? { ...row, [field]: value } : row)));
  const allErrors = { ...errors, ...(state.errors ?? {}) };

  const travelerPayload = () => {
    const rows = travelers.map((row, index) => (index === 0 && buyerTravels ? { ...row, first_name: row.first_name || buyer.name.split(" ")[0] || "", last_name: row.last_name || buyer.name.split(" ").slice(1).join(" "), birth_date: row.birth_date || buyer.birth_date, doc_type: row.doc_number ? row.doc_type : buyer.doc_type, doc_number: row.doc_number || buyer.doc_number, nationality: row.nationality || buyer.country, diet: row.diet || buyer.diet } : row));
    const filled = rows.some((row) => row.first_name || row.last_name || row.birth_date);
    return required || filled ? rows : [];
  };

  const payload = (): Record<string, unknown> => ({
    ...buyer,
    passengers: travelerPayload(),
    lines,
    pay_mode: mode,
    ...(later ? {} : { method: payment.method, card_token: payment.card_token, card_holder: payment.card_holder, operation_ref: payment.operation_ref }),
    ...consents,
  });

  const next = () => {
    const key = keys[step];
    if (key === "revision") {
      const altitudeMissing = altitude.length > 0 && !consents.altitude_accepted;
      if (!consents.terms || !consents.privacy || altitudeMissing) {
        setErrors({
          terms: consents.terms ? "" : text.errorTerms,
          privacy: consents.privacy ? "" : text.errorPrivacy,
          altitude_accepted: altitudeMissing ? text.errorAltitude : "",
        });
        return;
      }
      setErrors({});
      trackSiteEvent("add_shipping_info", { value: Number(terms.total), currency: terms.currency, marketing: consents.marketing });
      setStep(step + 1);
      setReached(Math.max(reached, step + 1));
      return;
    }
    startCheck(async () => {
      const result = await validateCheckoutStep(agencia, key, payload());
      if (result.status === "error") {
        setErrors(result.errors ?? {});
        setMessage(result.message);
        return;
      }
      setErrors({});
      setMessage(undefined);
      setStep(step + 1);
      setReached(Math.max(reached, step + 1));
      window.scrollTo({ top: 0, behavior: "smooth" });
    });
  };

  const chosen = terms.modes.find((option) => option.value === mode);
  const base = chosen?.amount ?? terms.total;
  const surcharge = payment.method === "tarjeta" ? (chosen?.card_surcharge ?? null) : null;
  const due = surcharge?.total ?? base;

  return (
    <div className="grid gap-5">
      <StepIndicator steps={steps} current={step} done={(index) => index < reached || index < step} reachable={(index) => index <= reached} onSelect={(index) => setStep(index)} />

      {keys[step] === "comprador" && (
        <>
          {account ? (
            <p className="flex items-center gap-2 rounded-2xl bg-[color-mix(in_srgb,var(--ok)_9%,var(--surface))] px-4 py-3 text-[13px] text-fg-2">
              <UserRound size={16} className="flex-none text-ok" />
              <span>{text.prefilledBefore} <b className="font-semibold text-fg">{account.name.split(" ")[0]}</b>{text.prefilledAfter}</span>
            </p>
          ) : (
            loginHref && (
              <p className="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-2xl bg-surface-2 px-4 py-3 text-[13px] text-fg-2">
                <LogIn size={16} className="flex-none text-brand-ink" />
                <span>
                  {text.client}{" "}
                  <Link href={loginHref} className="font-semibold text-brand-ink hover:underline">
                    {text.signIn}
                  </Link>{" "}
                  {text.signInAfter}
                </span>
              </p>
            )
          )}
          <Panel title={text.buyerTitle} hint={text.buyerHint}>
            <div className="grid gap-4 sm:grid-cols-2">
              <div className="sm:col-span-2">
                <TextField label={text.name} autoComplete="name" value={buyer.name} onChange={(event) => setBuyerField("name")(event.target.value)} />
                <FieldError message={allErrors.name} />
              </div>
              <div>
                <TextField label={text.email} type="email" autoComplete="email" value={buyer.email} onChange={(event) => setBuyerField("email")(event.target.value)} />
                <FieldError message={allErrors.email} />
              </div>
              <div>
                <TextField label={text.phone} type="tel" autoComplete="tel" value={buyer.phone} onChange={(event) => setBuyerField("phone")(event.target.value)} />
                <FieldError message={allErrors.phone} />
              </div>
              <SelectField label={text.country} name="country" options={countries} value={buyer.country} onChange={setBuyerField("country")} />
              <div className="grid grid-cols-[130px_1fr] gap-2">
                <SelectField label={text.document} name="doc_type" options={docTypes} value={buyer.doc_type} onChange={setBuyerField("doc_type")} />
                <div>
                  <TextField label={text.number} inputMode={buyer.doc_type === "DNI" ? "numeric" : "text"} maxLength={15} value={buyer.doc_number} onChange={(event) => setBuyerField("doc_number")(event.target.value)} />
                  <FieldError message={allErrors.doc_number} />
                </div>
              </div>
              <DateField label={text.birth} name="buyer.birth_date" hiddenInput={false} value={buyer.birth_date} onChange={(next) => setBuyerField("birth_date")(next ?? "")} hint={text.optional} />
              <TextField label={text.diet} maxLength={120} value={buyer.diet} onChange={(event) => setBuyerField("diet")(event.target.value)} placeholder={text.optional} />
            </div>
          </Panel>
          <Panel title={text.billingTitle}>
            <ChoiceGroup label={text.billingType} name="billing_type" options={options(text.billing)} defaultValue={buyer.billing_type} onChange={setBuyerField("billing_type")} />
            {buyer.billing_type === "Factura" && (
              <div className="grid gap-4 sm:grid-cols-2">
                <div>
                  <TextField label={text.ruc} inputMode="numeric" maxLength={11} value={buyer.ruc} onChange={(event) => setBuyerField("ruc")(event.target.value)} />
                  <FieldError message={allErrors.ruc} />
                </div>
                <div>
                  <TextField label={text.businessName} value={buyer.business_name} onChange={(event) => setBuyerField("business_name")(event.target.value)} />
                  <FieldError message={allErrors.business_name} />
                </div>
                <div className="sm:col-span-2">
                  <TextField label={text.fiscalAddress} value={buyer.fiscal_address} onChange={(event) => setBuyerField("fiscal_address")(event.target.value)} />
                  <FieldError message={allErrors.fiscal_address} />
                </div>
              </div>
            )}
          </Panel>
        </>
      )}

      {keys[step] === "pasajeros" && (
        <Panel title={text.travelersTitle(travelersNeeded)} hint={required ? text.travelersRequired : text.travelersLater}>
          <CheckBox name="buyer_travels" defaultChecked={buyerTravels} onChange={setBuyerTravels} label={text.buyerTravels} />
          <FieldError message={allErrors.passengers} />
          {travelers.map((traveler, index) => {
            const prefix = `passengers.${index}`;
            const auto = index === 0 && buyerTravels;
            return (
              <fieldset key={index} className="grid gap-3 rounded-2xl border border-line p-4 sm:grid-cols-2">
                <legend className="px-1 text-[13px] font-semibold text-fg">{text.pax[travelerTypes[index]]} {travelerTypes.slice(0, index + 1).filter((type) => type === travelerTypes[index]).length}{auto ? text.buyerTag : ""}</legend>
                <div>
                  <TextField label={text.firstName} value={traveler.first_name} placeholder={auto ? buyer.name.split(" ")[0] : undefined} onChange={(event) => setTraveler(index, "first_name", event.target.value)} />
                  <FieldError message={allErrors[`${prefix}.first_name`]} />
                </div>
                <div>
                  <TextField label={text.lastName} value={traveler.last_name} placeholder={auto ? buyer.name.split(" ").slice(1).join(" ") : undefined} onChange={(event) => setTraveler(index, "last_name", event.target.value)} />
                  <FieldError message={allErrors[`${prefix}.last_name`]} />
                </div>
                <div>
                  <DateField label={text.birth} name={`${prefix}.birth_date`} hiddenInput={false} value={traveler.birth_date || (auto ? buyer.birth_date : "")} onChange={(next) => setTraveler(index, "birth_date", next ?? "")} />
                  <FieldError message={allErrors[`${prefix}.birth_date`]} />
                </div>
                <SelectField label={text.nationality} name={`${prefix}.nationality`} options={countries} value={traveler.nationality} onChange={(value) => setTraveler(index, "nationality", value)} />
                <div className="grid grid-cols-[130px_1fr] gap-2 sm:col-span-2">
                  <SelectField label={text.document} name={`${prefix}.doc_type`} options={docTypes} value={traveler.doc_type} onChange={(value) => setTraveler(index, "doc_type", value)} />
                  <div>
                    <TextField label={text.number} maxLength={15} value={traveler.doc_number} placeholder={auto ? buyer.doc_number : undefined} onChange={(event) => setTraveler(index, "doc_number", event.target.value)} />
                    <FieldError message={allErrors[`${prefix}.doc_number`]} />
                  </div>
                </div>
                <div className="sm:col-span-2">
                  <TextField label={text.diet} maxLength={120} value={traveler.diet} placeholder={text.optional} onChange={(event) => setTraveler(index, "diet", event.target.value)} />
                </div>
              </fieldset>
            );
          })}
        </Panel>
      )}

      {keys[step] === "recojo" && (
        <Panel title={text.extrasTitle} hint={text.extrasHint}>
          {terms.items.map((item, index) => (
            <fieldset key={item.line} className="grid gap-3 rounded-2xl border border-line p-4">
              <legend className="px-1 text-[13px] font-semibold text-fg">{item.product.name} · {capitalize(formatDate(item.date, "long", dateLocale))}</legend>
              {item.pickup && (
                <>
                  {item.pickup.points.length > 0 ? (
                    <SelectField label={text.pickupPoint} name={`lines.${index}.pickup_point`} clearable placeholder={text.chooseOption} options={item.pickup.points.map((point) => ({ value: point.label, label: point.label }))} value={lines[index].pickup_point} onChange={(value) => setLine(index, "pickup_point", value)} />
                  ) : (
                    item.pickup.text && <p className="rounded-xl bg-surface-2 px-3.5 py-2.5 text-[13px] text-fg-2">{item.pickup.text}</p>
                  )}
                  <div>
                    <TextField label={text.pickupAddress} maxLength={200} value={lines[index].pickup_address} onChange={(event) => setLine(index, "pickup_address", event.target.value)} placeholder={text.pickupAddressPlaceholder} />
                    <FieldError message={allErrors[`lines.${index}.pickup_address`] ?? allErrors[`lines.${index}.pickup_point`]} />
                  </div>
                  {item.pickup.ask_flight && item.pickup.points.find((point) => point.label === lines[index].pickup_point)?.kind === "aeropuerto" && (
                    <div className="grid gap-3 sm:grid-cols-2">
                      <div>
                        <TextField label={text.flight} maxLength={10} value={lines[index].pickup_flight} onChange={(event) => setLine(index, "pickup_flight", event.target.value.toUpperCase())} placeholder={text.flightPlaceholder} />
                        <FieldError message={allErrors[`lines.${index}.pickup_flight`]} />
                      </div>
                      <DateTimeField label={text.arrival} name={`lines.${index}.pickup_arrival`} value={lines[index].pickup_arrival} onChange={(next) => setLine(index, "pickup_arrival", next)} />
                    </div>
                  )}
                </>
              )}
              {item.comments !== null && (
                <div>
                  <TextArea label={text.comments} rows={3} maxLength={item.comments} value={lines[index].comments} onChange={(event) => setLine(index, "comments", event.target.value)} placeholder={text.commentsPlaceholder} />
                  <FieldError message={allErrors[`lines.${index}.comments`]} />
                </div>
              )}
            </fieldset>
          ))}
        </Panel>
      )}

      {keys[step] === "revision" && (
        <>
          <Panel title={text.reviewTitle}>
            <dl className="grid gap-2 text-[13.5px] sm:grid-cols-2">
              <div><dt className="text-fg-3">{text.buyer}</dt><dd className="font-semibold text-fg">{buyer.name}</dd><dd className="text-fg-2">{buyer.email} · {buyer.phone}</dd></div>
              <div><dt className="text-fg-3">{text.billingTitle}</dt><dd className="font-semibold text-fg">{text.billing[buyer.billing_type] ?? buyer.billing_type}{buyer.billing_type === "Factura" ? ` · RUC ${buyer.ruc}` : ` · ${buyer.doc_type} ${buyer.doc_number}`}</dd></div>
            </dl>
            {travelerPayload().length > 0 && (
              <ul className="grid gap-1 text-[13px] text-fg-2">
                {travelerPayload().map((row, index) => <li key={index}>{text.pax[travelerTypes[index]]} · {row.first_name} {row.last_name}</li>)}
              </ul>
            )}
          </Panel>
          {cart && cart.items.some((item) => item.quote?.lines.some((line) => line.kind !== "base")) && (
            <Panel title={text.includesTitle} hint={text.includesHint}>
              <ul className="grid gap-3">
                {cart.items.map((item) => (
                  <li key={item.line}>
                    <b className="text-[13.5px] text-fg">{item.product.name}</b>
                    <CartItemLines item={item} lockVersion={cart.lock_version} />
                  </li>
                ))}
              </ul>
            </Panel>
          )}
          <Panel title={text.conditionsTitle}>
            <ul className="grid gap-2">
              {terms.items.map((item) => (
                <li key={item.line} className="rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] leading-relaxed text-fg-2">
                  <b className="block text-[13px] text-fg">{item.product.name}</b>
                  {item.cancellation ? <>{item.cancellation.tiers}<span className="block text-fg-3">{item.cancellation.text}</span></> : text.supplierTerms}
                </li>
              ))}
            </ul>
            <CheckBox name="terms" defaultChecked={consents.terms} onChange={(checked) => setConsents((current) => ({ ...current, terms: checked }))} error={allErrors.terms || undefined} label={text.acceptTerms} />
            <CheckBox name="privacy" defaultChecked={consents.privacy} onChange={(checked) => setConsents((current) => ({ ...current, privacy: checked }))} error={allErrors.privacy || undefined} label={<>{text.privacyBefore} <b className="font-semibold text-fg">{agencyName}</b> {text.privacyAfter}</>} />
            <CheckBox name="marketing" defaultChecked={consents.marketing} onChange={(checked) => setConsents((current) => ({ ...current, marketing: checked }))} label={text.marketing} />
          </Panel>
          {altitude.length > 0 && (
            <Panel title={text.altitudeTitle}>
              <ul className="grid gap-2 sm:grid-cols-2">
                {altitude.map((item) => (
                  <li key={item.product} className="flex items-center gap-3 rounded-xl bg-surface-2 px-3.5 py-2.5">
                    <Mountain size={18} className="flex-none text-t3" />
                    <span className="min-w-0 text-[12.5px] text-fg-2">
                      <b className="block truncate text-[13px] text-fg">{item.product}</b>
                      {text.altitudeUpTo(item.max_altitude.toLocaleString(dateLocale))}
                    </span>
                  </li>
                ))}
              </ul>
              <CheckBox
                name="altitude_accepted"
                defaultChecked={consents.altitude_accepted}
                onChange={(checked) => setConsents((current) => ({ ...current, altitude_accepted: checked }))}
                error={allErrors.altitude_accepted || undefined}
                label={text.altitudeDeclaration}
              />
            </Panel>
          )}
        </>
      )}

      {keys[step] === "pago" && (
        <form action={action} onSubmit={() => trackSiteEvent("add_payment_info", { payment_type: later ? "pagar_despues" : payment.method, pay_mode: mode, value: Number(due), currency: terms.currency })} className="grid gap-5">
          <Panel title={text.howToPay}>
            <div role="radiogroup" className="grid gap-2 sm:grid-cols-2">
              {terms.modes.map((option) => (
                <button key={option.value} type="button" role="radio" aria-checked={mode === option.value} data-testid={`checkout-pay-mode:${option.value}`} onClick={() => setMode(option.value)} className={cn("lift rounded-2xl border p-4 text-left transition", mode === option.value ? "border-brand bg-[color-mix(in_srgb,var(--brand)_8%,var(--surface))]" : "border-line bg-surface hover:border-[color-mix(in_srgb,var(--brand)_40%,transparent)]")}>
                  <span className="block text-[14px] font-semibold text-fg">{option.value === "adelanto" ? text.deposit(option.pct ?? 0) : (text.modes[option.value] ?? option.label)}</span>
                  <span className="block text-[20px] font-bold tabular-nums text-fg">{formatMoney(option.amount, terms.currency)}</span>
                  {option.value === "adelanto" && option.balance && option.balance_due && <span className="block text-[12.5px] text-fg-2">{text.balance(formatMoney(option.balance, terms.currency), formatDate(option.balance_due, "short", dateLocale))}</span>}
                  {option.value === "pagar_despues" && option.hold_hours && <span className="block text-[12.5px] text-fg-2">{text.holdHours(option.hold_hours)}</span>}
                </button>
              ))}
            </div>
            {terms.adelanto_unavailable && <p className="text-[12.5px] text-fg-3">{terms.adelanto_unavailable}</p>}
          </Panel>
          {later && laterMode ? (
            <Panel title={text.laterTitle}>
              <div className="flex items-start gap-3 rounded-2xl bg-surface-2 px-4 py-3.5 text-[13.5px] text-fg-2">
                <Clock size={18} className="mt-0.5 flex-none text-brand-ink" />
                <p>
                  {text.laterBefore} <b className="text-fg">{laterMode.hold_until ? formatDateTime(laterMode.hold_until, true, dateLocale) : ""}</b>{text.laterAfter(formatMoney(terms.total, terms.currency))}
                </p>
              </div>
            </Panel>
          ) : (
            <Panel title={text.methodTitle}>
              <PaymentFields methods={terms.methods} accounts={terms.bank_accounts} walletPhone={walletPhone} onChange={onPayment} errors={allErrors} gateway={terms.gateway} />
              {surcharge && <CardSurchargeNote>{text.surcharge(formatMoney(surcharge.amount, terms.currency), formatMoney(surcharge.total, terms.currency))}</CardSurchargeNote>}
            </Panel>
          )}
          <input type="hidden" name="payload" value={JSON.stringify(payload())} />
          <AttributionField />
          {state.status === "error" && <FormAlert message={state.message} />}
          <Captcha />
          <button type="submit" disabled={pending || (!later && !payment.ready)} data-site-cta data-testid="checkout-pay" className="inline-flex h-12 items-center justify-center gap-2 rounded-control bg-brand text-[15px] font-semibold text-brand-fg shadow-[0_10px_24px_-12px_var(--brand)] transition hover:-translate-y-0.5 hover:brightness-110 disabled:opacity-60">
            {pending ? <Loader2 size={17} className="animate-spin" /> : <Lock size={17} />}
            <span data-testid="checkout-amount-today" data-amount={Number(later ? 0 : due).toFixed(2)}>{later ? text.reserveLater : payment.method === "tarjeta" ? text.payNow(formatMoney(due, terms.currency)) : text.registerPayment(formatMoney(due, terms.currency))}</span>
          </button>
        </form>
      )}

      {keys[step] !== "pago" && (
        <>
          {message && <FormAlert message={message} />}
          <div className="flex flex-wrap items-center justify-between gap-3">
            {step > 0 ? (
              <button type="button" onClick={() => setStep(step - 1)} className="inline-flex h-11 items-center gap-1.5 rounded-control px-4 text-[14px] font-semibold text-fg-2 transition hover:bg-surface-2 hover:text-fg">
                <ArrowLeft size={16} /> {text.back}
              </button>
            ) : (
              <span />
            )}
            <button type="button" onClick={next} disabled={checking} className="inline-flex h-11 items-center gap-1.5 rounded-control bg-brand px-5 text-[14px] font-semibold text-brand-fg transition hover:brightness-110 disabled:opacity-60">
              {checking ? <Loader2 size={16} className="animate-spin" /> : null}
              {text.next} <ArrowRight size={16} />
            </button>
          </div>
        </>
      )}
    </div>
  );
}
