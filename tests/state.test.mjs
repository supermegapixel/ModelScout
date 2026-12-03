import { createRequire } from "node:module";

const require = createRequire(import.meta.url);
const state = require("../assets/js/state.js");

let failed = 0;
function ok(cond, message) {
  if (cond) {
    console.log("  ok  " + message);
    return;
  }
  failed += 1;
  console.log("  FAIL " + message);
}

const params = new URLSearchParams("view=endpoints&provider=DeepInfra&region=US&q=claude&sort=cheapest&free=1");
const parsed = state.parseParams(params);
ok(parsed.view === "endpoints", "view=endpoints hydrates");
ok(parsed.provider === "DeepInfra", "provider hydrates");
ok(parsed.region === "US", "region hydrates");
ok(parsed.q === "claude", "q hydrates");
ok(parsed.sort === "cheapest", "sort=cheapest hydrates");
ok(parsed.free === true, "free=1 hydrates");

const written = state.writeParams(new URLSearchParams("model=keep-me"), parsed);
ok(written.get("view") === "endpoints", "view is written");
ok(written.get("provider") === "DeepInfra", "provider is written");
ok(written.get("sort") === "cheapest", "cheapest is written");
ok(written.get("free") === "1", "free is written");
ok(written.get("model") === "keep-me", "model param is preserved");
ok(!written.has("cat"), "default category is omitted");

const defaults = state.writeParams(new URLSearchParams(), state.parseParams(new URLSearchParams()));
ok(defaults.toString() === "", "default state does not pollute the URL");
ok(state.normalizeSort("input") === "cheapest", "legacy input sort is cheapest");

const claude = {
  id: "anthropic/claude",
  name: "Claude",
  lab: "Anthropic",
  category: "chat",
  region: "US / EU",
  context: 200000,
  free: false,
  capabilities: { vision: true, reasoning: true },
  providers: ["DeepInfra", "OpenAI"],
  endpoints: [
    { id: "deepinfra/claude", provider: "DeepInfra", region: "US", context: 200000, input: 0.2, output: 0.8 },
    { id: "azure/claude", provider: "Azure", region: "EU", context: 180000, input: 0.3, output: 0.9 }
  ]
};
claude._q = state.searchBlob(claude);
const other = {
  id: "openai/gpt",
  name: "GPT",
  lab: "OpenAI",
  category: "chat",
  context: 128000,
  free: true,
  capabilities: {},
  providers: ["OpenAI"],
  endpoints: [{ id: "openai/gpt", provider: "OpenAI", region: "", context: 128000, input: 0, output: 0, free: true }]
};
other._q = state.searchBlob(other);

const filtered = {
  view: "models",
  provider: "DeepInfra",
  region: "US",
  q: "claude",
  sort: "cheapest",
  free: false,
  context: false,
  vision: false,
  reasoning: false,
  lab: "",
  cat: "all"
};
ok(state.modelMatches(claude, filtered), "model matches when one endpoint fits provider and region");
ok(!state.modelMatches(other, filtered), "unrelated model is excluded");
ok(state.endpointMatches(claude, claude.endpoints[0], filtered), "matching endpoint stays");
ok(!state.endpointMatches(claude, claude.endpoints[1], filtered), "EU endpoint is excluded by region=US");
ok(state.regionHit("US / EU", "EU"), "US / EU includes EU");
ok(state.PAGE === 80, "rows render in pages of 80");
ok(state.WINDOW === 250, "auto-load cap is 250");
ok(state.canAutoLoad(80, 250, 3274), "auto-load continues before the cap");
ok(!state.canAutoLoad(250, 250, 3274), "auto-load stops at 250 so the page can reach the bottom");
ok(!state.canAutoLoad(200, 250, 200), "auto-load stops when every match is already shown");
ok(state.raiseWindow(250) === 500, "Load more raises the cap by 250");
ok(state.raiseWindow(250, 40) === 290, "Load more can use a custom step");
ok(state.loadMoreLabel(80, 100, 40) === "Load next 20 (20 remaining)", "custom step shrinks the last page");
ok(state.loadMoreLabel(250, 3274) === "Load next 250 (3,024 remaining)", "Load more names the next batch and the remainder");
ok(state.loadMoreLabel(3250, 3274) === "Load next 24 (24 remaining)", "the last Load more batch shrinks below 250");

const page = [claude, other].slice(0, state.PAGE);
ok(page.length === 2, "a short result is not padded to a full page");

if (failed) {
  console.log(failed + " state test(s) failed");
  process.exit(1);
}
console.log("state tests passed");
