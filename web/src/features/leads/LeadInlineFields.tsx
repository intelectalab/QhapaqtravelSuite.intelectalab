"use client";

import { AlertTriangle, CalendarDays, Check, Flag, Minus, Plus, RotateCcw, UserRound, Users } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, useTransition, type ReactNode } from "react";
import { saveLeadInline, type InlineFieldResult } from "@/app/(backoffice)/crm/leads/actions";
import { useCan } from "@/components/shell/SessionProvider";
import { Card } from "@/components/ui/Card";
import { DateField } from "@/components/ui/DateField";
import { InfoTip } from "@/components/ui/InfoTip";
import { Select } from "@/components/ui/Select";
import { TintCardTitle } from "@/components/ui/Tinted";
import { toast } from "@/components/ui/Toast";
import { cn } from "@/lib/cn";
import { formatDate, shortName } from "@/lib/format";
import type { Advisor, LeadDetail } from "@/lib/leads";
import { leadStatusLabel } from "@/lib/leads";

type Field = "owner_id" | "status" | "travel_date" | "pax";

type Value = string | number | null;

const STATUSES = ["nuevo", "contactado", "calificado"] as const;

const MAX_PAX = 999;

interface Conflict {
  field: Field;
  wanted: Value;
  message: string;
  current: Value;
  lockVersion: number;
}

