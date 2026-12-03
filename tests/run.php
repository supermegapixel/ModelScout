<?php
/**
 * Catalog merge tests against the live OpenRouter and LiteLLM payloads.
 *
 * Usage: php -d memory_limit=512M tests/run.php
 *
 * @package SMP_AI_Models
 */

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/tests/wp-shim.php';
require $root . '/includes/class-smp-normalizer.php';
require $root . '/includes/class-smp-catalog.php';
require $root . '/includes/class-smp-shortcode.php';

$failures = array();

function smp_ok(bool $cond, string $message): void {
    global $failures;
    if ($cond) {
        echo "  ok  {$message}\n";
        return;
    }
    $failures[] = $message;
    echo "  FAIL {$message}\n";
}

function smp_fetch(string $url): array {
    $context = stream_context_create(
        array(
            'http' => array(
                'timeout' => 90,
                'header'  => "User-Agent: SuperMegaPixel-AI-Models-Directory-Tests\r\nAccept: application/json\r\n",
            ),
        )
    );
    $raw = @file_get_contents($url, false, $context);
    if (! is_string($raw) || $raw === '') {
        throw new RuntimeException('Could not fetch ' . $url);
    }
    $data = json_decode($raw, true);
    if (! is_array($data)) {
        throw new RuntimeException('Invalid JSON from ' . $url);
    }
    return $data;
}

echo "Fetching OpenRouter and LiteLLM…\n";
$open_router = smp_fetch(SMP_Normalizer::OPENROUTER_URL);
$lite_llm    = smp_fetch(SMP_Normalizer::LITELLM_URL);
smp_ok(isset($open_router['data']) && is_array($open_router['data']) && count($open_router['data']) > 50, 'OpenRouter payload has a model list');
smp_ok(count($lite_llm) > 1000, 'LiteLLM payload has a registry');

$catalog = SMP_Normalizer::merge($open_router, $lite_llm, gmdate('c'));
$stats   = $catalog['stats'];
$models  = $catalog['models'];

echo "Catalog: {$stats['models']} models, {$stats['endpoints']} endpoints, {$stats['labs']} labs, {$stats['providers']} providers\n";

smp_ok($stats['models'] > 200 && $stats['models'] < 6000, 'model count is in a sane range');
smp_ok($stats['endpoints'] > $stats['models'], 'endpoints outnumber canonical models (dedup worked)');
smp_ok($stats['labs'] > 10 && $stats['providers'] > 10, 'labs and providers were detected');
smp_ok($catalog['sources']['openrouter']['used'] > 100, 'OpenRouter rows were ingested');
smp_ok($catalog['sources']['litellm']['used'] > 1000, 'LiteLLM rows were ingested');
foreach (array('chat', 'embedding', 'image', 'speech', 'transcription', 'decision') as $category) {
    smp_ok(($stats['categories'][$category] ?? 0) > 0, "category {$category} is populated");
}
smp_ok(($stats['free_models'] ?? 0) > 0, 'at least one free-tier model');
smp_ok(is_int($stats['price_spread']) && $stats['price_spread'] > 1, 'price spread is a ratio greater than 1');

$ids          = array();
$bad_prices   = array();
$dupes        = array();
$sample_hit   = false;
foreach ($models as $model) {
    $ids[] = $model['id'];
    if (str_contains((string) $model['id'], 'sample_spec')) {
        $sample_hit = true;
    }
    foreach (array('input', 'output') as $side) {
        if ($model[$side] !== null && (float) $model[$side] < 0) {
            $bad_prices[] = $model['id'] . ' ' . $side;
        }
    }
    $seen_eps = array();
    foreach ($model['endpoints'] as $endpoint) {
        $key = $endpoint['provider'] . '|' . $endpoint['id'] . '|' . (string) $endpoint['input'] . '|' . (string) $endpoint['output'];
        if (isset($seen_eps[$key])) {
            $dupes[] = $model['id'];
        }
        $seen_eps[$key] = true;
        if ($endpoint['input'] !== null && (float) $endpoint['input'] < 0) {
            $bad_prices[] = $endpoint['id'];
        }
    }
}
smp_ok(! $sample_hit, 'sample_spec is not a model');
smp_ok($bad_prices === array(), 'no negative prices');
smp_ok($dupes === array(), 'no duplicate endpoints inside a model');
smp_ok(count($ids) === count(array_unique($ids)), 'canonical model ids are unique');

