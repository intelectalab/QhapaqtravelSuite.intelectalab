import { Bot, Building2, Eye, Mail, MessageCircle, MessagesSquare, PanelTop, Rocket, Target } from "lucide-react";
import { currentProduct } from "@/lib/server/brand";
import type { ReactNode } from "react";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { PathSectionNav } from "@/components/ui/PathSectionNav";
import { SectionLayout } from "@/components/ui/SectionNav";

const BASE = "/plataforma/marketing-vitrina";

export default async function MarketingVitrinaLayout({ children }: { children: ReactNode }) {
  const product = await currentProduct();
  return (
    <>
      <PageHeader
        title="Marketing de la vitrina"
        subtitle={`Visitas y conversiones de Rutas Libres, y la captación de la landing de ${product.name}: altas, comentarios del blog, popups, boletín y chatbot. Los artículos se escriben en el módulo Blog.`}
        info={<InfoTip>Las visitas se cuentan sin cookies en la vitrina y el blog. Las etiquetas de la vitrina se activan solo con la aprobación de otro Super Admin.</InfoTip>}
      />
      <SectionLayout
        nav={
          <PathSectionNav
            label="Secciones de marketing de la vitrina"
            groups={[
              { title: "Medición", items: [
                { href: BASE, label: "Visitas", icon: <Eye size={16} /> },
                { href: `${BASE}/agencias`, label: "Por agencia", icon: <Building2 size={16} /> },
              ] },
              { title: "Configuración", items: [
                { href: `${BASE}/etiquetas`, label: "Etiquetas y conversiones", icon: <Target size={16} /> },
              ] },
              { title: `Landing de ${product.name}`, items: [
                { href: `${BASE}/altas`, label: "Altas desde la landing", icon: <Rocket size={16} /> },
                { href: `${BASE}/comentarios`, label: "Comentarios", icon: <MessagesSquare size={16} /> },
                { href: `${BASE}/popups`, label: "Popups", icon: <PanelTop size={16} /> },
                { href: `${BASE}/boletin`, label: "Boletín", icon: <Mail size={16} /> },
                { href: `${BASE}/chatbot`, label: `Chatbot ${product.assistant}`, icon: <MessageCircle size={16} /> },
                { href: `${BASE}/rastreadores`, label: "Buscadores e IA", icon: <Bot size={16} /> },
              ] },
            ]}
          />
        }
      >
        {children}
      </SectionLayout>
    </>
  );
}
