"use client";

import { createContext, useContext, type ReactNode } from "react";
import { DEFAULT_LOGO, DEFAULT_PRODUCT, withProduct, type LogoMark, type ProductBrand } from "@/lib/brand";

const LogoContext = createContext<LogoMark>(DEFAULT_LOGO);

const ProductContext = createContext<ProductBrand>(DEFAULT_PRODUCT);

export function ProductProvider({ product, children }: { product: ProductBrand; children: ReactNode }) {
  return <ProductContext.Provider value={product}>{children}</ProductContext.Provider>;
}

export function useProduct() {
  return useContext(ProductContext);
}

export function ProductText({ text }: { text: string }) {
  return <>{withProduct(text, useProduct())}</>;
}

export function LogoProvider({ mark, children }: { mark: LogoMark; children: ReactNode }) {
  return <LogoContext.Provider value={mark}>{children}</LogoContext.Provider>;
}

export function LogoGlyph({ mark, size = 22 }: { mark: LogoMark; size?: number }) {
  if (mark === "kit") {
    return (
      <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden>
        <rect width="24" height="24" rx="6" fill="var(--kit-navy)" />
        <g fill="none" stroke="var(--kit-sun)" strokeWidth="2" strokeLinejoin="round">
          <rect x="5" y="5" width="5.5" height="5.5" />
          <rect x="13.5" y="5" width="5.5" height="5.5" />
          <rect x="5" y="13.5" width="5.5" height="5.5" />
          <rect x="13.5" y="13.5" width="5.5" height="5.5" />
        </g>
      </svg>
    );
  }
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden>
      <rect width="24" height="24" rx="6" fill="var(--t1)" />
      <g fill="none" stroke="var(--t2)" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" transform="translate(3.6 3.6) scale(0.7)">
        <path d="M3 18l5.5-9 3.5 5.5 2.5-3.5L21 18z" />
        <path d="M3 21h18" />
        <circle cx="17" cy="6" r="2" />
      </g>
    </svg>
  );
}

export function BrandMark({ size = 22 }: { size?: number }) {
  return <LogoGlyph mark={useContext(LogoContext)} size={size} />;
}
