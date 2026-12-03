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

$snapshot = $root . '/data/catalog.json';
$encoded  = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
smp_ok(is_string($encoded) && file_put_contents($snapshot, $encoded) !== false, 'bundled catalog snapshot written');

$loaded = SMP_Catalog::read_file($snapshot);
smp_ok(is_array($loaded) && count($loaded['models']) === count($models), 'snapshot reloads with the same model count');

$_GET['model'] = 'openai/gpt-4o-mini';
$html          = SMP_Shortcode::render();
$catalog_url   = SMP_Catalog::versioned_url();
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
smp_ok(str_contains($css, 'max-width: 1280px'), 'app container max width is 1280px');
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
smp_ok(substr_count($html, '"endpoints"') === 0, 'endpoint payloads are not embedded in the HTML');
smp_ok(str_contains($html, 'id="smp-models-config"'), 'lightweight config is present');
smp_ok($catalog_url !== '' && str_contains($catalog_url, '/data/catalog.json?v='), 'catalogUrl is the versioned JSON path');
smp_ok(str_contains($html, $catalog_url), 'HTML exposes the versioned catalogUrl');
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

require __DIR__ . '/test-updater.php';

echo count($failures) === 0 ? "\nAll tests passed.\n" : "\n" . count($failures) . " test(s) failed.\n";
exit(count($failures) === 0 ? 0 : 1);
