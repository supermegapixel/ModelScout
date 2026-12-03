<?php
/**
 * WP-CLI: wp smp-models sync
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    exit;
}

class SMP_Models_CLI {

    /**
     * Sync the AI model catalog from OpenRouter and LiteLLM.
     *
     * ## EXAMPLES
     *
     *     wp smp-models sync
     *
     * @param array<int, string>    $args
     * @param array<string, string> $assoc_args
     */
    public function sync(array $args, array $assoc_args): void {
        unset($args, $assoc_args);
        $result = SMP_Sync::run();
        if (empty($result['ok'])) {
            WP_CLI::error(isset($result['error']) ? (string) $result['error'] : 'Sync failed.');
        }
        $meta = is_array($result['meta'] ?? null) ? $result['meta'] : array();
        WP_CLI::success(
            sprintf(
                'Synced %d models, %d endpoints, %d labs, %d providers.',
                (int) ($meta['models'] ?? 0),
                (int) ($meta['endpoints'] ?? 0),
                (int) ($meta['labs'] ?? 0),
                (int) ($meta['providers'] ?? 0)
            )
        );
    }
}
