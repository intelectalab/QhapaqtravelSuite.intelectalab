import type { ReactNode } from "react";
import { ProductText } from "@/components/shell/BrandMark";
import { NoAccess } from "@/components/shell/NoAccess";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { TabbedCard } from "@/components/ui/RouteTabs";
import type { BackupsOverview } from "@/lib/backups";
import { getCachedResource } from "@/lib/server/resource";

export default async function BackupsLayout({ children }: { children: ReactNode }) {
  const overview = await getCachedResource<BackupsOverview>("/admin/backups", "No pudimos cargar los respaldos.");
  if (!overview) return <NoAccess home="/dashboard" />;

  return (
    <>
      <PageHeader
        title="Respaldos"
        subtitle="Descarga una copia completa de tu agencia y recupera lo que se borró por error."
        info={<InfoTip label="Qué incluye">Cada copia es un ZIP con un Excel (una hoja por tabla) y todos los archivos subidos. Además, <ProductText text="{producto}" /> guarda copias diarias de toda la plataforma por su cuenta.</InfoTip>}
      />
      <TabbedCard
        tabs={[
          { href: "/admin/respaldos", label: "Copias", count: overview.items.length },
          { href: "/admin/respaldos/papelera", label: "Papelera" },
        ]}
      >
        {children}
      </TabbedCard>
    </>
  );
}
