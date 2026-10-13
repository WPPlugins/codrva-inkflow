<?php
/**
 * Codrva AI Blog Generator Internal Linker
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Internal Linking Automation Class
 */
class CodrvaInkflow_InternalLinker {
    
    private $maxLinksPerPost = 5;
    private $minWordsBetweenLinks = 100;
    private $excludedPostTypes = array('attachment', 'revision', 'nav_menu_item');
    private $contentCache = array();
    
    public function __construct() {
        $settings = CodrvaInkflow_Helpers::getOption('seo_settings', array());
        $this->maxLinksPerPost = $settings['max_internal_links'] ?? 5;
    }
    
    /**
     * Add internal links to content
     */
    public function addInternalLinks($content, $postId = 0, $keywords = array()) {
        if (empty($content)) {
            return $content;
        }
        
        // Get linking opportunities
        $opportunities = $this->findLinkingOpportunities($content, $postId, $keywords);
        
        if (empty($opportunities)) {
            return $content;
        }
        
        // Sort opportunities by relevance
        $opportunities = $this->sortOpportunitiesByRelevance($opportunities, $content);
        
        // Apply links with spacing constraints
        $linkedContent = $this->applyLinksWithSpacing($content, $opportunities);
        
        return $linkedContent;
    }
    
    /**
     * Find linking opportunities in content
     */
    private function findLinkingOpportunities($content, $postId = 0, $keywords = array()) {
        $opportunities = array();
        
        // Get existing posts for linking
        $existingPosts = $this->getExistingPosts($postId);
        
        if (empty($existingPosts)) {
            return $opportunities;
        }
        
        // Extract potential anchor texts from content
        $anchorTexts = $this->extractPotentialAnchors($content, $keywords);
        
        // Find matches between anchor texts and existing posts
        foreach ($anchorTexts as $anchorText) {
            $matches = $this->findMatchingPosts($anchorText, $existingPosts);
            
            foreach ($matches as $match) {
                $opportunities[] = array(
                    'anchor_text' => $anchorText,
                'post_id' => $match->ID,
                'post_title' => $match->post_title,
                'post_url' => get_permalink($match->ID),
                    'relevance_score' => $this->calculateRelevanceScore($anchorText, $match, $content)
                );
            }
        }
        
        return $opportunities;
    }
    
    /**
     * Get existing posts for internal linking
     */
    private function getExistingPosts($excludePostId = 0) {
        $cacheKey = 'codrva_inkflow_existing_posts_' . $excludePostId;
        
        if (isset($this->contentCache[$cacheKey])) {
            return $this->contentCache[$cacheKey];
        }
        
        // Optimized query to fetch all relevant posts in one go
        $args = array(
            'post_type' => array('post', 'page'),
            'post_status' => 'publish',
            'posts_per_page' => 150, // Fetch a decent number of posts
            'orderby' => 'rand', // Get a random assortment to increase link diversity
            'exclude' => array($excludePostId),
            'date_query' => array( // Prioritize more recent content
                'after' => '2 years ago',
            ),
        );
        
        $posts = get_posts($args);
        
        // Remove duplicates
        $uniquePosts = array();
        $seenIds = array();
        
        foreach ($posts as $post) {
            if (!in_array($post->ID, $seenIds)) {
                $uniquePosts[] = $post;
                $seenIds[] = $post->ID;
            }
        }

        $this->contentCache[$cacheKey] = $uniquePosts;
        return $uniquePosts;
    }
    
