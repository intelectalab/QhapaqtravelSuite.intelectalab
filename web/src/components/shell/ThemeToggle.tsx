"use client";

import { Moon, Sun } from "lucide-react";
import { applyTheme, parseTheme, THEME_STORAGE_KEY, type Theme } from "@/lib/theme";
import { useStoredValue } from "@/lib/useStoredValue";
import { useOptionalPreferences } from "./Preferences";

const keepTheme = (theme: Theme) => theme;

export function ThemeToggle() {
  const [theme, storeTheme] = useStoredValue(THEME_STORAGE_KEY, parseTheme, keepTheme);
  const preferences = useOptionalPreferences();
  const label = theme === "dark" ? "Usar tema claro" : "Usar tema oscuro";
  const toggle = () => {
    const next: Theme = theme === "dark" ? "light" : "dark";
    applyTheme(next);
    storeTheme(next);
    preferences?.save({ theme: next });
  };
  return (
    <button type="button" onClick={toggle} aria-label={label} title={label} className="relative grid h-10 w-10 flex-none place-items-center rounded-xl text-fg-2 transition hover:bg-surface-2 hover:text-fg">
      {theme === "dark" ? <Sun size={18} /> : <Moon size={18} />}
    </button>
  );
}
