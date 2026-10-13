<?php
/**
 * Codrva AI Blog Generator FAQ Generator
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * FAQ Generator Class
 * Generates customizable FAQ sections based on user specifications
 */
class CodrvaInkflow_FAQGenerator {
    
    private $minFAQCount = 0;
    private $maxFAQCount = 10;
    private $aiHandler;
    
    public function __construct() {
        $this->aiHandler = new CodrvaInkflow_Handler();
    }
    
    /**
     * Generate FAQs based on topic, keyword, and count
     */
    public function generateFAQs($topic, $primaryKeyword, $count, $options = array()) {
        // Validate FAQ count
        $validationResult = $this->validateFAQCount($count);
        if (is_wp_error($validationResult)) {
            return $validationResult;
        }
        
        // Return empty collection if count is 0
        if ($count === 0) {
            return new CodrvaInkflow_FAQCollection();
        }
        
        try {
            // Build FAQ generation prompt
            $prompt = $this->buildFAQPrompt($topic, $primaryKeyword, $count, $options);
            
            // Generate FAQs via AI
            $aiResponse = $this->aiHandler->generateContent($prompt);
            if (is_wp_error($aiResponse)) {
                CodrvaInkflow_Logger::error('FAQ generation failed', array(
                    'error' => $aiResponse->get_error_message(),
                    'topic' => $topic,
                    'count' => $count
                ));
                return $aiResponse;
            }
            
            // Parse generated content into FAQ objects
            $faqs = $this->parseGeneratedFAQs($aiResponse['content'], $count);
            
            // Create FAQ collection
            $faqCollection = new CodrvaInkflow_FAQCollection();
            foreach ($faqs as $faq) {
                $faqCollection->addFAQ($faq);
            }
            
            // Log successful generation
            CodrvaInkflow_Logger::info('FAQs generated successfully', array(
                'topic' => $topic,
                'count' => $count,
                'generated_count' => $faqCollection->getCount()
            ));
            
            return $faqCollection;
            
        } catch (Exception $e) {
            CodrvaInkflow_Logger::error('FAQ generation exception', array(
                'error' => $e->getMessage(),
                'topic' => $topic,
                'count' => $count
            ));
            
            return new WP_Error('faq_generation_exception', $e->getMessage());
        }
    }
    
    /**
     * Format FAQ section as HTML
     */
    public function formatFAQSection($faqCollection, $options = array()) {
        if (!$faqCollection instanceof CodrvaInkflow_FAQCollection || $faqCollection->getCount() === 0) {
            return '';
        }
        
        $sectionTitle = $options['section_title'] ?? 'Frequently Asked Questions';
        $useSchema = $options['use_schema'] ?? false; // FAQ rich results ended in 2026 and WordPress strips microdata on save; plain HTML only
        $headingLevel = $options['heading_level'] ?? 'h2';
        
        $html = "<{$headingLevel}>{$sectionTitle}</{$headingLevel}>\n\n";
        
        if ($useSchema) {
            $html .= '<div itemscope itemtype="https://schema.org/FAQPage">' . "\n";
        }
        
        foreach ($faqCollection->getFAQs() as $index => $faq) {
            $html .= $this->formatSingleFAQ($faq, $index + 1, $useSchema, $options);
        }
        
        if ($useSchema) {
            $html .= '</div>' . "\n";
        }
        
        return $html;
    }
    
