import "server-only";
import type { FirstStepsList } from "@/lib/help";
import { apiFetch } from "./api";

export async function getFirstSteps(): Promise<FirstStepsList | null> {
  const result = await apiFetch<FirstStepsList | null>("/help/first-steps");
  return result.ok ? (result.data ?? null) : null;
}
