"use client";

import { CheckCircle2, Loader2, Send } from "lucide-react";
import Link from "next/link";
import { useActionState, useEffect, useState, type ReactNode } from "react";
import { sendClaim, sendContact, sendLead } from "@/app/(sitio)/sitio/[agencia]/actions";
import { Captcha } from "@/components/ui/Captcha";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { SelectField } from "@/components/ui/SelectField";
import { TextArea } from "@/components/ui/TextArea";
import { DateField } from "@/components/ui/DateField";
import { TextField } from "@/components/ui/TextField";
import { GuardianFields } from "@/features/claims/GuardianFields";
import { formatDate, formatDateTime } from "@/lib/format";
import { IDLE, type Option, type SiteFormState } from "@/lib/site";
import { trackSiteEvent } from "@/lib/site-analytics";
import { AttributionField } from "./AttributionCapture";
import { CheckBox, ChipGroup, Consent, FieldError, FormAlert } from "./FormBits";
import { Stepper } from "./SearchBar";
import { useSite } from "./SiteContext";

const options = (labels: Record<string, string>) => Object.entries(labels).map(([value, label]) => ({ value, label }));

function Field({ children, error }: { children: ReactNode; error?: string }) {
  return (
    <div>
      {children}
      <FieldError message={error} />
    </div>
  );
}

function Submit({ pending, label }: { pending: boolean; label: string }) {
  const { t } = useSite();
  return (
    <>
      <Captcha />
      <button type="submit" disabled={pending} className="inline-flex h-12 items-center justify-center gap-2 rounded-control bg-brand px-6 text-[15px] font-semibold text-brand-fg shadow-[0_10px_24px_-12px_var(--brand)] transition hover:-translate-y-0.5 hover:brightness-110 disabled:opacity-60">
        {pending ? <Loader2 size={17} className="animate-spin" /> : <Send size={16} />}
        {pending ? t.common.sending : label}
      </button>
    </>
  );
}

export function Done({ title, children, action }: { title: string; children: ReactNode; action?: ReactNode }) {
  return (
    <div className="rounded-card border border-[color-mix(in_srgb,var(--ok)_30%,transparent)] bg-[color-mix(in_srgb,var(--ok)_7%,var(--surface))] p-6 animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]">
      <CheckCircle2 size={28} className="text-ok" />
      <h2 className="mt-3 text-[20px] font-bold tracking-tight text-fg">{title}</h2>
      <div className="mt-2 text-[14px] leading-relaxed text-fg-2">{children}</div>
      {action && <div className="mt-5">{action}</div>}
    </div>
  );
}

export function Section({ title, hint, children }: { title: string; hint?: string; children: ReactNode }) {
  return (
    <section className="rounded-card border border-line bg-surface p-5 shadow-card">
      <h2 className="text-[16px] font-semibold text-fg">{title}</h2>
      {hint && <p className="mt-0.5 text-[12.5px] text-fg-3">{hint}</p>}
      <div className="mt-4 grid gap-4">{children}</div>
    </section>
  );
}

function errorsOf(state: SiteFormState): Record<string, string> {
  return state.errors ?? {};
}

