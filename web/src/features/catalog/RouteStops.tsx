"use client";

import { ArrowDown, ArrowUp, Flag, MapPin, Plus, Waypoints } from "lucide-react";
import { useRouter } from "next/navigation";
import { useTransition } from "react";
import { deleteRouteStop, reorderRouteStops, saveRouteStop } from "@/app/(backoffice)/catalogo/productos/route-stop-actions";
import { RowIcon } from "@/components/table/RowActions";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { TextField } from "@/components/ui/TextField";
import { ConfirmAction, HiddenFields, STEP_INITIAL } from "@/features/catalog-shared/CatalogPanels";
import { cn } from "@/lib/cn";
import { routeOnPeruMap } from "@/lib/site-design";
import type { StepResult } from "@/lib/server/resource";

export interface RouteStop {
  id: string;
  position: number;
  name: string;
  lat: number | null;
  lng: number | null;
}

export interface RouteStopList {
  items: RouteStop[];
  max: number;
}

interface RouteContext {
  product: string;
  lockVersion: number;
  stops: RouteStopList;
}

function StopPanel({ route, stop }: { route: RouteContext; stop?: RouteStop }) {
  const router = useRouter();
  return (
    <PanelAction<StepResult>
      label={stop ? "Editar parada" : "Agregar parada"}
      icon={stop ? undefined : <Plus size={15} />}
      variant={stop ? "secondary" : "primary"}
      size="sm"
      formId={stop ? `route-stop-${stop.id}` : "route-stop-new"}
      title={stop ? `Editar ${stop.name}` : "Nueva parada"}
      description="Las paradas se muestran en orden en la sección «Mapa de la ruta» del sitio."
      submitLabel={stop ? "Guardar parada" : "Agregar parada"}
      action={saveRouteStop}
      initial={STEP_INITIAL}
      testId={stop ? `route-stop-edit:${stop.position}` : "route-stop-add"}
      trigger={stop ? (open) => <RowIcon tone="edit" label="Editar parada" onClick={open} /> : undefined}
      onDone={() => router.refresh()}
    >
      {() => (
        <>
          <HiddenFields values={{ product: route.product, lock_version: route.lockVersion, stop: stop?.id }} />
          <TextField label="Nombre" name="name" required minLength={2} maxLength={120} defaultValue={stop?.name} placeholder="Ollantaytambo" icon={<MapPin size={15} />} />
          <div className="grid gap-3 sm:grid-cols-2">
            <TextField label="Latitud (opcional)" name="lat" inputMode="decimal" defaultValue={stop?.lat ?? ""} placeholder="-13.2584" hint="De -90 a 90." />
            <TextField label="Longitud (opcional)" name="lng" inputMode="decimal" defaultValue={stop?.lng ?? ""} placeholder="-72.2643" hint="De -180 a 180." />
          </div>
          <p className="text-[12.5px] text-fg-3">Con latitud y longitud la parada se dibuja en el mapa del sitio y su botón «Cómo llegar» abre el punto exacto. Para copiarlas de Google Maps, haz clic derecho sobre el lugar y elige las coordenadas.</p>
        </>
      )}
    </PanelAction>
  );
}

function MoveButtons({ route, index }: { route: RouteContext; index: number }) {
  const router = useRouter();
  const [pending, start] = useTransition();
  const items = route.stops.items;
  const move = (delta: number) => {
    const ids = items.map((item) => item.id);
    const [moved] = ids.splice(index, 1);
    ids.splice(index + delta, 0, moved);
    const form = new FormData();
    form.set("product", route.product);
    form.set("lock_version", String(route.lockVersion));
    form.set("ids", JSON.stringify(ids));
    start(async () => {
      const result = await reorderRouteStops(STEP_INITIAL, form);
      if (result.done) router.refresh();
    });
  };
  return (
    <>
      <RowIcon tone="neutral" label="Subir" icon={<ArrowUp size={15} />} onClick={() => move(-1)} disabledHint={index === 0 || pending ? "Ya es la primera" : undefined} />
      <RowIcon tone="neutral" label="Bajar" icon={<ArrowDown size={15} />} onClick={() => move(1)} disabledHint={index === items.length - 1 || pending ? "Ya es la última" : undefined} />
    </>
  );
}

