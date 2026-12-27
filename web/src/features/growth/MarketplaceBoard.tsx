"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { ArrowDownLeft, ArrowUpRight, Check, CircleDollarSign, Handshake, MapPin, Network, Plus, Radio, ReceiptText, ShoppingBag, Store, X } from "lucide-react";
import Link from "next/link";
import { type ReactNode, useActionState, useState } from "react";
import { decidePartnership, requestPartnership, saveListing, sellListing } from "@/app/(backoffice)/canales/marketplace/actions";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import { Button } from "@/components/ui/Button";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { EmptyState } from "@/components/ui/EmptyState";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { SwitchField } from "@/components/ui/SwitchField";
import { Tabs } from "@/components/ui/Tabs";
import { TextArea } from "@/components/ui/TextArea";
import { DateField } from "@/components/ui/DateField";
import { TextField } from "@/components/ui/TextField";
import { TintTile } from "@/components/ui/Tinted";
import { formatDate, formatDateTime, formatMoney } from "@/lib/format";
import type { MarketListing, MarketListings, MarketOrder, MarketPartnership, MarketSettlement, MarketSettlements } from "@/lib/growth";
import type { StepResult } from "@/lib/server/resource";
import { KpiRow, PlanNotice, StatusPill } from "./GrowthUi";

const initial: StepResult = { message: null, done: false };

const DECISION_LABELS: Record<string, string> = { aceptar: "Aceptar", rechazar: "Rechazar", suspender: "Suspender", reactivar: "Reactivar", terminar: "Terminar" };

const PARTNERSHIP_LABELS: Record<string, string> = { solicitada: "Solicitud enviada", activa: "Aliados", rechazada: "Rechazada", suspendida: "Suspendida", terminada: "Terminada" };

function PublishForm({ mine, listing }: { mine: MarketListings; listing?: MarketListing }) {
  const product = useProduct();
  const [publish, setPublish] = useState(true);
  const [refreshPrice, setRefreshPrice] = useState(false);
  return (
    <PanelAction<StepResult>
      label="Publicar producto"
      icon={<Plus size={16} strokeWidth={2.4} />}
      variant="primary"
      formId={listing ? `pub-${listing.id}` : "pub-nueva"}
      title={listing ? `Editar ${listing.title}` : "Publicar en el mercado entre agencias"}
      description={`Otras agencias de ${product.name} lo verán a precio neto y lo podrán vender con su margen, una vez que aceptes la alianza.`}
      submitLabel={listing ? "Guardar cambios" : "Publicar"}
      action={saveListing}
      initial={initial}
      testId={listing ? undefined : "listing-create"}
      trigger={listing ? (open) => <RowIcon tone="edit" label="Editar publicación" onClick={open} /> : undefined}
    >
      {() => (
        <>
          {listing ? <input type="hidden" name="id" value={listing.id} /> : <input type="hidden" name="publish" value={publish ? "1" : "0"} />}
          {listing && <input type="hidden" name="refresh_price" value={refreshPrice ? "1" : "0"} />}
          {!listing && <SelectField label="Producto" name="product" searchable options={mine.products} placeholder="Elegir producto activo" />}
          <TextField label="Título visible" name="title" minLength={3} maxLength={200} defaultValue={listing?.title} hint={listing ? undefined : "Si lo dejas vacío, se usa el nombre del producto."} />
          <TextArea label="Resumen" name="summary" rows={3} maxLength={1000} defaultValue={listing?.summary ?? undefined} />
          <TextField label="Comisión para el revendedor (%)" name="reseller_commission_pct" type="number" step="0.01" min={0} max={40} required defaultValue={listing?.reseller_commission_pct ?? String(mine.default_commission_pct ?? 15)} hint={listing ? undefined : "La sugerida sale de Configuración › Catálogo."} />
          {listing ? (
            <>
              <SelectField label="Estado" name="status" options={[{ value: "publicado", label: "Publicado" }, { value: "pausado", label: "Pausado" }, { value: "borrador", label: "Borrador" }, { value: "retirado", label: "Retirado (no se puede deshacer)" }]} defaultValue={listing.status} />
              <SwitchField label="Actualizar el precio desde" name="refresh_switch" checked={refreshPrice} onCheckedChange={setRefreshPrice} hint="Toma la tarifa vigente más baja del producto." />
            </>
          ) : (
            <SwitchField label="Publicar ahora" name="publish_switch" checked={publish} onCheckedChange={setPublish} hint="Si lo apagas, queda en borrador." />
          )}
        </>
      )}
    </PanelAction>
  );
}

