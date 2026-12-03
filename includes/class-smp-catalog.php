<?php
/**
 * Read and write the cached catalog JSON.
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    exit;
}

class SMP_Catalog {

    public const OPTION = 'smp_ai_models_sync_meta';

    public static function bundled_path(): string {
        $dir = defined('SMP_AI_MODELS_DIR') ? SMP_AI_MODELS_DIR : dirname(__DIR__) . '/';
        return $dir . 'data/catalog.json';
    }

    public static function uploads_file(): string {
        $uploads = wp_upload_dir();
        $base    = isset($uploads['basedir']) ? (string) $uploads['basedir'] : '';
        return trailingslashit($base) . 'smp-ai-models/catalog.json';
    }

    /**
     * Public URL of the catalog that should be served, with a cache-busting version.
     *
     * The version is the file's mtime, so a cron sync or Sync now changes the query
     * string and browsers, LiteSpeed, and Cloudflare fetch the new file.
     */
    public static function versioned_url(): string {
        $file = self::active_file();
        $name = $file !== '' ? basename($file) : 'catalog.json';
        $uploads = $file !== '' && $file === self::uploads_file();
        return self::busted(self::file_url($name, $uploads), $file);
    }

    /**
     * URLs for the slim table index, the full catalog, and lazy drawer details.
     *
     * A 1.0.4 upgrade only has catalog.json until the next sync. This generates
     * the slim files beside it when they are missing, and falls back to the
     * full catalog if that write cannot happen.
     *
     * @return array{index: string, full: string, details: string}
     */
    public static function payload_urls(): array {
        $uploads = self::uploads_file();
        if (is_readable($uploads)) {
            self::ensure_split_beside($uploads);
            $index   = dirname($uploads) . '/catalog-index.json';
            $details = dirname($uploads) . '/catalog-details.json';
            $full    = self::busted(self::file_url('catalog.json', true), $uploads);
            if (is_readable($index)) {
                return array(
                    'index'   => self::busted(self::file_url('catalog-index.json', true), $index),
                    'full'    => $full,
                    'details' => is_readable($details) ? self::busted(self::file_url('catalog-details.json', true), $details) : '',
                );
            }
            return array('index' => $full, 'full' => $full, 'details' => '');
        }

        $bundled = self::bundled_path();
        $index   = dirname($bundled) . '/catalog-index.json';
        $details = dirname($bundled) . '/catalog-details.json';
        $full    = self::busted(self::file_url('catalog.json', false), $bundled);
        if (is_readable($index)) {
            return array(
                'index'   => self::busted(self::file_url('catalog-index.json', false), $index),
                'full'    => $full,
                'details' => is_readable($details) ? self::busted(self::file_url('catalog-details.json', false), $details) : '',
            );
        }
        return array('index' => $full, 'full' => $full, 'details' => '');
    }

    public static function active_file(): string {
        $uploads = self::uploads_file();
        if ($uploads !== '' && is_readable($uploads)) {
            return $uploads;
        }
        $bundled = self::bundled_path();
        return is_readable($bundled) ? $bundled : '';
    }

    /**
     * @return array<string, mixed>
     */
    public static function load(): array {
        $uploads = self::uploads_file();
        $paths   = array();
        if (is_readable($uploads)) {
            self::ensure_split_beside($uploads);
            $paths[] = dirname($uploads) . '/catalog-index.json';
            $paths[] = $uploads;
        }
        $bundled = self::bundled_path();
        $paths[] = dirname($bundled) . '/catalog-index.json';
        $paths[] = $bundled;
        foreach ($paths as $path) {
            $data = self::read_file($path);
            if ($data !== null) {
                return $data;
            }
        }
        return self::empty_catalog();
    }

    public static function description(string $id): string {
        if ($id === '') {
            return '';
        }
        $paths = array();
        $uploads = self::uploads_file();
        if (is_readable($uploads)) {
            $paths[] = dirname($uploads) . '/catalog-details.json';
        }
        $paths[] = dirname(self::bundled_path()) . '/catalog-details.json';
        foreach ($paths as $path) {
            if (! is_readable($path)) {
                continue;
            }
            $raw = file_get_contents($path);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (! is_array($data) || ! isset($data['descriptions']) || ! is_array($data['descriptions'])) {
                continue;
            }
            $text = $data['descriptions'][$id] ?? '';
            if (is_string($text) && $text !== '') {
                return $text;
            }
        }
        return '';
    }

    /**
     * @param array<string, mixed> $catalog
     */
    public static function write(array $catalog): void {
        self::publish_dir(dirname(self::uploads_file()), $catalog);
    }

    /**
     * @param array<string, mixed> $catalog
     */
    public static function publish_dir(string $dir, array $catalog): void {
        if (function_exists('wp_mkdir_p')) {
            wp_mkdir_p($dir);
        } elseif (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException('Could not create the catalog directory.');
        }
        self::write_json($dir . '/catalog.json', $catalog);
        self::write_json($dir . '/catalog-index.json', self::index_from($catalog));
        self::write_json($dir . '/catalog-details.json', self::details_from($catalog));
    }

    /**
     * Build the slim index and details files next to an existing full catalog.
     */
    public static function ensure_split_beside(string $full_path): bool {
        if (! is_readable($full_path)) {
            return false;
        }
        $dir   = dirname($full_path);
        $index = $dir . '/catalog-index.json';
        if (is_readable($index)) {
            return true;
        }
        $data = self::read_file($full_path);
        if ($data === null) {
            return false;
        }
        try {
            self::write_json($index, self::index_from($data));
            self::write_json($dir . '/catalog-details.json', self::details_from($data));
        } catch (RuntimeException $error) {
            unset($error);
            return false;
        }
        return is_readable($index);
    }

    /**
     * Table, search, filters, and inline endpoints. No prose and no search blob.
     *
     * @param array<string, mixed> $catalog
     * @return array<string, mixed>
     */
    public static function index_from(array $catalog): array {
        $models  = array();
        $regions = array();
        foreach ((array) ($catalog['models'] ?? array()) as $model) {
            if (! is_array($model)) {
                continue;
            }
            $endpoints = array();
            foreach ((array) ($model['endpoints'] ?? array()) as $endpoint) {
                if (! is_array($endpoint)) {
                    continue;
                }
                $row = array(
                    'id'       => (string) ($endpoint['id'] ?? ''),
                    'provider' => (string) ($endpoint['provider'] ?? ''),
                );
                if (! empty($endpoint['region'])) {
                    $row['region'] = (string) $endpoint['region'];
                    foreach (explode(' / ', (string) $endpoint['region']) as $part) {
                        if ($part !== '') {
                            $regions[$part] = true;
                        }
                    }
                }
                if (! empty($endpoint['context'])) {
                    $row['context'] = (int) $endpoint['context'];
                }
                if (array_key_exists('input', $endpoint) && $endpoint['input'] !== null) {
                    $row['input'] = $endpoint['input'];
                }
                if (array_key_exists('output', $endpoint) && $endpoint['output'] !== null) {
                    $row['output'] = $endpoint['output'];
                }
                if (array_key_exists('cache', $endpoint) && $endpoint['cache'] !== null) {
                    $row['cache'] = $endpoint['cache'];
                }
                $unit = (string) ($endpoint['unit'] ?? 'token');
                if ($unit !== '' && $unit !== 'token') {
                    $row['unit'] = $unit;
                }
                if (! empty($endpoint['free'])) {
                    $row['free'] = true;
                }
                $source = (string) ($endpoint['source'] ?? '');
                if ($source !== '' && $source !== 'litellm') {
                    $row['source'] = $source;
                }
                $endpoints[] = $row;
            }

            $slim = array(
                'id'        => (string) ($model['id'] ?? ''),
                'name'      => (string) ($model['name'] ?? ''),
                'lab'       => (string) ($model['lab'] ?? ''),
                'category'  => (string) ($model['category'] ?? 'chat'),
                'providers' => array_values((array) ($model['providers'] ?? array())),
                'endpoints' => $endpoints,
            );
            if (! empty($model['region'])) {
                $slim['region'] = (string) $model['region'];
            }
            if (! empty($model['context'])) {
                $slim['context'] = (int) $model['context'];
            }
            if (! empty($model['released'])) {
                $slim['released'] = (int) $model['released'];
            }
            if (array_key_exists('input', $model) && $model['input'] !== null) {
                $slim['input'] = $model['input'];
            }
            if (array_key_exists('output', $model) && $model['output'] !== null) {
                $slim['output'] = $model['output'];
            }
            $unit = (string) ($model['unit'] ?? 'token');
            if ($unit !== '' && $unit !== 'token') {
                $slim['unit'] = $unit;
            }
            if (! empty($model['free'])) {
                $slim['free'] = true;
            }
            $caps = array();
            foreach ((array) ($model['capabilities'] ?? array()) as $cap => $on) {
                if ($on) {
                    $caps[(string) $cap] = true;
                }
            }
            if ($caps) {
                $slim['capabilities'] = $caps;
            }
            $copy = (string) ($model['copy_id'] ?? '');
            if ($copy !== '' && $copy !== $slim['id']) {
                $slim['copy_id'] = $copy;
            }
            $models[] = $slim;
        }

        $region_list = array_keys($regions);
        sort($region_list);

        return array(
            'version'      => 2,
            'generated_at' => (string) ($catalog['generated_at'] ?? gmdate('c')),
            'stats'        => is_array($catalog['stats'] ?? null) ? $catalog['stats'] : array(),
            'labs'         => array_values((array) ($catalog['labs'] ?? array())),
            'providers'    => array_values((array) ($catalog['providers'] ?? array())),
            'regions'      => $region_list,
            'models'       => $models,
        );
    }

    /**
     * Drawer-only prose, fetched the first time a row is opened.
     *
     * @param array<string, mixed> $catalog
     * @return array<string, mixed>
     */
    public static function details_from(array $catalog): array {
        $descriptions = array();
        foreach ((array) ($catalog['models'] ?? array()) as $model) {
            if (! is_array($model)) {
                continue;
            }
            $text = trim((string) ($model['description'] ?? ''));
            if ($text !== '') {
                $descriptions[(string) ($model['id'] ?? '')] = $text;
            }
        }
        return array(
            'version'       => 2,
            'descriptions'  => $descriptions,
        );
    }

    private static function file_url(string $name, bool $uploads): string {
        if (defined('SMP_PREVIEW') && SMP_PREVIEW) {
            return '/data/' . $name;
        }
        if ($uploads) {
            $dir = function_exists('wp_upload_dir') ? wp_upload_dir() : array();
            if (! empty($dir['baseurl'])) {
                return trailingslashit((string) $dir['baseurl']) . 'smp-ai-models/' . $name;
            }
        }
        if (defined('SMP_AI_MODELS_FILE') && function_exists('plugins_url')) {
            return plugins_url('data/' . $name, SMP_AI_MODELS_FILE);
        }
        return '';
    }

    private static function busted(string $url, string $file): string {
        if ($url === '') {
            return '';
        }
        $version = ($file !== '' && is_readable($file)) ? (string) filemtime($file) : (string) time();
        return $url . '?v=' . rawurlencode($version);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function write_json(string $path, array $data): void {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (! is_string($json) || $json === '') {
            throw new RuntimeException('Could not encode ' . basename($path) . '.');
        }
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $json) === false) {
            throw new RuntimeException('Could not write ' . basename($path) . '.');
        }
        if (! rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Could not publish ' . basename($path) . '.');
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function read_file(string $path): ?array {
        if ($path === '' || ! is_readable($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if (! is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (! is_array($data) || empty($data['models']) || ! is_array($data['models'])) {
            return null;
        }
        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function empty_catalog(): array {
        return array(
            'version'      => 1,
            'generated_at' => gmdate('c'),
            'sources'      => array(),
            'stats'        => array(
                'models'       => 0,
                'endpoints'    => 0,
                'labs'         => 0,
                'providers'    => 0,
                'free_models'  => 0,
                'categories'   => array(
                    'chat'          => 0,
                    'embedding'     => 0,
                    'image'         => 0,
                    'speech'        => 0,
                    'transcription' => 0,
                    'decision'      => 0,
                ),
                'price_spread' => null,
                'min_input'    => null,
                'max_input'    => null,
            ),
            'labs'         => array(),
            'providers'    => array(),
            'models'       => array(),
        );
    }
}
