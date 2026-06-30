<?php
/**
 * Codrva AI Blog Generator Auto-Posting Engine
 * 
 * @package BlogForgeAI
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Auto-Posting Engine
 */
class BlogForgeAI_AutoEngine {
    
    private $promptBuilder;
    private $aiHandler;
    private $imageGenerator;
    private $lsiEngine;
    private $internalLinker;
    private $settings;
    
    public function __construct() {
        $this->promptBuilder = new BlogForgeAI_PromptBuilder();
        $this->aiHandler = new BlogForgeAI_Handler();
        $this->imageGenerator = new BlogForgeAI_ImageGenerator();
        $this->lsiEngine = new BlogForgeAI_LSIEngine();
        $this->internalLinker = new BlogForgeAI_InternalLinker();
        $this->settings = get_option('blogforge_ai_auto_posting_settings', array());
    }
    
    /**
     * Check if AI providers are available before processing
     */
    private function checkProviderAvailability() {
        $providerRegistry = BlogForgeAI_ProviderRegistry::getInstance();
        $providerStatus = $providerRegistry->getProviderStatusSummary();
        
        if (!$providerStatus['has_ai_providers']) {
            return new WP_Error('no_providers', 
                __('No AI providers are configured. Please configure at least one AI provider in Settings to enable auto-posting.', 'codrva-inkflow'),
                array('settings_url' => admin_url('admin.php?page=blogforge-ai-settings&tab=ai-providers'))
            );
        }
        
        return true;
    }
    
    /**
     * Execute auto-posting process
     */
    public function executeAutoPosting() {
        if (!$this->isAutoPostingEnabled()) {
            BlogForgeAI_Logger::info('Auto-posting is disabled');
            return array('status' => 'disabled');
        }
        
        // Check provider availability first
        $providerCheck = $this->checkProviderAvailability();
        if (is_wp_error($providerCheck)) {
            BlogForgeAI_Logger::error('Auto-posting failed: ' . $providerCheck->get_error_message());
            return array(
                'status' => 'error',
                'message' => $providerCheck->get_error_message(),
                'error_data' => $providerCheck->get_error_data()
            );
        }
        
        try {
            $results = array(
                'generated' => 0,
                'errors' => 0,
                'skipped' => 0,
                'details' => array()
            );
            
            // Check daily limits
            if ($this->hasReachedDailyLimit()) {
                BlogForgeAI_Logger::info('Daily posting limit reached');
                return array('status' => 'limit_reached');
            }
            
            // Check for recent auto-post lock to prevent rapid-fire posts
            if (get_transient('blogforge_ai_auto_post_lock')) {
                BlogForgeAI_Logger::info('Auto-posting is temporarily locked to prevent duplicates.');
                return array('status' => 'locked');
            }

            $postingTimeSlot = $this->getPostingTimeSlot();
            // Check if it's time to post
            if (!$postingTimeSlot) {
                $nextTime = $this->getNextScheduledTime();
                $logContext = [
                    'next_scheduled_time' => $nextTime ? gmdate('Y-m-d H:i:s', $nextTime) : 'Not scheduled'
                ];
                BlogForgeAI_Logger::info('Not a scheduled posting time.', $logContext);
                return array('status' => 'not_time');
            }
            
            // Generate content
            $contentRequest = $this->buildAutoContentRequest();
            
            if (is_wp_error($contentRequest)) {
                BlogForgeAI_Logger::error('Failed to build content request', array(
                    'error' => $contentRequest->get_error_message()
                ));
                return array('status' => 'error', 'message' => $contentRequest->get_error_message());
            }
            
            // Generate content using manual engine
            $manualEngine = new BlogForgeAI_ManualEngine();
            $contentResponse = $manualEngine->generateContent($contentRequest);
            
            if (is_wp_error($contentResponse)) {
                $results['errors']++;
                $results['details'][] = array(
                    'status' => 'error',
                    'message' => $contentResponse->get_error_message()
                );
                
                $this->logAutoPostActivity('failed', $contentRequest, $contentResponse->get_error_message());
                return $results;
            }
            
            // Create post
            $postStatus = $this->settings['post_status'] ?? 'draft';
            $postOptions = array(
                'post_status' => $postStatus,
                'categories' => $this->settings['categories'] ?? array(),
                'author_id' => $this->getAutoPostAuthor()
            );

            // If scheduling for the future, set the post date
            if ($postStatus === 'future') {
                // Find the next available schedule time to set the post date
                $nextScheduledTime = $this->getNextScheduledTimeForPost();
                $postOptions['post_date'] = gmdate('Y-m-d H:i:s', $nextScheduledTime);
                $postOptions['post_date_gmt'] = get_gmt_from_date(gmdate('Y-m-d H:i:s', $nextScheduledTime));
            }
            
            $postId = $manualEngine->createPost($contentResponse, $postOptions);
            
            if (is_wp_error($postId)) {
                $results['errors']++;
                $results['details'][] = array(
                    'status' => 'error',
                    'message' => $postId->get_error_message()
                );
                
                $this->logAutoPostActivity('failed', $contentRequest, $postId->get_error_message());
                return $results;
            }
            
            // Mark as auto-generated
            update_post_meta($postId, '_blogforge_ai_auto_generated', '1');
            update_post_meta($postId, '_blogforge_ai_auto_keyword', $contentRequest['primary_keyword']);

            // Apply the user-configured tags (appended to any AI-generated tags).
            if (!empty($this->settings['tags']) && function_exists('wp_set_post_tags')) {
                $userTags = is_array($this->settings['tags'])
                    ? $this->settings['tags']
                    : array_filter(array_map('trim', explode(',', (string) $this->settings['tags'])));
                if (!empty($userTags)) {
                    wp_set_post_tags($postId, $userTags, true);
                }
            }
            
            $results['generated']++;
            $results['details'][] = array(
                'status' => 'success',
                'post_id' => $postId,
                'title' => $contentResponse->title,
                'keyword' => $contentRequest['primary_keyword']
            );
            
            // Log successful generation
            $this->logAutoPostActivity('success', $contentRequest, null, $postId);
            
            // Update daily count
            $this->incrementDailyCount();

            // Mark this time slot as used for today
            $this->markTimeSlotAsUsed($postingTimeSlot);

            // Set a short lock to prevent duplicate posts if cron runs again quickly
            set_transient('blogforge_ai_auto_post_lock', true, 5 * MINUTE_IN_SECONDS);
            
            BlogForgeAI_Logger::info('Auto-post generated successfully', array(
                'post_id' => $postId,
                'title' => $contentResponse->title,
                'keyword' => $contentRequest['primary_keyword']
            ));
            
            return $results;
            
        } catch (Exception $e) {
            BlogForgeAI_Logger::error('Auto-posting exception', array(
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ));
            
            return array(
                'status' => 'exception',
                'message' => $e->getMessage()
            );
        }
    }
    
