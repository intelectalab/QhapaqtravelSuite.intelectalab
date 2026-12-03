import { ArrowRight, Lightbulb, MapPin, Plus, TriangleAlert } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import type { ReactNode } from "react";
import { anchorId, hasFormat, type LexicalNode, mediaOf, mediaUrl, nodeText, safeHref, TEXT_FORMAT } from "@/lib/payload-blog";
import { rlPath } from "@/lib/rutas-libres";
import type { ShowcaseListing } from "@/lib/vitrina";
import { TourCard } from "./Cards";

type Context = { base: string; listings: Record<string, ShowcaseListing> };

function Text({ node }: { node: LexicalNode }) {
  let content: ReactNode = node.text ?? "";
  if (hasFormat(node, TEXT_FORMAT.code)) content = <code className="rounded bg-[var(--rl-surface-2)] px-1.5 py-0.5 text-[0.9em]">{content}</code>;
  if (hasFormat(node, TEXT_FORMAT.bold)) content = <strong>{content}</strong>;
  if (hasFormat(node, TEXT_FORMAT.italic)) content = <em>{content}</em>;
  if (hasFormat(node, TEXT_FORMAT.underline)) content = <u>{content}</u>;
  if (hasFormat(node, TEXT_FORMAT.strikethrough)) content = <s>{content}</s>;
  return <>{content}</>;
}

function Children({ nodes, ctx }: { nodes: LexicalNode[] | undefined; ctx: Context }) {
  return <>{(nodes ?? []).map((node, index) => <Node key={index} node={node} ctx={ctx} />)}</>;
}

function href(node: LexicalNode, ctx: Context): string | null {
  const raw = safeHref(node.fields?.url ?? node.url);
  if (!raw) return null;
  return raw.startsWith("/") ? rlPath(ctx.base, raw) : raw;
}

function Node({ node, ctx }: { node: LexicalNode; ctx: Context }): ReactNode {
  switch (node.type) {
    case "text":
      return <Text node={node} />;
    case "linebreak":
      return <br />;
    case "paragraph":
      return <p className="text-[var(--rl-ink)]/85"><Children nodes={node.children} ctx={ctx} /></p>;
    case "heading": {
      const text = nodeText(node);
      if (node.tag === "h3") return <h3 className="rl-h3 mt-4 text-[20px]"><Children nodes={node.children} ctx={ctx} /></h3>;
      if (node.tag === "h4") return <h4 className="mt-3 text-[17px] font-semibold"><Children nodes={node.children} ctx={ctx} /></h4>;
      return <h2 id={anchorId(text)} className="rl-h2 mt-8 scroll-mt-28 text-[26px]"><Children nodes={node.children} ctx={ctx} /></h2>;
    }
    case "list":
      return node.listType === "number" ? (
        <ol className="flex list-decimal flex-col gap-2 pl-6"><Children nodes={node.children} ctx={ctx} /></ol>
      ) : (
        <ul className="flex list-disc flex-col gap-2 pl-6 marker:text-[var(--rl-cobalt)]"><Children nodes={node.children} ctx={ctx} /></ul>
      );
    case "listitem":
      return <li className="pl-1"><Children nodes={node.children} ctx={ctx} /></li>;
    case "quote":
      return <blockquote className="border-l-4 border-[var(--rl-cobalt)] pl-5 text-[19px] italic"><Children nodes={node.children} ctx={ctx} /></blockquote>;
    case "horizontalrule":
      return <hr className="my-4 border-[var(--rl-line)]" />;
    case "link":
    case "autolink": {
      const target = href(node, ctx);
      if (!target) return <Children nodes={node.children} ctx={ctx} />;
      const external = /^https?:\/\//.test(target);
      return <a href={target} className="rl-link" {...(external || node.fields?.newTab ? { target: "_blank", rel: "noopener noreferrer" } : {})}><Children nodes={node.children} ctx={ctx} /></a>;
    }
    case "upload": {
      const media = mediaOf(node.value);
      const src = mediaUrl(media, "cover");
      if (!src) return null;
      return <Figure src={src} alt={media?.alt ?? ""} caption={media?.credit ?? null} />;
    }
    case "block":
      return <Block fields={node.fields ?? {}} ctx={ctx} />;
    default:
      return node.children ? <Children nodes={node.children} ctx={ctx} /> : null;
  }
}

function Figure({ src, alt, caption }: { src: string; alt: string; caption: string | null }) {
  return (
    <figure className="my-2">
      <Image src={src} alt={alt} width={1600} height={800} unoptimized className="h-auto w-full rounded-[1.5rem] object-cover" />
      {caption && <figcaption className="rl-muted mt-2 text-[13px]">{caption}</figcaption>}
    </figure>
  );
}

