import "server-only";
import { withProduct } from "@/lib/brand";
import { formatMoney } from "@/lib/format";
import { currentProduct } from "@/lib/server/brand";
import { getBlogList, getBlogPost, softwareOrigin } from "@/lib/server/landing-content";
import { legalHref, type LegalKey } from "./content/legal";
import { getLegalStatus } from "./content/legal-server";
import { getLandingSite } from "./content/server";
import { getPlansCatalog } from "./data";
import { areaContents } from "./ModuleAreas";

const PAGES = [
  ["/", "Inicio: qué resuelve {producto}, recorrido de la consulta a la cobranza y preguntas frecuentes."],
  ["/software/modulos", "Módulos del sistema agrupados por área de trabajo."],
  ["/software/planes", "Planes, precios en soles, comparativo de funciones y adicionales."],
  ["/software/agencias", "Agencias y operadores que usan {producto}."],
  ["/software/blog", "Blog con guías de ventas, SUNAT, operación, SEO e IA para agencias."],
  ["/software/contacto", "Solicitar una demo o hablar con ventas."],
];

const LEGAL: [LegalKey, string][] = [
  ["terminos", "Términos del servicio"],
  ["privacidad", "Política de privacidad según la Ley 29733"],
];

export async function llmsText(full: boolean): Promise<string> {
  const [origin, catalog, blog, product, site, legal] = await Promise.all([softwareOrigin(), getPlansCatalog(), getBlogList({ site: "kipucontrol" }), currentProduct(), getLandingSite(), getLegalStatus()]);
  const lines: string[] = [`# ${product.name}`, "", `> ${site.section("general", "buscadores").text("descripcion")}`, ""];

  lines.push("## Producto", "");
  for (const area of areaContents(site)) lines.push(`- ${area.title}: ${area.pitch}`);
  lines.push("");

  if (catalog) {
    lines.push("## Planes", "", "Precios mensuales en soles, sin IGV.", "");
    for (const plan of catalog.plans) {
      const trial = plan.trial_days > 0 ? `, ${plan.trial_days} días de prueba` : "";
      lines.push(`- ${plan.name}: ${formatMoney(plan.price_month, plan.currency)} al mes o ${formatMoney(plan.price_year, plan.currency)} al año${trial}. ${plan.highlights.slice(0, 3).join(". ")}`.trim());
    }
    lines.push("");
    const questions = site.faq.filter((item) => site.shows("inicio", "preguntas") || (item.plans && site.shows("planes", "preguntas")));
    if (questions.length > 0) lines.push("## Preguntas frecuentes", "", ...questions.map((item) => `- ${item.question} ${item.answer}`), "");
  }

  lines.push("## Páginas", "");
  const pages = [...PAGES, ...LEGAL.map(([key, text]) => [legalHref(key), `${text}${legal[key].provisional ? " (texto provisional)" : ""}.`])];
  for (const [path, text] of pages) lines.push(`- [${path}](${origin}${path === "/" ? "" : path}): ${withProduct(text, product)}`);
  lines.push("");

  if (blog && blog.items.length > 0) {
    lines.push("## Artículos del blog", "");
    if (!full) {
      for (const card of blog.items) lines.push(`- [${card.title}](${origin}${card.href}): ${card.excerpt}`);
    } else {
      const posts = await Promise.all(blog.items.map((card) => getBlogPost(card.slug)));
      for (const post of posts) {
        if (!post) continue;
        lines.push(`### ${post.title}`, "", `${origin}${post.href}`, "", post.excerpt, "", post.body.replace(/\[\[maqueta:[a-z-]+\]\]\n?/g, ""), "");
        for (const item of post.faq) lines.push(`- ${item.q} ${item.a}`);
        lines.push("");
      }
    }
  }

  return `${lines.join("\n").replace(/\n{3,}/g, "\n\n").trim()}\n`;
}

export function llmsResponse(body: string): Response {
  return new Response(body, { headers: { "Content-Type": "text/plain; charset=utf-8", "Cache-Control": "public, max-age=3600" } });
}
