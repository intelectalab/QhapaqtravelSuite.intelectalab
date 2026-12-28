"use client";

import { Check, Minus } from "lucide-react";
import Link from "next/link";
import { useMemo, useState } from "react";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { SelectField } from "@/components/ui/SelectField";
import { NAV_GROUPS, screenFor } from "@/config/navigation";
import { cn } from "@/lib/cn";
import { EXPERIENCE_LABEL, SCOPE_LABEL, type AccessMapData, type RoleScope } from "@/lib/roles";

interface Row {
  path: string;
  label: string;
  group: string;
}

const OTHER = "Otras pantallas";

const EXTERNAL = "Portales y apps externas";

function humanize(segment: string): string {
  const text = segment.replace(/[-_]/g, " ");
  return text.charAt(0).toUpperCase() + text.slice(1);
}

function rowOf(path: string): Row {
  for (const group of NAV_GROUPS) {
    const exact = group.screens.find((screen) => screen.href === path);
    if (exact) return { path, label: exact.label, group: group.label };
  }
  for (const group of NAV_GROUPS) {
    if (group.screens.some((screen) => screen.href.startsWith(`${path}/`))) return { path, label: `Todo el módulo ${group.label}`, group: group.label };
  }
  const parent = screenFor(path);
  const group = parent ? NAV_GROUPS.find((item) => item.screens.includes(parent)) : undefined;
  if (parent && group) return { path, label: `${parent.label} · ${humanize(path.slice(parent.href.length + 1).split("/")[0] ?? "")}`, group: group.label };
  return { path, label: humanize(path.split("/").filter(Boolean).join(" · ")), group: OTHER };
}

export function screenLabel(path: string): string {
  return screenFor(path)?.label ?? rowOf(path).label;
}

function rowsOf(data: AccessMapData): Row[] {
  const order = [...NAV_GROUPS.map((group) => group.label), OTHER];
  return data.screens.map((screen) => rowOf(screen.path)).sort((a, b) => order.indexOf(a.group) - order.indexOf(b.group));
}

