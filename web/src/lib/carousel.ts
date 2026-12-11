export interface CarouselPhoto {
  id: string;
  url: string;
  alt_text: string;
  is_main: boolean;
  is_visible: boolean;
  uploaded: boolean;
  file_name: string | null;
  size_bytes: number | null;
  sort_order: number;
  width: number | null;
  height: number | null;
}

export interface CarouselProduct {
  code: string;
  name: string;
  slug: string | null;
  status: string;
  type: string;
  destination: string;
  on_site: boolean;
  for_site?: boolean;
}

export interface PhotoRule {
  recommended: number;
  minimum: number;
}

export interface PhotoAdvice {
  tone: "warn" | "bad";
  title: string;
  text: string;
}

export function photoAdvice(visible: number, rule: PhotoRule | null | undefined, forSite: boolean): PhotoAdvice | null {
  if (!rule || !forSite) return null;
  if (rule.minimum > visible) {
    return { tone: "bad", title: `Tu agencia pide al menos ${rule.minimum} ${rule.minimum === 1 ? "foto visible" : "fotos visibles"} para publicar en el sitio (tiene ${visible})`, text: "Mientras no las tenga, no se puede publicar en tu sitio web, el widget ni el motor de reservas. Las cotizaciones y reservas no cambian." };
  }
  if (visible < rule.recommended) {
    return { tone: "warn", title: `Te recomendamos al menos ${rule.recommended} fotos para que el tour se vea completo en tu sitio (tiene ${visible})`, text: "Es una recomendación: el producto se puede publicar igual." };
  }
  return null;
}

export interface CarouselRow extends CarouselProduct {
  total: number;
  visible: number;
  cover: { url: string; alt_text: string } | null;
}

export interface CarouselOverview {
  subdomain: string;
  photo_rule?: PhotoRule;
  items: CarouselRow[];
}

export interface CarouselDetail {
  subdomain: string;
  photo_rule?: PhotoRule;
  product: CarouselProduct;
  photos: CarouselPhoto[];
}

export function publicProductHref(subdomain: string, product: CarouselProduct): string | null {
  return product.on_site && product.slug ? `/sitio/${subdomain}/tours/${product.slug}` : null;
}

export const UPLOAD_PREFIX = "upload:";

export const PHOTO_ACCEPT = "image/jpeg,image/png,image/webp";

export const PHOTO_MAX_BYTES = 5 * 1024 * 1024;

export const CAROUSEL_LIMIT = 20;

export function uploadKey(url: string): string | null {
  return url.startsWith(UPLOAD_PREFIX) ? url.slice(UPLOAD_PREFIX.length) : null;
}

export function photoPreviewSrc(code: string, url: string): string {
  const key = uploadKey(url);
  return key ? `/catalogo/productos/${encodeURIComponent(code)}/foto/${key}` : url;
}

export function carouselOrder(photos: CarouselPhoto[]): CarouselPhoto[] {
  return [...photos].sort((a, b) => Number(b.is_main) - Number(a.is_main) || a.sort_order - b.sort_order);
}

export function visibleCount(photos: CarouselPhoto[]): number {
  return photos.filter((photo) => photo.is_visible).length;
}

export function suggestedAlt(fileName: string): string {
  const base = fileName.replace(/\.[a-z0-9]+$/i, "").replace(/[-_]+/g, " ").replace(/\s+/g, " ").trim();
  return base.length >= 3 && !/^(img|dsc|pxl|photo|foto|image)?\s?\d+$/i.test(base) ? base.charAt(0).toUpperCase() + base.slice(1) : "";
}
