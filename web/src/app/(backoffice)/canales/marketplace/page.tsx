import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { MarketplaceBoard } from "@/features/growth/MarketplaceBoard";
import type { MarketListings, MarketOrder, MarketPartnership, MarketSettlements } from "@/lib/growth";
import { getCachedResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Mercado entre agencias" };

export default async function MarketplacePage() {
  const [network, mine, partnerships, orders, settlements] = await Promise.all([
    getCachedResource<MarketListings>("/marketplace/listings", "No pudimos cargar el mercado entre agencias."),
    getCachedResource<MarketListings>("/marketplace/listings?filter[scope]=mine", "No pudimos cargar tus publicaciones."),
    getCachedResource<{ partnerships: MarketPartnership[] }>("/marketplace/partnerships", "No pudimos cargar las alianzas."),
    getCachedResource<{ orders: MarketOrder[] }>("/marketplace/orders", "No pudimos cargar las ventas."),
    getCachedResource<MarketSettlements>("/marketplace/settlements", "No pudimos cargar las liquidaciones."),
  ]);

  if (!network || !mine) {
    return <PageHeader title="Mercado entre agencias" subtitle="Tu rol no tiene acceso a esta sección." />;
  }

  const fee = Number(network.platform_fee_pct).toLocaleString("es-PE", { maximumFractionDigits: 2 });

  return (
    <>
      <PageHeader
        title="Mercado entre agencias"
        subtitle="Publica tus productos para otras agencias y vende los de operadores aliados."
        info={<InfoTip>El revendedor ve el precio público menos su comisión y vende con su margen. Cada venta con cupo se confirma al momento: crea la reserva en la agencia que opera el servicio y la de tu cliente en tu agencia, con su cuenta por cobrar y por pagar en Finanzas. Al cerrar cada periodo se liquidan las ventas de cada alianza. La plataforma cobra el {fee} % al vendedor en su suscripción.</InfoTip>}
      />
      <MarketplaceBoard network={network} mine={mine} partnerships={partnerships?.partnerships ?? []} orders={orders?.orders ?? []} settlements={settlements ?? null} />
    </>
  );
}
