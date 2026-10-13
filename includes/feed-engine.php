<?php
/**
 * Codrva Inkflow Feed Processing Engine
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Feed Processing Engine
 */
class CodrvaInkflow_FeedEngine {
    
    private $promptBuilder;
    private $aiHandler;
    private $imageGenerator;
    private $processedHashes = array();
    
    public function __construct() {
        $this->promptBuilder = new CodrvaInkflow_PromptBuilder();
        $this->aiHandler = new CodrvaInkflow_Handler();
        $this->imageGenerator = new CodrvaInkflow_ImageGenerator();
        $this->loadProcessedHashes();
    }
    
    /**
     * Check if AI providers are available before processing
     */
    private function checkProviderAvailability() {
        $providerRegistry = CodrvaInkflow_ProviderRegistry::getInstance();
        $providerStatus = $providerRegistry->getProviderStatusSummary();
        
        if (!$providerStatus['has_ai_providers']) {
            return class_exists('WP_Error') ? new WP_Error('no_providers', 
                __('No AI providers are configured. Please configure at least one AI provider in Settings to process feeds.', 'codrva-inkflow'),
                array('settings_url' => function_exists('admin_url') ? admin_url('admin.php?page=codrva-inkflow-settings&tab=ai-providers') : '#')
            ) : false;
        }
        
        return true;
    }
    
    /**
     * Process all active feeds
     */
    public function processAllFeeds() {
        // Check provider availability first
        $providerCheck = $this->checkProviderAvailability();
        if (is_wp_error($providerCheck)) {
            return $providerCheck;
        }
        
        $feeds = CodrvaInkflow_Database::getFeedSources('active');
        $results = array(
            'processed' => 0,
            'generated' => 0,
            'errors' => 0,
            'details' => array()
        );
        
        foreach ($feeds as $feed) {
            $feedResult = $this->processFeed($feed['id']);
            
            $results['processed']++;
            if (is_wp_error($feedResult)) {
                $results['errors']++;
                $results['details'][] = array(
                    'feed_id' => $feed['id'],
                    'feed_url' => $feed['feed_url'],
                    'status' => 'error',
                    'message' => $feedResult->get_error_message()
                );
            } else {
                $results['generated'] += $feedResult['generated'];
                $results['details'][] = array(
                    'feed_id' => $feed['id'],
                    'feed_url' => $feed['feed_url'],
                    'status' => 'success',
                    'generated' => $feedResult['generated']
                );
            }
        }
        
        CodrvaInkflow_Logger::info('Feed processing completed', $results);
        return $results;
    }
    
    /**
     * Process single feed
     */
    public function processFeed($feedId) {
        // Check provider availability first
        $providerCheck = $this->checkProviderAvailability();
        if (is_wp_error($providerCheck)) {
            return $providerCheck;
        }
        
        $feed = CodrvaInkflow_Database::getFeedSource($feedId);
        
        if (!$feed) {
            return new WP_Error('feed_not_found', __('Feed not found', 'codrva-inkflow'));
        }
        
        try {
            // Fetch feed content
            $feedData = $this->fetchFeedContent($feed['feed_url']);
            
            if (is_wp_error($feedData)) {
                $this->updateFeedError($feedId, $feedData->get_error_message());
                return $feedData;
            }
            
            // Process feed items
            $result = $this->processFeedItems($feedData, $feed);
            
            // Update feed status
            CodrvaInkflow_Database::updateFeedLastChecked($feedId, $feedData['last_item_date']);
            CodrvaInkflow_Database::updateFeedSource($feedId, array(
                'status' => 'active',
                'error_count' => 0,
                'feed_title' => $feedData['title']
            ));
            
            return $result;
            
        } catch (Exception $e) {
            $this->updateFeedError($feedId, $e->getMessage());
            return new WP_Error('feed_processing_error', $e->getMessage());
        }
    }
    
