import { withProduct, type ProductBrand } from "@/lib/brand";
import { blogImageHref } from "@/lib/platform-blog";
import type { LandingPhoto } from "../home/photos";
import source from "./catalog.json";

export type FieldType = "text" | "long" | "title" | "photo" | "number" | "switch" | "list";

export type RowValue = Record<string, string | number | boolean>;

export type FieldValue = string | number | boolean | RowValue[];

export interface CatalogField {
  key: string;
  label: string;
  type: FieldType;
  hint?: string;
  max?: number;
  min?: number;
  tokens?: string[];
  fallback?: string;
  optional?: boolean;
  fixed?: boolean;
  item?: string;
  rows?: number;
  fields?: CatalogField[];
  default: FieldValue;
}

export interface CatalogSection {
  key: string;
  label: string;
  hint: string;
  hideable: boolean;
  movable: boolean;
  fields: CatalogField[];
}

export interface CatalogPage {
  key: string;
  label: string;
  path: string;
  hint: string;
  tint?: number;
  sections: CatalogSection[];
}

export interface CatalogPhoto {
  key: string;
  file: string;
  label: string;
  alt: string;
}

export interface LandingCatalogContent {
  tokens: Record<string, string>;
  photos: CatalogPhoto[];
  pages: CatalogPage[];
}

export interface SiteContent {
  values: Record<string, FieldValue>;
  order: Record<string, string[]>;
  hidden: Record<string, string[]>;
  photos: Record<string, { image: string | null; alt: string }>;
  library: Record<string, { name: string; alt: string }>;
}

export type TokenValues = Record<string, string | undefined>;

export interface SectionContent {
  text: (field: string) => string;
  lines: (field: string) => string[];
  photo: (field: string) => LandingPhoto;
  rows: <Row>(field: string) => Row[];
}

export interface BandSlot {
  key: string;
  tinted: boolean;
}

export interface FaqEntry {
  question: string;
  answer: string;
  plans: boolean;
}

export interface LandingSite {
  section: (page: string, section: string) => SectionContent;
  bands: (page: string) => BandSlot[];
  shows: (page: string, section: string) => boolean;
  faq: FaqEntry[];
}

export const SITE_CATALOG = source as unknown as LandingCatalogContent;

export const EMPTY_CONTENT: SiteContent = { values: {}, order: {}, hidden: {}, photos: {}, library: {} };

const TOKEN = /\{([a-z_]+)\}/g;

export const fieldPath = (page: string, section: string, field: string) => `${page}.${section}.${field}`;

export function photoOf(content: SiteContent, key: string): LandingPhoto | null {
  const slot = SITE_CATALOG.photos.find((photo) => photo.key === key);
  const own = content.photos[key];
  if (slot) return { src: own?.image ? blogImageHref(own.image) : slot.file, alt: own?.alt ?? slot.alt };
  const extra = content.library[key];
  return extra ? { src: blogImageHref(key), alt: extra.alt } : null;
}

function usable(field: CatalogField, value: FieldValue | undefined): value is FieldValue {
  if (value === undefined || typeof value !== typeof field.default) return false;
  if (field.type !== "list") return true;
  return Array.isArray(value) && value.length > 0 && (!field.fixed || value.length === (field.default as RowValue[]).length);
}

export function storedValue(content: SiteContent, path: string, field: CatalogField): FieldValue {
  const value = content.values[path];
  return usable(field, value) ? value : field.default;
}

export function sectionOrder(content: SiteContent, page: CatalogPage): string[] {
  const movable = page.sections.filter((section) => section.movable).map((section) => section.key);
  const stored = (content.order[page.key] ?? []).filter((key) => movable.includes(key));
  return [...stored, ...movable.filter((key) => !stored.includes(key))];
}

export const missingTokens = (text: string, tokens: TokenValues) => [...text.matchAll(TOKEN)].some(([, token]) => token in tokens && tokens[token] === undefined);

const fill = (text: string, tokens: TokenValues) => text.replace(TOKEN, (match, token: string) => (token in tokens ? (tokens[token] ?? "") : match));

export function createLandingSite(content: SiteContent, product: ProductBrand, tokens: TokenValues): LandingSite {
  const pageOf = (key: string) => {
    const page = SITE_CATALOG.pages.find((item) => item.key === key);
    if (!page) throw new Error(`Página desconocida: ${key}`);
    return page;
  };

  const resolveText = (field: CatalogField, value: string) => {
    const text = field.fallback !== undefined && missingTokens(value, tokens) ? field.fallback : value;
    return withProduct(fill(text, tokens), product);
  };

  const resolvePhoto = (field: CatalogField, value: string) => photoOf(content, value) ?? (field.optional ? null : (photoOf(content, String(field.default)) ?? photoOf(content, SITE_CATALOG.photos[0].key)));

  const section = (pageKey: string, sectionKey: string): SectionContent => {
    const spec = pageOf(pageKey).sections.find((item) => item.key === sectionKey);
    const read = (key: string) => {
      const field = spec?.fields.find((item) => item.key === key);
      if (!field) throw new Error(`Campo desconocido: ${fieldPath(pageKey, sectionKey, key)}`);
      return { field, value: storedValue(content, fieldPath(pageKey, sectionKey, key), field) };
    };
    const raw = (key: string) => {
      const { field, value } = read(key);
      return resolveText(field, String(value));
    };
    return {
      text: (key) => raw(key).replaceAll("\n", " "),
      lines: (key) => raw(key).split("\n"),
      photo: (key) => {
        const { field, value } = read(key);
        return resolvePhoto(field, String(value)) as LandingPhoto;
      },
      rows: <Row,>(key: string) => {
        const { field, value } = read(key);
        const row = (item: RowValue) => ({
          ...item,
          ...Object.fromEntries(
            (field.fields ?? []).map((sub) => {
              const cell = item[sub.key];
              if (sub.type === "photo") return [sub.key, resolvePhoto(sub, String(cell ?? ""))];
              return [sub.key, typeof cell === "string" ? resolveText(sub, cell) : cell];
            }),
          ),
        });
        return (value as RowValue[]).map(row) as Row[];
      },
    };
  };

  const bands = (pageKey: string) => {
    const page = pageOf(pageKey);
    const hidden = content.hidden[pageKey] ?? [];
    return sectionOrder(content, page)
      .filter((key) => !hidden.includes(key))
      .map((key, index) => ({ key, tinted: index % 2 === page.tint }));
  };

  const questions = pageOf("inicio").sections.find((item) => item.key === "preguntas")?.fields.find((item) => item.key === "lista");
  const stored = questions ? (storedValue(content, fieldPath("inicio", "preguntas", "lista"), questions) as RowValue[]) : [];

  return {
    section,
    bands,
    shows: (page, key) => !(content.hidden[page] ?? []).includes(key),
    faq: stored
      .filter((item) => !missingTokens(String(item.answer), tokens))
      .map((item) => ({ question: withProduct(String(item.question), product), answer: withProduct(fill(String(item.answer), tokens), product).replace(/\s+/g, " ").trim(), plans: item.plans === true })),
  };
}
