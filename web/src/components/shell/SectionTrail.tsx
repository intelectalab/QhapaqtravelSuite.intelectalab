"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { groupFor, screenFor } from "@/config/navigation";
import { useWorkspace } from "./Workspace";

export function SectionBadge() {
  const screen = screenFor(usePathname(), useWorkspace().groups);
  if (!screen) return null;
  const Icon = screen.icon;
  return (
    <span className="grid h-11 w-11 flex-none place-items-center rounded-[12px] bg-[color-mix(in_srgb,var(--t1)_9%,var(--surface))] text-t1">
      <Icon size={21} strokeWidth={1.9} />
    </span>
  );
}

export function SectionCrumb() {
  const pathname = usePathname();
  const { groups } = useWorkspace();
  const screen = screenFor(pathname, groups);
  const group = groupFor(pathname, groups);
  if (!screen || !group) return null;
  const isRecord = pathname !== screen.href;
  return (
    <nav aria-label="Ubicación" className="flex items-center gap-1.5 text-[12.5px] text-fg-3">
      <span>{group.label}</span>
      <span aria-hidden>/</span>
      {isRecord ? (
        <Link href={screen.href} className="hover:text-fg">
          {screen.label}
        </Link>
      ) : (
        <span className="font-medium text-fg-2">{screen.label}</span>
      )}
    </nav>
  );
}
