<?php
/**
 * Front-end shortcode [smp_ai_models].
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-smp-logos.php';
if (! class_exists('SMP_Options')) {
    require_once __DIR__ . '/class-smp-options.php';
}

class SMP_Shortcode {

    /** @var bool */
    private static $preload_printed = false;

    /** @var int */
    private static $seq = 0;

    /** @var string */
    private static $instance = 'smp-inst-1';

    /** @var string */
    private static $prompt = 'Summarize the key takeaways from this product brief.';

    public static function register(): void {
        add_shortcode('smp_ai_models', array(self::class, 'render'));
        add_action('wp_enqueue_scripts', array(self::class, 'register_assets'));
        add_action('wp_head', array(self::class, 'print_preload'), 2);
    }

    /**
     * Early preload when the current post contains the shortcode.
     */
    public static function print_preload(): void {
        if (! function_exists('is_singular') || ! is_singular() || ! function_exists('get_post') || ! function_exists('has_shortcode')) {
            return;
        }
        $post = get_post();
        if (! $post || empty($post->post_content) || ! has_shortcode((string) $post->post_content, 'smp_ai_models')) {
            return;
        }
        echo self::preload_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup is escaped in preload_markup.
    }

    public static function preload_markup(): string {
        if (self::$preload_printed) {
            return '';
        }
        $urls = SMP_Catalog::payload_urls();
        $url  = (string) ($urls['index'] ?? '');
        if ($url === '') {
            return '';
        }
        self::$preload_printed = true;
        return '<link rel="preload" href="' . esc_url($url) . '" as="fetch" crossorigin />' . "\n";
    }

    public static function register_assets(): void {
        wp_register_style(
            'smp-ai-models',
            plugins_url('assets/css/app.css', SMP_AI_MODELS_FILE),
            array(),
            SMP_AI_MODELS_VERSION
        );
        wp_register_script(
            'smp-ai-models-state',
            plugins_url('assets/js/state.js', SMP_AI_MODELS_FILE),
            array(),
            SMP_AI_MODELS_VERSION,
            true
        );
        wp_register_script(
            'smp-ai-models',
            plugins_url('assets/js/app.js', SMP_AI_MODELS_FILE),
            array('smp-ai-models-state'),
            SMP_AI_MODELS_VERSION,
            true
        );
    }

    /**
     * @param array<string, string>|string $atts
     */
    public static function render($atts = array()): string {
        $atts = is_array($atts) ? $atts : array();
        if (! defined('SMP_PREVIEW')) {
            wp_enqueue_style('smp-ai-models');
            wp_enqueue_script('smp-ai-models');
        }
        return self::html(SMP_Catalog::load(), SMP_Options::resolve($atts));
    }

    /**
     * @param array<string, mixed> $catalog
     * @param array<string, mixed>|null $settings
     */
    public static function html(array $catalog, ?array $settings = null): string {
        $opt = is_array($settings) ? $settings : SMP_Options::get();
        self::$seq++;
        self::$instance = 'smp-inst-' . self::$seq;
        self::$prompt = (string) ($opt['snippet_prompt'] ?? self::$prompt);
        $iid = self::$instance;
        $columns = isset($opt['columns']) && is_array($opt['columns']) ? $opt['columns'] : SMP_Options::column_keys();
        $show = static function (string $key) use ($opt): bool {
            return ! empty($opt[$key]);
        };
        $classes = array('smp-models-app');
        if (($opt['font'] ?? 'bundled') === 'inherit') {
            $classes[] = 'is-font-inherit';
        } elseif (($opt['font'] ?? 'bundled') === 'system') {
            $classes[] = 'is-font-system';
        }
        if (empty($opt['sticky'])) {
            $classes[] = 'is-toolbar-static';
        }
        $active_view = ($opt['view'] ?? 'models') === 'endpoints' ? 'endpoints' : 'models';
        $active_sort = (string) ($opt['sort'] ?? 'popular');
        $active_cat = (string) ($opt['lock_cat'] ?? 'all');
        $lock_free = ! empty($opt['lock_free']);
        $stats    = is_array($catalog['stats'] ?? null) ? $catalog['stats'] : array();
        $models   = is_array($catalog['models'] ?? null) ? $catalog['models'] : array();
        $labs     = is_array($catalog['labs'] ?? null) ? $catalog['labs'] : array();
        $counts   = is_array($stats['categories'] ?? null) ? $stats['categories'] : array();
        $open     = self::find_model($models, self::requested_model());
        if (is_array($open) && empty($open['description'])) {
            $open['description'] = SMP_Catalog::description((string) ($open['id'] ?? ''));
        }
        $preview  = array_slice($models, 0, 12);
        $payload     = SMP_Catalog::payload_urls();
        $catalog_url = (string) ($payload['index'] ?? '');
        $updated  = self::updated_label((string) ($catalog['generated_at'] ?? ''));
        $spread   = isset($stats['price_spread']) && is_numeric($stats['price_spread']) ? (int) $stats['price_spread'] : null;

        ob_start();
        ?>
        <div class="<?php echo esc_attr(implode(' ', $classes)); ?>" data-smp-models data-instance="<?php echo esc_attr($iid); ?>" style="<?php echo esc_attr(SMP_Options::inline_style($opt)); ?>">
            <?php if ($show('show_stats')) : ?>
            <dl class="smp-stats">
                <div><dt>Models</dt><dd><?php echo esc_html(number_format((int) ($stats['models'] ?? 0))); ?></dd></div>
                <div><dt>Endpoints</dt><dd><?php echo esc_html(number_format((int) ($stats['endpoints'] ?? 0))); ?></dd></div>
                <div><dt>Labs</dt><dd><?php echo esc_html(number_format((int) ($stats['labs'] ?? 0))); ?></dd></div>
                <div><dt>Providers</dt><dd><?php echo esc_html(number_format((int) ($stats['providers'] ?? 0))); ?></dd></div>
                <div>
                    <dt>Price spread</dt>
                    <dd><?php echo $spread ? esc_html(number_format($spread) . '×') : '—'; ?></dd>
                    <?php if ($spread && isset($stats['min_input'], $stats['max_input'])) : ?>
                        <dd class="smp-stat-note"><?php echo esc_html(SMP_Normalizer::format_money((float) $stats['min_input']) . '–' . SMP_Normalizer::format_money((float) $stats['max_input']) . ' / 1M input'); ?></dd>
                    <?php endif; ?>
                </div>
                <div><dt>Updated</dt><dd class="smp-stat-time"><?php echo esc_html($updated); ?></dd></div>
            </dl>
            <?php endif; ?>

            <?php echo self::preload_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <noscript>
                <style>.smp-models-app .smp-skeleton{display:none !important}</style>
                <p class="smp-noscript">Search, filters, and the cost calculator need JavaScript. A sample of the catalog below stays readable.</p>
            </noscript>

            <?php if (! $models) : ?>
                <p class="smp-empty">The catalog is not on disk yet. Open Settings → AI Models and run Sync now, or wait for the six-hour refresh.</p>
            <?php else : ?>
                <?php if ($show('show_tabs')) : ?>
                <div class="smp-tabs" role="tablist" aria-label="Model category">
                    <?php foreach (self::tabs() as $key => $label) : ?>
                        <?php
                        if ($active_cat !== 'all' && $key !== $active_cat && $key !== 'all') {
                            continue;
                        }
                        $count = $key === 'all' ? (int) ($stats['models'] ?? 0) : (int) ($counts[$key] ?? 0);
                        $on = $key === $active_cat || ($active_cat === 'all' && $key === 'all');
                        ?>
                        <button type="button" class="smp-tab<?php echo $on ? ' is-active' : ''; ?>" role="tab" data-cat="<?php echo esc_attr($key); ?>" aria-selected="<?php echo $on ? 'true' : 'false'; ?>">
                            <?php echo esc_html($label); ?>
                            <span class="smp-tab-count" data-count-for="<?php echo esc_attr($key); ?>"><?php echo esc_html(number_format($count)); ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="smp-toolbar">
                    <div class="smp-view" role="group" aria-label="Catalog grouping">
                        <button type="button" class="smp-view-btn<?php echo $active_view === 'models' ? ' is-active' : ''; ?>" data-view="models" aria-pressed="<?php echo $active_view === 'models' ? 'true' : 'false'; ?>">Models</button>
                        <button type="button" class="smp-view-btn<?php echo $active_view === 'endpoints' ? ' is-active' : ''; ?>" data-view="endpoints" aria-pressed="<?php echo $active_view === 'endpoints' ? 'true' : 'false'; ?>">Endpoints</button>
                    </div>
                    <?php if ($show('show_search')) : ?>
                    <label class="smp-search">
                        <span class="smp-sr">Search models</span>
                        <input type="search" id="<?php echo esc_attr($iid); ?>-search" placeholder="Search models, labs, providers, or IDs" autocomplete="off" />
                    </label>
                    <?php endif; ?>
                    <?php if ($show('show_filters') && $show('show_chips')) : ?>
                    <div class="smp-chips" role="group" aria-label="Filters">
                        <button type="button" class="smp-chip<?php echo $lock_free ? ' is-on' : ''; ?>" data-filter="free" aria-pressed="<?php echo $lock_free ? 'true' : 'false'; ?>">Free</button>
                        <button type="button" class="smp-chip" data-filter="context" aria-pressed="false">1M+ context</button>
                        <button type="button" class="smp-chip" data-filter="vision" aria-pressed="false">Vision</button>
                        <button type="button" class="smp-chip" data-filter="reasoning" aria-pressed="false">Reasoning</button>
                    </div>
                    <?php endif; ?>
                    <?php if ($show('show_filters') && $show('show_labs')) : ?>
                    <label class="smp-select">
                        <span class="smp-sr">Lab</span>
                        <select id="<?php echo esc_attr($iid); ?>-lab" aria-label="Lab">
                            <option value="">All labs</option>
                            <?php foreach ($labs as $lab) : ?>
                                <?php if (! is_array($lab) || empty($lab['name'])) { continue; } ?>
                                <option value="<?php echo esc_attr((string) $lab['name']); ?>"><?php echo esc_html((string) $lab['name']); ?> (<?php echo esc_html(number_format((int) ($lab['count'] ?? 0))); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php endif; ?>
                    <?php if ($show('show_filters') && $show('show_providers')) : ?>
                    <label class="smp-select">
                        <span class="smp-sr">Provider</span>
                        <select id="<?php echo esc_attr($iid); ?>-provider" aria-label="Provider">
                            <option value="">All providers</option>
                        </select>
                    </label>
                    <?php endif; ?>
                    <?php if ($show('show_filters') && $show('show_regions')) : ?>
                    <label class="smp-select">
                        <span class="smp-sr">Region</span>
                        <select id="<?php echo esc_attr($iid); ?>-region" aria-label="Region">
                            <option value="">All regions</option>
                        </select>
                    </label>
                    <?php endif; ?>
                    <?php if ($show('show_sort')) : ?>
                    <label class="smp-select">
                        <span class="smp-sr">Sort</span>
                        <select id="<?php echo esc_attr($iid); ?>-sort" aria-label="Sort">
                            <?php foreach (array(
                                'popular' => 'Popular',
                                'cheapest' => 'Cheapest input',
                                'output' => 'Cheapest output',
                                'context' => 'Largest context',
                                'released' => 'Newest',
                                'name' => 'A–Z',
                            ) as $value => $label) : ?>
                                <option value="<?php echo esc_attr($value); ?>"<?php echo $active_sort === $value ? ' selected' : ''; ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php endif; ?>
                </div>

                <p class="smp-count" id="<?php echo esc_attr($iid); ?>-count" aria-live="polite">Loading the catalog…</p>
                <div class="smp-cols" aria-hidden="true">
                    <span>Model</span>
                    <?php
                    $heads = array('context' => 'Context', 'released' => 'Released', 'input' => 'Input', 'output' => 'Output', 'id' => 'ID');
                    foreach ($heads as $key => $label) :
                        if (! in_array($key, $columns, true)) {
                            continue;
                        }
                        ?>
                        <span><?php echo esc_html($label); ?></span>
                    <?php endforeach; ?>
                </div>
                <div class="smp-skeleton" id="<?php echo esc_attr($iid); ?>-skeleton" aria-hidden="true">
                    <?php for ($i = 0; $i < 6; $i++) : ?>
                        <div class="smp-skel"></div>
                    <?php endfor; ?>
                </div>
                <p class="smp-load-error" id="<?php echo esc_attr($iid); ?>-error" hidden>The model list didn’t load. <button type="button" class="smp-retry" id="<?php echo esc_attr($iid); ?>-retry">Try again</button></p>
                <div class="smp-list" id="<?php echo esc_attr($iid); ?>-list" aria-busy="true"></div>
                <div class="smp-list-foot">
                    <div id="<?php echo esc_attr($iid); ?>-sentinel" class="smp-sentinel" hidden></div>
                    <button type="button" class="smp-more" id="<?php echo esc_attr($iid); ?>-more" hidden>Load more</button>
                </div>
                <p class="smp-empty" id="<?php echo esc_attr($iid); ?>-empty" hidden><?php echo esc_html((string) ($opt['empty_text'] ?? 'No intelligent life found.')); ?></p>
                <section class="smp-seo" id="<?php echo esc_attr($iid); ?>-seo">
                    <h2>Sample of the catalog</h2>
                    <p><?php echo esc_html(sprintf('Twelve of %s models. The full comparison loads in the browser.', number_format(count($models)))); ?></p>
                    <ol>
                        <?php foreach ($preview as $model) : ?>
                            <?php if (! is_array($model)) { continue; } ?>
                            <li>
                                <?php echo esc_html((string) ($model['name'] ?? '')); ?>
                                — <?php echo esc_html((string) ($model['lab'] ?? '')); ?>,
                                <?php echo esc_html(SMP_Normalizer::format_context((int) ($model['context'] ?? 0))); ?> context,
                                input <?php echo esc_html(SMP_Normalizer::format_money(isset($model['input']) && is_numeric($model['input']) ? (float) $model['input'] : null)); ?>,
                                output <?php echo esc_html(SMP_Normalizer::format_money(isset($model['output']) && is_numeric($model['output']) ? (float) $model['output'] : null)); ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            <?php endif; ?>

            <script type="application/json" class="smp-models-config" id="<?php echo esc_attr($iid); ?>-config"><?php echo self::json_encode(array(
                'indexUrl'   => (string) ($payload['index'] ?? ''),
                'catalogUrl' => (string) ($payload['full'] ?? $catalog_url),
                'detailsUrl' => (string) ($payload['details'] ?? ''),
                'logoSprite' => SMP_Logos::sprite_url(),
                'logos'      => SMP_Logos::map(),
                'page'       => (int) ($opt['page'] ?? 80),
                'window'     => (int) ($opt['window'] ?? 250),
                'view'       => $active_view,
                'sort'       => $active_sort,
                'syncUrl'    => ! empty($opt['sync_url']) && self::$seq === 1,
                'columns'    => array_values($columns),
                'lockCat'    => $active_cat,
                'lockFree'   => $lock_free,
                'snippet'    => self::$prompt,
            )); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>

            <div class="smp-drawer-root <?php echo esc_attr(implode(' ', $classes)); ?>" id="<?php echo esc_attr($iid); ?>-drawer" style="<?php echo esc_attr(SMP_Options::inline_style($opt)); ?>" <?php echo $open ? '' : 'hidden'; ?>>
                <div class="smp-overlay" data-close-drawer></div>
                <div class="smp-drawer" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr($iid); ?>-title">
                    <button type="button" class="smp-drawer-close" data-close-drawer>Close</button>
                    <div id="<?php echo esc_attr($iid); ?>-drawer-body">
                        <?php if ($open) : ?>
                            <?php echo self::drawer_html($open); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    private static function price_html(?float $amount, string $unit): string {
        $text = SMP_Normalizer::format_money($amount);
        $hint = ($text !== '—' && $text !== 'Free') ? self::unit_hint($unit) : '';
        $class = $text === 'Free' ? 'smp-price is-free' : 'smp-price';
        $html  = '<span class="' . esc_attr($class) . '">' . esc_html($text);
        if ($hint !== '') {
            $html .= '<small>' . esc_html($hint) . '</small>';
        }
        return $html . '</span>';
    }

    /**
     * @param array<string, mixed> $model
     */
    private static function drawer_html(array $model): string {
        $unit     = (string) ($model['unit'] ?? 'token');
        $qty      = self::default_quantities($unit);
        $input    = isset($model['input']) && is_numeric($model['input']) ? (float) $model['input'] : null;
        $output   = isset($model['output']) && is_numeric($model['output']) ? (float) $model['output'] : null;
        $cost     = SMP_Normalizer::request_cost($input, $output, $unit, (float) $qty['input'], (float) $qty['output']);
        $caps     = is_array($model['capabilities'] ?? null) ? $model['capabilities'] : array();
        $chips    = array(
            'vision'    => 'Vision',
            'reasoning' => 'Reasoning',
            'tools'     => 'Tools',
            'json'      => 'JSON',
            'audio'     => 'Audio',
        );

        ob_start();
        ?>
        <p class="smp-drawer-kicker"><?php echo SMP_Logos::markup((string) ($model['lab'] ?? ''), 'smp-logo smp-logo-inline'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html((string) ($model['lab'] ?? '')); ?> · <?php echo esc_html(self::category_label((string) ($model['category'] ?? 'chat'))); ?></p>
        <h2 id="<?php echo esc_attr(self::$instance); ?>-title"><?php echo esc_html((string) ($model['name'] ?? '')); ?></h2>
        <p class="smp-drawer-id"><code><?php echo esc_html((string) ($model['copy_id'] ?? '')); ?></code>
            <button type="button" class="smp-copy" data-copy="<?php echo esc_attr((string) ($model['copy_id'] ?? '')); ?>">Copy ID</button>
        </p>
        <?php if (! empty($model['description'])) : ?>
            <p class="smp-drawer-desc"><?php echo esc_html((string) $model['description']); ?></p>
        <?php endif; ?>
        <ul class="smp-cap-list">
            <?php foreach ($chips as $key => $label) : ?>
                <?php if (! empty($caps[$key])) : ?>
                    <li><?php echo esc_html($label); ?></li>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ((int) ($model['context'] ?? 0) > 0) : ?>
                <li><?php echo esc_html(SMP_Normalizer::format_context((int) $model['context']) . ' context'); ?></li>
            <?php endif; ?>
        </ul>

        <h3>Provider endpoints</h3>
        <div class="smp-table-wrap">
            <table class="smp-table">
                <thead>
                    <tr>
                        <th>Provider</th>
                        <th>Context</th>
                        <th>Input</th>
                        <th>Output</th>
                        <th>Cache</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ((array) ($model['endpoints'] ?? array()) as $endpoint) : ?>
                        <?php if (! is_array($endpoint)) { continue; } ?>
                        <?php $eunit = (string) ($endpoint['unit'] ?? $unit); ?>
                        <tr>
                            <td>
                                <strong><?php echo SMP_Logos::markup((string) ($endpoint['provider'] ?? ''), 'smp-logo smp-logo-inline'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html((string) ($endpoint['provider'] ?? '')); ?></strong>
                                <?php if (! empty($endpoint['region'])) : ?>
                                    <span class="smp-region"><?php echo esc_html((string) $endpoint['region']); ?></span>
                                <?php endif; ?>
                                <span class="smp-endpoint-id"><?php echo self::breakable_id((string) ($endpoint['id'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                            </td>
                            <td><?php echo esc_html(SMP_Normalizer::format_context((int) ($endpoint['context'] ?? 0))); ?></td>
                            <td><?php echo self::price_html(isset($endpoint['input']) && is_numeric($endpoint['input']) ? (float) $endpoint['input'] : null, $eunit); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
                            <td><?php echo self::price_html(isset($endpoint['output']) && is_numeric($endpoint['output']) ? (float) $endpoint['output'] : null, $eunit); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
                            <td><?php echo self::price_html(isset($endpoint['cache']) && is_numeric($endpoint['cache']) ? (float) $endpoint['cache'] : null, 'token'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
                            <td><button type="button" class="smp-copy smp-copy-tiny" data-copy="<?php echo esc_attr((string) ($endpoint['id'] ?? '')); ?>">Copy</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h3>Cost calculator</h3>
        <div class="smp-calc" data-calc data-unit="<?php echo esc_attr($unit); ?>" data-input-price="<?php echo esc_attr($input === null ? '' : (string) $input); ?>" data-output-price="<?php echo esc_attr($output === null ? '' : (string) $output); ?>">
            <label><?php echo esc_html((string) $qty['in_label']); ?>
                <input type="number" min="0" step="1" value="<?php echo esc_attr((string) $qty['input']); ?>" data-calc-in />
            </label>
            <label><?php echo esc_html((string) $qty['out_label']); ?>
                <input type="number" min="0" step="1" value="<?php echo esc_attr((string) $qty['output']); ?>" data-calc-out />
            </label>
            <p class="smp-calc-result">
                <span>This request</span>
                <strong data-calc-once><?php echo esc_html(self::format_usd($cost)); ?></strong>
            </p>
            <p class="smp-calc-result">
                <span>Per 1,000 requests</span>
                <strong data-calc-bulk><?php echo esc_html(self::format_usd($cost === null ? null : $cost * 1000)); ?></strong>
            </p>
        </div>

        <h3>OpenAI-compatible snippet</h3>
        <div class="smp-code">
            <button type="button" class="smp-copy smp-copy-tiny" data-copy-target="<?php echo esc_attr(self::$instance); ?>-snippet">Copy</button>
            <pre id="<?php echo esc_attr(self::$instance); ?>-snippet"><?php echo esc_html(self::snippet($model)); ?></pre>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * @param array<string, mixed> $model
     */
    public static function snippet(array $model): string {
        $endpoints = is_array($model['endpoints'] ?? null) ? $model['endpoints'] : array();
        $chosen    = null;
        foreach ($endpoints as $endpoint) {
            if (! is_array($endpoint)) {
                continue;
            }
            if (($endpoint['source'] ?? '') === 'openrouter' || ($endpoint['source'] ?? '') === 'both') {
                $chosen = $endpoint;
                break;
            }
        }
        $id   = $chosen ? (string) $chosen['id'] : (string) ($model['copy_id'] ?? $model['id'] ?? '');
        $base = $chosen ? 'https://openrouter.ai/api/v1' : 'https://YOUR_PROVIDER_BASE/v1';
        $note = $chosen
            ? ''
            : "// This id is not on OpenRouter. Point baseURL at that provider's OpenAI-compatible API.\n";
        $category = (string) ($model['category'] ?? 'chat');
        $prompt = self::snippet_prompt_literal();

        if ($category === 'embedding') {
            return $note . <<<JS
import OpenAI from "openai";

const client = new OpenAI({
  baseURL: "{$base}",
  apiKey: process.env.OPENROUTER_API_KEY,
});

const embedding = await client.embeddings.create({
  model: "{$id}",
  input: "Brand, audience, and the offer on the page.",
});
JS;
        }

        return $note . <<<JS
import OpenAI from "openai";

const client = new OpenAI({
  baseURL: "{$base}",
  apiKey: process.env.OPENROUTER_API_KEY,
});

const completion = await client.chat.completions.create({
  model: "{$id}",
  messages: [
    { role: "user", content: "{$prompt}" },
  ],
});
JS;
    }

    /**
     * @param array<int, array<string, mixed>> $models
     * @return array<string, mixed>|null
     */
    private static function snippet_prompt_literal(): string {
        $prompt = self::$prompt !== '' ? self::$prompt : 'Summarize the key takeaways from this product brief.';
        return str_replace(array('\\', '"', "\n", "\r"), array('\\\\', '\\"', ' ', ' '), $prompt);
    }

    /**
     * @param array<int, array<string, mixed>> $models
     * @return array<string, mixed>|null
     */
    private static function find_model(array $models, string $requested): ?array {
        if ($requested === '') {
            return null;
        }
        foreach ($models as $model) {
            if (! is_array($model)) {
                continue;
            }
            if (($model['id'] ?? '') === $requested || ($model['copy_id'] ?? '') === $requested) {
                return $model;
            }
            foreach ((array) ($model['endpoints'] ?? array()) as $endpoint) {
                if (is_array($endpoint) && ($endpoint['id'] ?? '') === $requested) {
                    return $model;
                }
            }
        }
        return null;
    }

    private static function requested_model(): string {
        if (! isset($_GET['model']) || ! is_string($_GET['model'])) {
            return '';
        }
        $raw = rawurldecode(wp_unslash($_GET['model']));
        if (! preg_match('/^[A-Za-z0-9_.:~+@\\\\\/-]{1,220}$/', $raw)) {
            return '';
        }
        return $raw;
    }

    /**
     * @return array<string, string>
     */
    private static function tabs(): array {
        return array(
            'all'           => 'All',
            'chat'          => 'Chat',
            'embedding'     => 'Embedding',
            'image'         => 'Image',
            'speech'        => 'Speech',
            'transcription' => 'Transcription',
            'decision'      => 'Decision',
        );
    }

    private static function category_label(string $category): string {
        $tabs = self::tabs();
        if ($category === 'decision') {
            return 'Decision / rerank';
        }
        return $tabs[$category] ?? 'Chat';
    }

    private static function breakable_id(string $id): string {
        $parts = explode('/', $id);
        $html  = '';
        foreach ($parts as $index => $part) {
            if ($index > 0) {
                $html .= '/<wbr>';
            }
            $html .= esc_html($part);
        }
        return $html;
    }

    private static function unit_hint(string $unit): string {
        switch ($unit) {
            case 'image':
                return '/img';
            case 'minute':
                return '/min';
            case 'query':
                return '/qry';
            case 'million_chars':
                return '/1M ch';
            default:
                return '';
        }
    }

    /**
     * @return array{input: float, output: float, in_label: string, out_label: string}
     */
    private static function default_quantities(string $unit): array {
        switch ($unit) {
            case 'image':
                return array('input' => 0, 'output' => 1, 'in_label' => 'Input images', 'out_label' => 'Images');
            case 'minute':
                return array('input' => 1, 'output' => 0, 'in_label' => 'Audio minutes', 'out_label' => 'Output minutes');
            case 'query':
                return array('input' => 1, 'output' => 0, 'in_label' => 'Queries', 'out_label' => 'Extra queries');
            case 'million_chars':
                return array('input' => 1000, 'output' => 0, 'in_label' => 'Characters in', 'out_label' => 'Characters out');
            default:
                return array('input' => 1000, 'output' => 500, 'in_label' => 'Input tokens', 'out_label' => 'Output tokens');
        }
    }

    private static function format_usd(?float $amount): string {
        if ($amount === null) {
            return '—';
        }
        if (abs($amount) < 0.0000005) {
            return '$0.00';
        }
        if (abs($amount) >= 0.01) {
            return '$' . number_format($amount, 2, '.', ',');
        }
        $text = rtrim(rtrim(number_format($amount, 6, '.', ''), '0'), '.');
        return '$' . $text;
    }

    private static function updated_label(string $generated_at): string {
        $ts = strtotime($generated_at);
        if (! $ts) {
            return '—';
        }
        return gmdate('M j, Y H:i', $ts) . ' UTC';
    }

    /**
     * @param mixed $data
     */
    private static function json_encode($data): string {
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (function_exists('wp_json_encode')) {
            $json = wp_json_encode($data, $flags);
            return is_string($json) ? $json : '{}';
        }
        $json = json_encode($data, $flags);
        return is_string($json) ? $json : '{}';
    }
}
