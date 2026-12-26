"use client";

import { ArrowRight, CalendarCheck, ChevronLeft, ChevronRight, FileText, MessageCircle, Pause, Play, PlayCircle, Receipt, Route, X, type LucideIcon } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useCallback, useEffect, useRef, useState } from "react";
import { Button } from "@/components/ui/Button";
import { cn } from "@/lib/cn";
import { contactHref } from "@/lib/software";
import { type Tone, toneStyle } from "@/lib/tone";

const OPEN_EVENT = "kipu:demo";
const STEP_MS = 30_000;

export interface TourText {
  id: string;
  label: string;
  title: string;
  text: string;
}

interface TourScene {
  id: string;
  icon: LucideIcon;
  tone: Tone;
  rows: { label: string; value: string; state?: "ok" | "warn" }[];
  highlight: { label: string; value: string };
}

const SCENES: TourScene[] = [
  {
    id: "captar",
    icon: MessageCircle,
    tone: "t1",
    rows: [
      { label: "Rosa Q. · Full day Paracas · 4 personas", value: "Nueva", state: "warn" },
      { label: "Jorge M. · Huaraz 3D/2N · 2 personas", value: "Calificada", state: "ok" },
      { label: "Familia T. · Oxapampa 4D/3N", value: "Cotizada", state: "ok" },
    ],
    highlight: { label: "Tiempo de primera respuesta", value: "12 min" },
  },
  {
    id: "cotizar",
    icon: FileText,
    tone: "t1",
    rows: [
      { label: "Bus ida y vuelta", value: "S/ 140" },
      { label: "Guía y entradas", value: "S/ 75" },
      { label: "Hotel en Huaraz, 2 noches", value: "S/ 160" },
    ],
    highlight: { label: "Precio por pasajero · margen 25 %", value: "S/ 500" },
  },
  {
    id: "operar",
    icon: Route,
    tone: "t4",
    rows: [
      { label: "Recojo 04:30 · Plaza Norte", value: "Guía asignado", state: "ok" },
      { label: "Recojo 05:00 · Óvalo Higuereta", value: "16 pasajeros", state: "ok" },
      { label: "Lancha a Islas Ballestas", value: "Por emitir", state: "warn" },
    ],
    highlight: { label: "Pasajeros de hoy", value: "28" },
  },
  {
    id: "cobrar",
    icon: Receipt,
    tone: "t2",
    rows: [
      { label: "Adelanto 50 % · Yape", value: "Pagado", state: "ok" },
      { label: "Saldo de Rosa Q.", value: "Vence el viernes", state: "warn" },
      { label: "Aviso de saldo al cliente", value: "Programado" },
    ],
    highlight: { label: "Cobrado este mes", value: "S/ 46 200" },
  },
];

export function openDemoTour() {
  window.dispatchEvent(new Event(OPEN_EVENT));
}

export function DemoTourButton({ className, label = "Ver recorrido de 2 min", tone = "light" }: { className?: string; label?: string; tone?: "light" | "dark" }) {
  return (
    <button type="button" onClick={openDemoTour} className={cn("group inline-flex h-12 items-center gap-2 rounded-[6px] px-4 text-[15px] font-semibold transition", tone === "dark" ? "text-white/85 hover:bg-white/10 hover:text-white" : "text-fg-2 hover:bg-surface-2 hover:text-fg", className)}>
      <PlayCircle size={18} />
      {label}
    </button>
  );
}

