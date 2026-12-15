const { hookTrigger } = require("../lib/hooks");
const { url, body } = require("../lib/http");
const samples = require("../lib/samples");

const catalogTrigger = (key, kind, noun) => ({
  key,
  noun,
  display: { label: `Opciones de ${noun.toLowerCase()}`, description: `Lista las opciones de ${noun.toLowerCase()} del CRM para los desplegables.`, hidden: true },
  operation: {
    perform: async (z) => {
      const response = await z.request({ url: url("/crm/catalogs"), method: "GET" });
      const items = (body(response).data || {})[kind] || [];
      return items.map((item) => ({ id: item.code, code: item.code, label: item.label }));
    },
    sample: { id: "web", code: "web", label: "Sitio web" },
  },
});

const triggers = [
  hookTrigger({ key: "lead_created", event: "lead.created", noun: "Lead", label: "Lead nuevo", description: "Se dispara cuando se registra un lead por cualquier vía, con su origen y campaña.", sample: samples.leadCreated }),
  hookTrigger({ key: "lead_converted", event: "lead.converted", noun: "Lead", label: "Lead convertido", description: "Se dispara cuando un lead se convierte en cliente y oportunidad.", sample: samples.leadConverted }),
  hookTrigger({ key: "opportunity_won", event: "opportunity.won", noun: "Oportunidad", label: "Oportunidad ganada", description: "Se dispara cuando una oportunidad se gana.", sample: samples.opportunityWon }),
  hookTrigger({ key: "opportunity_lost", event: "opportunity.lost", noun: "Oportunidad", label: "Oportunidad perdida", description: "Se dispara cuando una oportunidad se pierde, con el motivo y la etapa.", sample: samples.opportunityLost }),
  hookTrigger({ key: "reservation_confirmed", event: "reservation.confirmed", noun: "Reserva", label: "Reserva confirmada", description: "Se dispara cuando se confirma una reserva, también las del sitio y el widget.", sample: samples.reservationConfirmed }),
  hookTrigger({ key: "payment_applied", event: "payment.applied", noun: "Pago", label: "Pago aplicado", description: "Se dispara cuando se aplica un pago de adelanto o de saldo.", sample: samples.paymentApplied }),
  catalogTrigger("lead_channels", "lead_channel", "Canal"),
  catalogTrigger("lead_sources", "lead_source", "Fuente"),
  catalogTrigger("lead_interests", "lead_interest", "Interés"),
];

module.exports = Object.fromEntries(triggers.map((trigger) => [trigger.key, trigger]));