    /**
     * Integrate FAQ section into content at appropriate position
     */
    public function integrateFAQIntoContent($content, $faqHtml) {
        if (empty($faqHtml)) {
            return $content;
        }
        
        // Find the best position to insert FAQ section
        // Priority: Before conclusion, before last heading, or at the end
        
        // Look for conclusion patterns
        $conclusionPatterns = array(
            '/<h[2-3][^>]*>(Conclusion|Final Thoughts|Wrapping Up|Summary)<\/h[2-3]>/i',
        );
        
        foreach ($conclusionPatterns as $pattern) {
            if (preg_match($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
                $insertPosition = $matches[0][1];
                return substr_replace($content, "\n\n" . $faqHtml . "\n", $insertPosition, 0);
            }
        }
        
        // If no conclusion heading, try to insert before the last paragraph
        $lastParagraphPos = strrpos($content, '</p>');
        if ($lastParagraphPos !== false) {
            return substr_replace($content, "\n\n" . $faqHtml, $lastParagraphPos, 0);
        }
        
        // If no suitable position found, append at the end
        return $content . "\n\n" . $faqHtml;
    }
    
    /**
     * Validate FAQ count is within acceptable range
     */
    public function validateFAQCount($count) {
        if (!is_numeric($count)) {
            return new WP_Error('invalid_faq_count', 'FAQ count must be a number');
        }
        
        $count = intval($count);
        
        if ($count < $this->minFAQCount || $count > $this->maxFAQCount) {
            return new WP_Error('faq_count_out_of_range', 
                sprintf('FAQ count must be between %d and %d', $this->minFAQCount, $this->maxFAQCount));
        }
        
        return true;
    }
    
    /**
     * Build prompt for FAQ generation
     */
    public function buildFAQPrompt($topic, $primaryKeyword, $count, $options = array()) {
        $tone = $options['tone'] ?? 'professional';
        $targetAudience = $options['target_audience'] ?? 'general';
        $includeKeywords = $options['include_keywords'] ?? array();
        
        $prompt = 'Generate exactly ' . $count . ' frequently asked questions and comprehensive answers about "' . $topic . '".' . "\n\n" .
            'CRITICAL REQUIREMENTS:' . "\n" .
            '- Generate exactly ' . $count . ' FAQ items, no more, no less' . "\n" .
            '- Focus on the primary keyword: "' . $primaryKeyword . '"' . "\n" .
            '- Use a ' . $tone . ' tone throughout' . "\n" .
            '- Target audience: ' . $targetAudience . "\n" .
            '- Every sentence MUST end with proper punctuation' . "\n" .
            '- Use grammatically correct, professional language' . "\n\n" .
            'Content Requirements:' . "\n" .
            '- Questions should be realistic and commonly asked by users' . "\n" .
            '- Answers should be informative, helpful, and actionable (75-150 words each)' . "\n" .
            '- Naturally incorporate the primary keyword "' . $primaryKeyword . '" in relevant answers';

        if (!empty($includeKeywords)) {
            $prompt .= "\n" . '- Also include these related keywords where appropriate: ' . implode(', ', $includeKeywords);
        }

        $prompt .= "\n\n" . 'CRITICAL OUTPUT FORMAT:' . "\n" .
            'Provide ONLY the FAQ content in this exact HTML structure (no preambles, no explanations):' . "\n\n" .
            '<h2>Frequently Asked Questions</h2>' . "\n\n" .
            '<h3>Question 1 text here?</h3>' . "\n" .
            '<p>Comprehensive answer with proper punctuation and valuable information.</p>' . "\n\n" .
            '<h3>Question 2 text here?</h3>' . "\n" .
            '<p>Comprehensive answer with proper punctuation and valuable information.</p>' . "\n\n" .
            '[Continue for all ' . $count . ' questions]' . "\n\n" .
            'Quality Standards:' . "\n" .
            '- Questions must be specific, actionable, and varied in scope' . "\n" .
            '- Answers must be comprehensive, practical, and include specific examples' . "\n" .
            '- All content must have perfect grammar and punctuation';
        
        return $prompt;
    }
    
    /**
     * Set FAQ count limits
     */
    public function setFAQCountLimits($min, $max) {
        $this->minFAQCount = max(0, intval($min));
        $this->maxFAQCount = min(20, intval($max)); // Hard limit of 20
    }
    
    /**
     * Get FAQ count limits
     */
    public function getFAQCountLimits() {
        return array(
            'min' => $this->minFAQCount,
            'max' => $this->maxFAQCount
        );
    }
    
    /**
     * Parse generated FAQ content into FAQ objects
     */
    private function parseGeneratedFAQs($content, $expectedCount) {
        $faqs = array();
        
        // First try to parse HTML format (h3 questions, p answers)
        $pattern = '/<h3[^>]*>(.+?)<\/h3>\s*<p[^>]*>(.+?)<\/p>/s';
        preg_match_all($pattern, $content, $matches, PREG_SET_ORDER);
        
        foreach ($matches as $match) {
            if (count($match) >= 3) {
                $question = trim(wp_strip_all_tags($match[1]));
                $answer = trim(wp_strip_all_tags($match[2]));
                
                if (!empty($question) && !empty($answer)) {
                    $faq = new CodrvaInkflow_FAQ();
                    $faq->setQuestion($question);
                    $faq->setAnswer($answer);
                    
                    $faqs[] = $faq;
                }
            }
        }
        
        // If HTML parsing didn't work, try Q: A: format as fallback
        if (count($faqs) === 0) {
            $faqs = $this->parseQAFormat($content);
        }
        
        // If still no results, try alternative parsing methods
        if (count($faqs) === 0) {
            $faqs = $this->alternativeParsingMethod($content, $expectedCount);
        }
        
        // Limit to expected count
        return array_slice($faqs, 0, $expectedCount);
    }
    
    /**
     * Parse Q: A: format as fallback
     */
    private function parseQAFormat($content) {
        $faqs = array();
        
        // Split content by Q: and A: patterns
        $pattern = '/Q:\s*(.+?)\s*A:\s*(.+?)(?=Q:|$)/s';
        preg_match_all($pattern, $content, $matches, PREG_SET_ORDER);
        
        foreach ($matches as $match) {
            if (count($match) >= 3) {
                $question = trim($match[1]);
                $answer = trim($match[2]);
                
                if (!empty($question) && !empty($answer)) {
                    $faq = new CodrvaInkflow_FAQ();
                    $faq->setQuestion($question);
                    $faq->setAnswer($answer);
                    
                    $faqs[] = $faq;
                }
            }
        }
        
        return $faqs;
    }
    
    /**
     * Alternative parsing method for FAQ content
     */
    private function alternativeParsingMethod($content, $expectedCount) {
        $faqs = array();
        
        // Try parsing with numbered questions
        $pattern = '/(\d+\.?\s*.+?\?)\s*(.+?)(?=\d+\.|\Z)/s';
        preg_match_all($pattern, $content, $matches, PREG_SET_ORDER);
        
        foreach ($matches as $match) {
            if (count($match) >= 3) {
                $question = trim($match[1]);
                $answer = trim($match[2]);
                
                // Clean up question (remove numbering)
                $question = preg_replace('/^\d+\.?\s*/', '', $question);
                
                if (!empty($question) && !empty($answer)) {
                    $faq = new CodrvaInkflow_FAQ();
                    $faq->setQuestion($question);
                    $faq->setAnswer($answer);
                    
                    $faqs[] = $faq;
                }
            }
        }
        
        return $faqs;
    }
    
    /**
     * Format a single FAQ item
     */
    private function formatSingleFAQ($faq, $index, $useSchema = true, $options = array()) {
        $questionHeading = $options['question_heading'] ?? 'h3';
        
        $html = '';
        
        if ($useSchema) {
            $html .= '<div itemscope itemprop="mainEntity" itemtype="https://schema.org/Question">' . "\n";
            $html .= "  <{$questionHeading} itemprop=\"name\">" . esc_html($faq->getQuestion()) . "</{$questionHeading}>\n";
            $html .= '  <div itemscope itemprop="acceptedAnswer" itemtype="https://schema.org/Answer">' . "\n";
            $html .= '    <div itemprop="text">' . "\n";
            $html .= '      ' . wpautop($faq->getAnswer()) . "\n";
            $html .= '    </div>' . "\n";
            $html .= '  </div>' . "\n";
            $html .= '</div>' . "\n\n";
        } else {
            $html .= "<{$questionHeading}>" . esc_html($faq->getQuestion()) . "</{$questionHeading}>\n";
            $html .= wpautop($faq->getAnswer()) . "\n\n";
        }
        
        return $html;
    }
    
    /**
     * Generate FAQ suggestions based on topic analysis
     */
    public function generateFAQSuggestions($topic, $primaryKeyword, $limit = 5) {
        $commonQuestionPatterns = array(
            "What is {keyword}?",
            "How does {keyword} work?",
            "Why is {keyword} important?",
            "When should I use {keyword}?",
            "Where can I find {keyword}?",
            "Who needs {keyword}?",
            "How much does {keyword} cost?",
            "What are the benefits of {keyword}?",
            "How to get started with {keyword}?",
            "What are common {keyword} mistakes?",
            "How to choose the best {keyword}?",
            "What are {keyword} alternatives?",
            "Is {keyword} worth it?",
            "How long does {keyword} take?",
            "What are {keyword} requirements?"
        );
        
        $suggestions = array();
        $keywordLower = strtolower($primaryKeyword);
        
        foreach ($commonQuestionPatterns as $pattern) {
            $question = str_replace('{keyword}', $keywordLower, $pattern);
            $suggestions[] = ucfirst($question);
            
            if (count($suggestions) >= $limit) {
                break;
            }
        }
        
        return $suggestions;
    }
    
    /**
     * Validate FAQ quality
     */
    public function validateFAQQuality($faqCollection) {
        $issues = array();
        
        if (!$faqCollection instanceof CodrvaInkflow_FAQCollection) {
            $issues[] = 'Invalid FAQ collection';
            return $issues;
        }
        
        $faqs = $faqCollection->getFAQs();
        
        foreach ($faqs as $index => $faq) {
            $faqNumber = $index + 1;
            
            // Check question quality
            $question = $faq->getQuestion();
            if (strlen($question) < 10) {
                $issues[] = "FAQ {$faqNumber}: Question too short";
            }
            if (!preg_match('/\?$/', $question)) {
                $issues[] = "FAQ {$faqNumber}: Question should end with question mark";
            }
            
            // Check answer quality
            $answer = $faq->getAnswer();
            if (strlen($answer) < 50) {
                $issues[] = "FAQ {$faqNumber}: Answer too short (minimum 50 characters)";
            }
            if (strlen($answer) > 1000) {
                $issues[] = "FAQ {$faqNumber}: Answer too long (maximum 1000 characters)";
            }
        }
        
        return $issues;
    }
}

/**
 * FAQ Data Model
 */
class CodrvaInkflow_FAQ {
    
