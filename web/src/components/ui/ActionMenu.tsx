"use client";

import { Ellipsis } from "lucide-react";
import { useEffect, useId, useRef, useState, type ReactNode } from "react";
import { cn } from "@/lib/cn";

const EDGE = 8;

export function ActionMenu({ children, label, testId }: { children: ReactNode; label?: string; testId?: string }) {
  const id = useId();
  const trigger = useRef<HTMLButtonElement>(null);
  const panel = useRef<HTMLDivElement>(null);
  const [open, setOpen] = useState(false);

  const place = () => {
    const anchor = trigger.current?.getBoundingClientRect();
    const box = panel.current;
    if (!anchor || !box) return;
    const { offsetWidth: width, offsetHeight: height } = box;
    const below = anchor.bottom + 4;
    const top = below + height > window.innerHeight - EDGE ? Math.max(EDGE, anchor.top - height - 4) : below;
    box.style.top = `${top}px`;
    box.style.left = `${Math.min(Math.max(EDGE, anchor.right - width), window.innerWidth - width - EDGE)}px`;
  };

  useEffect(() => {
    if (!open) return;
    const close = (event: Event) => {
      if (event.target instanceof Node && panel.current?.contains(event.target)) return;
      panel.current?.hidePopover();
    };
    window.addEventListener("scroll", close, true);
    window.addEventListener("resize", close);
    return () => {
      window.removeEventListener("scroll", close, true);
      window.removeEventListener("resize", close);
    };
  }, [open]);

  return (
    <>
      <button
        ref={trigger}
        type="button"
        popoverTarget={id}
        aria-label="Más acciones"
        title={label ? undefined : "Más acciones"}
        aria-expanded={open}
        data-testid={testId}
        className={cn(
          "transition-colors has-[+:empty]:hidden",
          label ? "inline-flex h-10 items-center gap-2 rounded-control border border-[color-mix(in_srgb,var(--fg-3)_28%,transparent)] bg-surface px-3.5 text-[13.5px] font-semibold hover:bg-surface-2" : "grid h-8 w-8 flex-none place-items-center rounded-[9px] text-fg-3 hover:bg-surface-2 hover:text-fg",
          open && "bg-surface-2 text-fg",
        )}
      >
        <Ellipsis size={18} />
        {label}
      </button>
      <div
        ref={panel}
        id={id}
        popover="auto"
        data-row-menu=""
        onToggle={(event) => {
          if (event.target !== event.currentTarget) return;
          const showing = event.newState === "open";
          setOpen(showing);
          if (showing) place();
        }}
        onClick={(event) => {
          const target = event.target as HTMLElement;
          if (event.currentTarget.contains(target) && target.closest("a, button")) event.currentTarget.hidePopover();
        }}
        className="fixed inset-auto m-0 max-h-[min(420px,80vh)] min-w-48 overflow-y-auto rounded-[12px] border border-line bg-surface p-1.5 text-fg shadow-[0_18px_40px_-16px_rgb(14_17_32/0.35)]"
      >
        {children}
      </div>
    </>
  );
}
