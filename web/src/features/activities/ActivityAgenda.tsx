"use client";

import { SearchX } from "lucide-react";
import { useState } from "react";
import { useOptionalMe } from "@/components/shell/SessionProvider";
import { SavedViewsMenu } from "@/components/table/SavedViewsMenu";
import { EmptyState } from "@/components/ui/EmptyState";
import { Select } from "@/components/ui/Select";
import { ToneScope } from "@/components/ui/Tinted";
import { AdvisorFilter, advisorsOf } from "@/features/crm/AdvisorFilter";
import { ACTIVITY_TYPES, BUCKETS, type ActivityItem, type ActivityType, type RelatedOptions } from "@/lib/activities";
import { defaultView, ME, type SavedView, type SavedViewsOverview } from "@/lib/saved-views";
import { useAdvisorFilter } from "@/lib/useAdvisorFilter";
import { ActivityRow } from "./ActivityRow";
import { ActivityWeek } from "./ActivityWeek";

export function ActivityAgenda({ items, options, week, savedViews }: { items: ActivityItem[]; options: RelatedOptions | null; week: { start: string; today: string; basePath: string } | null; savedViews?: SavedViewsOverview | null }) {
  const me = useOptionalMe();
  const opening = defaultView(savedViews);
  const ownerOf = (view: SavedView | null) => {
    const owner = view?.query.filters?.owner ?? "";
    return owner === ME ? (me?.id ?? "") : owner;
  };
  const [savedView, setSavedView] = useState<SavedView | null>(opening);
  const [type, setType] = useState(opening?.query.filters?.type ?? "");
  const [bucket, setBucket] = useState(opening?.query.filters?.bucket ?? "");
  const [viewOwner, setViewOwner] = useState<string | null>(opening ? ownerOf(opening) : null);
  const [advisor, setAdvisor] = useAdvisorFilter();
  const advisors = advisorsOf(items, (item) => item.owner);
  const chosen = viewOwner ?? advisor;
  const activeAdvisor = chosen === me?.id || advisors.some((item) => item.id === chosen) ? chosen : "";
  const shown = items.filter((item) => (!type || item.type === type) && (!activeAdvisor || item.owner.id === activeAdvisor) && (!bucket || item.bucket === bucket));
  const types = [...new Set(items.map((item) => item.type))] as ActivityType[];
  const apply = (view: SavedView | null) => {
    setSavedView(view);
    setType(view?.query.filters?.type ?? "");
    setBucket(view?.query.filters?.bucket ?? "");
    setViewOwner(view ? ownerOf(view) : null);
  };
  const current = { filters: Object.fromEntries(Object.entries({ type, bucket, owner: activeAdvisor && activeAdvisor === me?.id ? ME : activeAdvisor }).filter(([, value]) => value !== "")) };

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-2">
        {savedViews && <SavedViewsMenu overview={savedViews} active={savedView} current={current} hidden={[]} onApply={apply} />}
        <Select variant="chip" value={type} onChange={setType} options={[{ value: "", label: "Tipo: todos" }, ...types.map((value) => ({ value, label: ACTIVITY_TYPES[value].label }))]} ariaLabel="Filtrar por tipo" testId="filter:type" />
        {!week && <Select variant="chip" value={bucket} onChange={setBucket} options={[{ value: "", label: "Cuándo: todas" }, ...BUCKETS.map((item) => ({ value: item.id, label: item.title }))]} ariaLabel="Filtrar por fecha" testId="filter:bucket" />}
        <AdvisorFilter
          advisors={advisors}
          value={activeAdvisor}
          onChange={(value) => {
            setViewOwner(null);
            setAdvisor(value);
          }}
        />
        {(type || activeAdvisor || bucket) && <span className="text-[12.5px] text-fg-3">{shown.length === 1 ? "1 actividad" : `${shown.length} actividades`}</span>}
      </div>
      {week ? (
        <ActivityWeek items={shown} start={week.start} today={week.today} basePath={week.basePath} />
      ) : shown.length === 0 ? (
        <EmptyState icon={<SearchX size={20} />} title="No hay actividades con esos filtros" />
      ) : (
        <div className="flex flex-col gap-4">
          {BUCKETS.map((bucket) => {
            const rows = shown.filter((item) => item.bucket === bucket.id);
            if (rows.length === 0) return null;
            return (
              <ToneScope key={bucket.id} tone={bucket.tone}>
                <section className="overflow-hidden rounded-card border border-line bg-surface shadow-card">
                  <header className="flex items-center gap-2.5 border-b border-line bg-[color-mix(in_srgb,var(--tint)_8%,var(--surface))] px-4 py-2.5">
                    <span className="h-2.5 w-2.5 rounded-full bg-[var(--tint)]" />
                    <h2 className="text-[13.5px] font-bold">{bucket.title}</h2>
                    {(bucket.id === "later" || bucket.id === "done") && <span className="text-[12.5px] text-fg-3">{rows.length}</span>}
                  </header>
                  <ul>
                    {(bucket.id === "done" ? [...rows].reverse() : rows).map((item) => (
                      <ActivityRow key={item.code} activity={item} options={options} />
                    ))}
                  </ul>
                </section>
              </ToneScope>
            );
          })}
        </div>
      )}
    </>
  );
}