export function TailorMadeForm({ destinations, initial }: { destinations: Option[]; initial: { destino?: string; fecha?: string; viajeros?: string; producto?: string } }) {
  const { agencia, name, href, t, dateLocale } = useSite();
  const text = t.tailored;
  const [state, action, pending] = useActionState(sendLead.bind(null, agencia), IDLE);
  const [adults, setAdults] = useState(Math.max(1, Number(initial.viajeros ?? 2)));
  const [children, setChildren] = useState(0);
  const [undefinedDates, setUndefinedDates] = useState(false);
  const errors = errorsOf(state);

  if (state.status === "done") {
    const sla = state.data?.sla_due_at as string | undefined;
    return (
      <Done title={text.doneTitle} action={<Link href={href("/tours")} className="inline-flex h-11 items-center rounded-control border border-line px-5 text-[14px] font-semibold text-fg transition hover:bg-surface-2">{text.browse}</Link>}>
        <p>
          {text.codeIs} <b className="text-fg">{String(state.data?.code)}</b>. {sla ? text.proposalBefore(formatDateTime(sla, true, dateLocale)) : text.proposalSoon}
        </p>
      </Done>
    );
  }

  return (
    <form action={action} className="grid gap-6">
      <AttributionField />
      {initial.producto && <input type="hidden" name="product" value={initial.producto} />}
      <Section title={text.trip} hint={text.tripHint}>
        <ChipGroup name="destinations" label={text.destinations} options={destinations} defaultValue={initial.destino ? [initial.destino] : []} error={errors.destinations} />
        <div className="grid gap-4 sm:grid-cols-2">
          <Field error={errors.start_date}>
            <DateField label={text.start} name="start_date" defaultValue={initial.fecha} disabled={undefinedDates} />
          </Field>
          <Field error={errors.end_date}>
            <DateField label={text.end} name="end_date" disabled={undefinedDates} />
          </Field>
        </div>
        <CheckBox name="undefined_dates" label={text.undefinedDates} onChange={setUndefinedDates} />
        <SelectField label={text.flexibility} name="flexibility" options={options(text.flexibilities)} defaultValue="3_dias" />
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="flex items-center justify-between rounded-control border border-line px-4 py-3">
            <span>
              <b className="block text-[13.5px] font-semibold text-fg">{text.adults}</b>
              <span className="text-[11.5px] text-fg-3">{text.adultsHint}</span>
            </span>
            <Stepper value={adults} min={1} max={40} onChange={setAdults} label={text.adult} removeLabel={t.common.remove(text.adult)} addLabel={t.common.add(text.adult)} />
            <input type="hidden" name="adults" value={adults} />
          </div>
          <div className="flex items-center justify-between rounded-control border border-line px-4 py-3">
            <span>
              <b className="block text-[13.5px] font-semibold text-fg">{text.children}</b>
              <span className="text-[11.5px] text-fg-3">{text.childrenHint}</span>
            </span>
            <Stepper value={children} min={0} max={20} onChange={setChildren} label={text.child} removeLabel={t.common.remove(text.child)} addLabel={t.common.add(text.child)} />
            <input type="hidden" name="children" value={children} />
          </div>
        </div>
      </Section>

      <Section title={text.preferences} hint={text.preferencesHint}>
        <ChipGroup name="interests" label={text.interests} options={options(text.interestOptions)} />
        <div className="grid gap-4 sm:grid-cols-2">
          <Field error={errors.budget}>
            <TextField label={text.budget} name="budget" inputMode="numeric" placeholder={text.budgetPlaceholder} />
          </Field>
          <SelectField label={text.hotel} name="hotel" placeholder={text.hotelPlaceholder} options={options(text.hotels)} />
        </div>
        <ChoiceGroup label={text.serviceMode} name="service_mode" options={options(text.serviceModes)} defaultValue="indistinto" />
        <TextArea label={text.comments} name="comments" rows={4} placeholder={text.commentsPlaceholder} />
      </Section>

      <Section title={text.you}>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field error={errors.name}>
            <TextField label={text.name} name="name" autoComplete="name" />
          </Field>
          <Field error={errors.email}>
            <TextField label={text.email} name="email" type="email" autoComplete="email" />
          </Field>
          <Field error={errors.phone}>
            <TextField label={text.phone} name="phone" type="tel" autoComplete="tel" />
          </Field>
          <TextField label={text.country} name="country" defaultValue={text.countryDefault} autoComplete="country-name" />
        </div>
        <ChoiceGroup label={text.contactBy} name="preferred_contact" options={options(text.contactOptions)} defaultValue="whatsapp" />
        <Consent agency={name} error={errors.consent} />
      </Section>

      {state.status === "error" && <FormAlert message={state.message} />}
      <Submit pending={pending} label={text.send} />
    </form>
  );
}

export function ContactForm({ reasons }: { reasons: Option[] }) {
  const { agencia, name, t } = useSite();
  const form = t.contact.form;
  const [state, action, pending] = useActionState(sendContact.bind(null, agencia), IDLE);
  const [reason, setReason] = useState("cotizar");
  const errors = errorsOf(state);

  if (state.status === "done") {
    return (
      <Done title={form.doneTitle}>
        <p>{form.done(String(state.data?.code), state.data?.lead ? String(state.data.lead) : null)}</p>
      </Done>
    );
  }

  return (
    <form action={action} className="grid gap-4 rounded-card border border-line bg-surface p-5 shadow-card">
      <AttributionField />
      <ChoiceGroup label={form.reason} name="reason" options={reasons} defaultValue="cotizar" onChange={setReason} />
      <div className="grid gap-4 sm:grid-cols-2">
        <Field error={errors.name}>
          <TextField label={form.name} name="name" autoComplete="name" />
        </Field>
        <Field error={errors.email}>
          <TextField label={form.email} name="email" type="email" autoComplete="email" />
        </Field>
        <Field error={errors.phone}>
          <TextField label={form.phone} name="phone" type="tel" autoComplete="tel" />
        </Field>
        {reason === "reserva" && (
          <TextField label={form.reservation} name="reservation" placeholder="RES-2026-…" />
        )}
      </div>
      <Field error={errors.message}>
        <TextArea label={form.message} name="message" rows={5} placeholder={form.messageHint} />
      </Field>
      <Consent agency={name} error={errors.consent} />
      {state.status === "error" && <FormAlert message={state.message} />}
      <div>
        <Submit pending={pending} label={form.send} />
      </div>
    </form>
  );
}

