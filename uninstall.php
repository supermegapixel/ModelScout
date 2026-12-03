<?php
/**
 * Remove catalog cache and sync metadata. The bundled snapshot stays in the plugin folder.
 *
 * @package SMP_AI_Models
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('smp_ai_models_sync_meta');
delete_option('smp_ai_models_options');
wp_clear_scheduled_hook('smp_ai_models_sync_event');

$uploads = wp_upload_dir();
$dir     = trailingslashit($uploads['basedir']) . 'smp-ai-models';
foreach (array('catalog.json', 'catalog-index.json', 'catalog-details.json') as $name) {
    $file = $dir . '/' . $name;
    if (is_file($file)) {
        unlink($file);
    }
}
if (is_dir($dir)) {
    @rmdir($dir);
}