    /**
     * Fetch feed content
     */
    private function fetchFeedContent($feedUrl) {
        if (!function_exists('wp_remote_get')) {
            return class_exists('WP_Error') ? new WP_Error('no_wp_remote', 'WordPress HTTP functions not available') : false;
        }
        
        $response = wp_remote_get($feedUrl, array(
            'timeout' => 30,
            'user-agent' => 'Codrva Inkflow Feed Reader/1.0'
        ));
        
        if (class_exists('WP_Error') && is_a($response, 'WP_Error')) {
            return $response;
        }
        
        $statusCode = function_exists('wp_remote_retrieve_response_code') ? wp_remote_retrieve_response_code($response) : 0;
        if ($statusCode !== 200) {
            return class_exists('WP_Error') ? new WP_Error('feed_fetch_error', sprintf(
                /* translators: %d: HTTP status code */
                __('Feed returned status code %d', 'codrva-inkflow'),
                $statusCode
            )) : false;
        }
        
        $body = function_exists('wp_remote_retrieve_body') ? wp_remote_retrieve_body($response) : '';
        
        // SECURITY: Parse XML safely with XXE protection
        // Modern PHP versions handle XXE protection automatically
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        
        if ($xml === false) {
            $errors = libxml_get_errors();
            $errorMessage = !empty($errors) ? $errors[0]->message : 'Invalid XML';
            return new WP_Error('feed_parse_error', $errorMessage);
        }
        
        return $this->parseFeedXML($xml);
    }
    
    /**
     * Parse feed XML
     */
    private function parseFeedXML($xml) {
        $feedData = array(
            'title' => '',
            'description' => '',
            'items' => array(),
            'last_item_date' => null
        );
        
        // Detect feed type (RSS or Atom)
        if (isset($xml->channel)) {
            // RSS feed
            $feedData['title'] = (string) $xml->channel->title;
            $feedData['description'] = (string) $xml->channel->description;
            
            foreach ($xml->channel->item as $item) {
                $feedItem = $this->parseRSSItem($item);
                if ($feedItem) {
                    $feedData['items'][] = $feedItem;
                }
            }
        } elseif ($xml->getName() === 'feed') {
            // Atom feed
            $feedData['title'] = (string) $xml->title;
            $feedData['description'] = (string) $xml->subtitle;
            
            foreach ($xml->entry as $entry) {
                $feedItem = $this->parseAtomEntry($entry);
                if ($feedItem) {
                    $feedData['items'][] = $feedItem;
                }
            }
        } else {
            return new WP_Error('unsupported_feed', __('Unsupported feed format', 'codrva-inkflow'));
        }
        
        // Sort items by date (newest first)
        usort($feedData['items'], function($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });
        
        // Set last item date
        if (!empty($feedData['items'])) {
            $feedData['last_item_date'] = $feedData['items'][0]['date'];
        }
        
        return $feedData;
    }
    
    /**
     * Parse RSS item
     */
    private function parseRSSItem($item) {
        $title = (string) $item->title;
        $link = (string) $item->link;
        $description = (string) $item->description;
        $content = '';
        
        // Try to get full content
        if (isset($item->children('http://purl.org/rss/1.0/modules/content/')->encoded)) {
            $content = (string) $item->children('http://purl.org/rss/1.0/modules/content/')->encoded;
        }
        
        $pubDate = (string) $item->pubDate;
        if (empty($pubDate) && isset($item->children('http://purl.org/dc/elements/1.1/')->date)) {
            $pubDate = (string) $item->children('http://purl.org/dc/elements/1.1/')->date;
        }
        
        if (empty($title) || empty($link)) {
            return null;
        }
        
        return array(
            'title' => $title,
            'link' => $link,
            'description' => $description,
            'content' => $content ?: $description,
            'date' => $pubDate ?: gmdate('Y-m-d H:i:s'),
            'hash' => hash('sha256', $title . $link)
        );
    }
    
    /**
     * Parse Atom entry
     */
    private function parseAtomEntry($entry) {
        $title = (string) $entry->title;
        $link = '';
        $description = (string) $entry->summary;
        $content = (string) $entry->content;
        
        // Get link
        foreach ($entry->link as $linkElement) {
            $rel = (string) $linkElement['rel'];
            if ($rel === 'alternate' || empty($rel)) {
                $link = (string) $linkElement['href'];
                break;
            }
        }
        
        $pubDate = (string) $entry->published;
        if (empty($pubDate)) {
            $pubDate = (string) $entry->updated;
        }
        
        if (empty($title) || empty($link)) {
            return null;
        }
        
        return array(
            'title' => $title,
            'link' => $link,
            'description' => $description,
            'content' => $content ?: $description,
            'date' => $pubDate ?: gmdate('Y-m-d H:i:s'),
            'hash' => hash('sha256', $title . $link)
        );
    }
    
