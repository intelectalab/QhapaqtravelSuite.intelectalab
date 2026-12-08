import type { ReactNode } from "react";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { TabbedCard } from "@/components/ui/RouteTabs";
import { RunBackupButton } from "@/features/platform/BackupStatus";
import { getPlatformBackups } from "@/lib/server/platformBackups";

export default async function RespaldosLayout({ children }: { children: ReactNode }) {
  const overview = await getPlatformBackups();
  const problems = overview.summary.issues.filter((issue) => issue.severity === "error").length;

  return (
    <>
      <PageHeader
        title="Respaldos"
        subtitle="Copias de toda la plataforma: diaria, continua minuto a minuto, su destino fuera del servidor y las pruebas de que se pueden restaurar."
        info={<InfoTip label="Cómo se protege">Cada madrugada se copia la base completa y los archivos; además, cada cambio de la base se archiva en menos de 5 minutos. Las copias salen cifradas al destino externo y una vez al mes se restaura una de prueba.</InfoTip>}
        actions={<RunBackupButton busy={overview.summary.in_progress} />}
      />
      <TabbedCard
        tabs={[
          { href: "/plataforma/respaldos", label: "Estado", ...(problems > 0 ? { count: problems } : {}) },
          { href: "/plataforma/respaldos/copias", label: "Copias", count: overview.items.length },
          { href: "/plataforma/respaldos/destino", label: "Destino" },
          { href: "/plataforma/respaldos/pruebas", label: "Pruebas" },
        ]}
      >
        {children}
      </TabbedCard>
    </>
  );
}
