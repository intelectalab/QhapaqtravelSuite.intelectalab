"use client";

import Link from "next/link";
import type { ComponentProps } from "react";
import { cn } from "@/lib/cn";
import { useOptionalWorkspace } from "./Workspace";

interface AccessLinkProps extends Omit<ComponentProps<typeof Link>, "href"> {
  href: string;
  linkClassName?: string;
  hideWhenBlocked?: boolean;
}

export function AccessLink({ href, linkClassName, hideWhenBlocked = false, className, children, ...link }: AccessLinkProps) {
  const workspace = useOptionalWorkspace();
  if (workspace && !workspace.allows(href.split(/[?#]/)[0])) return hideWhenBlocked ? null : <span className={className}>{children}</span>;
  return (
    <Link href={href} className={cn("hover:underline", className, linkClassName)} {...link}>
      {children}
    </Link>
  );
}
