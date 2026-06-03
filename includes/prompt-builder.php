<?php
/**
 * Codrva AI Blog Generator Prompt Builder
 * 
 * @package BlogForgeAI
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Prompt Builder Class
 */
class BlogForgeAI_PromptBuilder {
    
    private $templates = array();
    
    public function __construct() {
        $this->loadTemplates();
    }
    
    /**
     * Load prompt templates
     */
    private function loadTemplates() {
        // Simple base prompt without heredoc
        $base_prompt = 'You are an expert WordPress & SEO content writer. Your task is to generate a high-quality, engaging, and SEO-optimized blog post.' . "\n\n" .
            'Article Details:' . "\n" .
            '- Title: {title}' . "\n" .
            '- Format: {format_name}' . "\n" .
            '- Primary Keyword: {primary_keyword}' . "\n" .
            '- Secondary Keywords: {secondary_keywords}' . "\n" .
            '- LSI Keywords: {lsi_keywords}' . "\n" .
            '- Tone: {tone}' . "\n" .
            '- Target Word Count: EXACTLY {word_count} words' . "\n" .
            '- Language: {language}' . "\n\n" .
            'Instructions:' . "\n" .
            '1. Structure: {structure_instruction}' . "\n" .
            '2. SEO: Naturally integrate keywords throughout the content' . "\n" .
            '3. Formatting: Use Markdown formatting with ## for main sections' . "\n" .
            '4. Content: Must be original, well-researched, and valuable' . "\n" .
            '5. Custom Instructions: {custom_instructions}' . "\n\n" .
            'CRITICAL REQUIREMENTS:' . "\n" .
            '- Write exactly {word_count} words' . "\n" .
            '- Use proper paragraph structure' . "\n" .
            '- Include compelling introduction and conclusion' . "\n" .
            '- Integrate internal and external links naturally';

        $this->templates = array(
            'base' => $base_prompt,
            'article' => $base_prompt,
            'how-to' => $base_prompt . "\n" . 'Focus on step-by-step instructions and actionable advice.',
            'listicle' => $base_prompt . "\n" . 'Format as a numbered list with detailed explanations for each item.',
            'review' => $base_prompt . "\n" . 'Include pros, cons, and detailed analysis.',
            'news' => $base_prompt . "\n" . 'Focus on recent developments and current events.',
            'tutorial' => $base_prompt . "\n" . 'Provide comprehensive learning material with examples.',
            'comparison' => $base_prompt . "\n" . 'Compare different options with clear analysis.'
        );
    }
    
    /**
     * Build prompt for content generation
     */
    public function buildPrompt($parameters) {
        $format = $parameters['format'] ?? 'article';
        $template = $this->templates[$format] ?? $this->templates['base'];
        
        // Replace placeholders with actual values
        $replacements = array(
            '{title}' => $parameters['title'] ?? '',
            '{format_name}' => ucfirst($format),
            '{primary_keyword}' => $parameters['primary_keyword'] ?? '',
            '{secondary_keywords}' => is_array($parameters['secondary_keywords']) ? implode(', ', $parameters['secondary_keywords']) : $parameters['secondary_keywords'] ?? '',
            '{lsi_keywords}' => is_array($parameters['lsi_keywords']) ? implode(', ', $parameters['lsi_keywords']) : $parameters['lsi_keywords'] ?? '',
            '{tone}' => $parameters['tone'] ?? 'professional',
            '{word_count}' => $parameters['word_count'] ?? 1500,
            '{language}' => $this->getLanguageName($parameters['language'] ?? 'en'),
            '{structure_instruction}' => $this->getStructureInstruction($format),
            '{custom_instructions}' => $parameters['custom_prompt'] ?? 'None provided'
        );
        
        $prompt = str_replace(array_keys($replacements), array_values($replacements), $template);
        
        return $prompt;
    }
    
    /**
     * Get language name from code
     */
    private function getLanguageName($code) {
        $languages = array(
            'en' => 'English',
            'es' => 'Spanish',
            'fr' => 'French',
            'de' => 'German',
            'it' => 'Italian',
            'pt' => 'Portuguese'
        );
        
        return $languages[$code] ?? 'English';
    }
    
    /**
     * Get structure instruction for format
     */
    private function getStructureInstruction($format) {
        $instructions = array(
            'article' => 'Use clear sections with descriptive headings',
            'how-to' => 'Structure as step-by-step guide with numbered sections',
            'listicle' => 'Format as numbered list with detailed explanations',
            'review' => 'Include introduction, features, pros/cons, and conclusion',
            'news' => 'Follow inverted pyramid structure with key facts first',
            'tutorial' => 'Organize as comprehensive learning guide with examples',
            'comparison' => 'Use side-by-side analysis with clear comparisons'
        );
        
        return $instructions[$format] ?? $instructions['article'];
    }
    
