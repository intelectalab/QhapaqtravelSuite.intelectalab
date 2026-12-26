import { describe, expect, it } from "vitest";
import { NAV_GROUPS, screensOf } from "@/config/navigation";
import { DEFAULT_MENU_PREFS, menuHrefs, parseMenuPrefs, roleMenu, toggleScreen } from "./roleMenu";

const ROLES = ["tenant_admin", "manager", "sales", "operations", "finance", "accounting"];
const only = (...hrefs: string[]) => NAV_GROUPS.map((group) => ({ ...group, screens: group.screens.filter((screen) => hrefs.includes(screen.href)) })).filter((group) => group.screens.length > 0);

describe("roleMenu", () => {
  it.each(ROLES)("muestra a %s entre 8 y 13 pantallas que existen, sin repetir", (role) => {
    const menu = roleMenu(role, NAV_GROUPS, DEFAULT_MENU_PREFS)!;
    const hrefs = menuHrefs(menu);
    expect(hrefs.length).toBeGreaterThanOrEqual(8);
    expect(hrefs.length).toBeLessThanOrEqual(13);
    expect(new Set(hrefs).size).toBe(hrefs.length);
    expect(screensOf(NAV_GROUPS).map((screen) => screen.href)).toEqual(expect.arrayContaining(hrefs));
  });

  it("nunca muestra una pantalla sin permiso, aunque esté guardada como agregada", () => {
    const menu = roleMenu("sales", only("/crm/leads"), { added: ["/finanzas/cobros"], removed: [], full: false })!;
    expect(menuHrefs(menu)).toEqual(["/crm/leads"]);
  });

  it("agrega, quita y devuelve una pantalla recomendada a su sitio", () => {
    const added = toggleScreen(DEFAULT_MENU_PREFS, "/canales/blog", false);
    expect(roleMenu("sales", NAV_GROUPS, added)!.added.map((screen) => screen.href)).toEqual(["/canales/blog"]);
    const removed = toggleScreen(added, "/crm/leads", true);
    expect(menuHrefs(roleMenu("sales", NAV_GROUPS, removed)!)).not.toContain("/crm/leads");
    const back = roleMenu("sales", NAV_GROUPS, toggleScreen(removed, "/crm/leads", false))!;
    expect(back.sections[0]!.screens[0]!.href).toBe("/crm/leads");
    expect(back.added.map((screen) => screen.href)).toEqual(["/canales/blog"]);
  });

  it("un rol sin plantilla conserva el menú completo", () => {
    expect(roleMenu("guide", NAV_GROUPS, DEFAULT_MENU_PREFS)).toBeNull();
  });

  it("oculta lo que el plan no incluye y tolera preferencias dañadas", () => {
    expect(menuHrefs(roleMenu("sales", NAV_GROUPS, DEFAULT_MENU_PREFS, (href) => href === "/inbox")!)).not.toContain("/inbox");
    expect(parseMenuPrefs("{roto")).toEqual(DEFAULT_MENU_PREFS);
    expect(parseMenuPrefs('{"added":[1,"/reportes"]}')).toEqual({ added: ["/reportes"], removed: [], full: false });
  });
});
