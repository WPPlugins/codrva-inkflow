<?php
/**
 * WordPress 7 integration:
 *
 * 1. "WordPress AI" text provider: uses the site's own AI connection (Settings > Connectors, WordPress 7.0+)
 *    through wp_ai_client_prompt(), so a site that already connected Anthropic, Google or OpenAI there does
 *    not need a separate key in Inkflow.
 * 2. Abilities (WordPress 6.9+): lets AI agents and MCP clients create a draft for review and read the
 *    review queue. There is deliberately no ability to mark posts reviewed or to publish: a person must do that.
 *
 * @package CodrvaInkflow
 */

if (!defined('ABSPATH')) {
    exit;
}

class CodrvaInkflow_WordPressAI {

    const MODES = array('off', 'fallback', 'first');

    /** off | fallback (after Inkflow's own providers) | first (before them). */
    public static function mode() {
        $settings = function_exists('get_option') ? get_option('codrva_inkflow_settings', array()) : array();
        $mode = $settings['wordpress_ai']['mode'] ?? 'fallback';
        return in_array($mode, self::MODES, true) ? $mode : 'fallback';
    }

    /** The WordPress AI client exists and AI is allowed on this site. */
    public static function available() {
        return function_exists('wp_ai_client_prompt') && function_exists('wp_supports_ai') && wp_supports_ai();
    }

    /**
     * A connector is set up that can generate text. Cached for 10 minutes: the check may ask the
     * provider which models it offers.
     */
    public static function canGenerateText() {
        if (!self::available()) {
            return false;
        }
        $cached = get_transient('codrva_inkflow_wp_ai_text');
        if ($cached !== false) {
            return $cached === 'yes';
        }
        try {
            $ok = (bool) wp_ai_client_prompt('ping')->is_supported_for_text_generation();
        } catch (Throwable $e) {
            $ok = false;
        }
        set_transient('codrva_inkflow_wp_ai_text', $ok ? 'yes' : 'no', 10 * MINUTE_IN_SECONDS);
        return $ok;
    }

    public static function usable() {
        return self::mode() !== 'off' && self::canGenerateText();
    }

    /* ---------------------------------------------------------------- Abilities */

    public static function registerHooks() {
        add_action('wp_abilities_api_categories_init', array(__CLASS__, 'registerCategory'));
        add_action('wp_abilities_api_init', array(__CLASS__, 'registerAbilities'));
    }

    public static function registerCategory() {
        if (function_exists('wp_register_ability_category')) {
            wp_register_ability_category('codrva-inkflow', array(
                'label' => __('Codrva Inkflow', 'codrva-inkflow'),
                'description' => __('AI-assisted blog drafts that a person reviews before publishing.', 'codrva-inkflow'),
            ));
        }
    }

    public static function registerAbilities() {
        if (!function_exists('wp_register_ability')) {
            return;
        }
        wp_register_ability('codrva-inkflow/generate-draft', array(
            'label' => __('Generate a blog post draft', 'codrva-inkflow'),
            'description' => __('Writes a blog post with AI and saves it as a draft for a person to review and publish. Never publishes. Counts toward the site\'s daily limit for automated posts.', 'codrva-inkflow'),
            'category' => 'codrva-inkflow',
            'input_schema' => array(
                'type' => 'object',
                'required' => array('title', 'primary_keyword'),
                'additionalProperties' => false,
                'properties' => array(
                    'title' => array('type' => 'string', 'minLength' => 3, 'maxLength' => 200, 'description' => __('Working title of the post.', 'codrva-inkflow')),
                    'primary_keyword' => array('type' => 'string', 'minLength' => 2, 'maxLength' => 100),
                    'secondary_keywords' => array('type' => 'array', 'items' => array('type' => 'string', 'maxLength' => 100), 'maxItems' => 10),
                    'tone' => array('type' => 'string', 'enum' => array('professional', 'casual', 'friendly', 'authoritative', 'conversational'), 'default' => 'professional'),
                    'word_length' => array('type' => 'string', 'enum' => array('short', 'medium', 'long'), 'default' => 'medium'),
                    'format' => array('type' => 'string', 'enum' => array('article', 'how-to', 'listicle', 'review', 'tutorial', 'news'), 'default' => 'article'),
                ),
            ),
            'output_schema' => array(
                'type' => 'object',
                'properties' => array(
                    'post_id' => array('type' => 'integer'),
                    'title' => array('type' => 'string'),
                    'status' => array('type' => 'string'),
                    'edit_url' => array('type' => 'string'),
                    'word_count' => array('type' => 'integer'),
                ),
            ),
            'execute_callback' => array(__CLASS__, 'abilityGenerateDraft'),
            'permission_callback' => function () {
                return current_user_can(codrva_inkflow_generate_capability());
            },
            'meta' => array(
                'annotations' => array('readonly' => false, 'destructive' => false, 'idempotent' => false),
                'show_in_rest' => true,
            ),
        ));

        wp_register_ability('codrva-inkflow/get-review-queue', array(
            'label' => __('List AI posts waiting for review', 'codrva-inkflow'),
            'description' => __('Lists posts made with Codrva Inkflow that a person has not yet reviewed: drafts and posts published without review.', 'codrva-inkflow'),
            'category' => 'codrva-inkflow',
            'input_schema' => array(
                'type' => 'object',
                'additionalProperties' => false,
                'properties' => array(
                    'limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20),
                ),
            ),
            'output_schema' => array(
                'type' => 'array',
                'items' => array(
                    'type' => 'object',
                    'properties' => array(
                        'post_id' => array('type' => 'integer'),
                        'title' => array('type' => 'string'),
                        'status' => array('type' => 'string'),
                        'source' => array('type' => 'string'),
                        'edit_url' => array('type' => 'string'),
                    ),
                ),
            ),
            'execute_callback' => array(__CLASS__, 'abilityReviewQueue'),
            'permission_callback' => function () {
                return current_user_can('edit_posts');
            },
            'meta' => array(
                'annotations' => array('readonly' => true, 'destructive' => false, 'idempotent' => true),
                'show_in_rest' => true,
            ),
        ));
    }

