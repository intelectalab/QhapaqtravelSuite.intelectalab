"use client";

import { ImagePlus, RefreshCw, Trash2 } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/ui/Button";
import { InfoTip } from "@/components/ui/InfoTip";
import { TextField } from "@/components/ui/TextField";
import type { ArticleImageKit } from "@/lib/article";
import { AsideCard } from "./ArticleForm";
import { useImageUpload } from "./useImageUpload";

interface ArticleCoverProps {
  images: ArticleImageKit;
  defaultId?: string | null;
  defaultAlt?: string | null;
  onChange: () => void;
}

export function ArticleCover({ images, defaultId, defaultAlt, onChange }: ArticleCoverProps) {
  const [id, setId] = useState(defaultId ?? "");
  const [alt, setAlt] = useState(defaultAlt ?? "");
  const { input, uploading, error, upload, accept } = useImageUpload(images);

  const choose = async (file: File | undefined) => {
    if (!file) return;
    const next = await upload(file);
    if (next) {
      setId(next);
      onChange();
    }
  };

  return (
    <AsideCard title="Portada" info={<InfoTip>Se ve arriba del artículo y en la tarjeta del blog. Usa una foto horizontal de al menos 1200 px de ancho, en JPG, PNG o WebP de hasta 5 MB.</InfoTip>}>
      <input type="hidden" name="cover_image_id" value={id} />
      <input
        ref={input}
        type="file"
        accept={accept}
        hidden
        data-testid="cover-file"
        onChange={(event) => {
          void choose(event.target.files?.[0]);
          event.target.value = "";
        }}
      />
      {id ? (
        <div role="img" aria-label={alt || "Portada del artículo"} className="aspect-[16/9] w-full rounded-control border border-line bg-surface-2 bg-cover bg-center" style={{ backgroundImage: `url(${images.src(id)})` }} />
      ) : (
        <button
          type="button"
          onClick={() => input.current?.click()}
          disabled={uploading}
          className="flex aspect-[16/9] w-full flex-col items-center justify-center gap-2 rounded-control border border-dashed border-line bg-surface-2/50 text-[13px] text-fg-3 transition hover:border-accent hover:text-accent disabled:opacity-60"
        >
          <ImagePlus size={22} />
          {uploading ? "Subiendo…" : "Subir portada"}
        </button>
      )}
      {id && (
        <div className="flex gap-2">
          <Button type="button" size="sm" variant="secondary" icon={<RefreshCw size={14} />} disabled={uploading} onClick={() => input.current?.click()}>
            {uploading ? "Subiendo…" : "Cambiar"}
          </Button>
          <Button
            type="button"
            size="sm"
            variant="ghost"
            icon={<Trash2 size={14} />}
            onClick={() => {
              setId("");
              onChange();
            }}
          >
            Quitar
          </Button>
        </div>
      )}
      {error && <p role="alert" className="text-[12.5px] text-bad">{error}</p>}
      <TextField
        label="Describe la imagen"
        name="cover_alt"
        maxLength={200}
        value={alt}
        onChange={(event) => {
          setAlt(event.target.value);
          onChange();
        }}
        hint="La leen los buscadores y quien usa lector de pantalla."
      />
    </AsideCard>
  );
}
