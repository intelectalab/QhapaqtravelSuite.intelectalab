"use client";

import { useRouter } from "next/navigation";
import { useTransition } from "react";
import { setSiteCurrency } from "@/app/(sitio)/sitio/[agencia]/actions";
import { cn } from "@/lib/cn";
import { formatMoney } from "@/lib/format";
import { convertForDisplay, type SiteCurrencySettings } from "@/lib/site";
import { trackSiteEvent } from "@/lib/site-analytics";
import { useSite } from "./SiteContext";

export function CurrencyOptions({ options, selected, onSelect, testId, className, optionClassName, pending = false }: { options: SiteCurrencySettings["currencies"]; selected: string; onSelect: (code: string) => void; testId: string; className: string; optionClassName: string; pending?: boolean }) {
  const { t } = useSite();
  return (
    <div role="group" aria-label={t.header.currency} className={cn("items-center border border-line p-0.5 transition-opacity", className, pending && "opacity-60")}>
      {options.map((option) => (
        <button key={option.code} type="button" aria-pressed={selected === option.code} title={option.name} data-testid={`${testId}:${option.code}`} onClick={() => onSelect(option.code)} className={cn("h-full font-bold tracking-wide transition", optionClassName, selected === option.code ? "bg-brand text-brand-fg" : "text-fg-3 hover:text-fg")}>
          {option.code}
        </button>
      ))}
    </div>
  );
}

export function useLocalCurrency(): string | undefined {
  return useSite().currency?.local;
}

export function useMoney(): (amount: number | string, from: string) => string {
  const { currency } = useSite();
  const local = useLocalCurrency();
  return (amount, from) => {
    const value = currency && local ? convertForDisplay(Number(amount), from, local, currency) : null;
    return value === null || !local ? formatMoney(amount, from) : formatMoney(value, local);
  };
}

export function CurrencySwitch({ variant = "header" }: { variant?: "header" | "bar" }) {
  const { agencia, currency } = useSite();
  const router = useRouter();
  const [pending, start] = useTransition();
  const options = currency?.currencies ?? [];
  if (options.length < 2) return null;
  const selected = currency?.selected ?? options[0].code;
  const bar = variant === "bar";
  const select = (code: string) => {
    if (code === currency?.selected) return;
    if (code !== selected) trackSiteEvent("select_currency", { currency: code, previous: selected });
    start(async () => {
      await setSiteCurrency(agencia, code);
      router.refresh();
    });
  };
  return <CurrencyOptions options={options} selected={selected} onSelect={select} pending={pending} testId={bar ? "site-bar-currency" : "site-currency"} className={bar ? "flex h-7 rounded-lg" : "hidden h-10 rounded-xl sm:flex xl:hidden"} optionClassName={bar ? "rounded-md px-2 text-[11px]" : "rounded-[9px] px-2.5 text-[12px]"} />;
}

export function Referential({ amount, currency, className }: { amount: number | string | null | undefined; currency: string | null | undefined; className?: string }) {
  const { currency: settings, t } = useSite();
  const selected = settings?.selected;
  if (!settings || !selected || !currency || amount === null || amount === undefined || selected === currency) return null;
  const value = convertForDisplay(Number(amount), currency, selected, settings);
  if (value === null) return null;
  return (
    <span data-testid="site-referential" title={t.header.paidIn(currency)} className={cn("block text-[11.5px] font-normal", className ?? "text-fg-3")}>
      {t.header.approx(formatMoney(value, selected))} · {t.header.paidShort(currency)}
    </span>
  );
}
