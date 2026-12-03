import type { Metadata } from "next";
import { ListingView } from "@/features/site/ListingView";
import { getSiteText } from "@/lib/server/site";
import { pickListing } from "@/lib/site";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/buscar">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).listing.searchTitle, robots: { index: false, follow: true } };
}

export default async function SearchPage({ params, searchParams }: PageProps<"/sitio/[agencia]/buscar">) {
  const [{ agencia }, search] = await Promise.all([params, searchParams]);
  return <ListingView agencia={agencia} params={pickListing(search)} mode="busqueda" />;
}
