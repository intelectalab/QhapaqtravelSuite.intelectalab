import type { Metadata } from "next";
import { permanentRedirect } from "next/navigation";
import { RlBlogList } from "@/features/rutas-libres/BlogList";
import { destinationPath, rlPath } from "@/lib/rutas-libres";
import { getRlPosts, rlBase, rlOrigin } from "@/lib/server/rutas-libres";

export async function generateMetadata(): Promise<Metadata> {
  return { title: "Blog de viajes por el Perú", description: "Guías de free tours, qué comer y cómo moverse en Lima, Cusco, Arequipa y Puno.", alternates: { canonical: `${await rlOrigin()}/blog` } };
}

export default async function BlogPage({ searchParams }: PageProps<"/vitrina/blog">) {
  const { ciudad } = await searchParams;
  const [posts, base, origin] = await Promise.all([getRlPosts(), rlBase(), rlOrigin()]);
  if (typeof ciudad === "string" && /^[a-z0-9-]+$/.test(ciudad)) permanentRedirect(rlPath(base, destinationPath(ciudad)));
  return <RlBlogList posts={posts} base={base} origin={origin} />;
}
