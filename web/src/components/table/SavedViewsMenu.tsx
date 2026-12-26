"use client";

import * as Popover from "@radix-ui/react-popover";
import { Bookmark, BookmarkCheck, Check, Pencil, Star, Trash2, X } from "lucide-react";
import { useState, useTransition, type ReactNode } from "react";
import { ChipToggleGroup } from "@/components/ui/ChipToggleGroup";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { toast } from "@/components/ui/Toast";
import { cn } from "@/lib/cn";
import { SCOPE_LABEL, sameQuery, type SavedView, type SavedViewQuery, type SavedViewsOverview } from "@/lib/saved-views";
import { deleteSavedView, saveSavedView, setDefaultSavedView } from "@/lib/server/savedViews";
import type { StepResult } from "@/lib/server/resource";

const initial: StepResult = { message: null, done: false };

const GROUPS = ["factory", "team", "private"] as const;

export interface SavedViewColumn {
  id: string;
  label: string;
}

interface SavedViewsMenuProps {
  overview: SavedViewsOverview;
  active: SavedView | null;
  current: SavedViewQuery;
  hidden: string[];
  columns?: SavedViewColumn[];
  onApply: (view: SavedView | null) => void;
}

export function SavedViewsMenu({ overview, active, current, hidden, columns = [], onApply }: SavedViewsMenuProps) {
  const [open, setOpen] = useState(false);
  const [panel, setPanel] = useState<{ view: SavedView | null; nonce: number } | null>(null);
  const [confirming, setConfirming] = useState<string | null>(null);
  const [pending, startTransition] = useTransition();
  const changed = active !== null && (!sameQuery(active.query, current) || [...active.hidden_columns].sort().join() !== [...hidden].sort().join());

  const run = (task: () => Promise<StepResult>, done: string) =>
    startTransition(async () => {
      const result = await task();
      if (result.done) toast(done);
      else toast(result.message ?? "No pudimos guardar el cambio.", "bad");
    });

  const toggleDefault = (view: SavedView) => run(() => setDefaultSavedView(overview.list, overview.default === view.key ? null : view.key), overview.default === view.key ? "La lista abre otra vez sin vista" : `La lista abrirá con «${view.name}»`);

  const remove = (view: SavedView) => {
    if (!view.id) return;
    setConfirming(null);
    if (active?.key === view.key) onApply(null);
    run(() => deleteSavedView(overview.list, view.id as string), `Vista «${view.name}» borrada`);
  };

  const startPanel = (view: SavedView | null) => {
    setOpen(false);
    setPanel({ view, nonce: Date.now() });
  };

  return (
    <>
      <Popover.Root open={open} onOpenChange={setOpen}>
        <Popover.Trigger asChild>
          <button
            type="button"
            data-testid="saved-views"
            title="Vistas guardadas"
            className={cn("inline-flex h-9 max-w-56 flex-none items-center gap-2 rounded-[10px] border px-3 text-[13px] font-medium transition", active ? "border-accent bg-accent/10 text-accent" : open ? "border-fg bg-fg text-surface" : "border-line bg-surface text-fg-2 hover:text-fg")}
          >
            {active ? <BookmarkCheck size={15} className="flex-none" /> : <Bookmark size={15} className="flex-none text-accent" />}
            <span className="truncate max-md:hidden">{active ? active.name : "Vistas"}</span>
            {changed && <span className="h-1.5 w-1.5 flex-none rounded-full bg-warn" title="Cambiaste los filtros de esta vista" />}
          </button>
        </Popover.Trigger>
        <Popover.Portal>
          <Popover.Content align="start" sideOffset={8} className="z-50 w-[22rem] rounded-2xl border border-line bg-surface p-3 shadow-[0_24px_48px_-20px_rgb(14_17_32/0.45)]" data-testid="saved-views-menu">
            <div className="flex items-start justify-between gap-2 px-1.5 pb-2">
              <div>
                <p className="text-[14px] font-bold">Vistas guardadas</p>
                <p className="text-[12px] text-fg-3">Filtros, orden y columnas con nombre. La estrella marca con cuál abre la lista.</p>
              </div>
              <InfoTip label="Qué ve cada uno">
                <p>Una vista guarda el filtro, no el acceso: dentro de una vista del equipo cada persona ve solo las filas que su rol le permite.</p>
              </InfoTip>
            </div>
            <div className="scroll-thin flex max-h-80 flex-col gap-2 overflow-y-auto">
              {GROUPS.map((group) => {
                const views = overview.views.filter((view) => view.scope === group);
                if (views.length === 0) return null;
                return (
                  <section key={group}>
                    <p className="px-1.5 pb-1 text-[11.5px] font-semibold text-fg-3">{SCOPE_LABEL[group]}</p>
                    <ul className="flex flex-col gap-0.5">
                      {views.map((view) => {
                        const isActive = active?.key === view.key;
                        const isDefault = overview.default === view.key;
                        return (
                          <li key={view.key} className={cn("group flex items-center gap-1 rounded-xl pr-1 transition", isActive ? "bg-accent/10" : "hover:bg-surface-2")}>
                            <button
                              type="button"
                              data-testid={`saved-view:${view.key}`}
                              onClick={() => {
                                onApply(isActive ? null : view);
                                setOpen(false);
                              }}
                              className="flex min-w-0 flex-1 items-center gap-2 px-2.5 py-2 text-left text-[13px]"
                            >
                              {isActive ? <Check size={14} className="flex-none text-accent" /> : <span className="w-3.5 flex-none" />}
                              <span className={cn("min-w-0 truncate", isActive && "font-semibold text-accent")}>{view.name}</span>
                              {view.scope === "team" && view.owner?.name && !view.mine && <span className="flex-none truncate text-[11px] text-fg-3">· {view.owner.name}</span>}
                            </button>
                            {confirming === view.key ? (
                              <span className="flex flex-none items-center gap-1 text-[12px]">
                                <button type="button" onClick={() => remove(view)} className="rounded-lg px-2 py-1 font-semibold text-bad hover:bg-bad/10">
                                  Borrar
                                </button>
                                <button type="button" onClick={() => setConfirming(null)} aria-label="Cancelar" className="grid h-7 w-7 place-items-center rounded-lg text-fg-3 hover:bg-surface">
                                  <X size={14} />
                                </button>
                              </span>
                            ) : (
                              <>
                                {view.can_edit && (
                                  <>
                                    <IconButton label="Editar vista" onClick={() => startPanel(view)}>
                                      <Pencil size={13.5} />
                                    </IconButton>
                                    <IconButton label="Borrar vista" onClick={() => setConfirming(view.key)}>
                                      <Trash2 size={13.5} />
                                    </IconButton>
                                  </>
                                )}
                                <IconButton label={isDefault ? "Quitar como vista de inicio" : "Abrir la lista con esta vista"} onClick={() => toggleDefault(view)} pressed={isDefault} disabled={pending} testId={`saved-view-default:${view.key}`}>
                                  <Star size={14} className={isDefault ? "fill-current text-warn" : undefined} />
                                </IconButton>
                              </>
                            )}
                          </li>
                        );
                      })}
                    </ul>
                  </section>
                );
              })}
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-2 border-t border-line-2 px-1 pt-2.5">
              <button type="button" onClick={() => startPanel(null)} data-testid="saved-view-new" className="inline-flex h-8 items-center gap-1.5 rounded-[9px] bg-accent px-3 text-[12.5px] font-semibold text-white hover:brightness-110">
                <Bookmark size={13.5} />
                Guardar lo que ves
              </button>
              {active && changed && active.can_edit && (
                <button type="button" onClick={() => startPanel(active)} className="inline-flex h-8 items-center rounded-[9px] border border-line px-3 text-[12.5px] font-semibold text-fg-2 hover:text-fg">
                  Actualizar «{active.name}»
                </button>
              )}
              {active && (
                <button type="button" onClick={() => onApply(null)} className="ml-auto text-[12.5px] font-semibold text-fg-3 hover:text-fg">
                  Quitar vista
                </button>
              )}
            </div>
          </Popover.Content>
        </Popover.Portal>
      </Popover.Root>

      {panel && (
      <PanelAction<StepResult>
        key={panel.nonce}
        label="Guardar vista"
        title={panel.view ? `Editar «${panel.view.name}»` : "Guardar vista"}
        description="Guarda los filtros, la búsqueda, el orden y las columnas que tienes ahora en la lista."
        submitLabel={panel.view ? "Guardar cambios" : "Guardar vista"}
        action={saveSavedView}
        initial={initial}
        testId="saved-view-form"
        successToast={panel.view ? "Vista actualizada" : "Vista guardada"}
        onDone={() => setPanel(null)}
        defaultOpen
        trigger={() => null}
      >
        {() => <ViewFields overview={overview} view={panel.view} current={current} hidden={hidden} columns={columns} />}
      </PanelAction>
      )}
    </>
  );
}

