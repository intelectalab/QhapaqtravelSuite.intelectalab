"use client";

import { Check } from "lucide-react";
import { useState, type ReactNode } from "react";
import { Button } from "@/components/ui/Button";
import { KEY_LIMITS, limitValue } from "@/features/platform/planLimits";
import { cn } from "@/lib/cn";
import { formatMoney } from "@/lib/format";
import Link from "next/link";
import { signupHref } from "@/lib/landing";
import { contactHref, maxSaving, monthlyPrice, type BillingCycle, type PlanFeatureRow, type PlansCatalog, type PublicPlan } from "@/lib/software";

const FEATURES: [key: string, label: string][] = [
  ["module.crm", "Consultas y clientes"],
  ["module.quotes", "Cotizaciones"],
  ["module.reservations", "Reservas y pasajeros"],
  ["module.finance_basic", "Cobros y pagos"],
  ["module.operations", "Guías, movilidad y órdenes"],
  ["module.vouchers", "Vouchers y habitaciones"],
  ["module.profitability", "Ganancias y comisiones"],
  ["module.b2b", "Venta a agencias aliadas"],
  ["module.cms", "Página web de tu agencia"],
  ["module.mobile_apps", "Apps para guías y pasajeros"],
];

const LIMITS = KEY_LIMITS.filter((limit) => limit.metric !== "storage_gb");

const CYCLES: { value: BillingCycle; label: string }[] = [
  { value: "month", label: "Pago mensual" },
  { value: "year", label: "Pago anual" },
];

function featureValue(feature: PlanFeatureRow, plan: PublicPlan, catalog: PlansCatalog): ReactNode {
  const value = feature.values[plan.code];
  if (value && value !== "true" && value !== "1" && value.toLowerCase() !== "sí" && value.toLowerCase() !== "incluido") return value.charAt(0).toUpperCase() + value.slice(1);
  if (value) {
    return (
      <span className="inline-flex items-center gap-1.5">
        <Check aria-hidden size={18} strokeWidth={2.5} className="text-ok" />
        Sí
      </span>
    );
  }
  const addon = feature.addon ? catalog.addons.find((item) => item.code === feature.addon)?.plans[plan.code] : undefined;
  return <span className="text-fg-3">{addon?.status === "available" ? (addon.price ? `+ ${formatMoney(addon.price, plan.currency)} al mes` : "Adicional") : "No"}</span>;
}

function PlanPrice({ plan, cycle }: { plan: PublicPlan; cycle: BillingCycle }) {
  return (
    <>
      <span className="site-display mt-1 block whitespace-nowrap text-[24px] font-semibold leading-tight text-fg">{formatMoney(monthlyPrice(plan, cycle), plan.currency)}</span>
      <span className="mt-0.5 block text-[14px] font-normal text-fg-3">{cycle === "year" ? `al mes + IGV, ${formatMoney(plan.price_year, plan.currency)} al año` : "al mes + IGV"}</span>
    </>
  );
}

function PlanAction({ plan, main, cycle, direct }: { plan: PublicPlan; main: boolean; cycle: BillingCycle; direct: boolean }) {
  const link = "inline-block py-1.5 text-[15px] text-accent underline decoration-1 underline-offset-4 hover:decoration-2";
  return (
    <>
    <Button href={signupHref(plan, plan.rank >= 3 ? "month" : "trial")} variant={main ? "primary" : "secondary"} className={cn("h-11 w-full rounded-[6px]! text-[15px]", !main && "border-fg-3/50!")}>
      {plan.rank >= 3 ? "Hablar con ventas" : `Probar ${plan.trial_days} días gratis`}
    </Button>
    {direct && (
      <p className="mt-2 grid justify-items-center font-normal">
        {plan.rank < 3 && (
          <Link href={signupHref(plan, cycle)} className={link}>
            Contratar {cycle === "year" ? "anual" : "mensual"}
          </Link>
        )}
        <Link href={contactHref("demo", plan.code, cycle)} className={link}>
          Solicitar demo
        </Link>
      </p>
    )}
    </>
  );
}

