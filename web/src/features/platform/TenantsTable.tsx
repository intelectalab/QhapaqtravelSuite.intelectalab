"use client";

import { CircleCheck, CirclePause, Database, Hourglass, TrendingUp } from "lucide-react";
import Link from "next/link";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import type { Column, FilterConfig, MetricFilter, SortOption } from "@/components/table/types";
import { Avatar } from "@/components/ui/Avatar";
import { Badge, StatusBadge } from "@/components/ui/Badge";
import { formatDate, formatMoney, formatNumber } from "@/lib/format";
import { formatBytes, type PlanSummary, type TenantSummary } from "@/lib/platform";
import { ManageOnly } from "./ConsoleReadOnly";
import { TenantEnterAction } from "./TenantEnterAction";
import { TenantStatusAction } from "./TenantStatusAction";

const GB = 1024 ** 3;

const tenantHref = (tenant: TenantSummary) => `/plataforma/agencias/${tenant.code}`;

const columns: Column<TenantSummary>[] = [
  {
    id: "tenant",
    header: "Agencia",
    mobile: "title",
    cell: (tenant) => (
      <div className="flex items-center gap-3">
        <Avatar name={tenant.name} />
        <div className="min-w-0">
          <Link href={tenantHref(tenant)} className="font-semibold hover:underline">
            {tenant.name}
          </Link>
          <small className="block text-xs text-fg-3">
            {tenant.code} · RUC {tenant.ruc}
          </small>
        </div>
      </div>
    ),
  },
  { id: "plan", header: "Plan", cell: (tenant) => <Badge tone="t1" dot={false}>{tenant.plan?.name ?? "Sin plan"}</Badge> },
  { id: "users", header: "Usuarios", align: "right", cell: (tenant) => <span className="font-mono text-[13px]">{tenant.users}</span> },
  { id: "modules", header: "Módulos", align: "right", wideOnly: true, cell: (tenant) => <span className="font-mono text-[13px]">{tenant.modules}</span> },
  { id: "sedes", header: "Sedes", align: "right", wideOnly: true, cell: (tenant) => <span className="font-mono text-[13px]">{tenant.sedes}</span> },
  { id: "storage", header: "Almacenamiento", align: "right", wideOnly: true, cell: (tenant) => <span className="font-mono text-[13px]">{formatBytes(tenant.storage_used_bytes)}</span> },
  { id: "mrr", header: "Ingreso mensual", align: "right", cell: (tenant) => <span className="font-mono text-[13px]">{formatMoney(tenant.mrr)}</span> },
  { id: "since", header: "Alta", wideOnly: true, cell: (tenant) => (tenant.created_at ? formatDate(tenant.created_at) : "") },
  { id: "status", header: "Estado", cell: (tenant) => (tenant.trial_ended ? <Badge tone="warn">Prueba vencida</Badge> : <StatusBadge status={tenant.status} />) },
  {
    id: "actions",
    header: "",
    mobile: "hidden",
    align: "right",
    cell: (tenant) => (
      <RowActions>
        <RowIcon tone="view" label="Ver ficha" href={tenantHref(tenant)} />
        <ManageOnly>
          <RowIcon tone="edit" label="Editar" href={`${tenantHref(tenant)}?editar=1`} />
          <TenantEnterAction tenant={tenant} iconOnly />
          <TenantStatusAction tenant={tenant} iconOnly />
        </ManageOnly>
      </RowActions>
    ),
  },
];

const sorts: SortOption<TenantSummary>[] = [
  { id: "name", label: "Nombre", type: "text", value: (tenant) => tenant.name },
  { id: "mrr", label: "Ingreso mensual", type: "number", value: (tenant) => Number(tenant.mrr) },
  { id: "users", label: "Usuarios", type: "number", value: (tenant) => tenant.users },
  { id: "since", label: "Fecha de alta", type: "date", value: (tenant) => tenant.created_at },
];

const STATUS_LABEL: Record<TenantSummary["status"], string> = { activo: "Activa", prueba: "En prueba", suspendido: "Suspendida" };

const unique = (values: string[]) => [...new Set(values)].sort((a, b) => a.localeCompare(b, "es")).map((value) => ({ value, label: value }));

