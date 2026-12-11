import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { RlBlogList } from "@/features/rutas-libres/BlogList";
import { blogCities, cityName, destinationPath } from "@/lib/rutas-libres";
import { getRlPosts, rlBase, rlOrigin } from "@/lib/server/rutas-libres";

export async function generateMetadata({ params }: PageProps<"/vitrina/blog/destino/[ciudad]">): Promise<Metadata> {
  const { ciudad } = await params;
  const [posts, origin] = await Promise.all([getRlPosts(), rlOrigin()]);
  if (!blogCities(posts).includes(ciudad)) return { title: "Destino no encontrado" };
  return { title: `Guías de ${cityName(ciudad)}`, description: `Qué ver, qué comer y cómo moverse en ${cityName(ciudad)}, escrito por guías locales de Rutas Libres.`, alternates: { canonical: `${origin}${destinationPath(ciudad)}` } };
}

export default async function BlogDestinationPage({ params }: PageProps<"/vitrina/blog/destino/[ciudad]">) {
  const { ciudad } = await params;
  const [posts, base, origin] = await Promise.all([getRlPosts(), rlBase(), rlOrigin()]);
  if (!blogCities(posts).includes(ciudad)) notFound();
  return <RlBlogList posts={posts} base={base} origin={origin} city={ciudad} />;
}
