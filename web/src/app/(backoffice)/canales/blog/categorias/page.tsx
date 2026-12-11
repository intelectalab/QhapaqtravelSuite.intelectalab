import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { TabbedCard } from "@/components/ui/RouteTabs";
import { BlogCategoriesTable } from "@/features/channels/BlogExtras";
import { BLOG_TABS, CMS_ARTICLE, type CmsCategories, type CmsOverview } from "@/lib/channels";
import { getResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Categorías del blog" };

export default async function AgencyBlogCategoriesPage() {
  const [overview, categories] = await Promise.all([
    getResource<CmsOverview>(`/cms/contents?filter[type]=${encodeURIComponent(CMS_ARTICLE)}`, "No pudimos cargar los artículos."),
    getResource<CmsCategories>("/cms/categories", "No pudimos cargar las categorías."),
  ]);

  if (!overview || !categories) {
    return <PageHeader title="Blog" subtitle="Tu rol no tiene acceso a esta sección." />;
  }

  return (
    <>
      <PageHeader
        title="Blog"
        subtitle="Artículos del blog de tu sitio web: guías, consejos y novedades que atraen visitas y enlazan a tus tours."
        info={<InfoTip>Las categorías activas aparecen como filtros en el blog de tu sitio, con su nombre en inglés cuando el visitante elige ese idioma. Archivar una categoría no cambia los artículos que la usan.</InfoTip>}
      />
      <TabbedCard tabs={BLOG_TABS(overview.items.length, categories.active)} padded={false}>
        <BlogCategoriesTable data={categories} canEdit={overview.can_publish} />
      </TabbedCard>
    </>
  );
}