export function PlanTable({ catalog, initialCycle = "month", direct = false }: { catalog: PlansCatalog; initialCycle?: BillingCycle; direct?: boolean }) {
  const [cycle, setCycle] = useState<BillingCycle>(initialCycle);
  const [code, setCode] = useState(catalog.plans[0]?.code);
  const rows = catalog.features.flatMap((group) => group.items);
  const features = FEATURES.flatMap(([key, label]) => {
    const row = rows.find((item) => item.key === key);
    return row ? [{ row, label }] : [];
  });
  const selected = catalog.plans.find((plan) => plan.code === code) ?? catalog.plans[0];
  const saving = maxSaving(catalog.plans);
  const lines = [
    ...LIMITS.map((limit) => ({
      key: limit.metric as string,
      label: limit.label,
      cell: (plan: PublicPlan): ReactNode => {
        const value = limitValue(plan, limit);
        return value.unlimited ? "Sin límite" : value.text;
      },
    })),
    ...features.map(({ row, label }) => ({ key: row.key, label, cell: (plan: PublicPlan) => featureValue(row, plan, catalog) })),
  ];

  if (!selected) return null;

  return (
    <div>
      <fieldset className="flex flex-wrap items-center gap-x-6 gap-y-2 text-[15px]">
        <legend className="sr-only">Forma de pago</legend>
        {CYCLES.map((option) => (
          <label key={option.value} className="flex min-h-11 cursor-pointer items-center gap-2.5 text-fg">
            <input type="radio" name="ciclo-portada" value={option.value} checked={cycle === option.value} onChange={() => setCycle(option.value)} className="h-5 w-5 accent-[var(--action)]" />
            {option.label}
            {option.value === "year" && saving > 0 && <span className="font-semibold text-ok">ahorras hasta {saving} %</span>}
          </label>
        ))}
      </fieldset>

      <div className="mt-4 overflow-hidden rounded-[6px] border border-line bg-surface max-md:hidden">
      <table className="hidden w-full table-fixed text-left text-[15px] md:table">
        <thead>
          <tr className="bg-bg align-top">
            <td className="w-[31%]" />
            {catalog.plans.map((plan) => (
              <th key={plan.code} scope="col" className="border-l border-line px-6 py-5">
                <span className="block text-[17px] font-semibold text-title">{plan.name}</span>
                <PlanPrice plan={plan} cycle={cycle} />
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {lines.map((line) => (
            <tr key={line.key} className="border-t border-line">
              <th scope="row" className="px-6 py-2.5 font-normal text-fg-2">
                {line.label}
              </th>
              {catalog.plans.map((plan) => (
                <td key={plan.code} className="border-l border-line px-6 py-2.5 text-fg">
                  {line.cell(plan)}
                </td>
              ))}
            </tr>
          ))}
          <tr className="border-t border-line">
            <td />
            {catalog.plans.map((plan) => (
              <td key={plan.code} className="border-l border-line px-6 py-5 align-top">
                <PlanAction plan={plan} main={plan.rank === 1} cycle={cycle} direct={direct} />
              </td>
            ))}
          </tr>
        </tbody>
      </table>
      </div>

      <div className="mt-6 md:hidden">
        <div role="group" aria-label="Elige un plan" className="flex border-b border-line">
          {catalog.plans.map((plan) => (
            <button key={plan.code} type="button" aria-pressed={plan.code === selected.code} onClick={() => setCode(plan.code)} className={cn("-mb-px min-h-12 flex-1 border-b-[3px] px-1 text-[16px]", plan.code === selected.code ? "border-t1 font-semibold text-title" : "border-transparent text-fg-2")}>
              {plan.name}
            </button>
          ))}
        </div>
        <div className="py-6">
          <PlanPrice plan={selected} cycle={cycle} />
        </div>
        <PlanAction plan={selected} main cycle={cycle} direct={direct} />
        <dl className="mt-6 text-[16px]">
          {lines.map((line) => (
            <div key={line.key} className="flex justify-between gap-6 border-t border-line py-3">
              <dt className="text-fg-2">{line.label}</dt>
              <dd className="flex-none text-right text-fg">{line.cell(selected)}</dd>
            </div>
          ))}
        </dl>
      </div>
    </div>
  );
}