    /**
     * Build auto content request
     */
    private function buildAutoContentRequest() {
        // Select random keyword from pool
        $keyword = $this->selectRandomKeyword();
        if (!$keyword) {
            return new WP_Error('no_keywords', __('No keywords available in pool', 'codrva-inkflow'));
        }
        
        // Select random tone
        $tone = $this->selectRandomTone();
        
        // Select random format
        $format = $this->selectRandomFormat();
        
        // Generate title
        $title = $this->generateAutoTitle($keyword, $format);
        
        // Random word length / language from their configured pools.
        $wordLengthPool = !empty($this->settings['word_length_pool']) ? (array) $this->settings['word_length_pool'] : array('medium');
        $wordLength = $wordLengthPool[array_rand($wordLengthPool)];
        $languagePool = !empty($this->settings['language_pool']) ? (array) $this->settings['language_pool'] : array('en');
        $language = $languagePool[array_rand($languagePool)];

        // Let the ContentRequest data model handle word count mapping for consistency.
        $tempRequest = new BlogForgeAI_ContentRequest(['word_length' => $wordLength]);
        $wordCount = $tempRequest->wordCount;

        // Random image style from the pool (used when image generation is enabled).
        $stylePool = !empty($this->settings['image_style_pool']) ? (array) $this->settings['image_style_pool'] : array('photorealistic');
        $imageStyle = $stylePool[array_rand($stylePool)];

        // Build request
        $request = array(
            'title' => $title,
            'primary_keyword' => $keyword,
            'secondary_keywords' => $this->selectSecondaryKeywords($keyword),
            'tone' => $tone,
            'word_count' => $wordCount,
            'word_length' => $wordLength,
            'format' => $format,
            'language' => $language,
            'custom_prompt' => $this->buildAutoCustomPrompt($keyword, $format),
            'image_style' => $imageStyle,
            'image_provider' => 'auto',
            'image_count' => isset($this->settings['auto_inline_image_count']) ? intval($this->settings['auto_inline_image_count']) : 2,
            'image_placement' => 'headings',
        );

        // IMPORTANT: ContentRequest enables these via isset(), so only add the key when the
        // toggle is on — adding it with a false value would still enable image generation.
        if (!empty($this->settings['generate_featured_images'])) {
            $request['generate_featured_image'] = true;
        }
        if (!empty($this->settings['generate_inline_images'])) {
            $request['generate_inline_images'] = true;
        }

        return $request;
    }

