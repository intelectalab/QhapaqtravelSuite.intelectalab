import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { PassengerServicesView } from "@/features/portal/PassengerServices";
import type { PaxSection } from "@/lib/portal";
import { passengerData, PORTAL_HOME, portalLocale } from "@/lib/server/portal";
import { siteText } from "@/lib/site-i18n";

export async function generateMetadata(): Promise<Metadata> {
  return { title: siteText(await portalLocale()).paxPortal.sections.hotels };
}

export default async function PassengerHotelsPage() {
  const data = await passengerData<PaxSection>("/hotels", "No pudimos cargar tus hoteles.");
  if (!data) redirect(PORTAL_HOME);
  return <PassengerServicesView data={data} />;
}
