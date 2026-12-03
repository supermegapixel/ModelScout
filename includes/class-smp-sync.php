<?php
/**
 * Fetch OpenRouter and LiteLLM, then publish the merged catalog.
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    exit;
}

class SMP_Sync {

    /**
     * @return array{ok: bool, error?: string, meta?: array<string, mixed>}
     */
    public static function run(): array {
        if (get_transient('smp_ai_models_sync_lock')) {
            return array(
                'ok'    => false,
                'error' => 'A sync is already running.',
            );
        }

        set_transient('smp_ai_models_sync_lock', 1, 10 * MINUTE_IN_SECONDS);
        $started = microtime(true);

        try {
            if (function_exists('set_time_limit')) {
                @set_time_limit(180);
            }

            $open_router = self::fetch_json(SMP_Normalizer::OPENROUTER_URL);
            $lite_llm    = self::fetch_json(SMP_Normalizer::LITELLM_URL);
            $catalog     = SMP_Normalizer::merge($open_router, $lite_llm, gmdate('c'));
            $models      = (int) ($catalog['stats']['models'] ?? 0);
            if ($models < 20) {
                throw new RuntimeException('The merged catalog was unexpectedly small (' . $models . ' models).');
            }

            SMP_Catalog::write($catalog);
            $meta = self::meta_from_catalog($catalog, $started, '');
            update_option(SMP_Catalog::OPTION, $meta, false);

            return array(
                'ok'   => true,
                'meta' => $meta,
            );
        } catch (Throwable $error) {
            $previous = get_option(SMP_Catalog::OPTION, array());
            if (! is_array($previous)) {
                $previous = array();
            }
            $previous['last_error']     = $error->getMessage();
            $previous['last_error_gmt'] = gmdate('c');
            update_option(SMP_Catalog::OPTION, $previous, false);

            return array(
                'ok'    => false,
                'error' => $error->getMessage(),
            );
        } finally {
            delete_transient('smp_ai_models_sync_lock');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function fetch_json(string $url): array {
        $response = wp_remote_get(
            $url,
            array(
                'timeout'     => 60,
                'redirection' => 3,
                'headers'     => array(
                    'Accept'     => 'application/json',
                    'User-Agent' => 'SuperMegaPixel-AI-Models-Directory/' . SMP_AI_MODELS_VERSION . '; https://supermegapixel.com',
                ),
            )
        );

        if (is_wp_error($response)) {
            throw new RuntimeException($url . ' — ' . $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException($url . ' returned HTTP ' . $code . '.');
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode(is_string($body) ? $body : '', true);
        if (! is_array($data)) {
            throw new RuntimeException($url . ' did not return JSON.');
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $catalog
     * @return array<string, mixed>
     */
    private static function meta_from_catalog(array $catalog, float $started, string $error): array {
        $stats = is_array($catalog['stats'] ?? null) ? $catalog['stats'] : array();
        return array(
            'last_synced'     => time(),
            'last_synced_gmt' => (string) ($catalog['generated_at'] ?? gmdate('c')),
            'models'          => (int) ($stats['models'] ?? 0),
            'endpoints'       => (int) ($stats['endpoints'] ?? 0),
            'labs'            => (int) ($stats['labs'] ?? 0),
            'providers'       => (int) ($stats['providers'] ?? 0),
            'free_models'     => (int) ($stats['free_models'] ?? 0),
            'duration_ms'     => (int) round((microtime(true) - $started) * 1000),
            'last_error'      => $error,
            'sources'         => is_array($catalog['sources'] ?? null) ? $catalog['sources'] : array(),
        );
    }
}
