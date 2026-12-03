<?php
/**
 * Settings → AI Models.
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    exit;
}

class SMP_Admin {

    public static function register(): void {
        add_action('admin_menu', array(self::class, 'menu'));
        add_action('admin_post_smp_ai_models_sync', array(self::class, 'handle_sync'));
        add_action('admin_post_smp_ai_models_check_updates', array(self::class, 'handle_check_updates'));
        add_filter('plugin_action_links_' . plugin_basename(SMP_AI_MODELS_FILE), array(self::class, 'action_links'));
    }

    public static function menu(): void {
        add_options_page(
            __('AI Models', 'smp-ai-models-directory'),
            __('AI Models', 'smp-ai-models-directory'),
            'manage_options',
            'smp-ai-models',
            array(self::class, 'render_page')
        );
    }

    /**
     * @param array<int, string> $links
     * @return array<int, string>
     */
    public static function action_links(array $links): array {
        $url = admin_url('options-general.php?page=smp-ai-models');
        array_unshift(
            $links,
            '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'smp-ai-models-directory') . '</a>'
        );
        return $links;
    }

    public static function handle_sync(): void {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to sync the model catalog.', 'smp-ai-models-directory'), 403);
        }
        check_admin_referer('smp_ai_models_sync');

        $result = SMP_Sync::run();
        $url    = add_query_arg(
            array(
                'page'     => 'smp-ai-models',
                'smp-sync' => ! empty($result['ok']) ? '1' : '0',
            ),
            admin_url('options-general.php')
        );
        wp_safe_redirect($url);
        exit;
    }

    public static function handle_check_updates(): void {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to check for plugin updates.', 'smp-ai-models-directory'), 403);
        }
        check_admin_referer('smp_ai_models_check_updates');

        SMP_Updater::forget();
        delete_site_transient('update_plugins');
        if (! function_exists('wp_update_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }
        if (function_exists('wp_update_plugins')) {
            wp_update_plugins();
        } else {
            SMP_Updater::get_release(true);
        }

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page'        => 'smp-ai-models',
                    'smp-updates' => '1',
                ),
                admin_url('options-general.php')
            )
        );
        exit;
    }

    public static function render_page(): void {
        if (! current_user_can('manage_options')) {
            return;
        }

        $meta    = get_option(SMP_Catalog::OPTION, array());
        $meta    = is_array($meta) ? $meta : array();
        $catalog = SMP_Catalog::load();
        $stats   = is_array($catalog['stats'] ?? null) ? $catalog['stats'] : array();
        $next    = wp_next_scheduled('smp_ai_models_sync_event');
        $using   = is_readable(SMP_Catalog::uploads_file()) ? SMP_Catalog::uploads_file() : SMP_Catalog::bundled_path();
        $synced  = isset($_GET['smp-sync']) ? sanitize_text_field(wp_unslash($_GET['smp-sync'])) : '';
        $checked = isset($_GET['smp-updates']) ? sanitize_text_field(wp_unslash($_GET['smp-updates'])) : '';
        $release = get_transient(SMP_Updater::TRANSIENT);
        $release = is_array($release) ? $release : array();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('AI Models', 'smp-ai-models-directory'); ?></h1>
            <p><?php echo esc_html__('The directory embedded with [smp_ai_models]. Prices refresh from the public OpenRouter and LiteLLM registries. No API key is required.', 'smp-ai-models-directory'); ?></p>

            <?php if ($checked === '1') : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html__('Update check finished. If a newer release exists, install it from Dashboard → Updates.', 'smp-ai-models-directory'); ?></p></div>
            <?php endif; ?>

            <?php if ($synced === '1') : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html__('Catalog synced.', 'smp-ai-models-directory'); ?></p></div>
            <?php elseif ($synced === '0') : ?>
                <div class="notice notice-error"><p><?php echo esc_html(sprintf(
                    /* translators: %s: error message */
                    __('Sync failed. %s', 'smp-ai-models-directory'),
                    (string) ($meta['last_error'] ?? '')
                )); ?></p></div>
            <?php endif; ?>

            <?php
            $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'status';
            if (! in_array($tab, array('status', 'appearance', 'layout', 'data'), true)) {
                $tab = 'status';
            }
            $base = admin_url('options-general.php?page=smp-ai-models');
            ?>
            <nav class="nav-tab-wrapper" aria-label="<?php echo esc_attr__('AI Models settings', 'smp-ai-models-directory'); ?>">
                <a class="nav-tab<?php echo $tab === 'status' ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url($base); ?>"><?php echo esc_html__('Status', 'smp-ai-models-directory'); ?></a>
                <a class="nav-tab<?php echo $tab === 'appearance' ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url($base . '&tab=appearance'); ?>"><?php echo esc_html__('Appearance', 'smp-ai-models-directory'); ?></a>
                <a class="nav-tab<?php echo $tab === 'layout' ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url($base . '&tab=layout'); ?>"><?php echo esc_html__('Layout & Defaults', 'smp-ai-models-directory'); ?></a>
                <a class="nav-tab<?php echo $tab === 'data' ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url($base . '&tab=data'); ?>"><?php echo esc_html__('Data & Sync', 'smp-ai-models-directory'); ?></a>
            </nav>

            <?php if ($tab === 'status') : ?>
            <h2><?php echo esc_html__('Sync status', 'smp-ai-models-directory'); ?></h2>
            <table class="widefat striped" style="max-width: 820px;">
                <tbody>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Last synced', 'smp-ai-models-directory'); ?></th>
                        <td><?php echo esc_html(self::format_time($meta['last_synced'] ?? null)); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Catalog generated', 'smp-ai-models-directory'); ?></th>
                        <td><?php echo esc_html((string) ($catalog['generated_at'] ?? '—')); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Models', 'smp-ai-models-directory'); ?></th>
                        <td><?php echo esc_html(number_format_i18n((int) ($stats['models'] ?? 0))); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Endpoints', 'smp-ai-models-directory'); ?></th>
                        <td><?php echo esc_html(number_format_i18n((int) ($stats['endpoints'] ?? 0))); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Labs / providers', 'smp-ai-models-directory'); ?></th>
                        <td><?php echo esc_html(number_format_i18n((int) ($stats['labs'] ?? 0)) . ' / ' . number_format_i18n((int) ($stats['providers'] ?? 0))); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Last duration', 'smp-ai-models-directory'); ?></th>
                        <td><?php echo isset($meta['duration_ms']) ? esc_html(number_format_i18n((int) $meta['duration_ms']) . ' ms') : '—'; ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Next scheduled sync', 'smp-ai-models-directory'); ?></th>
                        <td><?php echo esc_html($next ? self::format_time($next) : __('Not scheduled', 'smp-ai-models-directory')); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Catalog file', 'smp-ai-models-directory'); ?></th>
                        <td><code><?php echo esc_html($using); ?></code></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Last error', 'smp-ai-models-directory'); ?></th>
                        <td><?php echo esc_html((string) ($meta['last_error'] ?? '') !== '' ? (string) $meta['last_error'] : __('None', 'smp-ai-models-directory')); ?></td>
                    </tr>
                </tbody>
            </table>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top: 16px;">
                <?php wp_nonce_field('smp_ai_models_sync'); ?>
                <input type="hidden" name="action" value="smp_ai_models_sync" />
                <?php submit_button(__('Sync now', 'smp-ai-models-directory'), 'primary', 'submit', false); ?>
            </form>

            <h2><?php echo esc_html__('Plugin updates', 'smp-ai-models-directory'); ?></h2>
            <p><?php echo esc_html__('Installed version', 'smp-ai-models-directory'); ?> <code><?php echo esc_html(SMP_AI_MODELS_VERSION); ?></code>.
                <?php echo esc_html__('Updates come from GitHub Releases for', 'smp-ai-models-directory'); ?>
                <a href="https://github.com/supermegapixel/ModelScout">supermegapixel/ModelScout</a>.</p>
            <table class="widefat striped" style="max-width: 820px;">
                <tbody>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Latest release', 'smp-ai-models-directory'); ?></th>
                        <td><?php echo esc_html(self::release_status($release)); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Last update check', 'smp-ai-models-directory'); ?></th>
                        <td><?php echo esc_html(self::format_time($release['fetched_at'] ?? null)); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('GitHub token', 'smp-ai-models-directory'); ?></th>
                        <td><?php echo esc_html(SMP_Updater::token() !== '' ? __('Configured in wp-config.php', 'smp-ai-models-directory') : __('Not set. Public releases work without one.', 'smp-ai-models-directory')); ?></td>
                    </tr>
                </tbody>
            </table>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top: 16px;">
                <?php wp_nonce_field('smp_ai_models_check_updates'); ?>
                <input type="hidden" name="action" value="smp_ai_models_check_updates" />
                <?php submit_button(__('Check for updates', 'smp-ai-models-directory'), 'secondary', 'submit', false); ?>
            </form>

            <h2><?php echo esc_html__('Embed the directory', 'smp-ai-models-directory'); ?></h2>
            <p><?php echo esc_html__('Add this shortcode to the WordPress page at /models/. In Divi, use a Code module or the shortcode module on a full-width row.', 'smp-ai-models-directory'); ?></p>
            <p><code>[smp_ai_models]</code></p>
            <p><?php echo esc_html__('Share a model with ?model=openai/gpt-4o-mini on that page. The detail drawer opens for that id.', 'smp-ai-models-directory'); ?></p>
            <p><?php echo esc_html__('From the server shell, WP-CLI can run the same sync: wp smp-models sync', 'smp-ai-models-directory'); ?></p>
            <?php else : ?>
                <?php self::render_settings($tab); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    private static function render_settings(string $tab): void {
        $opt = SMP_Options::get();
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>" style="max-width: 820px; margin-top: 16px;">
            <?php settings_fields('smp_ai_models'); ?>
            <input type="hidden" name="smp_ai_models_options[columns_present]" value="1" />
            <table class="form-table" role="presentation">
                <?php if ($tab === 'appearance') : ?>
                    <tr>
                        <th scope="row"><label for="smp-primary"><?php echo esc_html__('Primary color', 'smp-ai-models-directory'); ?></label></th>
                        <td><input id="smp-primary" name="smp_ai_models_options[primary]" type="color" value="<?php echo esc_attr((string) $opt['primary']); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smp-secondary"><?php echo esc_html__('Secondary / surface accent', 'smp-ai-models-directory'); ?></label></th>
                        <td><input id="smp-secondary" name="smp_ai_models_options[secondary]" type="color" value="<?php echo esc_attr((string) $opt['secondary']); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smp-font"><?php echo esc_html__('Typography', 'smp-ai-models-directory'); ?></label></th>
                        <td>
                            <select id="smp-font" name="smp_ai_models_options[font]">
                                <option value="bundled"<?php selected($opt['font'], 'bundled'); ?>><?php echo esc_html__('Bundled Roboto', 'smp-ai-models-directory'); ?></option>
                                <option value="inherit"<?php selected($opt['font'], 'inherit'); ?>><?php echo esc_html__('Inherit the host theme', 'smp-ai-models-directory'); ?></option>
                                <option value="system"<?php selected($opt['font'], 'system'); ?>><?php echo esc_html__('System sans-serif', 'smp-ai-models-directory'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smp-max-width"><?php echo esc_html__('Max width', 'smp-ai-models-directory'); ?></label></th>
                        <td><input id="smp-max-width" name="smp_ai_models_options[max_width]" type="text" class="regular-text" value="<?php echo esc_attr((string) $opt['max_width']); ?>" /></td>
                    </tr>
                <?php elseif ($tab === 'layout') : ?>
                    <tr>
                        <th scope="row"><label for="smp-page"><?php echo esc_html__('Rows per render chunk', 'smp-ai-models-directory'); ?></label></th>
                        <td><input id="smp-page" name="smp_ai_models_options[page]" type="number" min="10" max="500" value="<?php echo esc_attr((string) $opt['page']); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smp-window"><?php echo esc_html__('Auto-load cap', 'smp-ai-models-directory'); ?></label></th>
                        <td><input id="smp-window" name="smp_ai_models_options[window]" type="number" min="20" max="5000" value="<?php echo esc_attr((string) $opt['window']); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Sticky toolbar', 'smp-ai-models-directory'); ?></th>
                        <td>
                            <input type="hidden" name="smp_ai_models_options[sticky]" value="0" />
                            <label><input type="checkbox" name="smp_ai_models_options[sticky]" value="1" <?php checked(! empty($opt['sticky'])); ?> /> <?php echo esc_html__('Keep the toolbar stuck to the top of the viewport', 'smp-ai-models-directory'); ?></label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smp-sticky-offset"><?php echo esc_html__('Sticky top offset', 'smp-ai-models-directory'); ?></label></th>
                        <td><input id="smp-sticky-offset" name="smp_ai_models_options[sticky_offset]" type="text" value="<?php echo esc_attr((string) $opt['sticky_offset']); ?>" /></td>
                    </tr>
                    <?php
                    $toggles = array(
                        'show_stats' => 'Stats strip',
                        'show_tabs' => 'Category tabs',
                        'show_search' => 'Search box',
                        'show_filters' => 'Filter controls',
                        'show_labs' => 'Lab filter',
                        'show_providers' => 'Provider filter',
                        'show_regions' => 'Region filter',
                        'show_chips' => 'Quick pills',
                        'show_sort' => 'Sort dropdown',
                        'sync_url' => 'URL state sync',
                        'lock_free' => 'Free-only lock',
                    );
                    foreach ($toggles as $key => $label) :
                        ?>
                        <tr>
                            <th scope="row"><?php echo esc_html($label); ?></th>
                            <td>
                                <input type="hidden" name="smp_ai_models_options[<?php echo esc_attr($key); ?>]" value="0" />
                                <input type="checkbox" name="smp_ai_models_options[<?php echo esc_attr($key); ?>]" value="1" <?php checked(! empty($opt[$key])); ?> />
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Visible columns', 'smp-ai-models-directory'); ?></th>
                        <td>
                            <?php foreach (array('context' => 'Context', 'released' => 'Released', 'input' => 'Input', 'output' => 'Output', 'id' => 'ID') as $key => $label) : ?>
                                <label style="margin-right: 12px;"><input type="checkbox" name="smp_ai_models_options[columns][]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, (array) $opt['columns'], true)); ?> /> <?php echo esc_html($label); ?></label>
                            <?php endforeach; ?>
                            <p class="description"><?php echo esc_html__('Model is always shown.', 'smp-ai-models-directory'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smp-view"><?php echo esc_html__('Default view', 'smp-ai-models-directory'); ?></label></th>
                        <td>
                            <select id="smp-view" name="smp_ai_models_options[view]">
                                <option value="models"<?php selected($opt['view'], 'models'); ?>><?php echo esc_html__('Models', 'smp-ai-models-directory'); ?></option>
                                <option value="endpoints"<?php selected($opt['view'], 'endpoints'); ?>><?php echo esc_html__('Endpoints', 'smp-ai-models-directory'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smp-sort"><?php echo esc_html__('Default sort', 'smp-ai-models-directory'); ?></label></th>
                        <td>
                            <select id="smp-sort" name="smp_ai_models_options[sort]">
                                <?php foreach (array('popular' => 'Popular', 'cheapest' => 'Cheapest', 'output' => 'Output', 'context' => 'Context', 'released' => 'Released', 'name' => 'Name') as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>"<?php selected($opt['sort'], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smp-lock-cat"><?php echo esc_html__('Locked category', 'smp-ai-models-directory'); ?></label></th>
                        <td>
                            <select id="smp-lock-cat" name="smp_ai_models_options[lock_cat]">
                                <?php foreach (array('all' => 'All', 'chat' => 'Chat', 'embedding' => 'Embedding', 'image' => 'Image', 'speech' => 'Speech', 'transcription' => 'Transcription', 'decision' => 'Decision') as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>"<?php selected($opt['lock_cat'], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smp-empty"><?php echo esc_html__('Empty-state text', 'smp-ai-models-directory'); ?></label></th>
                        <td><input id="smp-empty" name="smp_ai_models_options[empty_text]" type="text" class="regular-text" value="<?php echo esc_attr((string) $opt['empty_text']); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smp-snippet"><?php echo esc_html__('Drawer snippet prompt', 'smp-ai-models-directory'); ?></label></th>
                        <td><input id="smp-snippet" name="smp_ai_models_options[snippet_prompt]" type="text" class="large-text" value="<?php echo esc_attr((string) $opt['snippet_prompt']); ?>" /></td>
                    </tr>
                <?php else : ?>
                    <tr>
                        <th scope="row"><label for="smp-interval"><?php echo esc_html__('Sync interval', 'smp-ai-models-directory'); ?></label></th>
                        <td>
                            <select id="smp-interval" name="smp_ai_models_options[sync_interval]">
                                <?php foreach (array('hourly' => 'Hourly', '6h' => 'Every 6 hours', 'daily' => 'Daily', 'manual' => 'Manual only') as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>"<?php selected($opt['sync_interval'], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smp-ua"><?php echo esc_html__('Custom User-Agent', 'smp-ai-models-directory'); ?></label></th>
                        <td>
                            <input id="smp-ua" name="smp_ai_models_options[user_agent]" type="text" class="large-text" value="<?php echo esc_attr((string) $opt['user_agent']); ?>" placeholder="<?php echo esc_attr(SMP_Options::user_agent()); ?>" />
                            <p class="description"><?php echo esc_html__('Leave blank to send ModelScout and this site’s home URL.', 'smp-ai-models-directory'); ?></p>
                        </td>
                    </tr>
                <?php endif; ?>
            </table>
            <?php
            foreach (array('primary', 'secondary', 'font', 'max_width', 'page', 'window', 'sticky', 'sticky_offset', 'show_stats', 'show_tabs', 'show_search', 'show_filters', 'show_labs', 'show_providers', 'show_regions', 'show_chips', 'show_sort', 'view', 'sort', 'sync_url', 'lock_cat', 'lock_free', 'empty_text', 'snippet_prompt', 'sync_interval', 'user_agent') as $keep) :
                if ($tab === 'appearance' && in_array($keep, array('primary', 'secondary', 'font', 'max_width'), true)) {
                    continue;
                }
                if ($tab === 'layout' && ! in_array($keep, array('primary', 'secondary', 'font', 'max_width', 'sync_interval', 'user_agent'), true)) {
                    continue;
                }
                if ($tab === 'data' && in_array($keep, array('sync_interval', 'user_agent'), true)) {
                    continue;
                }
                $value = $opt[$keep];
                if (is_bool($value)) {
                    echo '<input type="hidden" name="smp_ai_models_options[' . esc_attr($keep) . ']" value="' . ($value ? '1' : '0') . '" />';
                } elseif ($keep !== 'columns') {
                    echo '<input type="hidden" name="smp_ai_models_options[' . esc_attr($keep) . ']" value="' . esc_attr((string) $value) . '" />';
                }
            endforeach;
            if ($tab !== 'layout') {
                foreach ((array) $opt['columns'] as $column) {
                    echo '<input type="hidden" name="smp_ai_models_options[columns][]" value="' . esc_attr((string) $column) . '" />';
                }
            }
            submit_button(__('Save settings', 'smp-ai-models-directory'));
            ?>
        </form>
        <?php
    }

    /**
     * @param array<string, mixed> $release
     */
    private static function release_status(array $release): string {
        if ($release === array()) {
            return __('Not checked yet.', 'smp-ai-models-directory');
        }
        if ((string) ($release['error'] ?? '') !== '') {
            return (string) $release['error'];
        }
        $latest = (string) ($release['version'] ?? '');
        if ($latest === '') {
            return __('No release version was returned.', 'smp-ai-models-directory');
        }
        if (SMP_Updater::is_newer($latest, SMP_AI_MODELS_VERSION)) {
            return sprintf(
                /* translators: %s: version number */
                __('Version %s is available. Install it from Dashboard → Updates.', 'smp-ai-models-directory'),
                $latest
            );
        }
        return sprintf(
            /* translators: %s: version number */
            __('Up to date (%s).', 'smp-ai-models-directory'),
            $latest
        );
    }

    /**
     * @param mixed $timestamp
     */
    private static function format_time($timestamp): string {
        if (! is_numeric($timestamp) || (int) $timestamp <= 0) {
            return '—';
        }
        return wp_date('M j, Y g:i a', (int) $timestamp);
    }
}