    /**
     * Extract potential anchor texts from content with enhanced 2+ word phrase detection
     */
    private function extractPotentialAnchors($content, $keywords = array()) {
        $anchors = array();
        
        // Add provided keywords as potential anchors (filter for 2+ words)
        foreach ($keywords as $keyword) {
            if (str_word_count($keyword) >= 2) {
                $anchors[] = $keyword;
            }
        }

        // Extract H2 and H3 headings as potential anchors
        preg_match_all('/<h[2-3][^>]*>(.*?)<\/h[2-3]>/i', $content, $matches);
        if (!empty($matches[1])) {
            foreach ($matches[1] as $heading) {
                $cleanHeading = wp_strip_all_tags($heading);
                if (str_word_count($cleanHeading) >= 2) {
                    $anchors[] = $cleanHeading;
                }
            }
        }
        
        // Extract strong/bold text as potential anchors (often indicates important phrases)
        preg_match_all('/<strong[^>]*>(.*?)<\/strong>/i', $content, $strongMatches);
        if (!empty($strongMatches[1])) {
            foreach ($strongMatches[1] as $strongText) {
                $cleanStrong = wp_strip_all_tags($strongText);
                if (str_word_count($cleanStrong) >= 2 && str_word_count($cleanStrong) <= 4) {
                    $anchors[] = $cleanStrong;
                }
            }
        }
        
        // Extract noun phrases from content (2-4 word combinations)
        $cleanContent = wp_strip_all_tags($content);
        $this->extractNounPhrases($cleanContent, $anchors);
        
        // Extract quoted phrases (often indicate important concepts)
        preg_match_all('/"([^"]{10,50})"/i', $cleanContent, $quoteMatches);
        if (!empty($quoteMatches[1])) {
            foreach ($quoteMatches[1] as $quote) {
                if (str_word_count($quote) >= 2 && str_word_count($quote) <= 4) {
                    $anchors[] = $quote;
                }
            }
        }

        // Clean and filter anchors
        $anchors = array_map('trim', $anchors);
        $anchors = array_unique($anchors);
        $anchors = array_filter($anchors, array($this, 'isValidAnchorText'));
        
        // Sort by quality (longer, more specific phrases first)
        usort($anchors, function($a, $b) {
            $scoreA = $this->calculateAnchorQuality($a);
            $scoreB = $this->calculateAnchorQuality($b);
            return $scoreB <=> $scoreA;
        });
        
        return $anchors;
    }
    
    /**
     * Extract noun phrases from content for potential anchor texts
     */
    private function extractNounPhrases($content, &$anchors) {
        // Simple noun phrase extraction using common patterns
        $words = preg_split('/\s+/', $content);
        $wordCount = count($words);
        
        for ($i = 0; $i < $wordCount - 1; $i++) {
            // Extract 2-word combinations
            if ($i < $wordCount - 1) {
                $twoWord = $words[$i] . ' ' . $words[$i + 1];
                if ($this->isPotentialNounPhrase($twoWord)) {
                    $anchors[] = $twoWord;
                }
            }
            
            // Extract 3-word combinations
            if ($i < $wordCount - 2) {
                $threeWord = $words[$i] . ' ' . $words[$i + 1] . ' ' . $words[$i + 2];
                if ($this->isPotentialNounPhrase($threeWord)) {
                    $anchors[] = $threeWord;
                }
            }
            
            // Extract 4-word combinations (less common but valuable)
            if ($i < $wordCount - 3) {
                $fourWord = $words[$i] . ' ' . $words[$i + 1] . ' ' . $words[$i + 2] . ' ' . $words[$i + 3];
                if ($this->isPotentialNounPhrase($fourWord)) {
                    $anchors[] = $fourWord;
                }
            }
        }
    }
    
    /**
     * Check if a phrase could be a noun phrase suitable for linking
     */
    private function isPotentialNounPhrase($phrase) {
        $phrase = trim($phrase);
        
        // Basic length and word count checks
        if (strlen($phrase) < 6 || strlen($phrase) > 50) {
            return false;
        }
        
        $wordCount = str_word_count($phrase);
        if ($wordCount < 2 || $wordCount > 4) {
            return false;
        }
        
        // Must start with a capital letter or contain meaningful terms
        $meaningfulTerms = array(
            'seo', 'marketing', 'content', 'strategy', 'optimization', 'analysis',
            'research', 'guide', 'tutorial', 'tips', 'best practices', 'case study',
            'social media', 'email marketing', 'digital marketing', 'search engine',
            'keyword research', 'link building', 'conversion rate', 'user experience'
        );
        
        $lowerPhrase = strtolower($phrase);
        $hasMeaningfulTerm = false;
        
        foreach ($meaningfulTerms as $term) {
            if (strpos($lowerPhrase, $term) !== false) {
                $hasMeaningfulTerm = true;
                break;
            }
        }
        
        // Either starts with capital (proper noun) or contains meaningful terms
        return (ctype_upper($phrase[0]) || $hasMeaningfulTerm);
    }
    
