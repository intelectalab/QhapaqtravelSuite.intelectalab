"use client";

import { useState, type MouseEvent } from "react";

export function opensElsewhere(event: MouseEvent) {
  return event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;
}

export function usePendingTab(active: string) {
  const [pending, setPending] = useState<{ from: string; to: string } | null>(null);
  const waiting = pending !== null && pending.from === active && pending.to !== active;

  const choose = (id: string, event?: MouseEvent) => {
    if (event && opensElsewhere(event)) return;
    setPending(id === active ? null : { from: active, to: id });
  };

  return { shown: waiting ? pending.to : active, waiting, choose };
}
