"use client";

import * as Dialog from "@radix-ui/react-dialog";
import { X } from "lucide-react";
import type { ReactNode } from "react";
import { ActionPlaceContext } from "@/components/table/place";
import { cn } from "@/lib/cn";

interface SidePanelProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description?: ReactNode;
  children: ReactNode;
  footer?: ReactNode;
  subheader?: ReactNode;
  size?: "default" | "medium" | "large" | "wide";
  bodyId?: string;
  headerExtra?: ReactNode;
}

export function SidePanel({ open, onOpenChange, title, description, children, footer, subheader, size = "default", bodyId, headerExtra }: SidePanelProps) {
  return (
    <ActionPlaceContext value="icon">
    <Dialog.Root open={open} onOpenChange={onOpenChange}>
      <Dialog.Portal>
        <Dialog.Overlay className="fixed inset-0 z-50 bg-[rgb(14_17_32/0.35)] backdrop-blur-[2px] motion-safe:data-[state=open]:animate-[fade-in_240ms_ease-out] motion-safe:data-[state=closed]:animate-[fade-out_220ms_ease-in_forwards]" />
        <Dialog.Content data-testid="dialog" className={cn("fixed inset-y-0 right-0 z-50 flex w-full flex-col border-l border-line bg-surface shadow-[-24px_0_48px_-24px_rgb(14_17_32/0.35)] outline-none motion-safe:data-[state=open]:animate-[panel-in_380ms_cubic-bezier(0.32,0.72,0,1)] motion-safe:data-[state=closed]:animate-[panel-out_240ms_cubic-bezier(0.4,0,1,1)_forwards]", size === "wide" ? "max-w-[1120px]" : size === "large" ? "max-w-[800px]" : size === "medium" ? "max-w-[560px]" : "max-w-[440px]")}>
          <span aria-hidden className="brand-line h-1 flex-none" />
          <header className="flex flex-none items-start gap-3 border-b border-line px-6 pb-4 pt-5">
            <div className="min-w-0 flex-1">
              <Dialog.Title className="text-lg font-bold tracking-tight">{title}</Dialog.Title>
              {description ? <Dialog.Description className="mt-1 text-[13.5px] text-fg-3">{description}</Dialog.Description> : <Dialog.Description className="sr-only">{title}</Dialog.Description>}
            </div>
            {headerExtra}
            <Dialog.Close aria-label="Cerrar" className="grid h-9 w-9 flex-none place-items-center rounded-lg text-fg-3 transition hover:bg-surface-2 hover:text-fg">
              <X size={18} />
            </Dialog.Close>
          </header>
          {subheader && <div className="flex-none border-b border-line bg-surface-2/40 px-6 py-3.5">{subheader}</div>}
          <div id={bodyId} className="scroll-thin flex-1 overflow-y-auto px-6 py-5 motion-safe:animate-[rise-in_420ms_120ms_ease-out_backwards]">
            {children}
          </div>
          {footer && <footer className="flex flex-none items-center justify-end gap-2.5 border-t border-line px-6 py-4">{footer}</footer>}
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
    </ActionPlaceContext>
  );
}
