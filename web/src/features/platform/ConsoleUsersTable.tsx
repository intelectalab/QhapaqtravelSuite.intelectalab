"use client";

import { ProductText } from "@/components/shell/BrandMark";
import { Activity, Ban, Building2, CirclePause, CirclePlay, Crown, Inbox, KeyRound, MailCheck, MessagesSquare, Newspaper, Pencil, ReceiptText, Send, ShieldCheck, ShieldOff, Ticket, UserCheck, UserPlus, UserX } from "lucide-react";
import { useState, type ReactNode } from "react";
import { inviteConsoleUser, resendConsoleInvitation, resetConsoleMfa, setConsoleUserStatus, updateConsoleUser } from "@/app/plataforma/(consola)/usuarios/actions";
import { DataTable } from "@/components/table/DataTable";
import { RowActions } from "@/components/table/RowActions";
import type { Column, FilterConfig, MetricFilter, SortOption } from "@/components/table/types";
import { Badge } from "@/components/ui/Badge";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { formatDate, formatDateTime } from "@/lib/format";
import type { ConsoleRole, ConsoleUser, ConsoleUsersOverview } from "@/lib/platform";
import { ConsoleAction } from "./ConsoleAction";

type RoleOption = ConsoleUsersOverview["roles"][number];

const ROLE_SCOPE: Record<ConsoleRole, { icon: ReactNode; label: string }[]> = {
  super_admin: [{ icon: <Crown size={15} />, label: "Toda la consola: agencias, planes, facturación, integraciones, configuración y usuarios" }],
  contenidos: [
    { icon: <Newspaper size={15} />, label: "Módulo Blog: artículos de {producto} y de Rutas Libres" },
    { icon: <MessagesSquare size={15} />, label: "Comentarios del blog de la landing" },
  ],
  soporte: [
    { icon: <Building2 size={15} />, label: "Agencias en modo consulta: ficha, uso y salud de cada una" },
    { icon: <Inbox size={15} />, label: "Solicitudes de demo: atenderlas, convertirlas y descartarlas" },
    { icon: <Activity size={15} />, label: "Monitoreo de integraciones: tareas, colas, salud y errores" },
    { icon: <Ban size={15} />, label: "Sin facturación, cobranza ni cambios de planes" },
  ],
  facturacion: [
    { icon: <ReceiptText size={15} />, label: "Facturación: facturas, cobranza, pruebas, cupones y uso" },
    { icon: <Ticket size={15} />, label: "Planes y funcionalidades en modo consulta" },
    { icon: <Ban size={15} />, label: "Sin alta, edición ni suspensión de agencias" },
  ],
};

const STATUS: Record<ConsoleUser["status"], { label: string; tone: "ok" | "warn" | "mute" }> = {
  activo: { label: "Activo", tone: "ok" },
  invitado: { label: "Invitado", tone: "warn" },
  inactivo: { label: "Desactivado", tone: "mute" },
};

const initials = (name: string) => name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]?.toUpperCase()).join("");

function RoleScope({ role }: { role: ConsoleRole }) {
  return (
    <ul className="flex flex-col gap-2 rounded-tile border border-line bg-surface-2/60 p-3.5 text-[13px] text-fg-2">
      {ROLE_SCOPE[role].map((item) => (
        <li key={item.label} className="flex items-start gap-2.5">
          <span className="mt-0.5 text-accent">{item.icon}</span>
          <ProductText text={item.label} />
        </li>
      ))}
    </ul>
  );
}

function RolePicker({ roles, defaultValue }: { roles: RoleOption[]; defaultValue: ConsoleRole }) {
  const [role, setRole] = useState<ConsoleRole>(defaultValue);
  return (
    <div className="flex flex-col gap-2.5">
      <ChoiceGroup label="Rol" name="role" options={roles.map((option) => ({ value: option.code, label: option.label }))} defaultValue={defaultValue} onChange={(value) => setRole(value as ConsoleRole)} />
      <RoleScope role={role} />
    </div>
  );
}

function CodeExemptionField({ defaultValue }: { defaultValue: boolean }) {
  const [exempt, setExempt] = useState(defaultValue);
  return (
    <SwitchField
      label="Entrar sin código"
      name="mfa_exempt"
      checked={exempt}
      onCheckedChange={setExempt}
      hint={exempt ? "Entra solo con su correo y contraseña. Apágalo cuando quieras que vuelva a pedirle el código de su aplicación de autenticación." : "Se le pide el código de Google Authenticator o Microsoft Authenticator al entrar, según su rol."}
    />
  );
}

