(function () {
  var KEY = "kc_attribution";
  var NAMES = ["utm_source", "utm_medium", "utm_campaign", "utm_term", "utm_content", "gclid", "fbclid", "ttclid"];
  var store = null;

  try {
    store = window.sessionStorage;
  } catch (error) {
    store = null;
  }

  function stored() {
    if (!store) return null;
    try {
      var value = JSON.parse(store.getItem(KEY) || "null");
      return value && typeof value === "object" ? value : null;
    } catch (error) {
      return null;
    }
  }

  function externalReferrer() {
    if (!document.referrer) return "";
    try {
      return new URL(document.referrer).host !== window.location.host ? document.referrer : "";
    } catch (error) {
      return "";
    }
  }

  var page = new URLSearchParams(window.location.search);
  var params = {};
  var found = false;
  NAMES.forEach(function (name) {
    var value = page.get(name);
    if (value) {
      params[name] = value.slice(0, 200);
      found = true;
    }
  });

  var current = stored();
  var external = externalReferrer();

  if (found || (!current && external)) {
    current = { params: found ? params : current ? current.params : {}, ref: external || (current ? current.ref : ""), page: window.location.pathname, at: new Date().toISOString() };
    try {
      if (store) store.setItem(KEY, JSON.stringify(current));
    } catch (error) {
      store = null;
    }
  }

  if (!current) return;

  function decorate(url) {
    var target;
    try {
      target = new URL(url, window.location.href);
    } catch (error) {
      return url;
    }
    Object.keys(current.params || {}).forEach(function (name) {
      if (!target.searchParams.get(name)) target.searchParams.set(name, String(current.params[name]));
    });
    if (current.ref && !target.searchParams.get("kc_ref")) target.searchParams.set("kc_ref", current.ref);
    if (!target.searchParams.get("kc_page")) target.searchParams.set("kc_page", window.location.pathname);
    return target.toString();
  }

  function apply() {
    Array.prototype.forEach.call(document.querySelectorAll("iframe[data-kipucontrol-propagate]"), function (frame) {
      var next = decorate(frame.getAttribute("src") || "");
      if (next && next !== frame.getAttribute("src")) frame.setAttribute("src", next);
    });
    Array.prototype.forEach.call(document.querySelectorAll("a[data-kipucontrol-propagate]"), function (link) {
      var next = decorate(link.getAttribute("href") || "");
      if (next) link.setAttribute("href", next);
    });
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", apply);
  else apply();
})();
