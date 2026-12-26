"use client";

import { ArrowUpDown, ArrowUpRight, Pencil, RotateCcw } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import { useState } from "react";
import { resetLandingSection, saveLandingLayout, saveLandingSection } from "@/app/plataforma/(consola)/personalizacion/web-actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card, CardHeader } from "@/components/ui/Card";
import { PanelAction } from "@/components/ui/PanelAction";
import { SwitchField } from "@/components/ui/SwitchField";
import { OrderedToggles } from "@/features/admin/site/SiteControls";
import { fieldPath, sectionOrder, type CatalogPage, type CatalogSection, type SiteContent } from "@/features/software/content/site-content";
import type { LandingPhoto } from "@/features/software/home/photos";
import { LANDING_EDIT_INITIAL, landingPageHref, type LandingEditState } from "@/lib/landing-site";
import { SectionFields } from "./SectionFields";

export interface SectionPreview {
  lead: string | null;
  detail: string | null;
  lists: string[];
  photos: LandingPhoto[];
}

const PLANS = { href: "/plataforma/planes", label: "Editar planes y precios" };

const COMMON = { href: landingPageHref("general"), label: "Editar en General" };

const RELATED: Record<string, { href: string; label: string }> = {
  "inicio.planes": PLANS,
  "inicio.herramientas": { href: landingPageHref("funciones"), label: "Editar las áreas en Funciones" },
  "inicio.cierre": COMMON,
  "funciones.planes": PLANS,
  "funciones.cierre": COMMON,
  "planes.precios": PLANS,
  "planes.comparar": PLANS,
  "planes.preguntas": { href: landingPageHref("inicio"), label: "Editar las preguntas en Portada" },
  "planes.cierre": COMMON,
  "agencias.cierre": COMMON,
  "blog.portada": { href: "/plataforma/blog", label: "Escribir artículos" },
  "blog.boletin": { href: "/plataforma/marketing-vitrina/boletin", label: "Ver suscriptores del boletín" },
};

interface EditorProps {
  page: CatalogPage;
  content: SiteContent;
  version: number;
}

function LayoutFields({ page, content }: { page: CatalogPage; content: SiteContent }) {
  const hiddenNow = content.hidden[page.key] ?? [];
  const labels = Object.fromEntries(page.sections.map((section) => [section.key, section.label]));
  const [items, setItems] = useState(() => sectionOrder(content, page).map((id) => ({ id, visible: !hiddenNow.includes(id) })));
  const [fixed, setFixed] = useState(() => page.sections.filter((section) => section.hideable && !section.movable).map((section) => ({ id: section.key, visible: !hiddenNow.includes(section.key) })));
  const locked = page.sections.filter((section) => section.movable && !section.hideable).map((section) => section.key);

  return (
    <>
      <input type="hidden" name="order" value={JSON.stringify(items.map((item) => item.id))} />
      <input type="hidden" name="hidden" value={JSON.stringify([...items, ...fixed].filter((item) => !item.visible).map((item) => item.id))} />
      {items.length > 0 && <OrderedToggles items={items} labels={labels} onChange={setItems} locked={locked} testId="landing-order" />}
      {fixed.length > 0 && (
        <div className="grid grid-cols-1 gap-3">
          <p className="text-[13px] font-semibold text-fg">En un lugar fijo</p>
          {fixed.map((item) => (
            <SwitchField key={item.id} label={labels[item.id]} name={`visible_${item.id}`} checked={item.visible} onCheckedChange={(visible) => setFixed((current) => current.map((entry) => (entry.id === item.id ? { ...entry, visible } : entry)))} />
          ))}
        </div>
      )}
    </>
  );
}

function Target({ page, section, version }: { page: string; section?: string; version: number }) {
  return (
    <>
      <input type="hidden" name="page" value={page} />
      {section && <input type="hidden" name="section" value={section} />}
      <input type="hidden" name="lock_version" value={version} />
    </>
  );
}

