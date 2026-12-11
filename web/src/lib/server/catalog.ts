import "server-only";
import { notFound, redirect } from "next/navigation";
import { cache } from "react";
import type { ProductDetail, ProductEditorState, ProductFormOptions, ProductOverview, ProductRow, ProductTranslations } from "@/lib/catalog";
import type { ProductBookingConfig } from "@/lib/catalog-booking";
import type { CarouselDetail, CarouselOverview } from "@/lib/carousel";
import { REALMS } from "@/lib/realms";
import { apiFetch } from "./api";

async function get<T>(path: string): Promise<T | null> {
  const result = await apiFetch<T>(path);
  if (result.status === 401) redirect(REALMS.agency.logout);
  if (result.status === 403 && result.error?.code === "MFA_REQUIRED") redirect(REALMS.agency.mfaPage);
  if (result.status === 404) notFound();
  if (result.status === 403) return null;
  if (!result.ok || !result.data) throw new Error(result.error?.message ?? "No pudimos cargar el catálogo.");
  return result.data;
}

export const listProducts = async (): Promise<ProductRow[]> => (await get<ProductRow[]>("/catalog/products")) ?? [];

export const getCarousels = async (): Promise<CarouselOverview | null> => get<CarouselOverview>("/catalog/carousels");

export const getCarousel = async (code: string): Promise<CarouselDetail | null> => get<CarouselDetail>(`/catalog/carousels/${encodeURIComponent(code)}`);

export const getProduct = cache(async (code: string): Promise<ProductDetail> => (await get<ProductDetail>(`/catalog/products/${encodeURIComponent(code)}`)) ?? notFound());

export const getProductFormOptions = cache(async (): Promise<ProductFormOptions | null> => get<ProductFormOptions>("/catalog/products/form-options"));

export const getProductOverview = async (code: string): Promise<ProductOverview | null> => get<ProductOverview>(`/catalog/products/${encodeURIComponent(code)}/overview`);

export const getProductEditor = async (code: string): Promise<ProductEditorState | null> => get<ProductEditorState>(`/catalog/products/${encodeURIComponent(code)}/editor`);

export const getProductBookingConfig = async (code: string, withRules = true): Promise<ProductBookingConfig | null> => get<ProductBookingConfig>(`/catalog/products/${encodeURIComponent(code)}/booking-config${withRules ? "" : "?include="}`);

export const getProductTranslations = async (code: string): Promise<ProductTranslations | null> => get<ProductTranslations>(`/catalog/products/${encodeURIComponent(code)}/translations`);
