<?php
/**
 * Model catalogue: the AI text models offered for each provider, the default, and which old model IDs
 * are retired so saved settings on existing sites keep working after a provider shuts a model down.
 *
 * @package CodrvaInkflow
 */

if (!defined('ABSPATH')) {
    exit;
}

class CodrvaInkflow_Models {

    /**
     * Offered models per provider (first entry is the default). Labels are translated where shown.
     */
    public static function catalog() {
        return array(
            'openai' => array(
                'gpt-5-mini' => __('GPT-5 mini (Recommended: fast and affordable)', 'codrva-inkflow'),
                'gpt-5' => __('GPT-5 (Highest quality)', 'codrva-inkflow'),
                'gpt-5-nano' => __('GPT-5 nano (Lowest cost)', 'codrva-inkflow'),
                'gpt-4.1' => __('GPT-4.1 (No reasoning step, long output)', 'codrva-inkflow'),
                'gpt-4.1-mini' => __('GPT-4.1 mini (No reasoning step, low cost)', 'codrva-inkflow'),
            ),
            'gemini' => array(
                'gemini-2.5-flash' => __('Gemini 2.5 Flash (Recommended: fast and affordable)', 'codrva-inkflow'),
                'gemini-2.5-pro' => __('Gemini 2.5 Pro (Highest quality)', 'codrva-inkflow'),
                'gemini-2.5-flash-lite' => __('Gemini 2.5 Flash-Lite (Lowest cost)', 'codrva-inkflow'),
            ),
            'claude' => array(
                'claude-sonnet-5-5' => __('Claude Sonnet 5.5 (Recommended: best long-form writing for the cost)', 'codrva-inkflow'),
                'claude-opus-5-5' => __('Claude Opus 5.5 (Most capable)', 'codrva-inkflow'),
                'claude-haiku-5-5' => __('Claude Haiku 5.5 (Fastest, lowest cost)', 'codrva-inkflow'),
            ),
        );
    }

    public static function defaultFor($provider) {
        $models = array_keys(self::catalog()[$provider] ?? array());
        return $models[0] ?? '';
    }

    /**
     * Model IDs that providers have shut down or deprecated. A saved setting matching one of these is
     * replaced by the provider's default at run time.
     */
    public static function isRetired($provider, $model) {
        $patterns = array(
            'openai' => '/^(gpt-3\.5|gpt-4-turbo|gpt-4-32k|gpt-4$|gpt-4-0|text-davinci|davinci|babbage)/',
            'gemini' => '/^(gemini-pro|gemini-1\.0|gemini-1\.5|gemini-2\.0)/',
            'claude' => '/^(claude-instant|claude-2|claude-3|claude-sonnet-4-0|claude-opus-4-0|claude-sonnet-4-2025|claude-opus-4-2025)/',
        );
        return isset($patterns[$provider]) && preg_match($patterns[$provider], (string) $model) === 1;
    }

    /** A model ID typed by the site owner (for models released after this plugin version). */
    public static function isValidId($model) {
        return is_string($model) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]{1,79}$/', $model) === 1;
    }

    /** The model to actually call: the saved one, unless it is empty, malformed or retired. */
    public static function resolve($provider, $model) {
        $model = trim((string) $model);
        if ($model === '' || !self::isValidId($model) || self::isRetired($provider, $model)) {
            return self::defaultFor($provider);
        }
        return $model;
    }

    /** OpenAI reasoning models take max_completion_tokens and no sampling settings. */
    public static function isOpenAIReasoning($model) {
        return preg_match('/^(gpt-5|o1|o3|o4)/', (string) $model) === 1;
    }
}
