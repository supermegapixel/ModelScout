(function () {
  "use strict";

  var root = document.querySelector("[data-smp-models]");
  if (!root) {
    return;
  }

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
  var rows = new Map();
  var ready = false;

  var listEl = document.getElementById("smp-list");
  var countEl = document.getElementById("smp-count");
  var emptyEl = document.getElementById("smp-empty");
  var searchEl = document.getElementById("smp-model-search");
  var labEl = document.getElementById("smp-lab");
  var sortEl = document.getElementById("smp-sort");
  var drawerRoot = document.getElementById("smp-drawer-root");
  var drawerBody = document.getElementById("smp-drawer-body");
  var activeCat = "all";
  var chips = { free: false, context: false, vision: false, reasoning: false };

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

  function matchesBase(model) {
    if (labEl && labEl.value && model.lab !== labEl.value) {
      return false;
    }
    if (chips.free && !model.free) {
      return false;
    }
    if (chips.context && !(Number(model.context) >= 1000000)) {
      return false;
    }
    if (chips.vision && !(model.capabilities && model.capabilities.vision)) {
      return false;
    }
    if (chips.reasoning && !(model.capabilities && model.capabilities.reasoning)) {
      return false;
    }
    var query = searchEl ? searchEl.value.trim().toLowerCase() : "";
    if (query && String(model.search || "").indexOf(query) === -1) {
      return false;
    }
    return true;
  }

  function sortValue(model, key) {
    if (key === "input") {
      return model.input === null || model.input === undefined ? Infinity : Number(model.input);
    }
    if (key === "output") {
      return model.output === null || model.output === undefined ? Infinity : Number(model.output);
    }
    if (key === "context") {
      return Number(model.context) > 0 ? -Number(model.context) : Infinity;
    }
    if (key === "released") {
      return Number(model.released) > 0 ? -Number(model.released) : Infinity;
    }
    return 0;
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
    var node = priceNode(amount, unit);
    return node;
  }

  function buildRow(model) {
    var article = el("article", "smp-row");
    article.dataset.id = model.id || "";
    var idWrap = el("div", "smp-row-id");
    var letterSource = model.lab || model.name || "?";
    var badge = el("span", "smp-badge");
    var logo = logoNode(model.lab) || logoNode((model.providers || [])[0]);
    if (logo) {
      badge.classList.add("smp-badge-logo");
      badge.appendChild(logo);
    } else {
      badge.textContent = String(letterSource).charAt(0).toUpperCase();
    }
    idWrap.appendChild(badge);
    var button = el("button", "smp-open");
    button.type = "button";
    button.appendChild(el("span", "smp-name", model.name || model.id || ""));
    var bits = [];
    if (model.lab) {
      bits.push(model.lab);
    }
    var providers = Number(model.provider_count) || 0;
    bits.push(providers === 1 ? "1 provider" : providers.toLocaleString("en-US") + " providers");
    var meta = el("span", "smp-meta", bits.join(" · "));
    if (model.free && Number(model.input) > 0) {
      meta.appendChild(document.createTextNode(" "));
      meta.appendChild(el("span", "smp-free-tier", "Free tier"));
    }
    button.appendChild(meta);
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

  function hydrate(catalog) {
    models = Array.isArray(catalog.models) ? catalog.models : [];
    models.forEach(function (model, index) {
      model._i = index;
    });
    byId = new Map();
    models.forEach(function (model) {
      byId.set(model.id, model);
      if (model.copy_id) {
        byId.set(model.copy_id, model);
      }
      (model.endpoints || []).forEach(function (endpoint) {
        if (endpoint && endpoint.id) {
          byId.set(endpoint.id, model);
        }
      });
    });
    rows = new Map();
    if (listEl) {
      listEl.textContent = "";
      var fragment = document.createDocumentFragment();
      models.forEach(function (model) {
        var row = buildRow(model);
        rows.set(model.id, row);
        fragment.appendChild(row);
      });
      listEl.appendChild(fragment);
      listEl.setAttribute("aria-busy", "false");
    }
    if (labEl && Array.isArray(catalog.labs)) {
      var current = labEl.value;
      labEl.textContent = "";
      var all = document.createElement("option");
      all.value = "";
      all.textContent = "All labs";
      labEl.appendChild(all);
      catalog.labs.forEach(function (lab) {
        if (!lab || !lab.name) {
          return;
        }
        var option = document.createElement("option");
        option.value = lab.name;
        option.textContent = lab.name + " (" + Number(lab.count || 0).toLocaleString("en-US") + ")";
        labEl.appendChild(option);
      });
      if (current) {
        labEl.value = current;
      }
    }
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
    apply();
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

  function loadCatalog() {
    if (!config.catalogUrl) {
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
    fetch(config.catalogUrl, { credentials: "same-origin" })
      .then(function (response) {
        if (!response.ok) {
          throw new Error("Catalog request failed");
        }
        return response.json();
      })
      .then(hydrate)
      .catch(showLoadError);
  }

  function apply() {
    if (!ready) {
      return;
    }
    var base = models.filter(matchesBase);
    var counts = { all: base.length, chat: 0, embedding: 0, image: 0, speech: 0, transcription: 0, decision: 0 };
    base.forEach(function (model) {
      if (counts[model.category] !== undefined) {
        counts[model.category] += 1;
      }
    });
    root.querySelectorAll("[data-count-for]").forEach(function (node) {
      var key = node.getAttribute("data-count-for");
      node.textContent = (counts[key] || 0).toLocaleString("en-US");
    });

    var visible = base.filter(function (model) {
      return activeCat === "all" || model.category === activeCat;
    });
    var sortKey = sortEl ? sortEl.value : "popular";
    visible.sort(function (a, b) {
      if (sortKey === "name") {
        return String(a.name).localeCompare(String(b.name));
      }
      if (sortKey === "popular") {
        return a._i - b._i;
      }
      var diff = sortValue(a, sortKey) - sortValue(b, sortKey);
      return diff === 0 ? a._i - b._i : diff;
    });

    var seen = new Set();
    visible.forEach(function (model) {
      seen.add(model.id);
      var row = rows.get(model.id);
      if (row && listEl) {
        row.hidden = false;
        listEl.appendChild(row);
      }
    });
    rows.forEach(function (row, id) {
      if (!seen.has(id)) {
        row.hidden = true;
      }
    });
    if (countEl) {
      countEl.textContent = "Showing " + visible.length.toLocaleString("en-US") + " of " + models.length.toLocaleString("en-US") + " models";
    }
    if (emptyEl) {
      emptyEl.hidden = visible.length !== 0;
    }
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
      var providerCell = document.createElement("td");
      var providerName = el("strong", "");
      var providerLogo = logoNode(endpoint.provider, "smp-logo smp-logo-inline");
      if (providerLogo) {
        providerName.appendChild(providerLogo);
      }
      providerName.appendChild(document.createTextNode(endpoint.provider || ""));
      providerCell.appendChild(providerName);
      if (endpoint.region) {
        providerCell.appendChild(el("span", "smp-region", endpoint.region));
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

  function setParam(id) {
    var url = new URL(window.location.href);
    if (id) {
      url.searchParams.set("model", id);
    } else {
      url.searchParams.delete("model");
    }
    history.pushState({ smpModel: id || "" }, "", url);
  }

  function openDrawer(id, push) {
    var model = byId.get(id);
    if (!model || !drawerRoot) {
      return;
    }
    renderDrawer(model);
    drawerRoot.hidden = false;
    document.documentElement.style.overflow = "hidden";
    var close = drawerRoot.querySelector(".smp-drawer-close");
    if (close) {
      close.focus();
    }
    if (push !== false) {
      setParam(model.id);
    }
  }

  function closeDrawer(push) {
    if (!drawerRoot) {
      return;
    }
    drawerRoot.hidden = true;
    document.documentElement.style.overflow = "";
    if (push !== false) {
      setParam("");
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

  root.addEventListener("click", function (event) {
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
    if (event.target.closest("#smp-retry")) {
      loadCatalog();
      return;
    }
    var opener = event.target.closest(".smp-open");
    if (opener) {
      var row = opener.closest(".smp-row");
      if (row) {
        openDrawer(row.dataset.id, true);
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
    searchEl.addEventListener("input", apply);
  }
  if (labEl) {
    labEl.addEventListener("change", apply);
  }
  if (sortEl) {
    sortEl.addEventListener("change", apply);
  }

  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && drawerRoot && !drawerRoot.hidden) {
      closeDrawer(true);
    }
  });

  window.addEventListener("popstate", function () {
    var id = new URL(window.location.href).searchParams.get("model");
    if (id && byId.has(id)) {
      openDrawer(id, false);
    } else {
      closeDrawer(false);
    }
  });

  var existingCalc = drawerRoot && drawerRoot.querySelector("[data-calc]");
  if (existingCalc) {
    bindCalc(existingCalc);
  }

  loadCatalog();
})();
