import { MoreActions } from "@/components/table/RowActions";
import { Baby, BadgePercent, BedDouble, Boxes, Box, CalendarRange, ChartPie, Clock, Coins, FileText, GitBranch, History, Images, Link2, ListChecks, LayoutDashboard, MapPin, MapPinned, PackagePlus, Radio, Route, ScrollText, ShieldCheck, ShoppingBag, Signpost, SlidersHorizontal, Truck, Users, Wallet, Warehouse, Waypoints, type LucideIcon } from "lucide-react";
import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { PageHeader } from "@/components/shell/PageHeader";
import { Badge } from "@/components/ui/Badge";
import { SectionLayout, SectionNav } from "@/components/ui/SectionNav";
import { RecordBand, RecordChip, RecordPanel, ToneScope, RecordBadge } from "@/components/ui/Tinted";
import { durationLabel, PRODUCT_STATUS } from "@/lib/catalog";
import { formatMoney } from "@/lib/format";
import { resolveSections } from "@/lib/sections";
import type { B2bProductRates, PromotionCatalog } from "@/lib/channels";
import { getCarousel, getProduct, getProductBookingConfig, getProductEditor, getProductFormOptions, getProductOverview, getProductTranslations } from "@/lib/server/catalog";
import { getDepartures } from "@/lib/server/catalog-board";
import { getResource } from "@/lib/server/resource";
import type { TripCatalogView } from "@/lib/trip";
import { ProductDeleteAction, ProductLifecycleActions } from "@/features/catalog/ProductForms";
import { ProductHighlights } from "@/features/catalog/ProductHighlights";
import { ProductLifecycle, ProductStatusNotice, StoreWithoutRateNotice } from "@/features/catalog/product360/ProductHeader";
import { PRODUCT_SECTION_GROUPS, productTabs } from "@/features/catalog/product360/ProductTabs";
import { DownloadButton } from "@/components/ui/DownloadButton";
import { DuplicateProductAction } from "@/features/catalog/product360/ProductVersionTools";
import { ProductWizardAction } from "@/features/catalog/wizard/ProductWizard";
import type { RouteStopList } from "@/features/catalog/RouteStops";

const SECTION_ICONS: Record<string, LucideIcon> = {
  general: LayoutDashboard,
  contenido: FileText,
  carrusel: Images,
  politicas: ScrollText,
  inclusiones: ListChecks,
  personalizacion: SlidersHorizontal,
  componentes: Boxes,
  itinerario: Route,
  proveedores: Truck,
  disponibilidad: Warehouse,
  salidas: CalendarRange,
  tarifas: Coins,
  temporadas: Clock,
  recorrido: Waypoints,
  rentabilidad: ChartPie,
  promociones: BadgePercent,
  b2b: Users,
  canales: Radio,
  relacionados: Link2,
  uso: ShoppingBag,
  versiones: GitBranch,
  historial: History,
  pasajeros: Baby,
  adicionales: PackagePlus,
  alojamiento: BedDouble,
  tramos: Signpost,
  pago: Wallet,
  recojo: MapPinned,
  reglas: ShieldCheck,
};

export async function generateMetadata({ params }: PageProps<"/catalogo/productos/[code]">): Promise<Metadata> {
  const { code } = await params;
  return { title: (await getProduct(code)).name };
}

