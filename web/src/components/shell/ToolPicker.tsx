"use client";

import { Check, Lock, Plus, Search } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { Button } from "@/components/ui/Button";
import { SidePanel } from "@/components/ui/SidePanel";
import { HOME_HREF, type NavGroup } from "@/config/navigation";
import { cn } from "@/lib/cn";
import { useWorkspace } from "./Workspace";

const plain = (value: string) => value.normalize("NFD").replace(/\p{Diacritic}/gu, "").toLowerCase();

interface ToolPickerProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  groups: NavGroup[];
  shown: string[];
  changed: boolean;
  onToggle: (href: string, shown: boolean) => void;
  onReset: () => void;
  onFull: () => void;
  onNavigate?: () => void;
}

export function ToolPicker({ open, onOpenChange, groups, shown, changed, onToggle, onReset, onFull, onNavigate }: ToolPickerProps) {
  const { lockedFor, upcomingFor } = useWorkspace();
  const [query, setQuery] = useState("");
  const text = plain(query.trim());
  const visible = groups
    .map((group) => ({ ...group, screens: group.screens.filter((screen) => screen.href !== HOME_HREF && (text === "" || plain(`${screen.label} ${screen.also ?? ""} ${group.label}`).includes(text))) }))
    .filter((group) => group.screens.length > 0);

  return (
    <SidePanel
      open={open}
      onOpenChange={onOpenChange}
      size="medium"
      title="Más herramientas"
      description="Abre la que necesites o agrégala a tu menú con «+». Solo cambia lo que ves tú y te sigue en cualquier equipo."
      subheader={
        <label className="flex h-11 items-center gap-2.5 rounded-control border border-line bg-surface px-3.5 focus-within:border-accent">
          <Search size={17} className="flex-none text-fg-3" />
          <span className="sr-only">Buscar una herramienta</span>
          <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Buscar: vouchers, comisiones, blog…" className="h-full min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-fg-3" />
        </label>
      }
      footer={
        <>
          <Button variant="ghost" onClick={onFull} data-testid="menu-full">
            Ver el menú completo
          </Button>
          <Button variant="secondary" onClick={onReset} disabled={!changed} data-testid="menu-reset">
            Volver a lo recomendado
          </Button>
        </>
      }
    >
      {visible.length === 0 && <p className="py-10 text-center text-[14px] text-fg-3">No hay herramientas con ese nombre.</p>}
      {visible.map((group) => (
        <section key={group.id} className="mb-6 last:mb-0">
          <h3 className="border-b border-line pb-2 text-[14px] font-semibold text-title">{group.label}</h3>
          <ul>
            {group.screens.map((screen) => {
              const inMenu = shown.includes(screen.href);
              const locked = lockedFor(screen.href);
              const upcoming = upcomingFor(screen.href);
              return (
                <li key={screen.href} className="flex items-center gap-2 border-b border-line-2">
                  <Link
                    href={screen.href}
                    onClick={() => {
                      onOpenChange(false);
                      onNavigate?.();
                    }}
                    className="flex min-h-12 min-w-0 flex-1 items-center gap-3 text-[14px] font-medium text-fg hover:text-accent"
                  >
                    <screen.icon size={17} className="flex-none text-fg-3" />
                    <span className="min-w-0">
                      {screen.label}
                      {(locked || upcoming) && <span className="block text-[12.5px] font-normal text-fg-3">{locked ? "No incluida en tu plan" : "Próximamente"}</span>}
                    </span>
                  </Link>
                  {locked ? (
                    <Lock size={15} aria-hidden className="mx-3 flex-none text-fg-3" />
                  ) : (
                    <button
                      type="button"
                      aria-pressed={inMenu}
                      aria-label={inMenu ? `Quitar ${screen.label} de mi menú` : `Agregar ${screen.label} a mi menú`}
                      data-testid={`menu-toggle:${screen.href.slice(1).replaceAll("/", "-")}`}
                      onClick={() => onToggle(screen.href, inMenu)}
                      className={cn("inline-flex h-9 flex-none items-center gap-1.5 rounded-[8px] px-3 text-[13px] font-semibold transition", inMenu ? "text-ok hover:bg-surface-2" : "text-accent hover:bg-surface-2")}
                    >
                      {inMenu ? <Check size={15} strokeWidth={2.5} /> : <Plus size={15} strokeWidth={2.5} />}
                      {inMenu ? "En tu menú" : "Agregar"}
                    </button>
                  )}
                </li>
              );
            })}
          </ul>
        </section>
      ))}
    </SidePanel>
  );
}
