"use client";

import { SiteLoadError } from "@/features/site/LoadFailure";

export default function SiteError({ retry }: { error: Error & { digest?: string }; retry: () => void }) {
  return <SiteLoadError retry={retry} />;
}