    /**
     * Select random keyword from pool
     */
    private function selectRandomKeyword() {
        $keywordPool = $this->settings['keyword_pool'] ?? array();
        
        if (empty($keywordPool)) {
            return null;
        }
        
        // Remove recently used keywords to avoid repetition
        $recentKeywords = $this->getRecentlyUsedKeywords();
        $availableKeywords = array_diff($keywordPool, $recentKeywords);
        
        if (empty($availableKeywords)) {
            $availableKeywords = $keywordPool; // Reset if all used
        }
        
        return $availableKeywords[array_rand($availableKeywords)];
    }
    
    /**
     * Select random tone
     */
    private function selectRandomTone() {
        $tonePool = $this->settings['tone_pool'] ?? array('professional');
        return $tonePool[array_rand($tonePool)];
    }
    
    /**
     * Select random format
     */
    private function selectRandomFormat() {
        $formats = $this->settings['formats'] ?? array('article');
        return $formats[array_rand($formats)];
    }
    
    /**
     * Generate auto title
     */
    private function generateAutoTitle($keyword, $format) {
        $titleTemplates = array(
            'article' => array(
                'The Complete Guide to %s',
                'Everything You Need to Know About %s',
                'Understanding %s: A Comprehensive Guide',
                'The Ultimate %s Guide',
                'Mastering %s: Tips and Strategies'
            ),
            'how-to' => array(
                'How to %s: Step-by-Step Guide',
                'The Complete Guide to %s',
                'How to Master %s in 2024',
                'Learn How to %s Like a Pro',
                'The Ultimate How-to Guide for %s'
            ),
            'listicle' => array(
                '10 Essential Tips for %s',
                '7 Proven Strategies for %s',
                '5 Best Practices for %s',
                'Top 10 %s Techniques',
                '15 Expert Tips for %s'
            ),
            'review' => array(
                '%s Review: Is It Worth It?',
                'Complete %s Review and Analysis',
                '%s: Pros, Cons, and Verdict',
                'Honest %s Review: What You Need to Know',
                '%s Review: Features, Pricing, and More'
            ),
            'tutorial' => array(
                '%s Tutorial: Complete Beginner\'s Guide',
                'Learn %s: Step-by-Step Tutorial',
                '%s Tutorial for Beginners',
                'Complete %s Tutorial and Guide',
                'Master %s with This Tutorial'
            )
        );
        
        $templates = $titleTemplates[$format] ?? $titleTemplates['article'];
        $template = $templates[array_rand($templates)];
        
        return sprintf($template, ucwords($keyword));
    }
    
    /**
     * Select secondary keywords
     */
    private function selectSecondaryKeywords($primaryKeyword) {
        $secondaryPool = $this->settings['secondary_keywords'] ?? array();
        
        if (empty($secondaryPool)) {
            return array();
        }
        
        // Select 2-3 random secondary keywords
        $count = min(3, count($secondaryPool));
        $selected = array_rand($secondaryPool, $count);
        
        if (!is_array($selected)) {
            $selected = array($selected);
        }
        
        $keywords = array();
        foreach ($selected as $index) {
            $keywords[] = $secondaryPool[$index];
        }
        
        return $keywords;
    }
    
    /**
     * Build auto custom prompt
     */
    private function buildAutoCustomPrompt($keyword, $format) {
        $prompts = array(
            'article' => sprintf('Focus on providing comprehensive, actionable information about %s. Include real-world examples and practical applications.', $keyword),
            'how-to' => sprintf('Create a detailed step-by-step guide for %s. Include prerequisites, tools needed, and troubleshooting tips.', $keyword),
            'listicle' => sprintf('Create an engaging list about %s with detailed explanations for each point. Make it scannable and valuable.', $keyword),
            'review' => sprintf('Provide an honest, balanced review of %s. Include pros, cons, pricing, and recommendations.', $keyword),
            'tutorial' => sprintf('Create a comprehensive tutorial for %s suitable for beginners. Include examples and best practices.', $keyword)
        );
        
        return $prompts[$format] ?? $prompts['article'];
    }
    
    /**
     * Check if auto-posting is enabled
     */
    private function isAutoPostingEnabled() {
        return $this->settings['enabled'] ?? false;
    }
    
