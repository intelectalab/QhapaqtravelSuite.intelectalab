const { url, body } = require("./http");

const subscribe = (event) => async (z, bundle) => {
  const zap = bundle.meta && bundle.meta.zap ? bundle.meta.zap : null;
  const response = await z.request({
    url: url("/integrations/hook-subscriptions"),
    method: "POST",
    body: { target_url: bundle.targetUrl, event, platform: "zapier", label: zap && zap.name ? String(zap.name).slice(0, 80) : undefined },
  });
  return body(response).data;
};

const unsubscribe = async (z, bundle) => {
  const id = bundle.subscribeData && bundle.subscribeData.id;
  if (!id) return {};
  const response = await z.request({ url: url(`/integrations/hook-subscriptions/${encodeURIComponent(id)}`), method: "DELETE" });
  return body(response).data;
};

const receive = (event) => (z, bundle) => {
  const payload = bundle.cleanedRequest || {};
  return payload.type === event ? [payload] : [];
};

const samples = (event) => async (z) => {
  const response = await z.request({ url: url("/integrations/hook-subscriptions/samples"), method: "GET", params: { event } });
  return body(response).data || [];
};

const hookTrigger = ({ key, event, noun, label, description, sample, outputFields = [] }) => ({
  key,
  noun,
  display: { label, description },
  operation: {
    type: "hook",
    performSubscribe: subscribe(event),
    performUnsubscribe: unsubscribe,
    perform: receive(event),
    performList: samples(event),
    sample,
    outputFields,
  },
});

module.exports = { hookTrigger, subscribe, unsubscribe, receive, samples };
