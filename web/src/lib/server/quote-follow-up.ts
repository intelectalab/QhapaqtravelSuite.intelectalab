import "server-only";
import type { QuoteFollowUp, QuoteFollowUpSettings } from "@/lib/quote-follow-up";
import { apiFetch } from "./api";
import { getResource } from "./resource";

export async function getQuoteFollowUp(code: string): Promise<QuoteFollowUp | null> {
  const result = await apiFetch<QuoteFollowUp>(`/quotes/${encodeURIComponent(code)}/follow-up`);
  return result.ok && result.data ? result.data : null;
}

export function getQuoteFollowUpSettings(): Promise<QuoteFollowUpSettings | null> {
  return getResource<QuoteFollowUpSettings>("/settings/quote-follow-up", "No pudimos cargar el seguimiento de cotizaciones.");
}
