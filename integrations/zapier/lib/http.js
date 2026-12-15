const DEFAULT_BASE_URL = "https://api.kipucontrol.com/api/v1";

const baseUrl = () => (process.env.API_BASE_URL || DEFAULT_BASE_URL).replace(/\/+$/, "");

const url = (path) => `${baseUrl()}${path}`;

const addAuthHeader = (request, z, bundle) => {
  const key = bundle && bundle.authData ? bundle.authData.api_key : null;
  request.headers = { Accept: "application/json", ...(request.headers || {}) };
  if (key) {
    request.headers.Authorization = `Bearer ${key}`;
  }
  return request;
};

const body = (response) => {
  if (response.data !== undefined) return response.data;
  if (response.json !== undefined) return response.json;
  try {
    return JSON.parse(response.content || "{}");
  } catch {
    return {};
  }
};

const firstFieldError = (payload) => {
  const errors = payload && payload.errors ? Object.values(payload.errors) : [];
  const first = errors.length ? errors[0] : null;
  return Array.isArray(first) ? first[0] : first;
};

const handleErrors = (response, z) => {
  if (response.status < 400) return response;
  const payload = body(response) || {};
  const message = firstFieldError(payload) || payload.message || `La API respondió ${response.status}.`;
  if (response.status === 401) {
    throw new z.errors.ExpiredAuthError(message);
  }
  if (response.status === 429) {
    throw new z.errors.ThrottledError(message, 60);
  }
  throw new z.errors.Error(message, payload.code || payload.error || "ApiError", response.status);
};

module.exports = { DEFAULT_BASE_URL, baseUrl, url, addAuthHeader, handleErrors, body };
