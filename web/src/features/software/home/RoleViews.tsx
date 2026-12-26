"use client";

import * as Tabs from "@radix-ui/react-tabs";
import { cn } from "@/lib/cn";

type Tone = "ok" | "bad" | "plain";

interface Row {
  title: string;
  detail: string;
  mark: string;
  tone?: Tone;
}

interface RoleView {
  id: string;
  menu: [label: string, count?: number][];
  list: { title: string; rows: Row[] };
  focus: { title: string; text: string; facts: [string, string][]; actions: [string, string] };
}

const VIEWS: RoleView[] = [
  {
    id: "ventas",
    menu: [["Hoy"], ["Consultas", 3], ["Cotizaciones"], ["Reservas"], ["Clientes"]],
    list: {
      title: "Por responder",
      rows: [
        { title: "Familia Torres", detail: "Paracas, 4 personas", mark: "hace 2 h", tone: "bad" },
        { title: "Colegio San Martín", detail: "Lunahuaná, 38 personas", mark: "hace 1 h" },
        { title: "Jorge Medina", detail: "Huaraz, 2 personas", mark: "hace 40 min" },
      ],
    },
    focus: { title: "Familia Torres", text: "Hola, ¿cuánto sale Paracas para este sábado? Somos 4", facts: [["Sábado", "Quedan 2 asientos"], ["Domingo", "Quedan 11 asientos"]], actions: ["Cotizar domingo", "Registrar llamada"] },
  },
  {
    id: "operaciones",
    menu: [["Hoy"], ["Salidas"], ["Guías y movilidad", 1], ["Vouchers"], ["Incidencias"]],
    list: {
      title: "Salen mañana",
      rows: [
        { title: "04:30, Paracas", detail: "Raúl Huamán, bus de 30", mark: "Faltan 2 DNI", tone: "bad" },
        { title: "09:00, City tour Lima", detail: "Carla Núñez, van", mark: "Lista", tone: "ok" },
        { title: "15:00, Traslado al aeropuerto", detail: "Sin conductor", mark: "Asignar", tone: "bad" },
      ],
    },
    focus: { title: "Full day Paracas", text: "28 pasajeros en dos puntos de recojo.", facts: [["04:30, Plaza Norte", "12 pasajeros"], ["05:00, Óvalo Higuereta", "16 pasajeros"]], actions: ["Ver lista", "Pedir DNI"] },
  },
  {
    id: "finanzas",
    menu: [["Hoy"], ["Cobros", 1], ["Pagos"], ["Proveedores"], ["Caja y bancos"]],
    list: {
      title: "Movimientos de hoy",
      rows: [
        { title: "Rosa Quispe", detail: "Adelanto por Yape", mark: "S/ 240" },
        { title: "Jorge Medina", detail: "Transferencia, validada", mark: "S/ 480", tone: "ok" },
        { title: "Transportes del Sur", detail: "Bus a Paracas, vence hoy", mark: "− S/ 900", tone: "bad" },
      ],
    },
    focus: { title: "Yape de Rosa Quispe", text: "Falta validar que el dinero llegó a la cuenta.", facts: [["Reserva", "S/ 480"], ["Saldo después del adelanto", "S/ 240"]], actions: ["Validar pago", "Ver reserva"] },
  },
  {
    id: "gerencia",
    menu: [["Hoy", 2], ["Ventas"], ["Salidas"], ["Dinero"], ["Reportes"]],
    list: {
      title: "Esperan tu decisión",
      rows: [
        { title: "Descuento de 8 %", detail: "Colegio San Martín, pide Lucía", mark: "Aprobar" },
        { title: "Oxapampa, miércoles", detail: "12 de 15 pasajeros mínimos", mark: "Confirmar", tone: "bad" },
        { title: "Huaraz, martes", detail: "22 de 25 pasajeros", mark: "Lista", tone: "ok" },
      ],
    },
    focus: { title: "Este mes", text: "Lo que tu agencia vendió y lo que falta cobrar.", facts: [["Vendido", "S/ 46 200"], ["Por cobrar antes del viaje", "S/ 7 200"]], actions: ["Ver reporte", "Ver saldos"] },
  },
];

