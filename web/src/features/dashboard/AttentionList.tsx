import { ArrowRight, CircleCheck } from "lucide-react";
import Link from "next/link";
import type { ReactNode } from "react";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { cn } from "@/lib/cn";
import type { AttentionItem } from "./attention";
import type { CanOpen } from "./DashboardBlocks";

export function AttentionList({ items, can }: { items: AttentionItem[]; can: CanOpen }) {
  const open = items.filter((item) => can(item.href));
  if (open.length === 0) {
    return (
      <Card className="flex items-center gap-3">
        <CircleCheck size={22} className="flex-none text-ok" />
        <p className="text-[14.5px]">
          <b className="font-semibold">Todo al día.</b> <span className="text-fg-2">No tienes nada urgente por resolver.</span>
        </p>
      </Card>
    );
  }
  return (
    <Card padded={false} className="overflow-hidden">
      <h2 className="px-5 pb-3 pt-4 text-[16px] font-semibold text-title">Lo que necesita tu atención</h2>
      <ul data-testid="attention-list">
        {open.map((item) => (
          <li key={item.id} className="border-t border-line-2">
            <Link href={item.href} className="group flex items-center gap-4 px-5 py-3 transition-colors hover:bg-surface-2/60">
              <span aria-hidden className={cn("h-2.5 w-2.5 flex-none rounded-full", item.urgent ? "bg-brand" : "bg-[color-mix(in_srgb,var(--t1)_35%,transparent)]")} />
              <span className="min-w-0 flex-1">
                <b className="block text-[14.5px] font-semibold leading-snug text-fg">{item.title}</b>
                {item.detail && <span className="block truncate text-[13px] text-fg-3">{item.detail}</span>}
              </span>
              <span className="inline-flex flex-none items-center gap-1.5 text-[13.5px] font-semibold text-accent group-hover:underline">
                {item.action}
                <ArrowRight size={14} className="max-sm:hidden" />
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </Card>
  );
}

export interface Figure {
  label: string;
  value: ReactNode;
  note?: ReactNode;
  info?: ReactNode;
  href?: string;
}

export function Figures({ items, can }: { items: Figure[]; can: CanOpen }) {
  return (
    <Card padded={false} className="overflow-hidden">
      <dl className="-mb-px -ml-px grid grid-cols-2 md:grid-cols-[repeat(auto-fit,minmax(150px,1fr))]">
        {items.map((item) => (
          <div key={item.label} className="border-b border-l border-line-2 px-5 py-4">
            <dt className="flex items-center gap-1 text-[13px] text-fg-2">
              {item.href && can(item.href) ? (
                <Link href={item.href} className="hover:underline">
                  {item.label}
                </Link>
              ) : (
                item.label
              )}
              {item.info && (
                <InfoTip label={`De dónde sale: ${item.label}`} className="h-4 w-4">
                  {item.info}
                </InfoTip>
              )}
            </dt>
            <dd className="mt-1 text-[22px] font-bold leading-tight tracking-tight">{item.value}</dd>
            {item.note && <dd className="mt-0.5 text-[12.5px] text-fg-3">{item.note}</dd>}
          </div>
        ))}
      </dl>
    </Card>
  );
}
