"use client";

import { LockKeyhole, Timer } from "lucide-react";
import { updateAgencyLockout } from "@/app/(backoffice)/admin/configuracion/actions";
import { Badge } from "@/components/ui/Badge";
import { InfoTip } from "@/components/ui/InfoTip";
import { TextField } from "@/components/ui/TextField";
import { EditSection, SectionCard } from "./Settings";

export interface AgencyLockoutOverview {
  platform: { attempts: number; minutes: number; notify: boolean };
  agency: { attempts: number | null; minutes: number | null } | null;
  effective: { attempts: number; minutes: number };
  limits: { attempts: { min: number; max: number }; minutes: { min: number; max: number } };
}

export function AgencyLockoutCard({ data, manage, index }: { data: AgencyLockoutOverview; manage: boolean; index: number }) {
  const rows = [
    { icon: LockKeyhole, label: "Intentos antes de bloquear", platform: data.platform.attempts, value: data.effective.attempts, own: data.agency?.attempts ?? null },
    { icon: Timer, label: "Minutos de bloqueo", platform: data.platform.minutes, value: data.effective.minutes, own: data.agency?.minutes ?? null },
  ];
  return (
    <SectionCard
      index={index}
      icon={LockKeyhole}
      title="Bloqueo por intentos fallidos"
      action={
        <span className="flex items-center gap-1">
          <InfoTip label="De dónde sale">
            <p>La plataforma fija el mínimo para todas las agencias. Tu agencia puede endurecerlo (menos intentos o más minutos), nunca aflojarlo. Vale para el ingreso del equipo y de los portales de tu agencia. {data.platform.notify ? "Al bloquearse, al dueño de la cuenta le llega un correo de aviso." : ""} Cada cambio queda en el historial.</p>
          </InfoTip>
          {manage && (
            <EditSection section="lockout" version={0} action={updateAgencyLockout} title="Bloqueo por intentos fallidos" description="Deja un campo vacío para usar el valor de la plataforma.">
              <TextField label="Intentos antes de bloquear" name="attempts" type="number" min={data.limits.attempts.min} max={data.limits.attempts.max} defaultValue={data.agency?.attempts ?? ""} placeholder={String(data.platform.attempts)} hint={`Entre ${data.limits.attempts.min} y ${data.limits.attempts.max}, el valor de la plataforma.`} />
              <TextField label="Minutos de bloqueo" name="minutes" type="number" min={data.limits.minutes.min} max={data.limits.minutes.max} defaultValue={data.agency?.minutes ?? ""} placeholder={String(data.platform.minutes)} hint={`Entre ${data.limits.minutes.min}, el valor de la plataforma, y ${data.limits.minutes.max} (24 horas).`} />
            </EditSection>
          )}
        </span>
      }
    >
      <ul className="grid gap-2 sm:grid-cols-2">
        {rows.map((row) => (
          <li key={row.label} data-testid={`lockout:${row.label}`} className="lift flex items-center gap-3 rounded-[12px] border border-line px-3.5 py-3">
            <span className="grid h-8 w-8 flex-none place-items-center rounded-[9px] bg-accent/10 text-accent">
              <row.icon size={16} />
            </span>
            <span className="min-w-0 flex-1">
              <span className="block text-[12px] text-fg-3">{row.label}</span>
              <b className="block text-[15px] font-semibold">{row.value}</b>
            </span>
            <Badge tone={row.own !== null && row.own !== row.platform ? "accent" : "mute"} dot={false}>
              {row.own !== null && row.own !== row.platform ? "Más estricto" : "De la plataforma"}
            </Badge>
          </li>
        ))}
      </ul>
    </SectionCard>
  );
}
