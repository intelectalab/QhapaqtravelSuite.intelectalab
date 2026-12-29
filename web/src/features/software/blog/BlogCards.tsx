import Image from "next/image";
import Link from "next/link";
import { blogImageHref } from "@/lib/platform-blog";
import { cn } from "@/lib/cn";
import { formatDate } from "@/lib/format";
import { type BlogCard, formatReads } from "@/lib/landing-content";
import type { LandingPhoto } from "../home/photos";

const FEATURED_POSITION = 5;

function Cover({ card, covers, sizes, className, position }: { card: BlogCard; covers: LandingPhoto[]; position: number; sizes: string; className?: string }) {
  return (
    <span className={cn("site-photo relative block overflow-hidden rounded-[6px] bg-surface-2", className)}>
      {card.cover ? (
        <span role="img" aria-label={card.cover.alt ?? card.title} className="absolute inset-0 bg-cover bg-center" style={{ backgroundImage: `url(${blogImageHref(card.cover.id)})` }} />
      ) : (
        <Image src={covers[position % covers.length].src} alt="" fill sizes={sizes} className="object-cover" />
      )}
    </span>
  );
}

export function AuthorAvatar({ name, size = 32 }: { name: string; size?: number }) {
  const initials = name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part[0] ?? "")
    .join("")
    .toUpperCase();
  return (
    <span aria-hidden style={{ width: size, height: size }} className="grid flex-none place-items-center rounded-full bg-[color-mix(in_srgb,var(--t1)_14%,var(--surface))] text-[13px] font-semibold text-title">
      {initials}
    </span>
  );
}

export function PostMeta({ card, className }: { card: BlogCard; className?: string }) {
  return <p className={cn("text-[14px] text-fg-3", className)}>{[formatDate(card.published_at), `${card.reading_minutes} min`, formatReads(card.reads)].join(" · ")}</p>;
}

function Kicker({ card }: { card: BlogCard }) {
  return <span className="text-[14px] font-semibold text-accent">{[card.category_label, card.site === "kipucontrol" ? null : card.site_label].filter(Boolean).join(", ")}</span>;
}

export function PostCard({ card, covers, position = 0 }: { card: BlogCard; covers: LandingPhoto[]; position?: number }) {
  return (
    <Link href={card.href} className="site-card group block">
      <Cover card={card} covers={covers} position={position} sizes="(min-width: 640px) 370px, 100vw" className="aspect-[3/2]" />
      <span className="mt-3 block">
        <Kicker card={card} />
      </span>
      <h3 className="mt-1 text-[18px] leading-[1.35] text-title underline-offset-4 group-hover:underline">{card.title}</h3>
      <p className="mt-1.5 line-clamp-2 text-[15px] leading-[1.55] text-fg-2">{card.excerpt}</p>
      <PostMeta card={card} className="mt-2" />
    </Link>
  );
}

export function FeaturedPost({ card, covers }: { card: BlogCard; covers: LandingPhoto[] }) {
  return (
    <Link href={card.href} className="site-card group grid gap-x-10 gap-y-5 md:grid-cols-2 md:items-center">
      <Cover card={card} covers={covers} position={FEATURED_POSITION} sizes="(min-width: 768px) 540px, 100vw" className="aspect-[3/2]" />
      <div>
        <Kicker card={card} />
        <h2 className="mt-1.5 text-[25px] leading-[1.25] text-title underline-offset-4 group-hover:underline sm:text-[30px]">
          {card.title} {card.title_accent}
        </h2>
        <p className="mt-3 text-[16px] leading-[1.6] text-fg-2">{card.excerpt}</p>
        <p className="mt-4 text-[15px] text-fg">
          {card.author}
          {card.author_role && <span className="text-fg-3">, {card.author_role}</span>}
        </p>
        <PostMeta card={card} className="mt-0.5" />
      </div>
    </Link>
  );
}

export function PopularList({ cards }: { cards: BlogCard[] }) {
  return (
    <ol>
      {cards.map((card) => (
        <li key={card.id} className="border-t border-line py-3">
          <Link href={card.href} className="block text-[15px] font-semibold leading-snug text-fg underline-offset-4 hover:underline">
            {card.title}
          </Link>
          <span className="mt-0.5 block text-[14px] text-fg-3">{formatReads(card.reads)}</span>
        </li>
      ))}
    </ol>
  );
}
