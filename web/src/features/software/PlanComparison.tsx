"use client";

import { Check, Plus } from "lucide-react";
import { useState, type ReactNode } from "react";
import { InfoTip } from "@/components/ui/InfoTip";
import { PLAN_LIMITS, limitValue } from "@/features/platform/planLimits";
import { cn } from "@/lib/cn";
import { formatMoney } from "@/lib/format";
import type { PlanFeatureRow, PlansCatalog, PublicPlan } from "@/lib/software";

interface Line {
  key: string;
  label: string;
  hint?: string;
  cell: (plan: PublicPlan) => ReactNode;
}

interface Group {
  title: string;
  lines: Line[];
}

const UNITS: Record<string, string> = { usuario: "por usuario", paquete: "por paquete", dominio: "por dominio" };

function Yes() {
  return (
    <>
      <Check aria-hidden size={18} strokeWidth={2.5} className="text-ok" />
      <span className="sr-only">Incluido</span>
    </>
  );
}

function No() {
  return <span className="text-fg-3">No</span>;
}

function featureCell(feature: PlanFeatureRow, plan: PublicPlan, catalog: PlansCatalog): ReactNode {
  const value = feature.values[plan.code];
  const offer = feature.addon ? catalog.addons.find((addon) => addon.code === feature.addon)?.plans[plan.code] : undefined;
  const extra = offer?.status === "available" && offer.price !== null ? formatMoney(offer.price, catalog.currency) : null;
  if (value === "incluido" || (!value && offer?.status === "included")) return <Yes />;
  if (value) return <>{value.charAt(0).toUpperCase() + value.slice(1)}{extra && <span className="block text-[14px] text-fg-3">Completo, + {extra} al mes</span>}</>;
  return extra ? <span className="text-fg-2">+ {extra} al mes</span> : <No />;
}

function buildGroups(catalog: PlansCatalog): Group[] {
  return [
    {
      title: "Límites de uso",
      lines: PLAN_LIMITS.map((info) => ({
        key: info.metric,
        label: info.label,
        hint: info.hint,
        cell: (plan: PublicPlan) => {
          const value = limitValue(plan, info);
          return value.unlimited ? "Sin límite" : value.none ? <No /> : value.text;
        },
      })),
    },
    ...catalog.features.map((group) => ({
      title: group.group,
      lines: group.items.map((feature) => ({ key: feature.key, label: feature.label, hint: feature.kind === "limit" ? "Incluido con un límite de uso según el plan." : undefined, cell: (plan: PublicPlan) => featureCell(feature, plan, catalog) })),
    })),
    ...catalog.rules.map((group) => ({
      title: `Reglas de reserva: ${group.group.toLowerCase()}`,
      lines: group.rules.map((rule) => ({ key: rule.code, label: rule.name, hint: rule.description, cell: (plan: PublicPlan) => (rule.rank <= plan.rank ? <Yes /> : <No />) })),
    })),
    {
      title: "Adicionales",
      lines: catalog.addons.map((addon) => ({
        key: addon.code,
        label: addon.label,
        cell: (plan: PublicPlan) => {
          const offer = addon.plans[plan.code];
          if (!offer || offer.status === "unavailable") return <No />;
          if (offer.status === "included") return <Yes />;
          return offer.price === null ? "A consultar" : <>{formatMoney(offer.price, catalog.currency)}<span className="block text-[14px] text-fg-3">al mes {UNITS[addon.unit ?? ""] ?? ""}</span></>;
        },
      })),
    },
    {
      title: "Acompañamiento",
      lines: [
        { key: "support", label: "Soporte", cell: (plan: PublicPlan) => plan.support_level ?? "Estándar" },
        { key: "trial", label: "Prueba gratuita", cell: (plan: PublicPlan) => `${plan.trial_days} días` },
      ],
    },
  ].filter((group) => group.lines.length > 0);
}

export function PlanComparison({ catalog }: { catalog: PlansCatalog }) {
  const groups = buildGroups(catalog);
  const [open, setOpen] = useState<string[]>(groups.slice(0, 2).map((group) => group.title));
  const all = open.length === groups.length;
  const toggle = (title: string) => setOpen((current) => (current.includes(title) ? current.filter((item) => item !== title) : [...current, title]));

  return (
    <div>
      <button type="button" onClick={() => setOpen(all ? [] : groups.map((group) => group.title))} className="mb-3 min-h-11 text-[15px] font-semibold text-accent underline decoration-1 underline-offset-4 hover:decoration-2">
        {all ? "Cerrar todo" : "Abrir todo"}
      </button>
      <div className="relative overflow-x-auto rounded-[6px] border border-line bg-surface">
        <table className="w-full min-w-[600px] table-fixed text-left text-[15px]">
          <thead>
            <tr>
              <th scope="col" className="w-[34%] px-4 py-3.5 font-normal text-fg-3 sm:px-6">
                Función
              </th>
              {catalog.plans.map((plan) => (
                <th key={plan.code} scope="col" className="border-l border-line px-4 py-3.5 font-semibold text-title sm:px-6">
                  {plan.name}
                </th>
              ))}
            </tr>
          </thead>
          {groups.map((group) => {
            const expanded = open.includes(group.title);
            return (
              <tbody key={group.title}>
                <tr className="border-t border-line bg-bg">
                  <th colSpan={catalog.plans.length + 1} scope="colgroup" className="p-0">
                    <button type="button" onClick={() => toggle(group.title)} aria-expanded={expanded} className="flex min-h-12 w-full items-center justify-between gap-4 px-4 text-left text-[16px] font-semibold text-title sm:px-6">
                      <span>
                        {group.title} <span className="ml-1 text-[14px] font-normal text-fg-3">{group.lines.length}</span>
                      </span>
                      <Plus aria-hidden size={18} className={cn("flex-none text-fg-3 transition-transform", expanded && "rotate-45")} />
                    </button>
                  </th>
                </tr>
                {expanded &&
                  group.lines.map((line) => (
                    <tr key={line.key} className="border-t border-line">
                      <th scope="row" className="px-4 py-2.5 font-normal text-fg-2 sm:px-6">
                        <span className="inline-flex items-center gap-1.5">
                          {line.label}
                          {line.hint && <InfoTip label="Qué significa">{line.hint}</InfoTip>}
                        </span>
                      </th>
                      {catalog.plans.map((plan) => (
                        <td key={plan.code} className="border-l border-line px-4 py-2.5 text-fg sm:px-6">
                          {line.cell(plan)}
                        </td>
                      ))}
                    </tr>
                  ))}
              </tbody>
            );
          })}
        </table>
      </div>
    </div>
  );
}
