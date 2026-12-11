import type { BlogLocale } from "@/lib/blog-locales";
import type { BlogSite } from "@/lib/landing-content";

export const PREVIEW_TOKEN = /^[A-Za-z0-9_-]{20,200}\.[A-Za-z0-9_-]{43}$/;

export const previewHref = (token: string, locale: BlogLocale = "es") => `/software/vista-previa/${token}${locale === "es" ? "" : `?lang=${locale}`}`;

export interface BlogPreview {
  site: BlogSite;
  site_label: string;
  status: string;
  slug: string;
  title: string;
  title_accent: string | null;
  excerpt: string;
  body: string;
  category_label: string | null;
  city: string | null;
  author: string | null;
  words: number;
  cover: { id: string; alt: string | null } | null;
  locale: BlogLocale;
  locales: BlogLocale[];
  updated_at: string;
  expires_at: string;
}

export interface PreviewLink {
  token: string;
  expires_at: string;
  minutes: number;
  locales: BlogLocale[];
}
