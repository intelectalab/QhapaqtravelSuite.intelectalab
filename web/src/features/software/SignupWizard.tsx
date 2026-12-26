"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { ArrowLeft, ArrowRight, BadgeCheck, Building2, Check, ExternalLink, LoaderCircle, Lock, Mail, MessageSquare, Phone, Receipt, Search, Tag, User } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { type FormEvent, type ReactNode, useState, useTransition } from "react";
import { checkCoupon, createSignup, lookupRuc, startGoogleSignup } from "@/app/(software)/software/suscribirse/actions";
import { Button } from "@/components/ui/Button";
import { Captcha } from "@/components/ui/Captcha";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { SelectField } from "@/components/ui/SelectField";
import { SidePanel } from "@/components/ui/SidePanel";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { SalesLeadForm } from "@/features/software/SalesLeadForm";
import { cn } from "@/lib/cn";
import { formatMoney } from "@/lib/format";
import { CYCLE_LABEL, SUNAT_RUC_GUIDE, type LandingCatalog, type LandingPlan, type SignupCycle, type SignupTotals, type Taxpayer } from "@/lib/landing";
import { signupEmail } from "@/lib/landing-content";
import type { DemoOptions } from "@/lib/software";

const LEGAL_CHANGED = "LND-LEG-04";

const STEPS = ["Plan y ciclo", "Tu agencia", "Pago"];

export interface SignupGoogle {
  available: boolean;
  profile: { ticket: string; email: string; name: string } | null;
  notice: string | null;
}

function GoogleMark() {
  return (
    <svg aria-hidden viewBox="0 0 24 24" className="size-[18px]">
      <path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.4h6.5a5.6 5.6 0 0 1-2.4 3.6v3h3.9c2.2-2.1 3.5-5.1 3.5-8.7z" />
      <path fill="#34A853" d="M12 24c3.2 0 6-1.1 7.9-2.9l-3.9-3c-1.1.7-2.4 1.2-4 1.2-3.1 0-5.7-2.1-6.6-4.9h-4v3.1A12 12 0 0 0 12 24z" />
      <path fill="#FBBC05" d="M5.4 14.4a7.2 7.2 0 0 1 0-4.7V6.6h-4a12 12 0 0 0 0 10.9l4-3.1z" />
      <path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4A12 12 0 0 0 1.4 6.6l4 3.1C6.3 6.9 8.9 4.8 12 4.8z" />
    </svg>
  );
}

function GoogleBlock({ google, onStart, pending }: { google: SignupGoogle; onStart: () => void; pending: boolean }) {
  if (google.profile) {
    return (
      <p className="flex items-center gap-2.5 rounded-[6px] border border-[color-mix(in_srgb,var(--ok)_35%,var(--line))] bg-[color-mix(in_srgb,var(--ok)_7%,var(--surface))] px-4 py-3 text-[15px]">
        <GoogleMark />
        <span>
          <b className="block">Correo verificado con Google</b>
          <span className="text-fg-2">{google.profile.email}. Completa los datos de tu agencia y elige una contraseña.</span>
        </span>
      </p>
    );
  }
  if (!google.available) return null;
  return (
    <div className="flex flex-col gap-3">
      <Button type="button" variant="secondary" onClick={onStart} disabled={pending} icon={<GoogleMark />} className="h-12 justify-center">
        Continuar con Google Workspace
      </Button>
      <p className="flex items-center gap-3 text-[14px] text-fg-3">
        <span className="h-px flex-1 bg-line" />o completa tus datos<span className="h-px flex-1 bg-line" />
      </p>
    </div>
  );
}

export function SignupStepper({ current }: { current: number }) {
  return (
    <ol className="mb-8 grid grid-cols-3 gap-2" aria-label="Pasos del alta">
      {STEPS.map((label, index) => {
        const done = index < current;
        const active = index === current;
        return (
          <li key={label} className="flex flex-col gap-2">
            <span className={cn("h-1.5 rounded-full transition-colors", done || active ? "bg-accent" : "bg-surface-2")} />
            <span className={cn("flex items-center gap-1.5 text-[14px] font-semibold", active ? "text-fg" : "text-fg-3")}>
              <span className={cn("grid h-5 w-5 place-items-center rounded-full text-[14px]", done ? "bg-ok text-white" : active ? "bg-accent text-white" : "bg-surface-2")}>{done ? <Check size={11} strokeWidth={3} /> : index + 1}</span>
              {label}
            </span>
          </li>
        );
      })}
    </ol>
  );
}

