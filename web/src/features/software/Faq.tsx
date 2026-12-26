"use client";

import { Plus } from "lucide-react";
import { useState } from "react";
import { cn } from "@/lib/cn";

export interface FaqItem {
  question: string;
  answer: string;
}

export function Faq({ items }: { items: FaqItem[] }) {
  const [open, setOpen] = useState<number | null>(0);

  return (
    <ul>
      {items.map((item, index) => {
        const expanded = open === index;
        return (
          <li key={item.question} className="border-b border-line first:border-t">
            <button type="button" onClick={() => setOpen(expanded ? null : index)} aria-expanded={expanded} className="flex min-h-[52px] w-full items-center justify-between gap-4 py-2.5 text-left">
              <span className="text-[16px] font-semibold text-fg">{item.question}</span>
              <Plus size={18} aria-hidden className={cn("flex-none text-fg-3 transition-transform duration-200", expanded && "rotate-45")} />
            </button>
            {expanded && <p className="max-w-[62ch] pb-5 text-[16px] leading-relaxed text-fg-2">{item.answer}</p>}
          </li>
        );
      })}
    </ul>
  );
}