function RequestForm({ listing, fee }: { listing: MarketListing; fee: string }) {
  const [terms, setTerms] = useState("prepago");
  return (
    <PanelAction<StepResult>
      label="Pedir alianza"
      formId={`alianza-${listing.id}`}
      title={`Alianza con ${listing.seller}`}
      description={`Comisión para ti: ${Number(listing.reseller_commission_pct)} %. La plataforma cobra el ${Number(fee)} % al vendedor.`}
      submitLabel="Enviar solicitud"
      action={requestPartnership}
      initial={initial}
      trigger={(open) => <Button size="sm" variant="secondary" icon={<Handshake size={14} />} onClick={open}>Pedir alianza</Button>}
    >
      {() => (
        <>
          <input type="hidden" name="listing" value={listing.id} />
          <ChoiceGroup label="Forma de pago" name="payment_terms" options={[{ value: "prepago", label: "Prepago" }, { value: "credito", label: "Crédito" }]} defaultValue={terms} onChange={setTerms} />
          {terms === "credito" && <TextField label="Línea de crédito solicitada" name="credit_limit" type="number" step="0.01" min={0} />}
        </>
      )}
    </PanelAction>
  );
}

function SellForm({ listing, clients }: { listing: MarketListing; clients: MarketListings["clients"] }) {
  return (
    <PanelAction<StepResult>
      label="Vender"
      formId={`venta-${listing.id}`}
      title={`Vender ${listing.title}`}
      description={`Se confirma al momento si ${listing.seller} tiene cupo: recibe su reserva y a ti se te crea la reserva de tu cliente.${listing.net_price ? ` Precio neto ${formatMoney(listing.net_price, listing.currency)} por pasajero.` : ""}`}
      submitLabel="Registrar venta"
      action={sellListing}
      initial={initial}
      trigger={(open) => <Button size="sm" variant="primary" icon={<ShoppingBag size={14} />} onClick={open}>Vender</Button>}
    >
      {() => (
        <>
          <input type="hidden" name="listing" value={listing.id} />
          <SelectField label="Cliente" name="client_id" options={clients} placeholder="Elegir cliente de tu cartera" searchable />
          <div className="grid grid-cols-2 gap-3">
            <TextField label="Pasajeros" name="pax" type="number" min={1} max={99} required defaultValue="2" />
            <DateField label="Fecha de viaje" name="travel_date" required />
          </div>
          <TextField label="Monto de la venta" name="gross_amount" type="number" step="0.01" min={0} required={!listing.from_price} hint={listing.from_price ? `Si lo dejas vacío: ${formatMoney(listing.from_price, listing.currency)} por pasajero.` : "La publicación no tiene precio desde."} />
        </>
      )}
    </PanelAction>
  );
}

function DecideButton({ partnership, decision }: { partnership: MarketPartnership; decision: string }) {
  const [state, run, pending] = useActionState(decidePartnership, initial);
  const positive = decision === "aceptar" || decision === "reactivar";
  return (
    <form action={run} className="contents">
      <input type="hidden" name="id" value={partnership.id} />
      <input type="hidden" name="decision" value={decision} />
      <Button type="submit" size="sm" variant={positive ? "primary" : "secondary"} icon={positive ? <Check size={14} /> : <X size={14} />} disabled={pending} title={state.message ?? undefined}>
        {DECISION_LABELS[decision]}
      </Button>
    </form>
  );
}

