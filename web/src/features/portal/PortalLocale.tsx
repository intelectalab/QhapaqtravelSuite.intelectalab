"use client";

import { useRouter } from "next/navigation";
import { createContext, type ReactNode, useContext, useTransition } from "react";
import { setPortalLocale } from "@/app/(portal)/portal/idioma-actions";
import { toast } from "@/components/ui/Toast";
import { cn } from "@/lib/cn";
import { formatDate, formatDateTime } from "@/lib/format";
import { DATE_LOCALE, LOCALE_NAME, SITE_LOCALES, type SiteLocale, siteText } from "@/lib/site-i18n";

const PortalLocaleContext = createContext<SiteLocale>("es");

export function PortalLocaleProvider({ locale, children }: { locale: SiteLocale; children: ReactNode }) {
  return <PortalLocaleContext.Provider value={locale}>{children}</PortalLocaleContext.Provider>;
}

export function usePortalText() {
  const locale = useContext(PortalLocaleContext);
  return {
    locale,
    t: siteText(locale).paxPortal,
    date: (iso: string) => formatDate(iso, "short", DATE_LOCALE[locale]),
    dateTime: (iso: string) => formatDateTime(iso, true, DATE_LOCALE[locale]),
  };
}

export function PortalLocaleSwitch() {
  const { locale, t } = usePortalText();
  const router = useRouter();
  const [pending, start] = useTransition();
  return (
    <div role="group" aria-label={t.language} title={t.language} className={cn("flex h-9 items-center rounded-xl border border-line p-0.5 transition-opacity", pending && "opacity-60")}>
      {SITE_LOCALES.map((option) => (
        <button
          key={option}
          type="button"
          lang={option}
          aria-pressed={locale === option}
          title={LOCALE_NAME[option]}
          data-testid={`pax-locale:${option}`}
          disabled={pending}
          onClick={() => {
            if (option === locale) return;
            start(async () => {
              const result = await setPortalLocale(option);
              if (!result.done) {
                toast(result.message ?? "No pudimos cambiar el idioma.", "bad");
                return;
              }
              toast(siteText(option).paxPortal.languageSaved, "ok");
              router.refresh();
            });
          }}
          className={cn("h-full rounded-[9px] px-2.5 text-[12px] font-bold uppercase tracking-wide transition", locale === option ? "bg-brand text-brand-fg" : "text-fg-3 hover:text-fg")}
        >
          {option}
        </button>
      ))}
    </div>
  );
}