const TONE: Record<Tone, string> = { ok: "text-ok font-semibold", bad: "text-bad font-semibold", plain: "text-fg-2" };

function Screen({ view }: { view: RoleView }) {
  return (
    <div className="grid overflow-hidden rounded-[6px] border border-line bg-surface md:grid-cols-[190px_minmax(0,1fr)] lg:grid-cols-[200px_minmax(0,1.05fr)_minmax(0,1fr)]">
      <ul className="flex gap-1 overflow-x-auto bg-[#023577] p-3 text-[15px] text-white/80 md:row-span-2 md:block md:py-5 lg:row-span-1">
        {view.menu.map(([label, count], index) => (
          <li key={label} className={cn("flex flex-none items-center justify-between gap-3 whitespace-nowrap px-3 py-2", index === 0 && "bg-white/10 font-semibold text-white shadow-[inset_0_-2px_0_#FE7502] md:shadow-[inset_2px_0_0_#FE7502]")}>
            {label}
            {count && <span className="min-w-5 rounded-full bg-[#FE7502] px-1.5 text-center text-[13px] font-semibold leading-5 text-[#1d1100]">{count}</span>}
          </li>
        ))}
      </ul>
      <div className="p-5 sm:p-6">
        <p className="text-[16px] font-semibold text-title">{view.list.title}</p>
        <ul className="mt-3">
          {view.list.rows.map((row, index) => (
            <li key={row.title} className={cn("flex items-start justify-between gap-4 border-t border-line px-3 py-2.5 text-[15px]", index === 0 && "bg-bg")}>
              <span>
                <b className="block font-semibold text-fg">{row.title}</b>
                <span className="text-fg-2">{row.detail}</span>
              </span>
              <span className={cn("whitespace-nowrap", TONE[row.tone ?? "plain"])}>{row.mark}</span>
            </li>
          ))}
        </ul>
      </div>
      <div className="flex flex-col border-t border-line p-5 sm:p-6 md:col-start-2 lg:col-start-3 lg:border-l lg:border-t-0">
        <p className="text-[16px] font-semibold text-title">{view.focus.title}</p>
        <p className="mt-1 text-[15px] leading-[1.5] text-fg-2">{view.focus.text}</p>
        <dl className="mt-4 text-[15px]">
          {view.focus.facts.map(([label, value]) => (
            <div key={label} className="flex justify-between gap-4 border-t border-line py-2.5">
              <dt className="text-fg-2">{label}</dt>
              <dd className="whitespace-nowrap font-semibold text-fg">{value}</dd>
            </div>
          ))}
        </dl>
        <p aria-hidden className="mt-auto flex flex-wrap gap-2 pt-4 text-[14px] font-semibold">
          <span className="rounded-[4px] bg-[#0C6F68] px-3.5 py-2 text-white">{view.focus.actions[0]}</span>
          <span className="rounded-[4px] border border-line px-3.5 py-2 text-fg">{view.focus.actions[1]}</span>
        </p>
      </div>
    </div>
  );
}

export interface RoleText {
  id: string;
  role: string;
  note: string;
}

export function RoleViews({ roles, closing }: { roles: RoleText[]; closing: string }) {
  return (
    <Tabs.Root defaultValue={VIEWS[0].id}>
      <Tabs.List aria-label="Vista según el rol" className="flex gap-x-6 overflow-x-auto border-b border-line sm:gap-x-8">
        {roles.map((role) => (
          <Tabs.Trigger key={role.id} value={role.id} className="min-h-11 flex-none whitespace-nowrap border-b-2 border-transparent text-[16px] text-fg-2 transition-colors hover:text-fg data-[state=active]:border-t1 data-[state=active]:font-semibold data-[state=active]:text-title">
            {role.role}
          </Tabs.Trigger>
        ))}
      </Tabs.List>
      {VIEWS.map((view) => (
        <Tabs.Content key={view.id} value={view.id} className="pt-6 outline-offset-4">
          <Screen view={view} />
          <p className="mt-4 text-[15px] text-fg-2">{roles.find((role) => role.id === view.id)?.note} {closing}</p>
        </Tabs.Content>
      ))}
    </Tabs.Root>
  );
}
