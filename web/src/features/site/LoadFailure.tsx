"use client";

import { CloudOff, RotateCw } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useSyncExternalStore, useTransition, type ReactNode } from "react";
import { cn } from "@/lib/cn";
import { parseSiteLocale, SITE_LOCALE_COOKIE, SITE_TEXT, type SiteLocale } from "@/lib/site-i18n";
import { useSite } from "./SiteContext";

function LoadFailure({ title, body, retryLabel, onRetry, boxed = false, platform = false, children }: { title: string; body: string; retryLabel: string; onRetry: () => void; boxed?: boolean; platform?: boolean; children?: ReactNode }) {
  const [pending, start] = useTransition();
  return (
    <div role="alert" data-testid="site-load-failure" className={cn("grid place-items-center text-center", boxed ? "rounded-card border border-dashed border-line px-6 py-16" : "mx-auto max-w-[640px] px-5 py-24")}>
      <span className="grid h-14 w-14 place-items-center rounded-2xl bg-[color-mix(in_srgb,var(--brand)_10%,transparent)] text-brand-ink">
        <CloudOff size={26} />
      </span>
      <h2 className="mt-4 text-[20px] font-bold tracking-tight text-fg">{title}</h2>
      <p className="mt-1.5 max-w-[46ch] text-[14px] leading-relaxed text-fg-2">{body}</p>
      <div className="mt-6 flex flex-wrap justify-center gap-2">
        <button type="button" data-testid="site-retry" disabled={pending} onClick={() => start(onRetry)} className={cn("inline-flex h-11 items-center gap-2 rounded-control px-5 text-[14px] font-semibold transition hover:-translate-y-0.5 disabled:opacity-60", platform ? "bg-action text-white" : "bg-brand text-brand-fg")}>
          <RotateCw size={16} className={cn(pending && "animate-spin")} />
          {retryLabel}
        </button>
        {children}
      </div>
    </div>
  );
}

export function CartUnavailable() {
  const { t } = useSite();
  const router = useRouter();
  return <LoadFailure boxed title={t.loadError.cartTitle} body={t.loadError.cartBody} retryLabel={t.loadError.retry} onRetry={() => router.refresh()} />;
}

const subscribe = () => () => undefined;

function browserLocale(): SiteLocale {
  const asked = window.location.pathname.startsWith("/widget/") ? new URLSearchParams(window.location.search).get("lang") : null;
  const saved = document.cookie.split("; ").find((item) => item.startsWith(`${SITE_LOCALE_COOKIE}=`))?.split("=")[1];
  return parseSiteLocale(asked ?? saved);
}

export function SiteLoadError({ retry }: { retry: () => void }) {
  const site = useSite();
  const locale = useSyncExternalStore(subscribe, browserLocale, () => site.locale);
  const inside = site.agencia !== "";
  const text = inside ? site.t : SITE_TEXT[locale];
  return (
    <LoadFailure platform={!inside} title={text.loadError.title} body={text.loadError.body} retryLabel={text.loadError.retry} onRetry={retry}>
      {inside && (
        <Link href={site.href()} className="inline-flex h-11 items-center rounded-control border border-line px-5 text-[14px] font-semibold text-fg transition hover:bg-surface-2">
          {text.common.home}
        </Link>
      )}
    </LoadFailure>
  );
}
