"use client";

import { Blocks, Download, KeyRound, RefreshCw, Trash2 } from "lucide-react";
import { useState } from "react";
import { generateWordPressKey, revokeWordPressKey } from "@/app/(backoffice)/canales/integracion-web/actions";
import { useProduct } from "@/components/shell/BrandMark";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { SecretReveal } from "@/features/admin/AdminParts";
import { ADMIN_INITIAL, type AdminActionState } from "@/lib/admin";
import type { WebOverview, WordPressSetup } from "@/lib/channels";
import { formatDateTime } from "@/lib/format";
import { ChannelBadge } from "./ChannelUi";

const DOWNLOAD = "/canales/integracion-web/wordpress";

function KeyAction({ setup, onSecret }: { setup: WordPressSetup; onSecret: (value: string) => void }) {
  const replacing = setup.key !== null;
  return (
    <PanelAction<AdminActionState>
      label={replacing ? "Regenerar clave" : "Generar clave"}
      icon={replacing ? <RefreshCw size={15} /> : <KeyRound size={15} />}
      size="sm"
      variant={replacing ? "secondary" : "primary"}
      formId="wordpress-key"
      title={replacing ? "Regenerar la clave de WordPress" : "Generar la clave de WordPress"}
      description={replacing ? "La clave actual deja de funcionar al instante. Los sitios conectados siguen mostrando el widget, pero no se sincronizan hasta que pegues la nueva en sus ajustes." : "La pegas una sola vez en el plugin. Con ella el sitio se conecta a tu cuenta y verifica su dominio sin tocar el DNS."}
      submitLabel={replacing ? "Regenerar" : "Generar"}
      action={generateWordPressKey}
      initial={ADMIN_INITIAL}
      onDone={(state) => state.secret && onSecret(state.secret)}
    >
      {() => <p className="text-[12.5px] text-fg-3">La verás completa una sola vez. Queda en la auditoría del widget.</p>}
    </PanelAction>
  );
}

function RevokeAction() {
  return (
    <PanelAction<AdminActionState>
      label="Revocar"
      icon={<Trash2 size={15} />}
      size="sm"
      variant="ghost"
      formId="wordpress-key-revoke"
      title="Revocar la clave de WordPress"
      description="Ningún sitio podrá conectarse ni sincronizarse con esta clave. Los dominios ya verificados siguen funcionando; si quieres cortar uno, quítalo en Dominios."
      submitLabel="Revocar"
      action={revokeWordPressKey}
      initial={ADMIN_INITIAL}
    >
      {() => null}
    </PanelAction>
  );
}

export function WordPressPluginCard({ overview }: { overview: WebOverview }) {
  const product = useProduct();
  const [secret, setSecret] = useState<string | null>(null);
  const setup = overview.wordpress;
  if (!setup) return null;
  const steps = [
    { title: "Instala el plugin", text: "Descárgalo y súbelo en WordPress, en Plugins › Añadir nuevo › Subir plugin." },
    { title: "Pega la clave", text: "Genérala aquí y pégala en Ajustes › Widget de reservas. El dominio se verifica solo." },
    { title: "Coloca el widget", text: "Usa el bloque «Widget de reservas» o el shortcode [kipucontrol] donde quieras." },
  ];
  return (
    <article className="lift flex min-w-0 animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards] flex-col gap-4 rounded-tile border border-line bg-surface p-4">
      {secret && <SecretReveal secret={secret} title="Clave de conexión de WordPress" onClose={() => setSecret(null)} />}
      <div className="flex flex-wrap items-start justify-between gap-3">
        <span className="flex min-w-0 items-start gap-3">
          <span className="grid h-10 w-10 flex-none place-items-center rounded-xl bg-accent/10 text-accent">
            <Blocks size={18} />
          </span>
          <span className="min-w-0">
            <span className="flex items-center gap-1.5">
              <b className="text-[14px] font-semibold">Plugin de WordPress</b>
              <InfoTip>
                <p>Plugin oficial de {product.name}: carga el mismo widget de esta pantalla con tus valores predeterminados, conserva el origen de la campaña (utm y clic de anuncio) aunque el visitante reserve en otra página del sitio y se sincroniza cada día con tu cuenta, así una clave pública nueva llega sola.</p>
              </InfoTip>
            </span>
            <span className="block text-[12.5px] text-fg-3">{setup.plugin ? `Versión ${setup.plugin.version} · WordPress ${setup.plugin.requires_wp} o superior · PHP ${setup.plugin.requires_php} o superior` : "El paquete del plugin no está disponible en este servidor."}</span>
          </span>
        </span>
        <span className="flex flex-wrap items-center gap-2">
          {setup.plugin && (
            <a href={DOWNLOAD} className="inline-flex h-8 items-center gap-1.5 rounded-control border border-line px-3 text-[12.5px] font-semibold text-fg-2 transition hover:border-accent hover:text-accent">
              <Download size={14} /> Descargar plugin
            </a>
          )}
          {overview.can_manage && <KeyAction setup={setup} onSecret={setSecret} />}
          {overview.can_manage && setup.key && <RevokeAction />}
        </span>
      </div>
      <ol className="grid gap-2 md:grid-cols-3">
        {steps.map((step, index) => (
          <li key={step.title} className="lift flex items-start gap-3 rounded-tile border border-line px-3.5 py-3">
            <span className="grid h-7 w-7 flex-none place-items-center rounded-full bg-accent/10 text-[12px] font-bold text-accent">{index + 1}</span>
            <span className="min-w-0">
              <b className="block text-[13px] font-semibold">{step.title}</b>
              <span className="block text-[12px] text-fg-3">{step.text}</span>
            </span>
          </li>
        ))}
      </ol>
      <div className="flex flex-wrap items-center gap-2 text-[12.5px]">
        <KeyRound size={14} className="text-fg-3" />
        {setup.key ? (
          <span className="text-fg-2">
            Clave activa <span className="font-mono">…{setup.key.hint}</span> · generada{setup.key.created_by ? ` por ${setup.key.created_by}` : ""} el {formatDateTime(setup.key.created_at)}
          </span>
        ) : (
          <span className="text-fg-3">Sin clave de conexión. Genera una para conectar tu sitio.</span>
        )}
      </div>
      {setup.sites.length > 0 && (
        <ul className="grid gap-2 md:grid-cols-2">
          {setup.sites.map((site) => (
            <li key={site.id} className="lift flex items-center justify-between gap-3 rounded-tile border border-line px-3.5 py-2.5">
              <span className="min-w-0">
                <b className="block truncate font-mono text-[12.5px] font-semibold">{site.domain}</b>
                <span className="block text-[12px] text-fg-3">
                  Plugin {site.version ?? "sin versión"} · último contacto {formatDateTime(site.seen_at)}
                  {site.verify_method === "plugin" ? " · verificado por el plugin" : site.verify_method === "dns" ? " · verificado por DNS" : ""}
                </span>
                {site.outdated && <span className="block text-[12px] text-warn">Hay una versión nueva: descárgala y súbela en ese sitio.</span>}
              </span>
              <ChannelBadge status={site.status} />
            </li>
          ))}
        </ul>
      )}
    </article>
  );
}
