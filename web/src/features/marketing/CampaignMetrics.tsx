import Link from "next/link";
import { Coins, Link2, MailCheck, MailOpen, MousePointerClick, ShieldAlert, Target, UserMinus, Users } from "lucide-react";
import { InfoTip } from "@/components/ui/InfoTip";
import { TintCardTitle, TintTile } from "@/components/ui/Tinted";
import { formatDate, formatMoney, formatNumber, plural } from "@/lib/format";
import type { CampaignDetail } from "@/lib/marketing";
import { FunnelBars, percentOrDash } from "./FunnelBars";

export function CampaignKpis({ campaign }: { campaign: CampaignDetail }) {
  const { totals, attribution } = campaign;
  const sent = campaign.status === "enviada";
  const email = campaign.channel === "email";

  return (
    <section className="grid grid-cols-2 gap-3 lg:grid-cols-4" data-testid="campaign-kpis">
      <TintTile
        icon={MailCheck}
        label="Entregados"
        value={formatNumber(totals.delivered)}
        note={`${percentOrDash(totals.rates.delivery)} de ${formatNumber(totals.sent)} enviados`}
        info={<p>Destinatarios cuyo mensaje confirmó el proveedor o, sin confirmación, que se registraron como enviados. Los rebotados y fallidos quedan fuera.</p>}
      />
      <TintTile
        icon={MailOpen}
        label={email ? "Apertura" : "Lectura"}
        value={sent ? percentOrDash(totals.rates.open, 0) : "—"}
        note={`${plural(totals.opens.unique, "persona", "personas")} · ${plural(totals.opens.total, "vez", "veces")}`}
        info={
          <p>
            Personas que abrieron el mensaje entre las entregadas.{" "}
            {totals.automated_opens === "separar" ? `Las ${formatNumber(totals.opens.automated)} aperturas hechas por programas de correo o filtros de seguridad no se suman; se cambia en Medición.` : "Se suman también las aperturas hechas por programas de correo, como Apple Mail; se cambia en Medición."}
          </p>
        }
      />
      <TintTile
        icon={MousePointerClick}
        label="Clics"
        value={sent ? percentOrDash(totals.rates.click, 0) : "—"}
        note={`${plural(totals.clicks.unique, "persona", "personas")} · ${percentOrDash(totals.rates.click_to_open, 0)} de quienes abrieron`}
        info={<p>Personas que abrieron al menos un enlace de la campaña entre las entregadas. Cada enlace pasa por una dirección firmada de tu agencia que anota el clic y lleva al destino.</p>}
      />
      <TintTile
        icon={Coins}
        label="Ingresos atribuidos"
        value={formatMoney(attribution.revenue)}
        note={`${plural(attribution.reservations, "reserva", "reservas")} · ${plural(attribution.leads, "consulta", "consultas")}`}
        info={<p>Reservas creadas hasta {totals.window_days} días después del envío por quienes recibieron esta campaña como la última, sin contar las que vienen de una cotización anterior. En soles con el tipo de cambio de cada reserva.</p>}
      />
    </section>
  );
}

