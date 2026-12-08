import type { Metadata } from "next";
import { BackupStatus } from "@/features/platform/BackupStatus";
import { RestoreGuide } from "@/features/platform/RestoreGuide";
import { getPlatformBackups } from "@/lib/server/platformBackups";

export const metadata: Metadata = { title: "Respaldos" };

export default async function RespaldosPage() {
  const overview = await getPlatformBackups();

  return (
    <>
      <BackupStatus data={overview} />
      <RestoreGuide pitr={overview.summary.pitr} />
    </>
  );
}
