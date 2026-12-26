import type { Metadata } from "next";
import { choosePlatformLogo, resetPlatformBranding, savePlatformBranding, savePlatformProduct } from "@/app/plataforma/(consola)/configuracion/actions";
import { AuditTrail } from "@/features/admin/AdminParts";
import { BrandingStudio } from "@/features/admin/Branding";
import { LogoPicker } from "@/features/admin/LogoPicker";
import { ProductNameCard } from "@/features/admin/ProductNameCard";
import type { BrandingOverview } from "@/lib/admin";
import type { LogoOverview, ProductOverview } from "@/lib/brand";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Personalización" };

export default async function PlatformBrandingPage() {
  const data = await platformGet<BrandingOverview & { logo: LogoOverview; product: ProductOverview }>("/branding");

  return (
    <>
      <div className="mb-5 grid gap-5 xl:grid-cols-2">
        <ProductNameCard data={data.product} save={savePlatformProduct} />
        <LogoPicker data={data.logo} choose={choosePlatformLogo} />
      </div>
      <BrandingStudio data={data} save={savePlatformBranding} reset={resetPlatformBranding} audience="el equipo de la plataforma" />
      <div className="mt-5">
        <AuditTrail entries={data.history} href="/plataforma/auditoria" empty="La apariencia de la consola aún no tiene cambios." />
      </div>
    </>
  );
}
