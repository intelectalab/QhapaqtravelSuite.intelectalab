import { describe, expect, it } from "vitest";
import { applyPatch, browserPreferences, menuPatch, NO_PREFERENCES } from "./preferences";
import { DEFAULT_MENU_PREFS } from "./roleMenu";

const menu = { added: ["/canales/blog"], removed: [], full: false };
const reader = (stored: Record<string, string>) => (key: string) => stored[key] ?? null;

describe("preferencias de la cuenta", () => {
  it("cambia solo lo enviado y null vuelve a lo recomendado", () => {
    const saved = applyPatch(applyPatch(NO_PREFERENCES, { theme: "dark", menu }), { home: { sales: ["a"], manager: [] } });
    expect(saved).toEqual({ theme: "dark", menu, home: { sales: ["a"], manager: [] } });
    expect(applyPatch(saved, { menu: null, home: { sales: null } })).toEqual({ theme: "dark", menu: null, home: { manager: [] } });
  });

  it("un menú sin cambios se guarda como recomendado", () => {
    expect(menuPatch(DEFAULT_MENU_PREFS)).toEqual({ menu: null });
    expect(menuPatch(menu)).toEqual({ menu });
    expect(menuPatch({ ...DEFAULT_MENU_PREFS, full: true }).menu).not.toBeNull();
  });

  it("lleva a la cuenta lo guardado en el navegador de esa persona", () => {
    const read = reader({ "kipucontrol-role-menu:u1": JSON.stringify(menu), "kipucontrol-home:u1:sales": '["b","a"]' });
    expect(browserPreferences("u1", NO_PREFERENCES, read)).toEqual({ menu, home: { sales: ["b", "a"] } });
    expect(browserPreferences("u2", NO_PREFERENCES, read)).toBeNull();
  });

  it("no pisa lo que la cuenta ya tiene ni sube datos dañados", () => {
    const read = reader({ "kipucontrol-role-menu:u1": JSON.stringify(menu), "kipucontrol-home:u1:sales": '["b"]' });
    expect(browserPreferences("u1", { theme: null, menu: { ...menu, full: true }, home: { sales: [] } }, read)).toBeNull();
    expect(browserPreferences("u1", NO_PREFERENCES, reader({ "kipucontrol-role-menu:u1": "{roto", "kipucontrol-home:u1:sales": "null" }))).toBeNull();
  });
});