    /**
     * Process feed items
     */
    private function processFeedItems($feedData, $feed) {
        $settings = CodrvaInkflow_Helpers::getOption('feed_settings', array());
        $maxPostsPerFeed = $settings['max_posts_per_feed'] ?? 3;
        $enableDuplicateDetection = $settings['enable_duplicate_detection'] ?? true;
        
        $result = array(
            'generated' => 0,
            'skipped' => 0,
            'errors' => 0
        );
        
        $processed = 0;
        
        foreach ($feedData['items'] as $item) {
            if ($processed >= $maxPostsPerFeed) {
                break;
            }
            // Site-wide daily cap for automated posting (Settings > AI Disclosure)
            if (CodrvaInkflow_Compliance::dailyCapReached()) {
                CodrvaInkflow_Logger::info('Feed processing stopped: daily limit for automated posts reached');
                break;
            }
            
            // Check for duplicates
            if ($enableDuplicateDetection && $this->isDuplicateContent($item)) {
                $result['skipped']++;
                continue;
            }
            
            // Generate content from feed item
            $generationResult = $this->generateContentFromFeedItem($item, $feed);
            
            if (is_wp_error($generationResult)) {
                $result['errors']++;
                CodrvaInkflow_Logger::warning('Feed item processing failed', array(
                    'feed_id' => $feed['id'],
                    'item_title' => $item['title'],
                    'error' => $generationResult->get_error_message()
                ));
                // Stop paying for the same broken item on every run: give up after 3 attempts.
                $failures = get_option('codrva_inkflow_feed_failures', array());
                $failures = is_array($failures) ? $failures : array();
                $failures[$item['hash']] = ($failures[$item['hash']] ?? 0) + 1;
                if ($failures[$item['hash']] >= 3) {
                    $this->markContentAsProcessed($item);
                    unset($failures[$item['hash']]);
                }
                update_option('codrva_inkflow_feed_failures', array_slice($failures, -200, null, true), false);
            } else {
                $result['generated']++;
                $this->markContentAsProcessed($item);
            }
            
            $processed++;
        }
        
        return $result;
    }
    
    /**
     * Generate content from feed item
     */
    private function generateContentFromFeedItem($item, $feed) {
        try {
            // Extract keywords from title and content
            $keywords = $this->extractKeywordsFromItem($item);
            
            // Build rewriting prompt
            $prompt = $this->buildRewritingPrompt($item, $keywords);
            
            // Generate rewritten content
            $aiResponse = $this->aiHandler->generateContent($prompt);
            
            if (is_wp_error($aiResponse)) {
                return $aiResponse;
            }
            
            // Process content
            $processedContent = $this->processRewrittenContent($aiResponse['content'], $item, $keywords);
            
            // Create draft post
            $postId = $this->createDraftPost($processedContent, $item, $feed);
            
            if (is_wp_error($postId)) {
                return $postId;
            }
            
            // Generate and set featured image
            $this->generateFeedItemImage($postId, $item);
            
            CodrvaInkflow_Logger::info('Feed content generated', array(
                'feed_id' => $feed['id'],
                'post_id' => $postId,
                'original_title' => $item['title'],
                'new_title' => $processedContent['title']
            ));
            
            return $postId;
            
        } catch (Exception $e) {
            return new WP_Error('content_generation_error', $e->getMessage());
        }
    }
    
    /**
     * Extract keywords from feed item
     */
    private function extractKeywordsFromItem($item) {
        $text = $item['title'] . ' ' . wp_strip_all_tags($item['content']);
        $words = preg_split('/\s+/', strtolower($text));
        
        // Filter and count words
        $words = array_filter($words, function($word) {
            return strlen($word) > 3 && preg_match('/^[a-z]+$/', $word);
        });
        
        $frequencies = array_count_values($words);
        arsort($frequencies);
        
        return array_slice(array_keys($frequencies), 0, 5);
    }
    
