"use client";

import { Check, ExternalLink, Link2, MapPin, Trash2 } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/ui/Button";
import { RowsEditor } from "@/components/ui/RowsEditor";
import { Select } from "@/components/ui/Select";
import { SidePanel } from "@/components/ui/SidePanel";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { isFreeSection, newTestimonial, type FreeSectionType, type SiteFreeSection } from "@/lib/site-design";
import { CharCount, ImagePicker, LocalizedFields, Segmented } from "./SiteControls";
import type { StudioContext } from "./SiteStudio";

const PANEL_HINTS: Record<FreeSectionType, string> = {
  texto_imagen: "Un bloque con foto y texto para contar quiénes son, un servicio o una temporada.",
  testimonios: "Frases de clientes con su nombre y de dónde vienen. Escribe solo opiniones reales.",
  llamada: "Una franja de color con un mensaje corto y un botón.",
  ubicacion: "Dónde está la oficina o el punto de encuentro, con un botón para abrir el mapa.",
  servicios: "Tus tipos de viaje con cuántos tienes publicados y el precio desde. Los números salen de tu catálogo.",
  colecciones: "Una fila con los tours de una categoría de tu catálogo, con su precio y su próxima fecha.",
  horarios_hoy: "Las salidas de hoy con hora, punto de encuentro y cupos. Los días sin salidas la sección no aparece.",
  prensa: "Notas de diarios, revistas o blogs que hablaron de tu agencia, con el enlace a la nota.",
  clientes: "Empresas, colegios o agencias que viajan contigo, con su logo o su nombre.",
  casos: "Viajes que organizaste para un grupo o una empresa, contados en pocas líneas.",
  mapa_rutas: "El recorrido de un producto, parada por parada. Si todas sus paradas con coordenadas están en el Perú, se dibuja la línea sobre el mapa; si no, se muestra la lista con «Cómo llegar» en cada parada.",
};

type ItemType = "testimonios" | "prensa" | "clientes" | "casos";

const ITEM_FORMS: Record<ItemType, { title: string; item: string; add: string; empty: string; quote: string | null; name: string; namePlaceholder: string; origin: string | null; originPlaceholder: string; link: boolean; image: boolean }> = {
  testimonios: { title: "Testimonios", item: "Testimonio", add: "Agregar testimonio", empty: "Todavía no hay testimonios.", quote: "Lo que dijo", name: "Nombre", namePlaceholder: "Ana Torres", origin: "De dónde viene", originPlaceholder: "Lima, Perú", link: false, image: false },
  prensa: { title: "Notas de prensa", item: "Nota", add: "Agregar nota", empty: "Todavía no hay notas.", quote: "Titular o frase de la nota", name: "Medio", namePlaceholder: "El Comercio", origin: "Fecha o sección (opcional)", originPlaceholder: "Marzo de 2026", link: true, image: true },
  clientes: { title: "Clientes", item: "Cliente", add: "Agregar cliente", empty: "Todavía no hay clientes.", quote: null, name: "Nombre", namePlaceholder: "Colegio San Andrés", origin: null, originPlaceholder: "", link: true, image: true },
  casos: { title: "Casos", item: "Caso", add: "Agregar caso", empty: "Todavía no hay casos.", quote: "Qué organizaste", name: "Cliente o grupo", namePlaceholder: "Promoción 2026 del Colegio San Andrés", origin: "Tipo de viaje (opcional)", originPlaceholder: "Viaje de promoción a Cusco", link: false, image: true },
};

const TITLED: FreeSectionType[] = ["texto_imagen", "llamada", "ubicacion"];

const WITH_BODY: FreeSectionType[] = ["texto_imagen", "llamada", "ubicacion", "servicios", "colecciones", "horarios_hoy", "casos", "mapa_rutas"];

const DATA_NOTES: Partial<Record<FreeSectionType, string>> = {
  servicios: "Muestra tours, paquetes, experiencias y traslados con lo que tengas publicado. Un tipo sin productos no aparece.",
  horarios_hoy: "Las salidas se leen de tu calendario de cada día, en la zona horaria de la agencia. Muestra hasta 12, ordenadas por hora.",
};