$raw_mini = null;
foreach ($open_router['data'] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'openai/gpt-4o-mini') {
        $raw_mini = $row;
        break;
    }
}
smp_ok(is_array($raw_mini), 'live OpenRouter includes openai/gpt-4o-mini');

$mini = null;
foreach ($models as $model) {
    if ($model['id'] === 'openai/gpt-4o-mini' || $model['copy_id'] === 'openai/gpt-4o-mini') {
        $mini = $model;
        break;
    }
}
smp_ok(is_array($mini), 'gpt-4o-mini survived merge as one canonical model');

if (is_array($raw_mini) && is_array($mini)) {
    $expected_in  = SMP_Normalizer::per_million($raw_mini['pricing']['prompt'] ?? null);
    $expected_out = SMP_Normalizer::per_million($raw_mini['pricing']['completion'] ?? null);
    $endpoint     = null;
    foreach ($mini['endpoints'] as $candidate) {
        if ($candidate['id'] === 'openai/gpt-4o-mini') {
            $endpoint = $candidate;
            break;
        }
    }
    smp_ok(is_array($endpoint), 'OpenAI endpoint id is preserved');
    if (is_array($endpoint) && $expected_in !== null) {
        smp_ok(abs((float) $endpoint['input'] - $expected_in) < 0.000001, 'OpenAI input price matches per-million conversion of the live token price');
        smp_ok(abs((float) $endpoint['output'] - (float) $expected_out) < 0.000001, 'OpenAI output price matches per-million conversion');
        $once   = SMP_Normalizer::request_cost((float) $endpoint['input'], (float) $endpoint['output'], 'token', 1000, 500);
        $manual = ($expected_in / 1000000) * 1000 + ((float) $expected_out / 1000000) * 500;
        smp_ok($once !== null && abs($once - $manual) < 0.00000001, 'request cost for 1,000 in / 500 out matches token math');
        smp_ok(abs(($once * 1000) - ($manual * 1000)) < 0.000001, 'per-1,000-requests cost is 1,000 times one request');
    }
    smp_ok(in_array('OpenAI', $mini['providers'], true) && in_array('Azure', $mini['providers'], true), 'gpt-4o-mini merges OpenAI and Azure endpoints');
    smp_ok($mini['provider_count'] >= 2 && $mini['endpoint_count'] >= 2, 'gpt-4o-mini has multiple endpoints');
    smp_ok($mini['category'] === 'chat', 'gpt-4o-mini is chat');
    smp_ok((int) $mini['context'] >= 100000, 'gpt-4o-mini context is at least 100K');
    smp_ok(! empty($mini['capabilities']['vision']) && ! empty($mini['capabilities']['tools']), 'gpt-4o-mini keeps vision and tools');
}

smp_ok(SMP_Normalizer::per_million(-1) === null, 'negative token prices are treated as unknown');
smp_ok(abs((float) SMP_Normalizer::per_million('0.00000015') - 0.15) < 0.000001, '0.00000015 per token is $0.15 per million');
smp_ok(SMP_Normalizer::request_cost(2.0, 8.0, 'token', 500000, 250000) === 3.0, 'token formula: 0.5M at $2 plus 0.25M at $8 is $3');
smp_ok(SMP_Normalizer::request_cost(null, 0.04, 'image', 0, 5) === 0.2, 'image formula: 5 images at $0.04 is $0.20');
smp_ok(SMP_Normalizer::format_context(1048576) === '1M', 'context formats millions');
smp_ok(SMP_Normalizer::format_money(0.0) === 'Free', 'zero price formats as Free');
smp_ok(SMP_Normalizer::format_context(128000) === '128K', '128000 tokens format as 128K');
smp_ok(SMP_Normalizer::format_context(1000000) === '1M', '1000000 tokens format as 1M');
smp_ok(SMP_Normalizer::format_context(0) === '—', 'unknown context is an em dash');
smp_ok(SMP_Normalizer::format_released(1730419200) === 'Nov 2024', 'release dates format as Mon YYYY');
smp_ok(SMP_Normalizer::format_released(null) === '—', 'unknown release dates are an em dash');

