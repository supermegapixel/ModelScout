<?php
/**
 * Unit tests for the GitHub Releases updater. No network.
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

if (! function_exists('trailingslashit')) {
    function trailingslashit($string): string {
        return rtrim((string) $string, '/\\') . '/';
    }
}

if (! isset($failures) || ! is_array($failures)) {
    $failures = array();
}

if (! function_exists('smp_ok')) {
    function smp_ok(bool $cond, string $message): void {
        global $failures;
        if ($cond) {
            echo "  ok  {$message}\n";
            return;
        }
        $failures[] = $message;
        echo "  FAIL {$message}\n";
    }
}

if (! isset($GLOBALS['smp_transients']) || ! is_array($GLOBALS['smp_transients'])) {
    $GLOBALS['smp_transients'] = array();
}

if (! function_exists('get_transient')) {
    function get_transient($key) {
        return $GLOBALS['smp_transients'][ $key ] ?? false;
    }
}

if (! function_exists('set_transient')) {
    function set_transient($key, $value, $expiration = 0) {
        unset($expiration);
        $GLOBALS['smp_transients'][ $key ] = $value;
        return true;
    }
}

if (! function_exists('delete_transient')) {
    function delete_transient($key) {
        unset($GLOBALS['smp_transients'][ $key ]);
        return true;
    }
}

require_once dirname(__DIR__) . '/includes/class-smp-updater.php';

echo "Updater\n";

smp_ok(SMP_Updater::REPO === 'supermegapixel/ModelScout', 'updater targets supermegapixel/ModelScout');
smp_ok(SMP_Updater::API_URL === 'https://api.github.com/repos/supermegapixel/ModelScout/releases/latest', 'latest-release URL is the ModelScout repo');
smp_ok(SMP_Updater::ZIP_NAME === 'smp-ai-models-directory.zip', 'release asset name stays the plugin zip');
smp_ok(SMP_Updater::FOLDER === 'smp-ai-models-directory', 'install folder stays smp-ai-models-directory');

smp_ok(SMP_Updater::normalize_version('v1.0.2') === '1.0.2', 'v1.0.2 normalizes to 1.0.2');
smp_ok(SMP_Updater::normalize_version('V1.0.2') === '1.0.2', 'V1.0.2 normalizes to 1.0.2');
smp_ok(SMP_Updater::normalize_version('1.0.1') === '1.0.1', 'plain versions stay plain');
smp_ok(SMP_Updater::is_newer('v1.0.2', '1.0.1'), '1.0.2 is newer than 1.0.1');
smp_ok(! SMP_Updater::is_newer('1.0.1', '1.0.1'), 'the same version is not an update');
smp_ok(! SMP_Updater::is_newer('v1.0.0', '1.0.1'), 'an older tag is not an update');
smp_ok(! SMP_Updater::is_newer('', '1.0.1'), 'an empty tag is not an update');

$assets = array(
    array('name' => 'source.zip', 'browser_download_url' => 'https://example.com/source.zip'),
    array(
        'name'                   => 'smp-ai-models-directory.zip',
        'browser_download_url'   => 'https://github.com/supermegapixel/ModelScout/releases/download/v1.0.2/smp-ai-models-directory.zip',
        'url'                    => 'https://api.github.com/repos/supermegapixel/ModelScout/releases/assets/99',
    ),
);
$picked = SMP_Updater::pick_zip_asset($assets);
smp_ok(is_array($picked) && $picked['name'] === 'smp-ai-models-directory.zip', 'zip asset is chosen by file name');
smp_ok(SMP_Updater::pick_zip_asset(array(array('name' => 'readme.txt'))) === null, 'a release without the plugin zip is ignored');

$api = array(
    'tag_name'     => 'v1.0.2',
    'body'         => "Hello\n\n**Fixed** the cache.",
    'html_url'     => 'https://github.com/supermegapixel/ModelScout/releases/tag/v1.0.2',
    'published_at' => '2026-12-03T00:00:00Z',
    'assets'       => $assets,
);
$release = SMP_Updater::release_from_api($api);
smp_ok($release['version'] === '1.0.2', 'API tag becomes the comparable version');
smp_ok(str_ends_with($release['zip'], 'smp-ai-models-directory.zip'), 'package URL is the plugin zip');
smp_ok($release['error'] === '', 'a complete release has no error');

$calls = 0;
SMP_Updater::$transport = static function () use (&$calls, $api) {
    $calls++;
    return $api;
};
delete_transient(SMP_Updater::TRANSIENT);
$first  = SMP_Updater::get_release(false);
$second = SMP_Updater::get_release(false);
smp_ok($calls === 1, 'the GitHub release is cached in a transient');
smp_ok($second['version'] === $first['version'] && $second['zip'] === $first['zip'], 'cached release matches the fetched release');
$forced = SMP_Updater::get_release(true);
smp_ok($calls === 2 && $forced['version'] === '1.0.2', 'a forced check bypasses the transient');
SMP_Updater::$transport = null;

$info = SMP_Updater::plugin_details($first, '1.0.1');
smp_ok($info->name === 'SuperMegaPixel AI Models Directory', 'details modal names the plugin');
smp_ok($info->slug === 'smp-ai-models-directory', 'details slug matches the plugin folder');
smp_ok($info->version === '1.0.2', 'details modal shows the release version');
smp_ok($info->homepage === 'https://supermegapixel.com/models/', 'details homepage is the models page');
smp_ok(str_contains((string) $info->author, 'SuperMegaPixel'), 'details author is SuperMegaPixel');
smp_ok($info->download_link === $first['zip'], 'details download link is the release zip');
smp_ok(isset($info->sections['changelog']) && str_contains($info->sections['changelog'], 'Fixed'), 'changelog comes from the release notes');

$file      = 'smp-ai-models-directory/smp-ai-models-directory.php';
$transient = (object) array(
    'response'  => array(),
    'no_update' => array(),
    'checked'   => array(),
);
$with_update = SMP_Updater::apply_release($transient, $first, '1.0.1');
smp_ok(isset($with_update->response[ $file ]), 'a newer release is injected into update_plugins');
smp_ok($with_update->response[ $file ]->new_version === '1.0.2', 'injected update version is 1.0.2');
smp_ok($with_update->response[ $file ]->package === $first['zip'], 'injected package is the release zip');
smp_ok($with_update->checked[ $file ] === '1.0.1', 'WordPress is told which version is installed');

$current = SMP_Updater::apply_release($transient, $first, '1.0.2');
smp_ok(! isset($current->response[ $file ]), 'the installed version is not offered as an update');
smp_ok(isset($current->no_update[ $file ]), 'the current version is recorded as no_update');

$headers = SMP_Updater::request_headers('');
smp_ok(! isset($headers['Authorization']), 'public checks do not send a bearer token');
$authed = SMP_Updater::request_headers('test-token');
smp_ok(($authed['Authorization'] ?? '') === 'Bearer test-token', 'a token is sent as a bearer credential');
smp_ok(str_contains($authed['User-Agent'], 'SuperMegaPixel-AI-Models-Directory'), 'GitHub requests identify the plugin');

$root = sys_get_temp_dir() . '/smp-updater-' . bin2hex(random_bytes(4));
mkdir($root);
mkdir($root . '/smp-ai-models-directory-1.0.2');
file_put_contents($root . '/smp-ai-models-directory-1.0.2/smp-ai-models-directory.php', "<?php\n");
$moved = SMP_Updater::relocate_source($root . '/smp-ai-models-directory-1.0.2/', $root);
smp_ok(is_dir($root . '/smp-ai-models-directory'), 'upgrade folder is renamed to smp-ai-models-directory');
smp_ok(basename(rtrim($moved, '/')) === 'smp-ai-models-directory', 'relocate_source returns the canonical folder');
smp_ok(is_file($root . '/smp-ai-models-directory/smp-ai-models-directory.php'), 'plugin file survives the rename');
$kept = SMP_Updater::relocate_source($moved, $root);
smp_ok(basename(rtrim($kept, '/')) === 'smp-ai-models-directory', 'an already-correct folder is left in place');
SMP_Updater::relocate_source($root . '/does-not-exist', $root);

$outside = sys_get_temp_dir() . '/smp-updater-outside-' . bin2hex(random_bytes(4));
mkdir($outside);
file_put_contents($outside . '/keep.txt', 'safe');
$untouched = SMP_Updater::relocate_source($outside, $root);
smp_ok(is_file($outside . '/keep.txt'), 'directories outside the upgrade temp dir are not moved');
@unlink($outside . '/keep.txt');
@rmdir($outside);
@unlink($root . '/smp-ai-models-directory/smp-ai-models-directory.php');
@rmdir($root . '/smp-ai-models-directory');
@rmdir($root);