export default async function ProductoPage({ params, searchParams }: PageProps<"/catalogo/productos/[code]">) {
  const { code } = await params;
  const { editar, seccion } = await searchParams;
  const [product, options, translations, editor, overview, booking] = await Promise.all([getProduct(code), getProductFormOptions(), getProductTranslations(code), getProductEditor(code), getProductOverview(code), getProductBookingConfig(code, seccion === "reglas")]);
  if (!options || !editor || !overview) notFound();
  const promotions = seccion === "promociones" && options.can_update ? await getResource<PromotionCatalog>("/channels/ecommerce/promotions", "No pudimos cargar las promociones.") : null;
  const trip = booking?.accommodation.enabled ? await getResource<TripCatalogView>(`/catalog/products/${encodeURIComponent(product.code)}/trip`, "No pudimos cargar el viaje por tramos.") : null;
  const departures = seccion === "salidas" ? (await getDepartures()).departures : null;
  const carousel = seccion === "carrusel" ? await getCarousel(code) : null;
  const routeStops = await getResource<RouteStopList>(`/catalog/products/${encodeURIComponent(product.code)}/route-stops`, "No pudimos cargar el recorrido.");
  const b2bRates = seccion === "b2b" && options.can_update && overview.b2b !== null ? await getResource<B2bProductRates>("/channels/b2b/product-rates", "No pudimos cargar las tarifas B2B.") : null;

  const status = PRODUCT_STATUS[product.status];
  const editable = options.can_update && product.status !== "ARCHIVED";
  const sale = product.price_from;
  const tabs = productTabs({ product, editor, overview, options, translations, promotions, booking, trip, departures, carousel, b2bRates, routeStops });
  const requested = Array.isArray(seccion) ? seccion[0] : seccion;
  const hiddenSection = requested !== undefined && requested in SECTION_ICONS && !tabs.some((tab) => tab.id === requested);
  const base = `/catalogo/productos/${encodeURIComponent(product.code)}`;
  const { active: activeId, groups } = resolveSections(
    base,
    PRODUCT_SECTION_GROUPS.flatMap((group) =>
      group.ids.map((id) => {
        const tab = tabs.find((item) => item.id === id);
        const Icon = SECTION_ICONS[id];
        return { group: group.title, id, label: tab?.label ?? id, count: tab?.count, icon: Icon ? <Icon size={15} /> : undefined, show: tab !== undefined };
      }),
    ),
    seccion,
  );
  const active = tabs.find((tab) => tab.id === activeId) ?? tabs[0];

  return (
    <ToneScope tone={status.tone}>
      <PageHeader
        back={{ href: "/catalogo/productos", label: "Productos" }}
        jump={false}
        leading={
          <RecordBadge>
            <Box size={24} />
          </RecordBadge>
        }
        title={product.name}
        info={
          <span className="ml-2 flex-none">
            <Badge tone={status.tone}>{status.label}</Badge>
          </span>
        }
        subtitle={`${product.code} · SKU ${product.sku} · ${product.type} · ${product.category}${product.subcategory ? ` › ${product.subcategory}` : ""}`}
        actions={
          <>
            {editable && <ProductWizardAction options={options} initial={editor} defaultOpen={editar === "1"} />}
            <ProductLifecycleActions product={product} options={options} />
            <MoreActions>
            <DownloadButton href={`/catalogo/productos/${encodeURIComponent(product.code)}/ficha`} label="Ficha comercial" pendingLabel="Generando…" />
            {options.can_create && <DuplicateProductAction code={product.code} name={product.name} />}
            {options.can_activate && !["ACTIVE", "SUSPENDED"].includes(product.status) && <ProductDeleteAction product={product} />}
            </MoreActions>
          </>
        }
      />

      <ProductStatusNotice product={product} overview={overview} />
      <StoreWithoutRateNotice product={product} />
      {hiddenSection && <p role="status" className="mb-5 rounded-xl border border-warn/35 bg-warn/[0.09] px-4 py-3 text-[13.5px]">La sección que pediste no está disponible para tu rol. Te mostramos la ficha general.</p>}

      <RecordBand>
        <div className="grid gap-6 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]">
          <div>
            <p className="text-[13px] font-medium text-fg-2">{sale ? `Desde, por ${sale.segment ? sale.segment.toLowerCase() : "pasajero"}` : "Precio"}</p>
            <p className="mt-1 text-[28px] font-bold leading-none tracking-[-0.03em]">{sale ? formatMoney(sale.amount, sale.currency) : "Sin tarifa"}</p>
            <div className="mt-4 flex flex-wrap gap-2">
              <RecordChip icon={<Clock size={14} />}>
                {durationLabel(product.duration)} · {product.modality.toLowerCase()}
              </RecordChip>
              <RecordChip icon={<Users size={14} />}>{product.pax.min === product.pax.max ? `${product.pax.min} pasajeros` : `${product.pax.min} a ${product.pax.max} pasajeros`}</RecordChip>
              <RecordChip icon={<MapPin size={14} />}>{product.destination_path}</RecordChip>
            </div>
          </div>
          <RecordPanel solid>
            <ProductHighlights product={product} />
          </RecordPanel>
        </div>
      </RecordBand>

      <ProductLifecycle product={product} overview={overview} seesCost={options.sees_cost} seesMargin={options.sees_margin} />

      <SectionLayout nav={<SectionNav label="Secciones del producto" groups={groups} active={active.id} testId="product-sections" />}>
        <div key={active.id} className="motion-safe:animate-[rise-in_280ms_ease-out_backwards]">
          {active.render()}
        </div>
      </SectionLayout>
    </ToneScope>
  );
}
