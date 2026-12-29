"use client";

import { useEffect, useRef, type ElementType, type ReactNode } from "react";

interface RevealProps {
  children: ReactNode;
  as?: ElementType;
  amount?: number;
  quiet?: boolean;
  className?: string;
}

export function Reveal({ children, as: Tag = "div", amount = 0, quiet = false, className }: RevealProps) {
  const ref = useRef<HTMLElement>(null);

  useEffect(() => {
    const node = ref.current;
    if (!node) return;
    const waiting = quiet ? "quiet" : "hidden";
    const observer = new IntersectionObserver(
      ([entry]) => {
        const reached = entry.isIntersecting && entry.intersectionRatio >= amount;
        const below = entry.boundingClientRect.top >= (quiet ? 0 : window.innerHeight);
        if (!reached && below) {
          node.dataset.reveal = waiting;
          return;
        }
        if (node.dataset.reveal === waiting) node.dataset.reveal = "shown";
        observer.disconnect();
      },
      { rootMargin: "100000px 0px -8% 0px", threshold: amount },
    );
    observer.observe(node);
    return () => {
      observer.disconnect();
      delete node.dataset.reveal;
    };
  }, [amount, quiet]);

  return (
    <Tag ref={ref} className={className}>
      {children}
    </Tag>
  );
}
