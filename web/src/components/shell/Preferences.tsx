"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useReducer, type ReactNode } from "react";
import { toast } from "@/components/ui/Toast";
import { savePreferences } from "@/app/(backoffice)/cuenta/actions";
import { applyPatch, browserPreferenceKeys, browserPreferences, type AccountPreferences, type PreferencesPatch } from "@/lib/preferences";
import type { Realm } from "@/lib/realms";
import { applyTheme, parseTheme, THEME_STORAGE_KEY, type Theme } from "@/lib/theme";
import { useStoredValue } from "@/lib/useStoredValue";

interface PreferencesState {
  saved: AccountPreferences;
  pending: { id: symbol; patch: PreferencesPatch }[];
}

type PreferencesEvent = { type: "send"; id: symbol; patch: PreferencesPatch } | { type: "saved" | "failed"; id: symbol };

interface Preferences {
  value: AccountPreferences;
  save: (patch: PreferencesPatch) => void;
}

const PreferencesContext = createContext<Preferences | null>(null);
const keepTheme = (theme: Theme) => theme;

function reduce(state: PreferencesState, event: PreferencesEvent): PreferencesState {
  if (event.type === "send") return { ...state, pending: [...state.pending, { id: event.id, patch: event.patch }] };
  const sent = state.pending.find((item) => item.id === event.id);
  return {
    saved: event.type === "saved" && sent ? applyPatch(state.saved, sent.patch) : state.saved,
    pending: state.pending.filter((item) => item.id !== event.id),
  };
}

export function PreferencesProvider({ userId, initial, realm = "agency", children }: { userId: string; initial: AccountPreferences; realm?: Realm; children: ReactNode }) {
  const [state, dispatch] = useReducer(reduce, { saved: initial, pending: [] });
  const [, storeTheme] = useStoredValue(THEME_STORAGE_KEY, parseTheme, keepTheme);
  const value = useMemo(() => state.pending.reduce((current, item) => applyPatch(current, item.patch), state.saved), [state]);

  const send = useCallback(async (patch: PreferencesPatch): Promise<string | null> => {
    const id = Symbol();
    dispatch({ type: "send", id, patch });
    const error = await savePreferences(patch, realm).catch(() => "No pudimos guardar tu cambio. Inténtalo de nuevo en unos segundos.");
    dispatch({ type: error === null ? "saved" : "failed", id });
    return error;
  }, [realm]);

  const save = useCallback((patch: PreferencesPatch) => void send(patch).then((error) => error !== null && toast(error, "bad")), [send]);

  useEffect(() => {
    try {
      const patch = browserPreferences(userId, initial, (key) => localStorage.getItem(key));
      const forget = () => browserPreferenceKeys(userId).forEach((key) => localStorage.removeItem(key));
      if (patch === null) forget();
      else void send(patch).then((error) => error === null && forget());
    } catch {}
  }, [userId, initial, send]);

  useEffect(() => {
    if (value.theme === null) return;
    applyTheme(value.theme);
    storeTheme(value.theme);
  }, [value.theme, storeTheme]);

  const preferences = useMemo(() => ({ value, save }), [value, save]);
  return <PreferencesContext.Provider value={preferences}>{children}</PreferencesContext.Provider>;
}

export function useOptionalPreferences(): Preferences | null {
  return useContext(PreferencesContext);
}

export function useHomeBoard(panel: string): [string[] | null, (board: string[] | null) => void] {
  const preferences = useContext(PreferencesContext);
  if (!preferences) throw new Error("useHomeBoard debe usarse dentro de PreferencesProvider");
  return [preferences.value.home[panel] ?? null, (board) => preferences.save({ home: { [panel]: board } })];
}
