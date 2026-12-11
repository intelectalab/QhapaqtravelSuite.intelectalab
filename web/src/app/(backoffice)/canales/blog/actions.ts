"use server";

import { revalidatePath } from "next/cache";
import { CMS_ARTICLE } from "@/lib/channels";
import type { ImageUploadResult } from "@/lib/article";
import type { EditorResult } from "@/lib/platform-blog";
import { apiFetch } from "@/lib/server/api";
import { formValues } from "@/lib/server/resource";

export async function uploadArticleImage(form: FormData): Promise<ImageUploadResult> {
  const result = await apiFetch<{ id: string }>("/cms/images", { method: "POST", form });
  if (!result.ok || !result.data?.id) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { error: first ?? result.error?.message ?? "No pudimos subir la imagen." };
  }
  return { id: result.data.id };
}

export async function saveArticle(_state: EditorResult, form: FormData): Promise<EditorResult> {
  const code = String(form.get("code") ?? "");
  const body = { ...formValues(form, ["title", "channel", "slug", "body", "seo_title", "seo_description", "cover_image_id", "cover_alt"]), type: CMS_ARTICLE };
  const result = code
    ? await apiFetch<{ code: string }>(`/cms/contents/${encodeURIComponent(code)}`, { method: "PATCH", body: { ...body, ...formValues(form, ["lock_version"]) } })
    : await apiFetch<{ code: string }>("/cms/contents", { method: "POST", body });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: first ?? result.error?.message ?? "No pudimos guardar el artículo.", done: false };
  }
  revalidatePath("/canales/blog", "layout");
  revalidatePath("/canales/cms");
  return { message: null, done: true, notice: code ? "Artículo guardado." : "Artículo creado como borrador.", id: result.data?.code ?? code };
}