    private $question;
    private $answer;
    private $keywords = array();
    private $metadata = array();
    
    /**
     * Set FAQ question
     */
    public function setQuestion($question) {
        $this->question = sanitize_text_field($question);
    }
    
    /**
     * Get FAQ question
     */
    public function getQuestion() {
        return $this->question;
    }
    
    /**
     * Set FAQ answer
     */
    public function setAnswer($answer) {
        $this->answer = wp_kses_post($answer);
    }
    
    /**
     * Get FAQ answer
     */
    public function getAnswer() {
        return $this->answer;
    }
    
    /**
     * Set keywords for this FAQ
     */
    public function setKeywords($keywords) {
        $this->keywords = is_array($keywords) ? $keywords : array($keywords);
    }
    
    /**
     * Get keywords for this FAQ
     */
    public function getKeywords() {
        return $this->keywords;
    }
    
    /**
     * Add metadata
     */
    public function setMetadata($key, $value) {
        $this->metadata[$key] = $value;
    }
    
    /**
     * Get metadata
     */
    public function getMetadata($key = null) {
        if ($key === null) {
            return $this->metadata;
        }
        return isset($this->metadata[$key]) ? $this->metadata[$key] : null;
    }
    
    /**
     * Convert FAQ to HTML
     */
    public function toHTML($options = array()) {
        $questionTag = $options['question_tag'] ?? 'h3';
        $useSchema = $options['use_schema'] ?? false;
        
        $html = '';
        
        if ($useSchema) {
            $html .= '<div itemscope itemprop="mainEntity" itemtype="https://schema.org/Question">';
            $html .= "<{$questionTag} itemprop=\"name\">" . esc_html($this->question) . "</{$questionTag}>";
            $html .= '<div itemscope itemprop="acceptedAnswer" itemtype="https://schema.org/Answer">';
            $html .= '<div itemprop="text">' . wpautop($this->answer) . '</div>';
            $html .= '</div></div>';
        } else {
            $html .= "<{$questionTag}>" . esc_html($this->question) . "</{$questionTag}>";
            $html .= wpautop($this->answer);
        }
        
        return $html;
    }
    