    /**
     * Build rewriting prompt
     */
    private function buildRewritingPrompt($item, $keywords) {
        // A short, original summary with commentary that credits the source, not a full rewrite. Spinning a
        // whole article ("scraping feeds") is named in Google's spam policies, and the text stays the
        // publisher's copyright however much it is reworded.
        $source = wp_strip_all_tags($item['content']);
        if (function_exists('mb_substr')) {
            $source = mb_substr($source, 0, 6000);
        }
        $prompt = "Write a short, original news summary with commentary for our readers, based on the source article below.\n\n";
        $prompt .= "Source title: " . $item['title'] . "\n\n";
        $prompt .= "Source text:\n" . $source . "\n\n";
        $prompt .= "Instructions:\n";
        $prompt .= "1. First line: a new, accurate headline (no clickbait). Then the article.\n";
        $prompt .= "2. Length: 300-600 words. Keep it shorter if the source has little information; never pad.\n";
        $prompt .= "3. Explain what happened, why it matters and who it affects, in your own words. Add useful background where you are confident it is accurate.\n";
        $prompt .= "4. Do not copy sentences from the source. You may quote at most one short phrase, in quotation marks.\n";
        $prompt .= "5. Use only facts that appear in the source. Do not invent figures, quotes, dates, names or reactions. If something is unclear in the source, say it is not yet confirmed.\n";
        $prompt .= "6. Refer to the source naturally (for example \"according to the original report\"). Do not add links; the site adds a credit link to the source.\n";
        if (!empty($keywords)) {
            $prompt .= "7. Where they fit naturally, you may use these terms: " . implode(', ', $keywords) . "\n";
        }
        $prompt .= "8. Formatting: Markdown only, no HTML. Use `##` for section headings and `*` for bullet points.\n\n";
        $prompt .= "Begin now with the headline on the first line.";
        
        return $prompt;
    }
    
    /**
     * Process rewritten content
     */
    private function processRewrittenContent($content, $item, $keywords) {
        // Extract title from content or generate one
        $contentLines = explode("\n", $content, 2);
        $title = trim($contentLines[0]);
        $body = $contentLines[1] ?? '';

        // If the first line is a markdown heading, strip it for the title
        $title = preg_replace('/^#+\s*/', '', $title);

        if (empty($title)) {
            $title = $this->generateNewTitle($item['title']);
        }
        
        // Clean and format content
        $htmlContent = CodrvaInkflow_ContentFormatter::formatForWordPress($body);
        
        // Generate meta description
        $primaryKeyword = $keywords[0] ?? $item['title'];
        $metaDescription = CodrvaInkflow_ContentFormatter::generateMetaDescription($htmlContent, $primaryKeyword);
        
        // Visible credit and link back to the original publisher.
        $host = wp_parse_url($item['link'], PHP_URL_HOST);
        $htmlContent .= "\n" . '<p class="codrva-inkflow-source">' . esc_html__('Source:', 'codrva-inkflow') . ' <a href="' . esc_url($item['link']) . '" rel="noopener" target="_blank">'
            . esc_html(wp_strip_all_tags($item['title'])) . '</a>' . ($host ? ' (' . esc_html(preg_replace('/^www\./', '', $host)) . ')' : '') . '</p>';
        
        return array(
            'title' => $title,
            'content' => $htmlContent,
            'meta_description' => $metaDescription,
            'keywords' => $keywords,
            'original_url' => $item['link']
        );
    }
    
    /**
     * Create draft post
     */
    private function createDraftPost($processedContent, $item, $feed) {
        // Honor the configured "Generated Post Status" (draft/publish/pending) instead of always draft.
        $settings = CodrvaInkflow_Helpers::getOption('feed_settings', array());
        $postStatus = !empty($settings['post_status']) ? sanitize_text_field($settings['post_status']) : 'draft';
        if (!in_array($postStatus, array('draft', 'publish', 'pending', 'private'), true)) {
            $postStatus = 'draft';
        }

        // Byline: the editor chosen in the feed settings (feeds run from cron, with no logged-in user).
        $authorId = CodrvaInkflow_Compliance::authorFor($settings['author_id'] ?? 0);

        $postData = array(
            'post_title' => sanitize_text_field($processedContent['title']),
            // Same HTML filtering as manual posts: the text came from an outside feed via the AI.
            'post_content' => wp_kses_post($processedContent['content']),
            'post_status' => $postStatus,
            'post_type' => 'post',
            'post_author' => $authorId,
            'meta_input' => array(
                '_codrva_inkflow_generated' => '1',
                '_codrva_inkflow_source' => 'feed',
                '_codrva_inkflow_generated_at' => current_time('mysql'),
                '_codrva_inkflow_reviewed' => '0',
                '_codrva_inkflow_noindex' => '1',
                '_codrva_inkflow_feed_id' => $feed['id'],
                '_codrva_inkflow_original_url' => $item['link'],
                '_codrva_inkflow_original_title' => $item['title'],
                '_codrva_inkflow_meta_description' => $processedContent['meta_description']
            )
        );
        
        $postId = function_exists('wp_insert_post') ? wp_insert_post($postData) : false;

        if (!$postId || (class_exists('WP_Error') && is_a($postId, 'WP_Error'))) {
            return $postId ?: false;
        }

        // Publish Immediately safeguard: feeds run via cron with no logged-in user, so
        // wp_insert_post downgrades a 'publish' status to 'pending'. Force-publish here.
        if ($postStatus === 'publish' && get_post_status($postId) !== 'publish') {
            wp_publish_post($postId);
        }

        // Set tags
        if (!empty($processedContent['keywords']) && function_exists('wp_set_post_tags')) {
            wp_set_post_tags($postId, $processedContent['keywords']);
        }
        
        // Auto-categorize if enabled
        $settings = CodrvaInkflow_Helpers::getOption('feed_settings', array());
        if ($settings['auto_categorize'] ?? true) {
            $this->autoCategorizePost($postId, $processedContent);
        }
        
        return $postId;
    }
    