export function AccessMap({ data }: { data: AccessMapData }) {
  const rows = useMemo(() => rowsOf(data), [data]);
  const groups = useMemo(() => Array.from(new Set(rows.map((row) => row.group))), [rows]);
  const [group, setGroup] = useState("");
  const [scope, setScope] = useState("");
  const [focus, setFocus] = useState<string | null>(null);
  const roles = data.roles.filter((role) => scope === "" || role.scope === scope);
  const visible = rows.filter((row) => group === "" || row.group === group);
  const selected = data.roles.find((role) => role.role === focus) ?? null;

  return (
    <div className="grid gap-4">
      <div className="grid gap-3 sm:grid-cols-[240px_240px_1fr] sm:items-end">
        <SelectField label="Módulo" name="group" options={[...groups, ...((data.external ?? []).length > 0 ? [EXTERNAL] : [])].map((value) => ({ value, label: value }))} value={group} placeholder="Todos los módulos" clearable onChange={setGroup} />
        <SelectField label="Tipo de rol" name="scope" options={(Object.keys(SCOPE_LABEL) as RoleScope[]).map((value) => ({ value, label: SCOPE_LABEL[value] }))} value={scope} placeholder="Todos los roles" clearable onChange={setScope} />
        <p className="flex items-center gap-3 whitespace-nowrap text-[12.5px] text-fg-3 sm:pb-2.5">
          <span className="inline-flex items-center gap-1"><Check size={13} className="text-ok" /> Ve</span>
          <span className="inline-flex items-center gap-1"><Minus size={13} /> No ve</span>
          <InfoTip label="Cómo leer el mapa">Cada columna es un rol: toca su nombre para ver el resumen por módulo. Los roles de portal o app móvil no entran al back-office.</InfoTip>
        </p>
      </div>

      {selected && (
        <Card className="animate-[rise-in_320ms_cubic-bezier(0.22,1,0.36,1)_backwards]">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <span className="text-[12px] font-semibold text-fg-3">{SCOPE_LABEL[selected.scope]}{selected.custom ? " · personalizado" : " · base"}</span>
              <h2 className="text-[17px] font-bold tracking-tight text-fg">{selected.name}</h2>
              <p className="mt-1 text-[13px] text-fg-2">
                {EXPERIENCE_LABEL[selected.experience] ?? selected.experience} · ve {selected.allowed} de {data.screens.length} pantallas del back-office
              </p>
            </div>
            <Link href={`/admin/roles?rol=${selected.role}`} className="text-[13px] font-semibold text-accent hover:underline">
              Editar permisos del rol
            </Link>
          </div>
          <ul className="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
            {groups.map((name) => {
              const own = rows.filter((row) => row.group === name);
              const allowed = own.filter((row) => selected.screens[row.path]);
              const pct = own.length ? (allowed.length / own.length) * 100 : 0;
              return (
                <li key={name} className={cn("lift rounded-tile border px-3 py-2.5", allowed.length ? "border-line" : "border-dashed border-line opacity-60")}>
                  <span className="flex items-center justify-between gap-2 text-[12.5px]">
                    <b className="truncate font-semibold">{name}</b>
                    <span className="flex-none font-mono text-[12px] text-fg-3">
                      {allowed.length}/{own.length}
                    </span>
                  </span>
                  <span className="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-surface-2">
                    <span className={cn("block h-full rounded-full", pct === 100 ? "bg-ok" : "bg-[var(--t1)]")} style={{ width: `${pct}%` }} />
                  </span>
                  <span className="mt-1.5 flex flex-wrap gap-1">
                    {own.map((row) => (
                      <span key={row.path} title={row.path} className={cn("rounded-md px-1.5 py-0.5 text-[11px]", selected.screens[row.path] ? "bg-[color-mix(in_srgb,var(--ok)_10%,transparent)] text-fg-2" : "bg-surface-2 text-fg-3 line-through decoration-fg-3/40")}>
                        {row.label}
                      </span>
                    ))}
                  </span>
                </li>
              );
            })}
          </ul>
        </Card>
      )}

      <Card padded={false} className="overflow-x-auto">
        <table className="w-full min-w-[720px] border-collapse text-[12.5px]">
          <thead>
            <tr className="border-b border-line">
              <th className="sticky left-0 z-10 bg-surface px-4 py-3 text-left font-semibold text-fg-3">Pantalla</th>
              {roles.map((role) => (
                <th key={role.role} className="px-2 py-3 text-center align-bottom">
                  <button type="button" onClick={() => setFocus(focus === role.role ? null : role.role)} className={cn("mx-auto block max-w-[96px] rounded-lg px-1.5 py-1 text-[12px] font-semibold leading-tight transition", focus === role.role ? "bg-action text-white" : "text-fg hover:bg-surface-2")}>
                    {role.name}
                  </button>
                  <span className="mt-1 block text-[11px] font-medium text-fg-3">{role.allowed}</span>
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {groups
              .filter((name) => group === "" || name === group)
              .map((name) => (
                <GroupRows key={name} name={name} rows={visible.filter((row) => row.group === name)} roles={roles} focus={focus} />
              ))}
            {(group === "" || group === EXTERNAL) && (data.external ?? []).length > 0 && <ExternalRows items={data.external ?? []} roles={roles} focus={focus} />}
          </tbody>
        </table>
      </Card>

      <RoleSummary roles={roles} total={data.screens.length} focus={focus} />
    </div>
  );
}

function ExternalRows({ items, roles, focus }: { items: NonNullable<AccessMapData["external"]>; roles: AccessMapData["roles"]; focus: string | null }) {
  return (
    <>
      <tr className="bg-surface-2">
        <td colSpan={roles.length + 1} className="sticky left-0 px-4 py-2 text-[12px] font-bold text-fg-2">
          {EXTERNAL}
        </td>
      </tr>
      {items.map((item) => (
        <tr key={item.key} className="border-b border-line-2 transition hover:bg-[color-mix(in_srgb,var(--t1)_4%,transparent)]">
          <td className="sticky left-0 z-10 bg-surface px-4 py-2 text-fg">
            {item.label}
            <span className="ml-2 font-mono text-[11px] text-fg-3">{item.path}</span>
          </td>
          {roles.map((role) => (
            <td key={role.role} className={cn("px-2 py-2 text-center", focus === role.role && "bg-[color-mix(in_srgb,var(--action)_8%,transparent)]")}>
              {role.external?.[item.key] ? <Check size={15} className="mx-auto text-ok" aria-label="Puede entrar" /> : <Minus size={14} className="mx-auto text-line" aria-label="Sin acceso" />}
            </td>
          ))}
        </tr>
      ))}
    </>
  );
}

function RoleSummary({ roles, total, focus }: { roles: AccessMapData["roles"]; total: number; focus: string | null }) {
  return (
    <Card padded={false} className="overflow-x-auto">
      <div className="flex items-center justify-between gap-3 px-4 pt-4">
        <h2 className="text-[15px] font-bold">Resumen por rol</h2>
        <InfoTip label="De dónde sale">Se calcula con los permisos actuales de cada rol y la experiencia que tiene asignada: back-office, portal o app. Cambia al editar los permisos.</InfoTip>
      </div>
      <table className="mt-3 w-full min-w-[920px] border-collapse text-[12.5px]">
        <thead>
          <tr className="border-y border-line text-left text-[12px] text-fg-3">
            <th className="px-4 py-2.5 font-semibold">Rol</th>
            <th className="px-3 py-2.5 font-semibold">Inicio</th>
            <th className="px-3 py-2.5 text-right font-semibold">Pantallas</th>
            <th className="px-3 py-2.5 font-semibold">Qué puede hacer</th>
            <th className="px-3 py-2.5 font-semibold">No puede</th>
            <th className="px-3 py-2.5 font-semibold">Alcance de datos</th>
          </tr>
        </thead>
        <tbody>
          {roles.map((role) => (
            <tr key={role.role} className={cn("border-b border-line-2 align-top transition hover:bg-surface-2", focus === role.role && "bg-[color-mix(in_srgb,var(--action)_6%,transparent)]")}>
              <td className="px-4 py-2.5">
                <Link href={`/admin/roles?rol=${role.role}`} className="font-semibold hover:text-accent">
                  {role.name}
                </Link>
                <span className="block text-[11.5px] text-fg-3">
                  {EXPERIENCE_LABEL[role.experience] ?? role.experience}
                  {role.users !== undefined ? ` · ${role.users} ${role.users === 1 ? "usuario activo" : "usuarios activos"}` : ""}
                </span>
              </td>
              <td className="px-3 py-2.5 font-mono text-[11.5px] text-fg-2">{role.home ?? "—"}</td>
              <td className="px-3 py-2.5 text-right font-mono">{role.experience === "backoffice" ? `${role.allowed} / ${total}` : "—"}</td>
              <td className="px-3 py-2.5">
                {(role.modules ?? []).length === 0 ? (
                  <span className="text-fg-3">Sin permisos asignados</span>
                ) : (
                  <span className="flex max-w-[300px] flex-wrap gap-1">
                    {(role.modules ?? []).map((item) => (
                      <span key={item.module} title={`${item.granted} de ${item.total} permisos`} className={cn("rounded-md px-1.5 py-0.5 text-[11px]", item.granted === item.total ? "bg-[color-mix(in_srgb,var(--ok)_12%,transparent)] text-fg" : "bg-surface-2 text-fg-2")}>
                        {item.module} {item.granted === item.total ? "completo" : `${item.granted}/${item.total}`}
                      </span>
                    ))}
                  </span>
                )}
              </td>
              <td className="max-w-[240px] px-3 py-2.5 text-fg-2">{(role.denied ?? []).length > 0 ? (role.denied ?? []).join(", ") : "—"}</td>
              <td className="max-w-[260px] px-3 py-2.5 text-fg-2">{role.data_scope ?? SCOPE_LABEL[role.scope]}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </Card>
  );
}

function GroupRows({ name, rows, roles, focus }: { name: string; rows: Row[]; roles: AccessMapData["roles"]; focus: string | null }) {
  return (
    <>
      <tr className="bg-surface-2">
        <td colSpan={roles.length + 1} className="sticky left-0 px-4 py-2 text-[12px] font-bold text-fg-2">
          {name}
        </td>
      </tr>
      {rows.map((row) => (
        <tr key={row.path} className="border-b border-line-2 transition hover:bg-[color-mix(in_srgb,var(--t1)_4%,transparent)]">
          <td className="sticky left-0 z-10 bg-surface px-4 py-2 text-fg">
            {row.label}
            <span className="ml-2 font-mono text-[11px] text-fg-3">{row.path}</span>
          </td>
          {roles.map((role) => (
            <td key={role.role} className={cn("px-2 py-2 text-center", focus === role.role && "bg-[color-mix(in_srgb,var(--action)_8%,transparent)]")}>
              {role.screens[row.path] ? <Check size={15} className="mx-auto text-ok" aria-label="Puede entrar" /> : <Minus size={14} className="mx-auto text-line" aria-label="Sin acceso" />}
            </td>
          ))}
        </tr>
      ))}
    </>
  );
}
