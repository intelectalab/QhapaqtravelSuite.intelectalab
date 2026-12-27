import { AccessLink } from "@/components/shell/AccessLink";
import { MoreActions } from "@/components/table/RowActions";
import { ConsultModeNotice, LockedButton } from "@/components/ui/ConsultMode";
import { CalendarDays, ClipboardCheck, ClipboardList, FileText, History, LayoutDashboard, MapPin, MessageSquareText, Receipt, Route, Scale, Signpost, Sparkles, TriangleAlert, UserRound, Users, Wallet } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { ScopeDenied } from "@/components/shell/ScopeDenied";
import { PageHeader } from "@/components/shell/PageHeader";
import { Badge, LiveTag, StatusBadge } from "@/components/ui/Badge";
import { DownloadButton } from "@/components/ui/DownloadButton";
import { InfoTip } from "@/components/ui/InfoTip";
import { SectionLayout, SectionNav } from "@/components/ui/SectionNav";
import { resolveSections } from "@/lib/sections";
import { RecordBand, RecordChip, RecordPanel, TintTile, ToneScope, RecordBadge } from "@/components/ui/Tinted";
import { cn } from "@/lib/cn";
import { amountAttr, formatDate, formatDateTime, formatMargin, formatMoney, shortName } from "@/lib/format";
import { PendingChanges, ReservationModifyAction, ReservationRescheduleAction } from "@/features/reservations/ReservationChangeActions";
import { ReservationCancelAction, ReservationEditAction, ReservationPartialCancelAction, ReservationRejectRequestAction, ReservationRequestCancelAction } from "@/features/reservations/ReservationActions";
import { ReservationOrderAction, ReservationReassignAction, ReservationStateActions } from "@/features/reservations/ReservationLifecycleActions";
import { ReservationLockScope } from "@/features/reservations/ReservationLock";
import { DocumentsSection, FeedbackSection, HistorySection, IncidentsSection, OperationSection, PassengersSection, PaymentsSection, ServicesSection, SummarySection, WebSection } from "@/features/reservations/ReservationSections";
import type { SettlementDetail } from "@/lib/finance";
import { SettlementSection } from "@/features/finance/Settlement";
import { CLOSED_RESERVATION, PENDING_PROVIDER_SERVICE, specialRequestTags, type ReservationService } from "@/lib/reservations";
import { getAdvisors } from "@/lib/server/leads";
import { currentUser } from "@/lib/server/me";
import { isOutOfPortfolio } from "@/lib/server/detail";
import { getChangeOptions, getReservation, getReservationCancellation, getReservationFeedback, getReservationHistory, getReservationPaxMessages, getReservationWebSnapshot } from "@/lib/server/reservations";
import { getReceivablesOverview } from "@/lib/server/collections";
import { getResource } from "@/lib/server/resource";
import type { ReservationTripView } from "@/lib/trip";
import { ReservationTripSection } from "@/features/reservations/ReservationTripSection";
import { ScheduleCard } from "@/features/quotes/ScheduleWarnings";
import type { ScheduleState } from "@/lib/schedule";
import { ackReservationSchedule, saveFlightTimes } from "../horario-actions";
import { ReservationReplacement, WebRecreationCard, type WebRecreationPreview } from "@/features/reservations/WebRecreation";
import { statusTone } from "@/lib/tone";

export async function generateMetadata({ params }: PageProps<"/reservas/[code]">): Promise<Metadata> {
  const { code } = await params;
  const reservation = await getReservation(code);
  return { title: isOutOfPortfolio(reservation) ? "Fuera de tu cartera" : reservation.title };
}

const ACTION_LABEL: Record<string, string> = {
  crear_desde_cotizacion: "Creada desde la cotización",
  crear_ecommerce: "Creada desde el sitio web",
  confirmar: "Confirmada",
  verificar_disponibilidad: "Disponibilidad verificada",
  iniciar_operacion: "Inició la operación",
  completar: "Viaje completado",
  reasignar: "Reasignada",
  editar: "Notas actualizadas",
  agregar_pasajero: "Pasajero agregado",
  editar_pasajero: "Pasajero actualizado",
  quitar_pasajero: "Pasajero quitado",
  solicitar_modificacion: "Modificación solicitada",
  modificar: "Modificada",
  rechazar_modificacion: "Modificación rechazada",
  reprogramar: "Reprogramada",
  solicitar_anulacion: "Anulación solicitada",
  rechazar_anulacion: "Anulación rechazada",
  retirar_anulacion: "Anulación retirada",
  cancelar: "Cancelada",
  cambio_estado: "Cambio de estado",
  solicitar: "Solicitado al proveedor",
  confirmar_proveedor: "Confirmado por el proveedor",
  rechazar: "Rechazado por el proveedor",
};

