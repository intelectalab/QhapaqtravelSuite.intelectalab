import { BarChart3, CalendarDays, Compass, FilePlus2, Landmark, ReceiptText, Scale, Truck, UserPlus, Wallet } from "lucide-react";
import { AttentionList, Figures, type Figure } from "@/features/dashboard/AttentionList";
import { accountingAttention, executiveAttention, financeAttention, operationsAttention, salesAttention, setupAttention, type AttentionItem } from "@/features/dashboard/attention";
import { HomeBoard, type HomeBlock } from "@/features/dashboard/HomeBoard";
import { accountingBlocks, accountingFigures } from "@/features/dashboard/AccountingPanel";
import { executiveBlocks, executiveFigures } from "@/features/dashboard/ExecutivePanel";
import { financeBlocks, financeFigures } from "@/features/dashboard/FinancePanel";
import { operationsBlocks, operationsFigures } from "@/features/dashboard/OperationsPanel";
import { salesBlocks, salesFigures } from "@/features/dashboard/SalesPanel";
import type { Metadata } from "next";
import type { ReactNode } from "react";
import { Button } from "@/components/ui/Button";
import { EmptyState } from "@/components/ui/EmptyState";
import type { CanOpen } from "@/features/dashboard/DashboardBlocks";
import { FirstStepsCard } from "@/features/help/FirstStepsCard";
import { SetupChecklist } from "@/features/integrations/SetupChecklist";
import { isAllowed } from "@/lib/access";
import type { HomePanel, PanelName } from "@/lib/dashboard";
import { capitalize, formatDate } from "@/lib/format";
import { getAccess, getHomeDashboard } from "@/lib/server/dashboard";
import { getFirstSteps } from "@/lib/server/help-insights";
import { getReadiness } from "@/lib/server/integrations";
import { currentUser } from "@/lib/server/me";
import { dismissFirstSteps } from "./actions";

export const metadata: Metadata = { title: "Panel de control" };

interface PanelLook {
  name: string;
  scope: string;
  actions: { href: string; label: string; icon: ReactNode; primary?: boolean }[];
}

const LOOK: Record<PanelName, PanelLook> = {
  executive: { name: "Panel ejecutivo", scope: "Qué se vende, qué sale esta semana y qué falta cobrar.", actions: [{ href: "/reportes", label: "Reportes", icon: <BarChart3 size={16} /> }, { href: "/cotizaciones/nueva", label: "Nueva cotización", icon: <FilePlus2 size={16} />, primary: true }] },
  manager: { name: "Panel de gerencia", scope: "Lo que espera tu decisión y cómo avanza el equipo.", actions: [{ href: "/reportes", label: "Reportes", icon: <BarChart3 size={16} /> }, { href: "/cotizaciones/nueva", label: "Nueva cotización", icon: <FilePlus2 size={16} />, primary: true }] },
  sales: { name: "Panel de ventas", scope: "A quién responder, qué cotización seguir y quién está por viajar.", actions: [{ href: "/crm/leads/nuevo", label: "Nueva consulta", icon: <UserPlus size={16} /> }, { href: "/cotizaciones/nueva", label: "Nueva cotización", icon: <FilePlus2 size={16} />, primary: true }] },
  operations: { name: "Panel de operaciones", scope: "Qué sale hoy y mañana, y qué falta para que todo esté listo.", actions: [{ href: "/operaciones/calendario", label: "Calendario", icon: <CalendarDays size={16} /> }, { href: "/operaciones/asignaciones", label: "Asignaciones", icon: <Truck size={16} />, primary: true }] },
  finance: { name: "Panel de finanzas", scope: "Qué entró, qué falta cobrar y qué toca pagar.", actions: [{ href: "/finanzas/conciliacion", label: "Conciliación", icon: <Scale size={16} /> }, { href: "/finanzas/pagos", label: "Pagos", icon: <Wallet size={16} />, primary: true }] },
  accounting: { name: "Panel de contabilidad", scope: "Qué falta documentar y cómo va el cierre del mes.", actions: [{ href: "/finanzas/cobros", label: "Cobros", icon: <Landmark size={16} /> }, { href: "/finanzas/facturacion", label: "Facturación", icon: <ReceiptText size={16} />, primary: true }] },
  general: { name: "Inicio", scope: "Tu rol todavía no tiene un panel con datos.", actions: [] },
};

