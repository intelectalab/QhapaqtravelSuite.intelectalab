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
}

export interface CarouselRow extends CarouselProduct {
  total: number;
  visible: number;
  cover: { url: string; alt_text: string } | null;
}

export interface CarouselOverview {
  subdomain: string;
  items: CarouselRow[];
}

export interface CarouselDetail {
  subdomain: string;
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
