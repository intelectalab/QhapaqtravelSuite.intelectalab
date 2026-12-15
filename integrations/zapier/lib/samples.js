const envelope = (type, data) => ({
  id: `evt_muestra_${type.replace(".", "_")}`,
  type,
  api_version: "2026-09-01",
  created_at: "2026-12-15T15:00:00+00:00",
  data,
});

const origin = {
  channel: { code: "web", label: "Sitio web" },
  source: { code: "formulario_web", label: "Formulario web" },
  utm_source: "google",
  utm_medium: "cpc",
  utm_campaign: "cusco-verano",
  utm_term: "tour cusco",
  utm_content: null,
  click_id_type: "gclid",
  referrer: "google.com",
  landing: "/tours/cusco",
};

const lead = {
  code: "LEAD-0001",
  status: "nuevo",
  name: "Lucía Benavides Ortiz",
  given_names: "Lucía",
  paternal_surname: "Benavides",
  maternal_surname: "Ortiz",
  company: null,
  email: "lucia@ejemplo.pe",
  phone: "+51944222333",
  interest: { code: "paquete", label: "Paquete" },
  destination: "Cusco",
  product: null,
  travel_date: "2027-03-10",
  pax: 2,
  score: 51,
  owner: { name: "Asesor de ventas", email: "ventas@ejemplo.pe" },
  origin,
  duplicate_of: null,
  converted: null,
  discarded: null,
  created_at: "2026-12-15T14:58:00+00:00",
};

const opportunity = {
  code: "OPP-0001",
  title: "Cusco para dos",
  stage: { code: "ganada", label: "Ganada" },
  previous_stage: { code: "negociacion", label: "Negociación" },
  amount: "1800.00",
  currency: "USD",
  probability: 100,
  expected_close_date: "2027-01-15",
  closed_at: "2026-12-15",
  client: { code: "CLI-0001", name: "Lucía Benavides Ortiz", email: "lucia@ejemplo.pe" },
  owner: { name: "Asesor de ventas", email: "ventas@ejemplo.pe" },
  lead: "LEAD-0001",
  lost: null,
  origin,
};

module.exports = {
  leadCreated: envelope("lead.created", lead),
  leadConverted: envelope("lead.converted", { ...lead, status: "convertido", converted: { client: "CLI-0001", opportunity: "OPP-0001", at: "2026-12-15T15:00:00+00:00" } }),
  opportunityWon: envelope("opportunity.won", opportunity),
  opportunityLost: envelope("opportunity.lost", {
    ...opportunity,
    stage: { code: "perdida", label: "Perdida" },
    probability: 0,
    lost: { reason: { code: "precio", label: "Precio" }, detail: null, at_stage: { code: "negociacion", label: "Negociación" } },
  }),
  reservationConfirmed: envelope("reservation.confirmed", { reservation_id: "0190c0de-0000-7000-8000-000000000001", reservation_code: "RES-0001", quote_id: null }),
  paymentApplied: envelope("payment.applied", { reservation_code: "RES-0001", payment_code: "PAG-0001", amount: "500.00", currency: "PEN" }),
};
