<?php
/**
 * Codrva AI Blog Generator Data Models
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Content Request Model (Enhanced)
 */
class CodrvaInkflow_ContentRequest {
    
    public $title;
    public $primaryKeyword;
    public $secondaryKeywords;
    public $tone;
    public $wordCount;
    public $format;
    public $language;
    public $customPrompt;
    public $wordLength;
    public $faqCount;
    public $generateFeaturedImage;
    public $generateInlineImages;
    public $imageStyle;
    public $imageProvider;
    public $imageCount;
    public $imagePlacement;
    public $seoParameters;
    public $createdAt;
    public $userId;
    
    /**
     * Constructor (Simplified to fix errors)
     */
    public function __construct($data = array()) {
        $this->title = isset($data['title']) ? CodrvaInkflow_Helpers::sanitizeText($data['title']) : '';
        $this->primaryKeyword = isset($data['primary_keyword']) ? CodrvaInkflow_Helpers::sanitizeText($data['primary_keyword']) : '';
        $this->secondaryKeywords = isset($data['secondary_keywords']) ? $this->parseKeywords($data['secondary_keywords']) : array();
        $this->tone = isset($data['tone']) ? CodrvaInkflow_Helpers::sanitizeText($data['tone']) : 'professional';
        $this->wordLength = isset($data['word_length']) ? CodrvaInkflow_Helpers::sanitizeText($data['word_length']) : 'medium';
        
        // Basic word count handling
        if (isset($data['word_count'])) {
            $this->wordCount = CodrvaInkflow_Helpers::sanitizeInt($data['word_count'], 100, 10000);
        } elseif (isset($data['word_length'])) {
            $this->wordCount = $this->mapWordLength($data['word_length']);
        } else {
            $this->wordCount = 1000;
        }
        
        $this->format = isset($data['format']) ? CodrvaInkflow_Helpers::sanitizeText($data['format']) : 'article';
        $this->language = isset($data['language']) ? CodrvaInkflow_Helpers::sanitizeText($data['language']) : 'en';
        $this->customPrompt = isset($data['custom_prompt']) ? CodrvaInkflow_Helpers::sanitizeTextarea($data['custom_prompt']) : '';
        
        $this->faqCount = isset($data['faq_count']) ? CodrvaInkflow_Helpers::sanitizeInt($data['faq_count'], 0, 10) : 0;
        $this->generateFeaturedImage = isset($data['generate_featured_image']);
        $this->generateInlineImages = isset($data['generate_inline_images']);
        $this->imageStyle = isset($data['image_style']) ? CodrvaInkflow_Helpers::sanitizeText($data['image_style']) : 'photorealistic';
        $this->imageProvider = isset($data['image_provider']) ? CodrvaInkflow_Helpers::sanitizeText($data['image_provider']) : 'auto';
        $this->imageCount = isset($data['image_count']) ? CodrvaInkflow_Helpers::sanitizeInt($data['image_count'], 0, 10) : 2;
        $this->imagePlacement = isset($data['image_placement']) ? CodrvaInkflow_Helpers::sanitizeText($data['image_placement']) : 'headings';

        $this->seoParameters = isset($data['seo_parameters']) ? $data['seo_parameters'] : array();
        $this->createdAt = CodrvaInkflow_Helpers::getCurrentTimestamp();
        $this->userId = get_current_user_id();
    }
    
    /**
     * Parse keywords from string or array
     */
    private function parseKeywords($keywords) {
        if (is_string($keywords)) {
            // Handle comma-separated string from form submission
            $keywordArray = array_map('trim', explode(',', $keywords));
            // Filter out empty keywords
            return array_filter($keywordArray, function($keyword) {
                return !empty($keyword);
            });
        }
        
        if (is_array($keywords)) {
            // Handle array input and sanitize each keyword
            $sanitized = array_map(array('CodrvaInkflow_Helpers', 'sanitizeText'), $keywords);
            // Filter out empty keywords
            return array_filter($sanitized, function($keyword) {
                return !empty($keyword);
            });
        }
        
        return array();
    }
    
