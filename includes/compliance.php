<?php
/**
 * AI content transparency and quality safeguards.
 *
 * - Review tracking: a post made by the plugin counts as human-reviewed once a logged-in editor publishes,
 *   schedules or updates it. Posts published by cron (Feed or Auto mode set to publish) stay unreviewed.
 * - Reader label: unreviewed AI posts always show a visible AI notice at the top (EU AI Act Art. 50(4)
 *   exempts AI text only when it has had human review and editorial responsibility). Reviewed posts can
 *   optionally show a softer notice too (Google suggests telling readers how automation was used).
 * - Feed posts can be kept out of search results (noindex), the approach Google recommends for syndicated content.
 * - A daily cap on posts created by the automated modes, against scaled content abuse.
 *
 * This is a set of safeguards, not legal advice; site owners remain responsible for their content.
 *
 * @package CodrvaInkflow
 */

if (!defined('ABSPATH')) {
    exit;
}

class CodrvaInkflow_Compliance {

    const META_GENERATED = '_codrva_inkflow_generated';
    const META_REVIEWED = '_codrva_inkflow_reviewed';
    const META_REVIEWED_BY = '_codrva_inkflow_reviewed_by';
    const META_NOINDEX = '_codrva_inkflow_noindex';
    const META_SOURCE = '_codrva_inkflow_source';

    const DAILY_CAP_MAX = 50;

    public static function defaults() {
        return array(
            'label_reviewed' => false,
            'label_text_unreviewed' => __('This article was generated with AI and has not been reviewed by an editor.', 'codrva-inkflow'),
            'label_text_reviewed' => __('This article was written with the help of AI and reviewed by our editorial team.', 'codrva-inkflow'),
            'feed_noindex' => true,
            'daily_cap' => 10,
        );
    }

    public static function settings() {
        $saved = function_exists('get_option') ? (get_option('codrva_inkflow_settings', array())['compliance'] ?? array()) : array();
        $settings = array_merge(self::defaults(), is_array($saved) ? $saved : array());
        $settings['daily_cap'] = max(1, min(self::DAILY_CAP_MAX, (int) $settings['daily_cap']));
        return $settings;
    }

    /** Clean a submitted settings array (from the Settings page). */
    public static function sanitize($input) {
        $input = is_array($input) ? $input : array();
        $defaults = self::defaults();
        return array(
            'label_reviewed' => !empty($input['label_reviewed']) && $input['label_reviewed'] !== '0',
            'label_text_unreviewed' => isset($input['label_text_unreviewed']) && trim((string) $input['label_text_unreviewed']) !== ''
                ? sanitize_text_field((string) $input['label_text_unreviewed']) : $defaults['label_text_unreviewed'],
            'label_text_reviewed' => isset($input['label_text_reviewed']) && trim((string) $input['label_text_reviewed']) !== ''
                ? sanitize_text_field((string) $input['label_text_reviewed']) : $defaults['label_text_reviewed'],
            'feed_noindex' => !empty($input['feed_noindex']) && $input['feed_noindex'] !== '0',
            'daily_cap' => max(1, min(self::DAILY_CAP_MAX, absint($input['daily_cap'] ?? $defaults['daily_cap']))),
        );
    }

    public static function init() {
        add_action('transition_post_status', array(__CLASS__, 'trackReview'), 10, 3);
        add_action('post_updated', array(__CLASS__, 'trackEdit'), 10, 3);
        add_filter('the_content', array(__CLASS__, 'addLabel'), 20);
        add_filter('wp_robots', array(__CLASS__, 'robots'));
        add_action('wp_head', array(__CLASS__, 'labelStyles'));
    }

    public static function isAiPost($postId) {
        return get_post_meta($postId, self::META_GENERATED, true) === '1';
    }

    public static function isReviewed($postId) {
        return get_post_meta($postId, self::META_REVIEWED, true) === '1';
    }

    /** A real person acting in wp-admin or the editor (not cron, not a background job). */
    private static function humanEditor($postId) {
        if (wp_doing_cron() || (defined('WP_CLI') && WP_CLI) || !is_user_logged_in()) {
            return false;
        }
        // The plugin's own generate/test actions publish on the user's behalf; that is not a review.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only check of the action name
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
        if (wp_doing_ajax() && strpos($action, 'codrva_inkflow') === 0) {
            return false;
        }
        return current_user_can('edit_post', $postId);
    }

    private static function markReviewed($postId) {
        update_post_meta($postId, self::META_REVIEWED, '1');
        update_post_meta($postId, self::META_REVIEWED_BY, get_current_user_id());
    }

