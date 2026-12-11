import type { Metadata } from "next";
import { LandingCrawlersCard } from "@/features/platform/LandingCrawlersCard";
import type { CrawlerSettings } from "@/lib/crawlers";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Buscadores e IA" };

export default async function RastreadoresPage() {
  return <LandingCrawlersCard policy={await platformGet<CrawlerSettings>("/landing/crawlers")} />;
}