    public static function abilityGenerateDraft($input = array()) {
        CodrvaInkflow_Plugin::getInstance()->loadIncludes();
        if (CodrvaInkflow_Compliance::dailyCapReached()) {
            return new WP_Error('codrva_inkflow_daily_limit', __('The daily limit for automated posts has been reached. Try again tomorrow or raise it in Settings > AI Disclosure.', 'codrva-inkflow'));
        }
        $input = is_array($input) ? $input : array();
        $request = new CodrvaInkflow_ContentRequest(array(
            'title' => (string) ($input['title'] ?? ''),
            'primary_keyword' => (string) ($input['primary_keyword'] ?? ''),
            'secondary_keywords' => implode(',', array_map('strval', (array) ($input['secondary_keywords'] ?? array()))),
            'tone' => $input['tone'] ?? 'professional',
            'word_length' => $input['word_length'] ?? 'medium',
            'format' => $input['format'] ?? 'article',
        ));
        $engine = new CodrvaInkflow_ManualEngine();
        $response = $engine->generateContent($request);
        if (is_wp_error($response)) {
            return $response;
        }
        $postId = $engine->createPost($response, array('post_status' => 'draft', 'author_id' => get_current_user_id(), 'source' => 'ability'));
        if (is_wp_error($postId) || !$postId) {
            return is_wp_error($postId) ? $postId : new WP_Error('codrva_inkflow_create_failed', __('The draft could not be saved.', 'codrva-inkflow'));
        }
        return array(
            'post_id' => (int) $postId,
            'title' => get_the_title($postId),
            'status' => get_post_status($postId),
            'edit_url' => (string) get_edit_post_link($postId, 'raw'),
            'word_count' => (int) ($response->wordCount ?? 0),
        );
    }

    public static function abilityReviewQueue($input = array()) {
        $limit = max(1, min(50, (int) ($input['limit'] ?? 20)));
        $query = new WP_Query(array(
            'post_type' => 'post',
            'post_status' => array('draft', 'pending', 'future', 'publish'),
            'posts_per_page' => $limit,
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
            'meta_query' => array(
                array('key' => CodrvaInkflow_Compliance::META_GENERATED, 'value' => '1'),
                array('relation' => 'OR',
                    array('key' => CodrvaInkflow_Compliance::META_REVIEWED, 'value' => '0'),
                    array('key' => CodrvaInkflow_Compliance::META_REVIEWED, 'compare' => 'NOT EXISTS'),
                ),
            ),
        ));
        $out = array();
        foreach ($query->posts as $post) {
            if (!current_user_can('edit_post', $post->ID)) {
                continue;
            }
            $out[] = array(
                'post_id' => (int) $post->ID,
                'title' => get_the_title($post),
                'status' => $post->post_status,
                'source' => (string) get_post_meta($post->ID, CodrvaInkflow_Compliance::META_SOURCE, true),
                'edit_url' => (string) get_edit_post_link($post->ID, 'raw'),
            );
        }
        return $out;
    }
}

/**
 * Text provider backed by the WordPress AI client (Settings > Connectors).
 */
class CodrvaInkflow_WordPressAIProvider implements CodrvaInkflow_ProviderInterface {

    protected $maxTokens = 16000;
    protected $temperature = 0.7;

    public function generateContent($prompt, $options = array()) {
        if (!CodrvaInkflow_WordPressAI::available()) {
            return new WP_Error('wp_ai_unavailable', __('The WordPress AI client is not available on this site.', 'codrva-inkflow'));
        }
        try {
            $result = wp_ai_client_prompt($prompt)
                ->using_system_instruction(CodrvaInkflow_PromptBuilder::systemPrompt())
                ->using_max_tokens($this->maxTokens)
                ->using_temperature($this->temperature)
                ->generate_text_result();
        } catch (Throwable $e) {
            return new WP_Error('wp_ai_error', $e->getMessage());
        }
        if (is_wp_error($result)) {
            return $result;
        }
        $text = trim((string) $result->toText());
        if ($text === '') {
            return new WP_Error('invalid_response', __('The WordPress AI connection returned no text.', 'codrva-inkflow'));
        }
        return array(
            'content' => $text,
            'tokens_used' => (int) $result->getTokenUsage()->getTotalTokens(),
            'model' => $result->getProviderMetadata()->getId() . '/' . $result->getModelMetadata()->getId(),
            'provider' => 'wordpress',
        );
    }

    public function validateCredentials() {
        return CodrvaInkflow_WordPressAI::canGenerateText()
            ? true
            : new WP_Error('wp_ai_not_configured', __('No AI connector that can write text is set up in Settings > Connectors.', 'codrva-inkflow'));
    }

    public function getRemainingQuota() {
        return null;
    }

    public function getProviderName() {
        return 'WordPress AI';
    }

    public function getProviderInfo() {
        return array('name' => 'WordPress AI (Connectors)', 'models' => array(), 'max_tokens' => $this->maxTokens, 'supports_streaming' => false);
    }
}
