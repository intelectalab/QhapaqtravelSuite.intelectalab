const authentication = require("./authentication");
const { addAuthHeader, handleErrors } = require("./lib/http");
const triggers = require("./triggers");
const lead = require("./creates/lead");
const activity = require("./creates/activity");
const client = require("./searches/client");
const { version } = require("./package.json");
const { version: platformVersion } = require("zapier-platform-core");

module.exports = {
  version,
  platformVersion,
  authentication,
  beforeRequest: [addAuthHeader],
  afterResponse: [handleErrors],
  triggers,
  creates: { [lead.key]: lead, [activity.key]: activity },
  searches: { [client.key]: client },
};
