import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { ConsultModeNotice } from "@/components/ui/ConsultMode";
import { InfoTip } from "@/components/ui/InfoTip";
import { CarouselBoard } from "@/features/catalog/carousel/CarouselBoard";
import { getCarousel, getCarousels, getProductFormOptions } from "@/lib/server/catalog";

export const metadata: Metadata = { title: "Carruseles" };

export default async function CarruselesPage({ searchParams }: PageProps<"/catalogo/carruseles">) {
  const { producto } = await searchParams;
  const code = typeof producto === "string" && producto !== "" ? producto : null;
  const [overview, options, detail] = await Promise.all([getCarousels(), getProductFormOptions(), code ? getCarousel(code) : Promise.resolve(null)]);

  if (!overview) {
    return <PageHeader title="Carruseles" subtitle="Tu rol no tiene acceso a esta sección." />;
  }

  return (
    <>
      <PageHeader
        title="Carruseles"
        subtitle="Las fotos que ve el público en la página de cada tour, paquete y experiencia."
        info={<InfoTip>Cada producto tiene su propio carrusel, el mismo que encuentras en su ficha, sección Carrusel. Aquí los ves todos juntos para saber cuáles ya tienen fotos visibles y cuáles todavía muestran la ilustración generada.</InfoTip>}
      />
      <ConsultModeNotice permissions={["catalog.products.update"]} what="subir ni ordenar fotos" />
      <CarouselBoard overview={overview} detail={detail} canEdit={options?.can_update ?? false} />
    </>
  );
}
