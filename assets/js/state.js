/**
 * Pure catalog filters, sorting, and shareable URL state.
 * Loaded before app.js. Also required by tests/state.test.mjs.
 */
(function (root, factory) {
  var api = factory();
  if (typeof module === "object" && module.exports) {
    module.exports = api;
  }
  if (root) {
    root.SMPState = api;
  }
})(typeof globalThis !== "undefined" ? globalThis : this, function () {
  var PAGE = 80;
  var WINDOW = 250;
  var SORTS = { popular: 1, cheapest: 1, output: 1, context: 1, released: 1, name: 1 };

  function normalizeSort(value) {
    if (value === "input" || value === "cheapest") {
      return "cheapest";
    }
    return SORTS[value] ? value : "popular";
  }

  function searchBlob(model) {
    var parts = [model.name, model.lab, model.id, model.copy_id];
    (model.providers || []).forEach(function (name) {
      parts.push(name);
    });
    (model.endpoints || []).forEach(function (endpoint) {
      parts.push(endpoint.id, endpoint.provider, endpoint.region);
    });
    return parts.join(" ").toLowerCase();
  }

  function regionHit(value, wanted) {
    if (!wanted) {
      return true;
    }
    return String(value || "").split(/\s*\/\s*/).indexOf(wanted) !== -1;
  }

  function isFreePrice(amount) {
    if (amount === null || amount === undefined || amount === "") {
      return false;
    }
    var n = Number(amount);
    return isFinite(n) && Math.abs(n) < 1e-7;
  }

  function endpointIsFree(endpoint) {
    if (endpoint.free) {
      return true;
    }
    var inputFree = isFreePrice(endpoint.input);
    var outputFree = endpoint.output === null || endpoint.output === undefined || endpoint.output === "" || isFreePrice(endpoint.output);
    return inputFree && outputFree;
  }

  function textMatch(blob, query) {
    if (!query) {
      return true;
    }
    return String(blob || "").indexOf(query) !== -1;
  }

  function modelMatches(model, state) {
    if (state.lab && model.lab !== state.lab) {
      return false;
    }
    if (state.cat && state.cat !== "all" && model.category !== state.cat) {
      return false;
    }
    if (state.free && !model.free) {
      return false;
    }
    if (state.context && !(Number(model.context) >= 1000000)) {
      return false;
    }
    var caps = model.capabilities || {};
    if (state.vision && !caps.vision) {
      return false;
    }
    if (state.reasoning && !caps.reasoning) {
      return false;
    }
    if (state.provider) {
      var providers = model.providers || [];
      var found = providers.indexOf(state.provider) !== -1;
      if (!found) {
        found = (model.endpoints || []).some(function (endpoint) {
          return endpoint.provider === state.provider;
        });
      }
      if (!found) {
        return false;
      }
    }
    if (state.region) {
      var regionOk = regionHit(model.region, state.region);
      if (!regionOk) {
        regionOk = (model.endpoints || []).some(function (endpoint) {
          return regionHit(endpoint.region, state.region);
        });
      }
      if (!regionOk) {
        return false;
      }
    }
    return textMatch(model._q || searchBlob(model), String(state.q || "").trim().toLowerCase());
  }

  function endpointMatches(model, endpoint, state) {
    if (state.lab && model.lab !== state.lab) {
      return false;
    }
    if (state.cat && state.cat !== "all" && model.category !== state.cat) {
      return false;
    }
    if (state.provider && endpoint.provider !== state.provider) {
      return false;
    }
    if (state.region && !regionHit(endpoint.region, state.region)) {
      return false;
    }
    if (state.free && !endpointIsFree(endpoint)) {
      return false;
    }
    var context = Number(endpoint.context || model.context || 0);
    if (state.context && !(context >= 1000000)) {
      return false;
    }
    var caps = model.capabilities || {};
    if (state.vision && !caps.vision) {
      return false;
    }
    if (state.reasoning && !caps.reasoning) {
      return false;
    }
    var query = String(state.q || "").trim().toLowerCase();
    if (!query) {
      return true;
    }
    var blob = [endpoint.id, endpoint.provider, endpoint.region, model.name, model.lab, model.id].join(" ").toLowerCase();
    return blob.indexOf(query) !== -1;
  }

  function sortValue(record, key) {
    var model = record.model || record;
    var endpoint = record.endpoint || null;
    if (key === "cheapest") {
      var input = endpoint ? endpoint.input : model.input;
      return input === null || input === undefined || input === "" ? Infinity : Number(input);
    }
    if (key === "output") {
      var output = endpoint ? endpoint.output : model.output;
      return output === null || output === undefined || output === "" ? Infinity : Number(output);
    }
    if (key === "context") {
      var context = Number((endpoint && endpoint.context) || model.context || 0);
      return context > 0 ? -context : Infinity;
    }
    if (key === "released") {
      var released = Number(model.released) || 0;
      return released > 0 ? -released : Infinity;
    }
    return 0;
  }

  function compare(a, b, key) {
    if (key === "name") {
      var an = String((a.model || a).name || "");
      var bn = String((b.model || b).name || "");
      return an.localeCompare(bn);
    }
    if (key === "popular") {
      return (a._i || 0) - (b._i || 0);
    }
    var diff = sortValue(a, key) - sortValue(b, key);
    return diff === 0 ? (a._i || 0) - (b._i || 0) : diff;
  }

  function parseParams(params) {
    function flag(name) {
      return params.get(name) === "1";
    }
    return {
      view: params.get("view") === "endpoints" ? "endpoints" : "models",
      provider: params.get("provider") || "",
      region: params.get("region") || "",
      q: params.get("q") || "",
      sort: normalizeSort(params.get("sort") || "popular"),
      free: flag("free"),
      context: flag("context"),
      vision: flag("vision"),
      reasoning: flag("reasoning"),
      lab: params.get("lab") || "",
      cat: params.get("cat") || "all"
    };
  }

  function writeParams(params, state) {
    function set(key, value, fallback) {
      if (value && value !== fallback) {
        params.set(key, value);
      } else {
        params.delete(key);
      }
    }
    set("view", state.view, "models");
    set("provider", state.provider, "");
    set("region", state.region, "");
    set("q", state.q, "");
    set("sort", state.sort, "popular");
    set("free", state.free ? "1" : "", "");
    set("context", state.context ? "1" : "", "");
    set("vision", state.vision ? "1" : "", "");
    set("reasoning", state.reasoning ? "1" : "", "");
    set("lab", state.lab, "");
    set("cat", state.cat, "all");
    return params;
  }

  function canAutoLoad(shown, limit, total) {
    return shown < total && shown < limit;
  }

  function raiseWindow(limit, step) {
    var add = Number(step);
    if (!add || add < 1) {
      add = WINDOW;
    }
    return limit + add;
  }

  function loadMoreLabel(shown, total, step) {
    var size = Number(step);
    if (!size || size < 1) {
      size = WINDOW;
    }
    var remaining = Math.max(0, total - shown);
    var next = Math.min(size, remaining);
    return "Load next " + next.toLocaleString("en-US") + " (" + remaining.toLocaleString("en-US") + " remaining)";
  }

  return {
    PAGE: PAGE,
    WINDOW: WINDOW,
    canAutoLoad: canAutoLoad,
    raiseWindow: raiseWindow,
    loadMoreLabel: loadMoreLabel,
    searchBlob: searchBlob,
    regionHit: regionHit,
    modelMatches: modelMatches,
    endpointMatches: endpointMatches,
    endpointIsFree: endpointIsFree,
    compare: compare,
    parseParams: parseParams,
    writeParams: writeParams,
    normalizeSort: normalizeSort
  };
});
