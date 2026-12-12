import "server-only";
import { cache } from "react";
import { DEFAULT_LOGO, DEFAULT_PRODUCT, isLogoMark, isProductBrand, withProduct, type LogoMark, type ProductBrand } from "@/lib/brand";
import { apiFetch } from "./api";

export const currentBrand = cache(async (): Promise<{ logo: LogoMark; product: ProductBrand }> => {
  try {
    const result = await apiFetch<{ logo: string } & Partial<ProductBrand>>("/public/software/brand", { auth: false });
    const data = result.ok ? result.data : null;
    return {
      logo: isLogoMark(data?.logo) ? data.logo : DEFAULT_LOGO,
      product: isProductBrand(data) ? { name: data.name, legal_name: data.legal_name, initials: data.initials, assistant: data.assistant } : DEFAULT_PRODUCT,
    };
  } catch {
    return { logo: DEFAULT_LOGO, product: DEFAULT_PRODUCT };
  }
});

export const currentLogo = async () => (await currentBrand()).logo;

export const currentProduct = async () => (await currentBrand()).product;

export const productText = async (text: string) => withProduct(text, await currentProduct());
