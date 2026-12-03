<?php
/**
 * Portable settings for the directory. Defaults match ModelScout 1.0.9.
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    exit;
}

class SMP_Options {

    public const KEY = 'smp_ai_models_options';

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array {
        return array(
            'primary'        => '#b70000',
            'secondary'      => '#efefde',
            'font'           => 'bundled',
            'max_width'      => '1280px',
            'page'           => 80,
            'window'         => 250,
            'sticky'         => true,
            'sticky_offset'  => '0px',
            'show_stats'     => true,
            'show_tabs'      => true,
            'show_search'    => true,
            'show_filters'   => true,
            'show_labs'      => true,
            'show_providers' => true,
            'show_regions'   => true,
            'show_chips'     => true,
            'show_sort'      => true,
            'columns'        => array('context', 'released', 'input', 'output', 'id'),
            'view'           => 'models',
            'sort'           => 'popular',
            'sync_url'       => true,
            'lock_cat'       => 'all',
            'lock_free'      => false,
            'empty_text'     => 'No intelligent life found.',
            'snippet_prompt' => 'Summarize the key takeaways from this product brief.',
            'sync_interval'  => '6h',
            'user_agent'     => '',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function get(): array {
        $stored = array();
        if (function_exists('get_option')) {
            $raw = get_option(self::KEY, array());
            $stored = is_array($raw) ? $raw : array();
        }
        return self::merge($stored);
    }

    /**
     * @param array<string, mixed> $stored
     * @return array<string, mixed>
     */
    public static function merge(array $stored): array {
        $defaults = self::defaults();
        $clean    = self::sanitize($stored);
        return array_merge($defaults, $clean);
    }

    public static function register(): void {
        if (! function_exists('register_setting')) {
            return;
        }
        register_setting(
            'smp_ai_models',
            self::KEY,
            array(
                'type'              => 'array',
                'sanitize_callback' => array(self::class, 'sanitize'),
                'default'           => self::defaults(),
            )
        );
    }

    /**
     * @param mixed $input
     * @return array<string, mixed>
     */
    public static function sanitize($input): array {
        $input   = is_array($input) ? $input : array();
        $defaults = self::defaults();
        $primary = self::hex((string) ($input['primary'] ?? ''), $defaults['primary']);
        $font    = (string) ($input['font'] ?? $defaults['font']);
        if (! in_array($font, array('bundled', 'inherit', 'system'), true)) {
            $font = 'bundled';
        }
        $view = (string) ($input['view'] ?? $defaults['view']);
        if (! in_array($view, array('models', 'endpoints'), true)) {
            $view = 'models';
        }
        $sort = (string) ($input['sort'] ?? $defaults['sort']);
        if (! in_array($sort, self::sorts(), true)) {
            $sort = 'popular';
        }
        $interval = (string) ($input['sync_interval'] ?? $defaults['sync_interval']);
        if (! in_array($interval, array('hourly', '6h', 'daily', 'manual'), true)) {
            $interval = '6h';
        }
        if (array_key_exists('columns', $input)) {
            $columns = $input['columns'];
            if (! is_array($columns)) {
                $columns = $columns === '' || $columns === null ? array() : explode(',', (string) $columns);
            }
            $columns = self::columns($columns, true);
        } elseif (! empty($input['columns_present'])) {
            $columns = array();
        } else {
            $columns = $defaults['columns'];
        }

        return array(
            'primary'        => $primary,
            'secondary'      => self::hex((string) ($input['secondary'] ?? ''), $defaults['secondary']),
            'font'           => $font,
            'max_width'      => self::css_length((string) ($input['max_width'] ?? ''), $defaults['max_width']),
            'page'           => self::clamp_int($input['page'] ?? $defaults['page'], 10, 500, 80),
            'window'         => self::clamp_int($input['window'] ?? $defaults['window'], 20, 5000, 250),
            'sticky'         => self::flag($input['sticky'] ?? true),
            'sticky_offset'  => self::css_length((string) ($input['sticky_offset'] ?? ''), '0px'),
            'show_stats'     => self::flag($input['show_stats'] ?? true),
            'show_tabs'      => self::flag($input['show_tabs'] ?? true),
            'show_search'    => self::flag($input['show_search'] ?? true),
            'show_filters'   => self::flag($input['show_filters'] ?? true),
            'show_labs'      => self::flag($input['show_labs'] ?? true),
            'show_providers' => self::flag($input['show_providers'] ?? true),
            'show_regions'   => self::flag($input['show_regions'] ?? true),
            'show_chips'     => self::flag($input['show_chips'] ?? true),
            'show_sort'      => self::flag($input['show_sort'] ?? true),
            'columns'        => $columns,
            'view'           => $view,
            'sort'           => $sort,
            'sync_url'       => self::flag($input['sync_url'] ?? true),
            'lock_cat'       => self::category((string) ($input['lock_cat'] ?? 'all')),
            'lock_free'      => self::flag($input['lock_free'] ?? false),
            'empty_text'     => self::plain((string) ($input['empty_text'] ?? $defaults['empty_text']), 180, $defaults['empty_text']),
            'snippet_prompt' => self::plain((string) ($input['snippet_prompt'] ?? $defaults['snippet_prompt']), 240, $defaults['snippet_prompt']),
            'sync_interval'  => $interval,
            'user_agent'     => self::plain((string) ($input['user_agent'] ?? ''), 200, ''),
        );
    }

    /**
     * Merge a shortcode attribute bag over the saved settings.
     *
     * @param array<string, mixed> $atts
     * @return array<string, mixed>
     */
    public static function resolve(array $atts): array {
        $opt = self::get();
        if (self::filled($atts['primary'] ?? null)) {
            $opt['primary'] = self::hex((string) $atts['primary'], $opt['primary']);
        }
        if (self::filled($atts['secondary'] ?? null)) {
            $opt['secondary'] = self::hex((string) $atts['secondary'], $opt['secondary']);
        }
        if (self::filled($atts['font'] ?? null) && in_array((string) $atts['font'], array('bundled', 'inherit', 'system'), true)) {
            $opt['font'] = (string) $atts['font'];
        }
        if (self::filled($atts['max_width'] ?? null)) {
            $opt['max_width'] = self::css_length((string) $atts['max_width'], $opt['max_width']);
        }
        if (self::filled($atts['sticky_offset'] ?? null)) {
            $opt['sticky_offset'] = self::css_length((string) $atts['sticky_offset'], $opt['sticky_offset']);
        }
        if (self::filled($atts['chunk'] ?? null)) {
            $opt['page'] = self::clamp_int($atts['chunk'], 10, 500, (int) $opt['page']);
        }
        if (self::filled($atts['limit'] ?? null)) {
            $opt['window'] = self::clamp_int($atts['limit'], 20, 5000, (int) $opt['window']);
        }
        if (self::filled($atts['view'] ?? null) && in_array((string) $atts['view'], array('models', 'endpoints'), true)) {
            $opt['view'] = (string) $atts['view'];
        }
        if (self::filled($atts['sort'] ?? null) && in_array((string) $atts['sort'], self::sorts(), true)) {
            $opt['sort'] = (string) $atts['sort'];
        }
        if (self::filled($atts['cat'] ?? null)) {
            $opt['lock_cat'] = self::category((string) $atts['cat']);
        }
        if (self::truthy($atts['free'] ?? null)) {
            $opt['lock_free'] = true;
        }
        if (self::filled($atts['columns'] ?? null)) {
            $opt['columns'] = self::columns(explode(',', (string) $atts['columns']), true);
        }
        if (self::filled($atts['hide'] ?? null)) {
            foreach (explode(',', (string) $atts['hide']) as $part) {
                switch (trim($part)) {
                    case 'stats':
                        $opt['show_stats'] = false;
                        break;
                    case 'tabs':
                        $opt['show_tabs'] = false;
                        break;
                    case 'search':
                        $opt['show_search'] = false;
                        break;
                    case 'sort':
                        $opt['show_sort'] = false;
                        break;
                    case 'filters':
                        $opt['show_filters'] = false;
                        break;
                    case 'labs':
                        $opt['show_labs'] = false;
                        break;
                    case 'providers':
                        $opt['show_providers'] = false;
                        break;
                    case 'regions':
                        $opt['show_regions'] = false;
                        break;
                    case 'chips':
                        $opt['show_chips'] = false;
                        break;
                }
            }
        }
        return $opt;
    }

    /**
     * @param array<string, mixed> $opt
     */
    public static function grid(array $opt): string {
        $widths = array(
            'context'  => '64px',
            'released' => '80px',
            'input'    => '80px',
            'output'   => '80px',
            'id'       => '84px',
        );
        $columns = isset($opt['columns']) && is_array($opt['columns']) ? $opt['columns'] : array();
        $parts   = array('minmax(0, 1fr)');
        foreach ($widths as $key => $width) {
            if (in_array($key, $columns, true)) {
                $parts[] = $width;
            }
        }
        return implode(' ', $parts);
    }

    /**
     * @param array<string, mixed> $opt
     */
    public static function inline_style(array $opt): string {
        $primary = (string) $opt['primary'];
        $deep    = strtolower($primary) === '#b70000' ? '#9e1616' : self::darken($primary, 0.18);
        $line    = strtolower($primary) === '#b70000' ? '#e3c4c4' : self::mix($primary, '#ffffff', 0.72);
        $style   = '--smp-red:' . $primary
            . ';--smp-red-deep:' . $deep
            . ';--smp-red-line:' . $line
            . ';--smp-cream:' . $opt['secondary']
            . ';--smp-max-width:' . $opt['max_width']
            . ';--smp-sticky-top:' . $opt['sticky_offset'] . ';';
        $full = 'minmax(0, 1fr) 64px 80px 80px 80px 84px';
        $grid = self::grid($opt);
        if ($grid !== $full) {
            $style .= '--smp-grid:' . $grid . ';';
        }
        return $style;
    }

    public static function user_agent(): string {
        $custom = trim((string) (self::get()['user_agent'] ?? ''));
        if ($custom !== '') {
            return $custom;
        }
        $version = defined('SMP_AI_MODELS_VERSION') ? SMP_AI_MODELS_VERSION : '1.1.0';
        $home    = function_exists('home_url') ? (string) home_url('/') : '';
        $agent   = 'ModelScout/' . $version;
        if ($home !== '') {
            $agent .= '; ' . $home;
        }
        return $agent;
    }

    public static function ensure_schedule(): void {
        if (! function_exists('wp_next_scheduled')) {
            return;
        }
        $map = array(
            'hourly' => 'hourly',
            '6h'     => 'smp_six_hours',
            'daily'  => 'daily',
            'manual' => '',
        );
        $interval   = (string) (self::get()['sync_interval'] ?? '6h');
        $recurrence = $map[$interval] ?? 'smp_six_hours';
        $event      = function_exists('wp_get_scheduled_event') ? wp_get_scheduled_event('smp_ai_models_sync_event') : false;
        $current    = is_object($event) && isset($event->schedule) ? (string) $event->schedule : '';
        if ($recurrence === '') {
            if (function_exists('wp_clear_scheduled_hook') && wp_next_scheduled('smp_ai_models_sync_event')) {
                wp_clear_scheduled_hook('smp_ai_models_sync_event');
            }
            return;
        }
        if ($current === $recurrence) {
            return;
        }
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook('smp_ai_models_sync_event');
        }
        if (function_exists('wp_schedule_event')) {
            wp_schedule_event(time() + 90, $recurrence, 'smp_ai_models_sync_event');
        }
    }

    /**
     * @return array<int, string>
     */
    public static function sorts(): array {
        return array('popular', 'cheapest', 'output', 'context', 'released', 'name');
    }

    /**
     * @return array<int, string>
     */
    public static function column_keys(): array {
        return array('context', 'released', 'input', 'output', 'id');
    }

    public static function darken(string $hex, float $amount): string {
        $rgb = self::rgb($hex);
        $cut = max(0.0, min(1.0, $amount));
        return sprintf(
            '#%02x%02x%02x',
            (int) round($rgb[0] * (1 - $cut)),
            (int) round($rgb[1] * (1 - $cut)),
            (int) round($rgb[2] * (1 - $cut))
        );
    }

    public static function mix(string $hex, string $with, float $weight): string {
        $a = self::rgb($hex);
        $b = self::rgb($with);
        $w = max(0.0, min(1.0, $weight));
        return sprintf(
            '#%02x%02x%02x',
            (int) round($a[0] * (1 - $w) + $b[0] * $w),
            (int) round($a[1] * (1 - $w) + $b[1] * $w),
            (int) round($a[2] * (1 - $w) + $b[2] * $w)
        );
    }

    public static function hex(string $value, string $fallback): string {
        $value = trim($value);
        if (preg_match('/^#([0-9a-fA-F]{6})$/', $value)) {
            return strtolower($value);
        }
        if (preg_match('/^#([0-9a-fA-F]{3})$/', $value, $match)) {
            $c = $match[1];
            return strtolower('#' . $c[0] . $c[0] . $c[1] . $c[1] . $c[2] . $c[2]);
        }
        return $fallback;
    }

    public static function css_length(string $value, string $fallback): string {
        $value = trim($value);
        if (preg_match('/^(0|[1-9]\d{0,3}(?:\.\d{1,2})?)(px|%|rem|em|vw)$/', $value)) {
            return $value;
        }
        return $fallback;
    }

    /**
     * @param mixed $value
     */
    public static function clamp_int($value, int $min, int $max, int $fallback): int {
        if (! is_numeric($value)) {
            return $fallback;
        }
        return max($min, min($max, (int) $value));
    }

    /**
     * @param array<int, mixed> $values
     * @return array<int, string>
     */
    public static function columns(array $values, bool $allow_empty = false): array {
        $allowed = self::column_keys();
        $out     = array();
        foreach ($values as $value) {
            $key = strtolower(trim((string) $value));
            if (in_array($key, $allowed, true) && ! in_array($key, $out, true)) {
                $out[] = $key;
            }
        }
        if (! $out) {
            return $allow_empty ? array() : $allowed;
        }
        $ordered = array();
        foreach ($allowed as $key) {
            if (in_array($key, $out, true)) {
                $ordered[] = $key;
            }
        }
        return $ordered;
    }

    public static function category(string $value): string {
        $value = strtolower(trim($value));
        if ($value === 'audio') {
            return 'speech';
        }
        $allowed = array('all', 'chat', 'embedding', 'image', 'speech', 'transcription', 'decision');
        return in_array($value, $allowed, true) ? $value : 'all';
    }

    /**
     * @param mixed $value
     */
    private static function flag($value): bool {
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value === 1;
        }
        $text = strtolower(trim((string) $value));
        return in_array($text, array('1', 'true', 'yes', 'on'), true);
    }

    /**
     * @param mixed $value
     */
    private static function truthy($value): bool {
        if ($value === null || $value === '') {
            return false;
        }
        return self::flag($value);
    }

    /**
     * @param mixed $value
     */
    private static function filled($value): bool {
        return $value !== null && trim((string) $value) !== '';
    }

    private static function plain(string $value, int $max, string $fallback): string {
        $value = trim(strip_tags($value));
        $value = preg_replace('/[\r\n\t]+/', ' ', $value) ?? $value;
        $value = trim($value);
        if ($value === '') {
            return $fallback;
        }
        if (strlen($value) > $max) {
            $value = substr($value, 0, $max);
        }
        return $value;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function rgb(string $hex): array {
        $hex = ltrim(self::hex($hex, '#000000'), '#');
        return array(
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        );
    }
}
