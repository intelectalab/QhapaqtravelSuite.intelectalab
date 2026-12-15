const test = require("node:test");
const assert = require("node:assert/strict");
const { fakeZ } = require("./fake");
const http = require("../lib/http");
const authentication = require("../authentication");
const triggers = require("../triggers");
const lead = require("../creates/lead");
const activity = require("../creates/activity");
const client = require("../searches/client");

const EVENTS = ["lead.created", "lead.converted", "opportunity.won", "opportunity.lost", "reservation.confirmed", "payment.applied"];

test("la llave va en Authorization y la URL base se puede cambiar", () => {
  const request = http.addAuthHeader({ url: "x", headers: {} }, null, { authData: { api_key: "qts_live_abc" } });
  assert.equal(request.headers.Authorization, "Bearer qts_live_abc");
  assert.equal(request.headers.Accept, "application/json");
  process.env.API_BASE_URL = "https://api.agencia.test/api/v1/";
  assert.equal(http.url("/crm/leads"), "https://api.agencia.test/api/v1/crm/leads");
  delete process.env.API_BASE_URL;
  assert.equal(http.url("/crm/leads"), `${http.DEFAULT_BASE_URL}/crm/leads`);
});

test("un 401 marca la conexión como vencida y un 422 muestra el primer error del campo", () => {
  const z = fakeZ();
  assert.throws(() => http.handleErrors({ status: 401, data: { message: "La llave de API fue revocada." } }, z), (error) => error instanceof z.errors.ExpiredAuthError && error.message === "La llave de API fue revocada.");
  assert.throws(() => http.handleErrors({ status: 422, data: { message: "Los datos enviados no son válidos.", errors: { email: ["Escribe un correo válido."] } } }, z), (error) => error.message === "Escribe un correo válido." && error.status === 422);
  assert.throws(() => http.handleErrors({ status: 403, data: { error: "FORBIDDEN", code: "API_KEY_SCOPE", message: "La llave no tiene el permiso." } }, z), (error) => error.code === "API_KEY_SCOPE");
  assert.deepEqual(http.handleErrors({ status: 201, data: {} }, z), { status: 201, data: {} });
});

test("la prueba de conexión llama a /integrations/connection y arma la etiqueta", async () => {
  const z = fakeZ({ "GET /integrations/connection": { data: { data: { agency: "Andes Travel", credential: { name: "Zapier" } } } } });
  const data = await authentication.test(z, { authData: { api_key: "k" } });
  assert.equal(data.agency, "Andes Travel");
  assert.equal(authentication.connectionLabel(z, { inputData: data }), "Andes Travel · Zapier");
});

test("hay un disparador REST hook por cada evento pedido y cada uno se suscribe y se da de baja", async () => {
  const hooks = Object.values(triggers).filter((trigger) => trigger.operation.type === "hook");
  assert.deepEqual(hooks.map((trigger) => trigger.operation.sample.type), EVENTS);
  for (const trigger of hooks) {
    const event = trigger.operation.sample.type;
    const z = fakeZ({
      "POST /integrations/hook-subscriptions": { status: 201, data: { data: { id: "WH-0009", event } } },
      "DELETE /integrations/hook-subscriptions/WH-0009": { data: { data: { id: "WH-0009", deleted: true } } },
      "GET /integrations/hook-subscriptions/samples": { data: { data: [{ id: "evt_1", type: event, data: {} }] } },
    });
    const subscribed = await trigger.operation.performSubscribe(z, { targetUrl: "https://hooks.zapier.com/x", meta: { zap: { name: "Leads a Sheets" } } });
    assert.deepEqual(subscribed, { id: "WH-0009", event });
    assert.deepEqual(z.calls[0].body, { target_url: "https://hooks.zapier.com/x", event, platform: "zapier", label: "Leads a Sheets" });
    await trigger.operation.performUnsubscribe(z, { subscribeData: subscribed });
    const listed = await trigger.operation.performList(z, {});
    assert.equal(listed[0].type, event);
    assert.deepEqual(z.calls[2].params, { event });
    assert.deepEqual(trigger.operation.perform(z, { cleanedRequest: { id: "evt_2", type: event } }), [{ id: "evt_2", type: event }]);
    assert.deepEqual(trigger.operation.perform(z, { cleanedRequest: { id: "evt_3", type: "otro.evento" } }), []);
    assert.ok(trigger.operation.sample.id);
  }
});

test("crear lead siempre pasa por la detección de duplicados", async () => {
  const z = fakeZ({ "POST /crm/leads": { status: 201, data: { data: { code: "LEAD-0042" } } } });
  const result = await lead.operation.perform(z, { inputData: { name: "Rosa Huamán", email: "rosa@ejemplo.pe", utm_campaign: "verano", source: "" } });
  assert.deepEqual(result, { id: "LEAD-0042", code: "LEAD-0042", merged: false });
  assert.equal(z.calls[0].body.duplicate_resolution, "mark_duplicate");
  assert.equal(z.calls[0].body.utm_campaign, "verano");
  assert.equal("source" in z.calls[0].body, false);
  const merge = fakeZ({ "POST /crm/leads": { status: 201, data: { data: { code: "LEAD-0001", merged: true } } } });
  assert.equal((await lead.operation.perform(merge, { inputData: { email: "rosa@ejemplo.pe", if_exists: "merge" } })).merged, true);
  assert.equal(merge.calls[0].body.duplicate_resolution, "merge");
});

test("registrar actividad la envía como ya ocurrida y buscar cliente usa correo o documento", async () => {
  const z = fakeZ({
    "POST /crm/activities": { status: 201, data: { data: { code: "ACT-0100", kind: "registrada" } } },
    "GET /crm/client-lookup": { data: { data: [{ code: "CLI-0001", name: "Gabriela Ríos" }] } },
  });
  assert.deepEqual(await activity.operation.perform(z, { inputData: { type: "email", result: "Respondió", related_type: "lead", related_code: "LEAD-0042" } }), { id: "ACT-0100", code: "ACT-0100" });
  assert.equal(z.calls[0].body.kind, "registrada");
  const found = await client.operation.perform(z, { inputData: { document: "45781236", doc_type: "DNI" } });
  assert.deepEqual(z.calls[1].params, { document: "45781236", doc_type: "DNI" });
  assert.equal(found[0].id, "CLI-0001");
});

test("los desplegables leen los catálogos del CRM", async () => {
  const z = fakeZ({ "GET /crm/catalogs": { data: { data: { lead_channel: [{ code: "web", label: "Sitio web" }] } } } });
  assert.deepEqual(await triggers.lead_channels.operation.perform(z, {}), [{ id: "web", code: "web", label: "Sitio web" }]);
  assert.equal(triggers.lead_channels.display.hidden, true);
});
