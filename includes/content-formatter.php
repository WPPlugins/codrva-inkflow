<?php
/**
 * Codrva AI Blog Generator Content Formatter
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Content Formatter Class
 * Converts AI-generated content (Markdown-style) to WordPress-compatible HTML.
 */
class CodrvaInkflow_ContentFormatter {

    /**
     * Formats raw AI-generated content into clean, WordPress-compatible HTML.
     *
     * @param string $content The raw content from the AI.
     * @return string The formatted HTML content.
     */
    public static function formatForWordPress($content) {
        if (!is_string($content) || empty(trim($content))) {
            return '';
        }


        // 1. Initial cleanup to remove common AI artifacts
        $processedContent = self::initialCleanup($content);
        
        // Check if content is already properly formatted HTML
        $isAlreadyHTML = preg_match('/<(p|h[1-6]|ul|ol|li|strong|em)\b[^>]*>/i', $processedContent);
        
        if ($isAlreadyHTML) {
            // Content is already HTML - just clean it up and return
            $processedContent = preg_replace('/<h1[^>]*>.*?<\/h1>/i', '', $processedContent, 1);
            $processedContent = self::fixFormattingIssues($processedContent);
            $processedContent = preg_replace('/<p>\s*<\/p>/i', '', $processedContent);
            return $processedContent;
        }

        // 2. Detect and format numbered sections (the main issue)
        $processedContent = self::detectNumberedSections($processedContent);
        
        // 2.5. If still no structure detected, try to add basic paragraph breaks
        if (strpos($processedContent, '##') === false) {
            $processedContent = self::addBasicStructure($processedContent);
        }

        // 3. Convert markdown to HTML
        $processedContent = self::convertMarkdownToHTML($processedContent);

        // 4. Strip any H1 tags, as the post title is handled by WordPress itself
        $processedContent = preg_replace('/<h1[^>]*>.*?<\/h1>/i', '', $processedContent, 1);

        // 5. Use WordPress's core wpautop() function to create proper paragraphs
        if (function_exists('wpautop')) {
            $processedContent = wpautop($processedContent, true);
        }

        // 6. Break up long paragraphs that still contain multiple topics
        $processedContent = self::breakUpLongParagraphs($processedContent);

        // 7. Fix common formatting issues
        $processedContent = self::fixFormattingIssues($processedContent);

        // 8. Final cleanup
        $processedContent = preg_replace('/<p>\s*<\/p>/i', '', $processedContent);

        return $processedContent;
    }

    /**
     * Performs initial cleanup of raw AI content.
     * @param string $content The raw content.
     * @return string Cleaned content.
     */
    private static function initialCleanup($content) {
        // Trim whitespace
        $content = trim($content);
        
        // Check if content is already HTML formatted - if so, return as-is to avoid double processing
        if (preg_match('/<(p|h[1-6]|ul|ol|li|strong|em)\b[^>]*>/i', $content)) {
            return $content;
        }
        
        // Remove common AI preambles
        $content = preg_replace('/^Here is the (HTML|article|content):?\s*/i', '', $content);
        
        // Remove markdown code block fences
        $content = preg_replace('/^```(html)?\s*/i', '', $content);
        $content = preg_replace('/```\s*$/i', '', $content);
        
        // Remove metadata comments
        $content = preg_replace('/<!--.*?-->/s', '', $content);
        
        // Remove separators
        $content = preg_replace('/^---+\s*$/m', '', $content);
        
        return trim($content);
    }

