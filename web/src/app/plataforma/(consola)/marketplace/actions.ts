"use server";

import { revalidatePath } from "next/cache";
import { type ConsoleResult, platformSend } from "@/lib/server/platformConsole";

const text = (form: FormData, key: string) => String(form.get(key) ?? "").trim();

export async function saveMarketplaceSettings(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const result = await platformSend(
    "/marketplace/settings",
    "PUT",
    { fee_pct: text(form, "fee_pct"), period: text(form, "period"), min_fee: text(form, "min_fee"), fee_invoice: text(form, "fee_invoice") },
    "No pudimos guardar los ajustes del mercado entre agencias.",
    () => "Ajustes del mercado entre agencias actualizados.",
  );
  if (result.done) revalidatePath("/plataforma/marketplace");
  return result;
}
