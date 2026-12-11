"use server";

import { revalidatePath } from "next/cache";
import { BLOG_LOCALES, blogLocale } from "@/lib/blog-locales";
import { type PreviewLink, previewHref } from "@/lib/blog-preview";
import { BLOG_SITES, type BlogSiteKey } from "@/lib/platform-blog";
import { apiFetch } from "@/lib/server/api";
import { type ConsoleResult, platformSend } from "@/lib/server/platformConsole";

const text = (form: FormData, name: string) => String(form.get(name) ?? "").trim();

const isSite = (value: string): value is BlogSiteKey => value in BLOG_SITES;

const base = (site: BlogSiteKey, id: string) => `/blog/${site}/posts/${encodeURIComponent(id)}`;

function refresh(site: BlogSiteKey) {
  revalidatePath("/plataforma/blog", "layout");
  revalidatePath(BLOG_SITES[site].publicBase, "layout");
}

export async function previewPlatformPost(site: string, id: string): Promise<{ url: string; minutes: number } | { error: string }> {
  if (!isSite(site)) return { error: "Elige el blog del artículo." };
  const result = await apiFetch<PreviewLink>(`/platform${base(site, id)}/preview`, { method: "POST", body: {}, realm: "platform" });
  if (!result.ok || !result.data) return { error: result.error?.message ?? "No pudimos preparar la vista previa." };
  return { url: previewHref(result.data.token), minutes: result.data.minutes };
}

export async function saveTranslation(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const site = text(form, "site");
  if (!isSite(site)) return { message: "Elige el blog del artículo.", done: false };
  const locale = blogLocale(text(form, "locale"));
  const result = await platformSend(`${base(site, text(form, "id"))}/translations/${locale}`, "PUT", { title: text(form, "title"), excerpt: text(form, "excerpt"), body: text(form, "body") || null }, "No pudimos guardar la traducción.", () => `Traducción al ${BLOG_LOCALES[locale].name} guardada.`);
  if (result.done) refresh(site);
  return result;
}

export async function deleteTranslation(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const site = text(form, "site");
  if (!isSite(site)) return { message: "Elige el blog del artículo.", done: false };
  const locale = blogLocale(text(form, "locale"));
  const result = await platformSend(`${base(site, text(form, "id"))}/translations/${locale}`, "DELETE", {}, "No pudimos quitar la traducción.", () => "Traducción quitada: el artículo vuelve a verse solo en español en ese idioma.");
  if (result.done) refresh(site);
  return result;
}
