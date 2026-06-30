<?php
/**
 * Codrva AI Blog Generator LSI Keyword Engine
 * 
 * @package BlogForgeAI
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * LSI Keyword Engine Class
 */
class BlogForgeAI_LSIEngine {
    
    private $localKeywordDb = array();
    
    /**
     * API endpoints for optional LSI providers
     * These are only used when the user configures their own API key
     */
    private $apiEndpoints = array(
        'textrazor' => 'https://api.textrazor.com/',
    );
    
    public function __construct() {
        $this->loadLocalKeywordDatabase();
    }
    
    /**
     * Extract semantic keywords from content
     */
    public function extractSemanticKeywords($content, $primaryKeyword = '', $limit = 10) {
        $keywords = array();
        
        // Try API-based extraction if user has configured a provider
        $apiKeywords = $this->extractViaAPI($content, $primaryKeyword);
        if (!empty($apiKeywords)) {
            $keywords = array_merge($keywords, $apiKeywords);
        }
        
        // Always run local extraction to supplement
        $localKeywords = $this->extractViaLocal($content, $primaryKeyword);
        $keywords = array_merge($keywords, $localKeywords);
        
        // Add related keywords from local database
        if (!empty($primaryKeyword)) {
            $relatedKeywords = $this->getRelatedKeywords($primaryKeyword);
            $keywords = array_merge($keywords, $relatedKeywords);
        }
        
        // Remove duplicates and filter
        $keywords = array_unique($keywords);
        $keywords = array_filter($keywords, function($keyword) use ($content) {
            return $this->isRelevantKeyword($keyword, $content);
        });
        
        // Sort by relevance
        $keywords = $this->sortByRelevance($keywords, $content, $primaryKeyword);
        
        return array_slice($keywords, 0, $limit);
    }
    
    /**
     * Extract keywords via external API (optional, user must configure their own key)
     */
    private function extractViaAPI($content, $primaryKeyword = '') {
        $seoSettings = $this->getLSISettings();
        $apiProvider = $seoSettings['lsi_api_provider'] ?? 'local';
        
        if ($apiProvider === 'local' || empty($apiProvider)) {
            return array();
        }
        
        switch ($apiProvider) {
            case 'textrazor':
                return $this->extractViaTextRazor($content, $seoSettings);
            default:
                return array();
        }
    }
    
    /**
     * Get LSI settings from the settings manager
     */
    private function getLSISettings() {
        if (class_exists('BlogForgeAI_SettingsManager')) {
            $settingsManager = BlogForgeAI_SettingsManager::getInstance();
            $allSettings = $settingsManager->getAllSettings();
            return $allSettings['seo'] ?? array();
        }
        return BlogForgeAI_Helpers::getOption('seo_settings', array());
    }
    
    /**
     * Get decrypted API key for LSI provider
     */
    private function getDecryptedApiKey($encryptedKey) {
        if (empty($encryptedKey)) {
            return '';
        }
        if (class_exists('BlogForgeAI_SettingsManager')) {
            $settingsManager = BlogForgeAI_SettingsManager::getInstance();
            return $settingsManager->decryptApiKey($encryptedKey);
        }
        return $encryptedKey;
    }
    
