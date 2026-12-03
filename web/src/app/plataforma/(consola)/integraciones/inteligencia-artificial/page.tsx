import type { Metadata } from "next";
import { OpenAiCard } from "@/features/platform/OpenAiCard";
import type { OpenAiSummary } from "@/lib/platform";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Inteligencia artificial" };

export default async function IntegracionInteligenciaArtificialPage() {
  const openai = await platformGet<OpenAiSummary>("/integrations/openai");

  return <OpenAiCard openai={openai} />;
}
