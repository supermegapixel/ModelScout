<?php
/**
 * Merge OpenRouter and LiteLLM into one canonical model catalog.
 *
 * This class is pure PHP (no WordPress) so cron, WP-CLI, and the test
 * runner can share it.
 *
 * @package SMP_AI_Models
 */

if (! defined('ABSPATH')) {
    exit;
}

class SMP_Normalizer {

    public const OPENROUTER_URL = 'https://openrouter.ai/api/v1/models';

    public const LITELLM_URL = 'https://raw.githubusercontent.com/BerriAI/litellm/main/model_prices_and_context_window.json';

    private const MODE_MAP = array(
        'chat'                => 'chat',
        'completion'          => 'chat',
        'responses'           => 'chat',
        'embedding'           => 'embedding',
        'image_generation'    => 'image',
        'image_edit'          => 'image',
        'audio_speech'        => 'speech',
        'audio_transcription' => 'transcription',
        'rerank'              => 'decision',
        'decisions'           => 'decision',
        'moderation'          => 'decision',
    );

    /** Local runners and private deployments. A $0 price here is not a public free tier. */
    private const SKIP_PROVIDERS = array(
        'ollama'                  => true,
        'lemonade'                => true,
        'vllm'                    => true,
        'llamacpp'                => true,
        'lm_studio'               => true,
        'petals'                  => true,
        'sagemaker'               => true,
        'microsoft_365_copilot'   => true,
    );

    private const NAMESPACES = array(
        'openai', 'anthropic', 'google', 'gemini', 'meta-llama', 'meta', 'mistralai', 'mistral',
        'cohere', 'deepseek', 'deepseek-ai', 'qwen', 'alibaba', 'x-ai', 'xai', 'nvidia', 'amazon',
        'microsoft', 'ai21', 'moonshotai', 'moonshot', 'stabilityai', 'black-forest-labs',
        'nousresearch', 'huggingface', 'openrouter', 'azure', 'aws', 'bedrock', 'groq',
        'together', 'togethercomputer', 'fireworks', 'deepinfra', 'replicate', 'cloudflare',
        'perplexity', 'z-ai', 'zai', 'vertex', 'databricks', 'github', 'recraft', 'ideogram',
        'workers-ai', 'featherless-ai',
    );

    private const PROVIDER_KEY_ALIASES = array(
        'bedrock_converse'              => 'bedrock',
        'bedrock_mantle'                => 'bedrock',
        'vertex_ai-language-models'     => 'vertex_ai',
        'vertex_ai-anthropic_models'    => 'vertex_ai',
        'vertex_ai-mistral_models'      => 'vertex_ai',
        'vertex_ai-llama_models'        => 'vertex_ai',
        'cohere_chat'                   => 'cohere',
        'x-ai'                          => 'xai',
        'z-ai'                          => 'zai',
        'meta-llama'                    => 'meta',
        'mistralai'                     => 'mistral',
        'qwen_ai_platform'              => 'dashscope',
        'qwencloud'                     => 'dashscope',
        'workers-ai'                    => 'cloudflare',
    );

    private const PROVIDER_NAMES = array(
        'openai'            => 'OpenAI',
        'azure'             => 'Azure',
        'azure_ai'          => 'Azure AI',
        'anthropic'         => 'Anthropic',
        'google'            => 'Google',
        'gemini'            => 'Google',
        'vertex_ai'         => 'Vertex AI',
        'bedrock'           => 'AWS Bedrock',
        'groq'              => 'Groq',
        'together_ai'       => 'Together',
        'together'          => 'Together',
        'fireworks_ai'      => 'Fireworks',
        'fireworks'         => 'Fireworks',
        'deepinfra'         => 'DeepInfra',
        'mistral'           => 'Mistral',
        'cohere'            => 'Cohere',
        'perplexity'        => 'Perplexity',
        'xai'               => 'xAI',
        'deepseek'          => 'DeepSeek',
        'cloudflare'        => 'Cloudflare',
        'replicate'         => 'Replicate',
        'fal_ai'            => 'fal',
        'novita'            => 'Novita',
        'nebius'            => 'Nebius',
        'parasail'          => 'Parasail',
        'cerebras'          => 'Cerebras',
        'sambanova'         => 'SambaNova',
        'nvidia_nim'        => 'NVIDIA NIM',
        'nvidia'            => 'NVIDIA',
        'hyperbolic'        => 'Hyperbolic',
        'databricks'        => 'Databricks',
        'github_copilot'    => 'GitHub',
        'dashscope'         => 'Alibaba',
        'zai'               => 'Z.AI',
        'moonshot'          => 'Moonshot',
        'minimax'           => 'MiniMax',
        'ai21'              => 'AI21',
        'voyage'            => 'Voyage',
        'jina'              => 'Jina',
        'nomic'             => 'Nomic',
        'stability'         => 'Stability',
        'recraft'           => 'Recraft',
        'ideogram'          => 'Ideogram',
        'lambda_ai'         => 'Lambda',
        'deepgram'          => 'Deepgram',
        'baseten'           => 'Baseten',
        'meta'              => 'Meta',
        'amazon'            => 'Amazon',
        'microsoft'         => 'Microsoft',
        'qwen'              => 'Alibaba',
        'alibaba'           => 'Alibaba',
        'openrouter'        => 'OpenRouter',
        'vercel_ai_gateway' => 'Vercel',
        'friendliai'        => 'Friendli',
        'featherless_ai'    => 'Featherless',
        'crusoe'            => 'Crusoe',
        'kluster'           => 'Kluster',
        'chutes'            => 'Chutes',
        'publicai'          => 'Public AI',
        'gradient_ai'       => 'Gradient',
        'hostinger_router'  => 'Hostinger',
        'black_forest_labs' => 'Black Forest Labs',
        'aiml'              => 'AI/ML API',
        'gmi'               => 'GMI',
        'volcengine'        => 'Volcengine',
        'tencent'           => 'Tencent',
        'snowflake'         => 'Snowflake',
        'oci'               => 'Oracle',
        'watsonx'           => 'watsonx',
        'inferenceapis'     => 'Inference',
    );

