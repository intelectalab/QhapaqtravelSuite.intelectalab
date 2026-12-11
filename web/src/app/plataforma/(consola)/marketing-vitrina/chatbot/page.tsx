import type { Metadata } from "next";
import { LandingChatSettings } from "@/features/platform/LandingChatSettings";
import type { LandingChatSummary } from "@/lib/landing-chat";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Chatbot Kipu" };

export default async function LandingChatPage() {
  return <LandingChatSettings chat={await platformGet<LandingChatSummary>("/landing/chat")} />;
}
