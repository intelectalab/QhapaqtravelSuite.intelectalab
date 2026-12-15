import type { Metadata } from "next";
import { OtaPlatformCards } from "@/features/platform/OtaPlatformCards";
import type { OtaPlatformSummary } from "@/lib/ota-settlements";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "OTAs" };

export default async function OtasPlataformaPage() {
  return <OtaPlatformCards summary={await platformGet<OtaPlatformSummary>("/integrations/ota")} />;
}
