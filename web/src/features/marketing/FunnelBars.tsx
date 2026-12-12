import type { ReactNode } from "react";
import { cn } from "@/lib/cn";
import { formatNumber, formatPercent } from "@/lib/format";

export interface FunnelStage {
  label: string;
  value: number;
  hint?: ReactNode;
}

export function FunnelBars({ stages, compact = false, testId }: { stages: FunnelStage[]; compact?: boolean; testId?: string }) {
  const top = Math.max(...stages.map((stage) => stage.value), 0);

  return (
    <ol className={cn("flex flex-col", compact ? "gap-1.5" : "gap-2.5")} data-testid={testId}>
      {stages.map((stage, index) => {
        const width = top > 0 ? Math.max((stage.value / top) * 100, stage.value > 0 ? 3 : 0) : 0;
        const previous = index > 0 ? stages[index - 1].value : null;
        const step = previous ? formatPercent((stage.value / previous) * 100, 0) : null;

        return (
          <li key={stage.label} className="group grid grid-cols-[minmax(0,7.5rem)_minmax(0,1fr)_auto] items-center gap-3" title={step ? `${step} de ${stages[index - 1].label.toLowerCase()}` : undefined}>
            <span className={cn("truncate text-fg-2", compact ? "text-[12px]" : "text-[12.5px]")}>{stage.label}</span>
            <span className={cn("relative overflow-hidden rounded-full bg-surface-2", compact ? "h-2" : "h-2.5")}>
              <span
                style={{ width: `${width}%`, animationDelay: `${index * 60}ms` }}
                className="absolute inset-y-0 left-0 origin-left motion-safe:animate-[fill-x_700ms_cubic-bezier(0.22,1,0.36,1)_backwards] rounded-full bg-[color-mix(in_srgb,var(--accent)_72%,var(--surface))] transition-[filter] duration-200 group-hover:brightness-110 group-hover:saturate-150"
              />
            </span>
            <span className={cn("text-right font-mono font-semibold tabular-nums", compact ? "text-[12px]" : "text-[13px]")}>
              {formatNumber(stage.value)}
              {step && <span className="ml-1.5 font-sans text-[11px] font-normal text-fg-3 opacity-0 transition-opacity group-hover:opacity-100">{step}</span>}
              {stage.hint}
            </span>
          </li>
        );
      })}
    </ol>
  );
}

export const percentOrDash = (value: number | null, digits = 1) => (value === null ? "—" : formatPercent(value, digits));