function CoordinateField({ label, name, value, min, max, error, onChange }: { label: string; name: string; value: number | null; min: number; max: number; error?: string; onChange: (value: number | null) => void }) {
  const [typed, setTyped] = useState(value === null ? "" : String(value));
  const parsed = typed.trim() === "" ? null : Number(typed.replace(",", "."));
  const invalid = parsed !== null && (!Number.isFinite(parsed) || parsed < min || parsed > max);
  return (
    <TextField
      label={label}
      name={name}
      inputMode="decimal"
      value={typed}
      placeholder={min === -90 ? "-13.5164" : "-71.9785"}
      error={invalid ? `Usa un número entre ${min} y ${max}, con punto decimal.` : error}
      onChange={(event) => {
        const next = event.target.value;
        setTyped(next);
        const number = next.trim() === "" ? null : Number(next.replace(",", "."));
        if (number === null || (Number.isFinite(number) && number >= min && number <= max)) onChange(number);
      }}
    />
  );
}

function LinkField({ name, value, error, onChange }: { name: string; value: string; error?: string; onChange: (value: string) => void }) {
  return <TextField label="A dónde lleva" name={name} value={value} maxLength={200} placeholder="/viajes-a-medida o https://…" icon={value.startsWith("https://") ? <ExternalLink size={15} /> : <Link2 size={15} />} error={error} hint="Una página de tu sitio, empezando con /, o una dirección completa con https://." onChange={(event) => onChange(event.target.value.trim())} />;
}