    /**
     * Map word length setting to word count
     */
    private function mapWordLength($wordLength) {
        $wordLengthMap = array(
            'short' => 900,  // Target middle of 800-1000 range
            'medium' => 2000, // Target middle of 1500-2500 range
            'long' => 3250,   // Target middle of 2500-4000 range
            'deep' => 6500    // Target middle of 5000+ range
        );
        
        return isset($wordLengthMap[$wordLength]) ? $wordLengthMap[$wordLength] : $wordLengthMap['medium'];
    }
    
    /**
     * Validate request data (Enhanced)
     */
    public function validate() {
        $errors = array();
        
        // Title validation
        if (empty(trim($this->title))) {
            $errors[] = __('Title is required', 'codrva-inkflow');
        } elseif (strlen($this->title) > 200) {
            $errors[] = __('Title must be less than 200 characters', 'codrva-inkflow');
        }
        
        // Primary keyword validation
        if (empty(trim($this->primaryKeyword))) {
            $errors[] = __('Primary keyword is required', 'codrva-inkflow');
        } elseif (strlen($this->primaryKeyword) > 100) {
            $errors[] = __('Primary keyword must be less than 100 characters', 'codrva-inkflow');
        }
        
        // Secondary keywords validation
        if (is_array($this->secondaryKeywords)) {
            foreach ($this->secondaryKeywords as $keyword) {
                if (strlen($keyword) > 100) {
                    $errors[] = __('Secondary keywords must be less than 100 characters each', 'codrva-inkflow');
                    break;
                }
            }
            if (count($this->secondaryKeywords) > 10) {
                $errors[] = __('Maximum 10 secondary keywords allowed', 'codrva-inkflow');
            }
        }
        
        // Word count validation
        if ($this->wordCount < 100 || $this->wordCount > 10000) {
            $errors[] = __('Word count must be between 100 and 10,000', 'codrva-inkflow');
        }
        
        // Tone validation
        $validTones = array('professional', 'casual', 'friendly', 'authoritative', 'conversational');
        if (!in_array($this->tone, $validTones)) {
            $errors[] = __('Invalid tone selected', 'codrva-inkflow');
        }
        
        // Format validation
        $validFormats = array('article', 'how-to', 'listicle', 'review', 'news', 'tutorial', 'comparison');
        if (!in_array($this->format, $validFormats)) {
            $errors[] = __('Invalid format selected', 'codrva-inkflow');
        }
        
        // Language validation
        $validLanguages = array('en', 'es', 'fr', 'de', 'it', 'pt');
        if (!in_array($this->language, $validLanguages)) {
            $errors[] = __('Invalid language selected', 'codrva-inkflow');
        }
        
        // FAQ count validation
        if (isset($this->faqCount) && ($this->faqCount < 0 || $this->faqCount > 10)) {
            $errors[] = __('FAQ count must be between 0 and 10', 'codrva-inkflow');
        }
        
        // Image count validation
        if (isset($this->imageCount) && ($this->imageCount < 0 || $this->imageCount > 10)) {
            $errors[] = __('Image count must be between 0 and 10', 'codrva-inkflow');
        }
        
        // Image style validation
        $validImageStyles = array('infographic', 'title-infographic', 'photorealistic', 'digital-art', 'illustration', 'minimalist', 'corporate', 'artistic', 'cartoon', 'vintage', 'modern', 'abstract');
        if (!empty($this->imageStyle) && !in_array($this->imageStyle, $validImageStyles)) {
            $errors[] = __('Invalid image style selected', 'codrva-inkflow');
        }

        // Image placement validation
        $validPlacements = array('headings', 'evenly', 'top_headings', 'manual_select');
        if (!empty($this->imagePlacement) && !in_array($this->imagePlacement, $validPlacements, true)) {
            $errors[] = __('Invalid image placement selected', 'codrva-inkflow');
        }
        
        // Custom prompt validation
        if (!empty($this->customPrompt) && strlen($this->customPrompt) > 2000) {
            $errors[] = __('Custom instructions must be less than 2000 characters', 'codrva-inkflow');
        }

        return $errors;
    }
    
