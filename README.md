# SuperMegaPixel AI Models Directory

WordPress plugin (`smp-ai-models-directory`) that embeds a dense, searchable AI model directory at a page such as `/models/`. It is built to sit inside a Divi layout: every style is scoped under `.smp-models-app`.

The shortcode starts with the database metrics strip, then the searchable list and a short sample. Put headings and intro copy on the WordPress page above `[smp_ai_models]`. Add FAQs with Rank Math. The browser then fetches `catalog.json` (versioned with the file’s sync time) so the full catalog can be cached until the next refresh.

Updates are published from GitHub Releases on `supermegapixel/ModelScout`. The WordPress plugin folder stays `smp-ai-models-directory`.

The catalog merges two public, keyless sources:

- [OpenRouter models](https://openrouter.ai/api/v1/models)
- [LiteLLM pricing and context registry](https://raw.githubusercontent.com/BerriAI/litellm/main/model_prices_and_context_window.json)

Models are grouped by lab and canonical name. Each row shows the lab, how many providers serve it, the context window, and the lowest input and output price. Open a row for the endpoint table, a cost calculator, and an OpenAI-compatible snippet. Shared links use `?model=<id>`.

## Install

1. Run `./build.sh` to produce `dist/smp-ai-models-directory.zip`, or zip the plugin folder yourself.
2. In WordPress, upload the zip and activate **SuperMegaPixel AI Models Directory**.
3. Create a page with the slug `models` and the shortcode `[smp_ai_models]`.
4. In Divi, put that shortcode in a full-width code or text module.

A bundled snapshot in `data/catalog.json` renders the page immediately. WordPress cron replaces it every six hours at `wp-content/uploads/smp-ai-models/catalog.json`. Sync status lives in **Settings → AI Models**, which also has a **Sync now** button.

With WP-CLI:

```bash
wp smp-models sync
```

## Local preview

PHP 8.0+ is enough. No WordPress install is required to view the directory:

```bash
php -d memory_limit=512M tests/run.php
php -S 127.0.0.1:47231 -t .
```

Open `http://127.0.0.1:47231/preview/index.php`.

`tests/run.php` fetches both live sources, checks merge, deduplication, and pricing math, and refreshes `data/catalog.json`. `./build.sh` runs the syntax checks, those tests, and writes the install zip.

Roboto and Roboto Condensed are bundled (Apache License 2.0). The plugin itself is GPL-2.0-or-later.
