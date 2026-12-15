import type { Metadata } from "next";
import { ThirdPartyBookings } from "@/features/finance/ThirdPartyBookings";
import type { ThirdPartyBookingsOverview } from "@/lib/third-party";
import { getCachedResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Proveedores externos" };

export default async function ThirdPartyBookingsPage() {
  const data = await getCachedResource<ThirdPartyBookingsOverview>("/finance/third-party-bookings", "No pudimos cargar las reservas con proveedores externos.");
  if (!data) return null;
  return <ThirdPartyBookings data={data} />;
}