    /**
     * Detect and format numbered sections in wall of text
     * This is the core function to fix the formatting issue
     * @param string $content The content to process
     * @return string Content with proper structure
     */
    private static function detectNumberedSections($content) {

        // First, check if content already has proper markdown structure
        if (preg_match('/^##\s+/m', $content) || preg_match('/^###\s+/m', $content)) {
            // Content already has markdown headings, don't interfere
            return $content;
        }
        
        // Enhanced section detection for content without proper punctuation
        // Look for common section patterns that appear in AI-generated content
        
        // Pattern 1: Look for section titles that appear after periods and spaces
        // Examples: "results. Content Strategy plays" -> "results.\n\n## Content Strategy\n\nplays"
        $majorSections = array(
            'Content Strategy', 'User Intent', 'Keyword Research', 'Technical SEO', 
            'Best Practices', 'Core Benefits', 'Key Applications', 'Real-World Examples',
            'How to Implement', 'Future of', 'Conclusion', 'Understanding SEO',
            'Implementation', 'Key Features', 'Benefits', 'Advantages', 'Introduction'
        );
        
        foreach ($majorSections as $section) {
            // Pattern: sentence ending + space + SectionTitle + space + lowercase word
            $pattern = '/([.!?])\s+(' . preg_quote($section, '/') . ')\s+([a-z])/';
            $content = preg_replace($pattern, "$1\n\n## $2\n\n$3", $content);
        }
        
        // Pattern 2: Handle numbered subsections like "1 Differentiating GEO and Local SEO"
        // Look for: sentence ending + space + number + space + Title Case Words + space + word
        $content = preg_replace('/([.!?])\s+(\d+)\s+([A-Z][a-z]+(?:\s+[A-Z][a-z]+){1,6})\s+([A-Z][a-z])/', "$1\n\n### $2. $3\n\n$4", $content);
        
        // Pattern 3: Handle action-oriented sections that should be subheadings
        $actionSections = array(
            'Keyword Research', 'Monitor and Analyze', 'Create Location-Specific Content',
            'Optimize Google My Business', 'Industry 1', 'Industry 2', 'Industry 3'
        );
        
        foreach ($actionSections as $section) {
            // Pattern: sentence ending + space + ActionSection + colon/space + word
            $pattern = '/([.!?])\s+(' . preg_quote($section, '/') . ')(\s*:?\s*)([A-Z][a-z])/';
            $content = preg_replace($pattern, "$1\n\n### $2\n\n$4", $content);
        }
        
        // Pattern 4: Handle conclusion-style sections
        $conclusionPatterns = array(
            'In conclusion', 'To conclude', 'Finally', 'In summary', 'Overall', 'Conclusion'
        );
        
        foreach ($conclusionPatterns as $pattern) {
            $regex = '/([.!?])\s+(' . preg_quote($pattern, '/') . ')\s*,?\s*([a-z])/i';
            $content = preg_replace($regex, "$1\n\n## $2\n\n$3", $content);
        }
        
        // Pattern 5: If still no structure, try to detect capitalized phrases that could be headings
        if (strpos($content, '##') === false) {
            // Look for patterns like ". Important Topic Here some text"
            $content = preg_replace('/([.!?])\s+([A-Z][a-z]+(?:\s+[A-Z][a-z]+){1,4})\s+([a-z])/', "$1\n\n## $2\n\n$3", $content);
        }
        
        return $content;
    }

    /**
     * Convert markdown to HTML
     * @param string $content The content to process
     * @return string Content with HTML
     */
    private static function convertMarkdownToHTML($content) {
        // Handle headings - exactly like the example
        $content = preg_replace('/^##\s+(.*)/m', '<h2>$1</h2>', $content);
        $content = preg_replace('/^###\s+(.*)/m', '<h3>$1</h3>', $content);
        $content = preg_replace('/^####\s+(.*)/m', '<h4>$1</h4>', $content);
        
        // Bold and italic - exactly like the example
        $content = preg_replace('/\*\*(.*?)\*\*/s', '<strong>$1</strong>', $content);
        $content = preg_replace('/(?<!\*)\*(?!\s)(.*?)(?<!\s)\*(?!\*)/s', '<em>$1</em>', $content);

        // Enhanced list handling to match the example format
        // Unordered lists with bold items (- **Item** – Description)
        $content = preg_replace_callback('/(^\s*[\*\-]\s+.*(?:\n\s*[\*\-]\s+.*)*)/m', function($matches) {
            $items = preg_split('/^\s*[\*\-]\s+/m', $matches[0], -1, PREG_SPLIT_NO_EMPTY);
            $html = "<ul>\n";
            foreach ($items as $item) {
                $item = trim($item);
                // Handle bold items with descriptions (like in the example)
                $item = preg_replace('/\*\*(.*?)\*\*\s*[–-]\s*(.*)/', '<strong>$1</strong> – $2', $item);
                $html .= "\t<li>" . $item . "</li>\n";
            }
            $html .= "</ul>\n";
            return $html;
        }, $content);

        // Ordered lists with bold items (1. **Item** – Description)
        $content = preg_replace_callback('/(^\s*\d+\.\s+.*(?:\n\s*\d+\.\s+.*)*)/m', function($matches) {
            $items = preg_split('/^\s*\d+\.\s+/m', $matches[0], -1, PREG_SPLIT_NO_EMPTY);
            $html = "<ol>\n";
            foreach ($items as $item) {
                $item = trim($item);
                // Handle bold items with descriptions (like in the example)
                $item = preg_replace('/\*\*(.*?)\*\*\s*[–-]\s*(.*)/', '<strong>$1</strong> – $2', $item);
                $html .= "\t<li>" . $item . "</li>\n";
            }
            $html .= "</ol>\n";
            return $html;
        }, $content);

        return $content;
    }

