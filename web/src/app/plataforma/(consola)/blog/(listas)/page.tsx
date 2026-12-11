import type { Metadata } from "next";
import { KipuPostsTable } from "@/features/platform/blog/PlatformBlogTables";
import type { PostsOverview } from "@/lib/landing-content";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Blog de KipuControl" };

export default async function KipuBlogPage() {
  return <KipuPostsTable overview={await platformGet<PostsOverview>("/landing/posts")} />;
}
