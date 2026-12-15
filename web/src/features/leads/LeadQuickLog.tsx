"use client";

import { Check, X } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";
import { logActivity } from "@/app/(backoffice)/crm/actividades/actions";
import { Button } from "@/components/ui/Button";
import { toast } from "@/components/ui/Toast";
import { ActivityCreateAction } from "@/features/activities/ActivityForms";
import { FormError } from "@/features/auth/AuthForms";
import { cn } from "@/lib/cn";
import { ACTIVITY_TYPES, type ActivityType, type RelatedOptions } from "@/lib/activities";

const TYPES: ActivityType[] = ["llamada", "whatsapp", "email", "reunion"];

const WHEN = [
  { minutes: 0, label: "Recién" },
  { minutes: 30, label: "Hace 30 min" },
  { minutes: 60, label: "Hace 1 h" },
  { minutes: 120, label: "Hace 2 h" },
  { minutes: 240, label: "Hace 4 h" },
];

function Chips<T extends string | number>({ label, value, options, onChange }: { label: string; value: T; options: { value: T; label: string; icon?: React.ReactNode }[]; onChange: (value: T) => void }) {
  return (
    <div role="radiogroup" aria-label={label} className="flex flex-wrap gap-1.5">
      {options.map((option) => (
        <button
          key={String(option.value)}
          type="button"
          role="radio"
          aria-checked={value === option.value}
          onClick={() => onChange(option.value)}
          className={cn(
            "inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-[12.5px] font-semibold transition",
            value === option.value ? "border-transparent bg-[var(--tint,var(--accent))] text-white" : "border-line bg-surface text-fg-2 hover:border-line-2 hover:text-fg",
          )}
        >
          {option.icon}
          {option.label}
        </button>
      ))}
    </div>
  );
}

export function LeadQuickLog({ lead, options }: { lead: { code: string; name: string }; options: RelatedOptions | null }) {
  const router = useRouter();
  const [type, setType] = useState<ActivityType>("llamada");
  const [ago, setAgo] = useState(0);
  const [result, setResult] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [logged, setLogged] = useState<string | null>(null);
  const [pending, start] = useTransition();

  const save = () =>
    start(async () => {
      const state = await logActivity({ type, result: result.trim(), ago_minutes: ago, related_type: "lead", related_code: lead.code });
      if (!state.done) {
        setError(state.message);
        return;
      }
      setError(null);
      setResult("");
      setAgo(0);
      setLogged(state.code ?? null);
      toast("Actividad registrada", "ok");
      router.refresh();
    });

  return (
    <div className="mb-4 rounded-xl border border-line-2 bg-surface-2/60 p-3.5" data-testid="lead-quick-log">
      <p className="mb-2.5 text-[12.5px] font-semibold text-fg-2">Registrar lo que ya pasó</p>
      <div className="flex flex-col gap-2.5">
        <Chips label="Tipo" value={type} onChange={setType} options={TYPES.map((value) => { const Icon = ACTIVITY_TYPES[value].icon; return { value, label: ACTIVITY_TYPES[value].label, icon: <Icon size={13} /> }; })} />
        <input
          value={result}
          onChange={(event) => setResult(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === "Enter" && result.trim() !== "" && !pending) save();
          }}
          maxLength={2000}
          placeholder="Cómo fue, en una línea. Por ejemplo: quedó en pensarlo"
          aria-label="Resultado"
          data-testid="lead-quick-log:result"
          className="h-10 w-full rounded-control border border-line bg-surface px-3.5 text-[13.5px] text-fg outline-none transition placeholder:text-fg-3 focus:border-[var(--tint,var(--accent))]"
        />
        <div className="flex flex-wrap items-center justify-between gap-2">
          <Chips label="Cuándo" value={ago} onChange={setAgo} options={WHEN.map((item) => ({ value: item.minutes, label: item.label }))} />
          <Button type="button" size="sm" variant="primary" icon={<Check size={15} />} disabled={pending || result.trim() === ""} onClick={save} data-testid="lead-quick-log:save">
            {pending ? "Guardando…" : "Registrar"}
          </Button>
        </div>
        {error && <FormError message={error} />}
        {logged && options && (
          <div className="flex flex-wrap items-center gap-2 rounded-lg bg-surface px-3 py-2 text-[12.5px] text-fg-2">
            <span className="flex-1">Quedó en el historial. ¿Quieres agendar el siguiente paso?</span>
            <ActivityCreateAction
              options={options}
              preset={{ type: "lead", code: lead.code, name: lead.name }}
              hidden={{ previous_code: logged }}
              defaults={{ type, subject: `Seguimiento — ${lead.name}` }}
              label="Programar seguimiento"
              title="Programar seguimiento"
              size="sm"
              variant="secondary"
              formKey={`seguimiento-${logged}`}
            />
            <button type="button" onClick={() => setLogged(null)} aria-label="Ahora no" className="grid h-7 w-7 place-items-center rounded-full text-fg-3 transition hover:bg-surface-2 hover:text-fg">
              <X size={14} />
            </button>
          </div>
        )}
      </div>
    </div>
  );
}
