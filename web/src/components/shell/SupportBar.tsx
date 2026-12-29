"use client";

import { LifeBuoy, LogOut } from "lucide-react";
import { formatTime } from "@/lib/format";
import { SUPPORT_EXIT } from "@/lib/support-session";
import { useMe } from "./SessionProvider";

export function SupportBar() {
  const me = useMe();
  if (!me.support) return null;

  return (
    <div role="status" data-testid="support-bar" className="relative z-30 bg-warn text-white">
      <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5 px-4 py-2 sm:px-6 xl:px-8">
        <LifeBuoy size={16} className="flex-none" />
        <p className="min-w-0 flex-1 text-[13px]">
          <b className="font-semibold">Estás en {me.tenant.name} como soporte</b> · hasta las {formatTime(me.support.expires_at)}
          <span className="block truncate text-[12px] opacity-90" title={me.support.reason}>
            Motivo: {me.support.reason}
          </span>
        </p>
        <a href={SUPPORT_EXIT} className="inline-flex h-8 flex-none items-center gap-1.5 rounded-control bg-white px-3 text-[12.5px] font-semibold text-warn transition hover:brightness-95">
          <LogOut size={14} /> Volver a la consola
        </a>
      </div>
    </div>
  );
}
