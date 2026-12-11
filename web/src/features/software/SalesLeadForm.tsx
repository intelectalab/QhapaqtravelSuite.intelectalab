"use client";

import { ArrowRight, Building2, Check, LoaderCircle, Mail, Phone, User } from "lucide-react";
import Link from "next/link";
import { useActionState, useEffect, useState } from "react";
import { sendSalesLead } from "@/app/(software)/software/suscribirse/actions";
import { Button } from "@/components/ui/Button";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { SelectField } from "@/components/ui/SelectField";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { cn } from "@/lib/cn";
import { DEMO_INITIAL, type DemoOptions } from "@/lib/software";

export function SalesLeadForm({ options, plan, source, transcript, chatSession, intent = "ventas", compact = false, onDone }: { options: DemoOptions; plan?: string; source?: string; transcript?: string; chatSession?: string; intent?: "ventas" | "demo"; compact?: boolean; onDone?: () => void }) {
  const [state, submit, pending] = useActionState(sendSalesLead, DEMO_INITIAL);
  const [consent, setConsent] = useState(false);
  const errors = state.errors;
  const values = state.values;

  useEffect(() => {
    if (state.done) onDone?.();
  }, [state.done, onDone]);

  if (state.done) {
    return (
      <div className={cn("flex flex-col items-center text-center", compact ? "py-4" : "py-8")}>
        <span className="grid h-14 w-14 place-items-center rounded-full bg-ok text-white animate-[pop-in_520ms_cubic-bezier(0.34,1.56,0.64,1)_backwards]">
          <Check size={26} strokeWidth={3} />
        </span>
        <p className="mt-4 max-w-sm text-[14.5px] text-fg-2">{state.message}</p>
        {state.code && <p className="mt-3 rounded-full bg-surface-2 px-4 py-1.5 text-[12.5px] text-fg-2">Código {state.code}</p>}
      </div>
    );
  }

  return (
    <form action={submit} className="grid gap-4" noValidate>
      <input type="hidden" name="plan" value={plan ?? ""} />
      {source && <input type="hidden" name="source" value={source} />}
      {transcript && <input type="hidden" name="transcript" value={transcript} />}
      {chatSession && <input type="hidden" name="chat_session" value={chatSession} />}
      <ChoiceGroup label="¿Qué necesitas?" name="intent" defaultValue={intent} options={[{ value: "ventas", label: "Propuesta comercial" }, { value: "demo", label: "Demo guiada" }]} />
      <div className={cn("grid gap-4", !compact && "sm:grid-cols-2")}>
        <TextField label="Nombre completo" name="full_name" defaultValue={values.full_name} icon={<User size={16} />} required error={errors.full_name} />
        <TextField label="Correo de trabajo" name="email" type="email" defaultValue={values.email} icon={<Mail size={16} />} required error={errors.email} />
        <TextField label="Teléfono o WhatsApp" name="phone" defaultValue={values.phone} icon={<Phone size={16} />} placeholder="Opcional" error={errors.phone} />
        <TextField label="Agencia" name="company" defaultValue={values.company} icon={<Building2 size={16} />} required error={errors.company} />
        <SelectField label="Tipo de agencia" name="business_type" placeholder="Elige una opción" options={options.business_types.map((type) => ({ value: type, label: type }))} error={errors.business_type} />
        <SelectField label="Personas en el equipo" name="team_size" defaultValue={options.team_sizes[1] ?? options.team_sizes[0]} options={options.team_sizes.map((size) => ({ value: size, label: size }))} error={errors.team_size} />
      </div>
      <TextArea label="Cuéntanos tu operación" name="message" defaultValue={values.message} rows={compact ? 2 : 3} placeholder="Sedes, volumen de reservas al mes, integraciones que necesitas." />
      <input type="text" name="website" tabIndex={-1} autoComplete="off" aria-hidden className="absolute left-[-9999px] h-px w-px opacity-0" />
      <SwitchField name="consent" label="Acepto que el equipo comercial me contacte" hint={errors.consent ?? "Respondemos en menos de 2 horas hábiles, de 9:00 a 19:00 (Lima)."} checked={consent} onCheckedChange={setConsent} />
      {compact && (
        <p className="text-[12px] leading-relaxed text-fg-3">
          Usamos tus datos solo para responder tu solicitud. Nunca te pediremos tarjetas ni contraseñas.{" "}
          <Link href="/software/legal/privacidad" className="font-semibold text-accent hover:underline">
            Política de privacidad
          </Link>
        </p>
      )}
      {state.message && <p className="rounded-[12px] bg-[color-mix(in_srgb,var(--bad)_10%,transparent)] px-4 py-2.5 text-[13px] font-medium text-bad">{state.message}</p>}
      <Button type="submit" disabled={pending} icon={pending ? <LoaderCircle size={16} className="animate-spin" /> : <ArrowRight size={16} />} className="justify-self-end">
        Hablar con ventas
      </Button>
    </form>
  );
}
