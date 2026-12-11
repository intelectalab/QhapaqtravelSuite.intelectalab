import type { JSONContent } from "@tiptap/react";
import { type ArticleBlock, type ImageSource, type InlineToken, imageMarkdown, parseArticle, parseInline } from "./article";

type Mark = NonNullable<JSONContent["marks"]>[number];

function inlineNodes(tokens: InlineToken[], marks: Mark[] = []): JSONContent[] {
  return tokens.flatMap((token): JSONContent[] => {
    if (token.kind === "text") return token.text === "" ? [] : [{ type: "text", text: token.text, ...(marks.length ? { marks } : {}) }];
    const mark: Mark = token.kind === "link" ? { type: "link", attrs: { href: token.href } } : { type: token.kind };
    return inlineNodes(token.children, [...marks, mark]);
  });
}

const paragraph = (text: string): JSONContent => {
  const content = inlineNodes(parseInline(text));
  return content.length ? { type: "paragraph", content } : { type: "paragraph" };
};

const tableRow = (row: string[]) => `| ${row.join(" | ")} |`;

function blockNodes(block: ArticleBlock, src: ImageSource | undefined): JSONContent[] {
  switch (block.kind) {
    case "heading":
      return [{ type: "heading", attrs: { level: block.level }, content: inlineNodes(parseInline(block.text)) }];
    case "paragraph":
      return [paragraph(block.text)];
    case "list":
      return [{ type: block.ordered ? "orderedList" : "bulletList", content: block.items.map((item) => ({ type: "listItem", content: [paragraph(item)] })) }];
    case "tip":
      return [{ type: "blockquote", content: [paragraph(`${block.title}: ${block.text}`)] }];
    case "quote":
      return [{ type: "blockquote", content: [paragraph(block.text)] }];
    case "table":
      return [block.head, ...block.rows].map((row) => ({ type: "paragraph", content: [{ type: "text", text: tableRow(row) }] }));
    case "rule":
      return [{ type: "horizontalRule" }];
    case "image":
      return src ? [{ type: "image", attrs: { src: src(block.id), alt: block.alt, imageId: block.id } }] : [{ type: "paragraph", content: [{ type: "text", text: imageMarkdown(block.id, block.alt) }] }];
    case "mock":
      return [{ type: "paragraph", content: [{ type: "text", text: `[[maqueta:${block.name}]]` }] }];
  }
}

export function markdownToDoc(body: string, src?: ImageSource): JSONContent {
  const content = parseArticle(body).flatMap((block) => blockNodes(block, src));
  return { type: "doc", content: content.length ? content : [{ type: "paragraph" }] };
}

function wrap(text: string, mark: Mark): string {
  if (text.trim() === "") return text;
  const lead = text.match(/^\s*/)?.[0] ?? "";
  const trail = text.match(/\s*$/)?.[0] ?? "";
  const core = text.slice(lead.length, text.length - trail.length);
  if (mark.type === "bold") return `${lead}**${core}**${trail}`;
  if (mark.type === "italic") return `${lead}_${core}_${trail}`;
  if (mark.type === "link") return `${lead}[${core}](${String(mark.attrs?.href ?? "")})${trail}`;
  return text;
}

const ORDER: Record<string, number> = { link: 0, bold: 1, italic: 2 };

function inlineText(nodes: JSONContent[] | undefined): string {
  return (nodes ?? [])
    .map((node) => {
      if (node.type === "hardBreak") return " ";
      if (node.type !== "text") return inlineText(node.content);
      const marks = [...(node.marks ?? [])].sort((a, b) => (ORDER[b.type] ?? 9) - (ORDER[a.type] ?? 9));
      return marks.reduce((text, mark) => wrap(text, mark), node.text ?? "");
    })
    .join("")
    .replace(/\s+/g, " ")
    .trim();
}

function listLines(node: JSONContent, ordered: boolean): string[] {
  return (node.content ?? []).map((item, index) => `${ordered ? `${index + 1}.` : "-"} ${(item.content ?? []).map((child) => inlineText(child.content)).filter(Boolean).join(" ")}`);
}

function nodeText(node: JSONContent): string | null {
  switch (node.type) {
    case "heading":
      return `${Number(node.attrs?.level) === 3 ? "###" : "##"} ${inlineText(node.content)}`;
    case "paragraph":
      return inlineText(node.content) || null;
    case "bulletList":
      return listLines(node, false).join("\n");
    case "orderedList":
      return listLines(node, true).join("\n");
    case "blockquote": {
      const text = (node.content ?? []).map((child) => (child.type === "paragraph" ? inlineText(child.content) : nodeText(child) ?? "")).filter(Boolean).join(" ");
      return text ? `> ${text}` : null;
    }
    case "horizontalRule":
      return "---";
    case "image":
      return node.attrs?.imageId ? imageMarkdown(String(node.attrs.imageId), String(node.attrs.alt ?? "")) : null;
    default:
      return node.content ? inlineText(node.content) || null : null;
  }
}

export function docToMarkdown(doc: JSONContent): string {
  return (doc.content ?? [])
    .map(nodeText)
    .filter((text): text is string => text !== null && text !== "")
    .join("\n\n");
}
