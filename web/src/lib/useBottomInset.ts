"use client";

import { type RefObject, useEffect } from "react";

export const CONSENT_INSET = "--site-consent-h";

export const BOTTOM_BAR_INSET = "--site-bottom-bar-h";

export function useBottomInset(ref: RefObject<HTMLElement | null>, variable: string, active = true, gap = 0) {
  useEffect(() => {
    const element = ref.current;
    if (!active || !element) return;
    const root = document.documentElement;
    const measure = () => {
      const height = element.getBoundingClientRect().height;
      root.style.setProperty(variable, height > 0 ? `${Math.ceil(height) + gap}px` : "0px");
    };
    measure();
    const observer = new ResizeObserver(measure);
    observer.observe(element);
    return () => {
      observer.disconnect();
      root.style.removeProperty(variable);
    };
  }, [ref, variable, active, gap]);
}
