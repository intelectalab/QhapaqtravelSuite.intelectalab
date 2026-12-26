"use client";

import { Check, ImagePlus, LoaderCircle } from "lucide-react";
import { useRef, useState, useTransition } from "react";
import { uploadLandingPhoto } from "@/app/plataforma/(consola)/personalizacion/web-actions";
import { photoOf, SITE_CATALOG, type SiteContent } from "@/features/software/content/site-content";
import { cn } from "@/lib/cn";
import { LANDING_PHOTO_ACCEPT } from "@/lib/landing-site";

const NONE = "";

export const photoName = (content: SiteContent, key: string) => SITE_CATALOG.photos.find((photo) => photo.key === key)?.label ?? content.library[key]?.name ?? (key === NONE ? "Sin foto" : "Foto agregada");

interface PhotoPickerProps {
  label: string;
  hint?: string;
  value: string;
  content: SiteContent;
  optional?: boolean;
  error?: string;
  testId: string;
  onChange: (key: string) => void;
  onUploaded: (key: string, name: string) => void;
}

export function PhotoPicker({ label, hint, value, content, optional = false, error, testId, onChange, onUploaded }: PhotoPickerProps) {
  const [open, setOpen] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [pending, start] = useTransition();
  const input = useRef<HTMLInputElement>(null);
  const keys = [...(optional ? [NONE] : []), ...SITE_CATALOG.photos.map((photo) => photo.key), ...Object.keys(content.library)];
  const background = (key: string) => {
    const photo = key === NONE ? null : photoOf(content, key);
    return photo ? { backgroundImage: `url("${photo.src}")` } : undefined;
  };

  const upload = (file: File) => {
    setMessage(null);
    const form = new FormData();
    form.set("file", file);
    start(async () => {
      const result = await uploadLandingPhoto(form);
      if (!result.key) {
        setMessage(result.error ?? "No pudimos subir la foto.");
        return;
      }
      onUploaded(result.key, file.name.replace(/\.[^.]+$/, ""));
      onChange(result.key);
      setOpen(false);
    });
  };

  return (
    <div data-testid={testId}>
      <p className="mb-1.5 text-[13px] font-semibold text-fg">{label}</p>
      {hint && <p className="-mt-1 mb-2 text-[12.5px] text-fg-3">{hint}</p>}
      <div className={cn("flex items-center gap-3 rounded-tile border p-2", error ? "border-bad" : "border-line")}>
        <span aria-hidden className="h-14 w-[84px] flex-none rounded-[8px] bg-surface-2 bg-cover bg-center" style={background(value)} />
        <span className="min-w-0 flex-1 truncate text-[13px] font-semibold text-fg">{photoName(content, value)}</span>
        <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} aria-label={`${open ? "Cerrar" : "Cambiar"}: ${label}`} className="rounded-lg px-2.5 py-1.5 text-[12.5px] font-semibold text-accent transition hover:bg-surface-2">
          {open ? "Cerrar" : "Cambiar"}
        </button>
      </div>
      {open && (
        <ul className="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4">
          <li>
            <button type="button" onClick={() => input.current?.click()} disabled={pending} data-testid={`${testId}:upload`} className="grid aspect-[3/2] w-full place-items-center rounded-[8px] border border-dashed border-line text-[11.5px] font-semibold text-fg-3 transition hover:border-accent hover:text-accent disabled:opacity-60">
              <span className="grid justify-items-center gap-1">
                {pending ? <LoaderCircle size={17} className="animate-spin" /> : <ImagePlus size={17} />}
                {pending ? "Subiendo…" : "Subir foto"}
              </span>
            </button>
          </li>
          {keys.map((key) => (
            <li key={key}>
              <button
                type="button"
                onClick={() => {
                  onChange(key);
                  setOpen(false);
                }}
                aria-label={`Usar ${photoName(content, key)}`}
                aria-pressed={key === value}
                title={photoName(content, key)}
                style={background(key)}
                className={cn("relative grid aspect-[3/2] w-full place-items-center rounded-[8px] border-2 bg-surface-2 bg-cover bg-center text-[11.5px] font-semibold text-fg-3 transition hover:-translate-y-0.5", key === value ? "border-accent" : "border-transparent hover:border-line")}
              >
                {key === NONE && "Sin foto"}
                {key === value && (
                  <span className="absolute right-1 top-1 grid h-5 w-5 place-items-center rounded-full bg-accent text-white">
                    <Check size={12} strokeWidth={3} />
                  </span>
                )}
              </button>
            </li>
          ))}
        </ul>
      )}
      <input
        ref={input}
        type="file"
        accept={LANDING_PHOTO_ACCEPT}
        aria-label={`Subir foto para ${label}`}
        className="hidden"
        onChange={(event) => {
          const file = event.target.files?.[0];
          if (file) upload(file);
          event.target.value = "";
        }}
      />
      {(message ?? error) && <p className="mt-1.5 text-[12.5px] font-semibold text-bad">{message ?? error}</p>}
    </div>
  );
}
