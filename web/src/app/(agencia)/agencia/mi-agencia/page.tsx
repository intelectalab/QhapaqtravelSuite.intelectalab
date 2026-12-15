import type { Metadata } from "next";
import { AgencyProfileView } from "@/features/b2b-portal/AgencyProfile";
import type { AgencyBrand, AgencyProfile } from "@/lib/b2b-portal";
import { agencyData } from "@/lib/server/b2b-portal";

export const metadata: Metadata = { title: "Mi agencia" };

export default async function AgencyProfilePage() {
  const [profile, brand] = await Promise.all([agencyData<AgencyProfile>("/agency", "No pudimos cargar los datos de tu agencia."), agencyData<AgencyBrand>("/brand", "No pudimos cargar tu marca.")]);
  if (!profile) return null;
  return <AgencyProfileView profile={profile} brand={brand} />;
}
