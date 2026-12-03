export interface LexicalNode {
  type: string;
  text?: string;
  format?: number | string;
  tag?: string;
  listType?: "bullet" | "number" | "check";
  url?: string;
  newTab?: boolean;
  fields?: Record<string, unknown> & { blockType?: string; url?: string; newTab?: boolean; linkType?: string };
  value?: PayloadMedia | number | string;
  children?: LexicalNode[];
}

export interface PayloadMedia {
  url?: string | null;
  alt?: string | null;
  credit?: string | null;
  sizes?: Record<string, { url?: string | null } | undefined>;
}

export interface PayloadPost {
  id: number | string;
  slug: string;
  title: string;
  titleAccent?: string | null;
  kicker?: string | null;
  excerpt: string;
  heroImage?: PayloadMedia | number | null;
  heroCaption?: string | null;
  content?: { root?: LexicalNode } | null;
  faq?: { question: string; answer: string }[] | null;
  author?: { name: string; role?: string | null; bio?: string | null; verified?: boolean | null; sameAs?: string[] | null } | number | null;
  city?: { name: string; slug: string } | number | null;
  focusKeyword?: string | null;
  publishedAt?: string | null;
  updatedAt: string;
  readingMinutes?: number | null;
  wordCount?: number | null;
  noindex?: boolean | null;
  canonicalUrl?: string | null;
  meta?: { title?: string | null; description?: string | null; ogTitle?: string | null; image?: PayloadMedia | number | null } | null;
}

export const TEXT_FORMAT = { bold: 1, italic: 2, strikethrough: 4, underline: 8, code: 16 } as const;

export function hasFormat(node: LexicalNode, flag: number): boolean {
  return typeof node.format === "number" && (node.format & flag) === flag;
}

export function nodeText(node: LexicalNode): string {
  if (node.type === "text") return node.text ?? "";
  if (node.type === "linebreak") return " ";
  return (node.children ?? []).map(nodeText).join("");
}

export function anchorId(text: string): string {
  return text
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-|-$/g, "")
    .slice(0, 60);
}

export function tableOfContents(root: LexicalNode | undefined): { id: string; text: string }[] {
  return (root?.children ?? []).filter((node) => node.type === "heading" && node.tag === "h2").map((node) => ({ id: anchorId(nodeText(node)), text: nodeText(node) })).filter((item) => item.text !== "");
}

export function tourSlugs(root: LexicalNode | undefined): string[] {
  const slugs: string[] = [];
  const visit = (node: LexicalNode) => {
    if (node.type === "block" && node.fields?.blockType === "toursRecomendados") {
      for (const tour of (node.fields.tours as { slug?: string }[] | undefined) ?? []) if (tour.slug && /^[a-z0-9-]+$/.test(tour.slug)) slugs.push(tour.slug);
    }
    (node.children ?? []).forEach(visit);
  };
  if (root) visit(root);
  return [...new Set(slugs)];
}

export function mediaOf(value: PayloadMedia | number | string | null | undefined): PayloadMedia | null {
  return value !== null && typeof value === "object" ? value : null;
}

export function mediaUrl(media: PayloadMedia | null, size?: string): string | null {
  return (size ? media?.sizes?.[size]?.url : null) ?? media?.url ?? null;
}

export function safeHref(href: string | undefined): string | null {
  if (!href) return null;
  return /^(https?:\/\/|\/|mailto:|#)/.test(href) ? href : null;
}
