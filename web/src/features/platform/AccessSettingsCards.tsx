"use client";

import { LockKeyhole, MailCheck, MailWarning, Timer } from "lucide-react";
import { saveLoginLockout, saveMailSender } from "@/app/plataforma/(consola)/configuracion/acceso-actions";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { InfoTip } from "@/components/ui/InfoTip";
import { TextField } from "@/components/ui/TextField";
import { ToggleField } from "@/features/admin/AdminParts";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import { cn } from "@/lib/cn";
import type { LoginLockoutOverview, MailSenderOverview } from "@/lib/platform";

export function MailSenderCard({ data, index }: { data: MailSenderOverview; index: number }) {
  return (
    <SectionCard
      index={index}
      icon={MailCheck}
      title="Nombre del remitente"
      updated={data.updated_at}
      action={
        <span className="flex items-center gap-1">
          <InfoTip>
            <p>Aplica a los correos de las agencias que aún no conectan su propio correo y salen por la cuenta de la plataforma. La dirección sigue siendo la de la plataforma y las respuestas llegan a la agencia (Reply-To). Lo recomendado es mostrar el nombre de la agencia. Cada cambio queda en la auditoría.</p>
          </InfoTip>
          <EditSection section="mail_sender" version={0} action={saveMailSender} title="Nombre del remitente" description="Cómo ve el cliente el remitente cuando el correo de una agencia sale por la cuenta de la plataforma.">
            <ChoiceGroup label="Nombre que se muestra" name="mode" options={data.modes.map((mode) => ({ value: mode.value, label: mode.label }))} defaultValue={data.mode} />
          </EditSection>
        </span>
      }
    >
      <ul className="grid gap-2 sm:grid-cols-2">
        {data.modes.map((mode) => (
          <li key={mode.value} data-testid={`mail-sender:${mode.value}`} className={cn("rounded-[12px] border px-3.5 py-3 transition-colors", mode.value === data.mode ? "border-accent bg-accent/[0.06]" : "border-line text-fg-3")}>
            <span className="block text-[12px] font-medium">{mode.label}</span>
            <span className="mt-1 block truncate text-[12.5px]"><span className="text-fg-3">Ejemplo: </span><span className="font-mono">{mode.example}</span></span>
          </li>
        ))}
      </ul>
    </SectionCard>
  );
}

export function LoginLockoutCard({ data, index }: { data: LoginLockoutOverview; index: number }) {
  const tiles = [
    { icon: LockKeyhole, label: "Intentos antes de bloquear", value: String(data.attempts) },
    { icon: Timer, label: "Minutos de bloqueo", value: String(data.minutes) },
    { icon: MailWarning, label: "Aviso por correo", value: data.notify ? "Activado" : "Apagado" },
  ];
  return (
    <SectionCard
      index={index}
      icon={LockKeyhole}
      title="Bloqueo por intentos fallidos"
      updated={data.updated_at}
      action={
        <span className="flex items-center gap-1">
          <InfoTip>
            <p>Vale para el ingreso de las agencias, los portales y esta consola. Cada agencia puede endurecerlo en su Configuración › Seguridad (menos intentos o más minutos), nunca aflojarlo. {data.configured ? "" : "Hoy rigen los valores del servidor."} Cada cambio queda en la auditoría.</p>
          </InfoTip>
          <EditSection section="login_lockout" version={0} action={saveLoginLockout} title="Bloqueo por intentos fallidos" description="Tras esa cantidad de contraseñas o códigos errados, la cuenta queda bloqueada los minutos indicados.">
            <TextField label="Intentos antes de bloquear" name="attempts" type="number" min={data.limits.attempts[0]} max={data.limits.attempts[1]} required defaultValue={data.attempts} hint={`Entre ${data.limits.attempts[0]} y ${data.limits.attempts[1]}.`} />
            <TextField label="Minutos de bloqueo" name="minutes" type="number" min={data.limits.minutes[0]} max={data.limits.minutes[1]} required defaultValue={data.minutes} hint={`Entre ${data.limits.minutes[0]} y ${data.limits.minutes[1]} (24 horas).`} />
            <ToggleField label="Avisar por correo al bloquearse" name="notify" defaultChecked={data.notify} hint="Le llega al dueño de la cuenta para que sepa que alguien intentó entrar. Recomendado." />
          </EditSection>
        </span>
      }
    >
      <ul className="grid gap-2 sm:grid-cols-3">
        {tiles.map((tile) => (
          <li key={tile.label} className="lift flex items-center gap-3 rounded-[12px] border border-line px-3.5 py-3">
            <span className="grid h-8 w-8 flex-none place-items-center rounded-[9px] bg-accent/10 text-accent">
              <tile.icon size={16} />
            </span>
            <span className="min-w-0">
              <span className="block text-[12px] text-fg-3">{tile.label}</span>
              <b className="block text-[15px] font-semibold">{tile.value}</b>
            </span>
          </li>
        ))}
      </ul>
    </SectionCard>
  );
}
