import { CircleHelp, Clock3, MapPin, Package, Users } from "lucide-react";
import Link from "next/link";
import { durationLabel } from "@/lib/catalog";
import { formatMoney, formatNumber } from "@/lib/format";
import type { AiDraft, AiDraftProduct, AiRequest } from "@/lib/growth";

export function draftSummary(request: AiRequest): string | null {
  const draft = request.draft;
  if (!draft) return null;
  const pending = draft.pending.length > 0 ? `${draft.pending.length} por confirmar` : null;
  if (draft.days) {
    const linked = new Set(draft.days.map((day) => day.product_code).filter(Boolean)).size;
    return [`${draft.days.length} ${draft.days.length === 1 ? "día" : "días"}`, linked > 0 ? `${linked} ${linked === 1 ? "servicio" : "servicios"} del catálogo` : null, pending].filter(Boolean).join(" · ");
  }
  if (draft.items) {
    return [`${formatNumber(draft.pax ?? 0)} ${draft.pax === 1 ? "pasajero" : "pasajeros"}`, `${draft.items.length} ${draft.items.length === 1 ? "producto" : "productos"}`, pending].filter(Boolean).join(" · ");
  }
  return draft.text ? draft.text.split(/\s+/).slice(0, 18).join(" ") + (draft.text.split(/\s+/).length > 18 ? "…" : "") : null;
}

function ProductLink({ code, product }: { code: string; product?: AiDraftProduct }) {
  return (
    <Link href={`/catalogo/productos/${encodeURIComponent(code)}`} className="group mt-2.5 flex items-center gap-3 rounded-xl border border-line bg-surface px-3 py-2.5 transition hover:-translate-y-px hover:border-[color-mix(in_srgb,var(--violet)_45%,var(--line))] hover:shadow-[0_8px_20px_-14px_rgb(14_17_32/0.4)]">
      <span className="grid h-8 w-8 flex-none place-items-center rounded-lg bg-[color-mix(in_srgb,var(--violet)_12%,transparent)] text-[var(--violet)]">
        <Package size={15} />
      </span>
      <span className="min-w-0 flex-1">
        <span className="block truncate text-[13px] font-semibold group-hover:text-[var(--violet)]">{product?.name ?? code}</span>
        <span className="flex flex-wrap items-center gap-x-2.5 text-[11.5px] text-fg-3">
          <span className="font-mono">{code}</span>
          {product?.duration && product.duration.value > 0 && (
            <span className="inline-flex items-center gap-1">
              <Clock3 size={11} />
              {durationLabel(product.duration)}
            </span>
          )}
          {product?.destination && (
            <span className="inline-flex items-center gap-1">
              <MapPin size={11} />
              {product.destination}
            </span>
          )}
        </span>
      </span>
      {product?.price_from && (
        <span className="flex-none text-right">
          <span className="block text-[10.5px] text-fg-3">desde</span>
          <span className="font-mono text-[12.5px] font-semibold">{formatMoney(product.price_from.amount, product.price_from.currency)}</span>
        </span>
      )}
    </Link>
  );
}

export function PendingList({ items }: { items: string[] }) {
  if (items.length === 0) return null;
  return (
    <section aria-label="Falta confirmar" className="rounded-tile border border-[color-mix(in_srgb,var(--warn)_35%,var(--line))] bg-[color-mix(in_srgb,var(--warn)_7%,var(--surface))] p-4">
      <p className="flex items-center gap-2 text-[13px] font-semibold">
        <CircleHelp size={16} className="text-warn" />
        Falta confirmar con el cliente
      </p>
      <ol className="mt-3 grid gap-2.5">
        {items.map((item, index) => (
          <li key={index} className="flex gap-2.5 text-[13px] leading-relaxed text-fg-2">
            <span className="grid h-5 w-5 flex-none place-items-center rounded-full bg-[color-mix(in_srgb,var(--warn)_18%,transparent)] text-[11px] font-bold text-warn">{index + 1}</span>
            <span>{item}</span>
          </li>
        ))}
      </ol>
    </section>
  );
}

