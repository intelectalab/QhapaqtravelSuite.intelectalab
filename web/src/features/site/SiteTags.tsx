"use client";

import { usePathname } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { loadSiteTags } from "@/app/(sitio)/sitio/[agencia]/actions";
import { ANALYTICS_CONSENT_KEY, COOKIE_POLICY_VERSION, SITE_TRACK_EVENT, type SiteEvent } from "@/lib/site-analytics";
import { GOOGLE_PROVIDERS, consentSignals, consentWithdrawn, googleBoot, googleConfig, parseConsent, tagAllowed, tagAssets, type SiteConsent, type SiteTag, type SiteTagsPayload, type TagAsset } from "@/lib/site-tags";
import { useStoredValue } from "@/lib/useStoredValue";
import { useSite } from "./SiteContext";

type Queue = ((...args: unknown[]) => void) & { q?: unknown[]; queue?: unknown[]; callMethod?: (...args: unknown[]) => void; push?: unknown; loaded?: boolean; version?: string };

type TagWindow = Window & {
  dataLayer?: unknown[];
  gtag?: (...args: unknown[]) => void;
  fbq?: Queue;
  _fbq?: Queue;
  clarity?: Queue;
  lintrk?: Queue;
  ttq?: unknown[] & Record<string, unknown>;
  TiktokAnalyticsObject?: string;
  _linkedin_partner_id?: string;
  _linkedin_data_partner_ids?: string[];
};

const TIKTOK_METHODS = ["page", "track", "identify", "instances", "debug", "on", "off", "once", "ready", "alias", "group", "enableCookie", "disableCookie", "holdConsent", "revokeConsent", "grantConsent"];

const serialize = (value: SiteConsent | null): string => (value ? JSON.stringify(value) : "");

const parse = (raw: string | null) => parseConsent(raw, COOKIE_POLICY_VERSION);

function tagWindow(): TagWindow {
  return window as TagWindow;
}

function bootGoogle(defaults: Record<string, string | number>, nonce: string | undefined): void {
  inject({ src: null, inline: googleBoot(defaults), integrity: null, target: "head" }, "consent-mode", nonce);
}

function queueFunction(push: (args: unknown[]) => void): Queue {
  const fn: Queue = (...args: unknown[]) => push(args);
  return fn;
}

function prepare(tag: SiteTag): void {
  const w = tagWindow();
  const id = tag.measurement_id ?? "";
  if (GOOGLE_PROVIDERS.includes(tag.provider)) {
    w.gtag?.("config", id, googleConfig(tag));
  } else if (tag.provider === "gtm") {
    w.dataLayer?.push({ "gtm.start": Date.now(), event: "gtm.js" });
  } else if (tag.provider === "meta_pixel") {
    if (!w.fbq) {
      const fbq = ((...args: unknown[]) => {
        if (fbq.callMethod) fbq.callMethod(...args);
        else fbq.queue?.push(args);
      }) as Queue;
      fbq.push = fbq;
      fbq.loaded = true;
      fbq.version = "2.0";
      fbq.queue = [];
      w.fbq = fbq;
      w._fbq = w._fbq ?? fbq;
    }
    w.fbq("consent", "grant");
    w.fbq("init", id);
    w.fbq("track", "PageView");
  } else if (tag.provider === "tiktok") {
    w.TiktokAnalyticsObject = "ttq";
    const ttq = (w.ttq = w.ttq ?? ([] as unknown as unknown[] & Record<string, unknown>));
    for (const method of TIKTOK_METHODS) ttq[method] = ttq[method] ?? ((...args: unknown[]) => ttq.push([method, ...args]));
    const loaded = (ttq._i = (ttq._i as Record<string, unknown>) ?? {}) as Record<string, unknown[] & { _u?: string }>;
    loaded[id] = Object.assign([], { _u: "https://analytics.tiktok.com/i18n/pixel/events.js" });
    ttq._t = { ...((ttq._t as Record<string, number>) ?? {}), [id]: Date.now() };
    ttq._o = { ...((ttq._o as Record<string, unknown>) ?? {}), [id]: {} };
    (ttq.page as () => void)();
  } else if (tag.provider === "clarity") {
    if (!w.clarity) {
      const clarity = queueFunction((args) => (clarity.q = clarity.q ?? []).push(args));
      w.clarity = clarity;
    }
    w.clarity("consent");
  } else if (tag.provider === "linkedin") {
    w._linkedin_partner_id = id;
    w._linkedin_data_partner_ids = [...new Set([...(w._linkedin_data_partner_ids ?? []), id])];
    if (!w.lintrk) {
      const lintrk = queueFunction((args) => (lintrk.q = lintrk.q ?? []).push(args));
      w.lintrk = lintrk;
    }
  }
}

