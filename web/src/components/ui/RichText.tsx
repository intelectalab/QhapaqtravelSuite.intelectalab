import { Lightbulb } from "lucide-react";
import { type ArticleBlock, type ImageSource, parseArticle } from "@/lib/article";
import { cn } from "@/lib/cn";
import { ArticleFigure } from "./ArticleFigure";
import { ArticleInline } from "./ArticleInline";

function Block({ block, small, imageSrc }: { block: ArticleBlock; small: boolean; imageSrc?: ImageSource }) {
  switch (block.kind) {
    case "heading":
      return block.level === 3 ? (
        <h3 id={block.id} className={cn("scroll-mt-28 font-semibold tracking-tight text-fg", small ? "mt-1 text-[14px]" : "mt-2 text-[17px]")}>{block.text}</h3>
      ) : (
        <h2 id={block.id} className={cn("scroll-mt-28 font-semibold tracking-tight text-fg", small ? "mt-1 text-[15px]" : "mt-4 text-[21px] first:mt-0")}>{block.text}</h2>
      );
    case "list": {
      const List = block.ordered ? "ol" : "ul";
      return (
        <List className={cn("flex flex-col gap-1.5", block.ordered && "list-decimal pl-5 marker:font-semibold marker:text-[var(--tint,var(--accent))]")}>
          {block.items.map((item, index) => (
            <li key={`${index}-${item}`} className={cn("text-fg-2", block.ordered ? "pl-1" : "relative pl-5 before:absolute before:left-0 before:top-[0.6em] before:h-1.5 before:w-1.5 before:rounded-full before:bg-[var(--tint,var(--accent))]")}>
              <ArticleInline text={item} />
            </li>
          ))}
        </List>
      );
    }
    case "tip":
      return (
        <aside className="flex gap-3 rounded-tile border border-[color-mix(in_srgb,var(--tint,var(--accent))_30%,transparent)] bg-[color-mix(in_srgb,var(--tint,var(--accent))_8%,var(--surface))] p-4">
          <Lightbulb size={18} className="mt-0.5 flex-none text-[var(--tint,var(--accent))]" />
          <span>
            <b className="block text-fg">{block.title}</b>
            <span className="mt-0.5 block text-fg-2"><ArticleInline text={block.text} /></span>
          </span>
        </aside>
      );
    case "quote":
      return (
        <blockquote className={cn("border-l-[3px] border-[var(--tint,var(--accent))] pl-4 italic text-fg", small ? "text-[14px]" : "text-[17px]")}>
          <ArticleInline text={block.text} />
        </blockquote>
      );
    case "table":
      return (
        <div className="overflow-x-auto rounded-tile border border-line">
          <table className="w-full min-w-[420px] text-left text-[13.5px]">
            <thead className="bg-surface-2 text-[12.5px] text-fg-2">
              <tr>{block.head.map((cell, index) => <th key={`${index}-${cell}`} scope="col" className="px-3.5 py-2.5 font-semibold">{cell}</th>)}</tr>
            </thead>
            <tbody>
              {block.rows.map((row, rowIndex) => (
                <tr key={rowIndex} className="border-t border-line">
                  {row.map((cell, index) => <td key={`${index}-${cell}`} className="px-3.5 py-2.5 text-fg-2"><ArticleInline text={cell} /></td>)}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      );
    case "rule":
      return <hr className="my-2 border-line" />;
    case "mock":
      return null;
    case "image":
      return imageSrc ? <ArticleFigure src={imageSrc(block.id)} alt={block.alt} className="my-2" /> : null;
    case "paragraph":
      return <p className="text-fg-2"><ArticleInline text={block.text} /></p>;
  }
}

export function RichText({ body, size = "md", className, imageSrc }: { body: string; size?: "sm" | "md"; className?: string; imageSrc?: ImageSource }) {
  const small = size === "sm";
  return (
    <div className={cn("flex flex-col", small ? "gap-1.5 text-[13.5px]" : "gap-3 text-[15.5px]", "leading-relaxed", className)}>
      {parseArticle(body).map((block, index) => <Block key={index} block={block} small={small} imageSrc={imageSrc} />)}
    </div>
  );
}
