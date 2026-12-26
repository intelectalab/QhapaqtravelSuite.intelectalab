import type { ReactNode } from "react";
import { BackLink } from "./BackLink";
import { ScreenJump } from "./ScreenJump";
import { SectionBadge, SectionCrumb } from "./SectionTrail";

interface PageHeaderProps {
  title: ReactNode;
  subtitle?: ReactNode;
  actions?: ReactNode;
  back?: { href: string; label: string };
  info?: ReactNode;
  jump?: boolean;
  leading?: ReactNode;
}

export function PageHeader({ title, subtitle, actions, back, info, jump = true, leading }: PageHeaderProps) {
  return (
    <header className="relative isolate -mx-4 mb-5 overflow-hidden border-b border-line bg-surface px-4 pb-4 pt-4 sm:-mx-6 sm:px-6 xl:-mx-8 xl:px-8">
      {back && (
        <div className="mb-3">
          <BackLink href={back.href}>{back.label}</BackLink>
        </div>
      )}
      <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-4">
        <div className="flex min-w-0 flex-[1_1_420px] items-center gap-3 sm:gap-4">
          <span className="max-sm:hidden">{leading ?? <SectionBadge />}</span>
          <div className="min-w-0">
            {!back && <SectionCrumb />}
            <div className="mt-0.5 flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1">
              <h1 data-testid="page-title" className="text-title line-clamp-2 min-w-0 max-w-full pb-0.5 text-[21px] font-bold leading-tight tracking-[-0.025em] [overflow-wrap:anywhere] sm:text-[25px]">{title}</h1>
              {info}
              {jump && <ScreenJump />}
            </div>
            {subtitle && <div className="mt-1 text-[13.5px] text-fg-3 max-sm:line-clamp-2">{subtitle}</div>}
          </div>
        </div>
        {actions && <div data-page-actions="" className="flex max-w-full flex-wrap items-center gap-2 sm:gap-2.5">{actions}</div>}
      </div>
    </header>
  );
}
