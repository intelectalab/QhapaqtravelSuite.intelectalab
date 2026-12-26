import "server-only";
import { notFound, redirect } from "next/navigation";
import { cache } from "react";
import type { Advisor, CrmCatalogs, LeadDetail, LeadRow, LeadSettings, ResponseTimes } from "@/lib/leads";
import { REALMS } from "@/lib/realms";
import { apiFetch } from "./api";
import { getDetail, type OutOfPortfolio } from "./detail";

async function leadGet<T>(path: string): Promise<T | null> {
  const result = await apiFetch<T>(path);
  if (result.status === 401) redirect(REALMS.agency.logout);
  if (result.status === 403 && result.error?.code === "MFA_REQUIRED") redirect(REALMS.agency.mfaPage);
  if (result.status === 404) notFound();
  if (result.status === 403) return null;
  if (!result.ok || !result.data) throw new Error(result.error?.message ?? "No pudimos cargar las consultas.");
  return result.data;
}

export async function listLeads(): Promise<LeadRow[]> {
  return (await leadGet<LeadRow[]>("/crm/leads")) ?? [];
}

export const getLead = cache(async (code: string): Promise<LeadDetail | OutOfPortfolio> => getDetail<LeadDetail>(`/crm/leads/${encodeURIComponent(code)}`, "No pudimos cargar la consulta."));

export const getCatalogs = cache(async (): Promise<CrmCatalogs | null> => leadGet<CrmCatalogs>("/crm/catalogs"));

export const getAdvisors = cache(async (): Promise<Advisor[]> => (await leadGet<Advisor[]>("/crm/advisors")) ?? []);

export const getLeadSettings = cache(async (): Promise<LeadSettings | null> => leadGet<LeadSettings>("/crm/lead-settings"));

export const getResponseTimes = cache(async (days = 30): Promise<ResponseTimes | null> => leadGet<ResponseTimes>(`/crm/lead-response-times?days=${days}`));
