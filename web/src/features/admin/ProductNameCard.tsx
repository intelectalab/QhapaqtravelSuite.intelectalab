"use client";

import { Bot, Type } from "lucide-react";
import { startTransition, useActionState, useMemo, useState, type ChangeEvent } from "react";
import { BrandMark } from "@/components/shell/BrandMark";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { FormError } from "@/features/auth/AuthForms";
import { ADMIN_INITIAL, type AdminActionState } from "@/lib/admin";
import { productInitials, type ProductOverview } from "@/lib/brand";
import { cn } from "@/lib/cn";
import { RISE } from "./AdminParts";

type Draft = ProductOverview["stored"];

const FIELDS: (keyof Draft)[] = ["name", "legal_name", "assistant"];

const PLACES = ["Menú lateral, inicio de sesión y pestaña del navegador", "Landing, blog, planes y textos legales", "Correos, facturas, PDF y código QR de la verificación en dos pasos", "Mensajes de error y avisos de la consola"];

export function ProductNameCard({ data, save }: { data: ProductOverview; save: (state: AdminActionState, form: FormData) => Promise<AdminActionState> }) {
  const [draft, setDraft] = useState<Draft>(data.stored);
  const [state, run, pending] = useActionState<AdminActionState, FormData>(save, ADMIN_INITIAL);
  const dirty = useMemo(() => FIELDS.some((field) => draft[field].trim() !== data.stored[field]), [draft, data.stored]);
  const name = draft.name.trim() || data.defaults.name;
  const assistant = draft.assistant.trim() || data.defaults.assistant;
  const legal = draft.legal_name.trim() || (data.legal_fallback ?? `${name} S.A.C.`);
  const invalid = draft.name.trim().length < 2 || draft.assistant.trim().length < 2;
  const set = (field: keyof Draft) => (event: ChangeEvent<HTMLInputElement>) => setDraft((current) => ({ ...current, [field]: event.target.value }));
  const submit = () => {
    const form = new FormData();
    FIELDS.forEach((field) => form.set(field, draft[field].trim()));
    startTransition(() => run(form));
  };

  return (
    <Card>
      <TintCardTitle
        icon={Type}
        title="Nombre del producto"
        aside={
          <InfoTip label="Dónde aparece">
            <ul className="grid gap-1.5">
              {PLACES.map((place) => (
                <li key={place}>{place}</li>
              ))}
            </ul>
          </InfoTip>
        }
      />
      <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <div className="flex flex-col gap-3">
          <TextField label="Nombre comercial" name="name" value={draft.name} onChange={set("name")} maxLength={40} required hint="Se escribe tal cual: respeta mayúsculas y espacios." data-testid="product:name" />
          <TextField label="Razón social" name="legal_name" value={draft.legal_name} onChange={set("legal_name")} maxLength={120} placeholder={data.legal_fallback ?? `${name} S.A.C.`} hint="Va en el pie de la landing, los textos legales y los datos de la empresa. Vacía, se usa la del emisor de facturación." />
          <TextField label="Nombre del asistente" name="assistant" value={draft.assistant} onChange={set("assistant")} maxLength={30} required icon={<Bot size={15} />} hint="El chatbot de la landing se presenta con este nombre." />
        </div>
        <div className={cn("flex flex-col gap-3", RISE)}>
          <span className="flex items-center gap-3 rounded-[14px] bg-menu px-4 py-3.5">
            <span className="flex-none transition-transform duration-300 hover:-rotate-6">
              <BrandMark size={34} />
            </span>
            <span className="min-w-0 leading-tight">
              <b className="block truncate text-[16px] font-bold tracking-tight text-white">{name}</b>
              <span className="text-[11.5px] text-white/60">Consola de plataforma</span>
            </span>
            <span className="ml-auto grid h-9 w-9 flex-none place-items-center rounded-full bg-white/12 text-[12.5px] font-bold text-white" title="Iniciales">
              {productInitials(name)}
            </span>
          </span>
          <span className="flex items-center gap-2 rounded-t-[10px] border border-b-0 border-line bg-surface-2 px-3 py-2 text-[12px] text-fg-2">
            <BrandMark size={14} />
            <span className="truncate">Inicio · {name}</span>
          </span>
          <span className="grid gap-1.5 rounded-[14px] border border-line px-4 py-3 text-[12.5px] text-fg-2">
            <span>
              Hola, soy <b className="text-fg">{assistant}</b>. Te cuento cómo <b className="text-fg">{name}</b> ordena tu agencia.
            </span>
            <span className="text-fg-3">© {new Date().getFullYear()} {legal}</span>
          </span>
        </div>
      </div>
      <FormError message={state.done ? null : state.message} />
      <div className="mt-4 flex flex-wrap items-center justify-end gap-2">
        {state.done && !dirty && <p className="mr-auto text-[12.5px] font-semibold text-ok">Nombre guardado. Ya se ve en toda la plataforma.</p>}
        {dirty && (
          <Button variant="ghost" onClick={() => setDraft(data.stored)}>
            Descartar cambios
          </Button>
        )}
        <Button variant="primary" disabled={!dirty || invalid || pending} onClick={submit} data-testid="product:save">
          {pending ? "Guardando…" : "Guardar nombre"}
        </Button>
      </div>
    </Card>
  );
}
