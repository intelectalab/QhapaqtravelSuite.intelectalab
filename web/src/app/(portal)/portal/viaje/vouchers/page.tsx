import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { PassengerVouchersView } from "@/features/portal/PassengerServices";
import type { PaxVouchers } from "@/lib/portal";
import { passengerData, PORTAL_HOME, portalLocale } from "@/lib/server/portal";
import { siteText } from "@/lib/site-i18n";

export async function generateMetadata(): Promise<Metadata> {
  return { title: siteText(await portalLocale()).paxPortal.sections.vouchers };
}

export default async function PassengerVouchersPage() {
  const data = await passengerData<PaxVouchers>("/vouchers", "No pudimos cargar tus vouchers.");
  if (!data) redirect(PORTAL_HOME);
  return <PassengerVouchersView data={data} />;
}