function greeting(): string {
  const hour = Number(new Intl.DateTimeFormat("es-PE", { hour: "numeric", hourCycle: "h23", timeZone: "America/Lima" }).format(new Date()));
  return hour < 12 ? "Buenos días" : hour < 19 ? "Buenas tardes" : "Buenas noches";
}

interface PanelContent {
  attention: AttentionItem[];
  figures: Figure[];
  blocks: HomeBlock[];
}

function contentOf(home: HomePanel, can: CanOpen): PanelContent | null {
  switch (home.panel) {
    case "executive":
    case "manager":
      return { attention: executiveAttention(home.data), figures: executiveFigures(home.data), blocks: executiveBlocks(home.data, can) };
    case "sales":
      return { attention: salesAttention(home.data), figures: salesFigures(home.data), blocks: salesBlocks(home.data, can) };
    case "operations":
      return { attention: operationsAttention(home.data), figures: operationsFigures(home.data), blocks: operationsBlocks(home.data, can) };
    case "finance":
      return { attention: financeAttention(home.data), figures: financeFigures(home.data), blocks: financeBlocks(home.data, can) };
    case "accounting":
      return { attention: accountingAttention(home.data), figures: accountingFigures(home.data), blocks: accountingBlocks(home.data, can) };
    default:
      return null;
  }
}

export default async function InicioPage() {
  const [me, home, access, readiness, firstSteps] = await Promise.all([currentUser(), getHomeDashboard(), getAccess(), getReadiness(), getFirstSteps()]);
  const can: CanOpen = (href) => isAllowed(access?.screens ?? null, href);
  const content = contentOf(home, can);
  const look = LOOK[home.panel];
  const today = home.data?.today ?? new Date().toISOString().slice(0, 10);

  return (
    <>
      <div className="mb-5 mt-6 flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 className="text-[30px] font-bold leading-[1.08] tracking-[-0.04em] sm:text-[36px]">
            {greeting()}, {me.name.split(" ")[0]}
            <span className="text-brand-ink">.</span>
          </h1>
          <p className="mt-1.5 text-[13.5px] text-fg-3">
            <b className="font-semibold text-fg-2">{look.name}</b> · {look.scope}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2.5">
          <p className="mr-2 text-right text-[13px] text-fg-3">
            <b className="mb-0.5 block font-mono text-[13px] font-semibold tracking-wide text-fg">{capitalize(formatDate(today, "long"))}</b>
            {me.tenant.name}
          </p>
          {look.actions
            .filter((action) => can(action.href))
            .map((action) => (
              <Button key={action.href} href={action.href} icon={action.icon} variant={action.primary ? "primary" : "secondary"}>
                {action.label}
              </Button>
            ))}
        </div>
      </div>
      <FirstStepsCard list={firstSteps} dismiss={dismissFirstSteps} />
      {content ? (
        <>
          <div className="grid gap-4">
            <AttentionList items={[...content.attention, ...setupAttention(readiness)]} can={can} />
            <Figures items={content.figures} can={can} />
          </div>
          <HomeBoard panel={home.panel} blocks={content.blocks} />
        </>
      ) : (
        <EmptyState icon={<Compass size={20} />} title="Aún no hay un panel para tu rol" description="Usa el menú para entrar a los módulos que tienes habilitados. Si necesitas un panel, pídeselo al administrador de la agencia." />
      )}
      <div className="mt-6">
        <SetupChecklist readiness={readiness} />
      </div>
    </>
  );
}
