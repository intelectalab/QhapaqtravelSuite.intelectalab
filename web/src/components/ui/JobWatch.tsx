"use client";

import { LoaderCircle } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useRef, type ReactNode } from "react";
import { cn } from "@/lib/cn";

export const JOB_POLL_MS = 4000;

export interface JobStatus {
  status: string;
  error: string | null;
}

interface JobWatchHandlers {
  check: () => Promise<JobStatus | null>;
  running: (status: string) => boolean;
  onFinished?: (status: JobStatus) => void;
}

export function useJobWatch(active: boolean, handlers: JobWatchHandlers, interval = JOB_POLL_MS) {
  const router = useRouter();
  const latest = useRef(handlers);

  useEffect(() => {
    latest.current = handlers;
  });

  useEffect(() => {
    if (!active) return;
    let alive = true;
    const timer = window.setInterval(async () => {
      const result = await latest.current.check();
      if (!alive || !result || latest.current.running(result.status)) return;
      window.clearInterval(timer);
      latest.current.onFinished?.(result);
      router.refresh();
    }, interval);
    return () => {
      alive = false;
      window.clearInterval(timer);
    };
  }, [active, interval, router]);
}

export function JobPending({ title, children, className }: { title: string; children?: ReactNode; className?: string }) {
  return (
    <div role="status" aria-live="polite" className={cn("flex items-start gap-3 rounded-[12px] border border-dashed border-line bg-surface-2 px-3.5 py-3", className)}>
      <LoaderCircle size={17} className="mt-0.5 flex-none animate-spin text-accent" />
      <span className="min-w-0 text-[13px]">
        <b className="block font-semibold text-fg">{title}</b>
        {children && <span className="text-fg-3">{children}</span>}
      </span>
    </div>
  );
}
