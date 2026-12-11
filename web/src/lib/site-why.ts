import type { SiteText } from "./site-i18n";

export const WHY_TOKENS = ["{sedes}", "{ciudades}", "{registro}", "{ruc}", "{calificacion}", "{opiniones}"] as const;

export function fillTokens(text: string, values: Record<string, string>): string {
  const filled = text.replace(/\{([a-z]+)\}/g, (token, key: string) => (key in values ? values[key] : token));
  return filled
    .replace(/(\s*·\s*){2,}/g, " · ")
    .replace(/^[\s·.,;:]+/, "")
    .replace(/[\s·,;:]+$/, "")
    .trim();
}

export interface WhyData {
  sedes: { city: string | null; name: string }[];
  registry: string | null;
  ruc: string;
  reviews: { count: number; average: number | null };
}

export function whyReasons(t: SiteText["home"], data: WhyData): { title: string; text: string }[] {
  const values = {
    sedes: t.offices(data.sedes.length),
    ciudades: data.sedes.map((sede) => sede.city ?? sede.name).join(", "),
    registro: data.registry ?? "",
    ruc: data.ruc,
    calificacion: data.reviews.average?.toFixed(1) ?? "",
    opiniones: String(data.reviews.count),
  };
  return [
    { title: fillTokens(t.priceTitle, values), text: fillTokens(t.priceText, values) },
    { title: fillTokens(t.teamTitle, values), text: fillTokens(t.teamText, values) },
    { title: fillTokens(t.formalTitle, values), text: fillTokens(t.formalText, values) },
    { title: fillTokens(t.reviewsTitle, values), text: data.reviews.count > 0 ? fillTokens(t.reviewsText, values) : fillTokens(t.reviewsEmpty, values) },
  ];
}
