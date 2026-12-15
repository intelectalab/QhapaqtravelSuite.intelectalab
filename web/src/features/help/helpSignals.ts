"use client";

import { useEffect } from "react";
import type { HelpRealm, HelpSignal } from "@/lib/help";

const MIN_READ_MS = 1000;

export function sendHelpSignal(realm: HelpRealm, signal: HelpSignal): void {
  if (!realm.signalUrl) return;
  try {
    void fetch(realm.signalUrl, { method: "POST", keepalive: true, headers: { "Content-Type": "application/json" }, body: JSON.stringify(signal) }).catch(() => undefined);
  } catch {
    return;
  }
}

export function useHelpReading(realm: HelpRealm, slug: string | null, enabled = true): void {
  const signalUrl = realm.signalUrl;

  useEffect(() => {
    if (!enabled || !slug || !signalUrl) return;
    const started = Date.now();
    let sent = false;
    const finish = () => {
      const elapsed = Date.now() - started;
      if (sent || elapsed < MIN_READ_MS) return;
      sent = true;
      sendHelpSignal({ ...realm, signalUrl }, { kind: "article", slug, seconds: Math.floor(elapsed / 1000) });
    };
    window.addEventListener("pagehide", finish);
    return () => {
      window.removeEventListener("pagehide", finish);
      finish();
    };
  }, [enabled, slug, signalUrl, realm]);
}

export function HelpReading({ realm, slug, enabled = true }: { realm: HelpRealm; slug: string; enabled?: boolean }) {
  useHelpReading(realm, slug, enabled);
  return null;
}
