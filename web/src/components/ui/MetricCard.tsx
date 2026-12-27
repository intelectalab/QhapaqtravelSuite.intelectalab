"use client";

import { Info } from "lucide-react";
import { Children, isValidElement, type ReactNode } from "react";
import { InfoCover, InfoTip } from "@/components/ui/InfoTip";
import { cn } from "@/lib/cn";
import { toneStyle } from "@/lib/tone";

export interface MetricCardProps {
  label: string;
  value: ReactNode;
  icon?: ReactNode;
  note?: ReactNode;
  info?: ReactNode;
  active?: boolean;
  onClick?: () => void;
  testId?: string;
}

export function MetricCard({ label, value, icon, note, info, active = false, onClick, testId }: MetricCardProps) {
  const explains = !onClick && info;
  return (
    <div
      data-testid={onClick || explains ? undefined : testId}
      style={toneStyle("accent")}
      className={cn(
        "relative flex min-w-0 flex-col justify-between gap-1.5 rounded-tile border bg-surface px-4 py-3 max-sm:px-3 transition-[border-color,box-shadow]",
        active ? "border-[var(--tint)] shadow-[inset_0_0_0_1px_var(--tint)]" : cn("border-line", Boolean(onClick || explains) && "hover:border-[color-mix(in_srgb,var(--tint)_45%,var(--line))]"),
      )}
    >
      {onClick && <button type="button" data-testid={testId} onClick={onClick} aria-pressed={active} aria-label={label} className="absolute inset-0 z-[1] rounded-tile focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--tint)]" />}
      {explains && (
        <span className="absolute inset-0 z-[1] rounded-tile">
          <InfoCover label={`De dónde sale: ${label}`} testId={testId}>
            {info}
          </InfoCover>
        </span>
      )}
      <span className={cn("pointer-events-none flex min-w-0 items-start gap-1.5 text-[12.5px] leading-snug", active ? "font-semibold text-[var(--tint)]" : "text-fg-2")}>
        {icon && <span className={cn("mt-px flex-none max-sm:hidden [&>svg]:h-[15px] [&>svg]:w-[15px]", active ? "text-[var(--tint)]" : "text-fg-3")}>{icon}</span>}
        <span className="line-clamp-2 min-w-0" title={label}>{label}</span>
        {explains && <Info size={13} strokeWidth={2.2} aria-hidden className="mt-0.5 flex-none text-fg-3" />}
        {onClick && info && (
          <span className="pointer-events-auto relative z-[2] ml-auto flex-none">
            <InfoTip label={`De dónde sale: ${label}`} className="h-4 w-4">
              {info}
            </InfoTip>
          </span>
        )}
      </span>
      <span className="pointer-events-none flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-0.5">
        <span className="min-w-0 whitespace-nowrap text-[21px] max-sm:whitespace-normal font-bold leading-tight tracking-tight">{value}</span>
        {note && <span className="line-clamp-2 min-w-0 text-[12px] text-fg-3">{note}</span>}
      </span>
    </div>
  );
}

const EVEN_ROWS: Record<number, string> = {
  5: "@min-[600px]:@max-[838px]:grid-cols-6 @min-[600px]:@max-[838px]:[&>*]:col-span-2 @min-[600px]:@max-[838px]:[&>*:nth-child(n+4)]:col-span-3 @min-[838px]:grid-cols-5",
  6: "@min-[600px]:grid-cols-3 @min-[1008px]:grid-cols-6",
  7: "@min-[600px]:@max-[1178px]:grid-cols-12 @min-[600px]:@max-[1178px]:[&>*]:col-span-3 @min-[600px]:@max-[1178px]:[&>*:nth-child(n+5)]:col-span-4 @min-[1178px]:grid-cols-7",
  8: "@min-[600px]:grid-cols-4",
};

export function MetricCardRow({ children }: { children: ReactNode }) {
  const count = Children.toArray(children).filter(isValidElement).length;
  if (count === 4) {
    return (
      <div className="@container mb-4">
        <div className="grid grid-cols-2 gap-3 @min-[836px]:grid-cols-4">{children}</div>
      </div>
    );
  }
  if (EVEN_ROWS[count]) {
    return (
      <div className="@container mb-4">
        <div className={cn("grid grid-cols-2 gap-3", EVEN_ROWS[count])}>{children}</div>
      </div>
    );
  }
  return <div className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-[repeat(auto-fit,minmax(min(158px,calc(50%_-_6px)),1fr))]">{children}</div>;
}