    /**
     * Extract keywords via TextRazor API (user's own key)
     */
    private function extractViaTextRazor($content, $seoSettings) {
        $apiKey = $this->getDecryptedApiKey($seoSettings['textrazor_api_key'] ?? '');
        
        if (empty($apiKey)) {
            return array();
        }
        
        $data = array(
            'text' => substr(wp_strip_all_tags($content), 0, 5000),
            'extractors' => 'entities,topics'
        );
        
        $response = wp_remote_post($this->apiEndpoints['textrazor'], array(
            'headers' => array(
                'X-TextRazor-Key' => $apiKey,
                'Content-Type' => 'application/x-www-form-urlencoded'
            ),
            'body' => $data,
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            BlogForgeAI_Logger::warning('TextRazor API error: ' . $response->get_error_message());
            return array();
        }
        
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);
        
        if (!isset($result['response'])) {
            return array();
        }
        
        $keywords = array();
        
        if (isset($result['response']['entities'])) {
            foreach ($result['response']['entities'] as $entity) {
                if (isset($entity['relevanceScore']) && $entity['relevanceScore'] > 0.5 && isset($entity['entityId'])) {
                    $keywords[] = strtolower(sanitize_text_field($entity['entityId']));
                }
            }
        }
        
        if (isset($result['response']['topics'])) {
            foreach ($result['response']['topics'] as $topic) {
                if (isset($topic['score']) && $topic['score'] > 0.5 && isset($topic['label'])) {
                    $keywords[] = strtolower(sanitize_text_field($topic['label']));
                }
            }
        }
        
        return array_unique($keywords);
    }
    

    /**
     * Extract keywords using local methods
     */
    private function extractViaLocal($content, $primaryKeyword = '') {
        $keywords = array();
        
        // Extract noun phrases
        $nounPhrases = $this->extractNounPhrases($content);
        $keywords = array_merge($keywords, $nounPhrases);
        
        // Extract frequent terms
        $frequentTerms = $this->extractFrequentTerms($content);
        $keywords = array_merge($keywords, $frequentTerms);
        
        // Extract co-occurring terms with primary keyword
        if (!empty($primaryKeyword)) {
            $coOccurring = $this->extractCoOccurringTerms($content, $primaryKeyword);
            $keywords = array_merge($keywords, $coOccurring);
        }
        
        return array_unique($keywords);
    }
    
