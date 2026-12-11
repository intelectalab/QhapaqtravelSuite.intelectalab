import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { PublicPayView } from "@/features/growth-ops/PublicPay";
import type { PublicPayLink } from "@/lib/growth-ops";
import { getSitePaymentGateway, getSiteText, readSite } from "@/lib/server/site";

export async function generateMetadata({ params }: { params: Promise<{ agencia: string; token: string }> }): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).payLink.metaTitle, robots: { index: false, follow: false } };
}

export default async function PayLinkPage({ params }: { params: Promise<{ agencia: string; token: string }> }) {
  const { agencia, token } = await params;
  const [result, gateway] = await Promise.all([readSite<PublicPayLink>(agencia, `/pay/${encodeURIComponent(token)}`), getSitePaymentGateway(agencia)]);
  if (!result.ok || !result.data) notFound();
  return <PublicPayView agencia={agencia} token={token} link={result.data} gateway={gateway} />;
}