function ListingCard({ listing, index, clients, fee }: { listing: MarketListing; index: number; clients: MarketListings["clients"]; fee: string }) {
  return (
    <li style={{ animationDelay: `${index * 50}ms` }} className="lift flex animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards] flex-col gap-3 rounded-tile border border-line bg-surface p-4">
      <div>
        <p className="font-semibold leading-snug">{listing.title}</p>
        <p className="mt-0.5 flex items-center gap-1 text-[12.5px] text-fg-3">
          <Store size={13} /> {listing.seller}
          {listing.destination && (
            <>
              {" · "}
              <MapPin size={13} /> {listing.destination}
            </>
          )}
        </p>
        {listing.summary && <p className="mt-2 line-clamp-2 text-[12.5px] text-fg-2">{listing.summary}</p>}
      </div>
      <div className="grid grid-cols-2 gap-2">
        <div className="rounded-xl bg-surface-2 px-3 py-2">
          <p className="text-[11px] text-fg-3">Precio público desde</p>
          <p className="text-[15px] font-bold">{listing.from_price ? formatMoney(listing.from_price, listing.currency) : "A consultar"}</p>
        </div>
        <div className="rounded-xl bg-[color-mix(in_srgb,var(--ok)_9%,var(--surface))] px-3 py-2">
          <p className="text-[11px] text-fg-3">Tu precio neto · {Number(listing.reseller_commission_pct)} %</p>
          <p className="text-[15px] font-bold text-ok">{listing.net_price ? formatMoney(listing.net_price, listing.currency) : "—"}</p>
        </div>
      </div>
      <div className="mt-auto flex items-center justify-between gap-2 border-t border-line pt-3">
        {listing.partnership ? <StatusPill status={listing.partnership} label={PARTNERSHIP_LABELS[listing.partnership] ?? listing.partnership} /> : <span className="text-[12px] text-fg-3">Sin alianza</span>}
        {listing.partnership === "activa" ? <SellForm listing={listing} clients={clients} /> : !listing.partnership || ["rechazada", "terminada"].includes(listing.partnership) ? <RequestForm listing={listing} fee={fee} /> : null}
      </div>
    </li>
  );
}

export function MarketplaceBoard({ network, mine, partnerships, orders, settlements }: { network: MarketListings; mine: MarketListings; partnerships: MarketPartnership[]; orders: MarketOrder[]; settlements: MarketSettlements | null }) {
  const { kpis } = network;
  const [query, setQuery] = useState("");
  const visible = network.listings.filter((listing) => `${listing.title} ${listing.destination ?? ""} ${listing.seller ?? ""}`.toLowerCase().includes(query.toLowerCase()));
  return (
    <>
      <PlanNotice enabled={network.enabled} feature="El mercado entre agencias" />
      {network.enabled && !network.joined && <JoinNotice />}
      <section className="overflow-hidden rounded-card border border-line bg-surface shadow-card">
        <Tabs
          tabs={[
            {
              id: "red",
              label: "Red de operadores",
              count: network.listings.length,
              content: (
                <>
                  <KpiRow>
                    <TintTile icon={Store} label="Mis publicaciones" value={kpis.published} info={<p>Productos propios publicados que otras agencias pueden vender.</p>} />
                    <TintTile icon={Handshake} label="Aliados" value={kpis.partners} note={kpis.pending > 0 ? `${kpis.pending} solicitudes por responder` : undefined} info={<p>Alianzas activas, como vendedor o como revendedor. Las solicitudes pendientes son las que te toca aceptar o rechazar.</p>} />
                    <TintTile icon={ArrowUpRight} label="Vendido por aliados este mes" value={kpis.sold_month} info={<p>Ventas de tus productos hechas por agencias aliadas en el mes, sin contar rechazadas ni canceladas.</p>} />
                    <TintTile icon={ArrowDownLeft} label="Comprado a aliados este mes" value={kpis.bought_month} info={<p>Ventas que tu agencia hizo de productos de otros operadores en el mes.</p>} />
                  </KpiRow>
                  <div className="mb-4 max-w-md">
                    <TextField label="Buscar" name="buscar" placeholder="Destino, producto u operador" value={query} onChange={(event) => setQuery(event.target.value)} />
                  </div>
                  {visible.length === 0 ? (
                    <EmptyState icon={<Network size={22} />} title="No hay productos publicados" description="Cuando otras agencias publiquen productos, aparecerán aquí con tu precio neto." />
                  ) : (
                    <ul className="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
                      {visible.map((listing, index) => (
                        <ListingCard key={listing.id} listing={listing} index={index} clients={network.clients ?? []} fee={network.platform_fee_pct} />
                      ))}
                    </ul>
                  )}
                </>
              ),
            },
            {
              id: "mias",
              label: "Mis publicaciones",
              count: mine.listings.length,
              content: (
                <DataTable
                  screen="canales-marketplace-publicaciones"
                  rows={mine.listings}
                  getKey={(listing) => listing.id}
                  entityLabel="publicaciones"
                  searchText={(listing) => `${listing.title} ${listing.product_code ?? ""}`}
                  toolbarEnd={<PublishForm mine={mine} />}
                  emptyTitle="Aún no publicaste productos"
                  columns={[
                    { id: "title", header: "Producto", mobile: "title", cell: (listing) => <div><p className="font-semibold">{listing.title}</p><p className="font-mono text-[11.5px] text-fg-3">{listing.product_code}{listing.destination ? ` · ${listing.destination}` : ""}</p></div> },
                    { id: "price", header: "Desde", align: "right", cell: (listing) => <span className="text-[13px]">{listing.from_price ? formatMoney(listing.from_price, listing.currency) : "A consultar"}</span> },
                    { id: "commission", header: "Comisión", align: "right", cell: (listing) => <span className="text-[13px]">{Number(listing.reseller_commission_pct)} %</span> },
                    { id: "status", header: "Estado", cell: (listing) => <StatusPill status={listing.status} label={listing.status_label} /> },
                    { id: "actions", header: "", align: "right", cell: (listing) => <RowActions>{listing.status !== "retirado" && <PublishForm mine={mine} listing={listing} />}</RowActions> },
                  ]}
                />
              ),
            },
            {
              id: "alianzas",
              label: "Alianzas",
              count: partnerships.length,
              content: (
                <DataTable
                  screen="canales-marketplace-alianzas"
                  rows={partnerships}
                  getKey={(partnership) => partnership.id}
                  entityLabel="alianzas"
                  searchText={(partnership) => partnership.partner}
                  metrics={[
                    { id: "pendientes", label: "Por responder", icon: <Handshake size={18} />, matches: (partnership) => partnership.actions.includes("aceptar"), info: <p>Solicitudes de alianza que otra agencia te envió y esperan tu respuesta.</p> },
                    { id: "activas", label: "Activas", icon: <Check size={18} />, matches: (partnership) => partnership.status === "activa", info: <p>Alianzas aceptadas por las dos agencias: pueden vender sus productos entre sí.</p> },
                  ]}
                  emptyTitle="Aún no hay alianzas"
                  columns={[
                    { id: "partner", header: "Agencia", mobile: "title", cell: (partnership) => <div><p className="font-semibold">{partnership.partner}</p><p className="text-[12px] text-fg-3">{partnership.role === "vendedor" ? "Vende tus productos" : "Tú vendes sus productos"}</p></div> },
                    { id: "terms", header: "Condiciones", cell: (partnership) => <span className="text-[13px] text-fg-2">{Number(partnership.commission_pct)} % de comisión · {partnership.payment_terms === "credito" ? `crédito ${partnership.credit_limit ? formatMoney(partnership.credit_limit) : ""}` : "prepago"}</span> },
                    { id: "requested", header: "Solicitada", wideOnly: true, cell: (partnership) => <span className="text-[12.5px] text-fg-3">{formatDateTime(partnership.requested_at)}</span> },
                    { id: "status", header: "Estado", cell: (partnership) => <StatusPill status={partnership.status} label={partnership.status_label} /> },
                    { id: "actions", header: "", align: "right", cell: (partnership) => <div className="flex flex-wrap justify-end gap-2">{partnership.actions.map((decision) => <DecideButton key={decision} partnership={partnership} decision={decision} />)}</div> },
                  ]}
                />
              ),
            },
            {
              id: "ventas",
              label: "Ventas y liquidaciones",
              count: orders.length,
              content: <SalesAndSettlements orders={orders} settlements={settlements} />,
            },
          ]}
        />
      </section>
    </>
  );
}

