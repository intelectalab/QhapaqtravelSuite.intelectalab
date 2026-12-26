import "server-only";
import { notFound } from "next/navigation";
import { cache } from "react";
import { apiFetch } from "@/lib/server/api";
import { originalLegal, ORIGINAL_STATUS, type LegalKey, type LegalStatus, type PublishedLegal } from "./legal";

export const getLegalText = cache(async (key: LegalKey, version?: string): Promise<PublishedLegal> => {
  const result = await apiFetch<PublishedLegal>(`/public/software/legal/${key}${version ? `?version=${encodeURIComponent(version)}` : ""}`, { auth: false }).catch(() => null);
  if (result?.ok && result.data) return result.data;
  if (version && result && (result.status === 404 || result.status === 422)) notFound();
  return originalLegal(key);
});

export const getLegalStatus = cache(async (): Promise<LegalStatus> => {
  const result = await apiFetch<LegalStatus>("/public/software/legal", { auth: false }).catch(() => null);
  return result?.ok && result.data ? result.data : ORIGINAL_STATUS;
});
