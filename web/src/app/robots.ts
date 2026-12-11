import type { MetadataRoute } from "next";
import { crawlerRules, DEFAULT_CRAWLER_POLICY, type CrawlerPolicy } from "@/lib/crawlers";
import { apiFetch } from "@/lib/server/api";
import { SITE_PRIVATE_PATHS } from "@/lib/server/site-seo";

export const dynamic = "force-dynamic";

const PRIVATE = ["/api/", "/plataforma", "/portal", "/proveedor", "/propuesta", "/widget", "/c/", "/software/suscribirse", "/software/bienvenido", "/software/boletin", "/software/alta-con-google", "/software/vista-previa", ...SITE_PRIVATE_PATHS.map((path) => `/sitio/*${path}`)];

export default async function robots(): Promise<MetadataRoute.Robots> {
  const result = await apiFetch<CrawlerPolicy>("/public/landing/robots", { auth: false }).catch(() => null);
  return { rules: crawlerRules(result?.ok && result.data ? result.data : DEFAULT_CRAWLER_POLICY, PRIVATE) };
}