    private const CREATOR_PROVIDERS = array(
        'openai'     => 'OpenAI',
        'anthropic'  => 'Anthropic',
        'google'     => 'Google',
        'gemini'     => 'Google',
        'meta'       => 'Meta',
        'meta-llama' => 'Meta',
        'mistral'    => 'Mistral',
        'mistralai'  => 'Mistral',
        'cohere'     => 'Cohere',
        'deepseek'   => 'DeepSeek',
        'xai'        => 'xAI',
        'x-ai'       => 'xAI',
        'amazon'     => 'Amazon',
        'microsoft'  => 'Microsoft',
        'nvidia'     => 'NVIDIA',
        'perplexity' => 'Perplexity',
        'ai21'       => 'AI21',
        'minimax'    => 'MiniMax',
        'zai'        => 'Z.AI',
        'z-ai'       => 'Z.AI',
        'stability'  => 'Stability AI',
        'qwen'       => 'Alibaba (Qwen)',
        'dashscope'  => 'Alibaba (Qwen)',
    );

    /**
     * USD per token → USD per 1M tokens. Negative values mean "unknown".
     *
     * @param mixed $per_token
     */
    public static function per_million($per_token): ?float {
        if ($per_token === null || $per_token === '' || ! is_numeric($per_token)) {
            return null;
        }
        $n = (float) $per_token;
        if ($n < 0) {
            return null;
        }
        return round($n * 1000000, 6);
    }

    /**
     * Cost of one request.
     *
     * Token and per-million-character prices are USD per 1,000,000 units.
     * Image, query, and minute prices are USD per unit.
     */
    public static function request_cost(?float $input_price, ?float $output_price, string $unit, float $input_qty, float $output_qty): ?float {
        if ($input_price === null && $output_price === null) {
            return null;
        }
        $input_price  = $input_price ?? 0.0;
        $output_price = $output_price ?? 0.0;
        if ($unit === 'image' || $unit === 'query' || $unit === 'minute') {
            $cost = ($input_qty * $input_price) + ($output_qty * $output_price);
        } else {
            $cost = ($input_qty / 1000000) * $input_price + ($output_qty / 1000000) * $output_price;
        }
        return round($cost, 8);
    }

    public static function format_context(int $tokens): string {
        if ($tokens <= 0) {
            return '—';
        }
        if ($tokens >= 1000000) {
            $millions = $tokens / 1000000;
            if (abs($millions - round($millions)) < 0.05) {
                return (string) (int) round($millions) . 'M';
            }
            return number_format($millions, 1, '.', '') . 'M';
        }
        if ($tokens >= 1000) {
            return (string) (int) round($tokens / 1000) . 'K';
        }
        return (string) $tokens;
    }

    public static function format_released(?int $timestamp): string {
        if ($timestamp === null || $timestamp <= 0) {
            return '—';
        }
        return gmdate('M Y', $timestamp);
    }

    public static function format_money(?float $amount): string {
        if ($amount === null) {
            return '—';
        }
        if (abs($amount) < 0.0000001) {
            return 'Free';
        }
        $abs      = abs($amount);
        $decimals = $abs >= 0.01 ? 4 : 6;
        $text     = rtrim(rtrim(number_format($amount, $decimals, '.', ''), '0'), '.');
        if (! str_contains($text, '.')) {
            $text .= '.00';
        } elseif ($abs >= 0.01) {
            $fraction = strlen(substr(strrchr($text, '.'), 1));
            if ($fraction < 2) {
                $text = number_format((float) $text, 2, '.', '');
            }
        }
        return '$' . $text;
    }

    /**
     * @param array<string, mixed> $open_router Full API payload or a list of models.
     * @param array<string, mixed> $lite_llm    LiteLLM map keyed by model id.
     * @return array<string, mixed>
     */
    public static function merge(array $open_router, array $lite_llm, ?string $generated_at = null): array {
        $hosts   = self::host_set($lite_llm);
        $models  = array();
        $sources = array(
            'openrouter' => array('fetched' => 0, 'used' => 0),
            'litellm'    => array('fetched' => 0, 'used' => 0),
        );

        $records = $open_router['data'] ?? null;
        if (! is_array($records)) {
            $records = self::is_list_array($open_router) ? $open_router : array();
        }
        $sources['openrouter']['fetched'] = count($records);

        $rank = 0;
        foreach ($records as $row) {
            if (! is_array($row)) {
                continue;
            }
            $built = self::from_openrouter($row, $rank, $hosts);
            $rank++;
            if ($built === null) {
                continue;
            }
            self::add_record($models, $built);
            $sources['openrouter']['used']++;
        }

        foreach ($lite_llm as $key => $row) {
            if (! is_string($key) || ! is_array($row)) {
                continue;
            }
            $sources['litellm']['fetched']++;
            $built = self::from_litellm($key, $row, $hosts);
            if ($built === null) {
                continue;
            }
            self::add_record($models, $built);
            $sources['litellm']['used']++;
        }

        return self::finalize($models, $sources, $generated_at ?? gmdate('c'));
    }

