import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { AuditTrail } from "@/features/admin/AdminParts";
import { LandingPageEditor, type SectionPreview } from "@/features/platform/landing/LandingPageEditor";
import { getPlansCatalog } from "@/features/software/data";
import { createLandingSite, SITE_CATALOG, type CatalogPage } from "@/features/software/content/site-content";
import { planTokens } from "@/features/software/content/tokens";
import type { LandingPhoto } from "@/features/software/home/photos";
import type { LandingSiteOverview } from "@/lib/landing-site";
import { currentProduct } from "@/lib/server/brand";
import { platformGet } from "@/lib/server/platform";

const PREVIEW_PHOTOS = 6;

const pageOf = (key: string) => SITE_CATALOG.pages.find((page) => page.key === key);

export async function generateMetadata({ params }: PageProps<"/plataforma/personalizacion/web/[pagina]">): Promise<Metadata> {
  return { title: `${pageOf((await params).pagina)?.label ?? "Web pública"} · Personalización` };
}

function previews(page: CatalogPage, site: ReturnType<typeof createLandingSite>): Record<string, SectionPreview> {
  return Object.fromEntries(
    page.sections.map((section) => {
      const content = site.section(page.key, section.key);
      const texts = section.fields.filter((field) => field.type === "text" || field.type === "title" || field.type === "long");
      const lead = texts.find((field) => field.type === "title") ?? texts[0];
      const lists = section.fields.filter((field) => field.type === "list");
      const photos = section.fields.flatMap((field) => {
        if (field.type === "photo") return [content.photo(field.key)];
        const photoKey = field.fields?.find((sub) => sub.type === "photo")?.key;
        return photoKey ? content.rows<Record<string, LandingPhoto | null>>(field.key).flatMap((row) => row[photoKey] ?? []) : [];
      });
      return [
        section.key,
        {
          lead: lead ? content.text(lead.key) : null,
          detail: texts.filter((field) => field !== lead && field.type === "long").map((field) => content.text(field.key))[0] ?? null,
          lists: lists.map((field) => `${field.label}: ${content.rows(field.key).length}`),
          photos: photos.slice(0, PREVIEW_PHOTOS),
        },
      ];
    }),
  );
}

export default async function LandingPageEditorPage({ params }: PageProps<"/plataforma/personalizacion/web/[pagina]">) {
  const page = pageOf((await params).pagina);
  if (!page) notFound();
  const [data, product, plans] = await Promise.all([platformGet<LandingSiteOverview>("/landing/site"), currentProduct(), getPlansCatalog()]);
  const site = createLandingSite(data.content, product, planTokens(plans));

  return (
    <div className="grid grid-cols-1 gap-5">
      <LandingPageEditor page={page} content={data.content} version={data.lock_version} previews={previews(page, site)} />
      <AuditTrail entries={data.history} href="/plataforma/auditoria" empty="La web pública conserva su contenido original." />
    </div>
  );
}
