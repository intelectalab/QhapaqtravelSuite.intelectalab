"use client";

import { ArrowDown, ArrowUp, Check, ExternalLink, Eye, EyeOff, ImagePlus, Link2, LoaderCircle, Pencil, Plus, Trash2 } from "lucide-react";
import { useRef, useState, useTransition, type ReactNode } from "react";
import { deleteSiteImage, uploadSiteImage } from "@/app/(backoffice)/admin/personalizacion/actions";
import { Button } from "@/components/ui/Button";
import { Select } from "@/components/ui/Select";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { cn } from "@/lib/cn";
import { isSitePage, newLinkId, type SiteImage, type SiteLink, type SiteLocalized } from "@/lib/site-design";

export function Segmented<T extends string>({ label, value, options, onChange, hint, testId, disabled = false }: { label: string; value: T; options: { value: T; label: string }[]; onChange: (value: T) => void; hint?: string; testId?: string; disabled?: boolean }) {
  return (
    <fieldset disabled={disabled}>
      <legend className="mb-1.5 text-[13px] font-semibold text-fg">{label}</legend>
      {hint && <p className="-mt-1 mb-2 text-[12.5px] text-fg-3">{hint}</p>}
      <div role="radiogroup" aria-label={label} data-testid={testId} data-value={value} className="grid gap-1 rounded-control bg-surface-2 p-1" style={{ gridTemplateColumns: `repeat(${options.length}, minmax(0, 1fr))` }}>
        {options.map((option) => (
          <button
            key={option.value}
            type="button"
            role="radio"
            aria-checked={value === option.value}
            data-testid={testId ? `${testId}:${option.value}` : undefined}
            onClick={() => onChange(option.value)}
            className={cn("min-h-9 rounded-[10px] px-2 py-1.5 text-[12.5px] font-semibold transition", value === option.value ? "bg-surface text-fg shadow-[0_2px_8px_-4px_rgb(14_17_32/0.35)]" : "text-fg-3 hover:text-fg")}
          >
            {option.label}
          </button>
        ))}
      </div>
    </fieldset>
  );
}

export function OptionTile({ selected, onClick, title, hint, children, testId }: { selected: boolean; onClick: () => void; title: string; hint?: string; children?: ReactNode; testId?: string }) {
  return (
    <button
      type="button"
      role="radio"
      aria-checked={selected}
      onClick={onClick}
      data-testid={testId}
      className={cn("group relative flex flex-col gap-2 rounded-[14px] border p-3 text-left transition duration-200 hover:-translate-y-0.5", selected ? "border-accent bg-[color-mix(in_srgb,var(--accent)_6%,transparent)] shadow-[0_8px_20px_-14px_var(--accent)]" : "border-line hover:border-[color-mix(in_srgb,var(--accent)_35%,transparent)]")}
    >
      {children}
      <span className="flex items-center gap-1.5 text-[13px] font-semibold text-fg">
        {title}
        {selected && <Check size={14} className="text-accent" strokeWidth={3} />}
      </span>
      {hint && <span className="-mt-1.5 text-[11.5px] leading-snug text-fg-3">{hint}</span>}
    </button>
  );
}