function TermsLinks() {
  return (
    <>
      Lee los{" "}
      <Link href="/software/legal/terminos" target="_blank" className="font-semibold text-accent hover:underline">
        términos
      </Link>{" "}
      y la{" "}
      <Link href="/software/legal/privacidad" target="_blank" className="font-semibold text-accent hover:underline">
        política de privacidad
      </Link>{" "}
      (Ley 29733).
    </>
  );
}

function ConsentSwitch({ name, label, hint }: { name: string; label: string; hint?: ReactNode }) {
  const [checked, setChecked] = useState(false);
  return <SwitchField name={name} label={label} hint={hint} checked={checked} onCheckedChange={setChecked} />;
}

function localTotals(plan: LandingPlan, cycle: SignupCycle, igvPct: number): SignupTotals {
  const price = cycle === "prueba" ? 0 : cycle === "anual" ? plan.price_year : plan.price_month;
  const igv = Math.round(price * igvPct) / 100;
  return { plan: plan.code, plan_name: plan.name, cycle, months: cycle === "anual" ? 12 : cycle === "prueba" ? 0 : 1, months_paid: cycle === "anual" ? plan.annual_months_paid : cycle === "prueba" ? 0 : 1, plan_price: price.toFixed(2), addons: [], subtotal: price.toFixed(2), coupon: null, discount: "0.00", net: price.toFixed(2), igv_pct: String(igvPct), igv: igv.toFixed(2), total: (price + igv).toFixed(2), currency: "PEN", trial_days: cycle === "prueba" ? plan.trial_days : 0 };
}

export function OrderSummary({ totals, compact = false }: { totals: SignupTotals; compact?: boolean }) {
  const product = useProduct();
  const rows: [string, string, boolean?][] = [
    [totals.cycle === "anual" ? `Plan ${totals.plan_name} · 12 meses (pagas ${totals.months_paid})` : `Plan ${totals.plan_name} · ${totals.cycle === "prueba" ? `${totals.trial_days} días gratis` : "1 mes"}`, formatMoney(totals.plan_price)],
    ...(Number(totals.discount) > 0 ? [[`Cupón ${totals.coupon ?? ""}`, `− ${formatMoney(totals.discount)}`, true] as [string, string, boolean]] : []),
    [`IGV ${Number(totals.igv_pct)} %`, formatMoney(totals.igv)],
  ];
  return (
    <div className={cn("rounded-[6px] border border-line bg-surface p-5", !compact && "self-start lg:sticky lg:top-24")}>
      <p className="text-[14px] font-semibold text-fg-3">Resumen</p>
      <dl className="mt-3 grid gap-2 text-[15px]">
        {rows.map(([label, value, good]) => (
          <div key={label} className="flex items-baseline justify-between gap-3">
            <dt className="text-fg-2">{label}</dt>
            <dd className={cn("whitespace-nowrap font-mono tabular-nums", good ? "text-ok" : "text-fg")}>{value}</dd>
          </div>
        ))}
      </dl>
      <div className="mt-4 flex items-baseline justify-between border-t border-line pt-4">
        <span className="text-[15px] font-semibold">Total</span>
        <span className="whitespace-nowrap font-mono text-[24px] font-semibold tracking-tight">{formatMoney(totals.total)}</span>
      </div>
      <p className="mt-2 flex items-center gap-1.5 text-[14px] text-fg-3">
        <Lock size={12} /> {totals.cycle === "prueba" ? "No pedimos tarjeta para la prueba." : `Los datos de la tarjeta los captura la pasarela; nunca pasan por ${product.name}.`}
      </p>
    </div>
  );
}

