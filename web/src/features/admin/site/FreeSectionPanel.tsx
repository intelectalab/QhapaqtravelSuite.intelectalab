"use client";

import { Check, ExternalLink, Link2, MapPin, Trash2 } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/ui/Button";
import { RowsEditor } from "@/components/ui/RowsEditor";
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
          <LocalizedFields
            label={section.type === "testimonios" ? "Título (opcional)" : "Título"}
            name={`free_${section.id}_title`}
            value={section.title}
            max={limits.title}
            placeholder={section.type === "testimonios" ? "Lo que dicen nuestros viajeros" : undefined}
            errors={pair("title")}
            onChange={(value) => set((target) => void (target.title = value))}
          />

          {section.type !== "testimonios" && (
            <LocalizedFields label={section.type === "ubicacion" ? "Indicaciones (opcional)" : section.type === "llamada" ? "Texto (opcional)" : "Texto"} name={`free_${section.id}_body`} value={section.body} max={limits.body} long errors={pair("body")} hint={section.type === "ubicacion" ? "Horario, referencias o cómo llegar." : undefined} onChange={(value) => set((target) => void (target.body = value))} />
          )}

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

          {section.type === "testimonios" && (
            <div className="grid gap-2">
              <p className="text-[13px] font-semibold text-fg">
                Testimonios <span className="font-normal text-fg-3">· {section.items.length} de {catalog.max_testimonials}</span>
              </p>
              <RowsEditor
                rows={section.items}
                max={catalog.max_testimonials}
                create={newTestimonial}
                itemLabel="Testimonio"
                addLabel="Agregar testimonio"
                empty="Todavía no hay testimonios."
                testId={`site-free-testimonials:${section.id}`}
                onChange={(rows) => set((target) => void (target.items = rows))}
                render={(item, update, position) => (
                  <div className="grid gap-3">
                    <LocalizedFields label="Lo que dijo" name={`free_${section.id}_quote_${position}`} value={item.quote} max={limits.quote} long errors={pair(`items.${position}.quote`)} onChange={(value) => update({ quote: value })} />
                    <TextField label="Nombre" name={`free_${section.id}_name_${position}`} value={item.name} maxLength={limits.name} error={err(`items.${position}.name`)} hint={<CharCount value={item.name} max={limits.name} />} placeholder="Ana Torres" onChange={(event) => update({ name: event.target.value })} />
                    <LocalizedFields label="De dónde viene" name={`free_${section.id}_origin_${position}`} value={item.origin} max={limits.origin} placeholder="Lima, Perú" errors={pair(`items.${position}.origin`)} onChange={(value) => update({ origin: value })} />
                  </div>
                )}
              />
              {err("items") && <p className="text-[12.5px] font-semibold text-bad">{err("items")}</p>}
            </div>
          )}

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
