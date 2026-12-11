import { redirect } from "next/navigation";
import { firstAllowedBelow } from "@/lib/access";
import { getAccess } from "@/lib/server/dashboard";

export default async function FinanzasPage() {
  const access = await getAccess();
  redirect(firstAllowedBelow(access?.screens ?? null, "/finanzas") ?? access?.home ?? "/dashboard");
}
