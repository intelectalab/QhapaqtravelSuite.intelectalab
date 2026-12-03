"use client";

import { ChevronLeft, ChevronRight, Pause, Play } from "lucide-react";
import { type ReactNode, useCallback, useEffect, useRef, useState, useSyncExternalStore } from "react";
import { cn } from "@/lib/cn";

const MOTION_QUERY = "(prefers-reduced-motion: reduce)";

function subscribeMotion(notify: () => void) {
  const query = window.matchMedia(MOTION_QUERY);
  query.addEventListener("change", notify);
  return () => query.removeEventListener("change", notify);
}

function prefersReducedMotion() {
  return window.matchMedia(MOTION_QUERY).matches;
}

export interface CarouselSlide {
  url: string;
  alt: string;
}

interface HeroCarouselProps {
  slides: CarouselSlide[];
  label: string;
  interval?: number;
  className?: string;
  thumbnails?: boolean;
  children?: ReactNode;
}

export function HeroCarousel({ slides, label, interval = 6000, className, thumbnails = false, children }: HeroCarouselProps) {
  const [index, setIndex] = useState(0);
  const [paused, setPaused] = useState(false);
  const [stopped, setStopped] = useState(false);
  const reduced = useSyncExternalStore(subscribeMotion, prefersReducedMotion, () => false);
  const touch = useRef<number | null>(null);
  const many = slides.length > 1;

  const go = useCallback((next: number) => setIndex(((next % slides.length) + slides.length) % slides.length), [slides.length]);

  useEffect(() => {
    if (!many || paused || stopped || reduced) return;
    const timer = window.setTimeout(() => go(index + 1), interval);
    return () => window.clearTimeout(timer);
  }, [many, paused, stopped, reduced, index, interval, go]);

  const stage = (
    <div
      role="region"
      aria-roledescription="carrusel"
      aria-label={`Fotos de ${label}`}
      data-testid="site-carousel"
      tabIndex={many ? 0 : undefined}
      className={cn("group relative isolate overflow-hidden bg-[#0e1120] outline-none", className)}
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
      onKeyDown={(event) => {
        if (!many) return;
        if (event.key === "ArrowRight") go(index + 1);
        if (event.key === "ArrowLeft") go(index - 1);
      }}
      onTouchStart={(event) => { touch.current = event.touches[0]?.clientX ?? null; }}
      onTouchEnd={(event) => {
        const start = touch.current;
        const end = event.changedTouches[0]?.clientX;
        touch.current = null;
        if (!many || start === null || end === undefined || Math.abs(end - start) < 40) return;
        go(index + (end < start ? 1 : -1));
      }}
    >
      {slides.map((slide, position) => (
        <div
          key={slide.url}
          role="group"
          aria-roledescription="foto"
          aria-label={`${position + 1} de ${slides.length}: ${slide.alt || label}`}
          aria-hidden={position !== index}
          className={cn("absolute inset-0 transition-opacity duration-[900ms] ease-out", position === index ? "opacity-100" : "opacity-0")}
        >
          <div role="img" aria-label={slide.alt || label} data-testid="site-photo" className={cn("absolute inset-0 bg-cover bg-center", position === index && !reduced && "animate-[carousel-drift_9s_ease-out_forwards]")} style={{ backgroundImage: `url(${JSON.stringify(slide.url)})` }} />
        </div>
      ))}

      {children}

      {many && (
        <>
          <button type="button" aria-label="Foto anterior" onClick={() => go(index - 1)} className="absolute left-3 top-1/2 z-10 grid h-11 w-11 -translate-y-1/2 place-items-center rounded-full bg-black/30 text-white opacity-0 backdrop-blur transition hover:bg-black/50 focus-visible:opacity-100 group-hover:opacity-100 max-sm:opacity-100 sm:left-5">
            <ChevronLeft size={22} />
          </button>
          <button type="button" aria-label="Foto siguiente" onClick={() => go(index + 1)} className="absolute right-3 top-1/2 z-10 grid h-11 w-11 -translate-y-1/2 place-items-center rounded-full bg-black/30 text-white opacity-0 backdrop-blur transition hover:bg-black/50 focus-visible:opacity-100 group-hover:opacity-100 max-sm:opacity-100 sm:right-5">
            <ChevronRight size={22} />
          </button>
        </>
      )}

      <div className="absolute right-4 top-4 z-10 flex items-center gap-2 sm:right-6">
        {slides[index]?.alt && <span className="hidden max-w-[320px] truncate rounded-full bg-black/35 px-3 py-1 text-[12px] font-medium text-white/90 backdrop-blur sm:inline">{slides[index].alt}</span>}
        {many && (
          <span className="flex items-center gap-1.5 rounded-full bg-black/35 px-2 py-1 backdrop-blur">
            {thumbnails && <span className="px-1 text-[11.5px] font-semibold tabular-nums text-white/90">{index + 1} / {slides.length}</span>}
            {!thumbnails && slides.map((slide, position) => (
              <button key={slide.url} type="button" aria-label={`Ver foto ${position + 1}`} aria-current={position === index} onClick={() => go(position)} className={cn("h-1.5 rounded-full transition-all", position === index ? "w-5 bg-white" : "w-1.5 bg-white/50 hover:bg-white/80")} />
            ))}
            {!reduced && (
              <button type="button" aria-label={stopped ? "Reanudar el carrusel" : "Pausar el carrusel"} onClick={() => setStopped(!stopped)} className="ml-1 grid h-5 w-5 place-items-center rounded-full text-white/80 hover:text-white">
                {stopped ? <Play size={11} className="fill-current" /> : <Pause size={11} className="fill-current" />}
              </button>
            )}
          </span>
        )}
      </div>
    </div>
  );

  if (!thumbnails || !many) return stage;

  return (
    <div className="space-y-3">
      {stage}
      <div role="tablist" aria-label={`Miniaturas de ${label}`} data-testid="site-carousel-thumbs" className="flex gap-2.5 overflow-x-auto pb-1 [scrollbar-width:thin]">
        {slides.map((slide, position) => (
          <button
            key={slide.url}
            type="button"
            role="tab"
            aria-selected={position === index}
            aria-label={`Ver foto ${position + 1}: ${slide.alt || label}`}
            onClick={() => go(position)}
            className={cn(
              "relative h-[64px] w-[96px] flex-none overflow-hidden rounded-xl border-2 bg-surface-2 transition duration-200 hover:-translate-y-0.5 sm:h-[72px] sm:w-[112px]",
              position === index ? "border-t1 shadow-card" : "border-transparent opacity-70 hover:opacity-100",
            )}
          >
            <span aria-hidden className="absolute inset-0 bg-cover bg-center" style={{ backgroundImage: `url(${JSON.stringify(slide.url)})` }} />
          </button>
        ))}
      </div>
    </div>
  );
}
