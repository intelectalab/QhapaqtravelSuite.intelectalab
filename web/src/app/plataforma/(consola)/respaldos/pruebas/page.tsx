import type { Metadata } from "next";
import { RestoreTests } from "@/features/platform/RestoreTests";
import { getPlatformExtractions, getRestoreTests } from "@/lib/server/platformBackups";

export const metadata: Metadata = { title: "Pruebas de restauración" };

export default async function PruebasPage() {
  const [tests, extractions] = await Promise.all([getRestoreTests(), getPlatformExtractions()]);

  return <RestoreTests data={tests} copies={extractions.copies} />;
}
