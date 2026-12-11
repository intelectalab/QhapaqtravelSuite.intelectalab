"use client";

import type { CmsTranslations } from "@/lib/channels";
import { AGENCY_IMAGES } from "./AgencyBlog";
import { PostTranslationsCard } from "./BlogExtras";

export function PostTranslationsSection({ data, canEdit }: { data: CmsTranslations; canEdit: boolean }) {
  return <PostTranslationsCard data={data} images={AGENCY_IMAGES} canEdit={canEdit} />;
}
