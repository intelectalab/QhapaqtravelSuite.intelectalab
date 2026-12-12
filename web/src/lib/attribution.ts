import { ANALYTICS_CONSENT_KEY, COOKIE_POLICY_VERSION } from "@/lib/site-analytics";
import { parseConsent } from "@/lib/site-tags";

export const ATTRIBUTION_PARAMS = ["utm_source", "utm_medium", "utm_campaign", "utm_term", "utm_content", "gclid", "fbclid", "ttclid"] as const;

export const ATTRIBUTION_KEY = "site_attribution";

export const ATTRIBUTION_DAYS = 90;

export const WIDGET_REFERRER_PARAM = "kc_ref";

export const WIDGET_PAGE_PARAM = "kc_page";

type Param = (typeof ATTRIBUTION_PARAMS)[number];

export type Touch = Partial<Record<Param, string>> & { referrer?: string; landing?: string; at: string };

export interface AttributionPair {
  first: Touch;
  last: Touch;
}

export interface AttributionTouchView {
  source: string;
  medium?: string;
  campaign?: string;
  term?: string;
  content?: string;
  click?: string;
  referrer?: string;
  landing?: string;
  at: string;
  label: string;
}

export interface AttributionView {
  first: AttributionTouchView | null;
  last: AttributionTouchView | null;
  same: boolean;
}

function host(value: string): string | null {
  try {
    return new URL(value).hostname.replace(/^www\./, "").toLowerCase();
  } catch {
    return null;
  }
}

export function touchFrom(url: string, referrer: string | null, now: Date, landing?: string | null): Touch | null {
  let parsed: URL;
  try {
    parsed = new URL(url);
  } catch {
    return null;
  }
  const touch: Touch = { at: now.toISOString(), landing: (landing || parsed.pathname).slice(0, 200) };
  for (const key of ATTRIBUTION_PARAMS) {
    const value = parsed.searchParams.get(key)?.trim();
    if (value) touch[key] = value.slice(0, 300);
  }
  const from = referrer ? host(referrer) : null;
  if (from && from !== parsed.hostname.replace(/^www\./, "").toLowerCase()) touch.referrer = referrer!.slice(0, 500);
  return ATTRIBUTION_PARAMS.some((key) => touch[key]) || touch.referrer ? touch : null;
}

export function widgetTouch(url: string, now: Date): Touch | null {
  try {
    const parsed = new URL(url);
    return touchFrom(url, parsed.searchParams.get(WIDGET_REFERRER_PARAM), now, parsed.searchParams.get(WIDGET_PAGE_PARAM));
  } catch {
    return null;
  }
}

export function mergeTouch(stored: AttributionPair | null, touch: Touch | null): AttributionPair | null {
  if (!touch) return stored;
  return { first: stored?.first ?? touch, last: touch };
}

export function combine(kept: AttributionPair | null, session: AttributionPair | null): AttributionPair | null {
  if (!kept) return session;
  if (!session) return kept;
  return { first: kept.first, last: Date.parse(session.last.at) >= Date.parse(kept.last.at) ? session.last : kept.last };
}

export function parseAttribution(raw: string | null, now: Date): AttributionPair | null {
  if (!raw) return null;
  try {
    const value = JSON.parse(raw) as Partial<AttributionPair>;
    if (!value.first?.at || !value.last?.at) return null;
    return now.getTime() - Date.parse(value.last.at) > ATTRIBUTION_DAYS * 86_400_000 ? null : { first: value.first, last: value.last };
  } catch {
    return null;
  }
}

function storage(kind: "local" | "session"): Storage | null {
  try {
    return kind === "local" ? window.localStorage : window.sessionStorage;
  } catch {
    return null;
  }
}

function canKeep(): boolean {
  const consent = parseConsent(storage("local")?.getItem(ANALYTICS_CONSENT_KEY) ?? null, COOKIE_POLICY_VERSION);
  return consent?.analytics === true || consent?.marketing === true;
}

export function currentAttribution(): AttributionPair | null {
  if (typeof window === "undefined") return null;
  const now = new Date();
  return combine(canKeep() ? parseAttribution(storage("local")?.getItem(ATTRIBUTION_KEY) ?? null, now) : null, parseAttribution(storage("session")?.getItem(ATTRIBUTION_KEY) ?? null, now));
}

export function captureAttribution(): void {
  if (typeof window === "undefined") return;
  const keep = canKeep();
  if (!keep) storage("local")?.removeItem(ATTRIBUTION_KEY);
  const current = currentAttribution();
  const next = mergeTouch(current, touchFrom(window.location.href, document.referrer, new Date()));
  if (!next) return;
  const raw = JSON.stringify(next);
  storage("session")?.setItem(ATTRIBUTION_KEY, raw);
  if (keep) storage("local")?.setItem(ATTRIBUTION_KEY, raw);
}
