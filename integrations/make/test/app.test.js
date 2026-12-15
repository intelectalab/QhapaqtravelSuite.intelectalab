const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");

const root = path.join(__dirname, "..");
const read = (file) => JSON.parse(fs.readFileSync(path.join(root, file), "utf8"));
const files = (dir) => fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => (entry.isDirectory() ? files(path.join(dir, entry.name)) : [path.join(dir, entry.name)]));
const app = read("app.json");

test("todos los bloques son JSON válido", () => {
  const blocks = files(root).filter((file) => file.endsWith(".json") && !file.includes("node_modules"));
  assert.ok(blocks.length > 80);
  for (const file of blocks) assert.doesNotThrow(() => JSON.parse(fs.readFileSync(file, "utf8")), file);
});

test("la conexión prueba la llave contra /integrations/connection y nunca deja la llave en los registros", () => {
  const communication = read("connections/kipucontrol/communication.iml.json");
  assert.equal(communication.url, "{{parameters.baseUrl}}/integrations/connection");
  assert.equal(communication.headers.Authorization, "Bearer {{parameters.apiKey}}");
  assert.deepEqual(communication.log.sanitize, ["request.headers.authorization"]);
  const base = read("base.iml.json");
  assert.equal(base.headers.Authorization, "Bearer {{connection.apiKey}}");
  assert.deepEqual(base.log.sanitize, ["request.headers.authorization"]);
  const parameters = read("connections/kipucontrol/parameters.iml.json");
  assert.deepEqual(parameters.map((parameter) => parameter.name), ["apiKey", "baseUrl"]);
});

test("cada disparador instantáneo tiene su webhook dedicado que se suscribe y se da de baja por la API", () => {
  const expected = ["lead.created", "lead.converted", "opportunity.won", "opportunity.lost", "reservation.confirmed", "payment.applied"];
  assert.deepEqual(app.webhooks.map((hook) => hook.event), expected);
  for (const hook of app.webhooks) {
    const attach = read(`webhooks/${hook.name}/attach.iml.json`);
    assert.equal(attach.method, "POST");
    assert.equal(attach.url, "/integrations/hook-subscriptions");
    assert.equal(attach.body.event, hook.event);
    assert.equal(attach.body.platform, "make");
    assert.equal(attach.body.target_url, "{{webhook.url}}");
    assert.ok(attach.body.label.length <= 80);
    assert.equal(attach.response.data.externalHookId, "{{body.data.id}}");
    const detach = read(`webhooks/${hook.name}/detach.iml.json`);
    assert.equal(detach.method, "DELETE");
    assert.equal(detach.url, "/integrations/hook-subscriptions/{{webhook.externalHookId}}");
    const module = app.modules.find((item) => item.webhook === hook.name);
    assert.equal(module.type, "instant_trigger");
    const sample = read(`modules/${module.name}/samples.iml.json`);
    assert.equal(sample.type, hook.event);
    assert.ok(read(`modules/${module.name}/interface.iml.json`).some((field) => field.name === "data"));
  }
});

test("crear lead siempre decide qué hacer con los duplicados y los desplegables usan los catálogos", () => {
  const communication = read("modules/create_lead/communication.iml.json");
  assert.equal(communication.url, "/crm/leads");
  assert.equal(communication.body.duplicate_resolution, "{{ifempty(parameters.if_exists; 'mark_duplicate')}}");
  assert.equal("create_new" in communication.body, false);
  const parameters = read("modules/create_lead/mappable-parameters.iml.json");
  const ifExists = parameters.find((parameter) => parameter.name === "if_exists");
  assert.deepEqual(ifExists.options.map((option) => option.value), ["mark_duplicate", "merge"]);
  for (const parameter of parameters.filter((item) => typeof item.options === "string")) {
    const rpc = parameter.options.replace("rpc://", "");
    assert.ok(app.rpcs.some((item) => item.name === rpc), rpc);
    assert.equal(read(`rpcs/${rpc}/communication.iml.json`).url, "/crm/catalogs");
  }
});

test("registrar actividad y buscar cliente apuntan a sus rutas", () => {
  const activity = read("modules/register_activity/communication.iml.json");
  assert.equal(activity.url, "/crm/activities");
  assert.equal(activity.body.kind, "registrada");
  const search = read("modules/search_clients/communication.iml.json");
  assert.equal(search.url, "/crm/client-lookup");
  assert.equal(search.response.iterate, "{{body.data}}");
  for (const module of app.modules) assert.ok(fs.existsSync(path.join(root, "modules", module.name, "metadata.json")), module.name);
});
