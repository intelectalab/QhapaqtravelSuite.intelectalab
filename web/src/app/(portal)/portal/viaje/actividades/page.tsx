import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { PassengerServicesView } from "@/features/portal/PassengerServices";
import type { PaxSection } from "@/lib/portal";
import { passengerData, PORTAL_HOME, portalLocale } from "@/lib/server/portal";
import { siteText } from "@/lib/site-i18n";

export async function generateMetadata(): Promise<Metadata> {
  return { title: siteText(await portalLocale()).paxPortal.sections.activities };
}

export default async function PassengerActivitiesPage() {
  const data = await passengerData<PaxSection>("/activities", "No pudimos cargar tus actividades.");
  if (!data) redirect(PORTAL_HOME);
  return <PassengerServicesView data={data} />;
}
