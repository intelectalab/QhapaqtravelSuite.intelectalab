import type { Metadata } from "next";
import { BackupCopies } from "@/features/platform/BackupCopies";
import { listTenants } from "@/lib/server/platform";
import { getPlatformBackups, getPlatformExtractions } from "@/lib/server/platformBackups";

export const metadata: Metadata = { title: "Copias de la plataforma" };

export default async function CopiasPage({ searchParams }: PageProps<"/plataforma/respaldos/copias">) {
  const { agencia } = await searchParams;
  const [overview, extractions, tenants] = await Promise.all([getPlatformBackups(), getPlatformExtractions(), listTenants()]);
  const tenant = typeof agencia === "string" ? tenants.find((item) => item.code === agencia || item.id === agencia)?.id : undefined;

  return <BackupCopies items={overview.items} extractions={extractions} tenants={tenants.map((item) => ({ id: item.id, name: item.name }))} tenant={tenant} />;
}
