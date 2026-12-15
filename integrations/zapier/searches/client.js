const { url, body } = require("../lib/http");

const perform = async (z, bundle) => {
  const input = bundle.inputData;
  const params = Object.fromEntries(Object.entries({ email: input.email, document: input.document, doc_type: input.doc_type }).filter(([, value]) => value));
  const response = await z.request({ url: url("/crm/client-lookup"), method: "GET", params });
  return (body(response).data || []).map((client) => ({ id: client.code, ...client }));
};

module.exports = {
  key: "client",
  noun: "Cliente",
  display: { label: "Buscar cliente", description: "Busca un cliente por correo o por número de documento." },
  operation: {
    perform,
    inputFields: [
      { key: "email", label: "Correo", required: false },
      { key: "document", label: "Número de documento", required: false },
      { key: "doc_type", label: "Tipo de documento", required: false, choices: { DNI: "DNI", RUC: "RUC", PASAPORTE: "Pasaporte", CE: "Carné de extranjería" } },
    ],
    sample: { id: "CLI-0001", code: "CLI-0001", kind: "persona", name: "Lucía Benavides Ortiz", doc_type: "DNI", doc_number: "41236587", email: "lucia@ejemplo.pe", phone: "+51944222333", country: "Perú", city: "Lima" },
  },
};
