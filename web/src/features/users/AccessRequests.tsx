"use client";

import { Check, CircleCheck, CircleX, Inbox, X } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { grantAccessRequest, rejectAccessRequest, type UserActionState } from "@/app/(backoffice)/admin/usuarios/actions";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import type { Column, FilterConfig, MetricFilter, SortOption } from "@/components/table/types";
import { Avatar } from "@/components/ui/Avatar";
import { Badge } from "@/components/ui/Badge";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { TextArea } from "@/components/ui/TextArea";
import { formatDateTime, plural } from "@/lib/format";
import type { AccessRequest, AccessRequestStatus } from "@/lib/users";
import { screenLabel } from "./AccessMap";

const initial: UserActionState = { message: null, done: false };

const TONE: Record<AccessRequestStatus, "warn" | "ok" | "bad"> = { pendiente: "warn", atendida: "ok", rechazada: "bad" };

function GrantFields({ item }: { item: AccessRequest }) {
  const [role, setRole] = useState("");
  const chosen = item.roles.find((option) => option.code === role);
  return (
    <>
      <input type="hidden" name="id" value={item.id} />
      {item.has_access ? (
        <p className="rounded-[12px] bg-[color-mix(in_srgb,var(--ok)_10%,transparent)] px-3.5 py-3 text-[13px]">{item.user.name} ya puede abrir esta pantalla. Al atenderla, la solicitud se cierra y le llega el aviso.</p>
      ) : (
        <>
          <SelectField
            label="Nuevo rol"
            name="role"
            value={role}
            onChange={setRole}
            placeholder="Elige un rol que incluya la pantalla"
            options={item.roles.map((option) => ({ value: option.code, label: option.name }))}
            hint={chosen ? `Con este rol verá ${plural(chosen.screens, "pantalla", "pantallas")}. Reemplaza a su rol actual: ${item.user.role ?? "sin rol"}.` : "Van del que abre menos pantallas al que abre más."}
          />
          <p className="text-[12.5px] text-fg-3">
            Si prefieres que todo su rol actual tenga este acceso, ajústalo en{" "}
            <Link href="/admin/roles" className="font-semibold text-accent hover:underline">
              Roles y permisos
            </Link>{" "}
            y vuelve para atender la solicitud.
          </p>
        </>
      )}
      <TextArea label="Mensaje (opcional)" name="note" rows={2} maxLength={300} placeholder="Por ejemplo: revisa solo los cobros de tu sede." />
    </>
  );
}

function Decisions({ item, viewerCode }: { item: AccessRequest; viewerCode: string }) {
  if (item.status !== "pendiente" || item.user.code === viewerCode) return null;
  const screen = screenLabel(item.path);
  return (
    <RowActions>
      <PanelAction<UserActionState> label="Atender" icon={<Check size={15} />} variant="ghost" size="sm" formId={`access-grant-${item.id}`} trigger={(open) => <RowIcon tone="edit" label="Dar acceso" icon={<Check size={15} />} onClick={open} />} title={`Dar acceso a ${screen}`} description={`${item.user.name} · ${item.user.role ?? "Sin rol"}. Al cambiar de rol se cierran sus sesiones abiertas.`} submitLabel="Dar acceso y avisar" action={grantAccessRequest} initial={initial}>
        {() => <GrantFields item={item} />}
      </PanelAction>
      <PanelAction<UserActionState> label="Rechazar" icon={<X size={15} />} variant="ghost" size="sm" formId={`access-reject-${item.id}`} trigger={(open) => <RowIcon tone="delete" label="Rechazar" icon={<X size={15} />} onClick={open} />} title="Rechazar solicitud" description={`${item.user.name} pidió acceso a ${screen}. Recibe el motivo en su campana y puede volver a pedirlo.`} submitLabel="Rechazar y avisar" action={rejectAccessRequest} initial={initial}>
        {() => (
          <>
            <input type="hidden" name="id" value={item.id} />
            <TextArea label="Motivo" name="reason" rows={3} required minLength={5} maxLength={300} placeholder="Por ejemplo: los cobros los gestiona solo Finanzas." />
          </>
        )}
      </PanelAction>
    </RowActions>
  );
}

export function AccessRequests({ requests, viewerCode }: { requests: AccessRequest[]; viewerCode: string }) {
  const columns: Column<AccessRequest>[] = [
    {
      id: "user",
      header: "Quién lo pide",
      mobile: "title",
      cell: (item) => (
        <div className="flex min-w-0 items-center gap-3">
          <Avatar name={item.user.name} size="sm" />
          <div className="min-w-0">
            <Link href={`/admin/usuarios/${item.user.code}`} className="block truncate text-[13.5px] font-semibold hover:text-accent">
              {item.user.name}
            </Link>
            <span className="block truncate text-xs text-fg-3">{item.user.role ?? item.user.email}</span>
          </div>
        </div>
      ),
    },
    {
      id: "screen",
      header: "Pantalla",
      cell: (item) => (
        <div className="min-w-0">
          <p className="text-[13.5px] font-semibold">{screenLabel(item.path)}</p>
          <p className="truncate text-xs text-fg-3">{item.path}</p>
        </div>
      ),
    },
    { id: "requested", header: "Pedida", wideOnly: true, cell: (item) => <span className="text-[12.5px] text-fg-3">{formatDateTime(item.requested_at)}</span> },
    {
      id: "status",
      header: "Estado",
      cell: (item) => (
        <span className="flex flex-col items-start gap-1" title={item.note ?? undefined}>
          <Badge tone={TONE[item.status]}>{item.status_label}</Badge>
          {item.resolved_by && <span className="text-[11.5px] text-fg-3">Por {item.resolved_by}</span>}
          {item.note && <span className="max-w-[260px] truncate text-[11.5px] text-fg-3">{item.note}</span>}
        </span>
      ),
    },
    { id: "actions", header: "", align: "right", mobile: "detail", cell: (item) => <Decisions item={item} viewerCode={viewerCode} /> },
  ];
  const metrics: MetricFilter<AccessRequest>[] = [
    { id: "pending", label: "Por atender", icon: <Inbox size={19} />, matches: (item) => item.status === "pendiente", info: <p>Solicitudes enviadas desde el botón «Solicitar acceso» de una pantalla bloqueada y todavía sin respuesta.</p> },
    { id: "granted", label: "Atendidas", icon: <CircleCheck size={19} />, matches: (item) => item.status === "atendida", info: <p>Solicitudes en las que la persona ya recibió el acceso.</p> },
    { id: "rejected", label: "Rechazadas", icon: <CircleX size={19} />, matches: (item) => item.status === "rechazada", info: <p>Solicitudes rechazadas; la persona recibió el motivo.</p> },
  ];
  const filters: FilterConfig<AccessRequest>[] = [{ id: "screen", label: "Pantalla", options: [...new Map(requests.map((item) => [item.path, screenLabel(item.path)])).entries()].map(([value, label]) => ({ value, label })), value: (item) => item.path }];
  const sorts: SortOption<AccessRequest>[] = [{ id: "requested", label: "Fecha del pedido", type: "date", value: (item) => item.requested_at }];
  return <DataTable screen="solicitudes-de-acceso" rows={requests} columns={columns} getKey={(item) => item.id} entityLabel="solicitudes" searchText={(item) => `${item.user.name} ${item.user.email} ${screenLabel(item.path)} ${item.path}`} searchPlaceholder="Buscar por persona o pantalla" metrics={metrics} filters={filters} sorts={sorts} emptyTitle="Nadie ha pedido acceso todavía" />;
}
