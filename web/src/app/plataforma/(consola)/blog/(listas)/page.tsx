import type { Metadata } from "next";
import { productText } from "@/lib/server/brand";
import { KipuPostsTable } from "@/features/platform/blog/PlatformBlogTables";
import type { PostsOverview } from "@/lib/landing-content";
import { platformGet } from "@/lib/server/platform";

export async function generateMetadata(): Promise<Metadata> {
  return { title: await productText("Blog de {producto}") };
}

export default async function KipuBlogPage() {
  return <KipuPostsTable overview={await platformGet<PostsOverview>("/landing/posts")} />;
}