    /**
     * Calculate quality score for anchor text
     */
    private function calculateAnchorQuality($anchor) {
        $score = 0;
        $wordCount = str_word_count($anchor);
        
        // Prefer 2-3 word phrases
        if ($wordCount == 2) {
            $score += 3;
        } elseif ($wordCount == 3) {
            $score += 4;
        } elseif ($wordCount == 4) {
            $score += 2;
        }
        
        // Bonus for specific, descriptive terms
        $qualityTerms = array(
            'best practices' => 5, 'case study' => 5, 'step by step' => 4,
            'how to' => 3, 'tips and' => 3, 'guide to' => 4,
            'seo' => 3, 'marketing' => 2, 'strategy' => 2,
            'optimization' => 3, 'analysis' => 2, 'research' => 2
        );
        
        $lowerAnchor = strtolower($anchor);
        foreach ($qualityTerms as $term => $bonus) {
            if (strpos($lowerAnchor, $term) !== false) {
                $score += $bonus;
                break; // Only apply one bonus
            }
        }
        
        // Penalty for generic terms
        $genericTerms = array('very', 'really', 'quite', 'more', 'most', 'best', 'good', 'great');
        foreach ($genericTerms as $generic) {
            if (strpos($lowerAnchor, $generic) !== false) {
                $score -= 1;
            }
        }
        
        return $score;
    }
    
    /**
     * Find posts that match anchor text
     */
    private function findMatchingPosts($anchorText, $posts) {
        $matches = array();
        $anchorLower = strtolower($anchorText);
        
        foreach ($posts as $post) {
            $score = 0;
            $titleLower = strtolower($post->post_title);
            $contentLower = strtolower($post->post_content);
            
            // Exact title match
            if ($titleLower === $anchorLower) {
                $score += 10;
            }
            // Title contains anchor
            elseif (strpos($titleLower, $anchorLower) !== false) {
                $score += 7;
            }
            // Anchor contains title words
            elseif ($this->hasWordOverlap($anchorLower, $titleLower)) {
                $score += 5;
            }
            
            // Content relevance
            if (strpos($contentLower, $anchorLower) !== false) {
                $score += 3;
            }
            
            // Category/tag relevance
            $categories = wp_get_post_categories($post->ID, array('fields' => 'names'));
            $tags = wp_get_post_tags($post->ID, array('fields' => 'names'));
            $terms = array_merge($categories, $tags);
            
            foreach ($terms as $term) {
                if (strpos(strtolower($term), $anchorLower) !== false || 
                    strpos($anchorLower, strtolower($term)) !== false) {
                    $score += 2;
                }
            }
            
            if ($score >= 3) {
                $post->relevance_score = $score;
                $matches[] = $post;
            }
        }
        
        return $matches;
    }
    
    /**
     * Check if two strings have word overlap
     */
    private function hasWordOverlap($str1, $str2) {
        $words1 = explode(' ', $str1);
        $words2 = explode(' ', $str2);
        
        $intersection = array_intersect($words1, $words2);
        return count($intersection) > 0;
    }
    
    /**
     * Calculate relevance score for linking opportunity
     */
    private function calculateRelevanceScore($anchorText, $post, $content) {
        $score = $post->relevance_score ?? 0;
        
        // Boost score based on post popularity
        $commentCount = get_comments_number($post->ID);
        $score += min($commentCount * 0.1, 2);
        
        // Boost score for recent posts
        $postDate = strtotime($post->post_date);
        $daysSincePost = (time() - $postDate) / (24 * 60 * 60);
        if ($daysSincePost < 30) {
            $score += 1;
        }
        
        // Reduce score if anchor text is very common in content
        $anchorFrequency = substr_count(strtolower($content), strtolower($anchorText));
        if ($anchorFrequency > 3) {
            $score -= 1;
        }
        
        return $score;
    }
    
