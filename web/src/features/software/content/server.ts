import "server-only";
import { cache } from "react";
import { apiFetch } from "@/lib/server/api";
import { currentProduct } from "@/lib/server/brand";
import { getPlansCatalog } from "../data";
import { createLandingSite, EMPTY_CONTENT, type LandingSite, type SiteContent } from "./site-content";
import { planTokens } from "./tokens";

const storedContent = async (): Promise<SiteContent> => {
  try {
    const result = await apiFetch<SiteContent>("/public/software/site-content", { auth: false });
    return result.ok && result.data ? { ...EMPTY_CONTENT, ...result.data } : EMPTY_CONTENT;
  } catch {
    return EMPTY_CONTENT;
  }
};

export const getLandingSite = cache(async (): Promise<LandingSite> => {
  const [content, product, catalog] = await Promise.all([storedContent(), currentProduct(), getPlansCatalog()]);
  return createLandingSite(content, product, planTokens(catalog));
});