export function FreeSectionPanel({ studio, sectionId, open, onClose, onRemove }: { studio: StudioContext; sectionId: string | null; open: boolean; onClose: () => void; onRemove: (id: string) => void }) {
  const { design, change, data, errors, imageHref } = studio;
  const { catalog } = data;
  const limits = catalog.free_limits;
  const index = design.sections.findIndex((item) => item.id === sectionId);
  const found = index >= 0 ? design.sections[index] : null;
  const section = found && isFreeSection(found) ? found : null;
  const typeLabel = section ? (catalog.free_section_types.find((type) => type.value === section.type)?.label ?? "Sección libre") : "Sección libre";
  const err = (field: string) => errors[`sections.${index}.${field}`];
  const pair = (field: string) => ({ es: err(`${field}.es`), en: err(`${field}.en`) });
  const set = (recipe: (target: SiteFreeSection) => void) =>
    change((draft) => {
      const target = draft.sections[index];
      if (target && isFreeSection(target)) recipe(target);
    });

  return (
    <SidePanel
      open={open && section !== null}
      onOpenChange={(next) => !next && onClose()}
      size="medium"
      title={typeLabel}
      description={section ? PANEL_HINTS[section.type] : undefined}
      footer={
        section && (
          <>
            <Button variant="ghost" icon={<Trash2 size={14} />} onClick={() => onRemove(section.id)} data-testid="site-free-panel:remove">
              Quitar sección
            </Button>
            <Button variant="primary" icon={<Check size={14} />} onClick={onClose} data-testid="site-free-panel:done">
              Listo
            </Button>
          </>
        )
      }
    >
      {section && (
        <div className="grid gap-5" data-testid={`site-free-panel:${section.type}`}>
          <SwitchField label="Visible en la portada" name={`free_${section.id}_visible`} checked={section.visible} onCheckedChange={(checked) => set((target) => void (target.visible = checked))} hint="Oculta, se guarda pero los visitantes no la ven." />
          {section.type === "colecciones" && (
            <div className="grid gap-1.5">
              <p className="text-[13px] font-semibold text-fg">Categoría del catálogo</p>
              <Select value={section.category ?? ""} options={(data.collections ?? []).map((item) => ({ value: item.value, label: item.label, hint: item.count === 1 ? "1 producto" : `${item.count} productos` }))} placeholder={(data.collections ?? []).length === 0 ? "Tu catálogo no tiene categorías publicadas" : "Elegir una categoría"} disabled={(data.collections ?? []).length === 0} ariaLabel="Categoría del catálogo" testId={`site-free-category:${section.id}`} onChange={(value) => set((target) => void (target.category = value))} />
              {err("category") ? <p className="text-[12.5px] font-semibold text-bad">{err("category")}</p> : <p className="text-[12px] text-fg-3">Muestra hasta 8 tours de la categoría. Sin título, usa el nombre de la categoría.</p>}
            </div>
          )}

          {section.type === "mapa_rutas" && (
            <div className="grid gap-1.5">
              <p className="text-[13px] font-semibold text-fg">Producto</p>
              <Select value={section.product ?? ""} options={(data.routes ?? []).map((item) => ({ value: item.value, label: item.label, hint: `${item.count} paradas` }))} placeholder={(data.routes ?? []).length === 0 ? "Ningún producto publicado tiene recorrido" : "Elegir un producto"} disabled={(data.routes ?? []).length === 0} ariaLabel="Producto del recorrido" testId={`site-free-product:${section.id}`} onChange={(value) => set((target) => void (target.product = value))} />
              {err("product") ? <p className="text-[12.5px] font-semibold text-bad">{err("product")}</p> : <p className="text-[12px] text-fg-3">Salen los productos publicados en el sitio con 2 paradas o más. Las paradas se cargan en Catálogo › Productos › la ficha del producto › Recorrido. Sin título, usa el nombre del producto.</p>}
            </div>
          )}

          <LocalizedFields
            label={TITLED.includes(section.type) ? "Título" : "Título (opcional)"}
            name={`free_${section.id}_title`}
            value={section.title}
            max={limits.title}
            placeholder={section.type === "testimonios" ? "Lo que dicen nuestros viajeros" : section.type === "colecciones" ? section.category || undefined : undefined}
            errors={pair("title")}
            onChange={(value) => set((target) => void (target.title = value))}
          />

          {WITH_BODY.includes(section.type) && (
            <LocalizedFields label={section.type === "ubicacion" ? "Indicaciones (opcional)" : section.type === "texto_imagen" ? "Texto" : "Texto (opcional)"} name={`free_${section.id}_body`} value={section.body} max={limits.body} long errors={pair("body")} hint={section.type === "ubicacion" ? "Horario, referencias o cómo llegar." : undefined} onChange={(value) => set((target) => void (target.body = value))} />
          )}

          {DATA_NOTES[section.type] && <p className="rounded-[12px] bg-surface-2 px-3.5 py-3 text-[12.5px] text-fg-2">{DATA_NOTES[section.type]}</p>}

          {section.type === "texto_imagen" && (
            <>
              <ImagePicker label="Imagen" value={section.image_id} onChange={(id) => set((target) => void (target.image_id = id))} images={data.images} onImagesChange={(images) => studio.setData({ ...data, images })} imageHref={imageHref} testId={`site-free-image:${section.id}`} note="JPG, PNG o WebP de hasta 4 MB. Mejor horizontal, de 1200 px o más." />
              {err("image_id") && <p className="-mt-3 text-[12.5px] font-semibold text-bad">{err("image_id")}</p>}
              <Segmented label="Posición de la imagen" value={section.image_side} options={catalog.image_sides.map((side) => ({ value: side.value, label: side.value === "izquierda" ? "A la izquierda" : "A la derecha" }))} testId={`site-free-side:${section.id}`} onChange={(value) => set((target) => void (target.image_side = value))} />
            </>
          )}

          {(section.type === "texto_imagen" || section.type === "llamada") && (
            <div className="grid gap-3 rounded-[14px] border border-line p-3.5">
              <p className="text-[13px] font-semibold text-fg">{section.type === "llamada" ? "Botón" : "Botón (opcional)"}</p>
              <LocalizedFields label="Texto del botón" name={`free_${section.id}_cta`} value={section.cta_label} max={limits.cta_label} errors={pair("cta_label")} onChange={(value) => set((target) => void (target.cta_label = value))} />
              <LinkField name={`free_${section.id}_href`} value={section.cta_href} error={err("cta_href")} onChange={(value) => set((target) => void (target.cta_href = value))} />
            </div>
          )}

          {section.type === "llamada" && <Segmented label="Color de la franja" value={section.tone} options={catalog.promo_tones} testId={`site-free-tone:${section.id}`} onChange={(value) => set((target) => void (target.tone = value))} />}

          {section.type in ITEM_FORMS && (() => {
            const form = ITEM_FORMS[section.type as ItemType];
            const max = catalog.item_limits?.[section.type] ?? catalog.max_testimonials;
            return (
              <div className="grid gap-2">
                <p className="text-[13px] font-semibold text-fg">
                  {form.title} <span className="font-normal text-fg-3">· {section.items.length} de {max}</span>
                </p>
                <RowsEditor
                  rows={section.items}
                  max={max}
                  create={newTestimonial}
                  itemLabel={form.item}
                  addLabel={form.add}
                  empty={form.empty}
                  testId={`site-free-testimonials:${section.id}`}
                  onChange={(rows) => set((target) => void (target.items = rows))}
                  render={(item, update, position) => (
                    <div className="grid gap-3">
                      {form.quote && <LocalizedFields label={form.quote} name={`free_${section.id}_quote_${position}`} value={item.quote} max={limits.quote} long errors={pair(`items.${position}.quote`)} onChange={(value) => update({ quote: value })} />}
                      <TextField label={form.name} name={`free_${section.id}_name_${position}`} value={item.name} maxLength={limits.name} error={err(`items.${position}.name`)} hint={<CharCount value={item.name} max={limits.name} />} placeholder={form.namePlaceholder} onChange={(event) => update({ name: event.target.value })} />
                      {form.origin && <LocalizedFields label={form.origin} name={`free_${section.id}_origin_${position}`} value={item.origin} max={limits.origin} placeholder={form.originPlaceholder} errors={pair(`items.${position}.origin`)} onChange={(value) => update({ origin: value })} />}
                      {form.link && <TextField label="Enlace (opcional)" name={`free_${section.id}_href_${position}`} value={item.href ?? ""} maxLength={200} placeholder="https://…" icon={<ExternalLink size={15} />} error={err(`items.${position}.href`)} hint="Una dirección completa con https://. Se abre en otra pestaña." onChange={(event) => update({ href: event.target.value.trim() })} />}
                      {form.image && <ImagePicker label={section.type === "clientes" ? "Logo (opcional)" : section.type === "prensa" ? "Logo del medio (opcional)" : "Foto (opcional)"} value={item.image_id ?? null} onChange={(id) => update({ image_id: id })} images={data.images} onImagesChange={(images) => studio.setData({ ...data, images })} imageHref={imageHref} fit={section.type === "casos" ? "cover" : "contain"} vector={section.type !== "casos"} note={section.type === "casos" ? "JPG, PNG o WebP de hasta 4 MB." : "SVG, PNG o WebP con fondo transparente."} testId={`site-free-item-image:${section.id}:${position}`} />}
                    </div>
                  )}
                />
                {err("items") && <p className="text-[12.5px] font-semibold text-bad">{err("items")}</p>}
              </div>
            );
          })()}

          {section.type === "ubicacion" && (
            <div className="grid gap-3">
              <TextField label="Dirección" name={`free_${section.id}_address`} value={section.address} maxLength={limits.address} icon={<MapPin size={15} />} error={err("address")} hint={<CharCount value={section.address} max={limits.address} />} placeholder="Calle Plateros 345, Cusco" onChange={(event) => set((target) => void (target.address = event.target.value))} />
              <div className="grid gap-3 sm:grid-cols-2">
                <CoordinateField key={`${section.id}-lat`} label="Latitud (opcional)" name={`free_${section.id}_lat`} value={section.lat} min={-90} max={90} error={err("lat")} onChange={(value) => set((target) => void (target.lat = value))} />
                <CoordinateField key={`${section.id}-lng`} label="Longitud (opcional)" name={`free_${section.id}_lng`} value={section.lng} min={-180} max={180} error={err("lng")} onChange={(value) => set((target) => void (target.lng = value))} />
              </div>
              <p className="text-[12.5px] text-fg-3">Con latitud y longitud se dibuja el punto en el mapa del sitio. Para copiarlas de Google Maps, haz clic derecho sobre el lugar y elige las coordenadas. El botón «Cómo llegar» abre Google Maps con la dirección o el punto.</p>
            </div>
          )}
        </div>
      )}
    </SidePanel>
  );
}