    /**
     * Convert to array (Enhanced)
     */
    public function toArray() {
        return array(
            'title' => $this->title,
            'primary_keyword' => $this->primaryKeyword,
            'secondary_keywords' => $this->secondaryKeywords,
            'tone' => $this->tone,
            'word_count' => $this->wordCount,
            'word_length' => $this->wordLength ?? 'medium',
            'format' => $this->format,
            'language' => $this->language,
            'custom_prompt' => $this->customPrompt,
            'faq_count' => $this->faqCount ?? 0,
            'generate_featured_image' => $this->generateFeaturedImage ?? false,
            'generate_inline_images' => $this->generateInlineImages ?? false,
            'image_style' => $this->imageStyle ?? 'photorealistic',
            'image_provider' => $this->imageProvider ?? 'auto',
            'image_count' => $this->imageCount ?? 2,
            'image_placement' => $this->imagePlacement ?? 'headings',
            'seo_parameters' => $this->seoParameters,
            'created_at' => $this->createdAt,
            'user_id' => $this->userId
        );
    }
    
    /**
     * Get word count range based on word length setting
     */
    public function getWordCountRange() {
        $wordCountRanges = array(
            'short' => array('min' => 800, 'max' => 1000, 'target' => 900),
            'medium' => array('min' => 1500, 'max' => 2500, 'target' => 2000),
            'long' => array('min' => 2500, 'max' => 4000, 'target' => 3250),
            'deep' => array('min' => 5000, 'max' => 8000, 'target' => 6500)
        );
        
        return isset($wordCountRanges[$this->wordLength]) 
            ? $wordCountRanges[$this->wordLength] 
            : $wordCountRanges['medium'];
    }
    
    /**
     * Get FAQ requirements for generation
     */
    public function getFAQRequirements() {
        return array(
            'count' => $this->faqCount ?? 0,
            'topic' => $this->title,
            'primary_keyword' => $this->primaryKeyword,
            'secondary_keywords' => $this->secondaryKeywords,
            'tone' => $this->tone,
            'language' => $this->language,
            'enabled' => ($this->faqCount ?? 0) > 0
        );
    }
    
    /**
     * Convert to JSON
     */
    public function toJson() {
        return json_encode($this->toArray());
    }
}

/**
 * Content Response Model
 */
class CodrvaInkflow_ContentResponse {
    
    public $title;
    public $content;
    public $headings;
    public $keywords;
    public $internalLinks;
    public $metaDescription;
    public $tags;
    public $featuredImageUrl;
    public $wordCount;
    public $readingTime;
    public $seoScore;
    public $generatedAt;
    public $provider;
    public $tokensUsed;
    public $cost;
    public $generateFeaturedImage;
    public $generateInlineImages;
    public $imageStyle;
    public $imageProvider;
    public $imageCount;
    public $imagePlacement;
    public $format;
    public $wordCountValidation;
    public $faqCount;
    
