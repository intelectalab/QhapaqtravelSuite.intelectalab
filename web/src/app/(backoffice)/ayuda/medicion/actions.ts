"use server";

import { revalidatePath } from "next/cache";
import { sendStep, type StepResult } from "@/lib/server/resource";

export async function resolveHelpSearch(query: string): Promise<StepResult> {
  const result = await sendStep("/help/insights/searches/resolve", "POST", { query }, "No pudimos marcar la búsqueda como atendida.");
  if (result.done) revalidatePath("/ayuda/medicion");
  return result;
}