function JoinNotice() {
  return (
    <p className="mb-5 flex flex-wrap items-center gap-2 rounded-xl bg-[color-mix(in_srgb,var(--sun)_12%,var(--surface))] px-4 py-3 text-[13px] text-fg-2">
      <Radio size={15} className="flex-none" />
      Tu agencia aún no participa en el mercado entre agencias. Puedes ver la red, pero para publicar, pedir alianzas o vender activa «Mercado entre agencias» en
      <Link href="/admin/configuracion?seccion=canales" className="font-semibold text-accent hover:underline">
        Configuración › Canales
      </Link>
    </p>
  );
}

function OrdersTable({ orders, toolbar }: { orders: MarketOrder[]; toolbar: ReactNode }) {
  return (
    <DataTable
      screen="canales-marketplace-ventas"
      rows={orders}
      getKey={(order) => order.id}
      entityLabel="ventas"
      searchText={(order) => `${order.code} ${order.partner} ${order.listing.title} ${order.settlement ?? ""}`}
      toolbarEnd={toolbar}
      metrics={[
        { id: "venta", label: "Vendidas por aliados", icon: <ArrowUpRight size={18} />, matches: (order) => order.role === "venta", info: <p>Ventas de tus productos que hicieron agencias aliadas.</p> },
        { id: "compra", label: "Compradas a aliados", icon: <ArrowDownLeft size={18} />, matches: (order) => order.role === "compra", info: <p>Ventas que tu agencia hizo de productos de agencias aliadas.</p> },
        { id: "por-liquidar", label: "Por liquidar", icon: <ReceiptText size={18} />, matches: (order) => order.status === "confirmada", info: <p>Ventas confirmadas que entran en la liquidación del periodo en curso.</p> },
      ]}
      sorts={[{ id: "created", label: "Fecha", type: "date", value: (order) => order.created_at }]}
      emptyTitle="Aún no hay ventas en el mercado entre agencias"
      columns={[
        { id: "code", header: "Venta", mobile: "title", cell: (order) => <div><p className="font-mono font-semibold">{order.code}</p><p className="text-[12px] text-fg-3">{order.listing.title}</p></div> },
        { id: "partner", header: "Agencia", cell: (order) => <span className="text-[13px]">{order.role === "venta" ? "Vendió " : "Compraste a "}{order.partner}</span> },
        { id: "gross", header: "Monto", align: "right", cell: (order) => <span className="text-[13px] font-semibold">{formatMoney(order.gross_amount, order.currency)}</span> },
        { id: "commission", header: "Comisión · plataforma", align: "right", wideOnly: true, cell: (order) => <span className="text-[12.5px] text-fg-2">{formatMoney(order.commission_amount, order.currency)} · {formatMoney(order.platform_fee_amount, order.currency)}</span> },
        { id: "reservation", header: "Tu reserva", cell: (order) => (order.reservation ? <Link href={`/reservas/${order.reservation}`} className="font-mono text-[12.5px] font-semibold hover:underline">{order.reservation}</Link> : <span className="text-[12.5px] text-fg-3">Sin reserva</span>) },
        { id: "status", header: "Estado", cell: (order) => <div className="flex flex-col items-start gap-0.5"><StatusPill status={order.status} label={order.status_label} />{order.settlement && <span className="font-mono text-[11.5px] text-fg-3">{order.settlement}</span>}</div> },
      ]}
    />
  );
}

