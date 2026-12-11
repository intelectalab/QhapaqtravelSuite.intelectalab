import type { Metadata } from "next";
import { CommentNoticeAction, type CommentNoticeSettings } from "@/features/platform/ConsoleNoticeSettings";
import { CommentsTable } from "@/features/platform/LandingConsole";
import type { CommentsOverview } from "@/lib/landing-content";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Comentarios del blog" };

export default async function LandingCommentsPage() {
  const [overview, notice] = await Promise.all([platformGet<CommentsOverview>("/landing/comments"), platformGet<CommentNoticeSettings>("/landing/comment-notice")]);
  return <CommentsTable overview={overview} toolbarEnd={<CommentNoticeAction settings={notice} />} />;
}
