import type { Metadata } from "next";
import { KipuUsageCard } from "@/features/platform/LandingChatSettings";
import { OpenAiCard } from "@/features/platform/OpenAiCard";
import type { LandingChatSummary } from "@/lib/landing-chat";
import type { OpenAiSummary } from "@/lib/platform";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Inteligencia artificial" };

export default async function IntegracionInteligenciaArtificialPage() {
  const [openai, chat] = await Promise.all([platformGet<OpenAiSummary>("/integrations/openai"), platformGet<LandingChatSummary>("/landing/chat")]);

  return (
    <div className="grid gap-5">
      <OpenAiCard openai={openai} />
      <KipuUsageCard usage={chat.usage} />
    </div>
  );
}
