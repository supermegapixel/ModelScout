=== SuperMegaPixel AI Models Directory ===
Contributors: supermegapixel
Tags: ai, models, openai, directory, seo
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A live directory of AI models by price, context, and provider. Embed it with [smp_ai_models].

== Description ==

SuperMegaPixel AI Models Directory syncs the public OpenRouter models API and the LiteLLM pricing registry. No API key is required.

The shortcode `[smp_ai_models]` renders a searchable directory with category tabs, filters, provider comparison, and a cost calculator. Drop it on a Divi page at `/models/`. Styles are scoped under `.smp-models-app`. Add FAQs with Rank Math on the page itself.

The catalog refreshes every six hours. A bundled snapshot renders the page before the first sync. Settings → AI Models shows status and a Sync now button. WP-CLI: `wp smp-models sync`.

== Installation ==

1. Upload the plugin zip and activate it.
2. Add `[smp_ai_models]` to the page that should list models.
3. Visit Settings → AI Models and run Sync now if you want a fresh pull immediately.

== Frequently Asked Questions ==

= Does this call a paid API? =

No. Both sources are public and do not need a key.

= Where is the cache stored? =

`wp-content/uploads/smp-ai-models/catalog.json`, with sync metadata in the `smp_ai_models_sync_meta` option.

== Changelog ==

= 1.1.0 =
* Settings → AI Models can theme color, type, width, columns, and paging without changing the default directory.
* Two `[smp_ai_models]` embeds on one page keep separate filters. Shortcode attributes override the saved settings.
* The drawer code sample and the catalog User-Agent are configurable. Blank User-Agent sends ModelScout and the site home URL.

= 1.0.9 =
* The directory auto-loads 250 rows at a time. Load more brings the next 250.

= 1.0.8 =
* Removed the Region column from the directory table. Endpoint regions stay in the detail drawer.
* Removed the fold-down chevron. Compare endpoints in the drawer, or switch to the Endpoints view.

= 1.0.7 =
* The Model column header and the title, lab, and ID stay left-aligned. They are only centered vertically in the row.

= 1.0.6 =
* Model title, lab or provider, and ID sit on one line and stay left-aligned. Row height matches in Models and Endpoints.
* The list auto-loads up to 1,000 rows, then a Load more button brings the next 1,000.

= 1.0.5 =
* Added a Models / Endpoints toggle, inline provider rows, and chunked rendering.
* The table loads a slim catalog index. Descriptions load when a row is opened.
* Provider and Region filters, and the current view, can be shared as a URL.

= 1.0.4 =
* Added Region, Context, and Released columns. Headers other than Model are centered.
* Bundled lightweight SVG logos for labs and providers. Unmapped names keep the letter badge.

= 1.0.3 =
* Removed the hero eyebrow, title, and intro. The shortcode now starts with the database metrics strip so headings can live on the WordPress page.
* Capped the directory at 1280px and slimmed the stylesheet.
* Empty search and filter results now say "No intelligent life found."

= 1.0.2 =
* Removed the built-in FAQ accordion and FAQPage schema so Rank Math can own the page FAQ.
* Plugin updates now come from the supermegapixel/ModelScout GitHub repository.

= 1.0.1 =
* The model catalog is loaded from a versioned catalog.json file instead of being inlined in the page, so the HTML stays small and the JSON can be cached until the next sync.
* Plugin updates are offered through GitHub Releases on the Dashboard → Updates screen.

= 1.0.0 =
* First release.
