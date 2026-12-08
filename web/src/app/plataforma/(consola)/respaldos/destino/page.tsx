import type { Metadata } from "next";
import { BackupDestination } from "@/features/platform/BackupDestination";
import { getPlatformBackups } from "@/lib/server/platformBackups";

export const metadata: Metadata = { title: "Destino de los respaldos" };

export default async function DestinoPage() {
  const overview = await getPlatformBackups();

  return <BackupDestination destination={overview.summary.destination} />;
}