function SectionCard({ page, section, content, version, preview }: EditorProps & { section: CatalogSection; preview: SectionPreview }) {
  const hidden = (content.hidden[page.key] ?? []).includes(section.key);
  const edited = section.fields.filter((field) => fieldPath(page.key, section.key, field.key) in content.values);
  const related = RELATED[`${page.key}.${section.key}`];

  return (
    <li data-testid={`landing-section:${section.key}`}>
      <Card>
        <CardHeader
          title={section.label}
          subtitle={section.hint}
          action={
            <span className="flex flex-none flex-wrap justify-end gap-1.5">
              {hidden && <Badge tone="warn" dot={false}>Oculta</Badge>}
              {edited.length > 0 && <Badge tone="t1" dot={false}>Editada</Badge>}
            </span>
          }
        />
        <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
          <div className="min-w-0 flex-[1_1_320px]">
            {preview.lead && <p className="text-[15px] font-semibold leading-snug text-title">{preview.lead}</p>}
            {preview.detail && <p className="mt-1 line-clamp-2 max-w-[70ch] text-[13px] leading-relaxed text-fg-2">{preview.detail}</p>}
            {preview.photos.length > 0 && (
              <ul className="mt-3 flex flex-wrap gap-2">
                {preview.photos.map((photo, index) => (
                  <li key={index} className="relative h-14 w-[84px] overflow-hidden rounded-[8px] bg-surface-2">
                    <Image src={photo.src} alt={photo.alt} fill sizes="84px" className="object-cover" />
                  </li>
                ))}
              </ul>
            )}
            {preview.lists.length > 0 && <p className="mt-2 text-[12.5px] text-fg-3">{preview.lists.join(" · ")}</p>}
            {related && (
              <Link href={related.href} className="mt-2 inline-flex items-center gap-1 text-[13px] font-semibold text-accent hover:underline">
                {related.label} <ArrowUpRight size={14} />
              </Link>
            )}
          </div>
          {section.fields.length > 0 && (
            <div className="flex flex-none flex-wrap gap-2">
              {edited.length > 0 && (
                <PanelAction<LandingEditState> label="Volver al original" icon={<RotateCcw size={14} />} variant="ghost" size="sm" formId={`landing-reset-${section.key}`} title={`Volver al original: ${section.label}`} submitLabel="Volver al original" successToast="La sección volvió a su contenido original." action={resetLandingSection} initial={LANDING_EDIT_INITIAL} testId={`landing-reset:${section.key}`}>
                  {() => (
                    <>
                      <Target page={page.key} section={section.key} version={version} />
                      <p className="text-[13.5px] text-fg-2">Se descarta lo que cambiaste en {edited.map((field) => `«${field.label}»`).join(", ")}. El cambio queda en la auditoría.</p>
                    </>
                  )}
                </PanelAction>
              )}
              <PanelAction<LandingEditState>
                label="Editar"
                icon={<Pencil size={14} />}
                size="sm"
                formId={`landing-section-${section.key}`}
                title={`${page.label}: ${section.label}`}
                description={"Escribe {producto} donde deba ir el nombre del producto. Se publica al guardar."}
                submitLabel="Guardar cambios"
                successToast="Cambios publicados en la web."
                action={saveLandingSection}
                initial={LANDING_EDIT_INITIAL}
                testId={`landing-edit:${section.key}`}
              >
                {(state) => (
                  <>
                    <Target page={page.key} section={section.key} version={version} />
                    <SectionFields page={page} section={section} content={content} errors={state.errors} />
                  </>
                )}
              </PanelAction>
            </div>
          )}
        </div>
      </Card>
    </li>
  );
}

export function LandingPageEditor({ page, content, version, previews }: EditorProps & { previews: Record<string, SectionPreview> }) {
  const order = sectionOrder(content, page);
  const first = page.sections.findIndex((section) => section.movable);
  const byKey = Object.fromEntries(page.sections.map((section) => [section.key, section]));
  const fixed = page.sections.filter((section) => !section.movable);
  const lead = first < 0 ? fixed : page.sections.slice(0, first).filter((section) => !section.movable);
  const sections = [...lead, ...order.map((key) => byKey[key]), ...fixed.filter((section) => !lead.includes(section))];
  const arrangeable = page.sections.some((section) => section.hideable || section.movable);

  return (
    <>
      <Card>
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div className="min-w-0">
            <h2 className="text-[16px] font-semibold text-title">{page.label}</h2>
            <p className="mt-0.5 text-[13px] text-fg-2">{page.hint}</p>
          </div>
          <div className="flex flex-wrap gap-2">
            <Button href={page.path} target="_blank" size="sm" variant="ghost" icon={<ArrowUpRight size={15} />}>
              Ver página
            </Button>
            {arrangeable && (
              <PanelAction<LandingEditState> label="Ordenar y ocultar" icon={<ArrowUpDown size={15} />} size="sm" formId="landing-layout" title={`Secciones de ${page.label}`} description="Se ven de arriba a abajo en este orden." submitLabel="Guardar cambios" successToast="Orden publicado en la web." action={saveLandingLayout} initial={LANDING_EDIT_INITIAL} testId="landing-layout">
                {() => (
                  <>
                    <Target page={page.key} version={version} />
                    <LayoutFields page={page} content={content} />
                  </>
                )}
              </PanelAction>
            )}
          </div>
        </div>
      </Card>
      <ul className="grid grid-cols-1 gap-4">
        {sections.map((section) => (
          <SectionCard key={section.key} page={page} section={section} content={content} version={version} preview={previews[section.key]} />
        ))}
      </ul>
    </>
  );
}