function Block({ fields, ctx }: { fields: Record<string, unknown>; ctx: Context }): ReactNode {
  const text = (key: string) => (typeof fields[key] === "string" ? (fields[key] as string) : "");
  switch (fields.blockType) {
    case "toursRecomendados": {
      const tours = ((fields.tours as { slug?: string }[] | undefined) ?? []).map((tour) => (tour.slug ? ctx.listings[tour.slug] : undefined)).filter((tour): tour is ShowcaseListing => Boolean(tour));
      if (!tours.length) return null;
      return (
        <section className="not-prose my-4">
          {text("heading") && <h3 className="rl-h3 mb-4 text-[20px]">{text("heading")}</h3>}
          <div className={`grid gap-5 ${fields.layout === "grid" ? "sm:grid-cols-2" : ""}`}>{tours.map((tour, index) => <TourCard key={tour.code} listing={tour} base={ctx.base} index={index} />)}</div>
        </section>
      );
    }
    case "consejo": {
      const warning = fields.tone === "warning";
      const Icon = warning ? TriangleAlert : Lightbulb;
      return (
        <aside className="flex gap-4 rounded-[1.5rem] p-5" style={{ background: warning ? "var(--rl-coral-soft)" : "var(--rl-emerald-soft)" }}>
          <Icon size={20} className="mt-1 flex-none" style={{ color: warning ? "var(--rl-coral)" : "var(--rl-emerald)" }} />
          <div><p className="font-semibold">{text("title")}</p><p className="mt-1 text-[15.5px]">{text("text")}</p></div>
        </aside>
      );
    }
    case "cita":
      return (
        <blockquote className="border-l-4 border-[var(--rl-cobalt)] pl-5">
          <p className="text-[20px] italic leading-snug">«{text("quote")}»</p>
          <footer className="rl-muted mt-2 text-[14px]">{text("author")}</footer>
        </blockquote>
      );
    case "faq":
      return <FaqList items={(fields.items as { question: string; answer: string }[] | undefined) ?? []} />;
    case "cta": {
      const target = safeHref(text("href"));
      if (!target) return null;
      const link = target.startsWith("/") ? rlPath(ctx.base, target) : target;
      return (
        <div className="rl-panel flex flex-col items-start gap-3 p-6 sm:flex-row sm:items-center sm:justify-between">
          <div><p className="rl-h3 text-[19px]">{text("title")}</p>{text("text") && <p className="rl-muted mt-1 text-[15px]">{text("text")}</p>}</div>
          <Link href={link} className={fields.variant === "agency" ? "rl-btn" : "rl-cta"}>{text("label")}<ArrowRight size={16} /></Link>
        </div>
      );
    }
    case "galeria": {
      const images = ((fields.images as { image?: unknown; caption?: string }[] | undefined) ?? []).map((item) => ({ media: mediaOf(item.image as never), caption: item.caption ?? null })).filter((item) => mediaUrl(item.media, "card"));
      return (
        <div className="grid grid-cols-2 gap-3">
          {images.map((item, index) => (
            <figure key={index}>
              <Image src={mediaUrl(item.media, "card") ?? ""} alt={item.media?.alt ?? ""} width={640} height={480} unoptimized className="aspect-[4/3] h-auto w-full rounded-[1.25rem] object-cover" />
              {item.caption && <figcaption className="rl-muted mt-1.5 text-[12.5px]">{item.caption}</figcaption>}
            </figure>
          ))}
        </div>
      );
    }
    case "mapaRuta": {
      const stops = (fields.stops as { name: string; minutes?: number | null }[] | undefined) ?? [];
      return (
        <div className="rl-card p-6">
          {text("title") && <p className="rl-h3 mb-4 text-[19px]">{text("title")}</p>}
          <ol className="flex flex-col gap-3">
            {stops.map((stop, index) => (
              <li key={index} className="flex items-center gap-3">
                <span className="grid h-8 w-8 flex-none place-items-center rounded-full bg-[var(--rl-cobalt-soft)] text-[13px] font-bold text-[var(--rl-cobalt)]">{index + 1}</span>
                <span className="flex-1 font-medium">{stop.name}</span>
                {index > 0 && stop.minutes ? <span className="rl-muted inline-flex items-center gap-1 text-[13px]"><MapPin size={13} />{stop.minutes} min a pie</span> : null}
              </li>
            ))}
          </ol>
        </div>
      );
    }
    default:
      return null;
  }
}

export function FaqList({ items }: { items: { question: string; answer: string }[] }) {
  if (!items.length) return null;
  return (
    <div className="flex flex-col gap-3">
      {items.map((item) => (
        <details key={item.question} className="rl-faq rl-card px-6 py-5">
          <summary className="flex items-center justify-between gap-4 text-[16px] font-semibold">{item.question}<Plus size={18} className="rl-faq-icon flex-none text-[var(--rl-cobalt)] transition-transform" /></summary>
          <p className="rl-muted mt-3 text-[14.5px]">{item.answer}</p>
        </details>
      ))}
    </div>
  );
}

export function PostContent({ root, base, listings }: { root: LexicalNode | undefined; base: string; listings: Record<string, ShowcaseListing> }) {
  return <div className="flex flex-col gap-5"><Children nodes={root?.children} ctx={{ base, listings }} /></div>;
}
