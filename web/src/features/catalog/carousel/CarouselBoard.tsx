"use client";

import { Eye, EyeOff, Globe, ImagePlus, Images, Search } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { MetricCard, MetricCardRow } from "@/components/ui/MetricCard";
import { SidePanel } from "@/components/ui/SidePanel";
import { Scenery } from "@/features/site/Scenery";
import { photoPreviewSrc, publicProductHref, type CarouselDetail, type CarouselOverview, type CarouselRow } from "@/lib/carousel";
import { cn } from "@/lib/cn";
import { capitalize } from "@/lib/format";
import { CarouselEditor } from "./CarouselEditor";

const typeLabel = (type: string) => capitalize(type.toLowerCase());

type Filter = "todos" | "activos" | "sin_fotos" | "pendientes" | "pocas";

const RECOMMENDED = 3;

const filters = (recommended: number): Record<Filter, (row: CarouselRow) => boolean> => ({
  todos: () => true,
  activos: (row) => row.visible > 0,
  sin_fotos: (row) => row.visible === 0,
  pendientes: (row) => row.on_site && row.visible === 0,
  pocas: (row) => row.visible < recommended,
});

export function CarouselBoard({ overview, detail, canEdit }: { overview: CarouselOverview; detail: CarouselDetail | null; canEdit: boolean }) {
  const router = useRouter();
  const [filter, setFilter] = useState<Filter>("todos");
  const [type, setType] = useState<string | null>(null);
  const [query, setQuery] = useState("");
  const rows = overview.items;
  const recommended = overview.photo_rule?.recommended ?? RECOMMENDED;
  const FILTERS = filters(recommended);
  const types = useMemo(() => Array.from(new Set(rows.map((row) => row.type))), [rows]);
  const needle = query.trim().toLowerCase();
  const shown = rows.filter((row) => FILTERS[filter](row) && (type === null || row.type === type) && (needle === "" || `${row.name} ${row.code} ${row.destination}`.toLowerCase().includes(needle)));
  const count = (key: Filter) => rows.filter(FILTERS[key]).length;
  const toggle = (key: Filter) => setFilter((current) => (current === key ? "todos" : key));

  return (
    <div data-testid="carousel-board">
      <MetricCardRow>
        <MetricCard label="Productos" value={rows.length} icon={<Images size={16} />} note="Tours, paquetes y experiencias activos" active={filter === "todos"} onClick={() => setFilter("todos")} info="Productos del catálogo que no están archivados." testId="carousel-filter:todos" />
        <MetricCard label="Con carrusel" value={count("activos")} icon={<Eye size={16} />} note="Al menos una foto visible" active={filter === "activos"} onClick={() => toggle("activos")} info="Productos con una o más fotos marcadas como visibles; su página pública ya muestra el carrusel." testId="carousel-filter:activos" />
        <MetricCard label="Sin fotos visibles" value={count("sin_fotos")} icon={<EyeOff size={16} />} note="Muestran la ilustración generada" active={filter === "sin_fotos"} onClick={() => toggle("sin_fotos")} info="Productos sin fotos o con todas ocultas. El sitio usa la ilustración automática en su lugar." testId="carousel-filter:sin_fotos" />
        <MetricCard label="En el sitio sin carrusel" value={count("pendientes")} icon={<Globe size={16} />} note="Publicados y por completar" active={filter === "pendientes"} onClick={() => toggle("pendientes")} info="Productos activos y publicados en el sitio web que todavía no tienen fotos visibles: son los primeros a completar." testId="carousel-filter:pendientes" />
        <MetricCard label={`Con menos de ${recommended} fotos`} value={count("pocas")} icon={<ImagePlus size={16} />} note="Por debajo de lo recomendado" active={filter === "pocas"} onClick={() => toggle("pocas")} info={`Productos con menos de ${recommended} fotos visibles, lo que recomienda la spec 15 para que el tour se vea completo en el sitio. Solo cuenta las fotos marcadas como visibles. Es un aviso: no bloquea la publicación salvo que tu agencia fije un mínimo mayor en Configuración › Catálogo.`} testId="carousel-filter:pocas" />
      </MetricCardRow>

      <div className="mb-4 flex flex-wrap items-center gap-2">
        <label className="flex h-10 min-w-[220px] flex-1 items-center gap-2 rounded-control border border-line bg-surface px-3 text-fg-3 focus-within:border-accent sm:max-w-[320px]">
          <Search size={15} />
          <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Buscar producto o destino" className="h-full min-w-0 flex-1 bg-transparent text-[13.5px] text-fg outline-none placeholder:text-fg-3" />
        </label>
        {types.map((name) => (
          <button key={name} type="button" onClick={() => setType(type === name ? null : name)} aria-pressed={type === name} className={cn("h-9 rounded-full border px-3.5 text-[13px] font-medium transition", type === name ? "border-accent bg-[color-mix(in_srgb,var(--accent)_10%,var(--surface))] text-accent" : "border-line text-fg-2 hover:border-fg-3 hover:text-fg")}>
            {typeLabel(name)}
          </button>
        ))}
      </div>

      {shown.length === 0 ? (
        <p className="rounded-card border border-dashed border-line px-5 py-10 text-center text-[13.5px] text-fg-3">Ningún producto coincide con el filtro.</p>
      ) : (
        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
          {shown.map((row, index) => (
            <li key={row.code} className="animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]" style={{ animationDelay: `${Math.min(index, 12) * 30}ms` }}>
              <Link href={`/catalogo/carruseles?producto=${encodeURIComponent(row.code)}`} scroll={false} data-testid={`carousel-card:${row.code}`} className="lift group block overflow-hidden rounded-card border border-line bg-surface">
                <div className="relative aspect-[16/9] overflow-hidden">
                  {row.cover ? (
                    <span role="img" aria-label={row.cover.alt_text} className="absolute inset-0 bg-surface-2 bg-cover bg-center transition-transform duration-700 group-hover:scale-[1.06]" style={{ backgroundImage: `url(${JSON.stringify(photoPreviewSrc(row.code, row.cover.url))})` }} />
                  ) : (
                    <span className="absolute inset-0">
                      <Scenery seed={row.slug ?? row.code} label={row.name} className="h-full w-full" />
                    </span>
                  )}
                  <span className="absolute inset-x-0 bottom-0 h-16 bg-gradient-to-t from-black/55 to-transparent" />
                  <span className={cn("absolute left-3 top-3 inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11.5px] font-semibold backdrop-blur", row.visible > 0 ? "bg-[rgb(14_17_32/0.6)] text-white" : "bg-white/85 text-fg")}>
                    {row.visible > 0 ? <Eye size={12} /> : <EyeOff size={12} />}
                    {row.visible > 0 ? `${row.visible} ${row.visible === 1 ? "foto visible" : "fotos visibles"}` : "Ilustración generada"}
                  </span>
                  {row.total > row.visible && <span className="absolute right-3 top-3 rounded-full bg-[rgb(14_17_32/0.6)] px-2.5 py-1 text-[11.5px] font-semibold text-white backdrop-blur">{row.total - row.visible} oculta{row.total - row.visible === 1 ? "" : "s"}</span>}
                </div>
                <div className="p-4">
                  <p className="truncate text-[14px] font-semibold text-fg group-hover:text-accent">{row.name}</p>
                  <p className="mt-0.5 truncate text-[12.5px] text-fg-3">{typeLabel(row.type)} · {row.destination}</p>
                  <p className={cn("mt-2 inline-flex items-center gap-1 text-[12px] font-medium", row.on_site ? "text-ok" : "text-fg-3")}>
                    <Globe size={12} />
                    {row.on_site ? "Publicado en el sitio" : "No publicado en el sitio"}
                  </p>
                  {(row.for_site ?? row.on_site) && row.visible < recommended && <p className="mt-1 text-[12px] font-medium text-warn">Te recomendamos al menos {recommended} fotos (tiene {row.visible})</p>}
                </div>
              </Link>
            </li>
          ))}
        </ul>
      )}

      <SidePanel
        size="wide"
        open={detail !== null}
        onOpenChange={(open) => {
          if (!open) {
            router.push("/catalogo/carruseles", { scroll: false });
            router.refresh();
          }
        }}
        title={detail ? `Carrusel · ${detail.product.name}` : "Carrusel"}
        description={detail ? <span>{typeLabel(detail.product.type)} · {detail.product.destination} · <Link href={`/catalogo/productos/${encodeURIComponent(detail.product.code)}?seccion=carrusel`} className="font-semibold text-accent">Abrir la ficha</Link></span> : undefined}
      >
        {detail && <CarouselEditor key={detail.product.code} code={detail.product.code} productName={detail.product.name} photos={detail.photos} canEdit={canEdit && detail.product.status !== "ARCHIVED"} publicHref={publicProductHref(overview.subdomain, detail.product)} photoRule={detail.photo_rule ?? overview.photo_rule} forSite={detail.product.for_site ?? detail.product.on_site} />}
      </SidePanel>
    </div>
  );
}
