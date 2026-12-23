"use client";

import Link from "next/link";
import type { ReactNode } from "react";
import { useWorkspace } from "@/components/shell/Workspace";

export function ConsoleLink({ href, className, hideWhenBlocked = false, children }: { href: string; className?: string; hideWhenBlocked?: boolean; children: ReactNode }) {
  const { allows } = useWorkspace();
  if (allows(href)) {
    return (
      <Link href={href} className={className}>
        {children}
      </Link>
    );
  }
  return hideWhenBlocked ? null : <span className={className}>{children}</span>;
}
