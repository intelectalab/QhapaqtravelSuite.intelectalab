import type { Metadata } from "next";
import { TravelInventoryCard } from "@/features/platform/TravelInventoryCard";
import { platformGet } from "@/lib/server/platform";
import type { TravelInventorySummary } from "@/lib/travel-inventory";

export const metadata: Metadata = { title: "Inventario de terceros" };

export default async function IntegracionInventarioDeTercerosPage() {
  const inventory = await platformGet<TravelInventorySummary>("/integrations/travel-inventory");
  return <TravelInventoryCard inventory={inventory} />;
}