$fixture = SMP_Normalizer::merge(
    array(
        'data' => array(
            array(
                'id' => 'azure/gpt-test/eastus',
                'name' => 'GPT Test',
                'created' => 1730419200,
                'context_length' => 128000,
                'pricing' => array('prompt' => '0.000001', 'completion' => '0.000002'),
            ),
            array(
                'id' => 'azure/gpt-test/westeurope',
                'name' => 'GPT Test',
                'created' => 1700000000,
                'context_length' => 200000,
                'pricing' => array('prompt' => '0.000003', 'completion' => '0.000004'),
            ),
        ),
    ),
    array(),
    '2026-01-01T00:00:00Z'
);
$fixture_model = $fixture['models'][0] ?? array();
smp_ok(count($fixture['models']) === 1, 'regional endpoints merge into one model');
smp_ok(($fixture_model['region'] ?? '') === 'US / EU', 'region column summarizes US and EU');
smp_ok((int) ($fixture_model['context'] ?? 0) === 200000, 'context column uses the largest endpoint context');
smp_ok((int) ($fixture_model['released'] ?? 0) === 1700000000, 'released column keeps the earliest date');

$snapshot = $root . '/data/catalog.json';
SMP_Catalog::publish_dir($root . '/data', $catalog);
$encoded = file_get_contents($snapshot);
smp_ok(is_string($encoded) && $encoded !== '', 'bundled catalog snapshot written');
$index_raw   = (string) file_get_contents($root . '/data/catalog-index.json');
$details_raw = (string) file_get_contents($root . '/data/catalog-details.json');
$index_data  = json_decode($index_raw, true);
$detail_data = json_decode($details_raw, true);
smp_ok(is_array($index_data) && ($index_data['version'] ?? 0) === 2, 'slim index is version 2');
smp_ok(! isset($index_data['models'][0]['description']) && ! isset($index_data['models'][0]['search']), 'slim index omits descriptions and search blobs');
smp_ok(isset($index_data['models'][0]['endpoints']), 'slim index keeps endpoints for inline expansion');
smp_ok(is_array($detail_data['descriptions'] ?? null), 'details map is keyed for lazy drawer copy');
$full_bytes  = strlen($encoded);
$index_bytes = strlen($index_raw);
$full_gzip   = strlen((string) gzencode($encoded, 9));
$index_gzip  = strlen((string) gzencode($index_raw, 9));
smp_ok($index_bytes < $full_bytes, 'slim index is smaller than catalog.json (' . $index_bytes . ' vs ' . $full_bytes . ')');
smp_ok($index_gzip < $full_gzip, 'gzipped slim index is smaller (' . $index_gzip . ' vs ' . $full_gzip . ')');
echo "catalog.json {$full_bytes} bytes, gzip {$full_gzip}; catalog-index.json {$index_bytes} bytes, gzip {$index_gzip}\n";

