import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { PassengerDocumentsView } from "@/features/portal/PassengerServices";
import type { PaxDocuments } from "@/lib/portal";
import { passengerData, PORTAL_HOME, portalLocale } from "@/lib/server/portal";
import { siteText } from "@/lib/site-i18n";

export async function generateMetadata(): Promise<Metadata> {
  return { title: siteText(await portalLocale()).paxPortal.documents.title };
}

export default async function PassengerDocumentsPage() {
  const data = await passengerData<PaxDocuments>("/documents", "No pudimos cargar tus documentos.");
  if (!data) redirect(PORTAL_HOME);
  return <PassengerDocumentsView data={data} />;
}