function Itinerary({ draft }: { draft: AiDraft }) {
  return (
    <ol className="relative grid gap-0">
      {(draft.days ?? []).map((day, index, days) => (
        <li key={index} style={{ animationDelay: `${index * 60}ms` }} className="relative grid animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards] grid-cols-[36px_minmax(0,1fr)] gap-3 pb-5 last:pb-0">
          {index < days.length - 1 && <span aria-hidden className="absolute bottom-0 left-[17px] top-9 w-px bg-line" />}
          <span className="relative grid h-9 w-9 place-items-center rounded-full border border-[color-mix(in_srgb,var(--violet)_35%,var(--line))] bg-[color-mix(in_srgb,var(--violet)_10%,var(--surface))] text-[12.5px] font-bold text-[var(--violet)]">{day.day || index + 1}</span>
          <div className="min-w-0 pt-1">
            <p className="text-[11px] font-semibold text-fg-3">Día {day.day || index + 1}</p>
            <p className="text-[14px] font-semibold leading-snug">{day.title}</p>
            {day.detail && <p className="mt-1 text-[13px] leading-relaxed text-fg-2">{day.detail}</p>}
            {day.product_code && (index > 0 && days[index - 1]?.product_code === day.product_code ? (
              <p className="mt-2 inline-flex items-center gap-1.5 text-[12px] text-fg-3">
                <Package size={13} className="text-[var(--violet)]" />
                Continúa {draft.products?.[day.product_code]?.name ?? day.product_code}
              </p>
            ) : (
              <ProductLink code={day.product_code} product={draft.products?.[day.product_code]} />
            ))}
          </div>
        </li>
      ))}
    </ol>
  );
}

function QuoteItems({ draft }: { draft: AiDraft }) {
  const items = draft.items ?? [];
  const totals = items.reduce<Record<string, number>>((sum, item) => {
    const price = draft.products?.[item.product_code]?.price_from;
    if (price) sum[price.currency] = (sum[price.currency] ?? 0) + Number(price.amount) * item.quantity;
    return sum;
  }, {});
  return (
    <div className="grid gap-3">
      <p className="inline-flex w-fit items-center gap-2 rounded-full bg-surface-2 px-3 py-1.5 text-[12.5px] font-semibold">
        <Users size={14} className="text-[var(--violet)]" />
        {formatNumber(draft.pax ?? 0)} {draft.pax === 1 ? "pasajero" : "pasajeros"}
      </p>
      {items.length === 0 ? (
        <p className="rounded-xl bg-surface-2 px-3.5 py-3 text-[13px] text-fg-3">El asistente no encontró productos del catálogo que encajen con el pedido.</p>
      ) : (
        <ul className="grid gap-2">
          {items.map((item) => {
            const product = draft.products?.[item.product_code];
            return (
              <li key={item.product_code} className="rounded-xl border border-line p-3">
                <div className="flex items-start justify-between gap-3">
                  <Link href={`/catalogo/productos/${encodeURIComponent(item.product_code)}`} className="min-w-0 text-[13.5px] font-semibold hover:text-[var(--violet)]">
                    {product?.name ?? item.name}
                    <span className="mt-0.5 block font-mono text-[11.5px] font-normal text-fg-3">{item.product_code}</span>
                  </Link>
                  <span className="flex-none rounded-lg bg-surface-2 px-2 py-1 font-mono text-[12.5px] font-semibold">× {formatNumber(item.quantity)}</span>
                </div>
                {product?.price_from ? (
                  <p className="mt-2 flex justify-between text-[12.5px] text-fg-3">
                    <span>Desde {formatMoney(product.price_from.amount, product.price_from.currency)} c/u</span>
                    <span className="font-mono font-semibold text-fg">{formatMoney(Number(product.price_from.amount) * item.quantity, product.price_from.currency)}</span>
                  </p>
                ) : (
                  <p className="mt-2 text-[12.5px] text-fg-3">Sin tarifa vigente en el catálogo.</p>
                )}
              </li>
            );
          })}
        </ul>
      )}
      {Object.keys(totals).length > 0 && (
        <div className="flex items-center justify-between rounded-xl bg-[color-mix(in_srgb,var(--violet)_8%,var(--surface))] px-3.5 py-3">
          <span className="text-[12.5px] text-fg-2">Estimado con precios desde</span>
          <span className="text-right font-mono text-[14px] font-bold">
            {Object.entries(totals).map(([currency, amount]) => (
              <span key={currency} className="block">
                {formatMoney(amount, currency)}
              </span>
            ))}
          </span>
        </div>
      )}
      <p className="text-[11.5px] text-fg-3">El precio final sale de las tarifas y reglas de la cotización al aplicarlo.</p>
    </div>
  );
}

export function DraftBody({ request }: { request: AiRequest }) {
  const draft = request.draft;
  if (!draft) return request.text ? <p className="whitespace-pre-line text-[13.5px] leading-relaxed">{request.text}</p> : null;
  return (
    <div className="grid gap-5">
      {draft.days && <Itinerary draft={draft} />}
      {draft.items && <QuoteItems draft={draft} />}
      {draft.text !== undefined && draft.text !== null && <p className="whitespace-pre-line rounded-tile bg-surface-2 px-4 py-3.5 text-[14px] leading-relaxed">{draft.text}</p>}
      <PendingList items={draft.pending} />
      {draft.notes && <p className="text-[12.5px] leading-relaxed text-fg-3">{draft.notes}</p>}
    </div>
  );
}