$split_dir = sys_get_temp_dir() . '/smp-split-' . getmypid();
@mkdir($split_dir, 0755, true);
$legacy = array(
    'version' => 1,
    'generated_at' => '2026-01-01T00:00:00Z',
    'stats' => array('models' => 1),
    'labs' => array(),
    'providers' => array('Azure'),
    'models' => array(
        array(
            'id' => 'azure/gpt-test',
            'name' => 'GPT Test',
            'lab' => 'OpenAI',
            'category' => 'chat',
            'description' => str_repeat('A long description. ', 30),
            'search' => 'should not be copied into the index',
            'context' => 128000,
            'input' => 1,
            'output' => 2,
            'providers' => array('Azure'),
            'endpoints' => array(
                array(
                    'id' => 'azure/gpt-test/eastus',
                    'provider' => 'Azure',
                    'region' => 'US',
                    'context' => 128000,
                    'input' => 1,
                    'output' => 2,
                    'source' => 'litellm',
                ),
            ),
        ),
    ),
);
file_put_contents($split_dir . '/catalog.json', json_encode($legacy));
smp_ok(! is_file($split_dir . '/catalog-index.json'), 'upgrade fixture starts without a slim index');
smp_ok(SMP_Catalog::ensure_split_beside($split_dir . '/catalog.json'), 'missing slim index is generated beside catalog.json');
$legacy_index = json_decode((string) file_get_contents($split_dir . '/catalog-index.json'), true);
$legacy_details = json_decode((string) file_get_contents($split_dir . '/catalog-details.json'), true);
smp_ok(! isset($legacy_index['models'][0]['description']) && ! isset($legacy_index['models'][0]['search']), 'generated index drops prose and search');
smp_ok(str_contains((string) ($legacy_details['descriptions']['azure/gpt-test'] ?? ''), 'long description'), 'generated details keep the description');
smp_ok(SMP_Catalog::ensure_split_beside($split_dir . '/catalog.json'), 'a second ensure leaves the existing index in place');

$loaded = SMP_Catalog::read_file($snapshot);
smp_ok(is_array($loaded) && count($loaded['models']) === count($models), 'snapshot reloads with the same model count');

