"use client";

import { FileUp } from "lucide-react";
import { useEffect, useState } from "react";
import { TextArea } from "@/components/ui/TextArea";
import { CharCount } from "@/features/admin/site/SiteControls";
import type { LandingPhoto } from "@/features/software/home/photos";
import { cn } from "@/lib/cn";
import { LANDING_ALT_MAX, LANDING_PHOTO_ACCEPT, LANDING_PHOTO_MB } from "@/lib/landing-site";

interface PhotoFieldsProps {
  current?: LandingPhoto;
  replaceable: boolean;
  required?: boolean;
  errors: Record<string, string>;
}

export function PhotoFields({ current, replaceable, required = false, errors }: PhotoFieldsProps) {
  const [chosen, setChosen] = useState<{ name: string; size: number; url: string } | null>(null);
  const [alt, setAlt] = useState(current?.alt ?? "");
  const tooBig = chosen !== null && chosen.size > LANDING_PHOTO_MB * 1024 * 1024;
  const shown = chosen?.url ?? current?.src;

  useEffect(() => () => {
    if (chosen) URL.revokeObjectURL(chosen.url);
  }, [chosen]);

  return (
    <>
      {shown && (
        <figure>
          <div role="img" aria-label={chosen ? "Vista previa de la foto nueva" : "Foto actual"} className="aspect-[3/2] rounded-tile border border-line bg-surface-2 bg-cover bg-center" style={{ backgroundImage: `url("${shown}")` }} />
          <figcaption className="mt-1.5 text-[12px] text-fg-3">{chosen ? "Vista previa. Se publica al guardar." : "Foto actual"}</figcaption>
        </figure>
      )}
      {replaceable && (
        <div>
          <label className={cn("group flex cursor-pointer items-center gap-3 rounded-tile border border-dashed px-4 py-4 transition focus-within:border-t1 hover:border-t1", tooBig || errors.file ? "border-bad" : "border-line")}>
            <FileUp size={18} className="flex-none text-t1" />
            <span className="min-w-0 flex-1 text-[13px]">
              <b className="block truncate font-semibold">{chosen?.name ?? (required ? "Elegir foto" : "Elegir otra foto")}</b>
              <span className={cn("block text-[12px]", tooBig ? "text-bad" : "text-fg-3")}>{tooBig ? `Supera los ${LANDING_PHOTO_MB} MB` : `JPG, PNG o WebP de hasta ${LANDING_PHOTO_MB} MB. Mejor horizontal, de 1600 px o más.`}</span>
            </span>
            <input
              type="file"
              name="file"
              accept={LANDING_PHOTO_ACCEPT}
              required={required}
              className="sr-only"
              onChange={(event) => {
                const file = event.target.files?.[0];
                setChosen(file ? { name: file.name, size: file.size, url: URL.createObjectURL(file) } : null);
              }}
            />
          </label>
          {errors.file && <p className="mt-1.5 text-[12.5px] font-semibold text-bad">{errors.file}</p>}
        </div>
      )}
      <TextArea label="Texto alternativo" name="alt" rows={2} maxLength={LANDING_ALT_MAX} value={alt} onChange={(event) => setAlt(event.target.value)} error={errors.alt} hint={<>Describe lo que se ve, sin «foto de». Vacío si es solo decorativa. <CharCount value={alt} max={LANDING_ALT_MAX} /></>} />
    </>
  );
}
