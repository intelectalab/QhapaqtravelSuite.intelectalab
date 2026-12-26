import { Lightbulb, MessageCircle, TrendingUp } from "lucide-react";
import type { ReactNode } from "react";
import { ArticleFigure } from "@/components/ui/ArticleFigure";
import { ArticleInline } from "@/components/ui/ArticleInline";
import { type ArticleBlock, parseArticle } from "@/lib/article";
import { blogImageHref } from "@/lib/platform-blog";
import { cn } from "@/lib/cn";

function QuoteMock() {
  const rows = [
    ["Bus Lima, Huaraz y retorno", "S/ 140"],
    ["Entradas y guía", "S/ 75"],
    ["Hotel, 2 noches", "S/ 160"],
  ];
  return (
    <figure className="group my-8 overflow-hidden rounded-[6px] border border-line bg-surface transition">
      <div className="flex items-center justify-between gap-3 border-b border-line bg-surface-2 px-4 py-2.5">
        <span className="text-[14px] font-semibold text-fg-2">Cotización: Huaraz, 3 días</span>
        <span className="rounded-[4px] bg-ok/12 px-2 py-0.5 text-[14px] font-semibold text-ok">Margen sobre el mínimo</span>
      </div>
      <div className="grid gap-5 p-5 sm:grid-cols-[minmax(0,1.2fr)_minmax(0,0.8fr)]">
        <ul className="grid gap-2 text-[15px]">
          {rows.map(([label, value]) => (
            <li key={label} className="flex items-center justify-between gap-3 rounded-[6px] px-2 py-1.5 transition hover:bg-surface-2">
              <span className="text-fg-2">{label}</span>
              <span className="font-mono font-semibold text-fg">{value}</span>
            </li>
          ))}
        </ul>
        <div className="flex flex-col justify-between rounded-[6px] bg-[#023577] p-4 text-white">
          <span className="text-[14px] text-white/60">Total por pasajero</span>
          <b className="mt-1 font-mono text-[26px] tracking-tight">S/ 500</b>
          <span className="mt-3 flex items-center gap-1.5 text-[14px] text-white/75">
            <TrendingUp size={14} className="text-t2" />
            Ganancia S/ 125, 25 %
          </span>
          <span className="mt-4 inline-flex items-center justify-center gap-1.5 rounded-[6px] bg-white/12 px-3 py-2 text-[14px] font-semibold transition group-hover:bg-white/20">
            <MessageCircle size={14} />
            Enviar por WhatsApp
          </span>
        </div>
      </div>
      <figcaption className="border-t border-line px-5 py-2.5 text-[14px] text-fg-3">Vista del cotizador con datos de ejemplo.</figcaption>
    </figure>
  );
}

const MOCKS: Record<string, () => ReactNode> = { cotizador: QuoteMock };

function Block({ block }: { block: ArticleBlock }) {
  switch (block.kind) {
    case "heading":
      if (block.level === 3) return <h3 id={block.id} className="mt-8 scroll-mt-28 text-[19px] font-semibold leading-snug text-fg">{block.text}</h3>;
      return (
        <h2 id={block.id} className="site-display mt-12 scroll-mt-28 text-[25px] font-semibold leading-tight text-fg sm:text-[29px]">
          {block.text}
        </h2>
      );
    case "paragraph":
      return <p className="mt-4 text-[16.5px] leading-[1.65] text-fg-2"><ArticleInline text={block.text} linkClassName="text-accent" /></p>;
    case "list":
      return block.ordered ? (
        <ol className="mt-4 grid list-decimal gap-2.5 pl-6 marker:font-semibold marker:text-t1">
          {block.items.map((item, index) => (
            <li key={`${index}-${item}`} className="pl-1 text-[16px] leading-relaxed text-fg-2"><ArticleInline text={item} linkClassName="text-accent" /></li>
          ))}
        </ol>
      ) : (
        <ul className="mt-4 grid gap-2.5">
          {block.items.map((item, index) => (
            <li key={`${index}-${item}`} className="relative pl-6 text-[16px] leading-relaxed text-fg-2 before:absolute before:left-1 before:top-[0.65em] before:h-2 before:w-2 before:rounded-[3px] before:bg-t1">
              <ArticleInline text={item} linkClassName="text-accent" />
            </li>
          ))}
        </ul>
      );
    case "quote":
      return <blockquote className="mt-6 border-l-[3px] border-t2 pl-5 text-[18px] italic leading-relaxed text-fg"><ArticleInline text={block.text} linkClassName="text-accent" /></blockquote>;
    case "rule":
      return <hr className="mt-8 border-line" />;
    case "tip":
      return (
        <aside className="mt-6 flex gap-3.5 rounded-[6px] border border-[color-mix(in_srgb,var(--t2)_45%,transparent)] bg-[color-mix(in_srgb,var(--t2)_12%,var(--surface))] p-5">
          <span className="grid h-9 w-9 flex-none place-items-center rounded-[6px] bg-t2 text-t2-fg">
            <Lightbulb size={18} />
          </span>
          <span>
            <b className="block text-[15px] text-fg">{block.title}</b>
            <span className="mt-1 block text-[16px] leading-relaxed text-fg-2"><ArticleInline text={block.text} linkClassName="text-accent" /></span>
          </span>
        </aside>
      );
    case "table":
      return (
        <div className="mt-6 overflow-x-auto rounded-[6px] border border-line">
          <table className="w-full min-w-[520px] text-left text-[15px]">
            <thead className="bg-surface-2 text-[14px] text-fg-2">
              <tr>
                {block.head.map((cell, index) => (
                  <th key={cell} scope="col" className={cn("px-4 py-3 font-semibold", index > 0 && "text-right")}>
                    {cell}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {block.rows.map((row) => (
                <tr key={row.join("|")} className="border-t border-line transition hover:bg-surface-2">
                  {row.map((cell, index) => (
                    <td key={`${cell}-${index}`} className={cn("px-4 py-3", index === 0 ? "text-fg" : "text-right font-mono text-fg-2")}>
                      <ArticleInline text={cell} linkClassName="text-accent" />
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      );
    case "image":
      return <ArticleFigure src={blogImageHref(block.id)} alt={block.alt} className="mt-7 rounded-[6px]" />;
    case "mock": {
      const Mock = MOCKS[block.name];
      return Mock ? <Mock /> : null;
    }
  }
}

export function ArticleBody({ body, after }: { body: string; after?: { index: number; node: ReactNode } }) {
  const blocks = parseArticle(body);
  const headings = blocks.flatMap((block, index) => (block.kind === "heading" ? [index] : []));
  const insertAt = after ? (headings[after.index] ?? -1) : -1;
  return (
    <div className="[&>div:first-child>:is(h2,h3,p)]:mt-0">
      {blocks.map((block, index) => {
        const insert = index === insertAt ? after?.node : null;
        return (
          <div key={`${block.kind}-${index}`} className="contents">
            {insert}
            <Block block={block} />
          </div>
        );
      })}
    </div>
  );
}
