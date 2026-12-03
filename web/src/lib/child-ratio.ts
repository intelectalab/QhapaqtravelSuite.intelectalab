export interface ChildRatio {
  enabled: boolean;
  adults: number;
  children: number;
}

const plural = (amount: number, one: string, many: string) => `${amount} ${amount === 1 ? one : many}`;

export function adultsNeeded(ratio: Pick<ChildRatio, "adults" | "children">, children: number): number {
  if (children <= 0) return 0;
  if (ratio.children <= 0) return Number.POSITIVE_INFINITY;
  return Math.ceil(children / ratio.children) * ratio.adults;
}

export function childRatioRule(ratio: Pick<ChildRatio, "adults" | "children">): string {
  return `Mínimo ${plural(ratio.adults, "adulto", "adultos")} por cada ${plural(ratio.children, "niño", "niños")}`;
}

export function childRatioExample(ratio: ChildRatio): string {
  if (!ratio.enabled) return "Sin límite: cualquier cantidad de niños puede ir con un adulto.";
  const sample = ratio.children + 1;
  return `${childRatioRule(ratio)}. Ejemplo: con ${plural(sample, "niño", "niños")} se necesitan al menos ${plural(adultsNeeded(ratio, sample), "adulto", "adultos")}.`;
}
