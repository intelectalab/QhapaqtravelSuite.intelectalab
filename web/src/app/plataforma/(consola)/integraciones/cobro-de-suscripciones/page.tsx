import type { Metadata } from "next";
import { SubscriptionGatewayCard } from "@/features/platform/SubscriptionGatewayCard";
import type { SubscriptionGatewaySummary } from "@/lib/platform";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Cobro de suscripciones" };

export default async function CobroDeSuscripcionesPage() {
  const gateway = await platformGet<SubscriptionGatewaySummary>("/settings/subscription-gateway");

  return <SubscriptionGatewayCard gateway={gateway} />;
}
