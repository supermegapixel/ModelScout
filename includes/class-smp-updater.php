<?php
/**
 * Update the plugin from GitHub Releases.
 *
 * Public repositories need no credentials. Define SMP_AI_MODELS_GITHUB_TOKEN
 * in wp-config.php for a private repository.
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    exit;
}

class SMP_Updater {

    public const REPO = 'supermegapixel/ModelScout';

    public const API_URL = 'https://api.github.com/repos/supermegapixel/ModelScout/releases/latest';

    public const TRANSIENT = 'smp_ai_models_github_release';

    public const ZIP_NAME = 'smp-ai-models-directory.zip';

    public const FOLDER = 'smp-ai-models-directory';

    /** @var callable|null Test double. Returns a GitHub release array, or array{error:string}. */
    public static $transport = null;

    public static function register(): void {
        add_filter('pre_set_site_transient_update_plugins', array(self::class, 'filter_update_transient'));
        add_filter('plugins_api', array(self::class, 'plugins_api'), 20, 3);
        add_filter('upgrader_source_selection', array(self::class, 'source_selection'), 10, 4);
        add_filter('http_request_args', array(self::class, 'authorize_http'), 10, 2);
        add_action('delete_site_transient_update_plugins', array(self::class, 'forget'));
        add_action('admin_init', array(self::class, 'maybe_flush_on_force_check'), 1);
    }

    public static function maybe_flush_on_force_check(): void {
        if (! isset($_GET['force-check'])) {
            return;
        }
        if (function_exists('current_user_can') && ! current_user_can('update_plugins') && ! current_user_can('manage_options')) {
            return;
        }
        self::forget();
    }

    public static function forget(): void {
        delete_transient(self::TRANSIENT);
    }

    /**
     * @param mixed $transient
     * @return mixed
     */
    public static function filter_update_transient($transient) {
        if (! is_object($transient)) {
            return $transient;
        }
        $release = self::get_release(false);
        return self::apply_release($transient, $release, self::installed_version());
    }

    /**
     * @param mixed  $result
     * @param string $action
     * @param mixed  $args
     * @return mixed
     */
    public static function plugins_api($result, $action, $args) {
        if ($action !== 'plugin_information') {
            return $result;
        }
        $slug = '';
        if (is_object($args) && isset($args->slug)) {
            $slug = (string) $args->slug;
        } elseif (is_array($args) && isset($args['slug'])) {
            $slug = (string) $args['slug'];
        }
        if ($slug !== self::FOLDER) {
            return $result;
        }
        $release = self::get_release(false);
        if ($release['version'] === '' && $release['error'] !== '') {
            return $result;
        }
        return self::plugin_details($release, self::installed_version());
    }

    /**
     * @param string        $source
     * @param string        $remote_source
     * @param mixed         $upgrader
     * @param array<string, mixed> $hook_extra
     * @return string|WP_Error
     */
    public static function source_selection($source, $remote_source, $upgrader, $hook_extra) {
        unset($upgrader);
        $plugin = is_array($hook_extra) && isset($hook_extra['plugin']) ? (string) $hook_extra['plugin'] : '';
        if ($plugin !== self::plugin_file()) {
            return $source;
        }
        return self::relocate_source((string) $source, (string) $remote_source);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public static function authorize_http(array $args, string $url): array {
        $token = self::token();
        if ($token === '' || ! self::is_our_github_url($url)) {
            return $args;
        }
        if (! isset($args['headers']) || ! is_array($args['headers'])) {
            $args['headers'] = array();
        }
        $args['headers']['Authorization'] = 'Bearer ' . $token;
        if (str_contains($url, 'api.github.com/') && str_contains($url, '/releases/assets/')) {
            $args['headers']['Accept'] = 'application/octet-stream';
        }
        return $args;
    }

    /**
     * @return array{tag:string,version:string,notes:string,html_url:string,published_at:string,zip:string,asset_api_url:string,error:string,fetched_at:int}
     */
    public static function get_release(bool $force = false): array {
        if (! $force) {
            $cached = get_transient(self::TRANSIENT);
            if (is_array($cached) && isset($cached['fetched_at'])) {
                return self::normalize_cached($cached);
            }
        }
        $release = self::fetch_remote();
        set_transient(self::TRANSIENT, $release, 6 * 3600);
        return $release;
    }

    public static function normalize_version(string $tag): string {
        $tag = trim($tag);
        if ($tag === '') {
            return '';
        }
        return ltrim($tag, 'vV');
    }

    public static function is_newer(string $remote, string $installed): bool {
        $remote    = self::normalize_version($remote);
        $installed = self::normalize_version($installed);
        if ($remote === '' || $installed === '') {
            return false;
        }
        return version_compare($remote, $installed, '>');
    }

    /**
     * @param array<int, mixed> $assets
     * @return array<string, mixed>|null
     */
    public static function pick_zip_asset(array $assets): ?array {
        foreach ($assets as $asset) {
            if (is_object($asset)) {
                $asset = get_object_vars($asset);
            }
            if (! is_array($asset)) {
                continue;
            }
            if (($asset['name'] ?? '') === self::ZIP_NAME) {
                return $asset;
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $json
     * @return array{tag:string,version:string,notes:string,html_url:string,published_at:string,zip:string,asset_api_url:string,error:string,fetched_at:int}
     */
    public static function release_from_api(array $json): array {
        $tag   = isset($json['tag_name']) ? (string) $json['tag_name'] : '';
        $asset = self::pick_zip_asset(is_array($json['assets'] ?? null) ? $json['assets'] : array());
        $zip   = $asset ? (string) ($asset['browser_download_url'] ?? '') : '';
        $error = '';
        if ($tag === '') {
            $error = 'GitHub release did not include a version tag.';
        } elseif ($zip === '') {
            $error = 'GitHub release is missing ' . self::ZIP_NAME . '.';
        }
        return array(
            'tag'            => $tag,
            'version'        => self::normalize_version($tag),
            'notes'          => isset($json['body']) ? (string) $json['body'] : '',
            'html_url'       => isset($json['html_url']) ? (string) $json['html_url'] : 'https://github.com/' . self::REPO . '/releases',
            'published_at'   => isset($json['published_at']) ? (string) $json['published_at'] : '',
            'zip'            => $zip,
            'asset_api_url'  => $asset ? (string) ($asset['url'] ?? '') : '',
            'error'          => $error,
            'fetched_at'     => time(),
        );
    }

    /**
     * @param object               $transient
     * @param array<string, mixed> $release
     */
    public static function apply_release(object $transient, array $release, string $installed): object {
        if (! isset($transient->response) || ! is_array($transient->response)) {
            $transient->response = array();
        }
        if (! isset($transient->no_update) || ! is_array($transient->no_update)) {
            $transient->no_update = array();
        }
        if (! isset($transient->checked) || ! is_array($transient->checked)) {
            $transient->checked = array();
        }
        $file = self::plugin_file();
        $transient->checked[ $file ] = self::normalize_version($installed);
        $package = self::update_package($release, $installed);
        if ($package !== null && self::is_newer((string) $release['version'], $installed)) {
            $transient->response[ $file ] = $package;
            unset($transient->no_update[ $file ]);
        } else {
            unset($transient->response[ $file ]);
            $transient->no_update[ $file ] = self::installed_info($installed);
        }
        return $transient;
    }

    /**
     * @param array<string, mixed> $release
     */
    public static function update_package(array $release, string $installed): ?object {
        if (($release['error'] ?? '') !== '' || ($release['zip'] ?? '') === '') {
            return null;
        }
        if (! self::is_newer((string) $release['version'], $installed)) {
            return null;
        }
        return (object) array(
            'id'           => 'https://github.com/' . self::REPO,
            'slug'         => self::FOLDER,
            'plugin'       => self::plugin_file(),
            'new_version'  => (string) $release['version'],
            'url'          => (string) ($release['html_url'] ?? 'https://github.com/' . self::REPO),
            'package'      => (string) $release['zip'],
            'tested'       => '6.7',
            'requires'     => '6.0',
            'requires_php' => '8.0',
        );
    }

    /**
     * @param array<string, mixed> $release
     */
    public static function plugin_details(array $release, string $installed): object {
        $version = (string) ($release['version'] ?? '');
        if ($version === '') {
            $version = self::normalize_version($installed);
        }
        $notes = self::notes_to_html((string) ($release['notes'] ?? ''));
        return (object) array(
            'name'          => 'SuperMegaPixel AI Models Directory',
            'slug'          => self::FOLDER,
            'version'       => $version,
            'author'        => '<a href="https://supermegapixel.com">SuperMegaPixel</a>',
            'homepage'      => 'https://supermegapixel.com/models/',
            'requires'      => '6.0',
            'requires_php'  => '8.0',
            'tested'        => '6.7',
            'download_link' => (string) ($release['zip'] ?? ''),
            'last_updated'  => (string) ($release['published_at'] ?? ''),
            'sections'      => array(
                'description' => 'A live directory of AI models by price, context, and provider. Embed it with the [smp_ai_models] shortcode.',
                'changelog'   => $notes,
            ),
        );
    }

    public static function notes_to_html(string $notes): string {
        $notes = trim($notes);
        if ($notes === '') {
            return '<p>No release notes were published.</p>';
        }
        $safe = htmlspecialchars($notes, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safe = preg_replace('/^### (.+)$/m', '<h4>$1</h4>', $safe) ?? $safe;
        $safe = preg_replace('/^## (.+)$/m', '<h3>$1</h3>', $safe) ?? $safe;
        $safe = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $safe) ?? $safe;
        $parts = preg_split("/\n{2,}/", $safe) ?: array();
        $html  = '';
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (str_starts_with($part, '<h3') || str_starts_with($part, '<h4')) {
                $html .= $part;
                continue;
            }
            $html .= '<p>' . nl2br($part, false) . '</p>';
        }
        return $html;
    }

    /**
     * Make sure the extracted directory is smp-ai-models-directory.
     *
     * @return string
     */
    public static function relocate_source(string $source, string $remote_source): string {
        $source = rtrim($source, '/\\');
        if ($source === '' || ! is_dir($source)) {
            return trailingslashit($source);
        }
        if (basename($source) === self::FOLDER) {
            return trailingslashit($source);
        }
        $remote = rtrim($remote_source, '/\\');
        if ($remote === '') {
            $remote = dirname($source);
        }
        $target = $remote . '/' . self::FOLDER;
        $source_real = realpath($source);
        $remote_real = realpath($remote);
        $remote_prefix = $remote_real === false ? '' : rtrim($remote_real, '/\\') . '/';
        if ($source_real === false || $remote_prefix === '' || ! str_starts_with($source_real . '/', $remote_prefix)) {
            return trailingslashit($source);
        }
        if (is_dir($target)) {
            $target_real = realpath($target);
            if ($target_real !== false && $target_real !== $source_real && str_starts_with($target_real . '/', $remote_prefix)) {
                self::remove_tree($target);
            }
        }
        if (! @rename($source, $target)) {
            return trailingslashit($source);
        }
        return trailingslashit($target);
    }

    /**
     * @return array<string, string>
     */
    public static function request_headers(?string $token = null): array {
        if ($token === null) {
            $token = self::token();
        }
        $headers = array(
            'Accept'     => 'application/vnd.github+json',
            'User-Agent' => class_exists('SMP_Options') ? SMP_Options::user_agent() : 'ModelScout/' . (defined('SMP_AI_MODELS_VERSION') ? SMP_AI_MODELS_VERSION : '1.1.0'),
        );
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        return $headers;
    }

    public static function token(): string {
        if (! defined('SMP_AI_MODELS_GITHUB_TOKEN') || ! is_string(SMP_AI_MODELS_GITHUB_TOKEN)) {
            return '';
        }
        return trim(SMP_AI_MODELS_GITHUB_TOKEN);
    }

    public static function plugin_file(): string {
        if (defined('SMP_AI_MODELS_FILE') && function_exists('plugin_basename')) {
            return plugin_basename(SMP_AI_MODELS_FILE);
        }
        return self::FOLDER . '/' . self::FOLDER . '.php';
    }

    public static function installed_version(): string {
        return defined('SMP_AI_MODELS_VERSION') ? (string) SMP_AI_MODELS_VERSION : '0';
    }

    /**
     * @return array{tag:string,version:string,notes:string,html_url:string,published_at:string,zip:string,asset_api_url:string,error:string,fetched_at:int}
     */
    private static function fetch_remote(): array {
        if (is_callable(self::$transport)) {
            $payload = call_user_func(self::$transport);
            if (is_array($payload) && isset($payload['error']) && ! isset($payload['tag_name'])) {
                return self::empty_release((string) $payload['error']);
            }
            if (is_array($payload)) {
                return self::release_from_api($payload);
            }
            return self::empty_release('GitHub release check failed.');
        }
        if (! function_exists('wp_remote_get')) {
            return self::empty_release('HTTP API is not available.');
        }
        $response = wp_remote_get(
            self::API_URL,
            array(
                'timeout' => 12,
                'headers' => self::request_headers(),
            )
        );
        if (is_wp_error($response)) {
            return self::empty_release($response->get_error_message());
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        if ($code === 404) {
            return self::empty_release('No GitHub release has been published yet.');
        }
        if ($code < 200 || $code >= 300) {
            return self::empty_release('GitHub returned HTTP ' . $code . '.');
        }
        $json = json_decode(is_string($body) ? $body : '', true);
        if (! is_array($json)) {
            return self::empty_release('GitHub did not return a release.');
        }
        return self::release_from_api($json);
    }

    /**
     * @param array<string, mixed> $cached
     * @return array{tag:string,version:string,notes:string,html_url:string,published_at:string,zip:string,asset_api_url:string,error:string,fetched_at:int}
     */
    private static function normalize_cached(array $cached): array {
        return array(
            'tag'           => (string) ($cached['tag'] ?? ''),
            'version'       => (string) ($cached['version'] ?? ''),
            'notes'         => (string) ($cached['notes'] ?? ''),
            'html_url'      => (string) ($cached['html_url'] ?? ''),
            'published_at'  => (string) ($cached['published_at'] ?? ''),
            'zip'           => (string) ($cached['zip'] ?? ''),
            'asset_api_url' => (string) ($cached['asset_api_url'] ?? ''),
            'error'         => (string) ($cached['error'] ?? ''),
            'fetched_at'    => (int) ($cached['fetched_at'] ?? 0),
        );
    }

    /**
     * @return array{tag:string,version:string,notes:string,html_url:string,published_at:string,zip:string,asset_api_url:string,error:string,fetched_at:int}
     */
    private static function empty_release(string $error): array {
        return array(
            'tag'           => '',
            'version'       => '',
            'notes'         => '',
            'html_url'      => 'https://github.com/' . self::REPO . '/releases',
            'published_at'  => '',
            'zip'           => '',
            'asset_api_url' => '',
            'error'         => $error,
            'fetched_at'    => time(),
        );
    }

    private static function installed_info(string $installed): object {
        return (object) array(
            'id'           => 'https://github.com/' . self::REPO,
            'slug'         => self::FOLDER,
            'plugin'       => self::plugin_file(),
            'new_version'  => self::normalize_version($installed),
            'url'          => 'https://github.com/' . self::REPO,
            'package'      => '',
            'requires'     => '6.0',
            'requires_php' => '8.0',
        );
    }

    private static function is_our_github_url(string $url): bool {
        $host = '';
        if (function_exists('wp_parse_url')) {
            $parsed = wp_parse_url($url, PHP_URL_HOST);
            $host   = is_string($parsed) ? $parsed : '';
        }
        if ($host === '') {
            $parts = parse_url($url);
            $host  = is_array($parts) ? (string) ($parts['host'] ?? '') : '';
        }
        $host = strtolower($host);
        if (! in_array($host, array('github.com', 'api.github.com', 'objects.githubusercontent.com'), true)) {
            return false;
        }
        return str_contains($url, self::REPO) || str_contains($url, self::ZIP_NAME);
    }

    private static function remove_tree(string $dir): void {
        if (! is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if (! is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                self::remove_tree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
