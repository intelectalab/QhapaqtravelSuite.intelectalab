import { cn } from "@/lib/cn";

export type KnotState = "done" | "current" | "pending";

const KNOT: Record<KnotState, string> = {
  done: "bg-t1 border-t1",
  current: "bg-t2 border-t2 scale-125",
  pending: "bg-surface border-[color-mix(in_srgb,var(--fg-3)_55%,transparent)]",
};

export function Knot({ state, className }: { state: KnotState; className?: string }) {
  return <span aria-hidden className={cn("relative z-10 block h-3.5 w-3.5 flex-none rounded-full border-2", KNOT[state], className)} />;
}