function inject(asset: TagAsset, code: string, nonce: string | undefined): void {
  const script = document.createElement("script");
  script.dataset.kipuTag = code;
  if (nonce) script.nonce = nonce;
  if (asset.src) {
    script.src = asset.src;
    script.async = true;
    if (asset.integrity) {
      script.integrity = asset.integrity;
      script.crossOrigin = "anonymous";
    }
  } else if (asset.inline) {
    script.text = asset.inline;
  }
  (asset.target === "body" ? document.body : document.head).appendChild(script);
}

function applyConsent(consent: SiteConsent | null, loaded: Map<string, SiteTag>): void {
  const w = tagWindow();
  w.gtag?.("consent", "update", consentSignals(consent));
  if (w.fbq) w.fbq("consent", consent?.marketing ? "grant" : "revoke");
  if (w.ttq && typeof w.ttq.revokeConsent === "function" && !consent?.marketing) (w.ttq.revokeConsent as () => void)();
  if (w.clarity && loaded.size > 0 && !consent?.analytics) w.clarity("consent", false);
}

export function SiteTags({ nonce }: { nonce?: string }) {
  const { agencia, base } = useSite();
  const pathname = usePathname();
  const [consent] = useStoredValue<SiteConsent | null>(ANALYTICS_CONSENT_KEY, parse, serialize);
  const [payload, setPayload] = useState<SiteTagsPayload | null>(null);
  const cache = useRef(new Map<string, SiteTagsPayload | null>());
  const booted = useRef(false);
  const loaded = useRef(new Map<string, SiteTag>());
  const page = base && pathname.startsWith(base) ? pathname.slice(base.length) || "/" : pathname;

  useEffect(() => {
    let alive = true;
    const hit = cache.current.get(page);
    if (hit !== undefined) {
      queueMicrotask(() => alive && setPayload(hit));
    } else {
      void loadSiteTags(agencia, page).then((result) => {
        cache.current.set(page, result);
        if (alive) setPayload(result);
      });
    }
    return () => {
      alive = false;
    };
  }, [agencia, page]);

  useEffect(() => {
    if (!payload) return;
    if (!booted.current) {
      bootGoogle(payload.consent_defaults, nonce);
      booted.current = true;
    }
    applyConsent(consent, loaded.current);
    if (consentWithdrawn(loaded.current.values(), consent)) {
      window.location.reload();
      return;
    }
    for (const tag of payload.tags) {
      if (loaded.current.has(tag.code) || !tagAllowed(tag, consent)) continue;
      loaded.current.set(tag.code, tag);
      prepare(tag);
      for (const asset of tagAssets(tag)) inject(asset, tag.code, nonce);
    }
  }, [payload, consent, nonce]);

  useEffect(() => {
    const forward = (event: Event) => {
      const { detail } = event as CustomEvent<SiteEvent>;
      const w = tagWindow();
      if (detail.event === "page_view") {
        w.gtag?.("event", "page_view", { page_location: window.location.href, page_title: String(detail.params?.title ?? document.title) });
        return;
      }
      w.gtag?.("event", detail.event, detail.params ?? {});
    };
    window.addEventListener(SITE_TRACK_EVENT, forward);
    return () => window.removeEventListener(SITE_TRACK_EVENT, forward);
  }, []);

  return null;
}
