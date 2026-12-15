import type { Metadata } from "next";
import { CertificatesCard } from "@/features/platform/CertificatesCard";
import type { CertificatesOverview } from "@/lib/certificates";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Certificados" };

export default async function CertificadosPage() {
  return <CertificatesCard data={await platformGet<CertificatesOverview>("/integrations/certificates")} />;
}