export function ConsoleUserFormAction({ roles, user }: { roles: RoleOption[]; user?: ConsoleUser }) {
  return (
    <ConsoleAction
      id={user ? `console-user-${user.id}` : "console-user-new"}
      label={user ? "Editar" : "Invitar usuario"}
      icon={user ? <Pencil size={15} /> : <UserPlus size={16} />}
      rowTone={user ? "edit" : undefined}
      variant={user ? "secondary" : "primary"}
      title={user ? `Editar a ${user.name}` : "Invitar a la consola"}
      description={user ? (user.is_me ? "Puedes cambiar tu nombre. Tu rol lo cambia otro Super Admin." : "El cambio de rol rige desde la próxima pantalla que abra.") : "Le llegará un correo para crear su contraseña. El enlace vence en 72 horas."}
      submitLabel={user ? "Guardar cambios" : "Enviar invitación"}
      action={user ? updateConsoleUser : inviteConsoleUser}
      fields={user ? { id: user.id, ...(user.is_me ? { role: user.role } : {}) } : {}}
    >
      <TextField label="Nombre" name="name" required minLength={3} maxLength={150} defaultValue={user?.name ?? ""} placeholder="Nombre y apellido" />
      {!user && <TextField label="Correo" name="email" type="email" required maxLength={190} placeholder="persona@kipucontrol.com" hint="No puede ser un correo que ya entra a una agencia." />}
      {user?.is_me ? <RoleScope role={user.role} /> : <RolePicker roles={roles} defaultValue={user?.role ?? "contenidos"} />}
      <CodeExemptionField defaultValue={user?.mfa_exempt ?? false} />
    </ConsoleAction>
  );
}

function StatusAction({ user }: { user: ConsoleUser }) {
  const activate = user.status === "inactivo";
  return (
    <ConsoleAction
      id={`console-user-status-${user.id}`}
      label={activate ? "Reactivar" : "Desactivar"}
      icon={activate ? <CirclePlay size={15} /> : <CirclePause size={15} />}
      rowTone={activate ? "neutral" : "delete"}
      title={activate ? `Reactivar a ${user.name}` : `Desactivar a ${user.name}`}
      description={activate ? "Vuelve a entrar con su correo y contraseña. Si nunca activó su cuenta, queda como invitado y puedes reenviarle la invitación." : "Se cierran sus sesiones abiertas y ya no puede entrar. Lo que hizo queda en la auditoría."}
      submitLabel={activate ? "Reactivar" : "Desactivar"}
      action={setConsoleUserStatus}
      fields={{ id: user.id, active: activate ? "1" : "0" }}
    />
  );
}

function ResendAction({ user }: { user: ConsoleUser }) {
  return (
    <ConsoleAction id={`console-user-resend-${user.id}`} label="Reenviar invitación" icon={<Send size={15} />} rowTone="neutral" title={`Reenviar la invitación a ${user.name}`} description={`Le llega un enlace nuevo a ${user.email} y el anterior deja de funcionar.`} submitLabel="Reenviar" action={resendConsoleInvitation} fields={{ id: user.id }} />
  );
}

function ResetMfaAction({ user }: { user: ConsoleUser }) {
  return (
    <ConsoleAction id={`console-user-mfa-${user.id}`} label="Reiniciar código" icon={<KeyRound size={15} />} rowTone="neutral" title={`Reiniciar el código de ${user.name}`} description="Úsalo si perdió o cambió su teléfono. Se cierran sus sesiones y, en su próximo ingreso, vuelve a configurar la verificación en dos pasos." submitLabel="Reiniciar" action={resetConsoleMfa} fields={{ id: user.id }} />
  );
}