    /**
     * Check if daily limit is reached
     */
    private function hasReachedDailyLimit() {
        $dailyLimit = (int) ($this->settings['posts_per_day'] ?? 1);
        $today = current_time('Y-m-d');
        $countKey = 'blogforge_ai_daily_count_' . $today;
        $todayCount = (int) get_transient($countKey);

        return $todayCount >= $dailyLimit;
    }
    
    /**
     * Check if it's posting time
     */
    private function getPostingTimeSlot() {
        $postingTimes = $this->settings['posting_times'] ?? array('09:00');
        
        if (empty($postingTimes)) {
            // If no times are specified, we can post anytime, so return a generic slot.
            return 'anytime'; 
        }
        
        $usedSlots = $this->getUsedTimeSlotsForToday();
        $currentTime = function_exists('current_time') ? current_time('H:i') : gmdate('H:i');
        $earlyLead = 15; // allow firing up to 15 minutes before the scheduled minute

        // Post the earliest unused slot first so a late cron run catches up oldest-first.
        $sortedTimes = $postingTimes;
        sort($sortedTimes);

        $currentTimestamp = strtotime($currentTime);

        foreach ($sortedTimes as $postingTime) {
            if (empty($postingTime)) continue;

            // Skip if this time slot has already been used today
            if (in_array($postingTime, $usedSlots)) {
                continue;
            }

            $postingTimestamp = strtotime($postingTime);

            // The slot becomes eligible once its time has effectively arrived. We deliberately
            // do NOT cap how late it may fire: WP-Cron is traffic-dependent and frequently runs
            // well after the target minute on low-traffic sites, so a tight upper bound would
            // skip the whole day. The daily limit, per-slot "used" marker, and anti-duplicate
            // lock keep this from over-posting.
            if ($currentTimestamp >= ($postingTimestamp - $earlyLead * 60)) {
                return $postingTime;
            }
        }

        return null; // No slot whose time has arrived yet
    }

    /**
     * Get time slots that have already been used for posting today.
     */
    private function getUsedTimeSlotsForToday() {
        $today = current_time('Y-m-d');
        $transientKey = 'blogforge_ai_used_slots_' . $today;
        return get_transient($transientKey) ?: array();
    }

    /**
     * Mark a time slot as used for today.
     */
    private function markTimeSlotAsUsed($timeSlot) {
        $today = current_time('Y-m-d');
        $transientKey = 'blogforge_ai_used_slots_' . $today;
        $usedSlots = $this->getUsedTimeSlotsForToday();
        $usedSlots[] = $timeSlot;
        set_transient($transientKey, array_unique($usedSlots), DAY_IN_SECONDS);
    }
    
    /**
     * Get recently used keywords
     */
    private function getRecentlyUsedKeywords($days = 7) {
        $transient_key = 'blogforge_ai_recent_keywords';
        $cached_keywords = get_transient($transient_key);
        if (false !== $cached_keywords) {
            return $cached_keywords;
        }

        $posts = get_posts(array(
            'meta_key' => '_blogforge_ai_auto_generated',
            'meta_value' => '1',
            'date_query' => array(
                array(
                    'after' => $days . ' days ago'
                )
            ),
            'posts_per_page' => -1
        ));
        
        $keywords = array();
        foreach ($posts as $post) {
            $keyword = get_post_meta($post->ID, '_blogforge_ai_auto_keyword', true);
            if ($keyword) {
                $keywords[] = $keyword;
            }
        }

        $unique_keywords = array_unique($keywords);
        set_transient($transient_key, $unique_keywords, HOUR_IN_SECONDS); // Cache for 1 hour

        return $unique_keywords;
    }
    
    /**
     * Get auto-post author
     */
    private function getAutoPostAuthor() {
        $authorId = $this->settings['author_id'] ?? null;
        
        if ($authorId && get_user_by('id', $authorId)) {
            return $authorId;
        }
        
        // Default to first admin user
        $admins = get_users(array('role' => 'administrator', 'number' => 1));
        return !empty($admins) ? $admins[0]->ID : 1;
    }
    
    /**
     * Increment daily count
     */
    private function incrementDailyCount() {
        $today = current_time('Y-m-d');
        $countKey = 'blogforge_ai_daily_count_' . $today;
        $currentCount = get_transient($countKey) ?: 0;
        
        set_transient($countKey, $currentCount + 1, DAY_IN_SECONDS);
    }
    
