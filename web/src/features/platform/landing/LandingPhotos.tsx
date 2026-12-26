"use client";

import { ImagePlus, Images, RotateCcw, Trash2 } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import type { ReactNode } from "react";
import { addLandingPhoto, removeLandingPhoto, saveLandingPhoto } from "@/app/plataforma/(consola)/personalizacion/web-actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card, CardHeader } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { photoOf, SITE_CATALOG, type SiteContent } from "@/features/software/content/site-content";
import type { LandingPhoto } from "@/features/software/home/photos";
import { LANDING_EDIT_INITIAL, landingPageHref, type LandingEditState, type PhotoUsage } from "@/lib/landing-site";
import { PhotoFields } from "./PhotoFields";

interface PhotoCardProps {
  id: string;
  label: string;
  photo: LandingPhoto;
  usages: PhotoUsage[];
  badge: ReactNode;
  children: ReactNode;
}

function PhotoCard({ id, label, photo, usages, badge, children }: PhotoCardProps) {
  return (
    <li data-testid={`landing-photo:${id}`} className="lift flex flex-col overflow-hidden rounded-card border border-line bg-surface shadow-card">
      <div className="relative aspect-[3/2] bg-surface-2">
        <Image src={photo.src} alt={photo.alt} fill sizes="(min-width: 1280px) 320px, (min-width: 640px) 45vw, 100vw" className="object-cover" />
      </div>
      <div className="flex flex-1 flex-col gap-2.5 p-4">
        <div className="flex items-start justify-between gap-3">
          <h3 className="min-w-0 text-[14.5px] font-semibold leading-snug text-fg [overflow-wrap:anywhere]">{label}</h3>
          {badge}
        </div>
        <p className="text-[12.5px] leading-snug text-fg-2">{photo.alt || <span className="text-fg-3">Sin texto alternativo: los lectores de pantalla la tratan como decorativa.</span>}</p>
        <div>
          <p className="text-[12px] font-semibold text-fg-3">Dónde aparece</p>
          {usages.length === 0 ? (
            <p className="mt-1 text-[12.5px] text-fg-3">En ninguna página.</p>
          ) : (
            <ul className="mt-1 flex flex-wrap gap-1.5">
              {usages.map((usage) => (
                <li key={`${usage.page}.${usage.section}`}>
                  <Link href={landingPageHref(usage.page)} className="inline-block rounded-[7px] bg-surface-2 px-2 py-1 text-[12px] text-fg-2 transition hover:text-accent">
                    {usage.label}
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </div>
        <div className="mt-auto flex flex-wrap gap-2 pt-1">{children}</div>
      </div>
    </li>
  );
}

function RemovePhoto({ id, label, restore }: { id: string; label: string; restore: boolean }) {
  return (
    <PanelAction<LandingEditState>
      label={restore ? "Volver a la original" : "Borrar"}
      icon={restore ? <RotateCcw size={14} /> : <Trash2 size={14} />}
      variant="ghost"
      size="sm"
      formId={`landing-photo-remove-${id}`}
      title={restore ? `Volver a la foto original de «${label}»` : `Borrar «${label}»`}
      submitLabel={restore ? "Volver a la original" : "Borrar foto"}
      successToast={restore ? "La foto original volvió a la web." : "Foto borrada."}
      action={removeLandingPhoto}
      initial={LANDING_EDIT_INITIAL}
      testId={`landing-photo-remove:${id}`}
    >
      {() => (
        <>
          <input type="hidden" name="key" value={id} />
          <p className="text-[13.5px] text-fg-2">{restore ? "La web vuelve a mostrar la foto y el texto alternativo originales. La foto que subiste se borra y no se puede recuperar." : "La foto se borra y no se puede recuperar."}</p>
        </>
      )}
    </PanelAction>
  );
}

function EditPhoto({ id, label, photo, replaceable }: { id: string; label: string; photo: LandingPhoto; replaceable: boolean }) {
  return (
    <PanelAction<LandingEditState>
      label={replaceable ? "Cambiar" : "Describir"}
      icon={<ImagePlus size={14} />}
      size="sm"
      formId={`landing-photo-${id}`}
      title={replaceable ? `Cambiar «${label}»` : `Describir «${label}»`}
      description={replaceable ? "La foto nueva se ve en todos los lugares donde aparece esta." : "El texto que leen los lectores de pantalla y los buscadores."}
      submitLabel="Guardar cambios"
      successToast="Foto guardada."
      action={saveLandingPhoto}
      initial={LANDING_EDIT_INITIAL}
      testId={`landing-photo-edit:${id}`}
    >
      {(state) => (
        <>
          <input type="hidden" name="key" value={id} />
          <PhotoFields current={photo} replaceable={replaceable} errors={state.errors} />
        </>
      )}
    </PanelAction>
  );
}

export function LandingPhotos({ content, usages }: { content: SiteContent; usages: Record<string, PhotoUsage[]> }) {
  const extras = Object.entries(content.library);

  return (
    <>
      <Card>
        <CardHeader
          title={
            <span className="flex items-center gap-1.5">
              Fotos de la web
              <InfoTip>Son las fotos con las que nació la web. Al cambiar una, se actualiza en todos los lugares donde aparece; para usar otra foto solo en un lugar, edita esa sección.</InfoTip>
            </span>
          }
          subtitle="Cambia la foto o su texto alternativo. La original siempre se puede recuperar."
        />
        <ul className="grid grid-cols-1 gap-4 sm:grid-cols-2 2xl:grid-cols-3">
          {SITE_CATALOG.photos.map((slot) => {
            const photo = photoOf(content, slot.key) as LandingPhoto;
            const own = content.photos[slot.key];
            return (
              <PhotoCard key={slot.key} id={slot.key} label={slot.label} photo={photo} usages={usages[slot.key] ?? []} badge={<Badge tone={own ? "t1" : "mute"} dot={false}>{own ? "Cambiada" : "Original"}</Badge>}>
                <EditPhoto id={slot.key} label={slot.label} photo={photo} replaceable />
                {own && <RemovePhoto id={slot.key} label={slot.label} restore />}
              </PhotoCard>
            );
          })}
        </ul>
      </Card>
      <Card>
        <CardHeader
          title="Fotos agregadas"
          subtitle="Para destinos nuevos o para una sola sección. Se eligen al editar cada página."
          action={
            <PanelAction<LandingEditState> label="Agregar foto" icon={<ImagePlus size={15} />} size="sm" formId="landing-photo-new" title="Agregar foto" submitLabel="Agregar foto" successToast="Foto agregada." action={addLandingPhoto} initial={LANDING_EDIT_INITIAL} testId="landing-photo-add">
              {(state) => <PhotoFields replaceable required errors={state.errors} />}
            </PanelAction>
          }
        />
        {extras.length === 0 ? (
          <p className="flex items-center gap-2 text-[13px] text-fg-3">
            <Images size={16} /> Aún no agregas fotos.
          </p>
        ) : (
          <ul className="grid grid-cols-1 gap-4 sm:grid-cols-2 2xl:grid-cols-3">
            {extras.map(([id, extra]) => {
              const photo = photoOf(content, id) as LandingPhoto;
              const places = usages[id] ?? [];
              return (
                <PhotoCard key={id} id={id} label={extra.name} photo={photo} usages={places} badge={<Badge tone={places.length > 0 ? "ok" : "mute"} dot={false}>{places.length > 0 ? "En uso" : "Sin usar"}</Badge>}>
                  <EditPhoto id={id} label={extra.name} photo={photo} replaceable={false} />
                  {places.length === 0 ? <RemovePhoto id={id} label={extra.name} restore={false} /> : <Button size="sm" variant="ghost" disabled icon={<Trash2 size={14} />}>Borrar</Button>}
                </PhotoCard>
              );
            })}
          </ul>
        )}
      </Card>
    </>
  );
}
