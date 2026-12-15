"use client";

import { type FormEvent, type InputEvent, type InputEventHandler, useState } from "react";

type ValidatedElement = HTMLInputElement | HTMLTextAreaElement;

let lastFocusAt = 0;

export function validityMessage(element: ValidatedElement): string {
  const { validity } = element;
  if (validity.valueMissing) return "Completa este campo.";
  if (validity.tooShort) return `Escribe al menos ${element.minLength} caracteres.`;
  if (validity.tooLong) return `Escribe hasta ${element.maxLength} caracteres.`;
  if (validity.typeMismatch && element.type === "email") return "Escribe un correo válido.";
  if (validity.typeMismatch && element.type === "url") return "Escribe una dirección web válida.";
  return element.validationMessage;
}

export function useFieldValidity<E extends ValidatedElement>(handlers: { onInvalid?: (event: FormEvent<E>) => void; onInput?: InputEventHandler<E> }) {
  const [message, setMessage] = useState<string | null>(null);
  return {
    message,
    onInvalid: (event: FormEvent<E>) => {
      event.preventDefault();
      setMessage(validityMessage(event.currentTarget));
      const now = performance.now();
      if (now - lastFocusAt > 100) {
        lastFocusAt = now;
        event.currentTarget.focus();
        event.currentTarget.scrollIntoView({ block: "center", behavior: "smooth" });
      }
      handlers.onInvalid?.(event);
    },
    onInput: (event: InputEvent<E>) => {
      if (message && event.currentTarget.validity.valid) setMessage(null);
      handlers.onInput?.(event);
    },
  };
}
