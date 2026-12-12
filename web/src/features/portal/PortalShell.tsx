"use client";

import { productInitials } from "@/lib/brand";
import { Bell, BellRing, Building2, CalendarHeart, FileCheck2, Home, LifeBuoy, MessageCircle, MessageSquareHeart, QrCode, ScrollText, Star, TriangleAlert, UserRound, UsersRound, Wallet } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import type { ReactNode } from "react";
import { ExternalShell, type ExternalNavItem } from "@/components/shell/ExternalShell";
import { PORTAL_PREVIEW_EXIT } from "@/lib/agency-preview";
import type { PortalSession } from "@/lib/portal";
import { type SiteLocale, siteText } from "@/lib/site-i18n";
import { PortalLocaleProvider, PortalLocaleSwitch } from "./PortalLocale";

function navFor(session: PortalSession, locale: SiteLocale): ExternalNavItem[] {
  if (session.role === "passenger") {
    const menu = session.menu;
    const t = siteText(locale).paxPortal.nav;
    const on = (key: keyof NonNullable<PortalSession["menu"]>["sections"]) => menu?.sections[key] ?? true;
    return [
      { href: "/portal", label: t.home, icon: Home },
      ...(session.trip ? [{ href: `/portal/viajes/${session.trip}`, label: t.trip, icon: CalendarHeart, also: ["/portal/viaje"] }] : []),
      { href: "/portal/mi-pase", label: t.pass, icon: QrCode },
      { href: "/portal/avisos", label: t.alerts, icon: BellRing, count: menu?.counts.alerts, alert: (menu?.counts.alerts ?? 0) > 0 },
      { href: "/portal/contactos", label: t.contacts, icon: LifeBuoy },
      ...(on("companions") ? [{ href: "/portal/viajeros", label: t.companions, icon: UsersRound, count: menu?.counts.companions, alert: (menu?.counts.companions ?? 0) > 0 }] : []),
      ...(on("messages") ? [{ href: "/portal/mensajes", label: t.messages, icon: MessageCircle, count: menu?.counts.messages }] : []),
      ...(on("feedback") ? [{ href: "/portal/comentarios", label: t.feedback, icon: MessageSquareHeart }] : []),
      ...(on("reviews") ? [{ href: "/portal/califica", label: t.reviews, icon: Star, count: menu?.counts.reviews }] : []),
      { href: "/portal/datos", label: t.profile, icon: UserRound },
    ];
  }
  return [
    { href: "/portal", label: "Inicio", icon: Home },
    { href: "/portal/viajes", label: "Mis viajes", icon: CalendarHeart, count: session.counts.trips },
    { href: "/portal/propuestas", label: "Propuestas", icon: ScrollText, count: session.counts.quotes },
    { href: "/portal/pagos", label: "Pagos", icon: Wallet },
    { href: "/portal/documentos", label: "Documentos", icon: FileCheck2 },
    ...(session.corporate ? [{ href: "/portal/corporativo", label: "Panel corporativo", icon: Building2, count: session.corporate.pending_approvals }] : []),
    { href: "/portal/mensajes", label: "Mensajes", icon: MessageCircle },
    { href: "/portal/notificaciones", label: "Notificaciones", icon: Bell },
    { href: "/portal/datos", label: "Mis datos", icon: UserRound },
  ];
}

export function PortalShell({ session, preview = false, locale = "es", children }: { session: PortalSession | null; preview?: boolean; locale?: SiteLocale; children: ReactNode }) {
  const pathname = usePathname();
  const passenger = session?.role === "passenger";
  const t = siteText(passenger ? locale : "es").paxPortal;
  const alert = passenger && session.menu?.alert && pathname !== "/portal/avisos" ? session.menu.alert : null;
  const agency = session?.agency.name ?? "Tu agencia";

  return (
    <PortalLocaleProvider locale={passenger ? locale : "es"}>
      <ExternalShell
        home="/portal"
        items={session ? navFor(session, locale) : []}
        account={{ initials: session?.agency.initials ?? productInitials(agency), name: agency, detail: passenger ? t.role : "Portal del cliente", logo: session?.agency.logo?.dark ?? null }}
        person={session ? { name: session.client.name, email: session.user.email, detail: passenger ? t.person : "Cliente" } : null}
        preview={preview ? { label: `Vista previa de solo lectura${session ? ` como ${session.user.name}` : ""}. No se guarda ningún cambio.`, exitHref: PORTAL_PREVIEW_EXIT } : null}
        actions={passenger && !preview ? <PortalLocaleSwitch /> : undefined}
        footer={passenger ? t.footer(agency) : `${agency} · Tus datos están protegidos según la Ley 29733.`}
        banner={
          alert && (
            <Link href="/portal/avisos" className="lift mb-5 flex items-start gap-3 rounded-tile border border-[color-mix(in_srgb,var(--bad)_30%,transparent)] bg-[color-mix(in_srgb,var(--bad)_8%,var(--surface))] px-4 py-3 text-[13.5px]">
              <TriangleAlert size={18} className="mt-0.5 flex-none text-bad" />
              <span className="min-w-0 flex-1">
                <b className="font-semibold text-bad">{t.alert}</b>
                <span className="text-fg">{alert.title}</span>
              </span>
              <span className="flex-none font-semibold text-bad">{t.alertMore}</span>
            </Link>
          )
        }
      >
        {children}
      </ExternalShell>
    </PortalLocaleProvider>
  );
}
