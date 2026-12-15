const { url, body } = require("./lib/http");

const test = async (z) => {
  const response = await z.request({ url: url("/integrations/connection"), method: "GET" });
  return body(response).data;
};

module.exports = {
  type: "custom",
  fields: [
    {
      key: "api_key",
      label: "Llave de API",
      type: "password",
      required: true,
      helpText: "Créala en Administración › API y webhooks › Llaves. Dale el alcance webhooks:manage para los disparadores, crm:write para crear leads y actividades y crm:read para buscar clientes.",
    },
  ],
  test,
  connectionLabel: (z, bundle) => {
    const data = bundle.inputData || {};
    const credential = data.credential || {};
    return [data.agency, credential.name].filter(Boolean).join(" · ");
  },
};
