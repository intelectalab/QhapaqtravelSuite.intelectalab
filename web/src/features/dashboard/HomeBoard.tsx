"use client";

import { ArrowDown, ArrowUp, Plus, X } from "lucide-react";
import { useState, type ReactNode } from "react";
import { useHomeBoard } from "@/components/shell/Preferences";
import { Button } from "@/components/ui/Button";
import { SidePanel } from "@/components/ui/SidePanel";
import { cn } from "@/lib/cn";
import { boardOrder, moveBlock } from "@/lib/homeBoard";

export interface HomeBlock {
  id: string;
  title: string;
  about: string;
  wide?: boolean;
  extra?: boolean;
  node: ReactNode;
}

const ICON_BUTTON = "grid h-9 w-9 flex-none place-items-center rounded-[8px] text-fg-2 transition hover:bg-surface-2 hover:text-fg disabled:opacity-30";

export function HomeBoard({ panel, blocks }: { panel: string; blocks: HomeBlock[] }) {
  const [saved, save] = useHomeBoard(panel);
  const [open, setOpen] = useState(false);
  const order = boardOrder(blocks.map((block) => ({ id: block.id, shown: !block.extra })), saved);
  const shown = order.flatMap((id) => blocks.find((block) => block.id === id) ?? []);
  const rest = blocks.filter((block) => !order.includes(block.id));

  return (
    <section aria-label="Tu información">
      <div className="mb-3 mt-6 flex items-center justify-between gap-3">
        <h2 className="text-[16px] font-semibold text-title">Tu información</h2>
        <Button variant="secondary" icon={<Plus size={16} />} onClick={() => setOpen(true)} data-testid="home-configure">
          Agregar u ordenar
        </Button>
      </div>
      {shown.length === 0 && <p className="rounded-card border border-dashed border-line px-5 py-10 text-center text-[14px] text-fg-3">Elige con «Agregar u ordenar» lo que quieres ver aquí.</p>}
      <div className="grid grid-flow-row-dense grid-cols-1 items-start gap-4 lg:grid-cols-2">
        {shown.map((block) => (
          <div key={block.id} data-testid={`home-block:${block.id}`} className={cn("min-w-0", block.wide && "lg:col-span-2")}>
            {block.node}
          </div>
        ))}
      </div>

      <SidePanel
        open={open}
        onOpenChange={setOpen}
        title="Ordena tu inicio"
        description="Elige qué ver y en qué orden. Solo cambia tu pantalla y te sigue en cualquier equipo."
        footer={
          <>
            <Button variant="ghost" disabled={saved === null} onClick={() => save(null)}>
              Volver a lo recomendado
            </Button>
            <Button variant="primary" onClick={() => setOpen(false)}>
              Listo
            </Button>
          </>
        }
      >
        <h3 className="border-b border-line pb-2 text-[14px] font-semibold text-title">En tu inicio</h3>
        <ul className="mb-7">
          {shown.map((block, index) => (
            <li key={block.id} className="flex items-center gap-1 border-b border-line-2 py-2">
              <span className="min-w-0 flex-1 text-[14px] font-medium">{block.title}</span>
              <button type="button" className={ICON_BUTTON} disabled={index === 0} onClick={() => save(moveBlock(order, block.id, -1))} aria-label={`Subir ${block.title}`}>
                <ArrowUp size={16} />
              </button>
              <button type="button" className={ICON_BUTTON} disabled={index === shown.length - 1} onClick={() => save(moveBlock(order, block.id, 1))} aria-label={`Bajar ${block.title}`}>
                <ArrowDown size={16} />
              </button>
              <button type="button" className={ICON_BUTTON} onClick={() => save(order.filter((id) => id !== block.id))} aria-label={`Quitar ${block.title}`}>
                <X size={16} />
              </button>
            </li>
          ))}
        </ul>
        {rest.length > 0 && (
          <>
            <h3 className="border-b border-line pb-2 text-[14px] font-semibold text-title">Puedes agregar</h3>
            <ul>
              {rest.map((block) => (
                <li key={block.id} className="flex items-center gap-3 border-b border-line-2 py-2.5">
                  <span className="min-w-0 flex-1">
                    <span className="block text-[14px] font-medium">{block.title}</span>
                    <span className="block text-[13px] text-fg-3">{block.about}</span>
                  </span>
                  <Button variant="secondary" size="sm" icon={<Plus size={14} />} onClick={() => save([...order, block.id])} aria-label={`Agregar ${block.title}`}>
                    Agregar
                  </Button>
                </li>
              ))}
            </ul>
          </>
        )}
      </SidePanel>
    </section>
  );
}
