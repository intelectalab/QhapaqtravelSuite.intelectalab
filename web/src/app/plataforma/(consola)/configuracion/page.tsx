import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { AuditTrail } from "@/features/admin/AdminParts";
import { LoginLockoutCard } from "@/features/platform/AccessSettingsCards";
import { PlatformSettingsSections } from "@/features/platform/PlatformSettings";
import { QuotaBrakeCard, type QuotaBrakeExemption } from "@/features/platform/QuotaBrakeCard";
import { SiteDefaultsCard, type SiteDefaults } from "@/features/platform/SiteDefaultsCard";
import type { LoginLockoutOverview, PlatformSettingsOverview } from "@/lib/platform";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Configuración" };

export default async function PlatformConfigurationPage() {
  const data = await platformGet<PlatformSettingsOverview>("/settings");
  const brake = await platformGet<{ exemptions: QuotaBrakeExemption[] }>("/settings/quota-brake");
  const siteDefaults = await platformGet<SiteDefaults>("/settings/site-defaults");
  const lockout = await platformGet<LoginLockoutOverview>("/settings/login-lockout");

  return (
    <>
      <PageHeader
        title="Configuración"
        subtitle="El emisor de las facturas, los impuestos, los avisos automáticos a las agencias, los procesos programados y la verificación en dos pasos de las agencias."
        info={<InfoTip>Solo se guardan los campos que cambias y cada uno queda en la auditoría. Los cambios aplican a facturas y avisos nuevos. El correo de salida, la protección de formularios y el antivirus están en Integraciones › Conexiones.</InfoTip>}
      />
      <PlatformSettingsSections data={data} />
      <div className="mt-5">
        <QuotaBrakeCard exemptions={brake.exemptions} index={5} />
      </div>
      <div className="mt-5">
        <SiteDefaultsCard data={siteDefaults} index={6} />
      </div>
      <div className="mt-5">
        <LoginLockoutCard data={lockout} index={7} />
      </div>
      <div className="mt-5">
        <AuditTrail entries={data.history} href="/plataforma/auditoria" empty="Todavía no hay cambios de configuración." />
      </div>
    </>
  );
}
