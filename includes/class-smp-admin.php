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
        </div>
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
