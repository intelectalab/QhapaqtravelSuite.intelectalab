import { redirect } from "next/navigation";
import type { ReactNode } from "react";
import { TripSectionNav } from "@/features/portal/PassengerServices";
import { TripAlerts } from "@/features/portal/PassengerTripViews";
import { PortalTitle } from "@/features/portal/PortalUi";
import type { PaxAlerts } from "@/lib/portal";
import { PORTAL_HOME, passengerData, portalLocale, portalSession } from "@/lib/server/portal";
import { siteText } from "@/lib/site-i18n";

export default async function PassengerTripLayout({ children }: { children: ReactNode }) {
  const session = await portalSession();
  if (session?.role !== "passenger") redirect(PORTAL_HOME);
  const query = session.trip ? `?trip=${encodeURIComponent(session.trip)}` : "";
  const [alerts, locale] = await Promise.all([passengerData<PaxAlerts>(`/alerts${query}`, "No pudimos cargar los avisos."), portalLocale()]);
  const t = siteText(locale).paxPortal;
  return (
    <div lang={locale}>
      <PortalTitle title={t.title} subtitle={t.subtitle} />
      {alerts && <TripAlerts key={alerts.alerts.map((alert) => `${alert.code}:${alert.acked}`).join("|")} alerts={alerts.alerts} href={`/portal/avisos${query}`} />}
      <TripSectionNav trip={session.trip} />
      {children}
    </div>
  );
}