$_GET['model'] = 'openai/gpt-4o-mini';
$html          = SMP_Shortcode::render();
$payload       = SMP_Catalog::payload_urls();
$catalog_url   = (string) ($payload['index'] ?? '');
$html_bytes    = strlen($html);
$json_bytes    = strlen((string) $encoded);
smp_ok(str_contains($html, 'smp-models-app'), 'shortcode root is scoped');
smp_ok(! str_contains($html, 'Compare models before the invoice arrives.'), 'hero title is not rendered');
smp_ok(! str_contains($html, 'A live directory for teams shipping on WordPress.'), 'hero intro is not rendered');
smp_ok(! str_contains($html, 'smp-hero'), 'hero wrapper is gone');
smp_ok(! str_contains($html, 'smp-kicker'), 'hero eyebrow is gone');
smp_ok(! str_contains($html, 'smp-lede'), 'hero lede is gone');
smp_ok(! str_contains($html, '<h1'), 'shortcode does not render an H1');
smp_ok((bool) preg_match('/class="smp-models-app"[^>]*>\s*<dl class="smp-stats"/', $html), 'metrics strip is the first shortcode element');
smp_ok(str_contains($html, 'No intelligent life found.'), 'empty filter copy is No intelligent life found.');
smp_ok(! str_contains($html, 'No models match those filters.'), 'old empty filter copy is gone');
$css = (string) file_get_contents($root . '/assets/css/app.css');
$js  = (string) file_get_contents($root . '/assets/js/app.js');
smp_ok(str_contains($html, '<span>Model</span>'), 'model column header is present');
smp_ok(! str_contains($html, '<span>Region</span>'), 'region column header is gone');
smp_ok(str_contains($html, '<span>Context</span>'), 'context column header is present');
smp_ok(str_contains($html, '<span>Released</span>'), 'released column header is present');
smp_ok(str_contains($html, '<span>Input</span>'), 'input column header is present');
smp_ok(str_contains($html, '<span>Output</span>'), 'output column header is present');
smp_ok(str_contains($html, '<span>ID</span>'), 'id column header is present');
smp_ok(str_contains($html, 'value="released"'), 'newest sort option is present');
smp_ok(str_contains($html, 'aria-label="Catalog grouping"'), 'models/endpoints toggle is grouped');
smp_ok(str_contains($html, 'data-view="models"') && str_contains($html, 'data-view="endpoints"'), 'models and endpoints views are both offered');
smp_ok(str_contains($html, 'id="smp-inst-1-provider"') && str_contains($html, 'id="smp-inst-1-region"'), 'provider and region filters are present');
smp_ok(str_contains($html, 'id="smp-inst-1-more"'), 'chunked list has a load-more control');
smp_ok(str_contains($html, 'indexUrl'), 'config publishes the slim index URL');
smp_ok((bool) preg_match('/\.smp-cols > span:first-child \{[^}]*text-align: left/', $css), 'model column header stays left aligned');
smp_ok((bool) preg_match('/\.smp-open \{[^}]*justify-content: flex-start/', $css), 'model title, lab, and ID stay left aligned');
smp_ok((bool) preg_match('/\.smp-open \{[^}]*align-items: center/', $css), 'model title, lab, and ID are vertically centered');
smp_ok((bool) preg_match('/\.smp-cols > span:not\(:first-child\) \{[^}]*text-align: center/', $css), 'other column headers are centered');
smp_ok(str_contains($css, 'minmax(0, 1fr) 64px 80px 80px 80px 84px'), 'six-column grid gives the extra width to Model');
smp_ok(str_contains($css, 'height: 48px'), 'directory rows stay 48px');
smp_ok(! str_contains($css, '.smp-expand') && ! str_contains($css, '.smp-subrow') && ! str_contains($css, '.smp-chevron'), 'expand chevron and sub-row CSS are gone');
smp_ok(! str_contains($js, 'smp-expand') && ! str_contains($js, 'smp-subrow'), 'expand chevron and sub-row JS are gone');
smp_ok(str_contains((string) file_get_contents($root . '/includes/class-smp-shortcode.php'), "endpoint['region']"), 'drawer still renders endpoint region');
$logo_map = SMP_Logos::map();
$logo_ids = array_values(array_unique($logo_map));
smp_ok(count($logo_ids) >= 80, 'at least 80 SVG logos are bundled');
smp_ok(SMP_Logos::symbol('OpenAI') === 'smp-logo-openai', 'OpenAI resolves to its SVG symbol');
smp_ok(SMP_Logos::symbol('Anthropic') === 'smp-logo-anthropic', 'Anthropic resolves to its SVG symbol');
smp_ok(SMP_Logos::symbol('Alibaba (Qwen)') === 'smp-logo-qwen', 'Qwen lab resolves to its SVG symbol');
smp_ok(SMP_Logos::symbol('Not A Real Lab XYZ') === null, 'unknown labs fall back to the monogram');
$sprite = (string) file_get_contents($root . '/assets/logos/sprite.svg');
smp_ok(str_contains($sprite, 'id="smp-logo-openai"'), 'sprite contains the OpenAI symbol');
smp_ok(str_contains($html, 'logoSprite'), 'shortcode publishes the local sprite URL');
smp_ok(! str_contains($html, 'cdn.jsdelivr.net') && ! str_contains($html, 'unpkg.com') && ! str_contains($sprite, 'cdn.jsdelivr.net') && ! str_contains($sprite, 'unpkg.com'), 'logos are not hotlinked');
smp_ok(str_contains($css, 'max-width: var(--smp-max-width, 1280px)'), 'app container max width defaults to 1280px');
smp_ok(str_contains($css, 'margin-inline: auto'), 'app container is centered with margin-inline');
smp_ok(! str_contains($css, '1120px'), 'old 1120px cap is gone');
smp_ok(! str_contains($css, '.smp-hero') && ! str_contains($css, '.smp-lede') && ! str_contains($css, '.smp-kicker'), 'unused hero CSS is gone');
smp_ok(! str_contains($js, 'No models match those filters.'), 'old empty filter copy is gone from JS');
smp_ok(! str_contains($html, 'FAQPage'), 'shortcode does not emit FAQPage JSON-LD');
smp_ok(! str_contains($html, 'application/ld+json'), 'shortcode does not emit JSON-LD');
smp_ok(! str_contains($html, 'smp-faq'), 'shortcode does not render an FAQ section');
smp_ok(! str_contains($html, 'How many AI models are in this directory?'), 'built-in FAQ copy is gone');
smp_ok(str_contains($html, 'Sample of the catalog'), 'SEO sample is server-rendered');
smp_ok(str_contains($html, 'Cost calculator'), 'deep link renders the detail drawer');
smp_ok(str_contains($html, 'Azure'), 'deep link includes the Azure endpoint');
smp_ok(! str_contains($html, 'id="smp-models-data"'), 'full catalog is not inlined');
smp_ok(substr_count($html, '"endpoints":') === 0, 'endpoint payloads are not embedded in the HTML');
smp_ok(str_contains($html, 'id="smp-inst-1-config"'), 'lightweight config is present');
smp_ok(str_contains($html, 'Summarize the key takeaways from this product brief.'), 'drawer snippet uses the neutral prompt');
smp_ok(! str_contains($html, 'Draft a product headline for a SuperMegaPixel client.'), 'branded drawer prompt is gone');
smp_ok(str_contains($html, '--smp-red:#b70000') && str_contains($html, '--smp-red-deep:#9e1616') && str_contains($html, '--smp-cream:#efefde'), 'default colors match v1.0.9');
smp_ok(str_contains($html, '--smp-max-width:1280px') && ! str_contains($html, '--smp-grid:'), 'default width and grid stay on the stylesheet');
smp_ok(str_contains($html, '"page":80') && str_contains($html, '"window":250') && str_contains($html, '"syncUrl":true'), 'default paging and URL sync match v1.0.9');
$defaults = SMP_Options::defaults();
smp_ok($defaults['page'] === 80 && $defaults['window'] === 250 && $defaults['sort'] === 'popular' && $defaults['view'] === 'models', 'option defaults match v1.0.9 behavior');
smp_ok($defaults['empty_text'] === 'No intelligent life found.' && $defaults['sync_interval'] === '6h' && $defaults['font'] === 'bundled', 'copy, sync, and font defaults stay put');
$clean = SMP_Options::sanitize(array(
    'primary' => 'abc',
    'page' => 2,
    'window' => 9000,
    'font' => 'comic',
    'max_width' => '999999px',
    'sort' => 'nope',
    'sync_interval' => 'weekly',
    'user_agent' => "Custom Scout\n<script>",
    'columns' => array('id', 'context', 'nope'),
));
smp_ok($clean['primary'] === '#b70000' && $clean['page'] === 10 && $clean['window'] === 5000, 'color and paging values are clamped');
smp_ok($clean['font'] === 'bundled' && $clean['max_width'] === '1280px' && $clean['sort'] === 'popular' && $clean['sync_interval'] === '6h', 'invalid choices fall back to defaults');
smp_ok($clean['columns'] === array('context', 'id') && $clean['user_agent'] === 'Custom Scout', 'columns stay ordered and the user agent is plain text');
$styled = SMP_Options::resolve(array(
    'primary' => '#112233',
    'secondary' => '#abcdef',
    'font' => 'inherit',
    'max_width' => '960px',
    'sticky_offset' => '60px',
    'chunk' => '40',
    'limit' => '100',
    'view' => 'endpoints',
    'sort' => 'name',
    'cat' => 'audio',
    'free' => '1',
    'columns' => 'context,id',
    'hide' => 'stats,tabs,regions,sort,search',
));
smp_ok($styled['lock_cat'] === 'speech' && $styled['lock_free'] === true && $styled['page'] === 40 && $styled['window'] === 100, 'shortcode locks, chunk, and limit override settings');
smp_ok($styled['show_stats'] === false && $styled['show_regions'] === false && $styled['show_sort'] === false && $styled['columns'] === array('context', 'id'), 'shortcode hide and columns override settings');
$style = SMP_Options::inline_style($styled);
smp_ok(str_contains($style, '--smp-red:#112233') && str_contains($style, '--smp-cream:#abcdef') && str_contains($style, '--smp-max-width:960px') && str_contains($style, '--smp-sticky-top:60px'), 'custom colors and lengths become CSS variables');
smp_ok(str_contains($style, '--smp-grid:minmax(0, 1fr) 64px 84px') && ! str_contains($style, '--smp-red-deep:#9e1616'), 'a custom grid and a derived deep red are emitted');
$second = SMP_Shortcode::render(array(
    'view' => 'endpoints',
    'limit' => '50',
    'hide' => 'stats',
    'columns' => 'input,output',
    'font' => 'system',
    'primary' => '#336699',
));
$third = SMP_Shortcode::render();
smp_ok(str_contains($second, 'data-instance="smp-inst-2"') && str_contains($third, 'data-instance="smp-inst-3"'), 'each shortcode gets its own instance id');
smp_ok(substr_count($second . $third, 'id="smp-inst-2-list"') === 1 && substr_count($second . $third, 'id="smp-inst-3-list"') === 1, 'list ids do not collide');
smp_ok(str_contains($second, '"window":50') && str_contains($second, '"syncUrl":false') && str_contains($third, '"syncUrl":false'), 'only the first embed syncs the URL');
smp_ok(! str_contains($second, 'smp-stats') && str_contains($second, 'is-font-system') && str_contains($second, '--smp-grid:minmax(0, 1fr) 80px 80px'), 'a second embed can hide stats and columns on its own');
smp_ok(str_contains(SMP_Options::user_agent(), 'ModelScout/'), 'a blank user agent identifies ModelScout');
smp_ok($catalog_url !== '' && str_contains($catalog_url, '/data/catalog-index.json?v='), 'index URL is the versioned slim catalog');
smp_ok(str_contains($html, $catalog_url), 'HTML exposes the versioned index URL');
smp_ok(str_contains((string) ($payload['full'] ?? ''), '/data/catalog.json?v='), 'full catalog remains available as a fallback');
smp_ok(str_contains($html, 'rel="preload"'), 'catalog is preloaded');
smp_ok(str_contains($html, 'as="fetch"'), 'preload is a fetch');
smp_ok(str_contains($html, 'crossorigin'), 'preload allows the fetch cache to match');
smp_ok($html_bytes < 100000, 'shortcode HTML stays under 100 KB (got ' . $html_bytes . ' bytes)');
echo "HTML {$html_bytes} bytes, catalog.json {$json_bytes} bytes, catalogUrl {$catalog_url}\n";

