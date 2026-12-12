"use client";

import { ArrowLeft, ArrowRight, Eye, EyeOff, GripVertical, ImagePlus, LoaderCircle, Pencil, Star, Trash2, X } from "lucide-react";
import { type ReactNode, useMemo, useRef, useState, useTransition } from "react";
import { removeCarouselPhoto, reorderCarouselPhotos, updateCarouselPhoto, uploadCarouselPhoto } from "@/app/(backoffice)/catalogo/productos/carousel-actions";
import { Button } from "@/components/ui/Button";
import { InfoTip } from "@/components/ui/InfoTip";
import { SidePanel } from "@/components/ui/SidePanel";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { toast } from "@/components/ui/Toast";
import { CAROUSEL_LIMIT, carouselOrder, PHOTO_ACCEPT, PHOTO_MAX_BYTES, photoPreviewSrc, suggestedAlt, visibleCount, type CarouselPhoto, type PhotoRule } from "@/lib/carousel";
import { cn } from "@/lib/cn";
import { PhotoAdviceNotice } from "./PhotoAdvice";

interface Staged {
  key: string;
  file: File;
  preview: string;
  alt: string;
  visible: boolean;
  error: string | null;
}

interface CarouselEditorProps {
  code: string;
  productName: string;
  photos: CarouselPhoto[];
  canEdit: boolean;
  publicHref?: string | null;
  photoRule?: PhotoRule | null;
  forSite?: boolean;
}