export function ConsoleUsersTable({ overview }: { overview: ConsoleUsersOverview }) {
  const columns: Column<ConsoleUser>[] = [
    {
      id: "person",
      header: "Persona",
      mobile: "title",
      cell: (user) => (
        <div className="flex items-center gap-3">
          <span className="grid h-9 w-9 flex-none place-items-center rounded-full bg-accent/12 text-[13px] font-bold text-accent">{initials(user.name)}</span>
          <span className="min-w-0">
            <b className="flex items-center gap-1.5 text-[13.5px] font-semibold">
              {user.name}
              {user.is_me && <Badge tone="info" dot={false}>Tú</Badge>}
            </b>
            <small className="block truncate text-xs text-fg-3">{user.email}</small>
          </span>
        </div>
      ),
    },
    { id: "role", header: "Rol", cell: (user) => <Badge tone={user.role === "super_admin" ? "violet" : "info"} dot={false}>{user.role_label}</Badge> },
    {
      id: "status",
      header: "Estado",
      cell: (user) => (
        <span className="flex flex-col items-start gap-0.5">
          <Badge tone={STATUS[user.status].tone}>{STATUS[user.status].label}</Badge>
          {user.status === "invitado" && <small className="text-[11.5px] text-fg-3">{user.invitation_expires_at ? `El enlace vence el ${formatDate(user.invitation_expires_at)}` : "El enlace venció"}</small>}
        </span>
      ),
    },
    {
      id: "mfa",
      header: "Código",
      wideOnly: true,
      cell: (user) => (user.mfa_exempt ? <span className="inline-flex items-center gap-1.5 text-[13px] text-warn" title="Entra solo con correo y contraseña. Para volver a pedirle el código, edítalo y apaga «Entrar sin código»."><KeyRound size={15} />Sin código</span> : user.has_mfa ? <span className="inline-flex items-center gap-1.5 text-[13px] text-ok"><ShieldCheck size={15} />Configurado</span> : <span className="inline-flex items-center gap-1.5 text-[13px] text-fg-3"><ShieldOff size={15} />Pendiente</span>),
    },
    { id: "login", header: "Último ingreso", wideOnly: true, cell: (user) => <span className="text-[12.5px] text-fg-2">{user.last_login_at ? formatDateTime(user.last_login_at) : "Nunca"}</span> },
    {
      id: "actions",
      header: "",
      mobile: "hidden",
      align: "right",
      cell: (user) => (
        <RowActions>
          <ConsoleUserFormAction roles={overview.roles} user={user} />
          {user.status === "invitado" && <ResendAction user={user} />}
          {user.status === "activo" && user.has_mfa && !user.is_me && <ResetMfaAction user={user} />}
          {!user.is_me && <StatusAction user={user} />}
        </RowActions>
      ),
    },
  ];
  const metrics: MetricFilter<ConsoleUser>[] = [
    { id: "active", label: "Activos", icon: <UserCheck size={19} />, display: String(overview.kpis.active), note: `${overview.kpis.super_admins} con rol Super Admin`, matches: (user) => user.status === "activo", info: <p>Personas que ya activaron su cuenta. La consola siempre conserva al menos un Super Admin activo.</p> },
    { id: "invited", label: "Invitados", icon: <MailCheck size={19} />, display: String(overview.kpis.invited), note: "Todavía no crean su contraseña", matches: (user) => user.status === "invitado", info: <p>Recibieron el correo pero aún no activaron su cuenta. El enlace dura 72 horas; puedes reenviarlo.</p> },
    { id: "inactive", label: "Desactivados", icon: <UserX size={19} />, display: String(overview.kpis.inactive), note: "No pueden entrar", matches: (user) => user.status === "inactivo", info: <p>Usuarios sin acceso. Se pueden reactivar y su historial sigue en la auditoría.</p> },
  ];
  const filters: FilterConfig<ConsoleUser>[] = [{ id: "role", label: "Rol", options: overview.roles.map((role) => ({ value: role.code, label: role.label })), value: (user) => user.role }];
  const sorts: SortOption<ConsoleUser>[] = [
    { id: "name", label: "Nombre", type: "text", value: (user) => user.name },
    { id: "login", label: "Último ingreso", type: "date", value: (user) => user.last_login_at },
    { id: "created", label: "Fecha de alta", type: "date", value: (user) => user.created_at },
  ];

  return <DataTable screen="plataforma-usuarios" rows={overview.users} columns={columns} getKey={(user) => user.id} entityLabel="usuarios" searchText={(user) => `${user.name} ${user.email}`} searchPlaceholder="Buscar por nombre o correo" metrics={metrics} filters={filters} sorts={sorts} />;
}
