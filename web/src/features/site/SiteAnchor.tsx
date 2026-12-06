"use client";

import Link from "next/link";
import type { ReactNode } from "react";
import type { ResolvedSiteLink } from "@/lib/site-design";
import { useSite } from "./SiteContext";

export function SiteAnchor({ link, className, onClick, children }: { link: ResolvedSiteLink; className?: string; onClick?: () => void; children: ReactNode }) {
  const { href } = useSite();
  if (link.external) {
    return (
      <a href={link.path} target="_blank" rel="noopener noreferrer" onClick={onClick} className={className} data-site-link={link.key}>
        {children}
      </a>
    );
  }
  return (
    <Link href={href(link.path)} onClick={onClick} className={className} data-site-link={link.key}>
      {children}
    </Link>
  );
}
