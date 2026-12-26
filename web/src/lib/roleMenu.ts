import { isUnder, screensOf, type NavGroup, type Screen } from "@/config/navigation";

export interface RoleSection {
  title: string;
  hrefs: string[];
}

export interface MenuPrefs {
  added: string[];
  removed: string[];
  full: boolean;
}

export interface RoleMenu {
  sections: { title: string; screens: Screen[] }[];
  added: Screen[];
}

const ROLE_SECTIONS: Record<string, RoleSection[]> = {
  tenant_admin: [
    { title: "Cada día", hrefs: ["/aprobaciones", "/inbox", "/crm/leads", "/cotizaciones", "/reservas"] },
    { title: "Salidas y dinero", hrefs: ["/catalogo/salidas", "/operaciones/calendario", "/finanzas/cobros", "/finanzas/proveedores"] },
    { title: "Mi agencia", hrefs: ["/catalogo/productos", "/reportes", "/admin/usuarios", "/admin/configuracion"] },
  ],
  manager: [
    { title: "Decidir", hrefs: ["/aprobaciones", "/reportes", "/crm/metas", "/finanzas/rentabilidad"] },
    { title: "Ventas", hrefs: ["/crm/leads", "/crm/oportunidades", "/cotizaciones", "/reservas"] },
    { title: "Viajes y dinero", hrefs: ["/operaciones/calendario", "/operaciones/incidencias", "/finanzas/cobros"] },
  ],
  sales: [
    { title: "Vender", hrefs: ["/crm/leads", "/crm/oportunidades", "/cotizaciones", "/reservas"] },
    { title: "Mis clientes", hrefs: ["/inbox", "/crm/actividades", "/crm/clientes", "/crm/postventa"] },
    { title: "Consultar", hrefs: ["/catalogo/salidas", "/catalogo/productos"] },
  ],
  operations: [
    { title: "Preparar el viaje", hrefs: ["/operaciones/calendario", "/operaciones/ordenes", "/operaciones/asignaciones", "/reservas"] },
    { title: "Proveedores y documentos", hrefs: ["/catalogo/proveedores", "/operaciones/vouchers", "/operaciones/rooming", "/operaciones/documentos-viaje"] },
    { title: "En ruta", hrefs: ["/operaciones/incidencias", "/operaciones/checkin", "/operaciones/viaticos"] },
  ],
  finance: [
    { title: "Cobrar", hrefs: ["/finanzas/cobros", "/finanzas/pagos", "/finanzas/links-de-pago"] },
    { title: "Pagar", hrefs: ["/finanzas/proveedores", "/finanzas/comisiones", "/operaciones/viaticos"] },
    { title: "Controlar", hrefs: ["/finanzas/tesoreria", "/finanzas/conciliacion", "/finanzas/rentabilidad", "/finanzas/cierre"] },
  ],
  accounting: [
    { title: "Comprobantes y cobros", hrefs: ["/finanzas/facturacion", "/finanzas/cobros", "/finanzas/pagos"] },
    { title: "Cierre del mes", hrefs: ["/finanzas/cierre", "/finanzas/conciliacion", "/finanzas/exportacion-contable"] },
    { title: "Consultar", hrefs: ["/finanzas/proveedores", "/reportes"] },
  ],
};

export const DEFAULT_MENU_PREFS: MenuPrefs = { added: [], removed: [], full: false };

export function hasRoleMenu(role: string): boolean {
  return role in ROLE_SECTIONS;
}

export function parseMenuPrefs(raw: string | null): MenuPrefs {
  try {
    const value = JSON.parse(raw ?? "null") as Partial<MenuPrefs> | null;
    const list = (items: unknown) => (Array.isArray(items) ? items.filter((item): item is string => typeof item === "string") : []);
    return { added: list(value?.added), removed: list(value?.removed), full: value?.full === true };
  } catch {
    return DEFAULT_MENU_PREFS;
  }
}

export const serializeMenuPrefs = (value: MenuPrefs) => JSON.stringify(value);

function find(screens: Screen[], href: string): Screen | undefined {
  return screens.find((screen) => screen.href === href) ?? screens.find((screen) => isUnder(screen.href, href));
}

export function roleMenu(role: string, groups: NavGroup[], prefs: MenuPrefs, isLocked: (href: string) => boolean = () => false): RoleMenu | null {
  const template = ROLE_SECTIONS[role];
  if (!template) return null;
  const available = screensOf(groups);
  const sections = template
    .map((section) => ({ title: section.title, screens: section.hrefs.flatMap((href) => find(available, href) ?? []).filter((screen) => !prefs.removed.includes(screen.href) && !isLocked(screen.href)) }))
    .filter((section) => section.screens.length > 0);
  const shown = new Set(sections.flatMap((section) => section.screens.map((screen) => screen.href)));
  const added = prefs.added.flatMap((href) => available.find((screen) => screen.href === href) ?? []).filter((screen) => !shown.has(screen.href));
  return { sections, added };
}

export function menuHrefs(menu: RoleMenu): string[] {
  return [...menu.sections.flatMap((section) => section.screens), ...menu.added].map((screen) => screen.href);
}

export function toggleScreen(prefs: MenuPrefs, href: string, shown: boolean): MenuPrefs {
  const without = (items: string[]) => items.filter((item) => item !== href);
  return shown ? { ...prefs, added: without(prefs.added), removed: [...without(prefs.removed), href] } : { ...prefs, added: [...without(prefs.added), href], removed: without(prefs.removed) };
}
