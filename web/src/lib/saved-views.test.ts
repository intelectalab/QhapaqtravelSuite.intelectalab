import { describe, expect, it } from "vitest";
import { defaultView, sameQuery, type SavedView, type SavedViewsOverview } from "./saved-views";

const view = (key: string): SavedView => ({ key, id: null, name: key, scope: "factory", query: {}, hidden_columns: [], owner: null, mine: false, can_edit: false, lock_version: 0 });

describe("vistas guardadas", () => {
  it("encuentra la vista predeterminada o ninguna", () => {
    const overview: SavedViewsOverview = { list: "leads", default: "fabrica:hoy", views: [view("fabrica:hoy"), view("fabrica:sin-clasificar")], can: { share: false } };
    expect(defaultView(overview)?.key).toBe("fabrica:hoy");
    expect(defaultView({ ...overview, default: "otra" })).toBeNull();
    expect(defaultView({ ...overview, default: null })).toBeNull();
    expect(defaultView(null)).toBeNull();
  });

  it("compara consultas sin importar el orden de los filtros ni los vacíos", () => {
    expect(sameQuery({ filters: { status: "nuevo", owner: "__me" }, search: " ana " }, { search: "ana", filters: { owner: "__me", status: "nuevo", source: "" } })).toBe(true);
    expect(sameQuery({ sortId: "intent" }, { sortId: "intent", sortDir: "asc" })).toBe(true);
    expect(sameQuery({ sortDir: "desc" }, {})).toBe(true);
    expect(sameQuery({ sortId: "intent", sortDir: "desc" }, { sortId: "intent" })).toBe(false);
    expect(sameQuery({ metric: "today" }, {})).toBe(false);
  });
});
