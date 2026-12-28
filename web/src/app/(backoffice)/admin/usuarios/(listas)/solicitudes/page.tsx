import type { Metadata } from "next";
import { AccessRequests } from "@/features/users/AccessRequests";
import { currentUser } from "@/lib/server/me";
import { listAccessRequests } from "@/lib/server/users";

export const metadata: Metadata = { title: "Solicitudes de acceso" };

export default async function AccessRequestsPage() {
  const [requests, me] = await Promise.all([listAccessRequests(), currentUser()]);
  if (!requests) return null;
  return <AccessRequests requests={requests} viewerCode={me.code ?? ""} />;
}
