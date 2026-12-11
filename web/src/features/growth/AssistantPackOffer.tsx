"use client";

import { MessageSquarePlus } from "lucide-react";
import { buyAssistantPack, type PackPurchaseState } from "@/app/(backoffice)/asistente/actions";
import { PanelAction } from "@/components/ui/PanelAction";
import { formatMoney, formatNumber } from "@/lib/format";
import type { AiUsage } from "@/lib/growth";

const initial: PackPurchaseState = { message: null, done: false };

export function AssistantPackOffer({ usage }: { usage: AiUsage }) {
  const offer = usage.pack_offer;
  if (!usage.exhausted || !offer) return null;
  return (
    <div data-testid="assistant-pack-offer" className="mb-5 flex flex-wrap items-center gap-3 rounded-card border border-accent/30 bg-accent/[0.06] px-4 py-3.5 text-[13.5px]">
      <MessageSquarePlus size={18} className="flex-none text-accent" />
      <p className="min-w-0 flex-1">
        <b className="font-semibold">Se acabó el cupo de pedidos de este mes.</b>{" "}
        <span className="text-fg-2">
          Puedes esperar al 1 del mes siguiente o sumar {formatNumber(offer.requests)} pedidos por {formatMoney(offer.price, offer.currency)} + IGV, válidos este mes.
        </span>
      </p>
      <PanelAction<PackPurchaseState>
        label="Comprar paquete"
        icon={<MessageSquarePlus size={15} />}
        variant="primary"
        size="sm"
        formId="assistant-pack-buy"
        title="Paquete extra de pedidos"
        description={`${formatNumber(offer.requests)} pedidos más del asistente para este mes por ${formatMoney(offer.price, offer.currency)} + IGV. Se suma a la próxima factura de tu suscripción.`}
        submitLabel="Comprar"
        action={buyAssistantPack}
        initial={initial}
        testId="assistant-pack-buy"
      >
        {() => <p className="rounded-xl bg-surface-2 px-3.5 py-3 text-[13px] text-fg-2">Lo compra quien administra la suscripción de la agencia. La compra queda en la auditoría y en el detalle de tu plan.</p>}
      </PanelAction>
    </div>
  );
}