export function CampaignResults({ campaign }: { campaign: CampaignDetail }) {
  const { totals, attribution } = campaign;
  const email = campaign.channel === "email";
  const issues = [
    { icon: ShieldAlert, label: "Rebotes", value: totals.bounced, info: "Direcciones que el proveedor rechazó. Un rebote definitivo bloquea la dirección para envíos comerciales." },
    { icon: ShieldAlert, label: "Fallidos", value: totals.failed, info: "Mensajes que no salieron por un error del canal o porque la dirección ya estaba bloqueada." },
    { icon: UserMinus, label: "Bajas", value: totals.unsubscribed, info: "Destinatarios que se dieron de baja desde esta campaña." },
    { icon: ShieldAlert, label: "Quejas", value: totals.complaints, info: "Destinatarios que marcaron el correo como no deseado. Su consentimiento de email se revoca solo." },
  ];

  return (
    <div className="grid gap-4 lg:grid-cols-2" data-testid="campaign-results">
      <article className="lift rounded-xl border border-line p-4">
        <TintCardTitle icon={Target} title="Embudo" aside={<InfoTip label="De dónde sale: Embudo">Cada barra cuenta personas distintas de esta campaña; pasa el cursor para ver el paso frente a la etapa anterior.</InfoTip>} />
        <FunnelBars
          testId="campaign-funnel"
          stages={[
            { label: "Destinatarios", value: totals.recipients },
            { label: "Enviados", value: totals.sent },
            { label: "Entregados", value: totals.delivered },
            { label: email ? "Abiertos" : "Leídos", value: totals.opens.unique },
            { label: "Clics", value: totals.clicks.unique },
            { label: "Respuestas", value: totals.replied },
            { label: "Consultas", value: attribution.leads },
            { label: "Reservas", value: attribution.reservations },
          ]}
        />
        <ul className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
          {issues.map((issue) => (
            <li key={issue.label} className="lift rounded-lg border border-line px-3 py-2" title={issue.info}>
              <p className="flex items-center gap-1 text-[11.5px] text-fg-3">
                <issue.icon size={12} />
                {issue.label}
              </p>
              <p className="font-mono text-[14px] font-semibold">{formatNumber(issue.value)}</p>
            </li>
          ))}
        </ul>
      </article>

      <div className="flex flex-col gap-4">
        <article className="lift rounded-xl border border-line p-4">
          <TintCardTitle icon={Link2} title="Clics por enlace" aside={totals.tracked ? undefined : <InfoTip label="De dónde sale: Clics por enlace">Esta campaña salió sin seguimiento propio de enlaces; se activa en Medición.</InfoTip>} />
          {totals.links.length > 0 ? (
            <FunnelBars compact stages={totals.links.map((link) => ({ label: link.url.replace(/^https?:\/\//, ""), value: link.people, hint: <span className="ml-1.5 font-sans text-[11px] font-normal text-fg-3">{plural(link.total, "clic", "clics")}</span> }))} />
          ) : (
            totals.clicks.unique === 0 && <p className="text-[12.5px] text-fg-3">{totals.tracked ? "Todavía nadie abrió un enlace." : "Sin seguimiento de enlaces en este envío."}</p>
          )}
          {totals.clicks.without_link > 0 && (
            <p className="mt-2 text-[12.5px] text-fg-3" data-testid="clicks-without-link">
              {plural(totals.clicks.without_link, "persona hizo clic", "personas hicieron clic")} según el aviso del proveedor de correo, que no indica en qué enlace.
            </p>
          )}
        </article>

        <article className="lift rounded-xl border border-line p-4">
          <TintCardTitle icon={Users} title="Conversiones atribuidas" aside={plural(attribution.promo_uses, "uso del código", "usos del código")} />
          {attribution.items.length === 0 && attribution.lead_items.length === 0 ? (
            <p className="text-[12.5px] text-fg-3">Sin reservas ni consultas atribuidas en la ventana de {totals.window_days} días.</p>
          ) : (
            <ul className="flex flex-col divide-y divide-line text-[12.5px]">
              {attribution.items.map((item) => (
                <li key={item.code} className="flex items-center justify-between gap-3 py-1.5 transition-colors hover:bg-surface-2">
                  <Link href={`/reservas/${encodeURIComponent(item.code)}`} className="min-w-0 truncate hover:text-accent">
                    <b className="font-mono">{item.code}</b> {item.title}
                  </Link>
                  <span className="flex-none font-mono">{formatMoney(item.total_pen)}</span>
                </li>
              ))}
              {attribution.lead_items.map((lead) => (
                <li key={lead.code} className="flex items-center justify-between gap-3 py-1.5 transition-colors hover:bg-surface-2">
                  <span className="min-w-0 truncate">
                    <b className="font-mono">{lead.code}</b> {lead.name}
                  </span>
                  <span className="flex-none text-fg-3">Consulta · {formatDate(lead.created_at)}</span>
                </li>
              ))}
            </ul>
          )}
        </article>
      </div>
    </div>
  );
}