    /**
     * @param array<string, mixed> $lite_llm
     * @return array<string, bool>
     */
    private static function host_set(array $lite_llm): array {
        $hosts = array();
        foreach (self::NAMESPACES as $name) {
            $hosts[$name] = true;
        }
        foreach ($lite_llm as $row) {
            if (! is_array($row)) {
                continue;
            }
            $provider = $row['litellm_provider'] ?? null;
            if (! is_string($provider) || $provider === '' || str_contains($provider, ' ') || strlen($provider) > 60) {
                continue;
            }
            $hosts[strtolower($provider)] = true;
        }
        return $hosts;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, bool>  $hosts
     * @return array<string, mixed>|null
     */
    private static function from_openrouter(array $row, int $rank, array $hosts): ?array {
        $raw_id = isset($row['id']) ? trim((string) $row['id']) : '';
        if ($raw_id === '' || str_starts_with($raw_id, '~')) {
            return null;
        }
        $pricing = is_array($row['pricing'] ?? null) ? $row['pricing'] : array();
        $prompt  = $pricing['prompt'] ?? null;
        if (is_numeric($prompt) && (float) $prompt < 0) {
            return null;
        }

        $provider_raw = strtolower(strtok($raw_id, '/'));
        $provider_key = self::provider_key($provider_raw);
        $identity     = self::identity($raw_id, $hosts);
        if ($identity['slug'] === '') {
            return null;
        }

        $display_name = isset($row['name']) ? (string) $row['name'] : '';
        $display_lab  = self::lab_from_display_name($display_name);
        $lab          = self::resolve_lab($identity['slug'], $raw_id, $provider_key, $display_lab);
        $prices       = self::prices_from_token_fields(
            self::per_million($pricing['prompt'] ?? null),
            self::per_million($pricing['completion'] ?? null),
            self::per_million($pricing['input_cache_read'] ?? null),
            'chat'
        );

        $arch   = is_array($row['architecture'] ?? null) ? $row['architecture'] : array();
        $inputs = is_array($arch['input_modalities'] ?? null) ? $arch['input_modalities'] : array();
        $params = is_array($row['supported_parameters'] ?? null) ? $row['supported_parameters'] : array();
        $slug   = $identity['slug'];
        $blob   = strtolower($slug . ' ' . $raw_id . ' ' . $display_name);

        $context = 0;
        if (isset($row['context_length']) && is_numeric($row['context_length'])) {
            $context = (int) $row['context_length'];
        }
        $top = is_array($row['top_provider'] ?? null) ? $row['top_provider'] : array();
        if (isset($top['context_length']) && is_numeric($top['context_length'])) {
            $context = max($context, (int) $top['context_length']);
        }

        return array(
            'raw_id'       => $raw_id,
            'provider_key' => $provider_key,
            'provider'     => self::provider_name($provider_key),
            'region'       => $identity['region'],
            'slug'         => $slug,
            'lab'          => $lab,
            'name'         => self::clean_model_name($display_name, $slug),
            'name_score'   => self::name_score(self::clean_model_name($display_name, $slug), 'openrouter'),
            'category'     => self::category_from_openrouter($blob, $inputs, is_array($arch['output_modalities'] ?? null) ? $arch['output_modalities'] : array()),
            'context'      => self::sane_context($context),
            'input'        => $prices['input'],
            'output'       => $prices['output'],
            'cache'        => $prices['cache'],
            'unit'         => $prices['unit'],
            'free'         => $prices['free'] || $identity['tier'] === 'free',
            'vision'       => in_array('image', $inputs, true) || in_array('video', $inputs, true),
            'reasoning'    => ! empty($row['reasoning']) || (bool) preg_match('/reason|thinking|-r1(?:[^a-z0-9]|$)/', $blob),
            'tools'        => in_array('tools', $params, true) || in_array('tool_choice', $params, true),
            'json'         => in_array('response_format', $params, true) || in_array('structured_outputs', $params, true),
            'audio'        => in_array('audio', $inputs, true),
            'rank'         => $rank,
            'description'  => self::plain_text(isset($row['description']) ? (string) $row['description'] : ''),
            'source'       => 'openrouter',
            'released'     => self::released_stamp($row, $raw_id),
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, bool>  $hosts
     * @return array<string, mixed>|null
     */
    private static function from_litellm(string $key, array $row, array $hosts): ?array {
        if ($key === 'sample_spec' || str_contains($key, '*')) {
            return null;
        }
        $mode = $row['mode'] ?? null;
        if (! is_string($mode) || ! isset(self::MODE_MAP[$mode])) {
            return null;
        }
        $provider_raw = isset($row['litellm_provider']) && is_string($row['litellm_provider'])
            ? strtolower($row['litellm_provider'])
            : '';
        if ($provider_raw === '' || isset(self::SKIP_PROVIDERS[$provider_raw]) || str_contains($provider_raw, ' ')) {
            return null;
        }

        $provider_key = self::provider_key($provider_raw);
        $identity     = self::identity($key, $hosts);
        if ($identity['slug'] === '' || strlen($identity['slug']) < 2) {
            return null;
        }

        $category = self::MODE_MAP[$mode];
        $prices   = self::prices_from_litellm($row, $category);
        $context  = 0;
        foreach (array('max_input_tokens', 'max_tokens') as $field) {
            if (isset($row[$field]) && is_numeric($row[$field])) {
                $context = max($context, (int) $row[$field]);
            }
        }
        if ($prices['input'] === null && $prices['output'] === null && $context === 0) {
            return null;
        }

        $blob = strtolower($identity['slug'] . ' ' . $key);
        return array(
            'raw_id'       => $key,
            'provider_key' => $provider_key,
            'provider'     => self::provider_name($provider_key),
            'region'       => $identity['region'],
            'slug'         => $identity['slug'],
            'lab'          => self::resolve_lab($identity['slug'], $key, $provider_key, null),
            'name'         => $identity['slug'],
            'name_score'   => self::name_score($identity['slug'], 'litellm'),
            'category'     => $category,
            'context'      => self::sane_context($context),
            'input'        => $prices['input'],
            'output'       => $prices['output'],
            'cache'        => $prices['cache'],
            'unit'         => $prices['unit'],
            'free'         => $prices['free'] || $identity['tier'] === 'free',
            'vision'       => ! empty($row['supports_vision']),
            'reasoning'    => ! empty($row['supports_reasoning']) || (bool) preg_match('/reason|thinking|-r1(?:[^a-z0-9]|$)/', $blob),
            'tools'        => ! empty($row['supports_function_calling']) || ! empty($row['supports_tool_choice']),
            'json'         => ! empty($row['supports_response_schema']),
            'audio'        => ! empty($row['supports_audio_input']) || ! empty($row['supports_audio_output']),
            'rank'         => null,
            'description'  => '',
            'source'       => 'litellm',
            'released'     => self::released_stamp($row, $key),
        );
    }

    /**
     * @param array<string, array<string, mixed>> $models
     * @param array<string, mixed>                $record
     */
    private static function add_record(array &$models, array $record): void {
        $lab_key = self::lab_key($record['lab']);
        $id      = $lab_key . '/' . $record['slug'];
        if (! isset($models[$id])) {
            $models[$id] = array(
                'id'           => $id,
                'slug'         => $record['slug'],
                'lab'          => $record['lab'],
                'lab_key'      => $lab_key,
                'name'         => $record['name'],
                'name_score'   => $record['name_score'],
                'description'  => $record['description'],
                'rank'         => $record['rank'] === null ? 1000000 : (int) $record['rank'],
                'categories'   => array(),
                'caps'         => array(
                    'vision'    => false,
                    'reasoning' => false,
                    'tools'     => false,
                    'json'      => false,
                    'audio'     => false,
                ),
                'copy_id'      => null,
                'copy_len'     => PHP_INT_MAX,
                'released'     => null,
                'endpoints'    => array(),
            );
        }

        $bucket = &$models[$id];
        if ($record['name_score'] > $bucket['name_score'] && $record['name'] !== '') {
            $bucket['name']       = $record['name'];
            $bucket['name_score'] = $record['name_score'];
        }
        if ($record['description'] !== '' && strlen($record['description']) > strlen($bucket['description'])) {
            $bucket['description'] = $record['description'];
        }
        if ($record['rank'] !== null) {
            $bucket['rank'] = min($bucket['rank'], (int) $record['rank']);
        }
        if (! empty($record['released'])) {
            $released = (int) $record['released'];
            $bucket['released'] = $bucket['released'] === null ? $released : min((int) $bucket['released'], $released);
        }
        $bucket['categories'][$record['category']] = ($bucket['categories'][$record['category']] ?? 0) + 1;
        foreach (array('vision', 'reasoning', 'tools', 'json', 'audio') as $cap) {
            if (! empty($record[$cap])) {
                $bucket['caps'][$cap] = true;
            }
        }
        if ($record['source'] === 'openrouter') {
            $candidate = (string) $record['raw_id'];
            $better    = $bucket['copy_id'] === null
                || str_contains((string) $bucket['copy_id'], ':')
                || (strlen($candidate) < $bucket['copy_len'] && ! str_contains($candidate, ':free'));
            if ($better && ! str_contains($candidate, ':free')) {
                $bucket['copy_id']  = $candidate;
                $bucket['copy_len'] = strlen($candidate);
            } elseif ($bucket['copy_id'] === null) {
                $bucket['copy_id']  = $candidate;
                $bucket['copy_len'] = strlen($candidate);
            }
        }

        $price_key = ($record['input'] === null ? 'n' : (string) round((float) $record['input'], 5))
            . '|' . ($record['output'] === null ? 'n' : (string) round((float) $record['output'], 5));
        $dedup = $record['provider_key'] . '|' . $record['unit'] . '|' . ($record['free'] ? 'free' : 'std') . '|' . $price_key;
        if (! isset($bucket['endpoints'][$dedup])) {
            $bucket['endpoints'][$dedup] = array(
                'id'       => (string) $record['raw_id'],
                'provider' => (string) $record['provider'],
                'regions'  => array(),
                'context'  => (int) $record['context'],
                'input'    => $record['input'],
                'output'   => $record['output'],
                'cache'    => $record['cache'],
                'unit'     => (string) $record['unit'],
                'free'     => (bool) $record['free'],
                'source'   => (string) $record['source'],
            );
        }
        $endpoint = &$bucket['endpoints'][$dedup];
        if ($record['region'] !== '') {
            $endpoint['regions'][$record['region']] = self::region_label($record['region']);
        }
        $endpoint['context'] = max($endpoint['context'], (int) $record['context']);
        if (! empty($record['free'])) {
            $endpoint['free'] = true;
        }
        if ($record['cache'] !== null && ($endpoint['cache'] === null || $record['cache'] < $endpoint['cache'])) {
            $endpoint['cache'] = $record['cache'];
        }
        if ($record['source'] === 'openrouter' && $endpoint['source'] !== 'openrouter') {
            $endpoint['source'] = 'both';
            $endpoint['id']     = (string) $record['raw_id'];
        } elseif ($endpoint['source'] === $record['source'] && strlen((string) $record['raw_id']) < strlen($endpoint['id'])) {
            $endpoint['id'] = (string) $record['raw_id'];
        }
        unset($endpoint, $bucket);
    }

    /**
     * @param array<string, array<string, mixed>> $models
     * @param array<string, array<string, int>>   $sources
     * @return array<string, mixed>
     */
    private static function finalize(array $models, array $sources, string $generated_at): array {
        $list          = array();
        $labs          = array();
        $providers     = array();
        $categories    = array(
            'chat'          => 0,
            'embedding'     => 0,
            'image'         => 0,
            'speech'        => 0,
            'transcription' => 0,
            'decision'      => 0,
        );
        $endpoint_count = 0;
        $free_models    = 0;
        $token_prices   = array();

        foreach ($models as $bucket) {
            $endpoints = array_values($bucket['endpoints']);
            if (! $endpoints) {
                continue;
            }
            usort(
                $endpoints,
                static function (array $a, array $b): int {
                    $ap = $a['input'] === null ? INF : (float) $a['input'];
                    $bp = $b['input'] === null ? INF : (float) $b['input'];
                    if ($ap === $bp) {
                        return strcmp($a['provider'] . $a['id'], $b['provider'] . $b['id']);
                    }
                    return $ap <=> $bp;
                }
            );
            if (count($endpoints) > 24) {
                $endpoints = array_slice($endpoints, 0, 24);
            }

            $unit_votes = array();
            $context    = 0;
            $provider_names = array();
            foreach ($endpoints as &$endpoint) {
                $regions = array_values($endpoint['regions']);
                sort($regions);
                $endpoint['region'] = self::join_regions($regions);
                unset($endpoint['regions']);
                $unit_votes[$endpoint['unit']] = ($unit_votes[$endpoint['unit']] ?? 0) + 1;
                $context = max($context, (int) $endpoint['context']);
                $provider_names[$endpoint['provider']] = true;
                $providers[$endpoint['provider']] = true;
            }
            unset($endpoint);

            $unit = self::pick_unit($unit_votes);
            $input = null;
            $output = null;
            $cache = null;
            $free = false;
            $paid_input = null;
            $paid_output = null;
            foreach ($endpoints as $endpoint) {
                if (! empty($endpoint['free'])) {
                    $free = true;
                }
                if ($endpoint['unit'] !== $unit) {
                    continue;
                }
                $endpoint_free = ! empty($endpoint['free'])
                    || (
                        $endpoint['input'] !== null && abs((float) $endpoint['input']) < 0.0000001
                        && ($endpoint['output'] === null || abs((float) $endpoint['output']) < 0.0000001)
                    );
                if ($endpoint_free) {
                    $free = true;
                }
                if ($endpoint['cache'] !== null && ($cache === null || $endpoint['cache'] < $cache)) {
                    $cache = $endpoint['cache'];
                }
                if ($endpoint_free) {
                    continue;
                }
                if ($endpoint['input'] !== null && ($paid_input === null || $endpoint['input'] < $paid_input)) {
                    $paid_input = $endpoint['input'];
                }
                if ($endpoint['output'] !== null && ($paid_output === null || $endpoint['output'] < $paid_output)) {
                    $paid_output = $endpoint['output'];
                }
            }
            if ($paid_input !== null || $paid_output !== null) {
                $input  = $paid_input;
                $output = $paid_output;
            } elseif ($free) {
                $input  = 0.0;
                $output = 0.0;
            }

            $category = self::pick_category($bucket['categories'], $bucket['slug']);
            if (! isset($categories[$category])) {
                $category = 'chat';
            }
            $categories[$category]++;
            $labs[$bucket['lab']] = ($labs[$bucket['lab']] ?? 0) + 1;
            $endpoint_count += count($endpoints);
            if ($free) {
                $free_models++;
            }
            if ($unit === 'token' && $bucket['rank'] < 100000 && $input !== null && $input >= 0.01 && $input <= 500) {
                $token_prices[] = (float) $input;
            }

            $provider_list = array_keys($provider_names);
            sort($provider_list);
            $search_ids = array();
            $region_parts = array();
            foreach ($endpoints as $endpoint) {
                $search_ids[] = $endpoint['id'];
                if ($endpoint['region'] !== '') {
                    foreach (explode(' / ', (string) $endpoint['region']) as $part) {
                        $region_parts[] = $part;
                    }
                }
            }
            $region   = self::join_regions($region_parts);
            $released = isset($bucket['released']) ? $bucket['released'] : null;
            $search = strtolower(
                $bucket['name'] . ' ' . $bucket['lab'] . ' ' . $bucket['id'] . ' ' . $bucket['slug'] . ' '
                . implode(' ', $provider_list) . ' ' . implode(' ', $search_ids)
                . ' ' . $region . ' ' . ($released ? gmdate('Y', (int) $released) : '')
            );

            $list[] = array(
                'id'              => $bucket['id'],
                'slug'            => $bucket['slug'],
                'name'            => $bucket['name'] !== '' ? $bucket['name'] : $bucket['slug'],
                'lab'             => $bucket['lab'],
                'category'        => $category,
                'region'          => $region,
                'released'        => $released,
                'context'         => $context,
                'input'           => $input,
                'output'          => $output,
                'cache'           => $cache,
                'unit'            => $unit,
                'free'            => $free,
                'capabilities'    => $bucket['caps'],
                'provider_count'  => count($provider_list),
                'providers'       => $provider_list,
                'endpoint_count'  => count($endpoints),
                'rank'            => (int) $bucket['rank'],
                'description'     => $bucket['description'],
                'copy_id'         => $bucket['copy_id'] ?: $bucket['id'],
                'search'          => $search,
                'endpoints'       => $endpoints,
            );
        }

        usort(
            $list,
            static function (array $a, array $b): int {
                if ($a['rank'] === $b['rank']) {
                    if ($a['endpoint_count'] === $b['endpoint_count']) {
                        return strcasecmp($a['name'], $b['name']);
                    }
                    return $b['endpoint_count'] <=> $a['endpoint_count'];
                }
                return $a['rank'] <=> $b['rank'];
            }
        );

        $lab_rows = array();
        foreach ($labs as $name => $count) {
            $lab_rows[] = array('name' => $name, 'count' => $count);
        }
        usort(
            $lab_rows,
            static function (array $a, array $b): int {
                return strcasecmp($a['name'], $b['name']);
            }
        );

        $spread = null;
        $min_in = null;
        $max_in = null;
        if (count($token_prices) >= 2) {
            $min_in = min($token_prices);
            $max_in = max($token_prices);
            if ($min_in > 0) {
                $spread = (int) round($max_in / $min_in);
            }
        }

        $provider_list = array_keys($providers);
        sort($provider_list);

        return array(
            'version'      => 1,
            'generated_at' => $generated_at,
            'sources'      => $sources,
            'stats'        => array(
                'models'       => count($list),
                'endpoints'    => $endpoint_count,
                'labs'         => count($lab_rows),
                'providers'    => count($provider_list),
                'free_models'  => $free_models,
                'categories'   => $categories,
                'price_spread' => $spread,
                'min_input'    => $min_in,
                'max_input'    => $max_in,
            ),
            'labs'         => $lab_rows,
            'providers'    => $provider_list,
            'models'       => $list,
        );
    }

    /**
     * @param array<string, bool> $hosts
     * @return array{slug: string, region: string, tier: string}
     */
    private static function identity(string $raw_id, array $hosts): array {
        $raw      = strtolower(trim($raw_id));
        $segments = array_values(array_filter(explode('/', $raw), static function ($part) {
            return $part !== '';
        }));
        $region = '';
        for ($pass = 0; $pass < 3; $pass++) {
            $guard = 0;
            while (count($segments) > 1 && isset($hosts[$segments[0]]) && $guard < 8) {
                array_shift($segments);
                $guard++;
            }
            $kept = array();
            foreach ($segments as $segment) {
                if (self::is_size_or_quality($segment) || self::is_path_junk($segment)) {
                    continue;
                }
                if (count($segments) > 1 && self::is_region($segment)) {
                    if ($region === '') {
                        $region = $segment;
                    }
                    continue;
                }
                $kept[] = $segment;
            }
            if (! $kept || $kept === $segments) {
                if ($kept) {
                    $segments = $kept;
                }
                break;
            }
            $segments = $kept;
        }
        if (! $segments) {
            $segments = array($raw);
        }

        $model = str_replace(array('_', '.', '/'), '-', implode('-', $segments));
        $model = ltrim($model, '@');
        $model = preg_replace('/^(cf|bedrock|vertex-ai|vertex|azure|replicate|fal-ai|fal)-+/', '', $model) ?? $model;
        $tier  = 'std';
        if (preg_match('/:(free|nitro|floor|extended|exacto|flex|thinking|beta)$/', $model, $match)) {
            if ($match[1] === 'free') {
                $tier = 'free';
            }
            $model = substr($model, 0, -strlen($match[0]));
        }
        $model = preg_replace('/:-?\d+$/', '', $model) ?? $model;
        if (preg_match('/v\d+:\d+/', $raw)) {
            $model = preg_replace('/-v\d+$/', '', $model) ?? $model;
        }
        $model = preg_replace('/-20\d{2}-\d{2}-\d{2}/', '', $model) ?? $model;
        $model = preg_replace('/-20\d{6}/', '', $model) ?? $model;
        $model = preg_replace('/-0\d{3}$/', '', $model) ?? $model;
        $model = preg_replace('/-(fp4|fp8|fp16|bf16|nvfp4|awq|gptq|int4|int8|w8a8|w4a16)$/', '', $model) ?? $model;
        $model = self::strip_lab_prefix($model);
        $model = preg_replace('/-+/', '-', $model) ?? $model;
        $model = trim($model, '-');

        return array(
            'slug'   => $model,
            'region' => $region,
            'tier'   => $tier,
        );
    }

    private static function strip_lab_prefix(string $model): string {
        $prefixes = array(
            'openai', 'anthropic', 'google', 'meta-llama', 'meta', 'mistralai', 'mistral', 'cohere',
            'deepseek-ai', 'deepseek', 'alibaba', 'qwen', 'x-ai', 'xai', 'nvidia', 'amazon', 'microsoft',
            'ai21', 'moonshotai', 'moonshot', 'stabilityai', 'black-forest-labs', 'nousresearch',
            'huggingface', 'z-ai', 'zai', 'recraftai',
        );
        foreach ($prefixes as $prefix) {
            $needle = $prefix . '-';
            if (! str_starts_with($model, $needle)) {
                continue;
            }
            $rest = substr($model, strlen($needle));
            if ($rest === '' || strlen($rest) < 2) {
                continue;
            }
            if (preg_match('/\d/', $rest) || preg_match('/^(gpt|claude|gemini|gemma|llama|mistral|mixtral|command|nova|titan|grok|qwen|deepseek|phi|nemotron|glm|kimi|flux|dall|whisper|tts|embed|rerank|sonar|jamba|pixtral|codestral|devstral|sdxl|stable|o1|o3|o4)/', $rest)) {
                return $rest;
            }
        }
        return $model;
    }

    private static function is_path_junk(string $segment): bool {
        return in_array($segment, array(
            'accounts', 'models', 'model', 'official', 'deployments', 'deployment',
            'ranking', 'providers', 'library', 'repos', 'repo', 'huggingface',
        ), true);
    }

    private static function is_size_or_quality(string $segment): bool {
        if (preg_match('/^\d{2,5}-x-\d{2,5}$/', $segment)) {
            return true;
        }
        if (preg_match('/^\d+-steps$/', $segment)) {
            return true;
        }
        return in_array($segment, array(
            'hd', 'sd', 'standard', 'low', 'medium', 'high', 'ultra',
            'text-to-image', 'image-to-image', 'text-to-video', 'image-to-video',
        ), true);
    }

    private static function is_region(string $segment): bool {
        static $exact = array(
            'us' => true, 'eu' => true, 'uk' => true, 'apac' => true, 'global' => true,
            'global-standard' => true, 'us-gov' => true, 'emea' => true,
            'eastus' => true, 'eastus2' => true, 'westus' => true, 'westus2' => true, 'westus3' => true,
            'westeurope' => true, 'northeurope' => true, 'uksouth' => true, 'ukwest' => true,
            'francecentral' => true, 'swedencentral' => true, 'germanywestcentral' => true,
            'centralus' => true, 'southcentralus' => true, 'northcentralus' => true,
            'australiaeast' => true, 'canadacentral' => true, 'japaneast' => true,
            'koreacentral' => true, 'southeastasia' => true, 'eastasia' => true,
        );
        if (isset($exact[$segment])) {
            return true;
        }
        if (preg_match('/^(us|eu|ap|af|sa|ca|me|il)-(north|south|east|west|central|northeast|southeast|northwest|southwest)-\d$/', $segment)) {
            return true;
        }
        return (bool) preg_match('/^(east|west|north|south|central)(us|eu)\d?$/', $segment);
    }

    private static function resolve_lab(string $slug, string $raw_id, string $provider_key, ?string $display_lab): string {
        $lab = self::detect_lab($slug);
        if ($lab === null) {
            $lab = self::detect_lab($raw_id);
        }
        if ($lab === null && $display_lab) {
            $lab = self::alias_lab($display_lab);
        }
        if ($lab === null && isset(self::CREATOR_PROVIDERS[$provider_key])) {
            $lab = self::CREATOR_PROVIDERS[$provider_key];
        }
        if ($lab === null || $lab === '') {
            $lab = self::provider_name($provider_key);
        }
        return self::alias_lab($lab);
    }

    private static function detect_lab(string $hay): ?string {
        $hay = strtolower($hay);
        $rules = array(
            array('/\b(dall-e|gpt-image|whisper|tts-1|text-embedding-3|text-embedding-ada|davinci|babbage|chatgpt)\b/', 'OpenAI'),
            array('/(^|[^a-z])gpt-/', 'OpenAI'),
            array('/(^|[^a-z])(o1|o3|o4)([^a-z0-9]|$)/', 'OpenAI'),
            array('/claude/', 'Anthropic'),
            array('/\b(gemini|gemma)\b/', 'Google'),
            array('/\b(llama|codellama)\b/', 'Meta'),
            array('/\b(mistral|mixtral|pixtral|codestral|devstral|ministral|magistral)\b/', 'Mistral'),
            array('/\b(command-r|command-a|command-light|embed-english|embed-multilingual|rerank-english|rerank-v3|rerank-v4)\b/', 'Cohere'),
            array('/\b(jamba|jurassic)\b/', 'AI21'),
            array('/\b(nova|titan)-/', 'Amazon'),
            array('/grok/', 'xAI'),
            array('/deepseek/', 'DeepSeek'),
            array('/qwen/', 'Alibaba (Qwen)'),
            array('/\bphi-/', 'Microsoft'),
            array('/nemotron/', 'NVIDIA'),
            array('/\b(glm|chatglm|cogview|cogvlm)\b/', 'Z.AI'),
            array('/\b(kimi|moonshot)\b/', 'Moonshot AI'),
            array('/minimax|\babab\b/', 'MiniMax'),
            array('/sonar/', 'Perplexity'),
            array('/\bflux\b/', 'Black Forest Labs'),
            array('/\b(stable-diffusion|sdxl|sd3|stable-image)\b/', 'Stability AI'),
            array('/ideogram/', 'Ideogram'),
            array('/recraft/', 'Recraft'),
            array('/voyage/', 'Voyage AI'),
            array('/\bjina\b/', 'Jina AI'),
            array('/nomic/', 'Nomic'),
            array('/snowflake|\barctic\b/', 'Snowflake'),
        );
        foreach ($rules as $rule) {
            if (preg_match($rule[0], $hay)) {
                return $rule[1];
            }
        }
        return null;
    }

    private static function alias_lab(string $lab): string {
        $map = array(
            'openai'             => 'OpenAI',
            'open ai'            => 'OpenAI',
            'meta llama'         => 'Meta',
            'meta'               => 'Meta',
            'mistral ai'         => 'Mistral',
            'google deepmind'    => 'Google',
            'google'             => 'Google',
            'z.ai'               => 'Z.AI',
            'z-ai'               => 'Z.AI',
            'zhipu'              => 'Z.AI',
            'zhipu ai'           => 'Z.AI',
            'alibaba'            => 'Alibaba (Qwen)',
            'qwen'               => 'Alibaba (Qwen)',
            'alibaba (qwen)'     => 'Alibaba (Qwen)',
            'xai'                => 'xAI',
            'x.ai'               => 'xAI',
            'black forest labs'  => 'Black Forest Labs',
            'stability ai'       => 'Stability AI',
            'moonshot ai'        => 'Moonshot AI',
            'voyage ai'          => 'Voyage AI',
            'jina ai'            => 'Jina AI',
        );
        $key = strtolower(trim($lab));
        return $map[$key] ?? trim($lab);
    }

    private static function lab_from_display_name(string $name): ?string {
        if (preg_match('/^([^:]{2,48}):\s+\S/', $name, $match)) {
            return trim($match[1]);
        }
        return null;
    }

    private static function clean_model_name(string $name, string $slug): string {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
        if (preg_match('/^[^:]{2,48}:\s*(.+)$/', $name, $match)) {
            $name = trim($match[1]);
        }
        $name = preg_replace('/\s*\(free\)\s*/i', '', $name) ?? $name;
        $name = trim($name);
        return $name !== '' ? $name : $slug;
    }

    private static function name_score(string $name, string $source): int {
        $score = $source === 'openrouter' ? 50 : 5;
        if (stripos($name, 'free') !== false) {
            $score -= 15;
        }
        if (preg_match('/20\d{2}/', $name)) {
            $score -= 8;
        }
        $score -= min(15, (int) (strlen($name) / 24));
        return $score;
    }

    /**
     * @param array<int, string> $inputs
     * @param array<int, string> $outputs
     */
    private static function category_from_openrouter(string $blob, array $inputs, array $outputs): string {
        if (preg_match('/embed/', $blob)) {
            return 'embedding';
        }
        if (preg_match('/rerank|moderat/', $blob)) {
            return 'decision';
        }
        if (preg_match('/whisper|transcri/', $blob)) {
            return 'transcription';
        }
        if (preg_match('/\btts\b|text-to-speech|speech/', $blob) && in_array('audio', $outputs, true)) {
            return 'speech';
        }
        $image_name = (bool) preg_match('/dall-e|gpt-image|flux|stable-diffusion|imagen|image-gen/', $blob);
        if ($image_name || (in_array('image', $outputs, true) && ! in_array('text', $outputs, true))) {
            return 'image';
        }
        return 'chat';
    }

    /**
     * @param array<string, mixed> $row
     * @return array{input: ?float, output: ?float, cache: ?float, unit: string, free: bool}
     */
    private static function prices_from_litellm(array $row, string $category): array {
        $token_in  = self::per_million($row['input_cost_per_token'] ?? null);
        $token_out = self::per_million($row['output_cost_per_token'] ?? null);
        $cache     = self::per_million($row['cache_read_input_token_cost'] ?? null);
        $token_known = ($token_in !== null && $token_in > 0) || ($token_out !== null && $token_out > 0);

        if ($category === 'image') {
            $per_image_out = self::unit_cost($row['output_cost_per_image'] ?? null);
            $per_image_in  = self::unit_cost($row['input_cost_per_image'] ?? null);
            if ($per_image_in !== null || $per_image_out !== null) {
                return self::pack_price($per_image_in, $per_image_out, null, 'image');
            }
        }
        if ($category === 'embedding' && ($token_known || $token_in !== null)) {
            return self::pack_price($token_in, null, $cache, 'token');
        }
        if ($token_known || ($category === 'chat' && ($token_in !== null || $token_out !== null))) {
            return self::pack_price($token_in, $token_out, $cache, 'token');
        }
        if ($category === 'decision') {
            $per_query = self::unit_cost($row['input_cost_per_query'] ?? null);
            if ($per_query !== null && $per_query > 0) {
                return self::pack_price($per_query, null, null, 'query');
            }
        }
        if ($category === 'speech') {
            $per_char = self::unit_cost($row['input_cost_per_character'] ?? null);
            if ($per_char !== null && $per_char > 0) {
                return self::pack_price(round($per_char * 1000000, 6), null, null, 'million_chars');
            }
        }
        if ($category === 'speech' || $category === 'transcription') {
            $sec_in  = self::unit_cost($row['input_cost_per_second'] ?? null);
            $sec_out = self::unit_cost($row['output_cost_per_second'] ?? null);
            if (($sec_in !== null && $sec_in > 0) || ($sec_out !== null && $sec_out > 0)) {
                $minute_in  = $sec_in !== null ? round($sec_in * 60, 6) : null;
                $minute_out = $sec_out !== null ? round($sec_out * 60, 6) : null;
                return self::pack_price(self::blank_zero_side($minute_in, $minute_out), self::blank_zero_side($minute_out, $minute_in), null, 'minute');
            }
        }
        if ($token_in !== null || $token_out !== null) {
            return self::pack_price($token_in, $token_out, $cache, 'token');
        }
        return self::pack_price(null, null, null, 'token');
    }

    /**
     * @return array{input: ?float, output: ?float, cache: ?float, unit: string, free: bool}
     */
    private static function prices_from_token_fields(?float $input, ?float $output, ?float $cache, string $ignored): array {
        unset($ignored);
        return self::pack_price($input, $output, $cache, 'token');
    }

    /**
     * @return array{input: ?float, output: ?float, cache: ?float, unit: string, free: bool}
     */
    private static function pack_price(?float $input, ?float $output, ?float $cache, string $unit): array {
        $free = $input !== null && abs($input) < 0.0000001 && ($output === null || abs($output) < 0.0000001);
        return array(
            'input'  => $input,
            'output' => $output,
            'cache'  => $cache,
            'unit'   => $unit,
            'free'   => $free,
        );
    }

    /**
     * @param mixed $value
     */
    private static function blank_zero_side(?float $side, ?float $other): ?float {
        if ($side === null) {
            return null;
        }
        if (abs($side) < 0.0000001 && $other !== null && $other > 0) {
            return null;
        }
        return $side;
    }

    /**
     * @param mixed $value
     */
    private static function unit_cost($value): ?float {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }
        $n = (float) $value;
        if ($n < 0) {
            return null;
        }
        return round($n, 6);
    }

    /**
     * @param array<string, int> $votes
     */
    private static function pick_unit(array $votes): string {
        arsort($votes);
        $top = (int) reset($votes);
        $winners = array();
        foreach ($votes as $unit => $count) {
            if ($count === $top) {
                $winners[] = (string) $unit;
            }
        }
        if (in_array('token', $winners, true)) {
            return 'token';
        }
        return $winners[0] ?? 'token';
    }

    /**
     * @param array<string, int> $votes
     */
    private static function pick_category(array $votes, string $slug): string {
        $hint = null;
        if (preg_match('/embed/', $slug)) {
            $hint = 'embedding';
        } elseif (preg_match('/rerank|moderat/', $slug)) {
            $hint = 'decision';
        } elseif (preg_match('/whisper|transcri/', $slug)) {
            $hint = 'transcription';
        } elseif (preg_match('/\btts\b|text-to-speech/', $slug)) {
            $hint = 'speech';
        } elseif (preg_match('/dall-e|gpt-image|flux|stable-diffusion|imagen/', $slug)) {
            $hint = 'image';
        }
        if ($hint !== null && isset($votes[$hint])) {
            return $hint;
        }
        arsort($votes);
        $best = (string) array_key_first($votes);
        return $best !== '' ? $best : 'chat';
    }

    private static function provider_key(string $provider): string {
        $provider = strtolower(trim($provider));
        return self::PROVIDER_KEY_ALIASES[$provider] ?? $provider;
    }

    private static function provider_name(string $key): string {
        if (isset(self::PROVIDER_NAMES[$key])) {
            return self::PROVIDER_NAMES[$key];
        }
        $text = str_replace(array('_', '-'), ' ', $key);
        return ucwords($text);
    }

    private static function lab_key(string $lab): string {
        $key = strtolower($lab);
        $key = preg_replace('/[^a-z0-9]+/', '-', $key) ?? $key;
        return trim($key, '-');
    }

    private static function region_label(string $region): string {
        return self::coarse_region($region);
    }

    /**
     * Collapse a provider region code to a short badge such as US, EU, or APAC.
     */
    private static function coarse_region(string $region): string {
        $r = strtolower(trim($region));
        $r = str_replace(array('_', ' '), '-', $r);
        if ($r === '') {
            return '';
        }
        if (str_contains($r, 'global')) {
            return 'Global';
        }
        if (str_contains($r, 'gov')) {
            return 'US Gov';
        }
        if (
            str_starts_with($r, 'eu')
            || str_contains($r, 'europe')
            || in_array($r, array('francecentral', 'swedencentral', 'germanywestcentral'), true)
        ) {
            return 'EU';
        }
        if (str_starts_with($r, 'uk') || str_contains($r, 'london')) {
            return 'UK';
        }
        if (
            str_starts_with($r, 'us')
            || str_ends_with($r, 'us')
            || str_contains($r, 'us-')
            || (bool) preg_match('/us\d$/', $r)
        ) {
            return 'US';
        }
        if (
            str_starts_with($r, 'ap')
            || str_starts_with($r, 'asia')
            || str_contains($r, 'australia')
            || str_contains($r, 'japan')
            || str_contains($r, 'korea')
            || str_contains($r, 'singapore')
            || $r === 'apac'
        ) {
            return 'APAC';
        }
        if (str_starts_with($r, 'ca') || str_contains($r, 'canada')) {
            return 'CA';
        }
        if (str_starts_with($r, 'sa-') || str_contains($r, 'brazil') || str_contains($r, 'southamerica')) {
            return 'SA';
        }
        if (str_starts_with($r, 'me-') || str_contains($r, 'middleeast') || str_contains($r, 'uae')) {
            return 'ME';
        }
        if (str_starts_with($r, 'af-') || str_contains($r, 'africa')) {
            return 'AF';
        }
        if (str_starts_with($r, 'il-') || $r === 'israel') {
            return 'IL';
        }
        if ($r === 'emea') {
            return 'EMEA';
        }
        return '';
    }

    /**
     * @param array<int, string> $regions
     */
    private static function join_regions(array $regions): string {
        $order = array(
            'US' => 0, 'EU' => 1, 'UK' => 2, 'CA' => 3, 'APAC' => 4, 'SA' => 5,
            'ME' => 6, 'AF' => 7, 'IL' => 8, 'EMEA' => 9, 'US Gov' => 10, 'Global' => 11,
        );
        $unique = array();
        foreach ($regions as $region) {
            if ($region !== '') {
                $unique[$region] = true;
            }
        }
        $labels = array_keys($unique);
        usort(
            $labels,
            static function (string $a, string $b) use ($order): int {
                $by_rank = ($order[$a] ?? 50) <=> ($order[$b] ?? 50);
                return $by_rank !== 0 ? $by_rank : strcmp($a, $b);
            }
        );
        if (in_array('Global', $labels, true) && count($labels) > 1) {
            $labels = array_values(array_filter(
                $labels,
                static function (string $label): bool {
                    return $label !== 'Global';
                }
            ));
        }
        if (count($labels) >= 4) {
            return 'Global';
        }
        return implode(' / ', $labels);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function released_stamp(array $row, string $raw_id): ?int {
        $candidates = array();
        if (isset($row['created']) && is_numeric($row['created'])) {
            $created = (int) $row['created'];
            if ($created > 946684800 && $created < 4102444800) {
                $candidates[] = $created;
            }
        }
        $dated = array();
        if (preg_match_all('/(?:^|[^0-9])(20\d{2})-(\d{2})-(\d{2})(?:[^0-9]|$)/', $raw_id, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $dated[] = array((int) $match[1], (int) $match[2], (int) $match[3]);
            }
        }
        if (preg_match_all('/(?:^|[^0-9])(20\d{2})(\d{2})(\d{2})(?:[^0-9]|$)/', $raw_id, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $dated[] = array((int) $match[1], (int) $match[2], (int) $match[3]);
            }
        }
        foreach ($dated as $parts) {
            if (checkdate($parts[1], $parts[2], $parts[0])) {
                $candidates[] = (int) gmmktime(0, 0, 0, $parts[1], $parts[2], $parts[0]);
            }
        }
        if (! $candidates) {
            return null;
        }
        return min($candidates);
    }

    private static function sane_context(int $tokens): int {
        if ($tokens <= 0 || $tokens > 20000000) {
            return 0;
        }
        return $tokens;
    }

    private static function plain_text(string $text): string {
        $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        if (mb_strlen($text) > 320) {
            $text = rtrim(mb_substr($text, 0, 317)) . '…';
        }
        return $text;
    }

    /**
     * @param array<mixed> $value
     */
    private static function is_list_array(array $value): bool {
        if ($value === array()) {
            return true;
        }
        return array_keys($value) === range(0, count($value) - 1);
    }
}
