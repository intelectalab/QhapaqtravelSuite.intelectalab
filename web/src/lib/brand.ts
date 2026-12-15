export const LOGO_MARKS = ["kipucontrol", "prototipo", "kit"] as const;

export type LogoMark = (typeof LOGO_MARKS)[number];

export const DEFAULT_LOGO: LogoMark = "kipucontrol";

export const isLogoMark = (value: unknown): value is LogoMark => typeof value === "string" && (LOGO_MARKS as readonly string[]).includes(value);

export const logoIcon = (mark: LogoMark) => `/marca/${mark}.svg`;

export interface ProductBrand {
  name: string;
  legal_name: string;
  initials: string;
  assistant: string;
}

export const DEFAULT_PRODUCT: ProductBrand = { name: "KipuControl", legal_name: "KipuControl S.A.C.", initials: "KC", assistant: "Kipu" };

export const PRODUCT_PLACEHOLDER = "{producto}";

export const ASSISTANT_PLACEHOLDER = "{asistente}";

export const LEGAL_PLACEHOLDER = "{razon_social}";

export const withProduct = (text: string, product: Pick<ProductBrand, "name" | "assistant"> & Partial<Pick<ProductBrand, "legal_name">>) =>
  text.replaceAll(PRODUCT_PLACEHOLDER, product.name).replaceAll(ASSISTANT_PLACEHOLDER, product.assistant).replaceAll(LEGAL_PLACEHOLDER, product.legal_name ?? product.name);

export function productInitials(name: string) {
  const words = name.trim().split(/\s+/).filter(Boolean);
  if (words.length > 1) return (words[0][0] + words[1][0]).toUpperCase();
  const capitals = (name.match(/\p{Lu}/gu) ?? []).slice(0, 2).join("");
  return capitals.length === 2 ? capitals : name.trim().slice(0, 2).toUpperCase();
}

export const isProductBrand = (value: unknown): value is ProductBrand => {
  const brand = value as Partial<ProductBrand> | null;
  return typeof brand?.name === "string" && brand.name.trim() !== "" && typeof brand.legal_name === "string" && typeof brand.initials === "string" && typeof brand.assistant === "string";
};

export interface ProductOverview extends ProductBrand {
  stored: Pick<ProductBrand, "name" | "legal_name" | "assistant">;
  defaults: Pick<ProductBrand, "name" | "legal_name" | "assistant">;
  legal_fallback: string | null;
}

export interface LogoOption {
  value: LogoMark;
  label: string;
  hint: string;
}

export interface LogoOverview {
  current: LogoMark;
  options: LogoOption[];
}