    /**
     * Fix common formatting issues
     * @param string $content The content to process
     * @return string Fixed content
     */
    private static function fixFormattingIssues($content) {
        // Fix headings wrapped in paragraphs
        $content = preg_replace('/<p>\s*(<h[1-6][^>]*>.*?<\/h[1-6]>)\s*<\/p>/i', '$1', $content);
        
        // Fix lists wrapped in paragraphs
        $content = preg_replace('/<p>\s*(<[uo]l>.*?<\/[uo]l>)\s*<\/p>/s', '$1', $content);
        
        // Add periods to paragraphs that don't end with punctuation
        $content = preg_replace_callback('/<p>(.*?)<\/p>/s', function($matches) {
            $text = trim($matches[1]);
            
            // Skip if empty or already has punctuation or contains HTML
            if (empty($text) || preg_match('/[.!?:>]\s*$/', $text) || preg_match('/<[^>]+>/', $text)) {
                return $matches[0];
            }
            
            // Add period if ends with word character
            if (preg_match('/\w\s*$/', $text)) {
                $text .= '.';
            }
            
            return '<p>' . $text . '</p>';
        }, $content);
        
        // Ensure proper spacing after headings
        $content = preg_replace('/(<\/h[1-6]>)\s*(<p>)/', "$1\n$2", $content);
        
        return $content;
    }
    
    /**
     * Add intelligent structure to content that has no headings
     * @param string $content The content to process
     * @return string Content with improved structure
     */
    private static function addBasicStructure($content) {
        // If content is one giant paragraph, try to break it up intelligently
        if (strlen($content) > 500 && substr_count($content, '.') > 5) {
            
            // Method 1: Enhanced topic transition detection
            $topicTransitions = array(
                // SEO and Marketing topics
                'Content Strategy', 'User Intent', 'Keyword Research', 'Technical SEO',
                'Search Engine Optimization', 'Social Media Marketing', 'Email Marketing',
                'Pay-Per-Click', 'Analytics', 'Conversion Rate', 'Link Building',
                
                // Business and Strategy
                'Best Practices', 'Implementation', 'Benefits', 'Advantages', 'Key Features',
                'Business Strategy', 'Market Analysis', 'Competitive Analysis', 'ROI',
                
                // Content types
                'How to', 'Why', 'What is', 'Understanding', 'Introduction', 'Conclusion',
                'Getting Started', 'Advanced Techniques', 'Tips and Tricks', 'Common Mistakes',
                
                // Action-oriented
                'Step by Step', 'Quick Guide', 'Complete Guide', 'Ultimate Guide',
                'Tools and Resources', 'Case Study', 'Real World Examples'
            );
            
            foreach ($topicTransitions as $transition) {
                // Look for: ". TransitionWord" and make it a heading
                $pattern = '/\.\s+(' . preg_quote($transition, '/') . ')(\s+[a-z])/i';
                $content = preg_replace($pattern, ".\n\n## $1\n\n$2", $content);
            }
            
            // Method 2: Detect numbered or bulleted concepts
            // Look for patterns like ". 1. Something" or ". First," or ". Additionally,"
            $listIndicators = array(
                'First', 'Second', 'Third', 'Fourth', 'Fifth', 'Finally',
                'Additionally', 'Furthermore', 'Moreover', 'However', 'Therefore',
                'In addition', 'On the other hand', 'As a result', 'For example',
                'For instance', 'In contrast', 'Similarly', 'Meanwhile'
            );
            
            foreach ($listIndicators as $indicator) {
                $pattern = '/\.\s+(' . preg_quote($indicator, '/') . ')(\s*,?\s*)([a-z])/i';
                $content = preg_replace($pattern, ".\n\n### $1\n\n$3", $content);
            }
            
            // Method 3: If still no structure, use intelligent sentence analysis
            if (strpos($content, '##') === false && strlen($content) > 1000) {
                $content = self::createIntelligentStructure($content);
            }
        }
        
        return $content;
    }
    