export function LeadInlineFields({ lead, advisors, editable }: { lead: LeadDetail; advisors: Advisor[]; editable: boolean }) {
  const router = useRouter();
  const canManage = useCan("crm.leads.manage") && editable;
  const canReassign = useCan("crm.records.reassign") && canManage;
  const [version, setVersion] = useState(lead.lock_version);
  const [values, setValues] = useState<Record<Field, Value>>({ owner_id: lead.owner_id, status: lead.status, travel_date: lead.travel_date, pax: lead.pax });
  const [pax, setPax] = useState(lead.pax);
  const [owner, setOwner] = useState<string | null>(null);
  const [conflict, setConflict] = useState<Conflict | null>(null);
  const [error, setError] = useState<{ field: Field; message: string } | null>(null);
  const [saving, setSaving] = useState<Field | null>(null);
  const [, startTransition] = useTransition();
  const pending = lead.activities.filter((activity) => activity.status === "pendiente" || activity.status === "vencida").length;
  const advisorName = (id: Value) => advisors.find((advisor) => advisor.id === id)?.name ?? null;

  const save = (field: Field, value: Value, lockVersion = version) => {
    setSaving(field);
    setConflict(null);
    setError(null);
    startTransition(async () => {
      const result: InlineFieldResult = await saveLeadInline(lead.code, field, value, lockVersion);
      setSaving(null);
      if (result.ok) {
        setVersion(result.lockVersion ?? lockVersion + 1);
        setValues((current) => ({ ...current, [field]: value }));
        setOwner(null);
        toast(field === "owner_id" && result.moved ? `Responsable cambiado · ${result.moved === 1 ? "1 actividad pasó" : `${result.moved} actividades pasaron`} a ${shortName(advisorName(value) ?? "")}` : "Cambio guardado");
        router.refresh();
        return;
      }
      if (result.conflict) {
        setVersion(result.conflict.lockVersion);
        setConflict({ field, wanted: value, message: result.message ?? "Alguien cambió esta consulta mientras la veías.", current: result.conflict.value, lockVersion: result.conflict.lockVersion });
        return;
      }
      if (field === "pax") setPax(Number(values.pax ?? 0));
      setError({ field, message: result.message ?? "No pudimos guardar el cambio." });
    });
  };

  const keepCurrent = () => {
    if (!conflict) return;
    setValues((current) => ({ ...current, [conflict.field]: conflict.current }));
    if (conflict.field === "pax") setPax(Number(conflict.current ?? 0));
    setConflict(null);
    router.refresh();
  };

  const chooseOwner = (value: string) => {
    if (!value || value === values.owner_id) return;
    if (pending > 0) setOwner(value);
    else save("owner_id", value);
  };

  const paxDirty = pax !== Number(values.pax ?? 0);

  return (
    <div className="mb-5" data-testid="lead-inline">
    <Card>
      <TintCardTitle
        icon={Flag}
        title="Lo que más cambia"
        aside={<InfoTip label="Cómo funciona">Cada cambio se guarda al momento, sin abrir el panel. Si otra persona cambió la consulta mientras la veías, te mostramos el valor que quedó para que decidas. El resto de los datos se edita con Editar.</InfoTip>}
      />
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <Cell icon={<UserRound size={15} />} label="Responsable" busy={saving === "owner_id"} error={error?.field === "owner_id" ? error.message : null}>
          {canReassign ? (
            <Select value={(owner ?? values.owner_id ?? "") as string} onChange={chooseOwner} options={advisors.map((advisor) => ({ value: advisor.id, label: advisor.name }))} placeholder="Sin asignar" ariaLabel="Responsable" testId="inline:owner" />
          ) : (
            <p className="text-[14px] font-semibold">{advisorName(values.owner_id) ?? lead.owner?.name ?? "Sin asignar"}</p>
          )}
          {owner && (
            <div className="mt-2 rounded-xl bg-[color-mix(in_srgb,var(--warn)_12%,var(--surface))] p-2.5 text-[12.5px]" data-testid="inline:owner-warning">
              <p>
                {pending === 1 ? "La actividad pendiente pasa" : `Las ${pending} actividades pendientes pasan`} a <b>{advisorName(owner)}</b>.
              </p>
              <div className="mt-2 flex gap-2">
                <button type="button" onClick={() => save("owner_id", owner)} className="rounded-lg bg-accent px-2.5 py-1 font-semibold text-white hover:brightness-110" data-testid="inline:owner-confirm">
                  Cambiar responsable
                </button>
                <button type="button" onClick={() => setOwner(null)} className="rounded-lg px-2.5 py-1 font-semibold text-fg-2 hover:bg-surface">
                  Cancelar
                </button>
              </div>
            </div>
          )}
        </Cell>
        <Cell icon={<Flag size={15} />} label="Estado" busy={saving === "status"} error={error?.field === "status" ? error.message : null}>
          {canManage ? (
            <Select value={String(values.status ?? "")} onChange={(value) => value && value !== values.status && save("status", value)} options={STATUSES.map((status) => ({ value: status, label: leadStatusLabel(status) }))} ariaLabel="Estado" testId="inline:status" />
          ) : (
            <p className="text-[14px] font-semibold">{leadStatusLabel(String(values.status))}</p>
          )}
        </Cell>
        <Cell icon={<CalendarDays size={15} />} label="Fecha de viaje" busy={saving === "travel_date"} error={error?.field === "travel_date" ? error.message : null}>
          {canManage ? (
            <DateField label="Fecha de viaje" name="travel_date" hideLabel value={(values.travel_date as string | null) ?? null} onChange={(value) => value !== values.travel_date && save("travel_date", value)} disablePast placeholder="Sin fecha" />
          ) : (
            <p className="text-[14px] font-semibold">{values.travel_date ? formatDate(String(values.travel_date)) : "Sin fecha"}</p>
          )}
        </Cell>
        <Cell icon={<Users size={15} />} label="Pasajeros" busy={saving === "pax"} error={error?.field === "pax" ? error.message : null}>
          {canManage ? (
            <div className="flex items-center gap-1.5">
              <StepButton label="Uno menos" disabled={pax <= 0} onClick={() => setPax(Math.max(0, pax - 1))}>
                <Minus size={14} />
              </StepButton>
              <span className="min-w-10 text-center font-mono text-[16px] font-semibold" data-testid="inline:pax">
                {pax}
              </span>
              <StepButton label="Uno más" disabled={pax >= MAX_PAX} onClick={() => setPax(Math.min(MAX_PAX, pax + 1))}>
                <Plus size={14} />
              </StepButton>
              {paxDirty && (
                <button type="button" onClick={() => save("pax", pax)} className="ml-1 inline-flex h-8 items-center gap-1 rounded-[9px] bg-accent px-2.5 text-[12.5px] font-semibold text-white hover:brightness-110" data-testid="inline:pax-save">
                  <Check size={13} />
                  Guardar
                </button>
              )}
            </div>
          ) : (
            <p className="text-[14px] font-semibold">{Number(values.pax) > 0 ? values.pax : "Sin dato"}</p>
          )}
        </Cell>
      </div>
      {conflict && (
        <div className="mt-3 flex flex-wrap items-center gap-3 rounded-xl bg-[color-mix(in_srgb,var(--warn)_12%,var(--surface))] px-3.5 py-2.5 text-[13px]" data-testid="inline:conflict">
          <AlertTriangle size={16} className="flex-none text-warn" />
          <p className="min-w-0 flex-1">{conflict.message}</p>
          <button type="button" onClick={keepCurrent} className="rounded-lg px-2.5 py-1 font-semibold text-fg-2 hover:bg-surface">
            Dejar el valor actual
          </button>
          <button type="button" onClick={() => save(conflict.field, conflict.wanted, conflict.lockVersion)} className="inline-flex items-center gap-1 rounded-lg bg-accent px-2.5 py-1 font-semibold text-white hover:brightness-110" data-testid="inline:retry">
            <RotateCcw size={13} />
            Aplicar el mío
          </button>
        </div>
      )}
    </Card>
    </div>
  );
}

function Cell({ icon, label, busy, error, children }: { icon: ReactNode; label: string; busy: boolean; error: string | null; children: ReactNode }) {
  return (
    <div className={cn("rounded-xl border border-line-2 px-3 py-2.5 transition", busy && "opacity-60")}>
      <p className="mb-1.5 flex items-center gap-1.5 text-[12px] text-fg-3">
        {icon}
        {label}
        {busy && <span className="ml-auto text-[11.5px]">Guardando…</span>}
      </p>
      {children}
      {error && <p className="mt-1.5 text-[12px] text-bad">{error}</p>}
    </div>
  );
}

function StepButton({ label, disabled, onClick, children }: { label: string; disabled: boolean; onClick: () => void; children: ReactNode }) {
  return (
    <button type="button" aria-label={label} title={label} disabled={disabled} onClick={onClick} className="grid h-8 w-8 place-items-center rounded-[9px] border border-line text-fg-2 transition hover:text-fg disabled:opacity-40">
      {children}
    </button>
  );
}
