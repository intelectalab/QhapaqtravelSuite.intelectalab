import { parseBoard } from "./homeBoard";
import { DEFAULT_MENU_PREFS, parseMenuPrefs, type MenuPrefs } from "./roleMenu";
import type { Theme } from "./theme";

export interface AccountPreferences {
  theme: Theme | null;
  menu: MenuPrefs | null;
  home: Record<string, string[]>;
}

export interface PreferencesPatch {
  theme?: Theme;
  menu?: MenuPrefs | null;
  home?: Record<string, string[] | null>;
}

export const NO_PREFERENCES: AccountPreferences = { theme: null, menu: null, home: {} };

export const HOME_PANELS = ["executive", "manager", "sales", "operations", "finance", "accounting"];

export function applyPatch(current: AccountPreferences, patch: PreferencesPatch): AccountPreferences {
  const home = Object.entries({ ...current.home, ...patch.home }).filter((entry): entry is [string, string[]] => entry[1] !== null);
  return {
    theme: patch.theme ?? current.theme,
    menu: patch.menu === undefined ? current.menu : patch.menu,
    home: Object.fromEntries(home),
  };
}

export function menuPatch(prefs: MenuPrefs): PreferencesPatch {
  return { menu: prefs.full || prefs.added.length > 0 || prefs.removed.length > 0 ? prefs : null };
}

export const browserMenuKey = (userId: string) => `kipucontrol-role-menu:${userId}`;
export const browserHomeKey = (userId: string, panel: string) => `kipucontrol-home:${userId}:${panel}`;

export function browserPreferenceKeys(userId: string): string[] {
  return [browserMenuKey(userId), ...HOME_PANELS.map((panel) => browserHomeKey(userId, panel))];
}

export function browserPreferences(userId: string, account: AccountPreferences, read: (key: string) => string | null): PreferencesPatch | null {
  const patch: PreferencesPatch = {};
  const menu = parseMenuPrefs(read(browserMenuKey(userId)));
  if (account.menu === null && JSON.stringify(menu) !== JSON.stringify(DEFAULT_MENU_PREFS)) patch.menu = menu;
  const home = HOME_PANELS.flatMap((panel) => {
    const board = account.home[panel] ? null : parseBoard(read(browserHomeKey(userId, panel)));
    return board === null ? [] : [[panel, board] as const];
  });
  if (home.length > 0) patch.home = Object.fromEntries(home);
  return Object.keys(patch).length > 0 ? patch : null;
}