    /**
     * Constructor
     */
    public function __construct($data = array()) {
        $this->title = isset($data['title']) ? CodrvaInkflow_Helpers::sanitizeText($data['title']) : '';
        $this->content = isset($data['content']) ? wp_kses_post($data['content']) : '';
        $this->headings = isset($data['headings']) ? $this->sanitizeHeadings($data['headings']) : array();
        $this->keywords = isset($data['keywords']) ? CodrvaInkflow_Helpers::sanitizeArray($data['keywords']) : array();
        $this->internalLinks = isset($data['internal_links']) ? $this->sanitizeLinks($data['internal_links']) : array();
        $this->metaDescription = isset($data['meta_description']) ? CodrvaInkflow_Helpers::sanitizeText($data['meta_description']) : '';
        $this->tags = isset($data['tags']) ? CodrvaInkflow_Helpers::sanitizeArray($data['tags']) : array();
        $this->featuredImageUrl = isset($data['featured_image_url']) ? CodrvaInkflow_Helpers::sanitizeUrl($data['featured_image_url']) : '';
        $this->wordCount = isset($data['word_count']) ? CodrvaInkflow_Helpers::sanitizeInt($data['word_count']) : $this->calculateWordCount();
        $this->readingTime = $this->calculateReadingTime();
        $this->seoScore = isset($data['seo_score']) ? CodrvaInkflow_Helpers::sanitizeInt($data['seo_score'], 0, 100) : 0;
        $this->generatedAt = CodrvaInkflow_Helpers::getCurrentTimestamp();
        $this->provider = isset($data['provider']) ? CodrvaInkflow_Helpers::sanitizeText($data['provider']) : '';
        $this->tokensUsed = isset($data['tokens_used']) ? CodrvaInkflow_Helpers::sanitizeInt($data['tokens_used']) : 0;
        $this->cost = isset($data['cost']) ? floatval($data['cost']) : 0.0;

        $this->generateFeaturedImage = !empty($data['generate_featured_image']);
        $this->generateInlineImages = !empty($data['generate_inline_images']);
        $this->imageStyle = $data['image_style'] ?? 'photorealistic';
        $this->imageProvider = $data['image_provider'] ?? 'auto';
        $this->imageCount = $data['image_count'] ?? 2;
        $this->imagePlacement = $data['image_placement'] ?? 'headings';
        $this->format = $data['format'] ?? 'article';
        $this->wordCountValidation = $data['word_count_validation'] ?? array();
        $this->faqCount = $data['faq_count'] ?? 0;
    }
    
    /**
     * Sanitize headings array
     */
    private function sanitizeHeadings($headings) {
        if (!is_array($headings)) {
            return array();
        }
        
        $sanitized = array();
        foreach ($headings as $heading) {
            if (isset($heading['level']) && isset($heading['text'])) {
                $sanitized[] = array(
                    'level' => CodrvaInkflow_Helpers::sanitizeInt($heading['level'], 1, 6),
                    'text' => CodrvaInkflow_Helpers::sanitizeText($heading['text'])
                );
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Sanitize internal links array
     */
    private function sanitizeLinks($links) {
        if (!is_array($links)) {
            return array();
        }
        
        $sanitized = array();
        foreach ($links as $link) {
            if (isset($link['url']) && isset($link['anchor'])) {
                $sanitized[] = array(
                    'url' => CodrvaInkflow_Helpers::sanitizeUrl($link['url']),
                    'anchor' => CodrvaInkflow_Helpers::sanitizeText($link['anchor']),
                    'post_id' => isset($link['post_id']) ? CodrvaInkflow_Helpers::sanitizeInt($link['post_id']) : 0
                );
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Calculate word count
     */
    private function calculateWordCount() {
        return str_word_count(wp_strip_all_tags($this->content));
    }
    
    /**
     * Calculate reading time (average 200 words per minute)
     */
    private function calculateReadingTime() {
        return ceil($this->wordCount / 200);
    }
    
    /**
     * Validate response data
     */
    public function validate() {
        $errors = array();
        
        if (empty($this->title)) {
            $errors[] = __('Generated title is empty', 'codrva-inkflow');
        }
        
        if (empty($this->content)) {
            $errors[] = __('Generated content is empty', 'codrva-inkflow');
        }
        
        if ($this->wordCount < 50) {
            $errors[] = __('Generated content is too short', 'codrva-inkflow');
        }
        
        return $errors;
    }
    
    /**
     * Convert to array
     */
    public function toArray() {
        return array(
            'title' => $this->title,
            'content' => $this->content,
            'headings' => $this->headings,
            'keywords' => $this->keywords,
            'internal_links' => $this->internalLinks,
            'meta_description' => $this->metaDescription,
            'tags' => $this->tags,
            'featured_image_url' => $this->featuredImageUrl,
            'word_count' => $this->wordCount,
            'reading_time' => $this->readingTime,
            'seo_score' => $this->seoScore,
            'generated_at' => $this->generatedAt,
            'provider' => $this->provider,
            'tokens_used' => $this->tokensUsed,
            'cost' => $this->cost
        );
    }
    
    /**
     * Convert to JSON
     */
    public function toJson() {
        return json_encode($this->toArray());
    }
}