export function OrderedToggles<T extends string, I extends { id: T; visible: boolean } = { id: T; visible: boolean }>({ items, labels, hints, onChange, testId, locked = [], actions, detail }: { items: I[]; labels: Record<T, string>; hints?: Partial<Record<T, string>>; onChange: (items: I[]) => void; testId: string; locked?: T[]; actions?: (item: I, index: number) => ReactNode; detail?: (item: I, index: number) => ReactNode }) {
  const move = (index: number, delta: number) => {
    const next = [...items];
    const [item] = next.splice(index, 1);
    next.splice(index + delta, 0, item);
    onChange(next);
  };
  return (
    <ol className="grid grid-cols-1 gap-2" data-testid={testId}>
      {items.map((item, index) => (
        <li key={item.id} data-testid={`${testId}:${item.id}`} className={cn("min-w-0 rounded-[14px] border border-line bg-surface transition hover:border-[color-mix(in_srgb,var(--accent)_30%,transparent)]", !item.visible && "bg-surface-2/60")}>
          <div className="flex min-w-0 items-center gap-2 py-2.5 pl-3 pr-2">
            <span className="grid h-7 w-7 flex-none place-items-center rounded-lg bg-surface-2 text-[12px] font-bold tabular-nums text-fg-3">{index + 1}</span>
            <span className="min-w-0 flex-1">
              <b className={cn("block break-words text-[13.5px] font-semibold leading-snug", !item.visible && "text-fg-3 line-through decoration-fg-3/40")}>{labels[item.id]}</b>
              {hints?.[item.id] && <span className="mt-0.5 block break-words text-[12px] leading-snug text-fg-3">{hints[item.id]}</span>}
            </span>
            <button type="button" disabled={index === 0} onClick={() => move(index, -1)} aria-label={`Subir ${labels[item.id]}`} className="grid h-8 w-8 flex-none place-items-center rounded-lg text-fg-3 transition hover:bg-surface-2 hover:text-fg disabled:opacity-30">
              <ArrowUp size={15} />
            </button>
            <button type="button" disabled={index === items.length - 1} onClick={() => move(index, 1)} aria-label={`Bajar ${labels[item.id]}`} className="grid h-8 w-8 flex-none place-items-center rounded-lg text-fg-3 transition hover:bg-surface-2 hover:text-fg disabled:opacity-30">
              <ArrowDown size={15} />
            </button>
            <button
              type="button"
              disabled={locked.includes(item.id)}
              onClick={() => onChange(items.map((current) => (current.id === item.id ? { ...current, visible: !current.visible } : current)))}
              aria-pressed={item.visible}
              aria-label={item.visible ? `Ocultar ${labels[item.id]}` : `Mostrar ${labels[item.id]}`}
              title={item.visible ? "Visible. Clic para ocultar" : "Oculta. Clic para mostrar"}
              data-testid={`${testId}:${item.id}:toggle`}
              className={cn("grid h-8 w-8 flex-none place-items-center rounded-lg transition disabled:opacity-40", item.visible ? "bg-[color-mix(in_srgb,var(--ok)_12%,transparent)] text-ok" : "bg-surface-2 text-fg-3 hover:text-fg")}
            >
              {item.visible ? <Eye size={15} /> : <EyeOff size={15} />}
            </button>
            {actions?.(item, index)}
          </div>
          {detail?.(item, index)}
        </li>
      ))}
    </ol>
  );
}

export function LinkListEditor({ items, pages, onChange, testId, errors, errorPrefix, maxCustom, maxItems, labelMax, pickPages = false }: { items: SiteLink[]; pages: { value: string; label: string; hint: string }[]; onChange: (items: SiteLink[]) => void; testId: string; errors: Record<string, string>; errorPrefix: string; maxCustom: number; maxItems: number; labelMax: number; pickPages?: boolean }) {
  const [editing, setEditing] = useState<string | null>(null);
  const pageLabel = Object.fromEntries(pages.map((page) => [page.value, page.label]));
  const pageHint = Object.fromEntries(pages.map((page) => [page.value, page.hint]));
  const custom = items.filter((item) => !isSitePage(item.id)).length;
  const labels = Object.fromEntries(items.map((item) => [item.id, isSitePage(item.id) ? (pageLabel[item.id] ?? item.id) : item.label?.es || "Enlace sin texto"]));
  const hints = Object.fromEntries(items.map((item) => [item.id, isSitePage(item.id) ? pageHint[item.id] : item.href || "Sin destino"]));
  const missing = pages.filter((page) => !items.some((item) => item.id === page.value)).map((page) => ({ value: page.value, label: page.label, hint: page.hint }));
  const full = items.length >= maxItems;
  const canAddCustom = custom < maxCustom && !full;
  const errorAt = (index: number, field: string) => errors[`${errorPrefix}.${index}.${field}`];
  const failing = (index: number) => ["label.es", "label.en", "href", "id"].some((field) => errorAt(index, field));
  const update = (id: string, recipe: (link: SiteLink) => SiteLink) => onChange(items.map((item) => (item.id === id ? recipe(item) : item)));
  const remove = (id: string) => onChange(items.filter((item) => item.id !== id));

  const addCustom = () => {
    const id = newLinkId();
    onChange([...items, { id, visible: true, label: { es: "Nuevo enlace", en: "" }, href: "/" }]);
    setEditing(id);
  };

  return (
    <div className="grid gap-3">
      <OrderedToggles
        items={items}
        labels={labels}
        hints={hints}
        testId={testId}
        onChange={onChange}
        actions={(item) => (
          <>
            {!isSitePage(item.id) && (
              <button type="button" onClick={() => setEditing(editing === item.id ? null : item.id)} aria-expanded={editing === item.id} aria-label={`Editar ${labels[item.id]}`} title="Editar el texto y el destino" data-testid={`${testId}:${item.id}:edit`} className={cn("grid h-8 w-8 flex-none place-items-center rounded-lg transition", editing === item.id ? "bg-surface-2 text-fg" : "text-fg-3 hover:bg-surface-2 hover:text-fg")}>
                <Pencil size={14} />
              </button>
            )}
            {(pickPages || !isSitePage(item.id)) && (
              <button type="button" onClick={() => remove(item.id)} aria-label={`Quitar ${labels[item.id]}`} title="Quitar de la lista" data-testid={`${testId}:${item.id}:remove`} className="grid h-8 w-8 flex-none place-items-center rounded-lg text-fg-3 transition hover:bg-[color-mix(in_srgb,var(--bad)_10%,transparent)] hover:text-bad">
                <Trash2 size={14} />
              </button>
            )}
          </>
        )}
        detail={(item, index) =>
          !isSitePage(item.id) && (editing === item.id || failing(index)) ? (
            <div className="grid gap-3 border-t border-line px-3 pb-3.5 pt-3 sm:grid-cols-2">
              <TextField label="Texto en español" name={`${testId}_${item.id}_es`} value={item.label?.es ?? ""} maxLength={labelMax} error={errorAt(index, "label.es")} hint={<CharCount value={item.label?.es ?? ""} max={labelMax} />} onChange={(event) => update(item.id, (link) => ({ ...link, label: { es: event.target.value, en: link.label?.en ?? "" } }))} />
              <TextField label="Texto en inglés" name={`${testId}_${item.id}_en`} value={item.label?.en ?? ""} maxLength={labelMax} placeholder={item.label?.es || "Igual que en español"} error={errorAt(index, "label.en")} hint="Si lo dejas vacío, se usa el de español." onChange={(event) => update(item.id, (link) => ({ ...link, label: { es: link.label?.es ?? "", en: event.target.value } }))} />
              <div className="sm:col-span-2">
                <TextField label="A dónde lleva" name={`${testId}_${item.id}_href`} value={item.href ?? ""} maxLength={200} placeholder="/tours/machu-picchu o https://…" icon={item.href?.startsWith("https://") ? <ExternalLink size={15} /> : <Link2 size={15} />} error={errorAt(index, "href")} hint="Una página de tu sitio, empezando con /, o una dirección completa con https://. Las direcciones externas se abren en otra pestaña." onChange={(event) => update(item.id, (link) => ({ ...link, href: event.target.value.trim() }))} />
              </div>
            </div>
          ) : null
        }
      />
      <div className="flex flex-wrap items-center gap-2">
        {pickPages ? (
          <Select value="" options={missing} placeholder={full ? `Lista completa: ${maxItems} enlaces` : "Agregar un enlace"} disabled={full} ariaLabel="Agregar un enlace" testId={`${testId}:add`} onChange={(value) => value && onChange([...items, { id: value, visible: true }])} onAdd={canAddCustom ? addCustom : undefined} addLabel="Enlace propio" className="min-w-[240px] flex-1" />
        ) : (
          <Button size="sm" icon={<Plus size={14} />} onClick={addCustom} disabled={!canAddCustom} data-testid={`${testId}:add-custom`}>
            Agregar enlace propio
          </Button>
        )}
        <span className="text-[12px] text-fg-3">{pickPages ? `${items.length} de ${maxItems} enlaces` : `${custom} de ${maxCustom} enlaces propios`}</span>
      </div>
      {errors[errorPrefix] && <p className="text-[12.5px] font-semibold text-bad">{errors[errorPrefix]}</p>}
    </div>
  );
}

