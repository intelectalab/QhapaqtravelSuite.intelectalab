import { blogLanguages, localizedBlogUrl } from "@/lib/blog-locales";
import { blogCities, destinationPath } from "@/lib/rutas-libres";
import { getRlListings, getRlOverview, getRlPosts, rlOrigin } from "@/lib/server/rutas-libres";

const escapeXml = (value: string) => value.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");

interface Entry {
  url: string;
  priority: number;
  lastmod?: string | null;
  languages?: Record<string, string>;
}

function entryXml(entry: Entry): string {
  const links = Object.entries(entry.languages ?? {}).map(([lang, href]) => `\n    <xhtml:link rel="alternate" hreflang="${lang}" href="${escapeXml(href)}" />`).join("");
  return `  <url>\n    <loc>${escapeXml(entry.url)}</loc>${links}${entry.lastmod ? `\n    <lastmod>${entry.lastmod.slice(0, 10)}</lastmod>` : ""}\n    <priority>${entry.priority.toFixed(1)}</priority>\n  </url>`;
}

export async function GET() {
  const [origin, overview, listings, posts] = await Promise.all([rlOrigin(), getRlOverview(), getRlListings(""), getRlPosts()]);
  const entries: Entry[] = [
    { url: origin, priority: 1 },
    { url: `${origin}/agencias`, priority: 0.7 },
    { url: `${origin}/blog`, priority: 0.7 },
    ...blogCities(posts).map((city) => ({ url: `${origin}${destinationPath(city)}`, priority: 0.6 })),
    ...overview.cities.map((city) => ({ url: `${origin}/${city.id}`, priority: 0.9 })),
    ...listings.items.map((listing) => ({ url: `${origin}/tour/${listing.slug}`, priority: 0.8, lastmod: listing.updated_at })),
    ...posts.flatMap((post) => {
      const url = `${origin}/blog/${post.slug}`;
      const locales = post.locales ?? ["es"];
      const languages = locales.length > 1 ? blogLanguages(url, locales) : undefined;
      return locales.map((locale) => ({ url: localizedBlogUrl(url, locale), priority: 0.6, lastmod: post.updated_at, languages }));
    }),
  ];
  const body = entries.map(entryXml).join("\n");
  return new Response(`<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">\n${body}\n</urlset>\n`, { headers: { "Content-Type": "application/xml; charset=utf-8", "Cache-Control": "public, max-age=3600" } });
}