    /**
     * Log auto-post activity
     */
    private function logAutoPostActivity($status, $request, $error = null, $postId = null) {
        $logEntry = array(
            'timestamp' => current_time('mysql'),
            'status' => $status,
            'keyword' => $request['primary_keyword'] ?? '',
            'title' => $request['title'] ?? '',
            'format' => $request['format'] ?? '',
            'tone' => $request['tone'] ?? '',
            'word_count' => $request['word_count'] ?? 0,
            'post_id' => $postId,
            'error' => $error
        );
        
        // Log to the main logger
        if ($status === 'success') {
            BlogForgeAI_Logger::info('Auto-post activity: success', $logEntry);
        } else {
            BlogForgeAI_Logger::error('Auto-post activity: failed', $logEntry);
        }
    }
    
    /**
     * Get auto-posting statistics
     */
    public function getAutoPostingStats($days = 30) {
        $posts = get_posts(array(
            'meta_key' => '_blogforge_ai_auto_generated',
            'meta_value' => '1',
            'date_query' => array(
                array(
                    'after' => $days . ' days ago'
                )
            ),
            'posts_per_page' => -1,
            'post_status' => array('publish', 'draft', 'pending')
        ));
        
        $stats = array(
            'total_posts' => count($posts),
            'published_posts' => 0,
            'draft_posts' => 0,
            'pending_posts' => 0,
            'keywords_used' => array(),
            'formats_used' => array(),
            'daily_breakdown' => array()
        );
        
        foreach ($posts as $post) {
            // Count by status
            switch ($post->post_status) {
                case 'publish':
                    $stats['published_posts']++;
                    break;
                case 'draft':
                    $stats['draft_posts']++;
                    break;
                case 'pending':
                    $stats['pending_posts']++;
                    break;
            }
            
            // Track keywords
            $keyword = get_post_meta($post->ID, '_blogforge_ai_auto_keyword', true);
            if ($keyword) {
                $stats['keywords_used'][$keyword] = ($stats['keywords_used'][$keyword] ?? 0) + 1;
            }
            
            // Track daily breakdown
            $date = gmdate('Y-m-d', strtotime($post->post_date));
            $stats['daily_breakdown'][$date] = ($stats['daily_breakdown'][$date] ?? 0) + 1;
        }
        
        // Sort keywords by usage
        arsort($stats['keywords_used']);
        
        // Sort daily breakdown by date
        ksort($stats['daily_breakdown']);
        
        return $stats;
    }
    
    /**
     * Get next scheduled posting time
     */
    public function getNextScheduledTime() {
        if (!$this->isAutoPostingEnabled()) {
            return null;
        }
        
        $postingTimes = $this->settings['posting_times'] ?? array('09:00');
        
        if (empty($postingTimes)) {
            return wp_next_scheduled('blogforge_auto_post_cron');
        }
        
        $now = current_time('timestamp');
        $today = current_time('Y-m-d');
        $tomorrow = gmdate('Y-m-d', strtotime('+1 day', $now));
        
        $nextTimes = array();
        
        // Check today's remaining times
        foreach ($postingTimes as $time) {
            if (empty($time)) continue;
            
            $scheduledTime = strtotime($today . ' ' . $time);
            if ($scheduledTime > $now) {
                $nextTimes[] = $scheduledTime;
            }
        }
        
        // If no times left today, check tomorrow
        if (empty($nextTimes)) {
            foreach ($postingTimes as $time) {
                if (empty($time)) continue;
                
                $nextTimes[] = strtotime($tomorrow . ' ' . $time);
            }
        }
        
        return !empty($nextTimes) ? min($nextTimes) : null;
    }
    
    /**
     * Get the next scheduled time for a post to be created.
     * This is different from getNextScheduledTime which is for display.
     * This finds the soonest time slot that is in the future.
     */
    private function getNextScheduledTimeForPost() {
        $postingTimes = $this->settings['posting_times'] ?? array('09:00');
        sort($postingTimes);

        $now = current_time('timestamp');
        $today = current_time('Y-m-d');
        $tomorrow = gmdate('Y-m-d', strtotime('+1 day', $now));

        // Find the next slot today
        foreach ($postingTimes as $time) {
            if (empty($time)) continue;
            $scheduledTime = strtotime($today . ' ' . $time);
            if ($scheduledTime > $now) {
                return $scheduledTime;
            }
        }

        // If no slots left today, get the first slot for tomorrow
        if (!empty($postingTimes[0])) {
            return strtotime($tomorrow . ' ' . $postingTimes[0]);
        }

        // Fallback to 1 hour from now if no times are set
        return $now + HOUR_IN_SECONDS;
    }
}