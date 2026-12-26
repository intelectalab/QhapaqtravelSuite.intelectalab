import { formatMoney } from "@/lib/format";
import { maxSaving, trialDays, type PlansCatalog } from "@/lib/software";
import type { TokenValues } from "./site-content";

function list(items: string[]): string {
  if (items.length <= 1) return items.join("");
  return `${items.slice(0, -1).join(", ")} y ${items[items.length - 1]}`;
}

const inSentence = (label: string, index: number) => (index === 0 ? label : label.charAt(0).toLowerCase() + label.slice(1));

const positive = (value: number) => (value > 0 ? String(value) : undefined);

export function planTokens(catalog: PlansCatalog | null): TokenValues {
  const plans = catalog?.plans ?? [];
  const cheapest = plans[0];
  const unlimited = plans.find((plan) => plan.limits.users === null);
  const sellable = (catalog?.addons ?? []).filter((addon) => Object.values(addon.plans).some((offer) => offer.status === "available"));

  return {
    dias: positive(trialDays(plans)),
    precio_desde: cheapest ? formatMoney(cheapest.price_month, cheapest.currency) : undefined,
    ahorro: positive(maxSaving(plans)),
    precios_anuales: plans.length > 0 ? plans.map((plan) => `${plan.name} cuesta ${formatMoney(plan.price_year, plan.currency)} al año en lugar de ${formatMoney(plan.price_month * 12, plan.currency)}`).join("; ") : undefined,
    plan_entrada: cheapest ? `El plan de entrada, ${cheapest.name}, empieza en ${formatMoney(cheapest.price_month, cheapest.currency)} al mes.` : "",
    sin_limite: unlimited ? `${unlimited.name} no tiene límite de usuarios ni de sedes.` : "",
    adicionales: !catalog
      ? undefined
      : sellable.length > 0
        ? `${list(sellable.map((addon, index) => inSentence(addon.label, index)))}. Se suman a tu mensualidad y los activas cuando los necesites.`
        : `Todos los planes incluyen lo necesario para operar; los adicionales se cotizan aparte en ${catalog.currency}.`,
    reglas: positive(cheapest?.rules_total ?? 0),
  };
}