    /**
     * Sort opportunities by relevance
     */
    private function sortOpportunitiesByRelevance($opportunities, $content) {
        // Remove duplicate anchors, keeping highest scoring
        $uniqueOpportunities = array();
        $seenAnchors = array();
        
        foreach ($opportunities as $opportunity) {
            $anchor = strtolower($opportunity['anchor_text']);
            
            if (!isset($seenAnchors[$anchor]) || 
                $opportunity['relevance_score'] > $seenAnchors[$anchor]['relevance_score']) {
                $seenAnchors[$anchor] = $opportunity;
            }
        }
        
        $opportunities = array_values($seenAnchors);
        
        // Sort by relevance score
        usort($opportunities, function($a, $b) {
            return $b['relevance_score'] <=> $a['relevance_score'];
        });
        
        return $opportunities;
    }
    
    /**
     * Apply links with proper spacing
     */
    private function applyLinksWithSpacing($content, $opportunities) {
        $linkedContent = $content;
        $appliedLinks = 0;
        $linkPositions = array(); // Keep track of where we've inserted links
        
        foreach ($opportunities as $opportunity) {
            if ($appliedLinks >= $this->maxLinksPerPost) {
                break;
            }

            $anchorText = $opportunity['anchor_text'];
            $postUrl = $opportunity['post_url'];
            $postTitle = $opportunity['post_title'];

            // Create a case-insensitive regex with word boundaries
            $pattern = '/\b(' . preg_quote($anchorText, '/') . ')\b/i';

            // Find all matches in the current state of the content
            preg_match_all($pattern, $linkedContent, $matches, PREG_OFFSET_CAPTURE);

            if (empty($matches[0])) {
                continue;
            }

            // Try to insert a link for this opportunity
            foreach ($matches[0] as $match) {
                $position = $match[1];
                $originalText = $match[0];

                // Check if this position is already part of a link or inside a heading
                $substringBefore = substr($linkedContent, 0, $position);
                if (substr_count($substringBefore, '<a') > substr_count($substringBefore, '</a>') ||
                    substr_count($substringBefore, '<h') > substr_count($substringBefore, '</h')) {
                    continue; // Skip this match, it's inside a tag
                }

                // Check for spacing against other applied links
                $isTooClose = false;
                foreach ($linkPositions as $linkPos) {
                    if (abs($position - $linkPos) < $this->minWordsBetweenLinks * 5) { // 5 is avg word length
                        $isTooClose = true;
                        break;
                    }
                }
                if ($isTooClose) {
                    continue;
                }

                // We found a valid position, let's apply the link
                $link = sprintf(
                    '<a href="%s" title="%s">%s</a>',
                    esc_url($postUrl),
                    esc_attr($postTitle),
                    $originalText // Use the original matched text to preserve case
                );

                // Replace the text at the found position
                $linkedContent = substr_replace($linkedContent, $link, $position, strlen($originalText));
                
                $appliedLinks++;
                $linkPositions[] = $position; // Record the position of the new link
                
                CodrvaInkflow_Logger::info('Internal link added', array(
                    'anchor_text' => $anchorText,
                    'target_post' => $postTitle,
                    'relevance_score' => $opportunity['relevance_score']
                ));

                // Break from the inner loop to move to the next opportunity
                break; 
            }
        }
        
        return $linkedContent;
    }
    