const CONFIRMED_SERVICE = ["confirmado", "en_curso", "completado"];

function OperationsFigures({ services, currency }: { services: ReservationService[]; currency: string }) {
  const live = services.filter((service) => !service.replaced && !["cancelado", "rechazado"].includes(service.status));
  const confirmed = live.filter((service) => CONFIRMED_SERVICE.includes(service.status)).length;
  const cost = live.reduce((sum, service) => sum + Number(service.cost ?? 0), 0);
  const pct = live.length > 0 ? Math.round((confirmed / live.length) * 100) : 0;
  return (
    <div className="grid max-w-md grid-cols-2 gap-5">
      <div>
        <p className="flex items-center gap-1.5 text-[13px] font-medium text-fg-2">
          Costo de proveedores
          <InfoTip label="Vista de Operaciones">Servicios, pasajeros y costo de proveedores. Los importes de venta y los cobros los lleva Finanzas.</InfoTip>
        </p>
        <p className="mt-1 text-[28px] font-bold leading-none tracking-[-0.03em]">{formatMoney(cost, currency)}</p>
      </div>
      <div>
        <p className="text-[13px] font-medium text-fg-2">Servicios confirmados</p>
        <p className="mt-1 text-[28px] font-bold leading-none tracking-[-0.03em]">
          {confirmed}
          <span className="text-[18px] font-semibold text-fg-2"> de {live.length}</span>
        </p>
        <span className="mt-2 block h-1.5 overflow-hidden rounded-full bg-white/20">
          <span className="block h-full rounded-full bg-white" style={{ width: `${pct}%` }} />
        </span>
      </div>
    </div>
  );
}

const one = (value: string | string[] | undefined) => (Array.isArray(value) ? value[0] : value) ?? "";

