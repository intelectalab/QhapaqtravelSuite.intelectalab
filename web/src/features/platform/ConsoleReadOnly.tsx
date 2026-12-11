"use client";

import { Eye } from "lucide-react";
import { createContext, useContext, type ReactNode } from "react";

const ReadOnlyContext = createContext(false);

export function ConsoleReadOnly({ readOnly, children }: { readOnly: boolean; children: ReactNode }) {
  return <ReadOnlyContext.Provider value={readOnly}>{children}</ReadOnlyContext.Provider>;
}

export function useConsoleReadOnly(): boolean {
  return useContext(ReadOnlyContext);
}

export function ReadOnlyNotice({ children }: { children: ReactNode }) {
  return (
    <p data-testid="console-read-only" className="mb-4 flex items-center gap-2 rounded-[12px] bg-info/10 px-3.5 py-2.5 text-[13px] text-fg-2">
      <Eye size={15} className="flex-none text-info" />
      {children}
    </p>
  );
}

export function ManageOnly({ children }: { children: ReactNode }) {
  return useConsoleReadOnly() ? null : <>{children}</>;
}