function NoRucNotice({ onWrite }: { onWrite: () => void }) {
  const product = useProduct();
  return (
    <div className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-[6px] border border-line bg-surface px-4 py-3 text-[15px]">
      <p className="min-w-0 flex-1 text-fg-2">
        <b className="block text-fg">¿No tienes RUC?</b>
        Para usar {product.name} necesitas RUC activo. Si eres persona natural, puedes sacarlo en línea con tu DNI en SUNAT.
      </p>
      <div className="flex flex-wrap gap-2">
        <Button href={SUNAT_RUC_GUIDE} target="_blank" variant="secondary" size="sm" icon={<ExternalLink size={14} />}>
          Guía de SUNAT
        </Button>
        <Button type="button" variant="ghost" size="sm" icon={<MessageSquare size={14} />} onClick={onWrite}>
          Escríbenos
        </Button>
      </div>
    </div>
  );
}

export function SignupWizard({ catalog, businessTypes, leadOptions, initialPlan, initialCycle, attribution, google, legal }: { catalog: LandingCatalog; businessTypes: string[]; leadOptions: DemoOptions; initialPlan?: string; initialCycle: SignupCycle; attribution: Record<string, string>; google: SignupGoogle; legal: { terms: string; privacy: string } }) {
  const product = useProduct();
  const [initialEmail] = useState(signupEmail);
  const router = useRouter();
  const plans = catalog.plans.filter((plan) => plan.self_service);
  const rucLookup = catalog.ruc_lookup !== false;
  const [step, setStep] = useState(google.profile ? 1 : 0);
  const [planCode, setPlanCode] = useState(plans.some((plan) => plan.code === initialPlan) ? (initialPlan as string) : (plans[1] ?? plans[0])?.code);
  const [cycle, setCycle] = useState<SignupCycle>(initialCycle);
  const [coupon, setCoupon] = useState("");
  const [couponTotals, setCouponTotals] = useState<SignupTotals | null>(null);
  const [couponMessage, setCouponMessage] = useState<string | null>(null);
  const [taxpayer, setTaxpayer] = useState<Taxpayer | null>(null);
  const [rucMessage, setRucMessage] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState<string | null>(google.notice);
  const [leadOpen, setLeadOpen] = useState(false);
  const [pending, start] = useTransition();
  const plan = plans.find((item) => item.code === planCode) ?? plans[0];

  if (!plan) return null;

  const totals = couponTotals && couponTotals.plan === plan.code && couponTotals.cycle === cycle ? couponTotals : localTotals(plan, cycle, catalog.igv_pct);

  const applyCoupon = () =>
    start(async () => {
      setCouponMessage(null);
      const result = await checkCoupon(coupon.trim(), plan.code, cycle);
      if (result.ok && result.data) setCouponTotals(result.data);
      else {
        setCouponTotals(null);
        setCouponMessage(result.message ?? "El cupón no es válido.");
      }
    });

  const findRuc = (value: string) =>
    start(async () => {
      setRucMessage(null);
      const result = await lookupRuc(value);
      setTaxpayer(result.ok && result.data ? result.data : null);
      if (!result.ok) setRucMessage(result.message ?? "El RUC no es válido.");
    });

  const continueWithGoogle = () =>
    start(async () => {
      setMessage(null);
      const result = await startGoogleSignup(plan.code, cycle);
      if (result.ok && result.data) window.location.assign(result.data.url);
      else setMessage(result.message ?? "No pudimos abrir Google. Completa el formulario.");
    });

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    start(async () => {
      setErrors({});
      setMessage(null);
      const result = await createSignup(form);
      if (result.ok && result.data) {
        router.push(`/software/bienvenido/${encodeURIComponent(result.data.token)}`);
        return;
      }
      setErrors(result.errors ?? {});
      setMessage(result.message ?? "Revisa los datos.");
      if (result.code === LEGAL_CHANGED) router.refresh();
    });
  };

  return (
    <div className="grid gap-8 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,0.8fr)]">
      <div className="min-w-0">
        <SignupStepper current={step} />
        {step === 0 ? (
          <div className="flex flex-col gap-6">
            <div className="grid gap-3 sm:grid-cols-2">
              {plans.map((item) => (
                <button key={item.code} type="button" onClick={() => setPlanCode(item.code)} className={cn("relative overflow-hidden rounded-[6px] border bg-surface p-5 text-left transition", item.code === plan.code ? "border-[var(--accent)]" : "border-line hover:border-[color-mix(in_srgb,var(--accent)_45%,transparent)]")}>
                  <span className="flex items-center justify-between">
                    <b className="text-[17px]">{item.name}</b>
                    {item.code === plan.code && <BadgeCheck size={18} className="text-[var(--accent)]" />}
                  </span>
                  <span className="mt-2 block whitespace-nowrap font-mono text-[22px] font-semibold">{formatMoney(item.price_month)}</span>
                  <span className="text-[14px] text-fg-3">al mes, sin IGV · {item.modules} módulos</span>
                </button>
              ))}
            </div>
            <ChoiceGroup label="Ciclo" name="cycle_choice" defaultValue={cycle} onChange={(value) => setCycle(value as SignupCycle)} options={(["prueba", "mensual", "anual"] as SignupCycle[]).map((value) => ({ value, label: CYCLE_LABEL[value] }))} hint={cycle === "anual" ? `Pagas ${plan.annual_months_paid} meses por 12: ahorras ${formatMoney(plan.saving_year)}.` : cycle === "prueba" ? `${plan.trial_days} días con todo el plan ${plan.name}, sin tarjeta.` : "Facturación mensual, sin permanencia."} />
            {cycle !== "prueba" && (
              <div>
                <div className="flex items-end gap-2">
                  <div className="flex-1">
                    <TextField label="Cupón (opcional)" name="coupon_input" value={coupon} onChange={(event) => setCoupon(event.target.value.toUpperCase())} icon={<Tag size={16} />} placeholder="Escribe tu código" error={couponMessage} />
                  </div>
                  <Button type="button" variant="secondary" onClick={applyCoupon} disabled={pending || coupon.trim() === ""} className="mb-[2px] h-12">
                    Aplicar
                  </Button>
                </div>
                {couponTotals && couponTotals.plan === plan.code && couponTotals.cycle === cycle && <p className="mt-1.5 text-[14px] font-semibold text-ok">Cupón aplicado: − {formatMoney(couponTotals.discount)} sobre el plan.</p>}
              </div>
            )}
            <div className="flex justify-end">
              <Button type="button" variant="primary" className="h-12 px-6 text-[16px]" onClick={() => setStep(1)} icon={<ArrowRight size={16} />}>
                Continuar
              </Button>
            </div>
          </div>
        ) : (
          <form onSubmit={submit} className="flex flex-col gap-4">
            <input type="hidden" name="plan" value={plan.code} />
            <input type="hidden" name="cycle" value={cycle} />
            <input type="hidden" name="coupon" value={totals.coupon ?? ""} />
            <input type="hidden" name="expected_total" value={totals.total} />
            {google.profile && <input type="hidden" name="google_ticket" value={google.profile.ticket} />}
            {Object.entries(attribution).map(([key, value]) => (
              <input key={key} type="hidden" name={key} value={value} />
            ))}
            <GoogleBlock google={google} onStart={continueWithGoogle} pending={pending} />
            {rucLookup ? (
              <div className="flex items-end gap-2">
                <div className="flex-1">
                  <TextField label="RUC de tu agencia" name="ruc" required inputMode="numeric" maxLength={11} icon={<Building2 size={16} />} placeholder="20XXXXXXXXX" onBlur={(event) => event.target.value.length === 11 && findRuc(event.target.value)} error={rucMessage ?? errors.ruc} />
                </div>
                <Button type="button" variant="secondary" className="mb-[2px] h-12" icon={pending ? <LoaderCircle size={16} className="animate-spin" /> : <Search size={16} />} onClick={(event) => findRuc(((event.currentTarget.closest("form")?.elements.namedItem("ruc") as HTMLInputElement | null)?.value ?? ""))}>
                  Consultar
                </Button>
              </div>
            ) : (
              <div className="grid gap-4" data-testid="declared-taxpayer">
                <TextField label="RUC de tu agencia" name="ruc" required inputMode="numeric" maxLength={11} icon={<Building2 size={16} />} placeholder="20XXXXXXXXX" error={errors.ruc} />
                <div className="grid gap-4 sm:grid-cols-2">
                  <TextField label="Razón social" name="legal_name" required minLength={3} maxLength={200} hint="Tal como figura en tu ficha RUC." error={errors.legal_name} />
                  <TextField label="Domicilio fiscal" name="fiscal_address" required minLength={5} maxLength={250} error={errors.fiscal_address} />
                </div>
              </div>
            )}
            {rucLookup && !taxpayer && <NoRucNotice onWrite={() => setLeadOpen(true)} />}
            {taxpayer && (
              <p className="rounded-[6px] border border-[color-mix(in_srgb,var(--ok)_35%,var(--line))] bg-[color-mix(in_srgb,var(--ok)_7%,var(--surface))] px-4 py-3 text-[15px]">
                <b className="block">{taxpayer.legal_name}</b>
                <span className="text-fg-2">{taxpayer.address} · {taxpayer.status}</span>
              </p>
            )}
            <div className="grid gap-4 sm:grid-cols-2">
              <TextField label="Nombre comercial" name="commercial_name" required minLength={2} error={errors.commercial_name} />
              <TextField label="Ciudad" name="city" required defaultValue={taxpayer?.city} key={taxpayer?.ruc ?? "city"} error={errors.city} />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <SelectField label="Tipo de agencia" name="business_type" defaultValue={businessTypes[0]} options={businessTypes.map((value) => ({ value, label: value }))} error={errors.business_type} />
              <p className="flex items-center gap-2 self-end rounded-[6px] bg-surface-2 px-3.5 py-3 text-[14px] text-fg-2">
                <Receipt size={15} className="shrink-0 text-fg-3" />
                Te enviamos factura electrónica a este RUC.
              </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <TextField label="Tu nombre" name="admin_name" required minLength={3} defaultValue={google.profile?.name} icon={<User size={16} />} error={errors.admin_name} />
              <TextField label="Teléfono" name="phone" icon={<Phone size={16} />} error={errors.phone} />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <TextField label="Correo de trabajo" name="email" type="email" required defaultValue={google.profile?.email ?? initialEmail} readOnly={google.profile !== null} icon={google.profile ? <Lock size={16} /> : <Mail size={16} />} error={errors.email} />
              <TextField label="Contraseña" name="password" type="password" revealable required minLength={10} hint="10 caracteres o más." error={errors.password} />
            </div>
            <input type="hidden" name="terms_version" value={legal.terms} />
            <input type="hidden" name="privacy_version" value={legal.privacy} />
            <ConsentSwitch key={`${legal.terms}|${legal.privacy}`} name="accept_terms" label="Acepto los términos del servicio y la política de privacidad" hint={errors.accept_terms ?? <TermsLinks />} />
            <ConsentSwitch name="marketing_consent" label={`Quiero recibir novedades y guías de ${product.name}`} />
            <Captcha />
            {message && <p className="rounded-[6px] bg-[color-mix(in_srgb,var(--bad)_9%,transparent)] px-4 py-2.5 text-[15px] font-medium text-bad">{message}</p>}
            <div className="flex flex-wrap justify-between gap-2">
              <Button type="button" variant="ghost" icon={<ArrowLeft size={16} />} onClick={() => setStep(0)}>
                Volver
              </Button>
              <Button type="submit" variant="primary" className="h-12 px-6 text-[16px]" disabled={pending} icon={pending ? <LoaderCircle size={16} className="animate-spin" /> : <ArrowRight size={16} />}>
                {cycle === "prueba" ? "Crear mi cuenta y empezar la prueba" : "Crear mi cuenta y pagar"}
              </Button>
            </div>
          </form>
        )}
      </div>
      <OrderSummary totals={totals} />
      <SidePanel open={leadOpen} onOpenChange={setLeadOpen} title="Escríbenos" description="Te ayudamos a empezar mientras tramitas tu RUC.">
        <SalesLeadForm options={leadOptions} plan={plan.code} />
      </SidePanel>
    </div>
  );
}
