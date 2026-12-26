import type { Metadata } from "next";
import { AuditTrail } from "@/features/admin/AdminParts";
import { LandingPhotos } from "@/features/platform/landing/LandingPhotos";
import type { LandingSiteOverview } from "@/lib/landing-site";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Imágenes de la web pública" };

export default async function LandingPhotosPage() {
  const data = await platformGet<LandingSiteOverview>("/landing/site");

  return (
    <div className="grid grid-cols-1 gap-5">
      <LandingPhotos content={data.content} usages={data.usages} />
      <AuditTrail entries={data.history} href="/plataforma/auditoria" empty="La web pública conserva su contenido original." />
    </div>
  );
}