    /**
     * Check if text is valid anchor text with improved minimum word requirements
     */
    private function isValidAnchorText($text) {
        $text = trim($text);
        
        // Length constraints - minimum 6 characters to ensure meaningful phrases
        if (strlen($text) < 6 || strlen($text) > 60) {
            return false;
        }
        
        // Word count constraints - MINIMUM 2 WORDS required for better SEO
        $wordCount = str_word_count($text);
        if ($wordCount < 2 || $wordCount > 5) {
            return false;
        }
        
        // Don't use stop words as anchors
        if ($this->isStopWord($text)) {
            return false;
        }
        
        // Don't use purely numeric text
        if (is_numeric($text)) {
            return false;
        }
        
        // Enhanced bad anchor detection
        $badAnchors = array(
            'click here', 'read more', 'learn more', 'find out', 'check out',
            'this article', 'this post', 'this page', 'here now', 'right here',
            'more info', 'more information', 'get started', 'sign up', 'contact us'
        );
        if (in_array(strtolower($text), $badAnchors)) {
            return false;
        }
        
        // Ensure anchor text has meaningful content (not just articles + prepositions)
        $words = explode(' ', strtolower($text));
        $meaningfulWords = 0;
        
        $fillerWords = array(
            'the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with',
            'by', 'from', 'up', 'about', 'into', 'through', 'during', 'before', 'after',
            'above', 'below', 'between', 'among', 'is', 'are', 'was', 'were', 'be', 'been',
            'being', 'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'could',
            'should', 'may', 'might', 'must', 'can', 'this', 'that', 'these', 'those'
        );
        
        foreach ($words as $word) {
            if (!in_array($word, $fillerWords) && strlen($word) > 2) {
                $meaningfulWords++;
            }
        }
        
        // Require at least 1 meaningful word in addition to the 2-word minimum
        if ($meaningfulWords < 1) {
            return false;
        }
        
        // Additional quality checks for 2+ word phrases
        if ($wordCount >= 2) {
            // Don't use phrases that are too generic
            $genericPhrases = array(
                'very important', 'really good', 'quite useful', 'very helpful',
                'more details', 'additional information', 'further reading',
                'next step', 'first time', 'last time', 'right now', 'over here'
            );
            
            if (in_array(strtolower($text), $genericPhrases)) {
                return false;
            }
            
            // Prefer phrases with specific, descriptive terms
            $qualityIndicators = array(
                'seo', 'marketing', 'strategy', 'optimization', 'analysis', 'research',
                'guide', 'tutorial', 'tips', 'techniques', 'methods', 'tools',
                'best practices', 'case study', 'examples', 'solutions'
            );
            
            $hasQualityIndicator = false;
            foreach ($qualityIndicators as $indicator) {
                if (stripos($text, $indicator) !== false) {
                    $hasQualityIndicator = true;
                    break;
                }
            }
            
            // Boost score for quality phrases, but don't require them
            // This helps prioritize better anchor texts without being too restrictive
        }
        
        return true;
    }
    
    /**
     * Check if word is a stop word
     */
    private function isStopWord($word) {
        $stopWords = array(
            'the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with',
            'by', 'from', 'up', 'about', 'into', 'through', 'during', 'before', 'after',
            'above', 'below', 'between', 'among', 'is', 'are', 'was', 'were', 'be', 'been',
            'being', 'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'could',
            'should', 'may', 'might', 'must', 'can', 'this', 'that', 'these', 'those',
            'here', 'there', 'where', 'when', 'why', 'how', 'what', 'which', 'who', 'whom'
        );
        
        return in_array(strtolower($word), $stopWords);
    }
    
