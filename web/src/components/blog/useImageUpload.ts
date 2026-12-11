"use client";

import { useRef, useState } from "react";
import { type ArticleImageKit, IMAGE_ACCEPT, IMAGE_MAX_BYTES } from "@/lib/article";

export function useImageUpload(kit: ArticleImageKit) {
  const input = useRef<HTMLInputElement>(null);
  const [uploading, setUploading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const upload = async (file: File): Promise<string | null> => {
    if (!IMAGE_ACCEPT.split(",").includes(file.type)) {
      setError("Sube una imagen JPG, PNG o WebP.");
      return null;
    }
    if (file.size > IMAGE_MAX_BYTES) {
      setError("La imagen pesa más de 5 MB. Redúcela y vuelve a intentarlo.");
      return null;
    }
    setUploading(true);
    setError(null);
    const form = new FormData();
    form.set("file", file);
    try {
      const result = await kit.upload(form);
      if (result.error !== undefined) {
        setError(result.error);
        return null;
      }
      return result.id;
    } catch {
      setError("No pudimos subir la imagen. Inténtalo de nuevo.");
      return null;
    } finally {
      setUploading(false);
    }
  };

  return { input, uploading, error, setError, upload, accept: IMAGE_ACCEPT };
}
