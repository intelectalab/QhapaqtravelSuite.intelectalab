import type { Metadata } from "next";
import { GiftShopView } from "@/features/growth-ops/PublicPay";
import { getSitePaymentGateway, getSiteProfile, getSiteText } from "@/lib/server/site";

export async function generateMetadata({ params }: { params: Promise<{ agencia: string }> }): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).gift.metaTitle };
}

export default async function GiftCardShopPage({ params }: { params: Promise<{ agencia: string }> }) {
  const { agencia } = await params;
  const [profile, gateway] = await Promise.all([getSiteProfile(agencia), getSitePaymentGateway(agencia)]);
  return <GiftShopView agencia={agencia} agency={profile.agency.name} gateway={gateway} />;
}
