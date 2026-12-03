import type { Metadata } from "next";
import { ListingView } from "@/features/site/ListingView";
import { getSiteText } from "@/lib/server/site";
import { pickListing } from "@/lib/site";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/tours">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).listing.metaCatalog };
}

export default async function ToursPage({ params, searchParams }: PageProps<"/sitio/[agencia]/tours">) {
  const [{ agencia }, search] = await Promise.all([params, searchParams]);
  return <ListingView agencia={agencia} params={pickListing(search)} mode="catalogo" />;
}