    /** Publishing or scheduling by a logged-in editor counts as review. */
    public static function trackReview($new, $old, $post) {
        if (!in_array($new, array('publish', 'future'), true) || !self::isAiPost($post->ID) || self::isReviewed($post->ID)) {
            return;
        }
        if (self::humanEditor($post->ID)) {
            self::markReviewed($post->ID);
        }
    }

    /** Editing an already published AI post in the editor also counts as review. */
    public static function trackEdit($postId, $after, $before) {
        if ($after->post_status === 'publish' && self::isAiPost($postId) && !self::isReviewed($postId) && self::humanEditor($postId)) {
            self::markReviewed($postId);
        }
    }

    /** Visible notice at the top of AI posts: always when unreviewed, optionally when reviewed. */
    public static function addLabel($content) {
        if (is_admin() || !is_singular() || !in_the_loop() || !is_main_query()) {
            return $content;
        }
        $postId = get_the_ID();
        if (!$postId || !self::isAiPost($postId)) {
            return $content;
        }
        $settings = self::settings();
        $reviewed = self::isReviewed($postId);
        if ($reviewed && !$settings['label_reviewed']) {
            return $content;
        }
        $text = $reviewed ? $settings['label_text_reviewed'] : $settings['label_text_unreviewed'];
        $text = apply_filters('codrva_inkflow_disclosure_text', $text, $postId, $reviewed);
        $label = '<p class="codrva-inkflow-ai-label" role="note" data-ai-generated="true" data-ai-reviewed="' . ($reviewed ? 'true' : 'false') . '">'
            . '<strong>' . esc_html__('AI', 'codrva-inkflow') . '</strong> ' . esc_html($text) . '</p>';
        return $label . $content;
    }

    public static function labelStyles() {
        if (!is_singular() || !self::isAiPost(get_queried_object_id())) {
            return;
        }
        echo '<style id="codrva-inkflow-ai-label">.codrva-inkflow-ai-label{border-left:3px solid currentColor;padding:.5em .9em;margin:0 0 1.5em;font-size:.9em;opacity:.85}.codrva-inkflow-ai-label strong{display:inline-block;margin-right:.4em;padding:0 .4em;border:1px solid currentColor;border-radius:3px;font-size:.85em}</style>' . "\n";
    }

    /** Feed-based posts are kept out of search results unless the owner turns this off. */
    public static function robots($robots) {
        if (is_singular() && get_post_meta(get_queried_object_id(), self::META_NOINDEX, true) === '1' && self::settings()['feed_noindex']) {
            $robots['noindex'] = true;
            if (empty($robots['nofollow'])) {
                $robots['follow'] = true; // keep links followed, unless the site already says nofollow
            }
        }
        return $robots;
    }

    /** Posts created today without a person starting them (Feed, Auto, AI agents via Abilities), in the site's time zone. */
    public static function automatedCountToday() {
        // Count by when the plugin created the post (drafts have no GMT date, scheduled posts a future one).
        $start = wp_date('Y-m-d 00:00:00');
        $query = new WP_Query(array(
            'post_type' => 'post',
            'post_status' => 'any',
            'fields' => 'ids',
            'posts_per_page' => self::DAILY_CAP_MAX + 1,
            'no_found_rows' => true,
            'meta_query' => array(
                array('key' => self::META_SOURCE, 'value' => array('feed', 'auto', 'ability'), 'compare' => 'IN'),
                array('key' => '_codrva_inkflow_generated_at', 'value' => $start, 'compare' => '>=', 'type' => 'DATETIME'),
            ),
        ));
        return count($query->posts);
    }

    public static function dailyCapReached() {
        return self::automatedCountToday() >= self::settings()['daily_cap'];
    }

    /** Readable author for automated posts: the chosen user if they can publish, else the first administrator. */
    public static function authorFor($userId) {
        $userId = absint($userId);
        if ($userId && user_can($userId, 'publish_posts')) {
            return $userId;
        }
        $admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID', 'orderby' => 'ID'));
        return !empty($admins) ? (int) $admins[0] : 1;
    }
}

// Lives here (always loaded) because the block registers on init, before the other includes load.
if (!function_exists('codrva_inkflow_generate_capability')) {
    /**
     * Capability needed to generate content with the site's paid AI keys from the block editor.
     * Authors and above by default, so Contributors cannot spend the site owner's API credits.
     */
    function codrva_inkflow_generate_capability() {
        return (string) apply_filters('codrva_inkflow_generate_capability', 'publish_posts');
    }
}
