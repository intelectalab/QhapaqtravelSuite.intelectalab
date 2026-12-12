import type { ReactNode } from "react";
import { currentProduct } from "@/lib/server/brand";
import { ProductText } from "@/components/shell/BrandMark";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { TabbedCard } from "@/components/ui/RouteTabs";
import type { PostsOverview } from "@/lib/landing-content";
import { BLOG_SITES } from "@/lib/platform-blog";
import { platformGet } from "@/lib/server/platform";
import type { PostsOverview as ShowcasePostsOverview } from "@/lib/vitrina";

export default async function PlatformBlogLayout({ children }: { children: ReactNode }) {
  const [kipu, showcase] = await Promise.all([platformGet<PostsOverview>("/landing/posts"), platformGet<ShowcasePostsOverview>("/showcase/posts")]);

  return (
    <>
      <PageHeader
        title="Blog"
        subtitle={<ProductText text="Artículos del blog de {producto} y del blog de Rutas Libres: se escriben, se publican y se archivan desde aquí." />}
        info={<InfoTip>Cada blog tiene sus reglas para publicar. <ProductText text="{producto}" /> pide categoría y {kipu.rules.min_words} palabras; Rutas Libres pide {showcase.rules.min_words} palabras y {showcase.rules.min_listings} tours enlazados de la ciudad. Los comentarios se moderan en Marketing de la vitrina.</InfoTip>}
      />
      <TabbedCard
        tabs={[
          { href: BLOG_SITES.kipucontrol.list, label: (await currentProduct()).name, count: kipu.items.length },
          { href: BLOG_SITES["rutas-libres"].list, label: BLOG_SITES["rutas-libres"].label, count: showcase.items.length },
        ]}
      >
        {children}
      </TabbedCard>
    </>
  );
}
