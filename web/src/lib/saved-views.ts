export type SavedViewList = "leads" | "opportunities" | "activities";

export type SavedViewScope = "factory" | "private" | "team";

export interface SavedViewQuery {
  search?: string;
  metric?: string;
  filters?: Record<string, string>;
  sortId?: string;
  sortDir?: "asc" | "desc";
}

export interface SavedView {
  key: string;
  id: string | null;
  name: string;
  scope: SavedViewScope;
  query: SavedViewQuery;
  hidden_columns: string[];
  owner: { id: string; name: string | null } | null;
  mine: boolean;
  can_edit: boolean;
  lock_version: number;
}

export interface SavedViewsOverview {
  list: SavedViewList;
  default: string | null;
  views: SavedView[];
  can: { share: boolean };
}

export const ME = "__me";

export const SCOPE_LABEL: Record<SavedViewScope, string> = { factory: "De fábrica", team: "Del equipo", private: "Mías" };

export const defaultView = (overview: SavedViewsOverview | null | undefined): SavedView | null => (overview?.default ? (overview.views.find((view) => view.key === overview.default) ?? null) : null);

export const sameQuery = (a: SavedViewQuery, b: SavedViewQuery): boolean => {
  const clean = (query: SavedViewQuery) =>
    JSON.stringify({
      search: query.search?.trim() ?? "",
      metric: query.metric ?? "",
      filters: Object.fromEntries(Object.entries(query.filters ?? {}).filter(([, value]) => value !== "").sort(([x], [y]) => x.localeCompare(y))),
      sortId: query.sortId ?? "",
      sortDir: query.sortId ? (query.sortDir ?? "asc") : "",
    });
  return clean(a) === clean(b);
};