export function RouteStopsSection({ product, lockVersion, stops, editable }: { product: string; lockVersion: number; stops: RouteStopList; editable: boolean }) {
  const route: RouteContext = { product, lockVersion, stops };
  const items = stops.items;
  const last = items.length - 1;
  const mapped = routeOnPeruMap(items);
  const located = items.filter((item) => item.lat !== null && item.lng !== null).length;
  return (
    <Card>
      <header className="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h3 className="flex items-center gap-1.5 text-[15px] font-semibold tracking-tight">
            Recorrido
            <InfoTip label="Para qué sirve el recorrido">La sección libre «Mapa de la ruta» del sitio muestra estas paradas en orden. Si todas las que tienen coordenadas están en el Perú, dibuja la línea sobre el mapa esquemático; si alguna está fuera, muestra el recorrido en lista con «Cómo llegar» en cada parada. Necesita 2 paradas o más.</InfoTip>
          </h3>
          <p className="mt-0.5 text-[12.5px] text-fg-3">
            {items.length} de {stops.max} paradas · {located} con coordenadas
          </p>
        </div>
        <span className="flex flex-wrap items-center gap-2">
          {items.length >= 2 && <Badge tone={mapped ? "ok" : "info"}>{mapped ? "Se dibuja en el mapa" : "Se muestra en lista"}</Badge>}
          {editable && items.length < stops.max && <StopPanel route={route} />}
        </span>
      </header>
      {items.length === 0 ? (
        <p className="flex flex-col items-center gap-2 rounded-[14px] border border-dashed border-line px-4 py-8 text-center text-[13px] text-fg-3">
          <Waypoints size={20} className="text-fg-3" />
          Sin paradas. Agrega la primera y la última para que el sitio pueda mostrar el recorrido.
        </p>
      ) : (
        <ol className="grid gap-1" data-testid="route-stops">
          {items.map((stop, index) => (
            <li key={stop.id} className="group lift relative flex items-center gap-3 rounded-[14px] border border-transparent px-2 py-2 transition hover:border-line">
              {index < last && <span aria-hidden className="absolute left-[23px] top-10 h-[calc(100%-1.5rem)] w-0.5 bg-accent/25" />}
              <span className={cn("relative grid h-8 w-8 flex-none place-items-center rounded-full text-[12px] font-bold transition-transform duration-300 group-hover:scale-110", index === 0 || index === last ? "bg-accent text-white" : "border-2 border-accent bg-surface text-accent")}>
                {index === last && index > 0 ? <Flag size={14} /> : index + 1}
              </span>
              <span className="min-w-0 flex-1 text-[13.5px]">
                <b className="block truncate font-semibold">{stop.name}</b>
                <span className="text-[12px] tabular-nums text-fg-3">{stop.lat !== null && stop.lng !== null ? `${stop.lat}, ${stop.lng}` : "Sin coordenadas"}</span>
              </span>
              {editable && (
                <span className="flex flex-none items-center gap-1.5">
                  {items.length > 1 && <MoveButtons route={route} index={index} />}
                  <StopPanel route={route} stop={stop} />
                  <ConfirmAction id={`route-stop-del-${stop.id}`} label="Quitar parada" title="Quitar parada" description={`${stop.name} deja de mostrarse en el recorrido del sitio.`} submitLabel="Quitar parada" action={deleteRouteStop} hidden={{ product, lock_version: lockVersion, stop: stop.id }} />
                </span>
              )}
            </li>
          ))}
        </ol>
      )}
    </Card>
  );
}
