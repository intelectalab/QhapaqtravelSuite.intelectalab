"use server";

import { revalidatePath } from "next/cache";
import { CMS_ARTICLE } from "@/lib/channels";
import type { ImageUploadResult } from "@/lib/article";
import type { EditorResult } from "@/lib/platform-blog";
import { apiFetch } from "@/lib/server/api";
import { formValues, sendStep, type StepResult } from "@/lib/server/resource";

const CATEGORIES = "/cms/categories";

function refreshBlog() {
  revalidatePath("/canales/blog", "layout");
  revalidatePath("/canales/cms");
}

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
  const body = { ...formValues(form, ["title", "channel", "slug", "body", "seo_title", "seo_description", "cover_image_id", "cover_alt"]), category_id: String(form.get("category_id") ?? "") || null, type: CMS_ARTICLE };
  const result = code
    ? await apiFetch<{ code: string }>(`/cms/contents/${encodeURIComponent(code)}`, { method: "PATCH", body: { ...body, ...formValues(form, ["lock_version"]) } })
    : await apiFetch<{ code: string }>("/cms/contents", { method: "POST", body });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: first ?? result.error?.message ?? "No pudimos guardar el artículo.", done: false };
  }
  refreshBlog();
  return { message: null, done: true, notice: code ? "Artículo guardado." : "Artículo creado como borrador.", id: result.data?.code ?? code };
}

export async function saveCategory(_state: StepResult, form: FormData): Promise<StepResult> {
  const id = String(form.get("id") ?? "");
  const body = { ...formValues(form, ["name", "name_en", "slug", "description"]), sort_order: Number(form.get("sort_order") ?? 0) || 0 };
  const result = id ? await sendStep(`${CATEGORIES}/${encodeURIComponent(id)}`, "PATCH", { ...body, lock_version: Number(form.get("lock_version") ?? 0) }, "No pudimos guardar la categoría.") : await sendStep(CATEGORIES, "POST", body, "No pudimos crear la categoría.");
  if (result.done) refreshBlog();
  return result;
}

export async function archiveCategory(_state: StepResult, form: FormData): Promise<StepResult> {
  const result = await sendStep(`${CATEGORIES}/${encodeURIComponent(String(form.get("id") ?? ""))}`, "DELETE", {}, "No pudimos archivar la categoría.");
  if (result.done) refreshBlog();
  return result;
}

export async function restoreCategory(_state: StepResult, form: FormData): Promise<StepResult> {
  const result = await sendStep(`${CATEGORIES}/${encodeURIComponent(String(form.get("id") ?? ""))}/restore`, "POST", {}, "No pudimos restaurar la categoría.");
  if (result.done) refreshBlog();
  return result;
}

function translationPath(form: FormData) {
  return `/cms/contents/${encodeURIComponent(String(form.get("code") ?? ""))}/translations/${encodeURIComponent(String(form.get("locale") ?? ""))}`;
}

export async function saveTranslation(_state: StepResult, form: FormData): Promise<StepResult> {
  const result = await sendStep(translationPath(form), "PUT", formValues(form, ["title", "seo_title", "seo_description", "body"]), "No pudimos guardar la traducción.");
  if (result.done) refreshBlog();
  return result;
}

export async function deleteTranslation(_state: StepResult, form: FormData): Promise<StepResult> {
  const result = await sendStep(translationPath(form), "DELETE", {}, "No pudimos quitar la traducción.");
  if (result.done) refreshBlog();
  return result;
}