    /**
     * Build FAQ prompt
     */
    public function buildFAQPrompt($topic, $count = 5, $options = array()) {
        $language = $this->getLanguageName($options['language'] ?? 'en');
        
        $prompt = 'Generate exactly ' . $count . ' frequently asked questions and comprehensive answers about "' . $topic . '".' . "\n\n" .
            'Requirements:' . "\n" .
            '- Questions should be relevant and commonly asked' . "\n" .
            '- Answers should be detailed and informative' . "\n" .
            '- Use natural language in ' . $language . "\n" .
            '- Format as Q&A pairs' . "\n\n" .
            'Output format:' . "\n" .
            'Q: [Question]' . "\n" .
            'A: [Detailed answer]' . "\n\n";
        
        return $prompt;
    }
    /**
     * Get available content templates/formats
     */
    public function getAvailableTemplates() {
        return array(
            'article' => array(
                'name' => 'Standard Article',
                'icon' => 'dashicons-media-document',
                'description' => 'Classic blog post with clear sections'
            ),
            'how-to' => array(
                'name' => 'How-To Guide',
                'icon' => 'dashicons-editor-ol',
                'description' => 'Step-by-step instructional guide'
            ),
            'listicle' => array(
                'name' => 'Listicle',
                'icon' => 'dashicons-list-view',
                'description' => 'Numbered list with detailed items'
            ),
            'review' => array(
                'name' => 'Review',
                'icon' => 'dashicons-star-filled',
                'description' => 'Product or service review with analysis'
            ),
            'news' => array(
                'name' => 'News Article',
                'icon' => 'dashicons-megaphone',
                'description' => 'Current events and news coverage'
            ),
            'tutorial' => array(
                'name' => 'Tutorial',
                'icon' => 'dashicons-welcome-learn-more',
                'description' => 'Comprehensive learning material'
            ),
            'comparison' => array(
                'name' => 'Comparison',
                'icon' => 'dashicons-columns',
                'description' => 'Side-by-side analysis of options'
            )
        );
    }

    /**
     * Build Image Prompt
     */
    /**
     * Canonical image style descriptions — single source of truth shared by featured-image
     * and inline-image prompt builders. Falls back to 'photorealistic'.
     */
    public static function getImageStyleDescription($style) {
        $styleDescriptions = array(
            'photorealistic' => 'photorealistic, high-resolution photography style',
            'digital-art'    => 'digital art, vibrant colors, modern illustration',
            'flat'           => 'flat design, minimal, clean vector illustration',
            'cinematic'      => 'cinematic, dramatic lighting, film-quality',
            'watercolor'     => 'watercolor painting, soft artistic style',
            'sketch'         => 'professional pencil sketch, clean line art',
        );

        return $styleDescriptions[ $style ] ?? $styleDescriptions['photorealistic'];
    }

    public function generateImagePrompt($context, $platform = 'dalle') {
        // Support both string and array context
        if (is_array($context)) {
            $title          = $context['title'] ?? '';
            $primaryKeyword = $context['primary_keyword'] ?? '';
            $keywords       = $context['keywords'] ?? [];
            $imageStyle     = $context['image_style'] ?? 'photorealistic';
            $format         = $context['format'] ?? 'article';
        } else {
            $title          = $context;
            $primaryKeyword = '';
            $keywords       = [];
            $imageStyle     = 'photorealistic';
            $format         = 'article';
        }

        // Format context map
        $formatContext = array(
            'how-to'    => 'instructional, step-by-step concept',
            'listicle'  => 'collection or variety concept',
            'review'    => 'product or service evaluation concept',
            'news'      => 'current events, journalistic style',
            'tutorial'  => 'educational, learning concept',
            'article'   => 'editorial, informative concept',
        );

        $styleDesc   = self::getImageStyleDescription($imageStyle);
        $formatDesc  = $formatContext[ $format ] ?? $formatContext['article'];
        $keywordText = !empty($primaryKeyword) ? ", focusing on the concept of \"{$primaryKeyword}\"" : '';

        if (!empty($keywords) && is_array($keywords)) {
            $topKeywords = array_slice($keywords, 0, 3);
            $keywordText .= !empty($topKeywords) ? ', related themes: ' . implode(', ', $topKeywords) : '';
        }

        // Featured/thumbnail image is a "cover" that carries the post title as legible text.
        $prompt = "Design a professional blog cover (featured) image for a post titled \"{$title}\"{$keywordText}. "
                . "Prominently render the exact title text \"{$title}\" as a large, clean, correctly-spelled, "
                . "well-spaced headline integrated into the composition (banner/cover style, high legibility). "
                . "Visual concept: {$formatDesc}. "
                . "Style: {$styleDesc}. "
                . "Suitable for a modern professional website, no watermarks, leave clear negative space for the "
                . "headline, wide landscape format (16:9), high quality.";

        if ($platform === 'midjourney') {
            $prompt .= ' --ar 16:9 --v 6.0 --q 2';
        }

        return $prompt;
    }
}