function StepMock({ step }: { step: TourScene }) {
  return (
    <div style={toneStyle(step.tone)} className="rounded-[6px] border border-line bg-surface p-4">
      <ul className="grid gap-1.5">
        {step.rows.map((row, index) => (
          <li key={row.label} style={{ animationDelay: `${120 + index * 110}ms` }} className="flex items-center justify-between gap-3 rounded-[6px] px-2.5 py-2 text-[15px] transition hover:bg-surface-2">
            <span className="min-w-0 truncate text-fg-2">{row.label}</span>
            <span className={cn("flex-none font-semibold", row.state === "ok" ? "text-ok" : row.state === "warn" ? "text-warn" : "font-mono text-fg")}>{row.value}</span>
          </li>
        ))}
      </ul>
      <div className="mt-3 flex items-end justify-between gap-3 rounded-[6px] bg-[color-mix(in_srgb,var(--tint)_12%,var(--surface))] px-4 py-3">
        <span className="text-[14px] text-fg-2">{step.highlight.label}</span>
        <b className="font-mono text-[22px] tracking-tight text-[var(--tint)]">{step.highlight.value}</b>
      </div>
    </div>
  );
}

interface TourPosition {
  index: number;
  elapsed: number;
  finished: boolean;
}

const START: TourPosition = { index: 0, elapsed: 0, finished: false };

function advance(position: TourPosition, step: number): TourPosition {
  if (position.finished) return position;
  const elapsed = position.elapsed + step;
  if (elapsed < STEP_MS) return { ...position, elapsed };
  return position.index < SCENES.length - 1 ? { index: position.index + 1, elapsed: 0, finished: false } : { ...position, elapsed: STEP_MS, finished: true };
}