export function ClaimForm({ sedes, responseDays }: { sedes: Option[]; responseDays: number }) {
  const { agencia, t, dateLocale } = useSite();
  const text = t.claims;
  const [state, action, pending] = useActionState(sendClaim.bind(null, agencia), IDLE);
  const [minor, setMinor] = useState(false);
  const errors = errorsOf(state);
  const submitted = state.status === "done";
  useEffect(() => {
    if (submitted) trackSiteEvent("claim_submitted", { source: "libro_reclamaciones" });
  }, [submitted]);

  if (state.status === "done") {
    return (
      <Done title={text.doneTitle}>
        <p>
          {text.sheetNumber} <b className="text-fg">{String(state.data?.number)}</b>
          {text.registered(formatDateTime(String(state.data?.received_at), true, dateLocale), String(state.data?.sede))}
        </p>
        <p className="mt-2">
          {text.replyBy} <b className="text-fg">{formatDate(String(state.data?.due_date), "short", dateLocale)}</b> {text.replyDays(responseDays, String(state.data?.email))}
        </p>
      </Done>
    );
  }

  return (
    <form action={action} className="grid gap-6">
      <Section title={text.consumer}>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field error={errors.name}>
            <TextField label={text.name} name="name" autoComplete="name" />
          </Field>
          <div className="grid grid-cols-[130px_1fr] gap-2">
            <SelectField label={text.document} name="doc_type" options={options(text.docTypes)} defaultValue="DNI" />
            <Field error={errors.doc_number}>
              <TextField label={text.number} name="doc_number" />
            </Field>
          </div>
          <Field error={errors.email}>
            <TextField label={text.email} name="email" type="email" autoComplete="email" />
          </Field>
          <Field error={errors.phone}>
            <TextField label={text.phone} name="phone" type="tel" autoComplete="tel" />
          </Field>
          <div className="sm:col-span-2">
            <Field error={errors.address}>
              <TextField label={text.address2} name="address" autoComplete="street-address" />
            </Field>
          </div>
        </div>
        <CheckBox name="is_minor" label={text.minor} onChange={setMinor} />
        {minor && <GuardianFields errors={errors} text={{ ...text.guardian, docTypes: text.docTypes }} />}
      </Section>

      <Section title={text.good}>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field error={errors.sede_id}>
            <SelectField label={text.sede} name="sede_id" options={sedes} placeholder={text.sedePlaceholder} />
          </Field>
          <ChoiceGroup label={text.goodKind} name="good_kind" options={options(text.goodKinds)} defaultValue="servicio" />
          <div className="sm:col-span-2">
            <Field error={errors.good_description}>
              <TextField label={text.goodDescription} name="good_description" placeholder={text.goodPlaceholder} />
            </Field>
          </div>
          <div className="grid grid-cols-[110px_1fr] gap-2">
            <SelectField label={text.currency} name="good_currency" options={options(text.currencies)} defaultValue="PEN" />
            <Field error={errors.good_amount}>
              <TextField label={text.amount} name="good_amount" inputMode="decimal" />
            </Field>
          </div>
          <TextField label={text.reservation} name="reservation" placeholder="RES-2026-…" />
        </div>
      </Section>

      <Section title={text.detailTitle} hint={text.detailHint}>
        <ChoiceGroup label={text.type} name="type" options={options(text.types)} defaultValue="reclamo" />
        <Field error={errors.detail}>
          <TextArea label={text.detail} name="detail" rows={5} placeholder={text.detailPlaceholder} />
        </Field>
        <Field error={errors.request}>
          <TextArea label={text.request} name="request" rows={3} placeholder={text.requestPlaceholder} />
        </Field>
      </Section>

      <div className="grid gap-3">
        <CheckBox name="declaration" error={errors.declaration} label={text.declaration} />
      </div>
      {state.status === "error" && <FormAlert message={state.message} />}
      <div>
        <Submit pending={pending} label={text.send} />
      </div>
    </form>
  );
}
