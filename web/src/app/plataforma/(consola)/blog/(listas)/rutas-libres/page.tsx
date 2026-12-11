import type { Metadata } from "next";
import { ShowcasePostsTable } from "@/features/platform/blog/PlatformBlogTables";
import { rlPath } from "@/lib/rutas-libres";
import { platformGet } from "@/lib/server/platform";
import { rlBase } from "@/lib/server/rutas-libres";
import type { PostsOverview } from "@/lib/vitrina";

export const metadata: Metadata = { title: "Blog de Rutas Libres" };

export default async function ShowcaseBlogPage() {
  const [overview, base] = await Promise.all([platformGet<PostsOverview>("/showcase/posts"), rlBase()]);
  return <ShowcasePostsTable overview={overview} publicBase={rlPath(base, "/blog")} />;
}
