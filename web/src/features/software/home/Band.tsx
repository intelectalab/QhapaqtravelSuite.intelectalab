import type { ReactNode } from "react";
import { cn } from "@/lib/cn";
import { Reveal } from "../Reveal";

interface BandProps {
  id?: string;
  title: ReactNode;
  lead?: ReactNode;
  tinted?: boolean;
  aside?: ReactNode;
  children: ReactNode;
}

export function Band({ id, title, lead, tinted = false, aside, children }: BandProps) {
  return (
    <section id={id} className={cn("scroll-mt-16 border-t border-line", tinted ? "bg-bg" : "bg-surface")}>
      <div className="mx-auto max-w-[1152px] px-5 py-12 sm:px-8 sm:py-14">
        <Reveal className="flex flex-wrap items-end justify-between gap-x-10 gap-y-4">
          <div>
            <h2 className="text-[25px] leading-[1.25] text-title sm:text-[28px]">{title}</h2>
            {lead && <p className="mt-2 max-w-[68ch] text-[16px] leading-[1.6] text-fg-2">{lead}</p>}
          </div>
          {aside}
        </Reveal>
        <Reveal className="mt-7">{children}</Reveal>
      </div>
    </section>
  );
}
