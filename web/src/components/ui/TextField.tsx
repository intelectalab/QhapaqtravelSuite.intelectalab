"use client";

import { Eye, EyeOff } from "lucide-react";
import { useId, useRef, useState, type ChangeEvent, type FocusEvent, type InputHTMLAttributes, type MouseEvent, type ReactNode } from "react";
import { cn } from "@/lib/cn";
import { FieldError } from "./FieldError";
import { useFieldValidity } from "./fieldValidity";
import { InfoTip } from "./InfoTip";

interface TextFieldProps extends Omit<InputHTMLAttributes<HTMLInputElement>, "id"> {
  label: string;
  hint?: ReactNode;
  tip?: ReactNode;
  icon?: ReactNode;
  revealable?: boolean;
  error?: string | null;
  wrapperTestId?: string;
}

function sameNumber(typed: string, value: unknown): boolean {
  return Number(typed === "" ? 0 : typed) === Number(value === "" || value === null ? 0 : value);
}

export function TextField({ label, hint, tip, icon, revealable = false, error, type = "text", className, wrapperTestId, ...input }: TextFieldProps) {
  const id = useId();
  const [revealed, setRevealed] = useState(false);
  const [typed, setTyped] = useState<string | null>(null);
  const justFocused = useRef(false);
  const validity = useFieldValidity<HTMLInputElement>({ onInvalid: input.onInvalid, onInput: input.onInput });
  const shownError = error ?? validity.message;
  const inputType = revealable ? (revealed ? "text" : "password") : type;
  const numeric = inputType === "number" && input.value !== undefined;
  const numberProps = numeric
    ? {
        value: typed !== null && sameNumber(typed, input.value) ? typed : (input.value ?? ""),
        onChange: (event: ChangeEvent<HTMLInputElement>) => {
          setTyped(event.target.value);
          input.onChange?.(event);
        },
        onFocus: (event: FocusEvent<HTMLInputElement>) => {
          event.currentTarget.select();
          justFocused.current = true;
          input.onFocus?.(event);
        },
        onMouseUp: (event: MouseEvent<HTMLInputElement>) => {
          if (justFocused.current) event.preventDefault();
          justFocused.current = false;
          input.onMouseUp?.(event);
        },
        onBlur: (event: FocusEvent<HTMLInputElement>) => {
          setTyped(null);
          justFocused.current = false;
          input.onBlur?.(event);
        },
      }
    : {};

  return (
    <div className={className} data-testid={wrapperTestId}>
      <div className="mb-1.5 flex items-center gap-1">
        <label htmlFor={id} className="block truncate text-[13px] font-semibold text-fg">
          {label}
        </label>
        {tip && <InfoTip label={`Qué es ${label.toLowerCase()}`}>{tip}</InfoTip>}
      </div>
      <div className={cn("flex h-12 items-center gap-2.5 rounded-control border bg-surface px-3.5 transition focus-within:border-accent focus-within:shadow-[0_0_0_3px_color-mix(in_srgb,var(--accent)_14%,transparent)]", shownError ? "border-bad" : "border-line")}>
        {icon && <span className="flex-none text-fg-3">{icon}</span>}
        <input
          id={id}
          type={inputType}
          data-testid={input.name ? `field:${input.name}` : undefined}
          aria-invalid={shownError ? true : undefined}
          lang={inputType === "number" ? "en" : undefined}
          {...input}
          {...numberProps}
          onInvalid={validity.onInvalid}
          onInput={validity.onInput}
          className="h-full min-w-0 flex-1 bg-transparent text-[15px] text-fg outline-none placeholder:text-fg-3"
        />
        {revealable && (
          <button type="button" onClick={() => setRevealed(!revealed)} aria-label={revealed ? "Ocultar contraseña" : "Mostrar contraseña"} className={cn("grid h-8 w-8 flex-none place-items-center rounded-lg text-fg-3 hover:bg-surface-2 hover:text-fg")}>
            {revealed ? <EyeOff size={17} /> : <Eye size={17} />}
          </button>
        )}
      </div>
      <FieldError name={input.name} message={shownError} />
      {hint && !shownError &&<div className="mt-1.5 text-[12.5px] text-fg-3">{hint}</div>}
    </div>
  );
}
