"use server";

import { revalidatePath } from "next/cache";
import { sendStep, type StepResult } from "@/lib/server/resource";

export async function dismissFirstSteps(): Promise<StepResult> {
  const result = await sendStep("/help/first-steps/dismiss", "POST", {}, "No pudimos descartar la lista.");
  if (result.done) revalidatePath("/", "layout");
  return result;
}
