"use client";

import { BedDouble, Bell, Bus, CalendarDays, CheckCircle2, Clock3, Compass, FileCheck2, FileText, Hotel, MapPin, Phone, ShieldCheck, Ticket, UserRound, type LucideIcon } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import { usePathname } from "next/navigation";
import type { ReactNode } from "react";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { EmptyState } from "@/components/ui/EmptyState";
import { cn } from "@/lib/cn";
import { portalStatus, TRIP_FIRST_SECTION, type PaxDocuments, type PaxSection, type PaxService, type PaxVoucher, type PaxVouchers } from "@/lib/portal";
import { usePortalText } from "./PortalLocale";
import { EmptyLine, RISE, rise, SectionCard } from "./PortalUi";

type SectionKey = "hotels" | "transport" | "activities" | "vouchers" | "documents";

export const TRIP_SECTIONS: { href: string; key: SectionKey; icon: LucideIcon }[] = [
  { href: TRIP_FIRST_SECTION, key: "hotels", icon: Hotel },
  { href: "/portal/viaje/transporte", key: "transport", icon: Bus },
  { href: "/portal/viaje/actividades", key: "activities", icon: Compass },
  { href: "/portal/viaje/vouchers", key: "vouchers", icon: Ticket },
  { href: "/portal/viaje/documentos", key: "documents", icon: FileCheck2 },
];

const STATE_TONE: Record<string, "ok" | "info" | "mute" | "warn"> = { completado: "mute", en_curso: "info", hoy: "info", proximo: "ok" };

const SECTION_ICON: Record<string, LucideIcon> = { hotels: Hotel, transport: Bus, activities: Compass };

function PaxBadge({ status }: { status: string }) {
  const { t, locale } = usePortalText();
  const meta = portalStatus(status);
  return <Badge tone={meta.tone}>{locale === "es" ? meta.label : (t.statuses[status] ?? meta.label)}</Badge>;
}

export function TripSectionNav({ trip }: { trip: string | null }) {
  const pathname = usePathname();
  const { t } = usePortalText();
  const items = [
    { href: trip ? `/portal/viajes/${trip}` : "/portal", label: t.sections.summary, icon: CalendarDays },
    ...TRIP_SECTIONS.map((section) => ({ href: section.href, label: t.sections[section.key], icon: section.icon })),
    { href: trip ? `/portal/avisos?trip=${encodeURIComponent(trip)}` : "/portal/avisos", label: t.sections.alerts, icon: Bell },
  ];
  return (
    <nav aria-label={t.sectionsAria} className={cn("scroll-thin mb-5 flex gap-1.5 overflow-x-auto", RISE)}>
      {items.map((item) => {
        const Icon = item.icon;
        const active = pathname === item.href || pathname.startsWith(`${item.href}/`);
        return (
          <Link key={item.href} href={item.href} aria-current={active ? "page" : undefined} data-testid={`pax-trip-section:${item.href.split("/").pop()?.split("?")[0] ?? "viaje"}`} className={cn("group flex h-9 flex-none items-center gap-1.5 rounded-full border px-3.5 text-[13px] font-semibold transition", active ? "border-transparent bg-t1 text-white" : "border-line bg-surface text-fg-2 hover:border-t1 hover:text-fg")}>
            <Icon size={15} className="transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110" />
            {item.label}
          </Link>
        );
      })}
    </nav>
  );
}

function Fact({ icon: Icon, children }: { icon: LucideIcon; children: ReactNode }) {
  return (
    <span className="flex items-start gap-1.5 text-[12.5px] text-fg-2">
      <Icon size={13} className="mt-0.5 flex-none text-fg-3" />
      <span className="min-w-0">{children}</span>
    </span>
  );
}

function ServiceCard({ service, index }: { service: PaxService; index: number }) {
  const { t, date } = usePortalText();
  const state = t.states[service.state];
  return (
    <li style={rise(index)} data-testid={`pax-service:${service.code}`} className={cn("lift rounded-card border border-line bg-surface p-4 shadow-card", RISE, service.state === "completado" && "opacity-75")}>
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <b className="block text-[15px] font-semibold leading-snug">{service.name}</b>
          <span className="text-[12.5px] text-fg-3">
            {date(service.date)}
            {service.time ? ` · ${service.time}` : ""}
            {service.nights ? ` · ${t.nights(service.nights)}` : ""}
            {` · ${t.people(service.pax)}`}
          </span>
        </div>
        <span className="flex flex-wrap items-center gap-1.5">
          {state && <Badge tone={STATE_TONE[service.state] ?? "mute"}>{state}</Badge>}
          <PaxBadge status={service.status} />
        </span>
      </div>
      <div className="mt-3 grid gap-1.5 sm:grid-cols-2">
        {service.meeting_point && <Fact icon={MapPin}>{service.meeting_point}</Fact>}
        {service.provider && <Fact icon={service.kind === "alojamiento" ? BedDouble : UserRound}>{service.provider.name}{service.provider.phone ? ` · ${service.provider.phone}` : ""}</Fact>}
        {service.guide && <Fact icon={UserRound}>{t.guide(service.guide)}{service.guide_languages.length ? ` (${service.guide_languages.join(", ")})` : ""}</Fact>}
        {(service.driver || service.vehicle) && <Fact icon={Bus}>{[service.driver ? t.driver(service.driver) : null, service.vehicle ? t.plate(service.vehicle) : null].filter(Boolean).join(" · ")}</Fact>}
        {service.confirmation && <Fact icon={CheckCircle2}>{t.confirmation(service.confirmation)}</Fact>}
      </div>
      {service.includes.length > 0 && (
        <ul className="mt-3 flex flex-wrap gap-1.5">
          {service.includes.map((item) => (
            <li key={item} className="rounded-md bg-surface-2 px-2 py-0.5 text-[11.5px] text-fg-2">{item}</li>
          ))}
        </ul>
      )}
    </li>
  );
}

