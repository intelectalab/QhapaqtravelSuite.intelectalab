import { ArrowRight, ChevronDown, TriangleAlert } from "lucide-react";
import Link from "next/link";
import type { ReactNode } from "react";
import { Card } from "@/components/ui/Card";
import { formatMoney } from "@/lib/format";
import { cn } from "@/lib/cn";
import type { ProcessMapData } from "@/lib/reports";

interface StepText {
  name: string;
  what: string;
  who: string;
  roles: string[];
  open: string;
}

const STEPS: Record<string, StepText> = {
  lead: { name: "Llega una consulta", what: "Alguien pregunta por WhatsApp, la web o por teléfono. Se anota quién es, a dónde quiere ir y qué asesor lo atiende.", who: "Ventas", roles: ["sales"], open: "Ver consultas" },
  opportunity: { name: "Se vuelve una venta posible", what: "El cliente muestra interés real. Se registra cuánto podría comprar y cuándo decidiría.", who: "Ventas", roles: ["sales", "manager"], open: "Ver oportunidades" },
  quote: { name: "Se envía la cotización", what: "El cliente recibe un enlace con precio, itinerario y condiciones. Si el descuento es alto, gerencia lo aprueba antes.", who: "Ventas y Gerencia", roles: ["sales", "manager"], open: "Ver cotizaciones" },
  reservation: { name: "Se confirma la reserva", what: "El cliente acepta y los cupos quedan separados. Aquí se completan los datos de cada pasajero.", who: "Ventas y Operaciones", roles: ["sales", "operations", "manager"], open: "Ver reservas" },
  operation: { name: "Se prepara y sale el viaje", what: "Se confirma con los proveedores, se asigna guía y movilidad, y se entregan los vouchers.", who: "Operaciones", roles: ["operations"], open: "Ver órdenes" },
  collection: { name: "Se cobra y se cierra", what: "Se registran los pagos del cliente, se paga a los proveedores y se ve cuánto ganó la agencia.", who: "Finanzas y Contabilidad", roles: ["finance", "accounting"], open: "Ver cobros" },
};

export function ProcessGuide({ data, role, can }: { data: ProcessMapData; role: string; can: (href: string) => boolean }) {
  return (
    <Card padded={false} className="mb-5 overflow-hidden">
      <ol data-testid="process-guide">
        {data.stages.map((stage, index) => {
          const text = STEPS[stage.id];
          const mine = text?.roles.includes(role) ?? false;
          return (
            <li key={stage.id} className="relative grid gap-x-6 gap-y-4 border-t border-line-2 px-5 py-5 first:border-t-0 md:grid-cols-[36px_minmax(0,1fr)_250px] md:px-6">
              {index < data.stages.length - 1 && <span aria-hidden className="absolute bottom-0 left-[41px] top-[60px] hidden w-0.5 translate-y-5 bg-line md:block" />}
              <span className={cn("relative z-10 grid h-9 w-9 place-items-center rounded-full text-[15px] font-bold", mine ? "bg-brand text-brand-fg" : "bg-t1 text-white dark:text-[#0b1020]")}>{index + 1}</span>
              <div>
                <h2 className="text-[17px] font-semibold leading-snug text-title">{text?.name ?? stage.title}</h2>
                <p className="mt-1 max-w-[62ch] text-[14.5px] leading-relaxed text-fg-2">{text?.what ?? stage.description}</p>
                <p className="mt-2 text-[13px] text-fg-3">
                  A cargo de <b className="font-semibold text-fg-2">{text?.who ?? "tu equipo"}</b>
                  {mine && <span className="ml-2 font-semibold text-accent">Te toca a ti</span>}
                </p>
              </div>
              <div className="md:border-l md:border-line-2 md:pl-6">
                <p className="text-[13px] text-fg-3">Ahora mismo</p>
                <p className="text-[15px] text-fg">
                  <b className="text-[22px] font-bold tracking-tight">{stage.value}</b> {stage.value_label}
                </p>
                {stage.amount !== undefined && <p className="text-[13px] text-fg-2">{formatMoney(stage.amount)} por cobrar</p>}
                {stage.alert && (
                  <p className="mt-1 flex items-start gap-1.5 text-[13px] font-medium text-warn">
                    <TriangleAlert size={14} className="mt-0.5 flex-none" />
                    {stage.alert}
                  </p>
                )}
                {can(stage.href) && (
                  <Link href={stage.href} className="mt-2 inline-flex items-center gap-1.5 text-[13.5px] font-semibold text-accent hover:underline">
                    {text?.open ?? "Abrir"}
                    <ArrowRight size={14} />
                  </Link>
                )}
              </div>
            </li>
          );
        })}
      </ol>
    </Card>
  );
}

export function GuideSection({ title, about, children }: { title: string; about: string; children: ReactNode }) {
  return (
    <details className="group mb-3 rounded-card border border-line bg-surface">
      <summary className="flex cursor-pointer list-none items-center gap-4 px-5 py-4 [&::-webkit-details-marker]:hidden">
        <span className="min-w-0 flex-1">
          <b className="block text-[15px] font-semibold text-title">{title}</b>
          <span className="block text-[13.5px] text-fg-3">{about}</span>
        </span>
        <ChevronDown size={18} className="flex-none text-fg-3 transition-transform group-open:rotate-180" />
      </summary>
      <div className="px-4 pb-4">{children}</div>
    </details>
  );
}