    /**
     * Extract noun phrases from content
     */
    private function extractNounPhrases($content) {
        $phrases = array();
        
        // Simple noun phrase extraction using patterns
        $patterns = array(
            '/\b([A-Z][a-z]+(?:\s+[A-Z][a-z]+)*)\b/', // Capitalized phrases
            '/\b([a-z]+(?:\s+[a-z]+){1,2})\b/', // 2-3 word phrases
        );
        
        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $content, $matches);
            if (!empty($matches[1])) {
                foreach ($matches[1] as $phrase) {
                    $phrase = strtolower(trim($phrase));
                    if (strlen($phrase) > 3 && !$this->isStopWord($phrase)) {
                        $phrases[] = $phrase;
                    }
                }
            }
        }
        
        return array_unique($phrases);
    }
    
    /**
     * Extract frequent terms from content
     */
    private function extractFrequentTerms($content, $minFreq = 2) {
        // Remove HTML and normalize
        $text = wp_strip_all_tags($content);
        $text = strtolower($text);
        $text = preg_replace('/[^a-z\s]/', ' ', $text);
        
        // Split into words
        $words = preg_split('/\s+/', $text);
        $words = array_filter($words, function($word) {
            return strlen($word) > 3 && !$this->isStopWord($word);
        });
        
        // Count frequencies
        $frequencies = array_count_values($words);
        
        // Filter by minimum frequency
        $frequentTerms = array_filter($frequencies, function($freq) use ($minFreq) {
            return $freq >= $minFreq;
        });
        
        // Sort by frequency
        arsort($frequentTerms);
        
        return array_keys(array_slice($frequentTerms, 0, 20));
    }
    
    /**
     * Extract terms that co-occur with primary keyword
     */
    private function extractCoOccurringTerms($content, $primaryKeyword, $windowSize = 10) {
        $text = strtolower(wp_strip_all_tags($content));
        $words = preg_split('/\s+/', $text);
        
        $coOccurring = array();
        $keywordPositions = array();
        
        // Find positions of primary keyword
        foreach ($words as $index => $word) {
            if (strpos($word, strtolower($primaryKeyword)) !== false) {
                $keywordPositions[] = $index;
            }
        }
        
        // Extract words within window of keyword positions
        foreach ($keywordPositions as $pos) {
            $start = max(0, $pos - $windowSize);
            $end = min(count($words), $pos + $windowSize);
            
            for ($i = $start; $i < $end; $i++) {
                $word = $words[$i];
                if (strlen($word) > 3 && !$this->isStopWord($word) && $word !== strtolower($primaryKeyword)) {
                    $coOccurring[] = $word;
                }
            }
        }
        
        // Count and sort
        $frequencies = array_count_values($coOccurring);
        arsort($frequencies);
        
        return array_keys(array_slice($frequencies, 0, 10));
    }
    
    /**
     * Get related keywords from local database
     */
    private function getRelatedKeywords($keyword, $limit = 5) {
        $keyword = strtolower($keyword);
        $related = array();
        
        // Check if keyword exists in local database
        if (isset($this->localKeywordDb[$keyword])) {
            $related = $this->localKeywordDb[$keyword];
        } else {
            // Generate related keywords using word similarity
            $related = $this->generateRelatedKeywords($keyword);
        }
        
        return array_slice($related, 0, $limit);
    }
    
    /**
     * Generate related keywords using similarity
     */
    private function generateRelatedKeywords($keyword) {
        $related = array();
        
        // Simple related keyword generation
        $variations = array(
            $keyword . 's', // Plural
            $keyword . 'ing', // Gerund
            $keyword . 'ed', // Past tense
            'best ' . $keyword,
            $keyword . ' guide',
            $keyword . ' tips',
            'how to ' . $keyword,
            $keyword . ' benefits',
            $keyword . ' examples'
        );
        
        foreach ($variations as $variation) {
            if (strlen($variation) <= 50) {
                $related[] = $variation;
            }
        }
        
        return $related;
    }
    
    /**
     * Calculate keyword density in content
     */
    public function calculateKeywordDensity($content, $keywords) {
        $text = strtolower(wp_strip_all_tags($content));
        $wordCount = str_word_count($text);
        
        if ($wordCount === 0) {
            return array();
        }
        
        $densities = array();
        
        foreach ($keywords as $keyword) {
            $keyword = strtolower($keyword);
            $keywordCount = substr_count($text, $keyword);
            $density = ($keywordCount / $wordCount) * 100;
            
            $densities[$keyword] = array(
                'count' => $keywordCount,
                'density' => round($density, 2)
            );
        }
        
        return $densities;
    }
    
    /**
     * Inject keywords naturally into content
     */
    public function injectKeywords($content, $keywords, $targetDensity = 1.5) {
        if (empty($keywords) || !is_string($content) || $content === '') {
            return $content;
        }

        // HTML-safe injection: operate on the DOM so existing markup/formatting is preserved.
        // (The previous sentence-based approach stripped all HTML.) If DOM isn't available,
        // leave the content untouched rather than risk breaking it.
        if (!class_exists('DOMDocument')) {
            return $content;
        }

        $currentDensities = $this->calculateKeywordDensity($content, $keywords);

        $dom  = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML(
            '<?xml encoding="utf-8" ?><div id="bf-lsi-root">' . $content . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$loaded) {
            return $content;
        }

        // The wrapper div is the first element node.
        $root = null;
        foreach ($dom->childNodes as $node) {
            if ($node->nodeType === XML_ELEMENT_NODE) {
                $root = $node;
                break;
            }
        }
        if (!$root) {
            return $content;
        }

        // Candidate paragraphs (enough text to inject into), in document order.
        $paragraphs = array();
        foreach ($root->getElementsByTagName('p') as $p) {
            if (str_word_count(trim($p->textContent)) >= 12) {
                $paragraphs[] = $p;
            }
        }
        if (empty($paragraphs)) {
            return $content;
        }

        $pIndex = 0;
        $count  = count($paragraphs);
        foreach ($keywords as $keyword) {
            $keyword = trim((string) $keyword);
            if ($keyword === '') {
                continue;
            }
            $density = $currentDensities[$keyword]['density'] ?? 0;
            if ($density >= $targetDensity) {
                continue;
            }

            // Restrained: inject the keyword into at most one paragraph that doesn't already use it.
            for ($scan = 0; $scan < $count; $scan++) {
                $target = $paragraphs[($pIndex + $scan) % $count];
                if (stripos($target->textContent, $keyword) === false) {
                    $variations = array(
                        ' This is particularly relevant when considering ' . $keyword . '.',
                        ' In this context, ' . $keyword . ' is an important factor.',
                        ' Understanding ' . $keyword . ' adds useful perspective here.',
                    );
                    $clause = $variations[array_rand($variations)];
                    $target->appendChild($dom->createTextNode($clause));
                    $pIndex = ($pIndex + $scan + 1) % $count;
                    break;
                }
            }
        }

        // Serialize the inner HTML of the wrapper (preserving all original markup).
        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $dom->saveHTML($child);
        }

        return $html !== '' ? $html : $content;
    }
    
    /**
     * Calculate how many keyword injections are needed
     */
    private function calculateNeededInjections($content, $keyword, $targetDensity) {
        $wordCount = str_word_count(wp_strip_all_tags($content));
        $currentCount = substr_count(strtolower($content), strtolower($keyword));
        $targetCount = ceil(($targetDensity / 100) * $wordCount);
        
        return max(0, $targetCount - $currentCount);
    }
    
    /**
     * Inject keyword naturally into content
     */
    private function injectKeywordNaturally($content, $keyword, $injections) {
        $sentences = $this->splitIntoSentences($content);
        $injectedCount = 0;
        
        // Find suitable sentences for injection
        $suitableSentences = array();
        foreach ($sentences as $index => $sentence) {
            if ($this->isSuitableForInjection($sentence, $keyword)) {
                $suitableSentences[] = $index;
            }
        }
        
        // Inject keywords
        shuffle($suitableSentences);
        foreach ($suitableSentences as $index) {
            if ($injectedCount >= $injections) {
                break;
            }
            
            $sentences[$index] = $this->injectKeywordInSentence($sentences[$index], $keyword);
            $injectedCount++;
        }
        
        return implode(' ', $sentences);
    }
    
    /**
     * Check if sentence is suitable for keyword injection
     */
    private function isSuitableForInjection($sentence, $keyword) {
        // Don't inject if keyword already exists
        if (stripos($sentence, $keyword) !== false) {
            return false;
        }
        
        // Don't inject in very short sentences
        if (str_word_count($sentence) < 8) {
            return false;
        }
        
        // Don't inject in sentences with many keywords already
        $keywordCount = 0;
        $words = explode(' ', strtolower($sentence));
        foreach ($words as $word) {
            if (strlen($word) > 6) {
                $keywordCount++;
            }
        }
        
        return $keywordCount < 3;
    }
    
    /**
     * Inject keyword into a specific sentence
     */
    private function injectKeywordInSentence($sentence, $keyword) {
        $words = explode(' ', $sentence);
        $insertPosition = wp_rand(2, count($words) - 2);
        
        // Create natural variations
        $variations = array(
            $keyword,
            'the ' . $keyword,
            'this ' . $keyword,
            'such ' . $keyword
        );
        
        $variation = $variations[array_rand($variations)];
        
        // Insert keyword
        array_splice($words, $insertPosition, 0, $variation);
        
        return implode(' ', $words);
    }
    
    /**
     * Validate keyword placement
     */
    public function validateKeywordPlacement($content) {
        $issues = array();
        
        // Check for keyword stuffing
        $densities = $this->calculateKeywordDensity($content, $this->extractFrequentTerms($content, 3));
        
        foreach ($densities as $keyword => $data) {
            if ($data['density'] > 3.0) {
                $issues[] = sprintf(
                    /* translators: 1: keyword, 2: density percentage */
                    __('Keyword "%1$s" density is too high: %2$s%% (recommended: 1-2%%)', 'codrva-inkflow'),
                    $keyword,
                    $data['density']
                );
            }
        }
        
        // Check for unnatural keyword placement
        $sentences = $this->splitIntoSentences($content);
        foreach ($sentences as $sentence) {
            if ($this->hasUnnaturalKeywordPlacement($sentence)) {
                $issues[] = __('Some sentences may have unnatural keyword placement', 'codrva-inkflow');
                break;
            }
        }
        
        return $issues;
    }
    
    /**
     * Check for unnatural keyword placement in sentence
     */
    private function hasUnnaturalKeywordPlacement($sentence) {
        // Simple heuristic: check for repeated keywords in close proximity
        $words = explode(' ', strtolower($sentence));
        $keywordPositions = array();
        
        foreach ($words as $index => $word) {
            if (strlen($word) > 6) {
                if (isset($keywordPositions[$word])) {
                    $lastPosition = end($keywordPositions[$word]);
                    if ($index - $lastPosition < 5) {
                        return true;
                    }
                }
                $keywordPositions[$word][] = $index;
            }
        }
        
        return false;
    }
    
    /**
     * Split content into sentences
     */
    private function splitIntoSentences($content) {
        $content = wp_strip_all_tags($content);
        $sentences = preg_split('/[.!?]+/', $content);
        return array_filter(array_map('trim', $sentences));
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
            'should', 'may', 'might', 'must', 'can', 'this', 'that', 'these', 'those'
        );
        
        return in_array(strtolower($word), $stopWords);
    }
    
    /**
     * Check if keyword is relevant to content
     */
    private function isRelevantKeyword($keyword, $content) {
        // Skip very short or very long keywords
        if (strlen($keyword) < 3 || strlen($keyword) > 50) {
            return false;
        }
        
        // Skip stop words
        if ($this->isStopWord($keyword)) {
            return false;
        }
        
        // Skip purely numeric keywords
        if (is_numeric($keyword)) {
            return false;
        }
        
        // Check if keyword appears in content context
        $contextWords = $this->extractFrequentTerms($content, 1);
        $keywordWords = explode(' ', $keyword);
        
        foreach ($keywordWords as $word) {
            if (in_array($word, $contextWords)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Sort keywords by relevance
     */
    private function sortByRelevance($keywords, $content, $primaryKeyword = '') {
        $scored = array();
        
        foreach ($keywords as $keyword) {
            $score = 0;
            
            // Frequency score
            $frequency = substr_count(strtolower($content), strtolower($keyword));
            $score += $frequency * 2;
            
            // Length score (prefer 2-3 word phrases)
            $wordCount = str_word_count($keyword);
            if ($wordCount >= 2 && $wordCount <= 3) {
                $score += 3;
            }
            
            // Similarity to primary keyword
            if (!empty($primaryKeyword)) {
                $similarity = $this->calculateSimilarity($keyword, $primaryKeyword);
                $score += $similarity * 5;
            }
            
            $scored[$keyword] = $score;
        }
        
        arsort($scored);
        return array_keys($scored);
    }
    
    /**
     * Calculate similarity between two keywords
     */
    private function calculateSimilarity($keyword1, $keyword2) {
        $words1 = explode(' ', strtolower($keyword1));
        $words2 = explode(' ', strtolower($keyword2));
        
        $intersection = array_intersect($words1, $words2);
        $union = array_unique(array_merge($words1, $words2));
        
        return count($intersection) / count($union);
    }
    
    /**
     * Load local keyword database
     */
    private function loadLocalKeywordDatabase() {
        // This would typically load from a file or database
        // For now, we'll use a simple array
        $this->localKeywordDb = array(
            'seo' => array('search engine optimization', 'organic traffic', 'keywords', 'ranking', 'serp'),
            'wordpress' => array('cms', 'plugins', 'themes', 'posts', 'pages', 'admin'),
            'content' => array('articles', 'blog posts', 'writing', 'copywriting', 'marketing'),
            'ai' => array('artificial intelligence', 'machine learning', 'automation', 'chatbot', 'nlp'),
            'marketing' => array('digital marketing', 'social media', 'advertising', 'branding', 'promotion')
        );
    }
}