export function DemoTour({ texts }: { texts: TourText[] }) {
  const steps = SCENES.map((scene, position) => ({ ...scene, ...texts[position] }));
  const [manual, setManual] = useState(false);
  const [dismissed, setDismissed] = useState(false);
  const [position, setPosition] = useState<TourPosition>(START);
  const [held, setHeld] = useState(false);
  const lastFocus = useRef<HTMLElement | null>(null);
  const closeButton = useRef<HTMLButtonElement>(null);
  const params = useSearchParams();
  const pathname = usePathname();
  const router = useRouter();
  const open = manual || (params.get("demo") === "1" && !dismissed);
  const { index, elapsed } = position;
  const paused = held || position.finished;

  const start = useCallback(() => {
    lastFocus.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    setPosition(START);
    setHeld(false);
    setManual(true);
  }, []);

  const close = useCallback(() => {
    setManual(false);
    setDismissed(true);
    lastFocus.current?.focus();
    if (params.get("demo") === "1") router.replace(pathname, { scroll: false });
  }, [params, pathname, router]);

  const go = useCallback((next: number) => {
    setPosition({ index: Math.max(0, Math.min(SCENES.length - 1, next)), elapsed: 0, finished: false });
  }, []);

  const setPaused = useCallback((update: (value: boolean) => boolean) => {
    if (position.finished) {
      setPosition(START);
      setHeld(false);
      return;
    }
    setHeld(update);
  }, [position.finished]);

  useEffect(() => {
    window.addEventListener(OPEN_EVENT, start);
    return () => window.removeEventListener(OPEN_EVENT, start);
  }, [start]);

  useEffect(() => {
    if (!open || paused) return;
    const tick = window.setInterval(() => setPosition((current) => advance(current, 250)), 250);
    return () => window.clearInterval(tick);
  }, [open, paused]);

  useEffect(() => {
    if (open) closeButton.current?.focus();
  }, [open]);

  useEffect(() => {
    if (!open) return;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") close();
      if (event.key === "ArrowRight") go(index + 1);
      if (event.key === "ArrowLeft") go(index - 1);
      if (event.key === " ") {
        event.preventDefault();
        setPaused((value) => !value);
      }
    };
    document.addEventListener("keydown", onKey);
    return () => document.removeEventListener("keydown", onKey);
  }, [open, index, close, go, setPaused]);

  if (!open) return null;
  const step = steps[index] ?? steps[0]!;
  const last = index === SCENES.length - 1;
  const remaining = Math.ceil(((SCENES.length - index) * STEP_MS - elapsed) / 1000);

  return (
    <div className="fixed inset-0 z-[60] grid place-items-center bg-[rgb(14_17_32/0.6)] p-4 backdrop-blur-sm animate-[fade-in_240ms_ease-out_backwards]" onMouseDown={(event) => event.target === event.currentTarget && close()}>
      <div role="dialog" aria-modal aria-labelledby="demo-title" className="relative isolate w-[min(880px,100%)] overflow-hidden rounded-[6px] border border-line bg-bg shadow-[0_40px_100px_-40px_rgb(14_17_32/0.7)]">
        <div className="flex items-center gap-2 px-5 pt-5 sm:px-7">
          {steps.map((item, position) => (
            <button key={item.id} type="button" onClick={() => go(position)} aria-label={`Paso ${position + 1}: ${item.label}`} className="group h-6 flex-1">
              <span className="block h-1.5 overflow-hidden rounded-full bg-[color-mix(in_srgb,var(--fg-3)_22%,transparent)] transition group-hover:h-2">
                <span className="brand-line block h-full origin-left rounded-full" style={{ transform: `scaleX(${position < index ? 1 : position === index ? elapsed / STEP_MS : 0})` }} />
              </span>
            </button>
          ))}
          <button ref={closeButton} type="button" onClick={close} aria-label="Cerrar recorrido" className="ml-2 grid h-9 w-9 flex-none place-items-center rounded-full text-fg-3 transition hover:bg-surface-2 hover:text-fg">
            <X size={18} />
          </button>
        </div>
        <div key={step.id} className="grid gap-8 px-5 pb-6 pt-4 sm:px-7 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] md:items-center">
          <div style={toneStyle(step.tone)}>
            <p className="text-[15px] font-semibold text-accent">
              Paso {index + 1} de {SCENES.length}: {step.label.toLowerCase()}
            </p>
            <h2 id="demo-title" className="mt-2 text-[24px] leading-[1.25] text-title sm:text-[28px]">
              {step.title}
            </h2>
            <p className="mt-3 text-[16px] leading-relaxed text-fg-2">
              {step.text}
            </p>
          </div>
          <StepMock step={step} />
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-5 py-4 sm:px-7">
          <div className="flex items-center gap-1">
            <button type="button" onClick={() => go(index - 1)} disabled={index === 0} aria-label="Paso anterior" className="grid h-10 w-10 place-items-center rounded-full text-fg-2 transition hover:bg-surface-2 hover:text-fg disabled:opacity-40">
              <ChevronLeft size={18} />
            </button>
            <button type="button" onClick={() => setPaused((value) => !value)} aria-label={paused ? "Continuar" : "Pausar"} className="grid h-10 w-10 place-items-center rounded-full text-fg-2 transition hover:bg-surface-2 hover:text-fg">
              {paused ? <Play size={17} /> : <Pause size={17} />}
            </button>
            <button type="button" onClick={() => go(index + 1)} disabled={last} aria-label="Paso siguiente" className="grid h-10 w-10 place-items-center rounded-full text-fg-2 transition hover:bg-surface-2 hover:text-fg disabled:opacity-40">
              <ChevronRight size={18} />
            </button>
            <span className="ml-2 font-mono text-[14px] text-fg-3">{Math.floor(remaining / 60)}:{String(remaining % 60).padStart(2, "0")}</span>
          </div>
          <div className="flex flex-wrap gap-2">
            <Link href={contactHref("demo")} onClick={close} className="inline-flex h-10 items-center gap-1.5 rounded-[6px] px-3.5 text-[15px] font-semibold text-fg-2 transition hover:bg-surface-2 hover:text-fg">
              <CalendarCheck size={16} />
              Agendar demo con una persona
            </Link>
            <Button href="/software/suscribirse?ciclo=prueba" variant="primary" icon={<ArrowRight size={16} />}>
              Probar gratis
            </Button>
          </div>
        </div>
      </div>
    </div>
  );
}
