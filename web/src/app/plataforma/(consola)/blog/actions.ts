"use server";

import { revalidatePath } from "next/cache";
import type { ImageUploadResult } from "@/lib/article";
import { BLOG_SITES, type BlogSiteKey, type EditorResult } from "@/lib/platform-blog";
import { apiFetch } from "@/lib/server/api";
import { type ConsoleResult, platformSend } from "@/lib/server/platformConsole";

const text = (form: FormData, name: string) => String(form.get(name) ?? "").trim();

const optional = (form: FormData, name: string) => text(form, name) || null;

function faq(form: FormData): { q: string; a: string }[] {
  try {
    const rows = JSON.parse(text(form, "faq") || "[]") as { q?: string; a?: string }[];
    return rows.map((row) => ({ q: String(row.q ?? "").trim(), a: String(row.a ?? "").trim() })).filter((row) => row.q !== "" && row.a !== "");
  } catch {
    return [];
  }
}

function payload(site: BlogSiteKey, form: FormData): Record<string, unknown> {
  const common = { title: text(form, "title"), slug: optional(form, "slug"), excerpt: text(form, "excerpt"), body: optional(form, "body"), focus_keyword: text(form, "focus_keyword"), cover_image_id: optional(form, "cover_image_id"), cover_alt: optional(form, "cover_alt") };
  if (site === "rutas-libres") return { ...common, city: optional(form, "city"), linked_listings: form.getAll("linked_listings").map(String) };
  return {
    ...common,
    title_accent: optional(form, "title_accent"),
    category: optional(form, "category"),
    author_name: optional(form, "author_name"),
    author_role: optional(form, "author_role"),
    featured: form.get("featured") === "on",
    allow_comments: form.get("allow_comments") === "on",
    faq: faq(form),
  };
}

function refresh(site: BlogSiteKey) {
  revalidatePath("/plataforma/blog", "layout");
  revalidatePath(BLOG_SITES[site].publicBase, "layout");
}

export async function uploadPlatformBlogImage(site: BlogSiteKey, form: FormData): Promise<ImageUploadResult> {
  const config = BLOG_SITES[site];
  if (!config) return { error: "Elige el blog de la imagen." };
  form.set("site", config.imageSite);
  const result = await apiFetch<{ id: string }>("/platform/blog/images", { method: "POST", form, realm: "platform" });
  if (!result.ok || !result.data?.id) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { error: first ?? result.error?.message ?? "No pudimos subir la imagen." };
  }
  return { id: result.data.id };
}

export async function savePlatformPost(_state: EditorResult, form: FormData): Promise<EditorResult> {
  const site = text(form, "site") as BlogSiteKey;
  const config = BLOG_SITES[site];
  if (!config) return { message: "Elige el blog del artículo.", done: false };
  const id = text(form, "id");
  const result = await apiFetch<{ id: string }>(`/platform${config.api}${id ? `/${encodeURIComponent(id)}` : ""}`, { method: id ? "PATCH" : "POST", body: payload(site, form), realm: "platform" });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: first ?? result.error?.message ?? "No pudimos guardar el artículo.", done: false };
  }
  refresh(site);
  return { message: null, done: true, notice: id ? "Artículo guardado." : "Artículo creado como borrador.", id: result.data?.id ?? id };
}

export async function changePlatformPostStatus(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const site = text(form, "site") as BlogSiteKey;
  const config = BLOG_SITES[site];
  const id = encodeURIComponent(text(form, "id"));
  const status = text(form, "status");
  const notice = status === "publicado" ? "Artículo publicado." : status === "archivado" ? "Artículo archivado: ya no se ve en el blog." : status === "en_revision" ? "Artículo enviado a revisión." : "Artículo de vuelta en borrador.";
  const result = site === "rutas-libres" ? await platformSend(`${config.api}/${id}`, "PATCH", { status }, "No pudimos cambiar el estado del artículo.", () => notice) : await platformSend(`${config.api}/${id}/status`, "POST", { status }, "No pudimos cambiar el estado del artículo.", () => notice);
  if (result.done) refresh(site);
  return result;
}

export async function deletePlatformPost(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const site = text(form, "site") as BlogSiteKey;
  const result = await platformSend(`${BLOG_SITES[site].api}/${encodeURIComponent(text(form, "id"))}`, "DELETE", {}, "No pudimos eliminar el artículo.", () => "Borrador eliminado.");
  if (result.done) refresh(site);
  return result;
}
