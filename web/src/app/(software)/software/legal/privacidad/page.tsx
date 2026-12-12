import type { Metadata } from "next";
import { productText } from "@/lib/server/brand";
import { LegalDocument } from "@/features/software/LegalDocument";
import { PRIVACY } from "@/features/software/legal-texts";
import { landingAlternates } from "@/lib/landing-seo";
import { softwareOrigin } from "@/lib/server/landing-content";

export async function generateMetadata(): Promise<Metadata> {
  return { title: PRIVACY.title, description: await productText(PRIVACY.summary), alternates: landingAlternates(`${await softwareOrigin()}/software/legal/privacidad`) };
}

export default function PrivacyPage() {
  return <LegalDocument text={PRIVACY} current="/software/legal/privacidad" />;
}
