<?php
/**
 * Plugin Name: SuperMegaPixel AI Models Directory
 * Plugin URI: https://supermegapixel.com/models/
 * Description: A live directory of AI models — price, context, and provider endpoints — embedded with [smp_ai_models]. Syncs from OpenRouter and LiteLLM. No API key required.
 * Version: 1.0.4
 * Author: SuperMegaPixel
 * Author URI: https://supermegapixel.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: smp-ai-models-directory
 * Requires at least: 6.0
 * Requires PHP: 8.0
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    exit;
}

define('SMP_AI_MODELS_VERSION', '1.0.4');
define('SMP_AI_MODELS_FILE', __FILE__);
define('SMP_AI_MODELS_DIR', plugin_dir_path(__FILE__));

require_once SMP_AI_MODELS_DIR . 'includes/class-smp-normalizer.php';
require_once SMP_AI_MODELS_DIR . 'includes/class-smp-catalog.php';
require_once SMP_AI_MODELS_DIR . 'includes/class-smp-sync.php';
require_once SMP_AI_MODELS_DIR . 'includes/class-smp-shortcode.php';
require_once SMP_AI_MODELS_DIR . 'includes/class-smp-admin.php';
require_once SMP_AI_MODELS_DIR . 'includes/class-smp-updater.php';

add_filter(
    'cron_schedules',
    static function (array $schedules): array {
        $schedules['smp_six_hours'] = array(
            'interval' => 6 * HOUR_IN_SECONDS,
            'display'  => __('Every 6 hours', 'smp-ai-models-directory'),
        );
        return $schedules;
    }
);

add_action('smp_ai_models_sync_event', array('SMP_Sync', 'run'));

add_action(
    'init',
    static function (): void {
        if (! wp_next_scheduled('smp_ai_models_sync_event')) {
            wp_schedule_event(time() + 90, 'smp_six_hours', 'smp_ai_models_sync_event');
        }
    }
);

register_activation_hook(
    __FILE__,
    static function (): void {
        if (! wp_next_scheduled('smp_ai_models_sync_event')) {
            wp_schedule_event(time() + 90, 'smp_six_hours', 'smp_ai_models_sync_event');
        }
    }
);

register_deactivation_hook(
    __FILE__,
    static function (): void {
        wp_clear_scheduled_hook('smp_ai_models_sync_event');
    }
);

SMP_Shortcode::register();
SMP_Updater::register();

if (is_admin()) {
    SMP_Admin::register();
}

if (defined('WP_CLI') && WP_CLI) {
    require_once SMP_AI_MODELS_DIR . 'includes/class-smp-cli.php';
    WP_CLI::add_command('smp-models', 'SMP_Models_CLI');
}
