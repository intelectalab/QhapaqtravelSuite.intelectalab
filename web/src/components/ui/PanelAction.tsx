"use client";

import { startTransition, useActionState, useEffect, useState, type FormEvent, type ReactNode } from "react";
import { FormError } from "@/features/auth/AuthForms";
import { PanelHelpButton } from "@/features/help/PanelHelpButton";
import { actionNotice } from "@/lib/actionNotice";
import type { ErrorHelp } from "@/lib/help";
import { Button } from "./Button";
import { SidePanel } from "./SidePanel";
import { toast } from "./Toast";

export interface PanelActionState {
  message: string | null;
  done: boolean;
  warning?: string | null;
  help?: ErrorHelp | null;
}

interface PanelActionProps<S extends PanelActionState> {
  label: string;
  icon?: ReactNode;
  variant?: "primary" | "secondary" | "ghost";
  size?: "md" | "sm";
  formId?: string;
  title: string;
  description?: ReactNode;
  submitLabel: string;
  action: (state: S, form: FormData) => Promise<S>;
  initial: S;
  onDone?: (state: S) => void;
  children: (state: S) => ReactNode;
  footerExtra?: (state: S, pending: boolean) => ReactNode;
  trigger?: (open: () => void) => ReactNode;
  defaultOpen?: boolean;
  testId?: string;
  confirmTestId?: string;
  successToast?: string | false | ((state: S) => string | false);
  help?: string;
  submitDisabled?: boolean;
  panelSize?: "default" | "medium" | "large" | "wide";
}

export function PanelAction<S extends PanelActionState>({ label, icon, variant = "secondary", size = "md", formId: explicitFormId, title, description, submitLabel, action, initial, onDone, children, footerExtra, trigger, defaultOpen = false, testId, confirmTestId = "dialog-confirm", successToast, help, submitDisabled = false, panelSize }: PanelActionProps<S>) {
  const [open, setOpen] = useState(defaultOpen);
  const [formKey, setFormKey] = useState(0);
  const [showError, setShowError] = useState(true);
  const openPanel = () => {
    setShowError(false);
    setOpen(true);
  };
  useEffect(() => {
    if (defaultOpen && !open && /(editar|cancelar|nuevo|nueva)=/.test(window.location.search)) window.history.replaceState(null, "", window.location.pathname);
  }, [defaultOpen, open]);
  const [state, run, pending] = useActionState<S, FormData>(async (previous: S, form: FormData) => {
    const next = await action(previous, form);
    if (next.done) {
      setOpen(false);
      setFormKey((key) => key + 1);
      const text = typeof successToast === "function" ? successToast(next) : (successToast ?? actionNotice(submitLabel));
      if (text) toast(text, "ok");
      if (next.warning) toast(next.warning, "warn");
      onDone?.(next);
    }
    return next;
  }, initial as Awaited<S>);
  const submit = (event: FormEvent<HTMLFormElement>) => {
    if (event.target !== event.currentTarget) return;
    event.preventDefault();
    const submitter = (event.nativeEvent as SubmitEvent).submitter;
    const form = new FormData(event.currentTarget, submitter instanceof HTMLButtonElement ? submitter : null);
    setShowError(true);
    startTransition(() => run(form));
  };
  const formId = explicitFormId ?? `panel-${title.replace(/\s+/g, "-").toLowerCase()}`;

  return (
    <>
      {trigger ? (
        trigger(openPanel)
      ) : (
        <Button variant={variant} size={size} iconOnlyOnMobile icon={icon} onClick={openPanel} data-testid={testId}>
          {label}
        </Button>
      )}
      <SidePanel
        open={open}
        onOpenChange={setOpen}
        size={panelSize}
        title={title}
        description={description}
        headerExtra={help ? <PanelHelpButton path={help} /> : undefined}
        footer={
          <>
            <Button variant="ghost" onClick={() => setOpen(false)} data-testid="dialog-cancel">
              Cancelar
            </Button>
            {footerExtra?.(state, pending)}
            <Button type="submit" form={formId} variant="primary" disabled={pending || submitDisabled} data-testid={confirmTestId}>
              {pending ? "Un momento…" : submitLabel}
            </Button>
          </>
        }
      >
        <form key={formKey} id={formId} onSubmit={submit} className="flex flex-col gap-4">
          <FormError message={state.done || !showError ? null : state.message} help={state.done || !showError ? null : state.help} />
          {children(state)}
        </form>
      </SidePanel>
    </>
  );
}
