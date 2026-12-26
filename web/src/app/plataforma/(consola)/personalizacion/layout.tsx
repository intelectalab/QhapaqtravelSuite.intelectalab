import { Building2, CreditCard, FileText, Images, LayoutTemplate, LogIn, MessageCircle, Newspaper, Palette, PanelsTopLeft, Rocket, Scale, Wrench } from "lucide-react";
import type { ReactNode } from "react";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { PathSectionNav } from "@/components/ui/PathSectionNav";
import { SectionLayout } from "@/components/ui/SectionNav";
import { SITE_CATALOG } from "@/features/software/content/site-content";
import { LANDING_BASE, LEGAL_ADMIN, landingPageHref } from "@/lib/landing-site";
import { currentProduct } from "@/lib/server/brand";

const ICONS: Record<string, ReactNode> = {
  general: <PanelsTopLeft size={16} />,
  inicio: <LayoutTemplate size={16} />,
  funciones: <Wrench size={16} />,
  planes: <CreditCard size={16} />,
  agencias: <Building2 size={16} />,
  blog: <Newspaper size={16} />,
  contacto: <MessageCircle size={16} />,
  suscripcion: <Rocket size={16} />,
  ingreso: <LogIn size={16} />,
};

export default async function PersonalizationLayout({ children }: { children: ReactNode }) {
  const product = await currentProduct();
  return (
    <>
      <PageHeader
        title="Personalización"
        subtitle={`Cómo se ve la consola y qué muestra la web pública de ${product.name}. Cada agencia personaliza lo suyo por separado.`}
        info={<InfoTip>Configuración define cómo trabaja la plataforma; Personalización, cómo se ve. Los cambios de la web pública se publican al guardar.</InfoTip>}
      />
      <SectionLayout
        nav={
          <PathSectionNav
            label="Secciones de personalización"
            groups={[
              { title: "Consola", items: [{ href: LANDING_BASE, label: "Nombre, logo y colores", icon: <Palette size={16} /> }] },
              {
                title: "Web pública",
                items: [
                  { href: `${LANDING_BASE}/imagenes`, label: "Imágenes", icon: <Images size={16} /> },
                  ...SITE_CATALOG.pages.map((page) => ({ href: landingPageHref(page.key), label: page.label, icon: ICONS[page.key] ?? <FileText size={16} /> })),
                  { href: LEGAL_ADMIN, label: "Textos legales", icon: <Scale size={16} /> },
                ],
              },
            ]}
          />
        }
      >
        {children}
      </SectionLayout>
    </>
  );
}
