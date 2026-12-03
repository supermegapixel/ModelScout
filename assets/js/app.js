(function () {
  "use strict";

  var root = document.querySelector("[data-smp-models]");
  if (!root || !window.SMPState) {
    return;
  }
  var State = window.SMPState;

  var configNode = document.getElementById("smp-models-config");
  var config = {};
  try {
    config = JSON.parse((configNode && configNode.textContent) || "{}");
  } catch (error) {
    config = {};
  }
  var logoMap = config.logos || {};
  var logoSprite = config.logoSprite || "";

  var models = [];
  var byId = new Map();
  var filtered = [];
  var shown = 0;
  var windowLimit = State.WINDOW;
  var ready = false;
  var view = "models";
  var activeCat = "all";
  var chips = { free: false, context: false, vision: false, reasoning: false };
  var expanded = new Set();
  var detailsCache = null;
  var detailsLoading = null;
  var currentModelId = "";
  var currentEndpoint = "";

  var listEl = document.getElementById("smp-list");
  var countEl = document.getElementById("smp-count");
  var emptyEl = document.getElementById("smp-empty");
  var searchEl = document.getElementById("smp-model-search");
  var labEl = document.getElementById("smp-lab");
  var providerEl = document.getElementById("smp-provider");
  var regionEl = document.getElementById("smp-region-filter");
  var sortEl = document.getElementById("smp-sort");
  var moreBtn = document.getElementById("smp-more");
  var sentinel = document.getElementById("smp-more-sentinel");
  var drawerRoot = document.getElementById("smp-drawer-root");
  var drawerBody = document.getElementById("smp-drawer-body");

  if (drawerRoot && drawerRoot.parentNode !== document.body) {
    document.body.appendChild(drawerRoot);
  }

  function formatMoney(amount, unit) {
    if (amount === null || amount === undefined || amount === "") {
      return { text: "—", hint: "" };
    }
    var value = Number(amount);
    if (!isFinite(value)) {
      return { text: "—", hint: "" };
    }
    if (Math.abs(value) < 1e-7) {
      return { text: "Free", hint: "" };
    }
    var abs = Math.abs(value);
    var text = value.toFixed(abs >= 0.01 ? 4 : 6).replace(/0+$/, "").replace(/\.$/, "");
    if (text.indexOf(".") === -1) {
      text += ".00";
    } else if (abs >= 0.01 && text.split(".")[1].length < 2) {
      text = value.toFixed(2);
    }
    var hints = { image: "/img", minute: "/min", query: "/qry", million_chars: "/1M ch" };
    return { text: "$" + text, hint: hints[unit] || "" };
  }

  function formatContext(tokens) {
    var n = Number(tokens) || 0;
    if (n <= 0) {
      return "—";
    }
    if (n >= 1000000) {
      var millions = n / 1000000;
      if (Math.abs(millions - Math.round(millions)) < 0.05) {
        return String(Math.round(millions)) + "M";
      }
      return millions.toFixed(1) + "M";
    }
    if (n >= 1000) {
      return String(Math.round(n / 1000)) + "K";
    }
    return String(n);
  }

  function formatUsd(amount) {
    if (amount === null || amount === undefined || !isFinite(amount)) {
      return "—";
    }
    if (Math.abs(amount) < 0.0000005) {
      return "$0.00";
    }
    if (Math.abs(amount) >= 0.01) {
      return "$" + amount.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    return "$" + amount.toFixed(6).replace(/0+$/, "").replace(/\.$/, "");
  }

  function requestCost(inputPrice, outputPrice, unit, inputQty, outputQty) {
    if (inputPrice === null && outputPrice === null) {
      return null;
    }
    var input = inputPrice === null ? 0 : Number(inputPrice);
    var output = outputPrice === null ? 0 : Number(outputPrice);
    if (unit === "image" || unit === "query" || unit === "minute") {
      return inputQty * input + outputQty * output;
    }
    return (inputQty / 1000000) * input + (outputQty / 1000000) * output;
  }

  function defaultsFor(unit) {
    if (unit === "image") {
      return { input: 0, output: 1, inLabel: "Input images", outLabel: "Images" };
    }
    if (unit === "minute") {
      return { input: 1, output: 0, inLabel: "Audio minutes", outLabel: "Output minutes" };
    }
    if (unit === "query") {
      return { input: 1, output: 0, inLabel: "Queries", outLabel: "Extra queries" };
    }
    if (unit === "million_chars") {
      return { input: 1000, output: 0, inLabel: "Characters in", outLabel: "Characters out" };
    }
    return { input: 1000, output: 500, inLabel: "Input tokens", outLabel: "Output tokens" };
  }

  function formatReleased(timestamp) {
    var n = Number(timestamp);
    if (!n) {
      return "—";
    }
    var date = new Date(n * 1000);
    if (!isFinite(date.getTime())) {
      return "—";
    }
    var months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
    return months[date.getUTCMonth()] + " " + date.getUTCFullYear();
  }

  function logoKey(name) {
    return String(name || "").toLowerCase().replace(/[^a-z0-9]+/g, "");
  }

  function logoNode(name, className) {
    var id = logoMap[logoKey(name)];
    if (!id || !logoSprite) {
      return null;
    }
    var svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
    svg.setAttribute("class", className || "smp-logo");
    svg.setAttribute("aria-hidden", "true");
    svg.setAttribute("focusable", "false");
    var use = document.createElementNS("http://www.w3.org/2000/svg", "use");
    use.setAttribute("href", logoSprite + "#" + id);
    svg.appendChild(use);
    return svg;
  }

  function factCell(text, className) {
    var node = el("span", "smp-cell " + className, text);
    if (text === "—") {
      node.classList.add("is-empty");
    }
    return node;
  }

  function priceEl(amount, unit) {
    return priceNode(amount, unit);
  }

  function badgeFor(name, fallback) {
    var badge = el("span", "smp-badge");
    var logo = logoNode(name);
    if (logo) {
      badge.classList.add("smp-badge-logo");
      badge.appendChild(logo);
    } else {
      badge.textContent = String(fallback || name || "?").charAt(0).toUpperCase();
    }
    return badge;
  }

  function chevron() {
    var svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
    svg.setAttribute("viewBox", "0 0 16 16");
    svg.setAttribute("class", "smp-chevron");
    svg.setAttribute("aria-hidden", "true");
    var path = document.createElementNS("http://www.w3.org/2000/svg", "path");
    path.setAttribute("d", "M6 3.5 10.5 8 6 12.5");
    path.setAttribute("fill", "none");
    path.setAttribute("stroke", "currentColor");
    path.setAttribute("stroke-width", "1.8");
    path.setAttribute("stroke-linecap", "round");
    path.setAttribute("stroke-linejoin", "round");
    svg.appendChild(path);
    return svg;
  }

  function buildRow(model) {
    var article = el("article", "smp-row");
    article.dataset.id = model.id || "";
    var idWrap = el("div", "smp-row-id");
    var count = (model.endpoints || []).length;
    if (count >= 2) {
      var toggle = el("button", "smp-expand");
      toggle.type = "button";
      toggle.setAttribute("aria-expanded", "false");
      toggle.setAttribute("aria-label", "Expand the " + count + " providers serving " + (model.name || model.id || "this model"));
      toggle.appendChild(chevron());
      idWrap.appendChild(toggle);
    }
    idWrap.appendChild(badgeFor(model.lab || (model.providers || [])[0], model.lab || model.name));
    var button = el("button", "smp-open");
    button.type = "button";
    var title = el("span", "smp-name", model.name || model.id || "");
    title.title = model.name || model.id || "";
    button.appendChild(title);
    var meta = el("span", "smp-meta");
    if (model.lab) {
      meta.appendChild(el("span", "smp-provider-badge", model.lab));
    }
    if (count >= 2) {
      meta.appendChild(el("span", "smp-ep-count", count.toLocaleString("en-US") + " endpoints"));
    }
    if (model.free && Number(model.input) > 0) {
      meta.appendChild(el("span", "smp-free-tier", "Free tier"));
    }
    button.appendChild(meta);
    var ident = model.copy_id || model.id || "";
    var idText = el("span", "smp-id-text", ident);
    idText.title = ident;
    button.appendChild(idText);
    idWrap.appendChild(button);
    article.appendChild(idWrap);
    var facts = el("div", "smp-facts");
    facts.appendChild(factCell(model.region ? String(model.region) : "—", "smp-region"));
    facts.appendChild(factCell(formatContext(model.context), "smp-context"));
    facts.appendChild(factCell(formatReleased(model.released), "smp-released"));
    article.appendChild(facts);
    var prices = el("div", "smp-prices");
    prices.appendChild(priceEl(model.input, model.unit));
    prices.appendChild(priceEl(model.output, model.unit));
    article.appendChild(prices);
    var copy = el("button", "smp-copy", "Copy ID");
    copy.type = "button";
    copy.setAttribute("data-copy", model.copy_id || model.id || "");
    article.appendChild(copy);
    return article;
  }

  function buildEndpointRow(model, endpoint) {
    var article = el("article", "smp-row smp-endpoint-row");
    article.dataset.id = model.id || "";
    article.dataset.endpoint = endpoint.id || "";
    var idWrap = el("div", "smp-row-id");
    idWrap.appendChild(badgeFor(endpoint.provider, endpoint.provider || model.name));
    var button = el("button", "smp-open");
    button.type = "button";
    var title = el("span", "smp-name", model.name || endpoint.id || "");
    title.title = title.textContent;
    button.appendChild(title);
    var meta = el("span", "smp-meta");
    meta.appendChild(el("span", "smp-provider-badge", endpoint.provider || "Provider"));
    button.appendChild(meta);
    var ident = endpoint.id || "";
    var idText = el("span", "smp-id-text", ident);
    idText.title = ident;
    button.appendChild(idText);
    idWrap.appendChild(button);
    article.appendChild(idWrap);
    var facts = el("div", "smp-facts");
    facts.appendChild(factCell(endpoint.region ? String(endpoint.region) : "—", "smp-region"));
    facts.appendChild(factCell(formatContext(endpoint.context || model.context), "smp-context"));
    facts.appendChild(factCell(formatReleased(model.released), "smp-released"));
    article.appendChild(facts);
    var prices = el("div", "smp-prices");
    prices.appendChild(priceEl(endpoint.input, endpoint.unit || model.unit));
    prices.appendChild(priceEl(endpoint.output, endpoint.unit || model.unit));
    article.appendChild(prices);
    var copy = el("button", "smp-copy", "Copy ID");
    copy.type = "button";
    copy.setAttribute("data-copy", endpoint.id || model.copy_id || model.id || "");
    article.appendChild(copy);
    return article;
  }

  function buildSubs(model) {
    var wrap = el("div", "smp-subs");
    (model.endpoints || []).forEach(function (endpoint) {
      var row = el("div", "smp-subrow");
      var idWrap = el("div", "smp-row-id");
      idWrap.appendChild(badgeFor(endpoint.provider, endpoint.provider));
      var button = el("button", "smp-open");
      button.type = "button";
      var title = el("span", "smp-name", endpoint.provider || "Provider");
      title.title = title.textContent;
      button.appendChild(title);
      if (endpoint.id) {
        var idText = el("span", "smp-id-text", endpoint.id);
        idText.title = endpoint.id;
        button.appendChild(idText);
      }
      idWrap.appendChild(button);
      row.appendChild(idWrap);
      var facts = el("div", "smp-facts");
      facts.appendChild(factCell(endpoint.region ? String(endpoint.region) : "—", "smp-region"));
      facts.appendChild(factCell(formatContext(endpoint.context || model.context), "smp-context"));
      facts.appendChild(factCell(formatReleased(model.released), "smp-released"));
      row.appendChild(facts);
      var prices = el("div", "smp-prices");
      prices.appendChild(priceEl(endpoint.input, endpoint.unit || model.unit));
      prices.appendChild(priceEl(endpoint.output, endpoint.unit || model.unit));
      row.appendChild(prices);
      var copy = el("button", "smp-copy", "Copy ID");
      copy.type = "button";
      copy.setAttribute("data-copy", endpoint.id || "");
      row.appendChild(copy);
      row.dataset.id = model.id || "";
      row.dataset.endpoint = endpoint.id || "";
      wrap.appendChild(row);
    });
    return wrap;
  }

  function uiState() {
    return {
      view: view,
      provider: providerEl ? providerEl.value : "",
      region: regionEl ? regionEl.value : "",
      q: searchEl ? searchEl.value.trim() : "",
      sort: State.normalizeSort(sortEl ? sortEl.value : "popular"),
      free: !!chips.free,
      context: !!chips.context,
      vision: !!chips.vision,
      reasoning: !!chips.reasoning,
      lab: labEl ? labEl.value : "",
      cat: activeCat || "all"
    };
  }

  function fillSelect(select, placeholder, values, current) {
    if (!select) {
      return;
    }
    select.textContent = "";
    var all = document.createElement("option");
    all.value = "";
    all.textContent = placeholder;
    select.appendChild(all);
    values.forEach(function (value) {
      if (!value) {
        return;
      }
      var option = document.createElement("option");
      if (typeof value === "string") {
        option.value = value;
        option.textContent = value;
      } else {
        option.value = value.name;
        option.textContent = value.name + (value.count ? " (" + Number(value.count).toLocaleString("en-US") + ")" : "");
      }
      select.appendChild(option);
    });
    if (current) {
      select.value = current;
    }
  }

  function deriveRegions(list) {
    var seen = {};
    list.forEach(function (model) {
      String(model.region || "").split(/\s*\/\s*/).forEach(function (part) {
        if (part) {
          seen[part] = true;
        }
      });
      (model.endpoints || []).forEach(function (endpoint) {
        String(endpoint.region || "").split(/\s*\/\s*/).forEach(function (part) {
          if (part) {
            seen[part] = true;
          }
        });
      });
    });
    return Object.keys(seen).sort();
  }

  function compute(state) {
    var sortKey = state.sort || "popular";
    if (state.view === "endpoints") {
      var endpoints = [];
      models.forEach(function (model) {
        (model.endpoints || []).forEach(function (endpoint) {
          if (State.endpointMatches(model, endpoint, state)) {
            endpoints.push({ model: model, endpoint: endpoint, _i: model._i });
          }
        });
      });
      endpoints.sort(function (a, b) {
        return State.compare(a, b, sortKey);
      });
      return endpoints;
    }
    var list = models.filter(function (model) {
      return State.modelMatches(model, state);
    });
    list.sort(function (a, b) {
      return State.compare(a, b, sortKey);
    });
    return list;
  }

  function categoryCounts(state) {
    var open = {
      view: state.view,
      provider: state.provider,
      region: state.region,
      q: state.q,
      sort: state.sort,
      free: state.free,
      context: state.context,
      vision: state.vision,
      reasoning: state.reasoning,
      lab: state.lab,
      cat: "all"
    };
    var counts = { all: 0, chat: 0, embedding: 0, image: 0, speech: 0, transcription: 0, decision: 0 };
    if (open.view === "endpoints") {
      models.forEach(function (model) {
        (model.endpoints || []).forEach(function (endpoint) {
          if (!State.endpointMatches(model, endpoint, open)) {
            return;
          }
          counts.all += 1;
          if (counts[model.category] !== undefined) {
            counts[model.category] += 1;
          }
        });
      });
      return counts;
    }
    models.forEach(function (model) {
      if (!State.modelMatches(model, open)) {
        return;
      }
      counts.all += 1;
      if (counts[model.category] !== undefined) {
        counts[model.category] += 1;
      }
    });
    return counts;
  }

  function updateCount() {
    if (!countEl) {
      return;
    }
    var noun = view === "endpoints" ? "endpoints" : "models";
    var total = filtered.length;
    var visible = Math.min(shown, total);
    countEl.textContent = "Showing " + visible.toLocaleString("en-US") + " of " + total.toLocaleString("en-US") + " " + noun;
  }

  function paint(reset) {
    if (!listEl) {
      return;
    }
    if (reset) {
      listEl.textContent = "";
    }
    var have = listEl.querySelectorAll(":scope > .smp-row").length;
    var target = Math.min(shown, filtered.length);
    var fragment = document.createDocumentFragment();
    for (var i = have; i < target; i++) {
      var item = filtered[i];
      if (item.endpoint) {
        fragment.appendChild(buildEndpointRow(item.model, item.endpoint));
      } else {
        fragment.appendChild(buildRow(item));
        if (expanded.has(item.id)) {
          var toggle = fragment.lastChild && fragment.lastChild.querySelector(".smp-expand");
          if (toggle) {
            toggle.setAttribute("aria-expanded", "true");
          }
          fragment.appendChild(buildSubs(item));
        }
      }
    }
    listEl.appendChild(fragment);
    listEl.setAttribute("aria-busy", "false");
    if (emptyEl) {
      emptyEl.hidden = filtered.length !== 0;
    }
    updateCount();
    updateMore();
  }

  function updateMore() {
    var total = filtered.length;
    var capped = shown >= windowLimit && shown < total;
    if (moreBtn) {
      moreBtn.hidden = !capped;
      if (capped) {
        moreBtn.textContent = State.loadMoreLabel(shown, total);
      }
    }
    if (sentinel) {
      sentinel.hidden = !State.canAutoLoad(shown, windowLimit, total);
    }
  }

  function apply(skipUrl) {
    if (!ready) {
      return;
    }
    var state = uiState();
    view = state.view;
    root.querySelectorAll("[data-count-for]").forEach(function (node) {
      var counts = categoryCounts(state);
      var key = node.getAttribute("data-count-for");
      node.textContent = (counts[key] || 0).toLocaleString("en-US");
    });
    filtered = compute(state);
    windowLimit = State.WINDOW;
    shown = Math.min(State.PAGE, filtered.length, windowLimit);
    paint(true);
    if (!skipUrl) {
      syncUrl("replace");
    }
  }

  function autoLoad() {
    if (!State.canAutoLoad(shown, windowLimit, filtered.length)) {
      updateMore();
      return;
    }
    shown = Math.min(filtered.length, windowLimit, shown + State.PAGE);
    paint(false);
  }

  function onLoadMore() {
    if (shown >= filtered.length) {
      return;
    }
    windowLimit = State.raiseWindow(windowLimit);
    autoLoad();
  }

  function syncUrl(mode) {
    var url = new URL(window.location.href);
    State.writeParams(url.searchParams, uiState());
    if (currentModelId && drawerRoot && !drawerRoot.hidden) {
      url.searchParams.set("model", currentModelId);
    }
    var next = url.pathname + url.search + url.hash;
    var current = window.location.pathname + window.location.search + window.location.hash;
    if (next === current) {
      return;
    }
    if (mode === "push") {
      history.pushState({ smp: 1 }, "", url);
    } else {
      history.replaceState({ smp: 1 }, "", url);
    }
  }

  function setControls(state) {
    view = state.view;
    activeCat = state.cat || "all";
    chips.free = !!state.free;
    chips.context = !!state.context;
    chips.vision = !!state.vision;
    chips.reasoning = !!state.reasoning;
    if (searchEl) {
      searchEl.value = state.q || "";
    }
    if (labEl && state.lab) {
      labEl.value = state.lab;
    }
    if (providerEl) {
      providerEl.value = state.provider || "";
    }
    if (regionEl) {
      regionEl.value = state.region || "";
    }
    if (sortEl) {
      sortEl.value = state.sort || "popular";
    }
    root.querySelectorAll(".smp-view-btn").forEach(function (button) {
      var on = button.getAttribute("data-view") === view;
      button.classList.toggle("is-active", on);
      button.setAttribute("aria-pressed", on ? "true" : "false");
    });
    root.querySelectorAll(".smp-chip").forEach(function (chip) {
      var key = chip.getAttribute("data-filter");
      var on = !!chips[key];
      chip.classList.toggle("is-on", on);
      chip.setAttribute("aria-pressed", on ? "true" : "false");
    });
    root.querySelectorAll(".smp-tab").forEach(function (tab) {
      var on = (tab.getAttribute("data-cat") || "all") === activeCat;
      tab.classList.toggle("is-active", on);
      tab.setAttribute("aria-selected", on ? "true" : "false");
    });
  }

  function hydrate(catalog) {
    models = Array.isArray(catalog.models) ? catalog.models : [];
    models.forEach(function (model, index) {
      model._i = index;
      if (!model.endpoints) {
        model.endpoints = [];
      }
      if (!model.capabilities) {
        model.capabilities = {};
      }
      model._q = State.searchBlob(model);
    });
    byId = new Map();
    models.forEach(function (model) {
      byId.set(model.id, model);
      if (model.copy_id) {
        byId.set(model.copy_id, model);
      }
      model.endpoints.forEach(function (endpoint) {
        if (endpoint && endpoint.id) {
          byId.set(endpoint.id, model);
        }
      });
    });
    var params = State.parseParams(new URL(window.location.href).searchParams);
    fillSelect(labEl, "All labs", catalog.labs || [], params.lab);
    fillSelect(providerEl, "All providers", catalog.providers || [], params.provider);
    fillSelect(regionEl, "All regions", catalog.regions || deriveRegions(models), params.region);
    setControls(params);
    var skeleton = document.getElementById("smp-skeleton");
    if (skeleton) {
      skeleton.hidden = true;
    }
    var seo = document.getElementById("smp-seo");
    if (seo) {
      seo.hidden = true;
    }
    var error = document.getElementById("smp-load-error");
    if (error) {
      error.hidden = true;
    }
    ready = true;
    apply(true);
    syncUrl("replace");
    var initial = new URL(window.location.href).searchParams.get("model");
    if (initial && byId.has(initial)) {
      openDrawer(byId.get(initial).id, false);
    }
  }

  function showLoadError() {
    ready = false;
    var skeleton = document.getElementById("smp-skeleton");
    if (skeleton) {
      skeleton.hidden = true;
    }
    var error = document.getElementById("smp-load-error");
    if (error) {
      error.hidden = false;
    }
    if (countEl) {
      countEl.textContent = "The model list didn’t load.";
    }
    if (listEl) {
      listEl.setAttribute("aria-busy", "false");
    }
  }

  function fetchJson(url) {
    return fetch(url, { credentials: "same-origin" }).then(function (response) {
      if (!response.ok) {
        throw new Error("Catalog request failed");
      }
      return response.json();
    });
  }

  function loadCatalog() {
    var primary = config.indexUrl || config.catalogUrl;
    if (!primary) {
      showLoadError();
      return;
    }
    var skeleton = document.getElementById("smp-skeleton");
    var error = document.getElementById("smp-load-error");
    if (skeleton) {
      skeleton.hidden = false;
    }
    if (error) {
      error.hidden = true;
    }
    if (countEl && !ready) {
      countEl.textContent = "Loading the catalog…";
    }
    if (listEl) {
      listEl.setAttribute("aria-busy", "true");
    }
    fetchJson(primary)
      .then(hydrate)
      .catch(function () {
        if (config.catalogUrl && config.catalogUrl !== primary) {
          return fetchJson(config.catalogUrl).then(hydrate);
        }
        throw new Error("Catalog request failed");
      })
      .catch(showLoadError);
  }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    if (text !== undefined && text !== null) {
      node.textContent = text;
    }
    return node;
  }

  function priceNode(amount, unit) {
    var formatted = formatMoney(amount, unit);
    var node = el("span", formatted.text === "Free" ? "smp-price is-free" : "smp-price", formatted.text);
    if (formatted.hint) {
      node.appendChild(el("small", "", formatted.hint));
    }
    return node;
  }

  function snippetFor(model) {
    var endpoints = model.endpoints || [];
    var chosen = null;
    for (var i = 0; i < endpoints.length; i++) {
      if (endpoints[i].source === "openrouter" || endpoints[i].source === "both") {
        chosen = endpoints[i];
        break;
      }
    }
    var id = chosen ? chosen.id : (model.copy_id || model.id);
    var base = chosen ? "https://openrouter.ai/api/v1" : "https://YOUR_PROVIDER_BASE/v1";
    var note = chosen ? "" : "// This id is not on OpenRouter. Point baseURL at that provider's OpenAI-compatible API.\n";
    if (model.category === "embedding") {
      return note + 'import OpenAI from "openai";\n\nconst client = new OpenAI({\n  baseURL: "' + base + '",\n  apiKey: process.env.OPENROUTER_API_KEY,\n});\n\nconst embedding = await client.embeddings.create({\n  model: "' + id + '",\n  input: "Brand, audience, and the offer on the page.",\n});\n';
    }
    return note + 'import OpenAI from "openai";\n\nconst client = new OpenAI({\n  baseURL: "' + base + '",\n  apiKey: process.env.OPENROUTER_API_KEY,\n});\n\nconst completion = await client.chat.completions.create({\n  model: "' + id + '",\n  messages: [\n    { role: "user", content: "Draft a product headline for a SuperMegaPixel client." },\n  ],\n});\n';
  }

  function categoryLabel(category) {
    if (category === "decision") {
      return "Decision / rerank";
    }
    var labels = { chat: "Chat", embedding: "Embedding", image: "Image", speech: "Speech", transcription: "Transcription" };
    return labels[category] || "Chat";
  }

  function renderDrawer(model) {
    if (!drawerBody) {
      return;
    }
    drawerBody.textContent = "";
    var unit = model.unit || "token";
    var qty = defaultsFor(unit);
    var inputPrice = model.input === null || model.input === undefined ? null : Number(model.input);
    var outputPrice = model.output === null || model.output === undefined ? null : Number(model.output);

    var kicker = el("p", "smp-drawer-kicker");
    var labLogo = logoNode(model.lab, "smp-logo smp-logo-inline");
    if (labLogo) {
      kicker.appendChild(labLogo);
    }
    kicker.appendChild(document.createTextNode((model.lab || "") + " · " + categoryLabel(model.category)));
    drawerBody.appendChild(kicker);
    var title = el("h2", "", model.name || model.id);
    title.id = "smp-drawer-title";
    drawerBody.appendChild(title);

    var idRow = el("p", "smp-drawer-id");
    idRow.appendChild(el("code", "", model.copy_id || model.id));
    var copy = el("button", "smp-copy", "Copy ID");
    copy.type = "button";
    copy.setAttribute("data-copy", model.copy_id || model.id);
    idRow.appendChild(copy);
    drawerBody.appendChild(idRow);

    if (model.description) {
      drawerBody.appendChild(el("p", "smp-drawer-desc", model.description));
    }

    var caps = model.capabilities || {};
    var capList = el("ul", "smp-cap-list");
    [
      ["vision", "Vision"],
      ["reasoning", "Reasoning"],
      ["tools", "Tools"],
      ["json", "JSON"],
      ["audio", "Audio"]
    ].forEach(function (pair) {
      if (caps[pair[0]]) {
        capList.appendChild(el("li", "", pair[1]));
      }
    });
    if (Number(model.context) > 0) {
      capList.appendChild(el("li", "", formatContext(model.context) + " context"));
    }
    drawerBody.appendChild(capList);

    drawerBody.appendChild(el("h3", "", "Provider endpoints"));
    var wrap = el("div", "smp-table-wrap");
    var table = document.createElement("table");
    table.className = "smp-table";
    var thead = document.createElement("thead");
    var headRow = document.createElement("tr");
    ["Provider", "Context", "Input", "Output", "Cache", ""].forEach(function (label) {
      headRow.appendChild(el("th", "", label));
    });
    thead.appendChild(headRow);
    table.appendChild(thead);
    var tbody = document.createElement("tbody");
    (model.endpoints || []).forEach(function (endpoint) {
      var tr = document.createElement("tr");
      tr.dataset.endpointId = endpoint.id || "";
      if (currentEndpoint && endpoint.id === currentEndpoint) {
        tr.classList.add("is-current");
      }
      var providerCell = document.createElement("td");
      var providerName = el("strong", "");
      var providerLogo = logoNode(endpoint.provider, "smp-logo smp-logo-inline");
      if (providerLogo) {
        providerName.appendChild(providerLogo);
      }
      providerName.appendChild(document.createTextNode(endpoint.provider || ""));
      providerCell.appendChild(providerName);
      if (endpoint.region) {
        providerCell.appendChild(el("span", "smp-region", " " + endpoint.region));
      }
      var idSpan = el("span", "smp-endpoint-id");
      String(endpoint.id || "").split("/").forEach(function (part, index) {
        if (index > 0) {
          idSpan.appendChild(document.createTextNode("/"));
          idSpan.appendChild(document.createElement("wbr"));
        }
        idSpan.appendChild(document.createTextNode(part));
      });
      providerCell.appendChild(idSpan);
      tr.appendChild(providerCell);
      tr.appendChild(el("td", "", formatContext(endpoint.context)));
      var inCell = document.createElement("td");
      inCell.appendChild(priceNode(endpoint.input, endpoint.unit || unit));
      tr.appendChild(inCell);
      var outCell = document.createElement("td");
      outCell.appendChild(priceNode(endpoint.output, endpoint.unit || unit));
      tr.appendChild(outCell);
      var cacheCell = document.createElement("td");
      cacheCell.appendChild(priceNode(endpoint.cache, "token"));
      tr.appendChild(cacheCell);
      var copyCell = document.createElement("td");
      var endpointCopy = el("button", "smp-copy smp-copy-tiny", "Copy");
      endpointCopy.type = "button";
      endpointCopy.setAttribute("data-copy", endpoint.id || "");
      copyCell.appendChild(endpointCopy);
      tr.appendChild(copyCell);
      tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    wrap.appendChild(table);
    drawerBody.appendChild(wrap);

    drawerBody.appendChild(el("h3", "", "Cost calculator"));
    var calc = el("div", "smp-calc");
    calc.setAttribute("data-calc", "");
    calc.setAttribute("data-unit", unit);
    calc.setAttribute("data-input-price", inputPrice === null ? "" : String(inputPrice));
    calc.setAttribute("data-output-price", outputPrice === null ? "" : String(outputPrice));

    function field(label, value, attr) {
      var wrapLabel = el("label", "", label);
      var input = document.createElement("input");
      input.type = "number";
      input.min = "0";
      input.step = "1";
      input.value = String(value);
      input.setAttribute(attr, "");
      wrapLabel.appendChild(input);
      return wrapLabel;
    }
    calc.appendChild(field(qty.inLabel, qty.input, "data-calc-in"));
    calc.appendChild(field(qty.outLabel, qty.output, "data-calc-out"));
    var once = el("p", "smp-calc-result");
    once.appendChild(el("span", "", "This request"));
    once.appendChild(el("strong", "", ""));
    once.querySelector("strong").setAttribute("data-calc-once", "");
    var bulk = el("p", "smp-calc-result");
    bulk.appendChild(el("span", "", "Per 1,000 requests"));
    bulk.appendChild(el("strong", "", ""));
    bulk.querySelector("strong").setAttribute("data-calc-bulk", "");
    calc.appendChild(once);
    calc.appendChild(bulk);
    drawerBody.appendChild(calc);
    bindCalc(calc);

    drawerBody.appendChild(el("h3", "", "OpenAI-compatible snippet"));
    var codeWrap = el("div", "smp-code");
    var codeCopy = el("button", "smp-copy smp-copy-tiny", "Copy");
    codeCopy.type = "button";
    codeCopy.setAttribute("data-copy-target", "smp-snippet");
    var pre = el("pre", "", snippetFor(model));
    pre.id = "smp-snippet";
    codeWrap.appendChild(codeCopy);
    codeWrap.appendChild(pre);
    drawerBody.appendChild(codeWrap);

    var current = drawerBody.querySelector("tr.is-current");
    if (current && current.scrollIntoView) {
      current.scrollIntoView({ block: "nearest" });
    }
  }

  function bindCalc(calc) {
    var unit = calc.getAttribute("data-unit") || "token";
    var inputPrice = calc.getAttribute("data-input-price");
    var outputPrice = calc.getAttribute("data-output-price");
    inputPrice = inputPrice === "" ? null : Number(inputPrice);
    outputPrice = outputPrice === "" ? null : Number(outputPrice);
    var inField = calc.querySelector("[data-calc-in]");
    var outField = calc.querySelector("[data-calc-out]");
    var once = calc.querySelector("[data-calc-once]");
    var bulk = calc.querySelector("[data-calc-bulk]");
    function update() {
      var cost = requestCost(inputPrice, outputPrice, unit, Number(inField.value) || 0, Number(outField.value) || 0);
      once.textContent = formatUsd(cost);
      bulk.textContent = formatUsd(cost === null ? null : cost * 1000);
    }
    inField.addEventListener("input", update);
    outField.addEventListener("input", update);
    update();
  }

  function ensureDetails(model) {
    if (model.description) {
      return Promise.resolve(model);
    }
    if (detailsCache) {
      if (detailsCache[model.id]) {
        model.description = detailsCache[model.id];
      }
      return Promise.resolve(model);
    }
    if (!config.detailsUrl) {
      return Promise.resolve(model);
    }
    if (!detailsLoading) {
      detailsLoading = fetchJson(config.detailsUrl)
        .then(function (data) {
          detailsCache = (data && data.descriptions) || {};
          return detailsCache;
        })
        .catch(function () {
          detailsCache = {};
          return detailsCache;
        });
    }
    return detailsLoading.then(function (map) {
      if (map[model.id]) {
        model.description = map[model.id];
      }
      return model;
    });
  }

  function openDrawer(id, push, endpointId) {
    var model = byId.get(id);
    if (!model || !drawerRoot) {
      return;
    }
    currentModelId = model.id;
    currentEndpoint = endpointId || "";
    var hadDescription = !!model.description;
    renderDrawer(model);
    drawerRoot.hidden = false;
    document.documentElement.style.overflow = "hidden";
    var close = drawerRoot.querySelector(".smp-drawer-close");
    if (close && push !== false) {
      close.focus();
    }
    if (push !== false) {
      syncUrl("push");
    }
    if (!hadDescription) {
      ensureDetails(model).then(function () {
        if (currentModelId === model.id && model.description && drawerRoot && !drawerRoot.hidden) {
          renderDrawer(model);
        }
      });
    }
  }

  function closeDrawer(push) {
    if (!drawerRoot) {
      return;
    }
    drawerRoot.hidden = true;
    currentModelId = "";
    currentEndpoint = "";
    document.documentElement.style.overflow = "";
    if (push !== false) {
      var url = new URL(window.location.href);
      url.searchParams.delete("model");
      history.pushState({ smp: 1 }, "", url);
    }
  }

  async function copyText(text, button) {
    try {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        await navigator.clipboard.writeText(text);
      } else {
        throw new Error("clipboard");
      }
    } catch (error) {
      var area = document.createElement("textarea");
      area.value = text;
      document.body.appendChild(area);
      area.select();
      document.execCommand("copy");
      area.remove();
    }
    var previous = button.textContent;
    button.textContent = "Copied";
    button.classList.add("is-copied");
    window.setTimeout(function () {
      button.textContent = previous;
      button.classList.remove("is-copied");
    }, 1400);
  }

  function toggleExpand(button) {
    var row = button.closest(".smp-row");
    if (!row) {
      return;
    }
    var id = row.dataset.id;
    var open = button.getAttribute("aria-expanded") === "true";
    if (open) {
      expanded.delete(id);
      button.setAttribute("aria-expanded", "false");
      var next = row.nextElementSibling;
      if (next && next.classList.contains("smp-subs")) {
        next.remove();
      }
      return;
    }
    expanded.add(id);
    button.setAttribute("aria-expanded", "true");
    var model = byId.get(id);
    if (model) {
      row.insertAdjacentElement("afterend", buildSubs(model));
    }
  }

  root.addEventListener("click", function (event) {
    var expand = event.target.closest(".smp-expand");
    if (expand) {
      event.preventDefault();
      event.stopPropagation();
      toggleExpand(expand);
      return;
    }
    var viewBtn = event.target.closest(".smp-view-btn");
    if (viewBtn) {
      view = viewBtn.getAttribute("data-view") === "endpoints" ? "endpoints" : "models";
      root.querySelectorAll(".smp-view-btn").forEach(function (button) {
        var on = button === viewBtn;
        button.classList.toggle("is-active", on);
        button.setAttribute("aria-pressed", on ? "true" : "false");
      });
      apply();
      return;
    }
    var tab = event.target.closest(".smp-tab");
    if (tab) {
      activeCat = tab.getAttribute("data-cat") || "all";
      root.querySelectorAll(".smp-tab").forEach(function (node) {
        var on = node === tab;
        node.classList.toggle("is-active", on);
        node.setAttribute("aria-selected", on ? "true" : "false");
      });
      apply();
      return;
    }
    var chip = event.target.closest(".smp-chip");
    if (chip) {
      var key = chip.getAttribute("data-filter");
      chips[key] = !chips[key];
      chip.classList.toggle("is-on", chips[key]);
      chip.setAttribute("aria-pressed", chips[key] ? "true" : "false");
      apply();
      return;
    }
    var copy = event.target.closest(".smp-copy");
    if (copy) {
      event.stopPropagation();
      var target = copy.getAttribute("data-copy-target");
      var text = copy.getAttribute("data-copy") || "";
      if (target) {
        var node = document.getElementById(target);
        text = node ? node.textContent : text;
      }
      copyText(text, copy);
      return;
    }
    if (event.target.closest("#smp-more")) {
      event.preventDefault();
      onLoadMore();
      return;
    }
    if (event.target.closest("#smp-retry")) {
      loadCatalog();
      return;
    }
    var opener = event.target.closest(".smp-open");
    if (opener) {
      var row = opener.closest(".smp-row, .smp-subrow");
      if (row && row.dataset.id) {
        openDrawer(row.dataset.id, true, row.dataset.endpoint || "");
      }
    }
  });

  if (drawerRoot) {
    drawerRoot.addEventListener("click", function (event) {
      if (event.target.closest("[data-close-drawer]")) {
        closeDrawer(true);
        return;
      }
      var copy = event.target.closest(".smp-copy");
      if (!copy) {
        return;
      }
      var target = copy.getAttribute("data-copy-target");
      var text = copy.getAttribute("data-copy") || "";
      if (target) {
        var node = document.getElementById(target);
        text = node ? node.textContent : text;
      }
      copyText(text, copy);
    });
  }

  if (searchEl) {
    searchEl.addEventListener("input", function () {
      apply();
    });
  }
  [labEl, providerEl, regionEl, sortEl].forEach(function (select) {
    if (select) {
      select.addEventListener("change", function () {
        apply();
      });
    }
  });

  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && drawerRoot && !drawerRoot.hidden) {
      closeDrawer(true);
    }
  });

  window.addEventListener("popstate", function () {
    if (!ready) {
      return;
    }
    setControls(State.parseParams(new URL(window.location.href).searchParams));
    apply(true);
    var id = new URL(window.location.href).searchParams.get("model");
    if (id && byId.has(id)) {
      openDrawer(byId.get(id).id, false);
    } else {
      closeDrawer(false);
    }
  });

  if (sentinel && "IntersectionObserver" in window) {
    var observer = new IntersectionObserver(function (entries) {
      if (!entries[0] || !entries[0].isIntersecting) {
        return;
      }
      if (!State.canAutoLoad(shown, windowLimit, filtered.length)) {
        return;
      }
      autoLoad();
    }, { rootMargin: "240px" });
    observer.observe(sentinel);
  }

  var existingCalc = drawerRoot && drawerRoot.querySelector("[data-calc]");
  if (existingCalc) {
    bindCalc(existingCalc);
  }

  loadCatalog();
})();
