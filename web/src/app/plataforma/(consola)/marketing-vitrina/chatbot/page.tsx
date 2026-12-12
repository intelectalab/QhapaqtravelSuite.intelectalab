import type { Metadata } from "next";
import { productText } from "@/lib/server/brand";
import { LandingChatSettings } from "@/features/platform/LandingChatSettings";
import type { LandingChatSummary } from "@/lib/landing-chat";
import { platformGet } from "@/lib/server/platform";

export async function generateMetadata(): Promise<Metadata> {
  return { title: await productText("Chatbot {asistente}") };
}

export default async function LandingChatPage() {
  return <LandingChatSettings chat={await platformGet<LandingChatSummary>("/landing/chat")} />;
}
