"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { Gauge, MailX, Undo2 } from "lucide-react";
import { useState, useTransition, type ReactNode } from "react";
import { saveMeasurement, unblockAddress } from "@/app/(backoffice)/marketing/campanas/measurement-actions";
import { Button } from "@/components/ui/Button";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { TextField } from "@/components/ui/TextField";
import { toast } from "@/components/ui/Toast";
import { formatDateTime } from "@/lib/format";
import type { EmailBlock, MeasurementSettings as Settings } from "@/lib/marketing";
import type { StepResult } from "@/lib/server/resource";

const initial: StepResult = { message: null, done: false };

function Tipped({ tip, children }: { tip: ReactNode; children: ReactNode }) {
  return (
    <div className="relative">
      {children}
      <InfoTip label="Qué cambia" className="absolute right-0 top-0 h-4 w-4">
        {tip}
      </InfoTip>
    </div>
  );
}

function BlockedRow({ block }: { block: EmailBlock }) {
  const [pending, start] = useTransition();
  const [gone, setGone] = useState(false);
  if (gone) return null;

  const unblock = () =>
    start(async () => {
      const form = new FormData();
      form.set("id", block.id);
      const result = await unblockAddress(initial, form);
      if (result.done) {
        setGone(true);
        toast("Dirección desbloqueada", "ok");
      } else toast(result.message ?? "No pudimos desbloquear la dirección.", "bad");
    });

  return (
    <li className="flex items-center justify-between gap-3 px-3 py-2 transition-colors hover:bg-surface-2">
      <span className="min-w-0">
        <span className="block truncate text-[12.5px] font-medium">{block.address}</span>
        <span className="block truncate text-[11px] text-fg-3" title={block.detail ?? undefined}>
          {block.reason_label} · {formatDateTime(block.blocked_at, false)}
        </span>
      </span>
      <Button type="button" size="sm" variant="ghost" icon={<Undo2 size={13} />} disabled={pending} onClick={unblock}>
        {pending ? "Un momento…" : "Desbloquear"}
      </Button>
    </li>
  );
}

export function MeasurementSettingsAction({ settings }: { settings: Settings }) {
  const product = useProduct();
  const { values, defaults } = settings;

  return (
    <PanelAction<StepResult>
      label="Medición"
      icon={<Gauge size={16} />}
      title="Medición de marketing"
      description="Cómo se atribuyen las reservas y se cuentan aperturas, clics, rebotes y carritos abandonados."
      submitLabel="Guardar medición"
      action={saveMeasurement}
      initial={initial}
      testId="marketing-measurement"
      successToast="Medición guardada"
      help="/marketing/campanas"
    >
      {() => (
        <>
          <input type="hidden" name="lock_version" value={settings.lock_version} />
          <TextField
            label="Ventana de atribución (días)"
            name="attribution_days"
            type="number"
            min={1}
            max={90}
            required
            defaultValue={values.attribution_days}
            tip={<p>Una reserva cuenta para la última campaña o automatización que recibió el contacto si se crea dentro de estos días después del envío. Por defecto {defaults.attribution_days}, como pide la especificación.</p>}
          />
          <Tipped tip={<p>Seguimiento propio: un píxel para aperturas y enlaces firmados para clics, servidos por tu agencia. Con «con correo propio» se activa solo cuando envías desde el correo de tu agencia; con «siempre», también desde la cuenta de {product.name}. Con «nunca» se usan los avisos de apertura y clic del proveedor de correo, si están conectados.</p>}>
            <ChoiceGroup label="Seguimiento de aperturas y clics" name="own_tracking" options={settings.options.own_tracking} defaultValue={values.own_tracking} />
          </Tipped>
          <Tipped tip={<p>Apple Mail y los filtros de seguridad abren las imágenes y enlaces por su cuenta. Separarlas evita una apertura más alta que la real; contarlas iguala lo que muestran otros proveedores.</p>}>
            <ChoiceGroup label="Aperturas automáticas" name="automated_opens" options={settings.options.automated_opens} defaultValue={values.automated_opens} />
          </Tipped>
          <TextField
            label="Rebotes temporales antes de bloquear"
            name="soft_bounce_limit"
            type="number"
            min={1}
            max={10}
            required
            defaultValue={values.soft_bounce_limit}
            tip={<p>Un rebote definitivo o una queja bloquean la dirección de inmediato. Los temporales, como buzón lleno, la bloquean al llegar a este número seguido; una entrega correcta reinicia la cuenta. Por defecto {defaults.soft_bounce_limit}.</p>}
          />
          <TextField
            label="Carrito abandonado tras (minutos)"
            name="cart_abandoned_minutes"
            type="number"
            min={15}
            max={1440}
            required
            defaultValue={values.cart_abandoned_minutes}
            tip={<p>Un carrito con productos que sigue activo sin cambios durante estos minutos cuenta como abandonado en el embudo de recuperación. Por defecto {defaults.cart_abandoned_minutes}.</p>}
          />
          <section>
            <p className="mb-2 flex items-center gap-1.5 text-[13px] font-semibold">
              <MailX size={15} /> Direcciones bloqueadas
              <span className="font-normal text-fg-3">· {settings.blocks.length}</span>
            </p>
            {settings.blocks.length === 0 ? (
              <p className="text-[12.5px] text-fg-3">Ninguna dirección bloqueada por rebotes o quejas.</p>
            ) : (
              <ul className="max-h-64 divide-y divide-line-2 overflow-y-auto rounded-lg border border-line-2">
                {settings.blocks.map((block) => (
                  <BlockedRow key={block.id} block={block} />
                ))}
              </ul>
            )}
          </section>
          {settings.updated_at && (
            <p className="text-[12px] text-fg-3">
              Último cambio {formatDateTime(settings.updated_at, false)}
              {settings.updated_by ? ` · ${settings.updated_by}` : ""}
            </p>
          )}
        </>
      )}
    </PanelAction>
  );
}
