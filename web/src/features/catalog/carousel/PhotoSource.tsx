"use client";

import { ImagePlus, Link2, LoaderCircle, RefreshCw, X } from "lucide-react";
import { useRef, useState, useTransition } from "react";
import { uploadCarouselPhoto } from "@/app/(backoffice)/catalogo/productos/carousel-actions";
import { FieldError } from "@/components/ui/FieldError";
import { PHOTO_ACCEPT, PHOTO_MAX_BYTES, photoPreviewSrc, suggestedAlt, uploadKey } from "@/lib/carousel";
import { cn } from "@/lib/cn";

type Source = "file" | "link";

const SOURCES: { value: Source; label: string }[] = [
  { value: "file", label: "Archivo" },
  { value: "link", label: "Enlace" },
];

interface PhotoSourceProps {
  name: string;
  productCode: string | null;
  url: string;
  alt: string;
  visible: boolean;
  error?: string;
  onChange: (patch: { url: string; alt_text?: string }) => void;
  onUploaded?: (lockVersion: number) => void;
}

const isLink = (value: string) => /^https?:\/\/\S+\.\S+/i.test(value.trim());

export function PhotoSource({ name, productCode, url, alt, visible, error, onChange, onUploaded }: PhotoSourceProps) {
  const uploaded = uploadKey(url) !== null;
  const [chosen, setChosen] = useState<Source>(uploaded || (!url && productCode) ? "file" : "link");
  const source: Source = url ? (uploaded ? "file" : "link") : chosen;
  const [kept, setKept] = useState<Record<Source, string>>({ file: uploaded ? url : "", link: uploaded ? "" : url });
  const [problem, setProblem] = useState<string | null>(null);
  const [pending, start] = useTransition();
  const input = useRef<HTMLInputElement>(null);

  const choose = (next: Source) => {
    if (next === source) return;
    setKept((current) => ({ ...current, [source]: url }));
    setChosen(next);
    setProblem(null);
    onChange({ url: kept[next] });
  };

  const upload = (file: File | undefined) => {
    if (input.current) input.current.value = "";
    if (!file || !productCode) return;
    if (file.size > PHOTO_MAX_BYTES) {
      setProblem("La foto pesa más de 5 MB. Redúcela y vuelve a intentarlo.");
      return;
    }
    const description = alt.trim().length >= 3 ? alt.trim() : suggestedAlt(file.name) || "Foto del producto";
    start(async () => {
      const form = new FormData();
      form.set("code", productCode);
      form.set("file", file);
      form.set("alt_text", description);
      form.set("is_visible", visible ? "1" : "0");
      form.set("wizard", "1");
      const result = await uploadCarouselPhoto(form);
      if (!result.ok || !result.photo) {
        setProblem(result.message ?? "No pudimos subir la foto.");
        return;
      }
      setProblem(null);
      onChange({ url: result.photo.url, ...(alt.trim().length >= 3 ? {} : { alt_text: description }) });
      if (result.lockVersion !== undefined) onUploaded?.(result.lockVersion);
    });
  };

  const message = problem ?? error;

  return (
    <div data-testid={`field:${name}`}>
      <div className="mb-1.5 flex h-5 items-center justify-between gap-2">
        <span className="text-[13px] font-semibold text-fg">Foto</span>
        <div role="radiogroup" aria-label="Origen de la foto" className="flex gap-0.5 rounded-[9px] bg-surface-2 p-0.5">
          {SOURCES.map((option) => (
            <button
              key={option.value}
              type="button"
              role="radio"
              aria-checked={source === option.value}
              data-testid={`${name}:${option.value}`}
              onClick={() => choose(option.value)}
              className={cn("rounded-[6px] px-2.5 text-[11px] leading-4 font-semibold transition", source === option.value ? "bg-surface text-fg shadow-sm" : "text-fg-3 hover:text-fg")}
            >
              {option.label}
            </button>
          ))}
        </div>
      </div>
      <input ref={input} type="file" accept={PHOTO_ACCEPT} className="sr-only" tabIndex={-1} aria-hidden onChange={(event) => upload(event.target.files?.[0])} />
      {source === "link" ? (
        <div className={cn("flex h-12 items-center gap-2.5 rounded-control border bg-surface px-2 transition focus-within:border-accent focus-within:shadow-[0_0_0_3px_color-mix(in_srgb,var(--accent)_14%,transparent)]", message ? "border-bad" : "border-line")}>
          {isLink(url) ? (
            <span className="h-9 w-14 flex-none rounded-[8px] bg-surface-2 bg-cover bg-center" style={{ backgroundImage: `url(${JSON.stringify(url.trim())})` }} />
          ) : (
            <span className="grid h-9 w-9 flex-none place-items-center text-fg-3">
              <Link2 size={16} />
            </span>
          )}
          <input
            type="url"
            name={`${name}.url`}
            aria-label="Enlace de la imagen"
            value={url}
            placeholder="https://"
            onChange={(event) => onChange({ url: event.target.value })}
            className="h-full min-w-0 flex-1 bg-transparent text-[15px] text-fg outline-none placeholder:text-fg-3"
          />
          {url && (
            <button type="button" aria-label="Borrar el enlace" title="Borrar el enlace" onClick={() => { setChosen("link"); onChange({ url: "" }); }} className="grid h-8 w-8 flex-none place-items-center rounded-lg text-fg-3 transition hover:bg-bad/10 hover:text-bad">
              <X size={15} />
            </button>
          )}
        </div>
      ) : !productCode ? (
        <div className="flex h-12 items-center gap-2.5 rounded-control border border-dashed border-line px-3 text-[12.5px] text-fg-3">
          <ImagePlus size={16} className="flex-none" />
          Podrás subir archivos cuando el producto esté creado; mientras tanto usa un enlace.
        </div>
      ) : uploaded ? (
        <div className={cn("flex h-12 items-center gap-3 rounded-control border bg-surface px-2", message ? "border-bad" : "border-line")}>
          <span className="h-9 w-14 flex-none rounded-[8px] bg-surface-2 bg-cover bg-center" style={{ backgroundImage: `url(${JSON.stringify(photoPreviewSrc(productCode, url))})` }} />
          <span className="min-w-0 flex-1 truncate text-[12.5px] text-fg-3">{pending ? "Subiendo la nueva foto…" : `Foto subida${visible ? "" : " · oculta en el sitio"}`}</span>
          {pending ? (
            <LoaderCircle size={16} className="mr-2 flex-none animate-spin text-fg-3" />
          ) : (
            <>
              <button type="button" title="Cambiar por otra foto" onClick={() => input.current?.click()} data-testid={`${name}:replace`} className="inline-flex h-8 flex-none items-center gap-1.5 rounded-lg px-2 text-[12.5px] font-semibold text-fg-3 transition hover:bg-surface-2 hover:text-fg">
                <RefreshCw size={14} />
                Cambiar
              </button>
              <button type="button" aria-label="Quitar la foto" title="Quitar la foto" onClick={() => { setChosen("file"); onChange({ url: "" }); }} data-testid={`${name}:clear`} className="grid h-8 w-8 flex-none place-items-center rounded-lg text-fg-3 transition hover:bg-bad/10 hover:text-bad">
                <X size={15} />
              </button>
            </>
          )}
        </div>
      ) : (
        <button
          type="button"
          disabled={pending}
          onClick={() => input.current?.click()}
          data-testid={`${name}:pick`}
          className={cn("group flex h-12 w-full items-center gap-2.5 rounded-control border border-dashed px-3 text-left transition hover:border-accent hover:bg-[color-mix(in_srgb,var(--accent)_5%,var(--surface))] disabled:opacity-60", message ? "border-bad" : "border-line")}
        >
          {pending ? <LoaderCircle size={16} className="flex-none animate-spin text-accent" /> : <ImagePlus size={16} className="flex-none text-accent transition-transform group-hover:scale-110" />}
          <span className="min-w-0 truncate text-[13px]">
            <b className="font-semibold text-fg">{pending ? "Subiendo…" : "Elegir foto"}</b>
            <span className="text-fg-3"> · JPG, PNG o WebP de hasta 5 MB</span>
          </span>
        </button>
      )}
      <FieldError name={`${name}.url`} message={message} />
    </div>
  );
}
