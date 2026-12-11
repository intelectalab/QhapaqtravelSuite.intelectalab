import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { TabbedCard } from "@/components/ui/RouteTabs";
import { AgencyPostsTable } from "@/features/channels/AgencyBlog";
import { BLOG_TABS, CMS_ARTICLE, type CmsOverview } from "@/lib/channels";
import { getResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Blog" };

export default async function AgencyBlogPage() {
  const overview = await getResource<CmsOverview>(`/cms/contents?filter[type]=${encodeURIComponent(CMS_ARTICLE)}`, "No pudimos cargar los artículos.");

  if (!overview) {
    return <PageHeader title="Blog" subtitle="Tu rol no tiene acceso a esta sección." />;
  }

  return (
    <>
      <PageHeader
        title="Blog"
        subtitle="Artículos del blog de tu sitio web: guías, consejos y novedades que atraen visitas y enlazan a tus tours."
        info={<InfoTip>Cada artículo pasa por revisión antes de publicarse. Para publicar hace falta el título SEO. Solo lo publicado se ve en tu sitio. Las categorías agrupan los artículos y el visitante las usa como filtros.</InfoTip>}
      />
      <TabbedCard tabs={BLOG_TABS(overview.items.length, overview.categories?.length)} padded={false}>
        <AgencyPostsTable overview={overview} />
      </TabbedCard>
    </>
  );
}