    /**
     * Auto-categorize post
     */
    private function autoCategorizePost($postId, $processedContent) {
        $categories = get_categories(array('hide_empty' => false));
        $bestMatch = null;
        $bestScore = 0;
        
        $content = strtolower($processedContent['title'] . ' ' . wp_strip_all_tags($processedContent['content']));
        
        foreach ($categories as $category) {
            $categoryName = strtolower($category->name);
            $score = 0;
            
            // Check if category name appears in content
            if (strpos($content, $categoryName) !== false) {
                $score += 10;
            }
            
            // Check keyword matches
            foreach ($processedContent['keywords'] as $keyword) {
                if (strpos($categoryName, strtolower($keyword)) !== false || 
                    strpos(strtolower($keyword), $categoryName) !== false) {
                    $score += 5;
                }
            }
            
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMatch = $category;
            }
        }
        
        if ($bestMatch && $bestScore >= 5 && function_exists('wp_set_post_categories')) {
            wp_set_post_categories($postId, array($bestMatch->term_id));
        }
    }
    
    /**
     * Generate featured image for feed item
     */
    private function generateFeedItemImage($postId, $item) {
        try {
            // Honor the saved feed image settings (now read from the same key the save writes).
            $settings = CodrvaInkflow_Helpers::getOption('feed_settings', array());

            $imageOptions = array(
                'style'           => $settings['feed_image_style'] ?? 'photorealistic',
                'provider'        => $settings['feed_image_provider'] ?? 'auto',
                'primary_keyword' => $item['title'] ?? '',
            );

            // Featured image — only when the toggle is enabled (default on for backward compat).
            if (!isset($settings['generate_featured_images']) || !empty($settings['generate_featured_images'])) {
                // Honor the configured image style by writing it into the prompt (gpt-image
                // ignores the API 'style' parameter, so style must live in the prompt text).
                $styleDesc = class_exists('CodrvaInkflow_PromptBuilder')
                    ? CodrvaInkflow_PromptBuilder::getImageStyleDescription($imageOptions['style'])
                    : 'photorealistic, high-resolution photography style';
                $imagePrompt = 'Professional blog featured/cover image about "' . ($item['title'] ?? '') . '". '
                    . 'Style: ' . $styleDesc . '. Wide landscape format (16:9), no text overlays, no watermarks, high quality.';
                $this->imageGenerator->generateFeaturedImage($postId, $imagePrompt, $imageOptions);
            }

            // Inline images — only when enabled.
            if (!empty($settings['generate_inline_images'])) {
                $count = isset($settings['feed_inline_image_count']) ? intval($settings['feed_inline_image_count']) : 2;
                $post  = ($count > 0) ? get_post($postId) : null;
                if ($post) {
                    $inlineOptions = array_merge($imageOptions, array('placement' => 'headings'));
                    $withImages = $this->imageGenerator->generateAndEmbedInlineImages($post->post_content, $postId, $count, $inlineOptions);
                    if (!is_wp_error($withImages) && is_string($withImages) && $withImages !== $post->post_content) {
                        wp_update_post(array('ID' => $postId, 'post_content' => $withImages));
                    }
                }
            }
        } catch (Exception $e) {
            CodrvaInkflow_Logger::warning('Feed item image generation failed', array(
                'post_id' => $postId,
                'error' => $e->getMessage()
            ));
        }
    }
    
    /**
     * Check if content is duplicate
     */
    private function isDuplicateContent($item) {
        return in_array($item['hash'], $this->processedHashes);
    }
    
    /**
     * Mark content as processed
     */
    private function markContentAsProcessed($item) {
        $this->processedHashes[] = $item['hash'];
        $this->saveProcessedHashes();
    }
    
    /**
     * Load processed content hashes
     */
    private function loadProcessedHashes() {
        $this->processedHashes = function_exists('get_option') ? get_option('codrva_inkflow_processed_hashes', array()) : array();
        
        // Keep only recent hashes (last 1000)
        if (count($this->processedHashes) > 1000) {
            $this->processedHashes = array_slice($this->processedHashes, -1000);
        }
    }
    
    /**
     * Save processed content hashes
     */
    private function saveProcessedHashes() {
        if (function_exists('update_option')) {
            update_option('codrva_inkflow_processed_hashes', $this->processedHashes);
        }
    }
    
    /**
     * Update feed error status
     */
    private function updateFeedError($feedId, $errorMessage) {
        $feed = CodrvaInkflow_Database::getFeedSource($feedId);
        $errorCount = ($feed['error_count'] ?? 0) + 1;
        
        $updateData = array(
            'error_count' => $errorCount,
            'status' => $errorCount >= 5 ? 'error' : 'active'
        );
        
        CodrvaInkflow_Database::updateFeedSource($feedId, $updateData);
        
        CodrvaInkflow_Logger::error('Feed processing error', array(
            'feed_id' => $feedId,
            'error' => $errorMessage,
            'error_count' => $errorCount
        ));
    }
    
    /**
     * Validate feed URL for security
     */
    private function validateFeedUrl($feedUrl) {
        // Parse URL
        $parsedUrl = wp_parse_url($feedUrl);
        if (!$parsedUrl) {
            return new WP_Error('invalid_url', 'Invalid URL format');
        }
        
        // Only allow HTTP and HTTPS
        if (!in_array($parsedUrl['scheme'] ?? '', array('http', 'https'))) {
            return new WP_Error('invalid_scheme', 'Only HTTP and HTTPS URLs are allowed');
        }
        
        // Prevent access to local/private networks
        if (isset($parsedUrl['host'])) {
            $host = $parsedUrl['host'];
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    return new WP_Error('private_network', 'Access to private/local networks is not allowed');
                }
            }
        }
        
        return true;
    }
    
    /**
     * Test feed URL
     */
    public function testFeedUrl($feedUrl) {
        // Validate URL for security
        $validation = $this->validateFeedUrl($feedUrl);
        if (is_wp_error($validation)) {
            return $validation;
        }
        $feedData = $this->fetchFeedContent($feedUrl);
        
        if (is_wp_error($feedData)) {
            return $feedData;
        }
        
        return array(
            'title' => $feedData['title'],
            'description' => $feedData['description'],
            'item_count' => count($feedData['items']),
            'last_item_date' => $feedData['last_item_date'],
            'status' => 'valid'
        );
    }
    
    /**
     * Get feed statistics
     */
    public function getFeedStatistics($feedId = null) {
        $stats = array();
        
        if ($feedId) {
            // Single feed stats
            $posts = get_posts(array(
                'meta_key' => '_codrva_inkflow_feed_id',
                'meta_value' => $feedId,
                'posts_per_page' => -1,
                'post_status' => array('publish', 'draft')
            ));
            
            $stats = array(
                'total_posts' => count($posts),
                'published_posts' => count(array_filter($posts, function($p) { return $p->post_status === 'publish'; })),
                'draft_posts' => count(array_filter($posts, function($p) { return $p->post_status === 'draft'; }))
            );
        } else {
            // All feeds stats
            $allPosts = get_posts(array(
                'meta_key' => '_codrva_inkflow_source',
                'meta_value' => 'feed',
                'posts_per_page' => -1,
                'post_status' => array('publish', 'draft')
            ));
            
            $stats = array(
                'total_posts' => count($allPosts),
                'published_posts' => count(array_filter($allPosts, function($p) { return $p->post_status === 'publish'; })),
                'draft_posts' => count(array_filter($allPosts, function($p) { return $p->post_status === 'draft'; })),
                'feeds_count' => count(CodrvaInkflow_Database::getFeedSources())
            );
        }
        
        return $stats;
    }
}