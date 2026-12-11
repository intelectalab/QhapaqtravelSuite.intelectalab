export type ArticleBlock =
  | { kind: "heading"; level: 2 | 3; id: string; text: string }
  | { kind: "paragraph"; text: string }
  | { kind: "list"; ordered: boolean; items: string[] }
  | { kind: "tip"; title: string; text: string }
  | { kind: "quote"; text: string }
  | { kind: "table"; head: string[]; rows: string[][] }
  | { kind: "rule" }
  | { kind: "image"; id: string; alt: string }
  | { kind: "mock"; name: string };

export type ImageSource = (id: string) => string;

export type ImageUploadResult = { id: string; error?: undefined } | { id?: undefined; error: string };

export interface ArticleImageKit {
  src: ImageSource;
  upload: (form: FormData) => Promise<ImageUploadResult>;
}

export const IMAGE_ACCEPT = "image/jpeg,image/png,image/webp";

export const IMAGE_MAX_BYTES = 5 * 1024 * 1024;

const IMAGE = /^!\[([^\]]*)\]\(imagen:([0-9a-f-]{36})\)$/i;

export const imageMarkdown = (id: string, alt: string) => `![${alt.replace(/[[\]\n]/g, " ").trim()}](imagen:${id})`;

export type InlineToken =
  | { kind: "text"; text: string }
  | { kind: "bold"; children: InlineToken[] }
  | { kind: "italic"; children: InlineToken[] }
  | { kind: "link"; href: string; children: InlineToken[] };

export function slugify(text: string): string {
  return text
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");
}

export function safeHref(href: string | undefined): string | null {
  if (!href) return null;
  return /^(https?:\/\/|\/|mailto:|#)/.test(href) ? href : null;
}

const cells = (line: string) =>
  line
    .replace(/^\|/, "")
    .replace(/\|$/, "")
    .split("|")
    .map((cell) => cell.trim());

const ORDERED = /^\d+[.)]\s+/;

function quoteBlock(content: string): ArticleBlock {
  const split = content.indexOf(":");
  return split > 0 && split < 60 && !/[*[]/.test(content.slice(0, split)) ? { kind: "tip", title: content.slice(0, split).trim(), text: content.slice(split + 1).trim() } : { kind: "quote", text: content };
}

export function parseArticle(body: string): ArticleBlock[] {
  const blocks: ArticleBlock[] = [];
  for (const raw of body.split("\n")) {
    const line = raw.trim();
    const last = blocks[blocks.length - 1];
    if (line === "") continue;
    if (line.startsWith("#")) {
      const text = plainText(line.replace(/^#+\s*/, ""));
      blocks.push({ kind: "heading", level: line.startsWith("###") ? 3 : 2, id: slugify(text), text });
    } else if (line.startsWith("- ") || line.startsWith("* ")) {
      if (last?.kind === "list" && !last.ordered) last.items.push(line.slice(2));
      else blocks.push({ kind: "list", ordered: false, items: [line.slice(2)] });
    } else if (ORDERED.test(line)) {
      const item = line.replace(ORDERED, "");
      if (last?.kind === "list" && last.ordered) last.items.push(item);
      else blocks.push({ kind: "list", ordered: true, items: [item] });
    } else if (line.startsWith(">")) {
      blocks.push(quoteBlock(line.replace(/^>\s*/, "")));
    } else if (line.startsWith("|")) {
      if (/^\|[\s:|-]+\|$/.test(line) && last?.kind === "table" && last.rows.length === 0) continue;
      if (last?.kind === "table") last.rows.push(cells(line));
      else blocks.push({ kind: "table", head: cells(line), rows: [] });
    } else if (/^(-{3,}|\*{3,})$/.test(line)) {
      blocks.push({ kind: "rule" });
    } else if (IMAGE.test(line)) {
      const [, alt = "", id = ""] = IMAGE.exec(line) ?? [];
      blocks.push({ kind: "image", id: id.toLowerCase(), alt: alt.trim() });
    } else if (/^\[\[maqueta:[a-z-]+\]\]$/.test(line)) {
      blocks.push({ kind: "mock", name: line.slice(10, -2) });
    } else {
      blocks.push({ kind: "paragraph", text: line });
    }
  }
  return blocks;
}

export function articleOutline(body: string): { id: string; text: string }[] {
  return parseArticle(body).flatMap((block) => (block.kind === "heading" && block.level === 2 ? [{ id: block.id, text: block.text }] : []));
}

const INLINE = /\*\*(.+?)\*\*|\*(?![\s*])(.+?)\*|(?<!\w)_(?!\s)(.+?)_(?!\w)|\[([^\]]+)\]\(([^)\s]+)\)/;

export function parseInline(text: string): InlineToken[] {
  const tokens: InlineToken[] = [];
  let rest = text;
  while (rest !== "") {
    const match = INLINE.exec(rest);
    if (!match) {
      tokens.push({ kind: "text", text: rest });
      break;
    }
    if (match.index > 0) tokens.push({ kind: "text", text: rest.slice(0, match.index) });
    const [whole, bold, star, underscore, label, href] = match;
    const italic = star ?? underscore;
    if (bold !== undefined) tokens.push({ kind: "bold", children: parseInline(bold) });
    else if (italic !== undefined) tokens.push({ kind: "italic", children: parseInline(italic) });
    else {
      const safe = safeHref(href);
      tokens.push(safe ? { kind: "link", href: safe, children: parseInline(label ?? "") } : { kind: "text", text: label ?? "" });
    }
    rest = rest.slice(match.index + whole.length);
  }
  return tokens;
}

export function plainText(text: string): string {
  return parseInline(text)
    .map((token) => (token.kind === "text" ? token.text : plainText(serializeTokens(token.children))))
    .join("");
}

function serializeTokens(tokens: InlineToken[]): string {
  return tokens
    .map((token) => {
      if (token.kind === "text") return token.text;
      const inner = serializeTokens(token.children);
      if (token.kind === "bold") return `**${inner}**`;
      if (token.kind === "italic") return `_${inner}_`;
      return `[${inner}](${token.href})`;
    })
    .join("");
}

export function countWords(body: string): number {
  return parseArticle(body)
    .flatMap((block) => {
      switch (block.kind) {
        case "heading":
          return [block.text];
        case "paragraph":
        case "quote":
          return [plainText(block.text)];
        case "list":
          return block.items.map(plainText);
        case "tip":
          return [block.title, block.text];
        case "table":
          return [...block.head, ...block.rows.flat()];
        default:
          return [];
      }
    })
    .join(" ")
    .split(/\s+/)
    .filter(Boolean).length;
}

export function readingMinutes(body: string): number {
  return Math.max(1, Math.round(countWords(body) / 200));
}
