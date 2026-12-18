"use client";

import { KeyRound, ShieldCheck, ShieldOff, Smartphone } from "lucide-react";
import { useState, type ReactNode } from "react";
import { Badge } from "@/components/ui/Badge";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { InfoTip } from "@/components/ui/InfoTip";
import { SwitchField } from "@/components/ui/SwitchField";
import type { AdminActionState, MfaPolicyMode, MfaRole } from "@/lib/admin";
import { cn } from "@/lib/cn";
import { EditSection, SectionCard } from "./Settings";

export const MFA_MODES: { value: MfaPolicyMode; label: string }[] = [
  { value: "obligatoria", label: "La consola, para todas" },
  { value: "agencia", label: "Cada agencia" },
];

type Editor = {
  action: (state: AdminActionState, form: FormData) => Promise<AdminActionState>;
  version: number;
  description: string;
  mode?: MfaPolicyMode;
  console?: boolean;
};

function RoleTile({ role }: { role: MfaRole }) {
  const Icon = role.required ? ShieldCheck : role.mobile ? Smartphone : KeyRound;
  const users = role.users === undefined ? null : `${role.users} ${role.users === 1 ? "usuario" : "usuarios"}`;
  return (
    <li
      data-testid={`mfa-role:${role.code}`}
      data-state={role.required ? "pide" : "no-pide"}
      title={`${role.name}: ${role.required ? "pide código al entrar" : "entra solo con correo y contraseña"}`}
      className={cn("lift flex items-center gap-2.5 rounded-xl border px-3 py-2.5 transition", role.required ? "border-[color-mix(in_srgb,var(--ok)_35%,transparent)] bg-[color-mix(in_srgb,var(--ok)_8%,var(--surface))]" : "border-line-2 bg-surface-2/50")}
    >
      <Icon size={16} className={cn("flex-none", role.required ? "text-ok" : "text-fg-3")} />
      <span className="min-w-0 flex-1">
        <span className="block truncate text-[13px] font-semibold text-fg">{role.name}</span>
        <span className="block text-[11.5px] text-fg-3">{[role.required ? "Pide código" : "Sin código", users, role.custom ? "rol propio" : null].filter(Boolean).join(" · ")}</span>
      </span>
    </li>
  );
}

function MfaEditorFields({ roles, off, mode, consoleCode }: { roles: MfaRole[]; off: boolean; mode?: MfaPolicyMode; consoleCode?: boolean }) {
  const [nobody, setNobody] = useState(off);
  const [team, setTeam] = useState(consoleCode ?? true);
  const [chosen, setChosen] = useState<Record<string, boolean>>(Object.fromEntries(roles.map((role) => [role.code, role.required])));
  return (
    <div className="flex flex-col gap-4">
      {consoleCode !== undefined && (
        <div className="rounded-xl bg-surface-2 p-3">
          <SwitchField label="Pedir código al equipo de la consola" name="console" checked={team} onCheckedChange={setTeam} testId="field:mfa-console" hint="Soporte, Facturación y Contenidos. Apagado, entran solo con correo y contraseña. El Super Admin siempre entra con código." />
        </div>
      )}
      <div className="rounded-xl bg-surface-2 p-3">
        <SwitchField label="No pedir código a nadie" name="off" checked={nobody} onCheckedChange={setNobody} testId="field:mfa-off" hint="Todos entran solo con correo y contraseña, incluso quien ya configuró su aplicación de autenticación. No se borra nada: al volver a encenderlo, cada uno usa el mismo código." />
      </div>
      {mode && <ChoiceGroup label="Quién decide los roles" name="mode" options={MFA_MODES} defaultValue={mode} hint="Con «Cada agencia», el administrador de cada una elige sus roles en Configuración. Esta lista es su punto de partida." />}
      <fieldset className={cn("flex flex-col gap-3", nobody && "pointer-events-none")} aria-disabled={nobody}>
        <legend className="mb-1 text-[13px] font-semibold text-fg">Roles que piden código al entrar</legend>
        <div className="rounded-xl border border-line-2 p-3">
          <SwitchField label="Todos los roles" name="all_roles" checked={!nobody && roles.every((role) => chosen[role.code])} disabled={nobody} onCheckedChange={(checked) => setChosen(Object.fromEntries(roles.map((role) => [role.code, checked])))} testId="field:mfa-all-roles" hint="Enciende o apaga de una vez todos los roles de abajo. Encendido, todo el personal entra con código." />
        </div>
        {roles.map((role) => (
          <SwitchField key={role.code} label={role.name} name={`role_${role.code}`} checked={!nobody && Boolean(chosen[role.code])} disabled={nobody} onCheckedChange={(checked) => setChosen((current) => ({ ...current, [role.code]: checked }))} testId={`field:mfa-role-${role.code}`} hint={role.mobile ? "App de guías y conductores" : role.custom ? "Rol propio de la agencia" : undefined} />
        ))}
      </fieldset>
    </div>
  );
}

export function MfaRolesCard({ index, roles, off, updated, info, notice, editor }: { index: number; roles: MfaRole[]; off: boolean; updated?: string | null; info: ReactNode; notice?: ReactNode; editor?: Editor }) {
  const asking = roles.filter((role) => role.required).length;
  return (
    <SectionCard
      index={index}
      icon={ShieldCheck}
      title="Verificación en dos pasos"
      updated={updated}
      action={
        <span className="flex items-center gap-1">
          <InfoTip label="De dónde sale">{info}</InfoTip>
          {editor && (
            <EditSection section="mfa" version={editor.version} title="Verificación en dos pasos" description={editor.description} action={editor.action}>
              <MfaEditorFields roles={roles} off={off} mode={editor.mode} consoleCode={editor.console} />
            </EditSection>
          )}
        </span>
      }
    >
      {notice && <div className="mb-3 rounded-[12px] bg-surface-2 px-3 py-2 text-[12.5px] text-fg-2">{notice}</div>}
      {off ? (
        <div data-testid="mfa-off" className="flex items-center gap-3 rounded-xl border border-dashed border-line px-4 py-4">
          <ShieldOff size={22} className="flex-none text-warn" />
          <div>
            <p className="text-[13.5px] font-semibold text-fg">No se pide código a nadie</p>
            <p className="text-[12.5px] text-fg-3">Por ahora todos entran solo con correo y contraseña.</p>
          </div>
        </div>
      ) : (
        <>
          <div className="mb-3 flex flex-wrap items-center gap-2">
            <Badge tone={asking > 0 ? "ok" : "mute"}>{asking === 0 ? "Ningún rol pide código" : `${asking} de ${roles.length} roles piden código`}</Badge>
          </div>
          <ul className="grid gap-2 sm:grid-cols-2">
            {roles.map((role) => (
              <RoleTile key={role.code} role={role} />
            ))}
          </ul>
        </>
      )}
    </SectionCard>
  );
}