function ViewFields({ overview, view, current, hidden, columns }: { overview: SavedViewsOverview; view: SavedView | null; current: SavedViewQuery; hidden: string[]; columns: SavedViewColumn[] }) {
  const [makeDefault, setMakeDefault] = useState(false);
  return (
    <>
      <input type="hidden" name="list" value={overview.list} />
      {view?.id && <input type="hidden" name="id" value={view.id} />}
      {view && <input type="hidden" name="lock_version" value={view.lock_version} />}
      <input type="hidden" name="query" value={JSON.stringify(current)} />
      <input type="hidden" name="all_columns" value={JSON.stringify(columns.map((column) => column.id))} />
      <TextField label="Nombre" name="name" required maxLength={60} defaultValue={view?.name ?? ""} placeholder="Mis consultas de Cusco sin contactar" autoFocus />
      {overview.can.share ? (
        <ChoiceGroup
          label="Quién la ve"
          name="scope"
          defaultValue={view?.scope === "team" ? "team" : "private"}
          options={[
            { value: "private", label: "Solo yo" },
            { value: "team", label: "Todo el equipo" },
          ]}
          hint="Una vista del equipo aparece a todos, pero cada uno ve solo las filas que su rol le permite."
        />
      ) : (
        <input type="hidden" name="scope" value="private" />
      )}
      {columns.length > 0 && (
        <ChipToggleGroup label="Columnas visibles" name="visible_columns" options={columns.map((column) => ({ value: column.id, label: column.label }))} defaultValue={columns.filter((column) => !hidden.includes(column.id)).map((column) => column.id)} hint="Las que quites no aparecen al abrir la vista." />
      )}
      {!view && <SwitchField label="Abrir la lista con esta vista" hint="Puedes cambiarlo luego con la estrella del menú de vistas." name="make_default" checked={makeDefault} onCheckedChange={setMakeDefault} />}
    </>
  );
}

function IconButton({ label, onClick, children, pressed, disabled, testId }: { label: string; onClick: () => void; children: ReactNode; pressed?: boolean; disabled?: boolean; testId?: string }) {
  return (
    <button type="button" title={label} aria-label={label} aria-pressed={pressed} disabled={disabled} onClick={onClick} data-testid={testId} className="grid h-7 w-7 flex-none place-items-center rounded-lg text-fg-3 opacity-70 transition hover:bg-surface hover:text-fg group-hover:opacity-100 disabled:opacity-40">
      {children}
    </button>
  );
}