function BalanceCell({ settlement }: { settlement: MarketSettlement }) {
  const balance = settlement.balance;
  if (!balance) return <span className="text-[12.5px] text-fg-3">Sin cuenta en Finanzas</span>;
  const pending = Number(balance.pending);
  const paid = Number(balance.amount) > 0 ? Math.min(100, Math.round((Number(balance.paid) / Number(balance.amount)) * 100)) : 0;
  return (
    <div className="min-w-[140px]">
      <p className={pending > 0 ? "text-[13px] font-semibold" : "text-[13px] font-semibold text-ok"}>{pending > 0 ? `${balance.kind === "cobrar" ? "Por cobrar" : "Por pagar"} ${formatMoney(balance.pending, settlement.currency)}` : balance.kind === "cobrar" ? "Cobrado" : "Pagado"}</p>
      <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-surface-2" title={`${paid} % ${balance.kind === "cobrar" ? "cobrado" : "pagado"}`}>
        <div className="h-full rounded-full bg-ok transition-[width] duration-500" style={{ width: `${paid}%` }} />
      </div>
    </div>
  );
}

function SettlementOrders({ settlement }: { settlement: MarketSettlement }) {
  return (
    <span className="inline-flex items-center gap-1 text-[13px]">
      {settlement.orders_count} {settlement.orders_count === 1 ? "venta" : "ventas"}
      <InfoTip label={`Ventas de ${settlement.code}`}>
        <ul className="grid gap-1.5">
          {settlement.orders.map((order) => (
            <li key={order.code} className="flex items-center justify-between gap-3 text-[12.5px]">
              <span>
                <b className="font-mono">{order.code}</b> · {order.title}
                {order.reservation && <span className="text-fg-3"> · {order.reservation}</span>}
              </span>
              <span className="font-semibold">{formatMoney(order.net_amount, settlement.currency)}</span>
            </li>
          ))}
        </ul>
      </InfoTip>
    </span>
  );
}

