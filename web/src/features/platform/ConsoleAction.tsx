"use client";

import type { ReactNode } from "react";
import { RowIcon } from "@/components/table/RowActions";
import { BlockedNotice } from "@/components/ui/BlockedNotice";
import { Button } from "@/components/ui/Button";
import { PanelAction } from "@/components/ui/PanelAction";
import { actionNotice } from "@/lib/actionNotice";
import type { ConsoleResult } from "@/lib/server/platformConsole";
import { useConsoleReadOnly } from "./ConsoleReadOnly";

type RowTone = "view" | "edit" | "delete" | "neutral";

interface ConsoleActionProps {
  id: string;
  label: string;
  icon: ReactNode;
  title: string;
  description?: ReactNode;
  submitLabel: string;
  action: (state: ConsoleResult, form: FormData) => Promise<ConsoleResult>;
  fields?: Record<string, string>;
  rowTone?: RowTone;
  variant?: "primary" | "secondary" | "ghost";
  size?: "md" | "sm";
  children?: ReactNode;
  blocked?: string | null;
}

const initial: ConsoleResult = { message: null, done: false };

export function ConsoleAction({ id, label, icon, title, description, submitLabel, action, fields = {}, rowTone, variant = "secondary", size = "md", children, blocked = null }: ConsoleActionProps) {
  const readOnly = useConsoleReadOnly();
  if (readOnly) return null;
  return (
    <PanelAction<ConsoleResult>
      label={label}
      icon={icon}
      variant={variant}
      size={size}
      formId={id}
      title={title}
      description={description}
      submitLabel={submitLabel}
      action={action}
      initial={initial}
      submitDisabled={blocked !== null}
      successToast={(state) => state.notice ?? actionNotice(submitLabel)}
      trigger={
        rowTone
          ? (open) => <RowIcon tone={rowTone} label={label} icon={icon} onClick={open} />
          : (open) => (
              <Button variant={variant} size={size} iconOnlyOnMobile icon={icon} onClick={open}>
                {label}
              </Button>
            )
      }
    >
      {() => (
        <>
          {Object.entries(fields).map(([name, value]) => (
            <input key={name} type="hidden" name={name} value={value} />
          ))}
          {blocked && <BlockedNotice text={blocked} />}
          {children}
        </>
      )}
    </PanelAction>
  );
}
