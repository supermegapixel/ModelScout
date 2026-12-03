<?php
/**
 * Local SVG logo sprite for labs and providers.
 *
 * The sprite and the name map are built from open icon sets and shipped
 * inside the plugin. Nothing is loaded from a third-party host at runtime.
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    exit;
}

class SMP_Logos {

    /** @var array<string, string>|null */
    private static $map = null;

    /**
     * @return array<string, string> Normalized name => symbol id.
     */
    public static function map(): array {
        if (self::$map !== null) {
            return self::$map;
        }
        $path = self::root() . 'assets/logos/map.json';
        $raw  = is_readable($path) ? file_get_contents($path) : false;
        $data = is_string($raw) ? json_decode($raw, true) : null;
        self::$map = is_array($data) ? $data : array();
        return self::$map;
    }

    public static function symbol(string $name): ?string {
        $key = self::key($name);
        if ($key === '') {
            return null;
        }
        $map = self::map();
        $id  = $map[$key] ?? null;
        return is_string($id) && $id !== '' ? $id : null;
    }

    public static function key(string $name): string {
        $key = strtolower($name);
        $key = preg_replace('/[^a-z0-9]+/', '', $key);
        return is_string($key) ? $key : '';
    }

    public static function sprite_url(): string {
        if (defined('SMP_PREVIEW') && SMP_PREVIEW) {
            return '/assets/logos/sprite.svg';
        }
        if (defined('SMP_AI_MODELS_FILE') && function_exists('plugins_url')) {
            return plugins_url('assets/logos/sprite.svg', SMP_AI_MODELS_FILE);
        }
        return '';
    }

    /**
     * Inline <svg><use> pointing at the local sprite, or '' when unmapped.
     */
    public static function markup(string $name, string $class = 'smp-logo'): string {
        $id     = self::symbol($name);
        $sprite = self::sprite_url();
        if ($id === null || $sprite === '') {
            return '';
        }
        return '<svg class="' . esc_attr($class) . '" aria-hidden="true" focusable="false"><use href="' . esc_attr($sprite . '#' . $id) . '"></use></svg>';
    }

    private static function root(): string {
        if (defined('SMP_AI_MODELS_DIR')) {
            return trailingslashit(SMP_AI_MODELS_DIR);
        }
        return dirname(__DIR__) . '/';
    }
}