    /**
     * Validate FAQ data
     */
    public function validate() {
        $errors = array();
        
        if (empty($this->question)) {
            $errors[] = 'Question is required';
        }
        
        if (empty($this->answer)) {
            $errors[] = 'Answer is required';
        }
        
        if (strlen($this->question) < 10) {
            $errors[] = 'Question is too short';
        }
        
        if (strlen($this->answer) < 20) {
            $errors[] = 'Answer is too short';
        }
        
        return $errors;
    }
    
    /**
     * Convert to array
     */
    public function toArray() {
        return array(
            'question' => $this->question,
            'answer' => $this->answer,
            'keywords' => $this->keywords,
            'metadata' => $this->metadata
        );
    }
}

/**
 * FAQ Collection Model
 */
class CodrvaInkflow_FAQCollection {
    
    private $faqs = array();
    private $metadata = array();
    
    /**
     * Add FAQ to collection
     */
    public function addFAQ(CodrvaInkflow_FAQ $faq) {
        $this->faqs[] = $faq;
    }
    
    /**
     * Get all FAQs
     */
    public function getFAQs() {
        return $this->faqs;
    }
    
    /**
     * Get FAQ count
     */
    public function getCount() {
        return count($this->faqs);
    }
    
    /**
     * Convert collection to HTML
     */
    public function toHTML($options = array()) {
        if (empty($this->faqs)) {
            return '';
        }
        
        $sectionTitle = $options['section_title'] ?? 'Frequently Asked Questions';
        $headingLevel = $options['heading_level'] ?? 'h2';
        $useSchema = $options['use_schema'] ?? false; // see note above: plain HTML only
        
        $html = "<{$headingLevel}>{$sectionTitle}</{$headingLevel}>\n\n";
        
        if ($useSchema) {
            $html .= '<div itemscope itemtype="https://schema.org/FAQPage">' . "\n";
        }
        
        foreach ($this->faqs as $faq) {
            $html .= $faq->toHTML($options) . "\n\n";
        }
        
        if ($useSchema) {
            $html .= '</div>' . "\n";
        }
        
        return $html;
    }
    
    /**
     * Validate collection
     */
    public function validate() {
        $errors = array();
        
        if (empty($this->faqs)) {
            $errors[] = 'FAQ collection is empty';
            return $errors;
        }
        
        foreach ($this->faqs as $index => $faq) {
            $faqErrors = $faq->validate();
            if (!empty($faqErrors)) {
                $errors[] = "FAQ " . ($index + 1) . ": " . implode(', ', $faqErrors);
            }
        }
        
        return $errors;
    }
    
    /**
     * Set collection metadata
     */
    public function setMetadata($key, $value) {
        $this->metadata[$key] = $value;
    }
    
    /**
     * Get collection metadata
     */
    public function getMetadata($key = null) {
        if ($key === null) {
            return $this->metadata;
        }
        return isset($this->metadata[$key]) ? $this->metadata[$key] : null;
    }
    
    /**
     * Convert to array
     */
    public function toArray() {
        return array(
            'faqs' => array_map(function($faq) {
                return $faq->toArray();
            }, $this->faqs),
            'count' => $this->getCount(),
            'metadata' => $this->metadata
        );
    }
}