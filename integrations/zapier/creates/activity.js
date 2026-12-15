const { url, body } = require("../lib/http");

const TYPES = { llamada: "Llamada", email: "Correo", whatsapp: "WhatsApp", reunion: "Reunión", tarea: "Tarea", postventa: "Postventa" };

const RELATED = { lead: "Lead", client: "Cliente", opportunity: "Oportunidad", quote: "Cotización" };

const perform = async (z, bundle) => {
  const input = bundle.inputData;
  const response = await z.request({
    url: url("/crm/activities"),
    method: "POST",
    body: Object.fromEntries(Object.entries({
      kind: "registrada",
      type: input.type,
      result: input.result,
      subject: input.subject,
      description: input.description,
      related_type: input.related_code ? input.related_type : undefined,
      related_code: input.related_code,
      occurred_at: input.occurred_at,
    }).filter(([, value]) => value !== undefined && value !== null && value !== "")),
  });
  const data = body(response).data || {};
  return { id: data.code, code: data.code };
};

module.exports = {
  key: "activity",
  noun: "Actividad",
  display: { label: "Registrar actividad", description: "Registra en el CRM una actividad que ya ocurrió, como un correo o una llamada, ligada a un lead, cliente, oportunidad o cotización." },
  operation: {
    perform,
    inputFields: [
      { key: "type", label: "Tipo", required: true, choices: TYPES },
      { key: "result", label: "Qué pasó", type: "text", required: true },
      { key: "subject", label: "Asunto", required: false },
      { key: "description", label: "Detalle", type: "text", required: false },
      { key: "related_type", label: "Ligada a", required: false, choices: RELATED, default: "lead" },
      { key: "related_code", label: "Código del registro", required: false, helpText: "Por ejemplo LEAD-0001 o CLI-0001." },
      { key: "occurred_at", label: "Cuándo ocurrió", type: "datetime", required: false },
    ],
    sample: { id: "ACT-0001", code: "ACT-0001" },
    outputFields: [{ key: "code", label: "Código de la actividad" }],
  },
};
