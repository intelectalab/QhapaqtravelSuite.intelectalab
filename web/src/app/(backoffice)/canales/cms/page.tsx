import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { CmsTable, ContentFormAction } from "@/features/channels/CmsContents";
import { type CmsOverview, withoutArticles } from "@/lib/channels";
import { getResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Páginas del sitio" };

export default async function CmsPage() {
  const loaded = await getResource<CmsOverview>("/cms/contents", "No pudimos cargar los contenidos.");
  const overview = loaded ? withoutArticles(loaded) : null;

  if (!overview) {
    return <PageHeader title="Páginas del sitio" subtitle="Tu rol no tiene acceso a esta sección." />;
  }

  return (
    <>
      <PageHeader
        title="Páginas del sitio"
        subtitle="Páginas, banners, landings y textos legales del sitio web y los portales. Los artículos se escriben en Blog."
        info={<InfoTip>Solo lo publicado llega a los canales. Para publicar hace falta el título SEO; devolver o despublicar pide un motivo que queda en la bitácora.</InfoTip>}
        actions={overview.can_publish || overview.can_edit ? <ContentFormAction overview={overview} /> : undefined}
      />
      <CmsTable overview={overview} />
    </>
  );
}