export function LocalizedFields({ label, name, value, max, onChange, errors = {}, long = false, placeholder, hint }: { label: string; name: string; value: SiteLocalized; max: number; onChange: (value: SiteLocalized) => void; errors?: { es?: string; en?: string }; long?: boolean; placeholder?: string; hint?: string }) {
  const spanish = { label: `${label} en español`, name: `${name}_es`, value: value.es, maxLength: max, placeholder, error: errors.es, hint: hint ?? <CharCount value={value.es} max={max} />, onChange: (event: { target: { value: string } }) => onChange({ ...value, es: event.target.value }) };
  const english = { label: `${label} en inglés`, name: `${name}_en`, value: value.en, maxLength: max, placeholder: value.es || "Igual que en español", error: errors.en, hint: "Si lo dejas vacío, se usa el de español.", onChange: (event: { target: { value: string } }) => onChange({ ...value, en: event.target.value }) };
  return long ? (
    <div className="grid gap-3">
      <TextArea {...spanish} rows={4} />
      <TextArea {...english} rows={3} />
    </div>
  ) : (
    <div className="grid gap-3 sm:grid-cols-2">
      <TextField {...spanish} />
      <TextField {...english} />
    </div>
  );
}

export function CharCount({ value, max }: { value: string; max: number }) {
  const near = value.length > max * 0.9;
  return <span className={cn("text-[11.5px] tabular-nums", value.length > max ? "font-semibold text-bad" : near ? "text-warn" : "text-fg-3")}>{value.length}/{max}</span>;
}

