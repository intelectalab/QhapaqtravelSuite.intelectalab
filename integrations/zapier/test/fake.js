class ZapierError extends Error {
  constructor(message, code, status) {
    super(message);
    this.code = code;
    this.status = status;
  }
}

class ExpiredAuthError extends Error {}

class ThrottledError extends Error {
  constructor(message, delay) {
    super(message);
    this.delay = delay;
  }
}

const fakeZ = (responses = {}) => {
  const calls = [];
  const z = {
    calls,
    errors: { Error: ZapierError, ExpiredAuthError, ThrottledError },
    request: async (options) => {
      calls.push(options);
      const key = `${options.method} ${options.url.replace(/^https?:\/\/[^/]+\/api\/v1/, "")}`;
      const reply = responses[key];
      if (!reply) throw new Error(`Llamada no esperada: ${key}`);
      return { status: reply.status || 200, data: reply.data };
    },
  };
  return z;
};

module.exports = { fakeZ, ZapierError, ExpiredAuthError, ThrottledError };
