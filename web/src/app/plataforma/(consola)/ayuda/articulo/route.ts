import type { NextRequest } from "next/server";
import { helpArticleResponse } from "@/lib/server/help";

export const dynamic = "force-dynamic";

export function GET(request: NextRequest) {
  return helpArticleResponse(request, "/platform/help/articles", "platform");
}
