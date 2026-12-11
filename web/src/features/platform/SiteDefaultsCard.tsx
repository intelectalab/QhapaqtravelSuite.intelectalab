"use client";

import { Globe } from "lucide-react";
import { saveSiteDefaults } from "@/app/plataforma/(consola)/configuracion/sitio-actions";
import { InfoTip } from "@/components/ui/InfoTip";
import { ToggleField } from "@/features/admin/AdminParts";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import { cn } from "@/lib/cn";

export interface SiteDefaults {
  nav_visible: string[];
  factory: string[];
  pages: { value: string; label: string }[];
  updated_at: string | null;
}

export function SiteDefaultsCard({ data, index }: { data: SiteDefaults; index: number }) {
  const visible = new Set(data.nav_visible);
  const factory = new Set(data.factory);
  return (
    <SectionCard
      index={index}
      icon={Globe}
      title="Páginas visibles de fábrica en sitios nuevos"
      updated={data.updated_at}
      action={
        <EditSection section="site_defaults" version={0} action={saveSiteDefaults} title="Páginas visibles de fábrica" description="Las páginas que aparecen en el menú del sitio de cada agencia que des de alta desde ahora. Cada agencia puede cambiarlas después en Personalización › Sitio web.">
          {data.pages.map((page) => (
            <ToggleField key={page.value} label={page.label} name={`page_${page.value}`} defaultChecked={visible.has(page.value)} hint={factory.has(page.value) ? "Visible de fábrica." : "Oculta de fábrica."} />
          ))}
        </EditSection>
      }
    >
      <p className="mb-2 flex items-center gap-1 text-[12.5px] text-fg-3">
        En el menú de los sitios que se creen desde ahora
        <InfoTip>
          <p>Se copian al sitio de la agencia en el alta. No cambia los sitios que ya existen ni lo que cada agencia publicó. De fábrica, Blog y Nosotros se ven; Aventuras queda oculta hasta que la agencia la active. Cada cambio queda en la auditoría.</p>
        </InfoTip>
      </p>
      <ul className="grid gap-1.5 sm:grid-cols-2">
        {data.pages.map((page) => (
          <li key={page.value} data-testid={`site-defaults:${page.value}`} className="flex items-center gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
            <span className={cn("h-2 w-2 flex-none rounded-full", visible.has(page.value) ? "bg-ok" : "bg-[color-mix(in_srgb,var(--fg-3)_45%,transparent)]")} />
            <span className={cn("truncate", visible.has(page.value) ? "text-fg" : "text-fg-3")}>{page.label}</span>
          </li>
        ))}
      </ul>
    </SectionCard>
  );
}
