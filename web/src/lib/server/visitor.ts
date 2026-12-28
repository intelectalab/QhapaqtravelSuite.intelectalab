import "server-only";
import { headers } from "next/headers";

export async function visitorHeaders(): Promise<Record<string, string>> {
  try {
    const store = await headers();
    const forwarded = store.get("x-forwarded-for") ?? store.get("x-real-ip");
    return forwarded ? { "X-Forwarded-For": forwarded } : {};
  } catch {
    return {};
  }
}
