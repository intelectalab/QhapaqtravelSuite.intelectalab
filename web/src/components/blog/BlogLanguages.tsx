import { Languages } from "lucide-react";
import Link from "next/link";
import { BLOG_LOCALES, type BlogLocale, localizedBlogUrl } from "@/lib/blog-locales";

export function BlogLanguages({ path, locales, current, className = "", linkClassName = "" }: { path: string; locales?: BlogLocale[]; current: BlogLocale; className?: string; linkClassName?: string }) {
  const others = (locales ?? ["es"]).filter((locale) => locale !== current);
  if (others.length === 0) return null;
  return (
    <nav aria-label="Idiomas del artículo" className={`flex flex-wrap items-center gap-2 text-[13px] ${className}`}>
      <Languages size={15} aria-hidden />
      {others.map((locale) => (
        <Link key={locale} href={localizedBlogUrl(path, locale)} hrefLang={BLOG_LOCALES[locale].hreflang} lang={BLOG_LOCALES[locale].hreflang} className={linkClassName}>
          {BLOG_LOCALES[locale].read}
        </Link>
      ))}
    </nav>
  );
}
