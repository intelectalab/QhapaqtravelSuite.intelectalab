import type { Metadata } from "next";
import { productText } from "@/lib/server/brand";
import { LegalDocument } from "@/features/software/LegalDocument";
import { TERMS } from "@/features/software/legal-texts";
import { landingAlternates } from "@/lib/landing-seo";
import { softwareOrigin } from "@/lib/server/landing-content";

export async function generateMetadata(): Promise<Metadata> {
  return { title: TERMS.title, description: await productText(TERMS.summary), alternates: landingAlternates(`${await softwareOrigin()}/software/legal/terminos`) };
}

export default function TermsPage() {
  return <LegalDocument text={TERMS} current="/software/legal/terminos" />;
}