export function CarouselEditor({ code, productName, photos: initial, canEdit, publicHref, photoRule, forSite = false }: CarouselEditorProps) {
  const [photos, setPhotos] = useState(() => carouselOrder(initial));
  const [source, setSource] = useState(initial);
  if (source !== initial) {
    setSource(initial);
    setPhotos(carouselOrder(initial));
  }
  const [staged, setStaged] = useState<Staged[]>([]);
  const [editing, setEditing] = useState<CarouselPhoto | null>(null);
  const [removing, setRemoving] = useState<CarouselPhoto | null>(null);
  const [draftAlt, setDraftAlt] = useState("");
  const [busy, setBusy] = useState<string | null>(null);
  const [dragging, setDragging] = useState<string | null>(null);
  const [over, setOver] = useState<string | null>(null);
  const [pending, start] = useTransition();
  const input = useRef<HTMLInputElement>(null);
  const shown = visibleCount(photos);
  const room = CAROUSEL_LIMIT - photos.length;

  const pick = (files: FileList | null) => {
    if (!files) return;
    const chosen = Array.from(files).slice(0, Math.max(0, room));
    if (files.length > chosen.length) toast(`Solo caben ${CAROUSEL_LIMIT} fotos por producto; se tomaron las primeras ${chosen.length}.`, "warn");
    setStaged(chosen.map((file, index) => ({ key: `${Date.now()}-${index}`, file, preview: URL.createObjectURL(file), alt: suggestedAlt(file.name), visible: true, error: file.size > PHOTO_MAX_BYTES ? "Pesa más de 5 MB." : null })));
  };

  const closeStaged = () => {
    staged.forEach((item) => URL.revokeObjectURL(item.preview));
    setStaged([]);
  };

  const patchStaged = (key: string, changes: Partial<Staged>) => setStaged((items) => items.map((item) => (item.key === key ? { ...item, ...changes } : item)));

  const uploadAll = () => {
    const ready = staged.filter((item) => item.error === null || item.error === "Describe la foto en al menos 3 letras.");
    const missing = ready.filter((item) => item.alt.trim().length < 3);
    if (missing.length) {
      missing.forEach((item) => patchStaged(item.key, { error: "Describe la foto en al menos 3 letras." }));
      return;
    }
    start(async () => {
      const added: CarouselPhoto[] = [];
      const left: Staged[] = [];
      for (const item of ready) {
        const form = new FormData();
        form.set("code", code);
        form.set("file", item.file);
        form.set("alt_text", item.alt.trim());
        form.set("is_visible", item.visible ? "1" : "0");
        const result = await uploadCarouselPhoto(form);
        if (result.ok && result.photo) {
          added.push(result.photo);
          URL.revokeObjectURL(item.preview);
        } else left.push({ ...item, error: result.message });
      }
      if (added.length) {
        setPhotos((current) => carouselOrder([...current, ...added]));
        toast(added.length === 1 ? "Foto agregada al carrusel." : `${added.length} fotos agregadas al carrusel.`);
      }
      setStaged(left);
    });
  };

  const apply = (photo: CarouselPhoto, changes: Parameters<typeof updateCarouselPhoto>[2], success: string) => {
    setBusy(photo.id);
    start(async () => {
      const result = await updateCarouselPhoto(code, photo.id, changes);
      setBusy(null);
      if (!result.ok || !result.photo) {
        toast(result.message ?? "No pudimos guardar el cambio.", "bad");
        return;
      }
      const updated = result.photo;
      setPhotos((current) => carouselOrder(current.map((item) => (item.id === updated.id ? updated : changes.is_main ? { ...item, is_main: false } : item))));
      toast(success);
    });
  };

  const reorder = (photo: CarouselPhoto, target: number) => {
    const from = photos.findIndex((item) => item.id === photo.id);
    if (from < 0 || photo.is_main || target === from || photos[target]?.is_main) return;
    const next = [...photos];
    next.splice(from, 1);
    next.splice(target, 0, photo);
    const previous = photos;
    setPhotos(next);
    setBusy(photo.id);
    start(async () => {
      const result = await reorderCarouselPhotos(code, next.map((item) => item.id));
      setBusy(null);
      if (!result.ok || !result.photos) {
        setPhotos(previous);
        toast(result.message ?? "No pudimos mover la foto.", "bad");
        return;
      }
      setPhotos(carouselOrder(result.photos));
      toast("Orden del carrusel guardado.");
    });
  };

  const move = (photo: CarouselPhoto, direction: -1 | 1) => reorder(photo, photos.findIndex((item) => item.id === photo.id) + direction);

  const drop = (targetId: string) => {
    const dragged = photos.find((item) => item.id === dragging);
    setDragging(null);
    setOver(null);
    if (!dragged) return;
    reorder(dragged, photos.findIndex((item) => item.id === targetId));
  };

  const canDrag = (photo: CarouselPhoto) => canEdit && !photo.is_main && !pending;

  const remove = (photo: CarouselPhoto) => {
    setRemoving(null);
    setBusy(photo.id);
    start(async () => {
      const result = await removeCarouselPhoto(code, photo.id);
      setBusy(null);
      if (!result.ok) {
        toast(result.message ?? "No pudimos quitar la foto.", "bad");
        return;
      }
      setPhotos((current) => current.filter((item) => item.id !== photo.id));
      toast("Foto quitada del carrusel.");
    });
  };

  const saveAlt = () => {
    if (!editing) return;
    if (draftAlt.trim().length < 3) {
      toast("Describe la foto en al menos 3 letras.", "warn");
      return;
    }
    apply(editing, { alt_text: draftAlt.trim() }, "Descripción guardada.");
    setEditing(null);
  };

  const status = useMemo(() => (shown > 0 ? { tone: "ok", title: `Carrusel activo · ${shown} ${shown === 1 ? "foto visible" : "fotos visibles"}`, text: "La página pública del producto muestra estas fotos en el carrusel, con la portada primero." } : { tone: "idle", title: "Sin carrusel todavía", text: "Mientras no haya fotos visibles, la página pública muestra la ilustración generada para el producto." }), [shown]);

  return (
    <div data-testid="carousel-editor" className="flex flex-col gap-4">
      <div className={cn("flex flex-wrap items-center gap-3 rounded-[14px] border px-4 py-3", status.tone === "ok" ? "border-[color-mix(in_srgb,var(--ok)_35%,var(--line))] bg-[color-mix(in_srgb,var(--ok)_7%,var(--surface))]" : "border-line bg-surface-2")}>
        <span className={cn("grid h-9 w-9 flex-none place-items-center rounded-[11px]", status.tone === "ok" ? "bg-[color-mix(in_srgb,var(--ok)_16%,transparent)] text-ok" : "bg-surface text-fg-3")}>
          {status.tone === "ok" ? <Eye size={17} /> : <EyeOff size={17} />}
        </span>
        <span className="min-w-0 flex-1 text-[13px]">
          <b className="block font-semibold">{status.title}</b>
          <span className="text-fg-3">{status.text}</span>
        </span>
        {publicHref && shown > 0 && (
          <a href={publicHref} target="_blank" rel="noreferrer" className="rounded-lg px-2.5 py-1.5 text-[12.5px] font-semibold text-accent transition hover:bg-surface">
            Ver en el sitio
          </a>
        )}
      </div>

      <PhotoAdviceNotice visible={shown} rule={photoRule} forSite={forSite} />

      {canEdit && photos.length > 2 && <p className="-mb-1 text-[12px] text-fg-3">Arrastra una foto para cambiar su lugar, o usa las flechas. La portada siempre va primero.</p>}

      <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
        {photos.map((photo, index) => (
          <li
            key={photo.id}
            data-testid={`carousel-photo:${photo.id}`}
            draggable={canDrag(photo)}
            onDragStart={(event) => {
              event.dataTransfer.effectAllowed = "move";
              event.dataTransfer.setData("text/plain", photo.id);
              setDragging(photo.id);
            }}
            onDragOver={(event) => {
              if (!dragging || photo.is_main || dragging === photo.id) return;
              event.preventDefault();
              event.dataTransfer.dropEffect = "move";
              if (over !== photo.id) setOver(photo.id);
            }}
            onDragLeave={() => over === photo.id && setOver(null)}
            onDrop={(event) => {
              event.preventDefault();
              drop(photo.id);
            }}
            onDragEnd={() => {
              setDragging(null);
              setOver(null);
            }}
            className={cn(
              "lift group relative overflow-hidden rounded-[14px] border bg-surface transition",
              photo.is_visible ? "border-line" : "border-dashed border-line opacity-80",
              canDrag(photo) && "cursor-grab active:cursor-grabbing",
              dragging === photo.id && "opacity-40",
              over === photo.id && "border-accent shadow-[0_0_0_2px_var(--accent)]",
            )}
          >
            <div className="relative aspect-[4/3] overflow-hidden bg-surface-2">
              <span role="img" aria-label={photo.alt_text} className={cn("absolute inset-0 bg-cover bg-center transition-transform duration-500 group-hover:scale-105", !photo.is_visible && "grayscale")} style={{ backgroundImage: `url(${JSON.stringify(photoPreviewSrc(code, photo.url))})` }} />
              <span className="absolute left-2 top-2 flex gap-1.5">
                {photo.is_main && <span className="inline-flex items-center gap-1 rounded-full bg-[rgb(14_17_32/0.65)] px-2 py-0.5 text-[11px] font-semibold text-white backdrop-blur"><Star size={11} className="fill-current" />Portada</span>}
                {!photo.is_visible && <span className="inline-flex items-center gap-1 rounded-full bg-[rgb(14_17_32/0.65)] px-2 py-0.5 text-[11px] font-semibold text-white backdrop-blur"><EyeOff size={11} />Oculta</span>}
              </span>
              <span className="absolute right-2 top-2 inline-flex items-center gap-1 rounded-full bg-[rgb(14_17_32/0.55)] px-2 py-0.5 text-[11px] font-semibold tabular-nums text-white">
                {canDrag(photo) && <GripVertical size={11} aria-hidden />}
                {index + 1}
              </span>
              {busy === photo.id && <span className="absolute inset-0 grid place-items-center bg-[rgb(14_17_32/0.35)] text-white"><LoaderCircle size={20} className="animate-spin" /></span>}
            </div>
            <div className="flex flex-col gap-2 p-3">
              <p className="line-clamp-2 min-h-[2.4em] text-[12.5px] font-medium leading-snug text-fg">{photo.alt_text}</p>
              {canEdit && (
                <div className="flex items-center justify-between gap-1">
                  <div className="flex items-center gap-0.5">
                    <IconButton label="Mover a la izquierda" disabled={pending || photo.is_main || index <= 1} onClick={() => move(photo, -1)}><ArrowLeft size={14} /></IconButton>
                    <IconButton label="Mover a la derecha" disabled={pending || photo.is_main || index === photos.length - 1} onClick={() => move(photo, 1)}><ArrowRight size={14} /></IconButton>
                    <IconButton label="Editar descripción" disabled={pending} onClick={() => { setEditing(photo); setDraftAlt(photo.alt_text); }}><Pencil size={14} /></IconButton>
                    {!photo.is_main && <IconButton label="Usar como portada" disabled={pending} onClick={() => apply(photo, { is_main: true }, "Portada actualizada.")}><Star size={14} /></IconButton>}
                    <IconButton label="Quitar del carrusel" disabled={pending} onClick={() => setRemoving(photo)} danger><Trash2 size={14} /></IconButton>
                  </div>
                  <button type="button" role="switch" aria-checked={photo.is_visible} aria-label={photo.is_visible ? "Ocultar en el sitio" : "Mostrar en el sitio"} title={photo.is_visible ? "Visible en el sitio" : "Oculta en el sitio"} disabled={pending} onClick={() => apply(photo, { is_visible: !photo.is_visible }, photo.is_visible ? "La foto ya no se ve en el sitio." : "La foto se ve en el carrusel del sitio.")} data-testid={`carousel-visible:${photo.id}`} className={cn("relative h-5 w-9 flex-none rounded-full transition disabled:opacity-60", photo.is_visible ? "bg-ok" : "bg-line")}>
                    <span className={cn("absolute top-0.5 h-4 w-4 rounded-full bg-white shadow transition-all", photo.is_visible ? "left-[18px]" : "left-0.5")} />
                  </button>
                </div>
              )}
            </div>
          </li>
        ))}
        {canEdit && room > 0 && (
          <li>
            <button type="button" onClick={() => input.current?.click()} disabled={pending} data-testid="carousel-upload" className="group grid h-full min-h-[190px] w-full place-items-center rounded-[14px] border border-dashed border-line p-4 text-fg-3 transition hover:-translate-y-0.5 hover:border-accent hover:bg-[color-mix(in_srgb,var(--accent)_5%,var(--surface))] hover:text-accent disabled:opacity-60">
              <span className="grid justify-items-center gap-2 text-center text-[12.5px]">
                <span className="grid h-11 w-11 place-items-center rounded-[12px] bg-[color-mix(in_srgb,var(--accent)_12%,var(--surface))] text-accent transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110"><ImagePlus size={19} /></span>
                <b className="font-semibold text-fg">Subir fotos</b>
                <span>Puedes elegir varias a la vez</span>
              </span>
            </button>
          </li>
        )}
      </ul>
      {photos.length === 0 && !canEdit && <p className="text-[13px] text-fg-3">Este producto todavía no tiene fotos para su carrusel.</p>}
      <p className="text-[12px] text-fg-3">
        JPG, PNG o WebP de hasta 5 MB, máximo {CAROUSEL_LIMIT} por producto. Mejor horizontales de 1600 px o más. La descripción se muestra sobre la foto en el carrusel y la leen los buscadores y lectores de pantalla.
      </p>
      <input ref={input} type="file" multiple accept={PHOTO_ACCEPT} className="hidden" onChange={(event) => { pick(event.target.files); event.target.value = ""; }} />

      <SidePanel open={staged.length > 0} onOpenChange={(open) => !open && !pending && closeStaged()} title="Fotos para el carrusel" description={`Describe cada foto de ${productName} y elige si se muestra ya en la página pública.`}
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="ghost" onClick={closeStaged} disabled={pending}>Cancelar</Button>
            <Button variant="primary" onClick={uploadAll} disabled={pending || staged.every((item) => item.error === "Pesa más de 5 MB.")} data-testid="carousel-upload-submit">
              {pending ? <LoaderCircle size={15} className="animate-spin" /> : <ImagePlus size={15} />}
              {staged.length === 1 ? "Subir foto" : `Subir ${staged.length} fotos`}
            </Button>
          </div>
        }
      >
        <ul className="flex flex-col gap-4">
          {staged.map((item) => (
            <li key={item.key} className={cn("rounded-[14px] border p-3", item.error ? "border-bad" : "border-line")}>
              <div className="mb-3 flex items-center gap-3">
                <span className="h-16 w-24 flex-none rounded-[10px] bg-surface-2 bg-cover bg-center" style={{ backgroundImage: `url(${JSON.stringify(item.preview)})` }} />
                <span className="min-w-0 flex-1 text-[12.5px]">
                  <b className="block truncate font-semibold">{item.file.name}</b>
                  <span className="text-fg-3">{Math.ceil(item.file.size / 1024)} KB</span>
                </span>
                <button type="button" aria-label={`Descartar ${item.file.name}`} onClick={() => { URL.revokeObjectURL(item.preview); setStaged((items) => items.filter((other) => other.key !== item.key)); }} className="grid h-8 w-8 place-items-center rounded-lg text-fg-3 transition hover:bg-surface-2 hover:text-fg"><X size={15} /></button>
              </div>
              <TextField label="Descripción" value={item.alt} placeholder="Qué se ve en la foto, por ejemplo: Laguna Humantay al amanecer" maxLength={200} onChange={(event) => patchStaged(item.key, { alt: event.target.value, error: item.error === "Pesa más de 5 MB." ? item.error : null })} />
              <div className="mt-3">
                <SwitchField label="Visible en el sitio" name={`visible-${item.key}`} checked={item.visible} onCheckedChange={(checked) => patchStaged(item.key, { visible: checked })} hint={item.visible ? "Entra al carrusel apenas se sube." : "Se guarda en la ficha, pero el público no la ve."} />
              </div>
              {item.error && <p className="mt-2 text-[12.5px] font-semibold text-bad">{item.error}</p>}
            </li>
          ))}
        </ul>
      </SidePanel>

      <SidePanel open={editing !== null} onOpenChange={(open) => !open && setEditing(null)} title="Descripción de la foto" description={<span className="inline-flex items-center gap-1.5">Se muestra sobre la foto en el carrusel. <InfoTip>También es el texto alternativo que leen Google y los lectores de pantalla.</InfoTip></span>}
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="ghost" onClick={() => setEditing(null)}>Cancelar</Button>
            <Button variant="primary" onClick={saveAlt} disabled={pending}>Guardar</Button>
          </div>
        }
      >
        {editing && (
          <div className="flex flex-col gap-4">
            <span className="aspect-[4/3] w-full rounded-[14px] bg-surface-2 bg-cover bg-center" style={{ backgroundImage: `url(${JSON.stringify(photoPreviewSrc(code, editing.url))})` }} />
            <TextField label="Descripción" value={draftAlt} maxLength={200} onChange={(event) => setDraftAlt(event.target.value)} />
          </div>
        )}
      </SidePanel>

      <SidePanel open={removing !== null} onOpenChange={(open) => !open && setRemoving(null)} title="Quitar la foto del carrusel" description={removing?.uploaded ? "El archivo subido se borra y no se puede recuperar." : "Se quita el enlace de la galería del producto."}
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="ghost" onClick={() => setRemoving(null)}>Cancelar</Button>
            <Button variant="primary" onClick={() => removing && remove(removing)} disabled={pending} data-testid="carousel-remove-confirm"><Trash2 size={15} />Quitar foto</Button>
          </div>
        }
      >
        {removing && (
          <div className="flex flex-col gap-3">
            <span className="aspect-[4/3] w-full rounded-[14px] bg-surface-2 bg-cover bg-center" style={{ backgroundImage: `url(${JSON.stringify(photoPreviewSrc(code, removing.url))})` }} />
            <p className="text-[13.5px] font-medium">{removing.alt_text}</p>
            {removing.is_main && photos.length > 1 && <p className="text-[12.5px] text-warn">Es la portada: primero marca otra foto como portada.</p>}
          </div>
        )}
      </SidePanel>
    </div>
  );
}

function IconButton({ label, onClick, disabled, danger, children }: { label: string; onClick: () => void; disabled?: boolean; danger?: boolean; children: ReactNode }) {
  return (
    <button type="button" aria-label={label} title={label} onClick={onClick} disabled={disabled} className={cn("grid h-7 w-7 place-items-center rounded-lg text-fg-3 transition hover:bg-surface-2 disabled:pointer-events-none disabled:opacity-35", danger ? "hover:text-bad" : "hover:text-fg")}>
      {children}
    </button>
  );
}
