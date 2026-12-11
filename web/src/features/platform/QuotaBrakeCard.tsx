"use client";

import { ShieldAlert } from "lucide-react";
import { saveQuotaBrake } from "@/app/plataforma/(consola)/configuracion/freno-actions";
import { InfoTip } from "@/components/ui/InfoTip";
import { ToggleField } from "@/features/admin/AdminParts";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import { cn } from "@/lib/cn";

export interface QuotaBrakeExemption {
  key: string;
  label: string;
  detail: string;
  exempt: boolean;
  default: boolean;
}

export function QuotaBrakeCard({ exemptions, index }: { exemptions: QuotaBrakeExemption[]; index: number }) {
  return (
    <SectionCard
      index={index}
      icon={ShieldAlert}
      title="Freno de avisos al 100 % del plan"
      action={
        <EditSection section="quota_brake" version={0} action={saveQuotaBrake} title="Avisos que no se frenan" description="Cuando una agencia agota los correos o mensajes de WhatsApp de su plan, los avisos se detienen hasta el mes siguiente. Los que marques aquí salen igual.">
          {exemptions.map((item) => (
            <ToggleField key={item.key} label={item.label} name={`exempt_${item.key}`} defaultChecked={item.exempt} hint={`${item.detail}${item.default ? " Recomendado." : ""}`} />
          ))}
        </EditSection>
      }
    >
      <p className="mb-2 flex items-center gap-1 text-[12.5px] text-fg-3">
        Salen aunque la agencia agote su plan
        <InfoTip>
          <p>La especificación no exceptúa ningún aviso. Por defecto salen los de seguridad, las invitaciones y las solicitudes de datos personales, porque bloquearlos deja a una persona sin acceso o incumple la Ley 29733. Cada cambio queda en la auditoría.</p>
        </InfoTip>
      </p>
      <ul className="grid gap-1.5 sm:grid-cols-2">
        {exemptions.map((item) => (
          <li key={item.key} title={item.detail} data-testid={`quota-brake:${item.key}`} className="flex items-center gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
            <span className={cn("h-2 w-2 flex-none rounded-full", item.exempt ? "bg-ok" : "bg-[color-mix(in_srgb,var(--fg-3)_45%,transparent)]")} />
            <span className={cn("truncate", item.exempt ? "text-fg" : "text-fg-3")}>{item.label}</span>
          </li>
        ))}
      </ul>
    </SectionCard>
  );
}
