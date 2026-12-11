import type { ReactNode } from "react";
import { Sparkline } from "./Charts";
import { InfoTip } from "./InfoTip";

export function KpiTile({ label, value, note, trend, trendLabels, info }: { label: string; value: ReactNode; note?: ReactNode; trend?: number[]; trendLabels?: string[]; info?: ReactNode }) {
  return (
    <div className="lift group relative min-h-[150px] overflow-hidden rounded-card border border-[color-mix(in_srgb,var(--accent)_14%,transparent)] bg-[color-mix(in_srgb,var(--accent)_6%,var(--surface))] px-5 pb-4 pt-[18px] text-fg hover:border-[color-mix(in_srgb,var(--accent)_30%,transparent)]">
      <p className="relative inline-flex items-center gap-1 text-[12.5px] font-medium text-fg-2">
        {label}
        {info && (
          <InfoTip label={`De dónde sale: ${label}`} className="h-4 w-4">
            {info}
          </InfoTip>
        )}
      </p>
      <p className="relative mb-0.5 mt-2 text-[32px] font-bold leading-tight tracking-[-0.04em] text-accent">{value}</p>
      {note && <p className="relative text-[12.5px] text-fg-3">{note}</p>}
      {trend && <Sparkline values={trend} labels={trendLabels} className="absolute inset-x-0 bottom-0 h-[46px] w-full text-accent" />}
    </div>
  );
}