    /**
     * Create intelligent structure from unstructured content
     * @param string $content The content to structure
     * @return string Structured content
     */
    private static function createIntelligentStructure($content) {
        // Split content into sentences
        $sentences = preg_split('/(?<=[.!?])\s+/', $content, -1, PREG_SPLIT_NO_EMPTY);
        
        if (count($sentences) < 6) {
            return $content; // Too short to structure meaningfully
        }
        
        $structured = "";
        $sentenceCount = count($sentences);
        
        // Determine optimal number of sections based on content length
        if ($sentenceCount <= 10) {
            $sectionsNeeded = 3;
        } elseif ($sentenceCount <= 20) {
            $sectionsNeeded = 4;
        } else {
            $sectionsNeeded = 5;
        }
        
        $sentencesPerSection = intval($sentenceCount / $sectionsNeeded);
        
        // Analyze content to generate contextual section titles
        $sectionTitles = self::generateContextualSectionTitles($sentences, $sectionsNeeded);
        
        for ($i = 0; $i < $sectionsNeeded; $i++) {
            $sectionStart = $i * $sentencesPerSection;
            $sectionEnd = ($i === $sectionsNeeded - 1) ? $sentenceCount : ($i + 1) * $sentencesPerSection;
            
            // Add section heading
            $sectionTitle = $sectionTitles[$i];
            $structured .= "## $sectionTitle\n\n";
            
            // Add sentences for this section
            for ($j = $sectionStart; $j < $sectionEnd; $j++) {
                if (isset($sentences[$j])) {
                    $structured .= trim($sentences[$j]) . " ";
                }
            }
            $structured = trim($structured) . "\n\n";
        }
        
        return $structured;
    }
    
    /**
     * Generate contextual section titles based on content analysis
     * @param array $sentences Array of sentences
     * @param int $sectionsNeeded Number of sections needed
     * @return array Array of section titles
     */
    private static function generateContextualSectionTitles($sentences, $sectionsNeeded) {
        // Analyze content for keywords to generate relevant titles
        $allText = implode(' ', $sentences);
        $keywords = self::extractKeywords($allText);
        
        // Default section titles
        $defaultTitles = array(
            'Introduction',
            'Key Concepts', 
            'Implementation',
            'Best Practices',
            'Advanced Strategies',
            'Conclusion'
        );
        
        // Try to create contextual titles based on detected keywords
        $contextualTitles = array();
        
        // First section is usually introduction
        $contextualTitles[] = 'Introduction';
        
        // Middle sections based on content
        if (in_array('seo', $keywords) || in_array('search', $keywords)) {
            $contextualTitles[] = 'SEO Fundamentals';
            $contextualTitles[] = 'Optimization Strategies';
        } elseif (in_array('marketing', $keywords) || in_array('business', $keywords)) {
            $contextualTitles[] = 'Marketing Strategies';
            $contextualTitles[] = 'Business Implementation';
        } elseif (in_array('content', $keywords) || in_array('writing', $keywords)) {
            $contextualTitles[] = 'Content Creation';
            $contextualTitles[] = 'Content Optimization';
        } else {
            $contextualTitles[] = 'Key Concepts';
            $contextualTitles[] = 'Implementation';
        }
        
        // Add more sections if needed
        while (count($contextualTitles) < $sectionsNeeded - 1) {
            $contextualTitles[] = $defaultTitles[count($contextualTitles)] ?? 'Additional Insights';
        }
        
        // Last section is usually conclusion
        $contextualTitles[] = 'Conclusion';
        
        return array_slice($contextualTitles, 0, $sectionsNeeded);
    }
    
    /**
     * Extract keywords from text for contextual analysis
     * @param string $text The text to analyze
     * @return array Array of keywords
     */
    private static function extractKeywords($text) {
        $text = strtolower($text);
        $text = preg_replace('/[^a-z\s]/', ' ', $text);
        $words = explode(' ', $text);
        
        // Common keywords to look for
        $targetKeywords = array(
            'seo', 'search', 'optimization', 'marketing', 'content', 'business',
            'strategy', 'digital', 'online', 'website', 'traffic', 'keywords',
            'social', 'media', 'email', 'analytics', 'conversion', 'roi'
        );
        
        $foundKeywords = array();
        foreach ($targetKeywords as $keyword) {
            if (in_array($keyword, $words)) {
                $foundKeywords[] = $keyword;
            }
        }
        
        return $foundKeywords;
    }
    