$report = array(
    'models'       => $stats['models'],
    'endpoints'    => $stats['endpoints'],
    'labs'         => $stats['labs'],
    'providers'    => $stats['providers'],
    'free_models'  => $stats['free_models'],
    'categories'   => $stats['categories'],
    'price_spread' => $stats['price_spread'],
    'min_input'    => $stats['min_input'],
    'max_input'    => $stats['max_input'],
    'generated_at' => $catalog['generated_at'],
    'sources'      => $catalog['sources'],
    'failures'     => $failures,
);
file_put_contents('/tmp/smp-models-test-report.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

$node = trim((string) shell_exec('command -v node'));
if ($node !== '') {
    $node_out = array();
    $node_code = 1;
    exec(escapeshellarg($node) . ' ' . escapeshellarg($root . '/tests/state.test.mjs'), $node_out, $node_code);
    foreach ($node_out as $line) {
        echo $line . "\n";
    }
    smp_ok($node_code === 0, 'models/endpoints filters, paging, and URL state');
} else {
    smp_ok(false, 'node is available for state tests');
}

require __DIR__ . '/test-updater.php';

echo count($failures) === 0 ? "\nAll tests passed.\n" : "\n" . count($failures) . " test(s) failed.\n";
exit(count($failures) === 0 ? 0 : 1);