    /**
     * Analyze existing internal links in content
     */
    public function analyzeExistingLinks($content) {
        $analysis = array(
            'total_links' => 0,
            'internal_links' => 0,
            'external_links' => 0,
            'link_density' => 0,
            'anchor_texts' => array(),
            'recommendations' => array()
        );
        
        // Extract all links
        preg_match_all('/<a\s+[^>]*href=["\']([^"\']*)["\'][^>]*>(.*?)<\/a>/i', $content, $matches, PREG_SET_ORDER);
        
        $siteUrl = get_site_url();
        $wordCount = str_word_count(wp_strip_all_tags($content));
        
        foreach ($matches as $match) {
            $url = $match[1];
            $anchorText = wp_strip_all_tags($match[2]);
            
            $analysis['total_links']++;
            $analysis['anchor_texts'][] = $anchorText;
            
            if (strpos($url, $siteUrl) === 0 || strpos($url, '/') === 0) {
                $analysis['internal_links']++;
            } else {
                $analysis['external_links']++;
            }
        }
        
        // Calculate link density
        if ($wordCount > 0) {
            $analysis['link_density'] = ($analysis['total_links'] / $wordCount) * 100;
        }
        
        // Generate recommendations
        if ($analysis['internal_links'] < 2) {
            $analysis['recommendations'][] = __('Consider adding more internal links to improve SEO and user navigation.', 'codrva-inkflow');
        }
        
        if ($analysis['link_density'] > 5) {
            $analysis['recommendations'][] = __('Link density is high. Consider reducing the number of links.', 'codrva-inkflow');
        }
        
        if ($analysis['internal_links'] < $analysis['external_links']) {
            $analysis['recommendations'][] = __('You have more external links than internal links. Consider balancing this ratio.', 'codrva-inkflow');
        }
        
        return $analysis;
    }
    
    /**
     * Generate anchor text variations
     */
    public function generateAnchorVariations($baseAnchor) {
        $variations = array($baseAnchor);
        
        // Add article variations
        if (!preg_match('/^(the|a|an)\s/i', $baseAnchor)) {
            $variations[] = 'the ' . $baseAnchor;
            $variations[] = 'this ' . $baseAnchor;
        }
        
        // Add possessive variations
        $variations[] = $baseAnchor . "'s";
        
        // Add plural variations (simple)
        if (!preg_match('/s$/', $baseAnchor)) {
            $variations[] = $baseAnchor . 's';
        }
        
        // Add descriptive variations
        $descriptors = array('best', 'top', 'ultimate', 'complete', 'comprehensive');
        foreach ($descriptors as $descriptor) {
            $variations[] = $descriptor . ' ' . $baseAnchor;
        }
        
        return array_unique($variations);
    }
    
    /**
     * Check SEO plugin compatibility
     */
    public function checkSEOPluginCompatibility() {
        $compatibility = array(
            'yoast' => false,
            'rankmath' => false,
            'aioseo' => false
        );
        
        // Check for Yoast SEO
        if (defined('WPSEO_VERSION')) {
            $compatibility['yoast'] = true;
        }
        
        // Check for RankMath
        if (defined('RANK_MATH_VERSION')) {
            $compatibility['rankmath'] = true;
        }
        
        // Check for All in One SEO
        if (defined('AIOSEO_VERSION')) {
            $compatibility['aioseo'] = true;
        }
        
        return $compatibility;
    }
    
    /**
     * Integrate with SEO plugins
     */
    public function integrateSEOPlugins($postId, $links) {
        $compatibility = $this->checkSEOPluginCompatibility();
        
        // Yoast SEO integration
        if ($compatibility['yoast']) {
            $this->integrateYoast($postId, $links);
        }
        
        // RankMath integration
        if ($compatibility['rankmath']) {
            $this->integrateRankMath($postId, $links);
        }
        
        // All in One SEO integration
        if ($compatibility['aioseo']) {
            $this->integrateAIOSEO($postId, $links);
        }
    }
    
    /**
     * Integrate with Yoast SEO
     */
    private function integrateYoast($postId, $links) {
        // Update Yoast meta for internal links
        $linkCount = count($links);
        update_post_meta($postId, '_yoast_wpseo_internal_links_count', $linkCount);
    }
    
    /**
     * Integrate with RankMath
     */
    private function integrateRankMath($postId, $links) {
        // Update RankMath meta for internal links
        $linkData = array();
        foreach ($links as $link) {
            $linkData[] = array(
                'url' => $link['post_url'],
                'anchor' => $link['anchor_text']
            );
        }
        update_post_meta($postId, 'rank_math_internal_links', $linkData);
    }
    
    /**
     * Integrate with All in One SEO
     */
    private function integrateAIOSEO($postId, $links) {
        // Update AIOSEO meta for internal links
        $linkCount = count($links);
        update_post_meta($postId, '_aioseo_internal_links', $linkCount);
    }
}