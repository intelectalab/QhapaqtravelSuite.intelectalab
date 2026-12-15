const { url, body } = require("../lib/http");

const DUPLICATE_CHOICES = { mark_duplicate: "Registrarlo marcado como duplicado", merge: "Sumarlo al lead abierto que coincide" };

const clean = (data) => Object.fromEntries(Object.entries(data).filter(([, value]) => value !== undefined && value !== null && value !== ""));

const perform = async (z, bundle) => {
  const input = bundle.inputData;
  const response = await z.request({
    url: url("/crm/leads"),
    method: "POST",
    body: clean({
      given_names: input.given_names,
      paternal_surname: input.paternal_surname,
      maternal_surname: input.maternal_surname,
      name: input.given_names ? undefined : input.name,
      email: input.email,
      phone: input.phone,
      company: input.company,
      channel: input.channel,
      source: input.source,
      interest: input.interest,
      destination: input.destination,
      travel_date: input.travel_date,
      pax: input.pax,
      notes: input.notes,
      utm_source: input.utm_source,
      utm_medium: input.utm_medium,
      utm_campaign: input.utm_campaign,
      utm_term: input.utm_term,
      utm_content: input.utm_content,
      gclid: input.gclid,
      fbclid: input.fbclid,
      duplicate_resolution: input.if_exists || "mark_duplicate",
    }),
  });
  const data = body(response).data || {};
  return { id: data.code, code: data.code, merged: Boolean(data.merged) };
};

module.exports = {
  key: "lead",
  noun: "Lead",
  display: { label: "Crear lead", description: "Registra un lead en el CRM. Si ya existe por correo o teléfono, entra como duplicado detectado o se suma al lead abierto, según elijas." },
  operation: {
    perform,
    inputFields: [
      { key: "given_names", label: "Nombres", required: false },
      { key: "paternal_surname", label: "Apellido paterno", required: false },
      { key: "maternal_surname", label: "Apellido materno", required: false },
      { key: "name", label: "Nombre completo", required: false, helpText: "Úsalo si tu formulario no separa nombres y apellidos." },
      { key: "email", label: "Correo", required: false },
      { key: "phone", label: "Teléfono", required: false, helpText: "Con código de país, por ejemplo +51 987 654 321. Envía al menos correo o teléfono." },
      { key: "company", label: "Empresa", required: false },
      { key: "channel", label: "Canal", required: false, dynamic: "lead_channels.id.label" },
      { key: "source", label: "Fuente", required: false, dynamic: "lead_sources.id.label" },
      { key: "interest", label: "Interés", required: false, dynamic: "lead_interests.id.label" },
      { key: "destination", label: "Destino", required: false },
      { key: "travel_date", label: "Fecha de viaje", type: "datetime", required: false },
      { key: "pax", label: "Pasajeros", type: "integer", required: false },
      { key: "notes", label: "Notas", type: "text", required: false },
      { key: "utm_source", label: "utm_source", required: false },
      { key: "utm_medium", label: "utm_medium", required: false },
      { key: "utm_campaign", label: "utm_campaign", required: false },
      { key: "utm_term", label: "utm_term", required: false },
      { key: "utm_content", label: "utm_content", required: false },
      { key: "gclid", label: "gclid", required: false },
      { key: "fbclid", label: "fbclid", required: false },
      { key: "if_exists", label: "Si ya existe", required: true, default: "mark_duplicate", choices: DUPLICATE_CHOICES, helpText: "Qué hacer cuando el correo o el teléfono ya están en un lead o un cliente." },
    ],
    sample: { id: "LEAD-0001", code: "LEAD-0001", merged: false },
    outputFields: [{ key: "code", label: "Código del lead" }, { key: "merged", label: "Se sumó a un lead abierto", type: "boolean" }],
  },
};