export default async function ReservaPage({ params, searchParams }: PageProps<"/reservas/[code]">) {
  const { code } = await params;
  const query = await searchParams;
  const reservation = await getReservation(code);
  if (isOutOfPortfolio(reservation)) return <ScopeDenied message={reservation.outOfPortfolio} back={{ href: "/reservas", label: "Ver mis reservas" }} />;
  const closed = CLOSED_RESERVATION.includes(reservation.status);
  const canCancel = !closed && (reservation.can.cancel || reservation.can.request_cancel);
  const [preview, advisors, changeOptions] = await Promise.all([canCancel ? getReservationCancellation(code) : null, reservation.can.reassign ? getAdvisors() : [], !closed && reservation.can.modify ? getChangeOptions(code) : null]);
  const editable = !closed && reservation.can.modify;
  const printable = !["borrador", "cancelada"].includes(reservation.status);
  const receivables = reservation.receivables;
  const charged = (receivables ?? []).filter((item) => item.status !== "cancelada");
  const totalCharged = charged.reduce((sum, item) => sum + Number(item.amount), 0);
  const totalPaid = charged.reduce((sum, item) => sum + Number(item.paid_amount), 0);
  const paidPct = totalCharged > 0 ? Math.round((totalPaid / totalCharged) * 100) : 0;
  const overdue = charged.some((item) => item.status === "vencida");
  const traveling = reservation.travel_from <= reservation.today && reservation.travel_to >= reservation.today && reservation.status !== "cancelada";
  const base = `/reservas/${encodeURIComponent(reservation.code)}`;
  const orderAction = reservation.can.operation_order ? <ReservationOrderAction code={reservation.code} /> : null;

  const [trip, webSnapshot, recreation] = await Promise.all([
    getResource<ReservationTripView>(`/reservations/${encodeURIComponent(reservation.code)}/trip`, "No pudimos cargar el viaje por tramos."),
    reservation.counts.web > 0 ? getReservationWebSnapshot(code) : null,
    reservation.status === "cancelada" && !reservation.replaced_by ?getResource<WebRecreationPreview>(`/reservations/${encodeURIComponent(reservation.code)}/web-recreation`, "No pudimos revisar si se puede recrear.") : null,
  ]);
  const specialRequest = closed ? null : (webSnapshot?.comments?.trim() ?? null);
  const pendingServices = reservation.services.filter((service) => !service.replaced && PENDING_PROVIDER_SERVICE.includes(service.status)).length;
  const { active: current, groups } = resolveSections(base, [
    { group: "Reserva", id: "resumen", label: "Resumen", icon: <LayoutDashboard size={15} /> },
    { group: "Reserva", id: "pasajeros", label: "Pasajeros", icon: <Users size={15} />, count: reservation.passengers.length },
    { group: "Reserva", id: "servicios", label: "Servicios", icon: <Route size={15} />, count: reservation.services.length },
    { group: "Reserva", id: "web", label: "Reserva web", icon: <Sparkles size={15} />, show: reservation.counts.web > 0 },
    { group: "Reserva", id: "tramos", label: "Viaje por tramos", icon: <Signpost size={15} />, count: trip?.offers.length || undefined, show: (trip?.legs.length ?? 0) > 0 },
    { group: "Cobros y documentos", id: "pagos", label: "Pagos", icon: <Wallet size={15} />, count: reservation.payments?.length, show: receivables !== undefined },
    { group: "Cobros y documentos", id: "documentos", label: "Documentos", icon: <FileText size={15} />, count: reservation.vouchers.length + (reservation.invoices?.length ?? 0) },
    { group: "Cobros y documentos", id: "liquidacion", label: "Liquidación", icon: <Scale size={15} />, show: reservation.view.margin },
    { group: "Operación", id: "operacion", label: "Operación", icon: <ClipboardList size={15} />, show: reservation.operation !== null || orderAction !== null || reservation.view.mode === "operations" },
    { group: "Operación", id: "incidencias", label: "Incidencias", icon: <TriangleAlert size={15} />, count: reservation.incidents.length },
    { group: "Operación", id: "comentarios", label: "Comentarios", icon: <MessageSquareText size={15} />, count: reservation.counts.feedback },
    { group: "Control", id: "historial", label: "Historial", icon: <History size={15} /> },
  ], query.seccion);

  const body = await (async () => {
    switch (current) {
      case "pasajeros":
        return <PassengersSection reservation={reservation} editable={editable} />;
      case "servicios": {
        const schedule = await getResource<ScheduleState>(`/reservations/${encodeURIComponent(code)}/schedule`, "No pudimos revisar los horarios.");
        const canModify = reservation.can.modify && !closed;
        return (
          <div className="flex flex-col gap-5">
            {schedule && <ScheduleCard state={schedule} onAck={canModify ? ackReservationSchedule.bind(null, reservation.code) : undefined} times={canModify ? saveFlightTimes.bind(null, reservation.code) : undefined} />}
            <ServicesSection reservation={reservation} />
          </div>
        );
      }
      case "tramos": {
        if (!trip) return <SummarySection reservation={reservation} />;
        return <ReservationTripSection trip={trip} available={trip.available} />;
      }
      case "web":
        return <WebSection snapshot={webSnapshot} currency={reservation.currency} />;
      case "liquidacion":
        return <SettlementSection data={await getResource<SettlementDetail>(`/finance/reservations/${encodeURIComponent(code)}/settlement`, "No pudimos cargar la liquidación.")} />;
      case "pagos":
        return <PaymentsSection reservation={reservation} finance={await getReceivablesOverview()} />;
      case "documentos":
        return <DocumentsSection reservation={reservation} printable={printable} />;
      case "operacion":
        return <OperationSection reservation={reservation} orderAction={orderAction} />;
      case "incidencias":
        return <IncidentsSection reservation={reservation} />;
      case "comentarios": {
        const [feedback, messages, me] = await Promise.all([getReservationFeedback(code), getReservationPaxMessages(code), currentUser()]);
        return <FeedbackSection feedback={feedback ?? []} messages={messages ?? []} ruleOff={reservation.pax_feedback_on === false} canEscalate={me.permissions.includes("operations.incidents")} canReply={["channels.b2b.manage", "channels.cms.publish", "operations.assign"].some((permission) => me.permissions.includes(permission))} />;
      }
      case "historial":
        return <HistorySection events={await getReservationHistory(code)} labels={ACTION_LABEL} />;
      default:
        return <SummarySection reservation={reservation} />;
    }
  })();

  return (
    <ToneScope tone={statusTone(reservation.status)}>
      <ReservationLockScope version={reservation.lock_version}>
        <PageHeader
          back={{ href: "/reservas", label: "Reservas" }}
          jump={false}
          leading={
            <RecordBadge>
              <Route size={24} />
            </RecordBadge>
          }
          title={reservation.title}
          info={
            <span className="ml-2 flex flex-none items-center gap-2">
              <StatusBadge status={reservation.status} primary />
              {traveling && <LiveTag>De viaje</LiveTag>}
            </span>
          }
          subtitle={<span data-testid="reservation-code">{reservation.code}</span>}
          actions={
            closed && !printable ? undefined : (
              <div className="flex flex-wrap items-center justify-end gap-2">
                {printable && <DownloadButton href={`/reservas/${reservation.code}/confirmacion`} label="Confirmación PDF" iconOnlyOnMobile />}
                {!closed && (
                  <>
                    <ReservationStateActions reservation={reservation} />
                    {reservation.can.modify && <ReservationEditAction reservation={reservation} defaultOpen={one(query.editar) === "1"} />}
                    <MoreActions>
                      {reservation.can.reassign && advisors.length > 0 && <ReservationReassignAction reservation={reservation} advisors={advisors} />}
                      {orderAction}
                      {changeOptions && <ReservationModifyAction code={reservation.code} currency={reservation.currency} options={changeOptions} />}
                      {changeOptions && <ReservationRescheduleAction code={reservation.code} />}
                      {!reservation.can.modify && reservation.view.mode !== "operations" && <LockedButton reason="Requiere el permiso reservations.modify" testId="reservation-modify-locked">Modificar</LockedButton>}
                      {!reservation.can.cancel && !reservation.can.request_cancel && reservation.view.mode !== "operations" && <LockedButton reason="Requiere el permiso reservations.cancel" testId="reservation-cancel-locked">Cancelar</LockedButton>}
                      {preview && reservation.can.cancel && ["confirmada", "en_operacion", "parcial"].includes(reservation.status) && <ReservationPartialCancelAction reservation={reservation} preview={preview} />}
                      {preview && reservation.can.cancel && <ReservationCancelAction reservation={reservation} preview={preview} defaultOpen={one(query.cancelar) === "1"} />}
                      {preview && reservation.can.request_cancel && !reservation.cancel_request && <ReservationRequestCancelAction reservation={reservation} preview={preview} defaultOpen={one(query.cancelar) === "1"} />}
                    </MoreActions>
                  </>
                )}
              </div>
            )
          }
        />
        <ConsultModeNotice permissions={["reservations.modify", "operations.view"]} what="modificar, reprogramar ni cancelar reservas" need="reservations.modify" />

        <RecordBand>
          <div className="grid gap-6 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]">
            <div>
              {reservation.total !== undefined ? (
                <>
                  <p className="text-[13px] font-medium text-fg-2">Total del viaje</p>
                  <p data-testid="reservation-total" data-amount={amountAttr(reservation.total)} className="mt-1 text-[28px] font-bold leading-none tracking-[-0.03em]">{formatMoney(reservation.total, reservation.currency)}</p>
                  {reservation.currency !== "PEN" && reservation.total_pen !== undefined && <p className="mt-2 text-[13.5px] text-fg-2">{formatMoney(reservation.total_pen)} al cambio de la reserva</p>}
                </>
              ) : (
                <OperationsFigures services={reservation.services} currency={reservation.currency} />
              )}
              <div className="mt-4 flex flex-wrap gap-2">
                <RecordChip icon={<CalendarDays size={14} />}>
                  {formatDate(reservation.travel_from).replace(/ \d{4}$/, "")} al {formatDate(reservation.travel_to)}
                </RecordChip>
                <RecordChip icon={<Users size={14} />}>{reservation.passengers.length === 1 ? "1 pasajero" : `${reservation.passengers.length} pasajeros`}</RecordChip>
                <RecordChip icon={<MapPin size={14} />}>{reservation.channel}</RecordChip>
              </div>
            </div>
            {receivables && (
              <RecordPanel solid>
                <div className="mb-2.5 flex items-center justify-between">
                  <p className="text-[13.5px] font-semibold">Cobros</p>
                  <span className={cn("text-[13px] font-semibold", overdue ? "text-bad" : totalPaid >= totalCharged && totalCharged > 0 ? "text-ok" : "text-fg-2")}>
                    {totalCharged === 0 ? "Sin cobros programados" : totalPaid >= totalCharged ? "Pagado" : overdue ? "Tiene cuotas vencidas" : "Al día"}
                  </span>
                </div>
                <div className="h-2.5 overflow-hidden rounded-full bg-surface-2">
                  <span className={cn("block h-full rounded-full", overdue ? "bg-bad" : "bg-ok")} style={{ width: `${paidPct}%` }} />
                </div>
                <div className="mt-2.5 grid grid-cols-2 text-[13px]">
                  <span>
                    <span className="block text-[12px] text-fg-3">Pagado</span>
                    <b className="font-semibold">{formatMoney(totalPaid, reservation.currency)}</b>
                  </span>
                  <span className="text-right">
                    <span className="block text-[12px] text-fg-3">Falta cobrar</span>
                    <b className={cn("font-semibold", overdue && "text-bad")}>{formatMoney(Math.max(0, totalCharged - totalPaid), reservation.currency)}</b>
                  </span>
                </div>
              </RecordPanel>
            )}
          </div>
        </RecordBand>

        {reservation.status === "cancelada" && reservation.cancel_reason && (
          <p className="mb-5 rounded-card border border-line bg-surface-2 px-4 py-3 text-[13.5px] text-fg-2">
            <b className="text-fg">Cancelada.</b> {reservation.cancel_reason}
            {reservation.cancellation?.penalty_amount !== undefined && ` · Penalidad ${formatMoney(reservation.cancellation.penalty_amount, reservation.currency)}${Number(reservation.cancellation.refund_amount ?? 0) > 0 ? ` · Reembolso ${formatMoney(reservation.cancellation.refund_amount ?? 0, reservation.currency)}` : ""}`}
          </p>
        )}

        <ReservationReplacement replaces={reservation.replaces} replacedBy={reservation.replaced_by} />
        {recreation && <WebRecreationCard code={reservation.code} preview={recreation} />}

        {!closed && reservation.cancel_request && (
          <div className="mb-5 flex animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards] flex-wrap items-center gap-3 rounded-card border border-[color-mix(in_srgb,var(--warn)_35%,transparent)] bg-[color-mix(in_srgb,var(--warn)_10%,transparent)] px-4 py-3 text-[13.5px]">
            <span className="min-w-[220px] flex-1">
              <b className="font-semibold">Anulación solicitada</b> el {formatDate(reservation.cancel_request.requested_at)} · {reservation.cancel_request.reason}
            </span>
            {reservation.can.cancel ? (
              <span className="flex flex-wrap gap-2">
                {preview && <ReservationCancelAction reservation={reservation} preview={preview} fromRequest />}
                <ReservationRejectRequestAction code={reservation.code} request={reservation.cancel_request.id} />
              </span>
            ) : (
              <span className="text-[12.5px] text-fg-3">Gerencia ya fue avisada. La reserva sigue vigente hasta que decida.</span>
            )}
          </div>
        )}

        {specialRequest && (
          <div data-testid="reservation-notice-special" className="mb-5 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-card border border-[color-mix(in_srgb,var(--warn)_35%,transparent)] bg-[color-mix(in_srgb,var(--warn)_10%,transparent)] px-4 py-3 text-[13.5px]">
            <MessageSquareText size={16} className="flex-none text-warn" />
            <span className="min-w-0 flex-1">
              <b className="font-semibold">Pedido especial del cliente:</b> «{specialRequest}»
            </span>
            {specialRequestTags(specialRequest).map((tag) => (
              <Badge key={tag.label} tone={tag.tone}>
                {tag.label}
              </Badge>
            ))}
            {current !== "web" && (
              <Link href={`${base}?seccion=web`} scroll={false} className="font-semibold text-[var(--tint)] hover:underline">
                Ver la reserva web
              </Link>
            )}
          </div>
        )}

        {!closed && reservation.can.modify && pendingServices > 0 && (
          <p data-testid="reservation-notice-pending-services" className="mb-5 rounded-card border border-[color-mix(in_srgb,var(--info)_35%,transparent)] bg-[color-mix(in_srgb,var(--info)_9%,transparent)] px-4 py-3 text-[13.5px]">
            <b className="font-semibold">{pendingServices === 1 ? "1 servicio sin confirmar" : `${pendingServices} servicios sin confirmar`} por el proveedor.</b>{" "}
            {current !== "servicios" && (
              <Link href={`${base}?seccion=servicios`} scroll={false} className="font-semibold text-[var(--tint)] hover:underline">
                Gestionarlos en Servicios
              </Link>
            )}
          </p>
        )}

        {reservation.status === "pendiente_disponibilidad" && (
          <p data-testid="reservation-notice-availability" className="mb-5 rounded-card border border-[color-mix(in_srgb,var(--warn)_35%,transparent)] bg-[color-mix(in_srgb,var(--warn)_10%,transparent)] px-4 py-3 text-[13.5px]">
            <b className="font-semibold">Pendiente de disponibilidad.</b> Uno o más servicios no tienen cupo retenido. No se puede confirmar hasta contar con disponibilidad.
          </p>
        )}

        {reservation.status === "reprogramada" && (
          <p data-testid="reservation-notice-rescheduled" className="mb-5 rounded-card border border-[color-mix(in_srgb,var(--info)_35%,transparent)] bg-[color-mix(in_srgb,var(--info)_9%,transparent)] px-4 py-3 text-[13.5px]">
            <b className="font-semibold">Reprogramada{reservation.rescheduled_at ? ` el ${formatDateTime(reservation.rescheduled_at)}` : ""}.</b> Vuelve a pedir los servicios a los proveedores y reemite los vouchers.
          </p>
        )}

        {!closed && !reservation.cancel_request && reservation.cancel_rejected && (
          <p data-testid="reservation-notice-cancel-rejected" className="mb-5 rounded-card border border-line bg-surface-2 px-4 py-3 text-[13.5px] text-fg-2">
            <b className="font-semibold text-fg">Solicitud de anulación rechazada</b>
            {reservation.cancel_rejected.decided_by ? ` por ${reservation.cancel_rejected.decided_by}` : ""}
            {reservation.cancel_rejected.decided_at ? ` el ${formatDateTime(reservation.cancel_rejected.decided_at)}` : ""}
            {reservation.cancel_rejected.decision_note ? `: «${reservation.cancel_rejected.decision_note}»` : "."}
          </p>
        )}

        {!closed && <PendingChanges code={reservation.code} currency={reservation.currency} changes={reservation.changes} canApprove={reservation.can.approve_changes} />}

        <section className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
          <TintTile icon={UserRound} label="Cliente" value={<AccessLink href={`/crm/clientes/${reservation.client.code}`} className="text-[16px]">{reservation.client.name}</AccessLink>} />
          <TintTile icon={Users} label="Responsable" value={<span className="text-[16px]">{shortName(reservation.owner.name)}</span>} note={reservation.sede ?? undefined} />
          <TintTile icon={FileText} label="Cotización" value={<span className="text-[16px]">{reservation.quote ? <AccessLink href={`/cotizaciones/${reservation.quote.code}`}>{reservation.quote.code}</AccessLink> : "Venta directa"}</span>} />
          <TintTile icon={reservation.margin_pct === undefined ? ClipboardCheck : Receipt} label={reservation.margin_pct === undefined ? "Servicios confirmados" : "Margen"} value={reservation.margin_pct === undefined ? `${reservation.services.filter((service) => !service.replaced && CONFIRMED_SERVICE.includes(service.status)).length} de ${reservation.services.filter((service) => !service.replaced && !["cancelado", "rechazado"].includes(service.status)).length}` : reservation.margin_pct === null ? <span className="text-[14px] text-fg-3">Sin servicios activos</span> : formatMargin(reservation.margin_pct)} />
        </section>

        <SectionLayout nav={<SectionNav label="Secciones de la reserva" groups={groups} active={current} testId="reservation-sections" />}>{body}</SectionLayout>
      </ReservationLockScope>
    </ToneScope>
  );
}
