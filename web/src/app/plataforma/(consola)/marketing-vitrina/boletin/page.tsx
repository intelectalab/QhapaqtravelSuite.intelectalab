import type { Metadata } from "next";
import { NewsletterSettingsAction, type NewsletterSettings } from "@/features/platform/ConsoleNoticeSettings";
import { SubscribersTable } from "@/features/platform/LandingConsole";
import type { SubscribersOverview } from "@/lib/landing-content";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Boletín de la landing" };

export default async function LandingNewsletterPage() {
  const [overview, settings] = await Promise.all([platformGet<SubscribersOverview>("/landing/subscribers"), platformGet<NewsletterSettings>("/landing/newsletter-settings")]);
  return <SubscribersTable overview={overview} toolbarEnd={<NewsletterSettingsAction settings={settings} />} />;
}