    /**
     * Break up long paragraphs that contain multiple topics
     * @param string $content The content to process
     * @return string Content with better paragraph breaks
     */
    private static function breakUpLongParagraphs($content) {
        // Look for very long paragraphs and try to break them at logical points
        $content = preg_replace_callback('/<p>(.*?)<\/p>/s', function($matches) {
            $paragraph = $matches[1];
            
            // If paragraph is very long (>500 chars), try to break it up
            if (strlen($paragraph) > 500) {
                // Break at numbered points like "1 Something" or "2 Another thing"
                $paragraph = preg_replace('/(\w)\s+(\d+)\s+([A-Z][a-z]+(?:\s+[A-Z][a-z]+){1,4})\s+([A-Z][a-z])/', "$1</p>\n\n<h3>$2. $3</h3>\n\n<p>$4", $paragraph);
                
                // Break at obvious topic changes (capital letter after space, indicating new topic)
                $paragraph = preg_replace('/(\w)\s+([A-Z][a-z]+\s+[A-Z][a-z]+)\s+([A-Z][a-z]+\s+[a-z])/', "$1</p>\n\n<p><strong>$2:</strong> $3", $paragraph);
            }
            
            return '<p>' . $paragraph . '</p>';
        }, $content);
        
        return $content;
    }

    /**
     * Generate meta description from content with improved keyword integration.
     * @param string $content The HTML content.
     * @param string $primaryKeyword The primary keyword to ensure is included.
     * @param int $targetLength The target length for the description.
     * @return string The generated meta description.
     */
    public static function generateMetaDescription($content, $primaryKeyword, $targetLength = 155) {
        // Extract clean text from content
        $text = wp_strip_all_tags($content);
        $text = preg_replace('/\s+/', ' ', $text); // Normalize whitespace
        $text = trim($text);
        
        // If content is very short, use it as-is
        if (strlen($text) <= $targetLength) {
            return $text;
        }
        
        // Try to find a good excerpt that includes the primary keyword
        if (!empty($primaryKeyword)) {
            $keywordPos = stripos($text, $primaryKeyword);
            if ($keywordPos !== false) {
                // Extract text around the keyword
                $start = max(0, $keywordPos - 50);
                $excerpt = substr($text, $start, $targetLength + 50);
                
                // Find sentence boundaries
                $sentences = preg_split('/(?<=[.!?])\s+/', $excerpt, -1, PREG_SPLIT_NO_EMPTY);
                $metaDescription = '';
                
                foreach ($sentences as $sentence) {
                    if (strlen($metaDescription . $sentence) <= $targetLength - 3) {
                        $metaDescription .= $sentence . ' ';
                    } else {
                        break;
                    }
                }
                
                $metaDescription = trim($metaDescription);
                
                // If we got a good description with the keyword, use it
                if (strlen($metaDescription) > 50 && stripos($metaDescription, $primaryKeyword) !== false) {
                    return substr($metaDescription, 0, $targetLength);
                }
            }
        }
        
        // Fallback: use first sentences up to target length
        $sentences = preg_split('/(?<=[.!?])\s+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $metaDescription = '';
        
        foreach ($sentences as $sentence) {
            if (strlen($metaDescription . $sentence) <= $targetLength - 3) {
                $metaDescription .= $sentence . ' ';
            } else {
                break;
            }
        }
        
        $metaDescription = trim($metaDescription);
        
        // Ensure it contains primary keyword if provided and there's room
        if (!empty($primaryKeyword) && stripos($metaDescription, $primaryKeyword) === false) {
            $keywordLength = strlen($primaryKeyword) + 2; // +2 for ": "
            if (strlen($metaDescription) + $keywordLength <= $targetLength) {
                $metaDescription = $primaryKeyword . ': ' . $metaDescription;
            }
        }
        
        // Final length check and truncation
        if (strlen($metaDescription) > $targetLength) {
            $metaDescription = substr($metaDescription, 0, $targetLength - 3) . '...';
        }

        return $metaDescription;
    }
}