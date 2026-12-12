"use server";

import { apiFetch } from "@/lib/server/api";
import type { SharedDeparturePreview } from "@/lib/shared-departures";

export async function previewSharedDeparture(code: string, resources: { guide_id: string; driver_id: string; vehicle_id: string }): Promise<SharedDeparturePreview | null> {
  const body = Object.fromEntries(Object.entries(resources).map(([key, value]) => [key, value === "" ? null : value]));
  const result = await apiFetch<SharedDeparturePreview>(`/ops/shared-departures/${encodeURIComponent(code)}/validate`, { method: "POST", body });
  return result.ok && result.data ? result.data : null;
}
