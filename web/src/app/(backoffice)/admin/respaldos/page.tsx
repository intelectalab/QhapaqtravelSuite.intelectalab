import type { Metadata } from "next";
import { BackupsPanel } from "@/features/admin/Backups";
import type { BackupsOverview } from "@/lib/backups";
import { getCachedResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Respaldos" };

export default async function BackupsPage() {
  const overview = await getCachedResource<BackupsOverview>("/admin/backups", "No pudimos cargar los respaldos.");
  if (!overview) return null;
  return <BackupsPanel data={overview} />;
}