export function ImagePicker({ label, hint, value, onChange, images, onImagesChange, imageHref, testId, fit = "cover", backdrop = "claro", note = "JPG, PNG o WebP de hasta 4 MB. Para la portada, mejor horizontal de 1600 px o más.", vector = false }: { label: string; hint?: string; value: string | null; onChange: (id: string | null) => void; images: SiteImage[]; onImagesChange: (images: SiteImage[]) => void; imageHref: (id: string) => string; testId: string; fit?: "cover" | "contain"; backdrop?: "claro" | "oscuro"; note?: string; vector?: boolean }) {
  const shown = fit === "contain" ? cn("bg-contain bg-no-repeat bg-center bg-origin-content p-1.5", backdrop === "oscuro" ? "bg-menu" : "bg-surface-2") : "bg-cover bg-center bg-surface-2";
  const [open, setOpen] = useState(value === null);
  const [message, setMessage] = useState<string | null>(null);
  const [pending, start] = useTransition();
  const input = useRef<HTMLInputElement>(null);
  const selected = images.find((image) => image.id === value) ?? null;

  const upload = (file: File) => {
    setMessage(null);
    const form = new FormData();
    form.set("file", file);
    start(async () => {
      const result = await uploadSiteImage(form);
      if (!result.ok) {
        setMessage(result.message);
        return;
      }
      onImagesChange([result.image, ...images]);
      onChange(result.image.id);
      setOpen(false);
    });
  };

  const remove = (id: string) => {
    setMessage(null);
    start(async () => {
      const result = await deleteSiteImage(id);
      if (!result.ok) {
        setMessage(result.message);
        return;
      }
      onImagesChange(images.filter((image) => image.id !== id));
    });
  };

  return (
    <div data-testid={testId}>
      <p className="mb-1.5 text-[13px] font-semibold text-fg">{label}</p>
      {hint && <p className="-mt-1 mb-2 text-[12.5px] text-fg-3">{hint}</p>}
      {selected && (
        <div className="flex items-center gap-3 rounded-[14px] border border-line p-2">
          <span className={cn("h-14 w-24 flex-none rounded-[10px]", shown)} style={{ backgroundImage: `url(${imageHref(selected.id)})` }} />
          <span className="min-w-0 flex-1 text-[12.5px]">
            <b className="block truncate font-semibold">{selected.name}</b>
            <span className="text-fg-3">{selected.width && selected.height ? `${selected.width} × ${selected.height} px` : "Imagen"}</span>
          </span>
          <button type="button" onClick={() => setOpen(!open)} className="rounded-lg px-2.5 py-1.5 text-[12.5px] font-semibold text-accent transition hover:bg-surface-2">
            {open ? "Cerrar" : "Cambiar"}
          </button>
          <button type="button" onClick={() => onChange(null)} className="rounded-lg px-2.5 py-1.5 text-[12.5px] font-semibold text-fg-3 transition hover:bg-surface-2 hover:text-fg">
            Quitar
          </button>
        </div>
      )}
      {(open || !selected) && (
        <div className="mt-2 grid grid-cols-3 gap-2">
          <button type="button" onClick={() => input.current?.click()} disabled={pending} data-testid={`${testId}:upload`} className="grid aspect-[4/3] place-items-center rounded-[12px] border border-dashed border-line text-fg-3 transition hover:border-accent hover:text-accent disabled:opacity-60">
            <span className="grid justify-items-center gap-1 text-[11.5px] font-semibold">
              {pending ? <LoaderCircle size={18} className="animate-spin" /> : <ImagePlus size={18} />}
              {pending ? "Subiendo…" : "Subir imagen"}
            </span>
          </button>
          {images.map((image) => (
            <div key={image.id} className={cn("group relative aspect-[4/3] overflow-hidden rounded-[12px] border-2 transition", image.id === value ? "border-accent" : "border-transparent hover:border-line")}>
              <button type="button" onClick={() => { onChange(image.id); setOpen(false); }} aria-label={`Usar ${image.name}`} className={cn("absolute inset-0 transition-transform duration-300 group-hover:scale-105", shown)} style={{ backgroundImage: `url(${imageHref(image.id)})` }} />
              <button type="button" onClick={() => remove(image.id)} aria-label={`Borrar ${image.name}`} title="Borrar de la galería" className="absolute right-1 top-1 grid h-7 w-7 place-items-center rounded-lg bg-[rgb(14_17_32/0.6)] text-white opacity-0 transition group-hover:opacity-100">
                <Trash2 size={13} />
              </button>
            </div>
          ))}
        </div>
      )}
      <input ref={input} type="file" accept={vector ? "image/jpeg,image/png,image/webp,image/svg+xml,.svg" : "image/jpeg,image/png,image/webp"} className="hidden" onChange={(event) => { const file = event.target.files?.[0]; if (file) upload(file); event.target.value = ""; }} />
      <p className="mt-1.5 text-[12px] text-fg-3">{note}</p>
      {message && <p className="mt-1.5 text-[12.5px] font-semibold text-bad">{message}</p>}
    </div>
  );
}