function SectionHeading({ title, subtitle }: { title: string; subtitle: string }) {
  return (
    <div>
      <h2 className="text-[22px] font-bold tracking-tight text-fg">{title}</h2>
      <p className="text-[13px] text-fg-3">{subtitle}</p>
    </div>
  );
}

export function PassengerServicesView({ data }: { data: PaxSection }) {
  const { t } = usePortalText();
  const key = t.copy[data.section] ? data.section : "activities";
  const copy = t.copy[key];
  const Icon = SECTION_ICON[key] ?? Compass;
  return (
    <div className="grid gap-4">
      <SectionHeading title={copy.title} subtitle={copy.subtitle} />
      {data.items.length === 0 ? (
        <Card>
          <EmptyState icon={<Icon size={22} />} title={copy.empty} description={t.emptyHint} />
        </Card>
      ) : (
        <ul className="grid gap-3 lg:grid-cols-2">
          {data.items.map((service, index) => (
            <ServiceCard key={service.code} service={service} index={index} />
          ))}
        </ul>
      )}
    </div>
  );
}

export function PassengerVouchersView({ data }: { data: PaxVouchers }) {
  const { t, date } = usePortalText();
  return (
    <div className="grid gap-4">
      <SectionHeading title={t.vouchers.title} subtitle={t.vouchers.subtitle} />
      {data.items.length === 0 ? (
        <Card>
          <EmptyState icon={<Ticket size={22} />} title={t.vouchers.emptyTitle} description={t.vouchers.emptyBody} />
        </Card>
      ) : (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {data.items.map((voucher, index) => (
            <li key={voucher.code} style={rise(index)} className={RISE}>
              <Link href={`/portal/viaje/vouchers/${encodeURIComponent(voucher.code)}`} data-testid={`pax-voucher-open:${voucher.code}`} className="lift group flex h-full flex-col gap-2 rounded-card border border-line bg-surface p-4 shadow-card">
                <span className="flex items-center justify-between gap-2">
                  <span className="grid h-9 w-9 place-items-center rounded-xl bg-[color-mix(in_srgb,var(--t1)_12%,transparent)] text-t1 transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110"><Ticket size={17} /></span>
                  <PaxBadge status={voucher.status} />
                </span>
                <b className="text-[14px] font-semibold leading-snug">{voucher.label}</b>
                <span className="text-[12.5px] text-fg-3">{date(voucher.date)} · {t.people(voucher.pax)} · v{voucher.version}</span>
                <span className="mt-auto font-mono text-[11.5px] text-fg-3">{voucher.code}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

export function PassengerVoucherView({ voucher }: { voucher: PaxVoucher }) {
  const { t, date } = usePortalText();
  return (
    <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
      <SectionCard icon={Ticket} title={voucher.label} aside={<PaxBadge status={voucher.status} />}>
        <div className="grid gap-2">
          <Fact icon={CalendarDays}>{date(voucher.date)}{voucher.service?.time ? ` · ${voucher.service.time}` : ""}</Fact>
          {voucher.meeting_point && <Fact icon={MapPin}>{voucher.meeting_point}</Fact>}
          {voucher.provider && <Fact icon={Phone}>{voucher.provider.name}{voucher.provider.phone ? ` · ${voucher.provider.phone}` : ""}</Fact>}
          {voucher.service?.confirmation && <Fact icon={CheckCircle2}>{t.confirmation(voucher.service.confirmation)}</Fact>}
          <Fact icon={Clock3}>{t.vouchers.version(voucher.version, voucher.reservation)}</Fact>
        </div>
        <h3 className="mt-4 text-[13px] font-semibold text-fg">{t.vouchers.passengers}</h3>
        <ul className="mt-1.5 flex flex-col gap-1">
          {voucher.passengers.map((passenger) => (
            <li key={passenger.name} className="flex items-center justify-between gap-2 text-[13px]">
              <span>{passenger.name}</span>
              {passenger.lead && <Badge tone="info">{t.vouchers.lead}</Badge>}
            </li>
          ))}
        </ul>
      </SectionCard>
      <Card className="flex flex-col items-center gap-2 text-center">
        {voucher.qr_image ? <Image src={voucher.qr_image} data-testid="pax-voucher-qr" alt={t.vouchers.qrAlt(voucher.code)} width={220} height={220} unoptimized className="rounded-tile bg-white p-2" /> : <EmptyLine>{t.vouchers.qrMissing}</EmptyLine>}
        <span className="font-mono text-[12px] text-fg-3">{voucher.code}</span>
        <span className="text-[12px] text-fg-3">{t.vouchers.qrHint}</span>
      </Card>
    </div>
  );
}

const DOC_TONE: Record<string, "ok" | "warn" | "bad" | "mute"> = { ok: "ok", validado: "ok", vigente: "ok", pendiente: "warn", vencido: "bad", observado: "warn" };

function DocStatus({ status }: { status: string | null }) {
  const { t } = usePortalText();
  if (!status) return <Badge tone="mute">{t.documents.unreviewed}</Badge>;
  return <Badge tone={DOC_TONE[status] ?? "mute"}>{t.documents.statuses[status] ?? status.charAt(0).toUpperCase() + status.slice(1)}</Badge>;
}

export function PassengerDocumentsView({ data }: { data: PaxDocuments }) {
  const { t, date } = usePortalText();
  const href = (item: PaxDocuments["items"][number]) => (item.kind === "voucher" && item.code ? `/portal/viaje/vouchers/${encodeURIComponent(item.code)}` : item.kind === "itinerary" ? `/portal/viajes/${encodeURIComponent(data.code)}/itinerario` : null);
  return (
    <div className="grid gap-5">
      <SectionHeading title={t.documents.title} subtitle={t.documents.subtitle} />
      <div className="grid items-start gap-5 lg:grid-cols-2">
        <SectionCard icon={FileText} title={t.documents.fromTrip} aside={`${data.items.length}`}>
          <ul className="flex flex-col gap-2">
            {data.items.map((item, index) => {
              const link = item.available ? href(item) : null;
              const body = (
                <>
                  <span className="min-w-0 truncate text-[13.5px] font-medium">{item.label}</span>
                  {item.available ? <Badge tone={link ? "info" : "ok"}>{link ? t.documents.open : t.documents.available}</Badge> : <Badge tone="mute">{t.documents.notYet}</Badge>}
                </>
              );
              return (
                <li key={`${item.kind}-${item.code ?? index}`} style={rise(index)} className={RISE}>
                  {link ? (
                    <Link href={link} className="lift flex items-center justify-between gap-3 rounded-tile border border-line bg-surface px-3.5 py-2.5">{body}</Link>
                  ) : (
                    <span className="flex items-center justify-between gap-3 rounded-tile border border-line bg-surface px-3.5 py-2.5">{body}</span>
                  )}
                </li>
              );
            })}
          </ul>
        </SectionCard>
        <div className="flex flex-col gap-5">
          <SectionCard icon={UserRound} title={t.documents.identity} aside={`${data.passports.length}`}>
            {data.passports.length === 0 ? (
              <EmptyLine>{t.documents.identityEmpty}</EmptyLine>
            ) : (
              <ul className="flex flex-col gap-2">
                {data.passports.map((item) => (
                  <li key={item.passenger} className="flex items-center justify-between gap-3 rounded-tile border border-line px-3.5 py-2.5">
                    <span className="min-w-0">
                      <b className="block truncate text-[13px] font-semibold">{item.passenger}</b>
                      <span className="text-[12px] text-fg-3">{[item.document ?? t.documents.noDocument, item.nationality, item.expires_on ? t.documents.expires(date(item.expires_on)) : null].filter(Boolean).join(" · ")}</span>
                    </span>
                    <DocStatus status={item.status} />
                  </li>
                ))}
              </ul>
            )}
          </SectionCard>
          <SectionCard icon={ShieldCheck} title={t.documents.insurance} aside={`${data.insurance.length}`}>
            {data.insurance.length === 0 ? (
              <EmptyLine>{t.documents.insuranceEmpty}</EmptyLine>
            ) : (
              <ul className="flex flex-col gap-2">
                {data.insurance.map((item) => (
                  <li key={`${item.passenger}-${item.number ?? ""}`} className="flex items-center justify-between gap-3 rounded-tile border border-line px-3.5 py-2.5">
                    <span className="min-w-0">
                      <b className="block truncate text-[13px] font-semibold">{item.passenger}</b>
                      <span className="text-[12px] text-fg-3">{[item.number ? t.documents.policy(item.number) : null, item.expires_on ? t.documents.expires(date(item.expires_on)) : null, item.note].filter(Boolean).join(" · ") || t.documents.noPolicy}</span>
                    </span>
                    <DocStatus status={item.status} />
                  </li>
                ))}
              </ul>
            )}
          </SectionCard>
          {typeof data.policy.cancellation === "string" && data.policy.cancellation.trim() !== "" && (
            <SectionCard icon={FileText} title={t.documents.cancellation}>
              <p className="whitespace-pre-line text-[13px] leading-relaxed text-fg-2">{data.policy.cancellation}</p>
            </SectionCard>
          )}
        </div>
      </div>
    </div>
  );
}