export function TenantsTable({ tenants, plans, initialPlan }: { tenants: TenantSummary[]; plans: PlanSummary[]; initialPlan?: string }) {
  const live = tenants.filter((tenant) => tenant.status !== "suspendido");
  const users = tenants.reduce((sum, tenant) => sum + tenant.users, 0);
  const monthly = tenants.reduce((sum, tenant) => sum + Number(tenant.mrr), 0);
  const used = tenants.reduce((sum, tenant) => sum + tenant.storage_used_bytes, 0);
  const limits = new Map(plans.map((plan) => [plan.code, plan.limits.storage_gb ?? null]));
  const contracted = live.reduce((sum, tenant) => sum + (tenant.plan ? (limits.get(tenant.plan.code) ?? 0) : 0), 0);
  const unlimited = live.some((tenant) => tenant.plan && limits.has(tenant.plan.code) && limits.get(tenant.plan.code) === null);
  const pct = contracted > 0 ? Math.min(100, Math.round((used / (contracted * GB)) * 100)) : null;
  const metrics: MetricFilter<TenantSummary>[] = [
    { id: "mrr", label: "Ingreso mensual", icon: <TrendingUp size={19} />, display: formatMoney(monthly), note: `${formatMoney(monthly * 12)} al año`, info: <p>Suma las suscripciones que se cobran (al día o con cobro pendiente) más sus complementos mensuales, sin IGV; las agencias en prueba y las suspendidas suman cero. Es la misma cifra de Inicio y Facturación.</p>, matches: (tenant) => Number(tenant.mrr) > 0 },
    { id: "active", label: "Activas", icon: <CircleCheck size={19} />, note: `${formatNumber(users)} usuarios en plataforma${tenants.length > 0 ? ` · ${formatNumber(Math.round((users / tenants.length) * 10) / 10)} por agencia` : ""}`, info: <p>Agencias con suscripción activa. La nota suma los usuarios activos de todas las agencias, sin contar los eliminados.</p>, matches: (tenant) => tenant.status === "activo" },
    { id: "trial", label: "En prueba", icon: <Hourglass size={19} />, info: <p>Agencias que usan la plataforma en su periodo de prueba, sin cobro todavía.</p>, matches: (tenant) => tenant.status === "prueba" && !tenant.trial_ended },
    { id: "suspended", label: "Suspendidas", icon: <CirclePause size={19} />, info: <p>Agencias sin acceso por falta de pago o por decisión de la plataforma.</p>, matches: (tenant) => tenant.status === "suspendido" },
    { id: "storage", label: "Almacenamiento usado", icon: <Database size={19} />, display: formatBytes(used), note: contracted > 0 ? `de ${formatNumber(contracted)} GB contratados${unlimited ? " y planes ilimitados" : ""}${pct !== null ? ` · ${pct} %` : ""}` : unlimited ? "Planes sin límite de almacenamiento" : undefined, info: <p>Lo usado sale del contador de archivos de cada agencia; lo contratado suma el límite de almacenamiento del plan de las agencias activas y en prueba.</p>, matches: (tenant) => tenant.storage_used_bytes > 0 },
  ];
  const filters: FilterConfig<TenantSummary>[] = [
    { id: "plan", label: "Plan", options: unique(tenants.map((tenant) => tenant.plan?.name ?? "Sin plan")), value: (tenant) => tenant.plan?.name ?? "Sin plan" },
    { id: "status", label: "Estado", options: Object.entries(STATUS_LABEL).map(([value, label]) => ({ value, label })), value: (tenant) => tenant.status },
  ];

  return (
    <DataTable
      screen="plataforma-agencias"
      rows={tenants}
      columns={columns}
      getKey={(tenant) => tenant.id}
      entityLabel="agencias"
      searchText={(tenant) => `${tenant.name} ${tenant.legal_name} ${tenant.ruc} ${tenant.code} ${tenant.subdomain} ${tenant.admin_email}`}
      searchPlaceholder="Buscar agencia, RUC o correo"
      metrics={metrics}
      filters={filters}
      sorts={sorts}
      initialFilters={initialPlan ? { plan: initialPlan } : undefined}
      footer={(rows) => ({
        tenant: `Total (${rows.length})`,
        users: <span className="font-mono">{rows.reduce((sum, tenant) => sum + tenant.users, 0)}</span>,
        sedes: <span className="font-mono">{rows.reduce((sum, tenant) => sum + tenant.sedes, 0)}</span>,
        storage: <span className="font-mono">{formatBytes(rows.reduce((sum, tenant) => sum + tenant.storage_used_bytes, 0))}</span>,
        mrr: <span className="font-mono">{formatMoney(rows.reduce((sum, tenant) => sum + Number(tenant.mrr), 0))}</span>,
      })}
    />
  );
}
