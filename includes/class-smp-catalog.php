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
        $base = self::base_url();
        if ($base === '') {
            return '';
        }
        $file    = self::active_file();
        $version = ($file !== '' && is_readable($file)) ? (string) filemtime($file) : (string) time();
        return $base . '?v=' . rawurlencode($version);
    }

    public static function active_file(): string {
        $uploads = self::uploads_file();
        if ($uploads !== '' && is_readable($uploads)) {
            return $uploads;
        }
        $bundled = self::bundled_path();
        return is_readable($bundled) ? $bundled : '';
    }

    private static function base_url(): string {
        if (defined('SMP_PREVIEW') && SMP_PREVIEW) {
            return '/data/catalog.json';
        }
        $uploads = self::uploads_file();
        if ($uploads !== '' && is_readable($uploads)) {
            $dir = wp_upload_dir();
            if (! empty($dir['baseurl'])) {
                return trailingslashit((string) $dir['baseurl']) . 'smp-ai-models/catalog.json';
            }
        }
        if (defined('SMP_AI_MODELS_FILE') && function_exists('plugins_url')) {
            return plugins_url('data/catalog.json', SMP_AI_MODELS_FILE);
        }
        return '';
    }

    /**
     * @return array<string, mixed>
     */
    public static function load(): array {
        foreach (array(self::uploads_file(), self::bundled_path()) as $path) {
            $data = self::read_file($path);
            if ($data !== null) {
                return $data;
            }
        }
        return self::empty_catalog();
    }

    /**
     * @param array<string, mixed> $catalog
     */
    public static function write(array $catalog): void {
        $path = self::uploads_file();
        $dir  = dirname($path);
        if (function_exists('wp_mkdir_p')) {
            wp_mkdir_p($dir);
        } elseif (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException('Could not create the catalog directory.');
        }

        $json = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (! is_string($json) || $json === '') {
            throw new RuntimeException('Could not encode the catalog.');
        }

        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $json) === false) {
            throw new RuntimeException('Could not write the catalog file.');
        }
        if (! rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Could not publish the catalog file.');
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
