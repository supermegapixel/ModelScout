<?php
/**
 * Minimal WordPress function shims so the shortcode can render outside WordPress.
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}

if (! defined('SMP_PREVIEW')) {
    define('SMP_PREVIEW', true);
}

function smp_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (! function_exists('esc_html')) {
    function esc_html($text): string {
        return smp_h((string) $text);
    }
}

if (! function_exists('esc_attr')) {
    function esc_attr($text): string {
        return smp_h((string) $text);
    }
}

if (! function_exists('esc_url')) {
    function esc_url($url): string {
        $url = (string) $url;
        if (preg_match('/^\s*javascript:/i', $url)) {
            return '';
        }
        return smp_h($url);
    }
}

if (! function_exists('wp_unslash')) {
    function wp_unslash($value) {
        return is_string($value) ? stripslashes($value) : $value;
    }
}

if (! function_exists('wp_json_encode')) {
    function wp_json_encode($data, $options = 0, $depth = 512) {
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
        return json_encode($data, $flags | (int) $options, $depth);
    }
}

if (! function_exists('trailingslashit')) {
    function trailingslashit($string): string {
        return rtrim((string) $string, '/\\') . '/';
    }
}

if (! function_exists('wp_upload_dir')) {
    function wp_upload_dir($time = null, $create_dir = true, $refresh = false): array {
        unset($time, $create_dir, $refresh);
        return array(
            'basedir' => sys_get_temp_dir() . '/smp-ai-models-no-uploads',
            'baseurl' => '',
            'error'   => false,
        );
    }
}

if (! function_exists('wp_mkdir_p')) {
    function wp_mkdir_p($target): bool {
        return is_dir($target) || mkdir($target, 0755, true);
    }
}

if (! function_exists('wp_enqueue_style')) {
    function wp_enqueue_style($handle, $src = '', $deps = array(), $ver = false, $media = 'all'): void {
        unset($handle, $src, $deps, $ver, $media);
    }
}

if (! function_exists('wp_enqueue_script')) {
    function wp_enqueue_script($handle, $src = '', $deps = array(), $ver = false, $in_footer = false): void {
        unset($handle, $src, $deps, $ver, $in_footer);
    }
}
