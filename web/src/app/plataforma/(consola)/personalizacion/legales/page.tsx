import type { Metadata } from "next";
import { AuditTrail } from "@/features/admin/AdminParts";
import { LegalDocuments } from "@/features/platform/landing/LegalDocuments";
import type { LegalOverview } from "@/lib/landing-site";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Textos legales · Personalización" };

export default async function LegalTextsPage() {
  const data = await platformGet<LegalOverview>("/landing/legal");

  return (
    <div className="grid grid-cols-1 gap-5">
      <LegalDocuments data={data} />
      <AuditTrail entries={data.history} href="/plataforma/auditoria" empty="Los textos legales conservan su versión original." />
    </div>
  );
}