function SettlementsTable({ data, toolbar }: { data: MarketSettlements | null; toolbar: ReactNode }) {
  const rows = data?.settlements ?? [];
  return (
    <DataTable
      screen="canales-marketplace-liquidaciones"
      rows={rows}
      getKey={(row) => row.id}
      entityLabel="liquidaciones"
      searchText={(row) => `${row.code} ${row.partner} ${row.period_label} ${row.orders.map((order) => order.code).join(" ")}`}
      toolbarEnd={toolbar}
      metrics={[
        { id: "vendedor", label: "Como vendedor", icon: <ArrowUpRight size={18} />, matches: (row) => row.role === "vendedor", info: <p>Liquidaciones de tus productos vendidos por aliados: el neto es lo que te deben y sale de tus cuentas por cobrar.</p> },
        { id: "revendedor", label: "Como revendedor", icon: <ArrowDownLeft size={18} />, matches: (row) => row.role === "revendedor", info: <p>Liquidaciones de lo que vendiste de otros operadores: el neto es lo que les debes y sale de tus cuentas por pagar.</p> },
        { id: "pendientes", label: "Con saldo pendiente", icon: <CircleDollarSign size={18} />, matches: (row) => Number(row.balance?.pending ?? 0) > 0, info: <p>Liquidaciones cuyas cuentas por cobrar o por pagar en Finanzas aún tienen saldo.</p> },
      ]}
      sorts={[{ id: "period", label: "Periodo", type: "date", value: (row) => row.period_from }]}
      emptyTitle={data ? `Aún no hay liquidaciones. La próxima se cierra el ${formatDate(data.policy.next_run, "long")}.` : "No pudimos cargar las liquidaciones"}
      columns={[
        { id: "code", header: "Liquidación", mobile: "title", cell: (row) => <div><p className="font-mono font-semibold">{row.code}</p><p className="text-[12px] text-fg-3 first-letter:uppercase">{row.period_label}</p></div> },
        { id: "partner", header: "Agencia", cell: (row) => <div><p className="text-[13px]">{row.partner}</p><p className="text-[12px] text-fg-3">{row.role === "vendedor" ? "Vendió tus productos" : "Vendiste sus productos"}</p></div> },
        { id: "orders", header: "Ventas", cell: (row) => <SettlementOrders settlement={row} /> },
        { id: "net", header: "Neto entre agencias", align: "right", cell: (row) => <div className="text-right"><p className="text-[13px] font-semibold">{formatMoney(row.net_amount, row.currency)}</p><p className="text-[11.5px] text-fg-3">de {formatMoney(row.gross_amount, row.currency)} vendidos</p></div> },
        { id: "balance", header: "Saldo en Finanzas", cell: (row) => <BalanceCell settlement={row} /> },
        { id: "fee", header: "Tarifa de plataforma", wideOnly: true, cell: (row) => (row.role === "vendedor" && row.fee_status ? <div className="flex flex-col items-start gap-0.5"><span className="text-[13px]">{formatMoney(row.platform_fee_amount ?? "0", row.currency)}</span><StatusPill status={row.fee_status} label={row.fee_status_label ?? row.fee_status} /></div> : <span className="text-[12.5px] text-fg-3">La paga el operador</span>) },
      ]}
    />
  );
}

function SalesAndSettlements({ orders, settlements }: { orders: MarketOrder[]; settlements: MarketSettlements | null }) {
  const product = useProduct();
  const [view, setView] = useState<"ventas" | "liquidaciones">("ventas");
  const toolbar = (
    <div role="group" aria-label="Ver ventas o liquidaciones" className="inline-flex rounded-full border border-line bg-surface p-1">
      {(["ventas", "liquidaciones"] as const).map((option) => (
        <Button key={option} type="button" size="sm" variant={view === option ? "primary" : "ghost"} aria-pressed={view === option} onClick={() => setView(option)} data-testid={`marketplace-vista:${option}`}>
          {option === "ventas" ? "Ventas y compras" : `Liquidaciones${settlements ? ` · ${settlements.settlements.length}` : ""}`}
        </Button>
      ))}
    </div>
  );
  return (
    <>
      {view === "ventas" ? <OrdersTable orders={orders} toolbar={toolbar} /> : <SettlementsTable data={settlements} toolbar={toolbar} />}
      {view === "liquidaciones" && settlements && (
        <p className="mt-3 flex items-center gap-1.5 px-1 text-[12.5px] text-fg-3">
          Liquidación {settlements.policy.period_label.toLowerCase()}: la próxima se cierra el {formatDate(settlements.policy.next_run, "long")}.
          <InfoTip label="Cómo se liquida">Al cerrar cada periodo se agrupan las ventas confirmadas de cada alianza y pasan a «Liquidada». Cada venta ya tiene su cuenta por cobrar (vendedor) o por pagar (revendedor) en Finanzas, con el mismo vencimiento, y cada agencia registra ahí su cobro o su pago. La tarifa de plataforma la paga el vendedor y se factura en su suscripción. El periodo y la tarifa los define {product.name}.</InfoTip>
        </p>
      )}
    </>
  );
}
