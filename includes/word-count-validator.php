<?php
/**
 * Codrva AI Blog Generator Word Count Validator
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Word Count Validator Class
 * Ensures generated content meets specified word count requirements with retry logic
 */
class CodrvaInkflow_WordCountValidator {
    
    private $wordCountRanges = array();
    private $tolerancePercentage = 15; // 15% tolerance for word count deviation
    private $maxRetries = 2;
    
    public function __construct() {
        $this->loadWordCountRanges();
    }
    
    /**
     * Validate word count against target range
     */
    public function validateWordCount($content, $targetRange) {
        if (empty($content) || empty($targetRange)) {
            return array(
                'valid' => false,
                'actual_count' => 0,
                'target_range' => $targetRange,
                'message' => 'Invalid content or target range'
            );
        }
        
        $actualCount = $this->calculateWordCount($content);
        $isValid = $this->isWithinRange($actualCount, $targetRange);
        
        return array(
            'valid' => $isValid,
            'actual_count' => $actualCount,
            'target_range' => $targetRange,
            'target_min' => $targetRange['min'],
            'target_max' => $targetRange['max'],
            'deviation_percentage' => $this->calculateDeviationPercentage($actualCount, $targetRange),
            'message' => $this->getValidationMessage($actualCount, $targetRange, $isValid)
        );
    }
    
    /**
     * Calculate accurate word count using WordPress standards
     */
    public function calculateWordCount($content) {
        if (empty($content)) {
            return 0;
        }
        
        // Remove HTML tags
        $text = wp_strip_all_tags($content);
        
        // Remove extra whitespace and normalize
        $text = preg_replace('/\s+/', ' ', trim($text));
        
        // Handle empty content after cleaning
        if (empty($text)) {
            return 0;
        }
        
        // Split by whitespace and count
        $words = preg_split('/\s+/', $text);
        
        // Filter out empty strings and very short "words" (likely punctuation)
        $words = array_filter($words, function($word) {
            return strlen(trim($word)) > 0;
        });
        
        return count($words);
    }
    
    /**
     * Determine if retry is needed based on word count deviation
     */
    public function shouldRetry($actualCount, $targetRange, $currentRetry = 0) {
        if ($currentRetry >= $this->maxRetries) {
            return false;
        }
        
        $deviationPercentage = $this->calculateDeviationPercentage($actualCount, $targetRange);
        
        // Retry if deviation is greater than tolerance
        return $deviationPercentage > $this->tolerancePercentage;
    }
    
    /**
     * Adjust prompt to emphasize word count requirements
     */
    public function adjustPromptForWordCount($originalPrompt, $targetRange, $actualCount, $retryCount = 0) {
        $targetMin = $targetRange['min'];
        $targetMax = $targetRange['max'];
        $targetAverage = intval(($targetMin + $targetMax) / 2);
        
        // Determine if content was too short or too long
        $tooShort = $actualCount < $targetMin;
        $tooLong = $actualCount > $targetMax;
        
        // Build adjustment instructions
        $adjustmentInstructions = "\n\n---\nCRITICAL REVISION INSTRUCTIONS (ATTEMPT " . ($retryCount + 1) . "):\n";
        $adjustmentInstructions .= "- Target word count: {$targetMin}-{$targetMax} words (aim for approximately {$targetAverage} words)\n";
        
        if ($retryCount > 0) {
            $adjustmentInstructions .= "- The previous version had {$actualCount} words, which was " .
                                     ($tooShort ? "too short" : ($tooLong ? "too long" : "acceptable")) . "\n";
        }
        
        if ($tooShort) {
            $adjustmentInstructions .= "- ACTION REQUIRED: You MUST EXPAND the content significantly. The previous version was too short. Add more depth, details, and examples.\n";
            $adjustmentInstructions .= "  * Add at least two new H2 sections with comprehensive paragraphs.\n";
            $adjustmentInstructions .= "  * For every existing section, add more detailed explanations, data, or practical examples.\n";
            $adjustmentInstructions .= "  * Elaborate on the introduction to provide more context and create a stronger hook.\n";
        } elseif ($tooLong) {
            $adjustmentInstructions .= "- ACTION REQUIRED: You MUST REDUCE the content length. The previous version was too long.\n";
            $adjustmentInstructions .= "  * Be more concise and remove any repetitive sentences or paragraphs.\n";
            $adjustmentInstructions .= "  * Merge shorter sections where possible.\n";
            $adjustmentInstructions .= "  * Focus only on the most critical information and remove any filler content.\n";
        }
        
        $adjustmentInstructions .= "- Do not apologize or mention these instructions in the final output. Simply provide the revised, complete article.\n---";
        
        return $originalPrompt . $adjustmentInstructions;
    }
    
    /**
     * Get word count range for a given length setting
     */
    public function getWordCountRange($lengthSetting) {
        return isset($this->wordCountRanges[$lengthSetting]) 
            ? $this->wordCountRanges[$lengthSetting] 
            : $this->wordCountRanges['medium'];
    }
    
    /**
     * Get all available word count ranges
     */
    public function getAllWordCountRanges() {
        return $this->wordCountRanges;
    }
    
    /**
     * Set custom tolerance percentage
     */
    public function setTolerancePercentage($percentage) {
        $this->tolerancePercentage = max(0, min(50, intval($percentage)));
    }
    
    /**
     * Set maximum retry attempts
     */
    public function setMaxRetries($retries) {
        $this->maxRetries = max(0, min(5, intval($retries)));
    }
    
    /**
     * Load word count ranges based on length settings
     */
    private function loadWordCountRanges() {
        $this->wordCountRanges = array(
            'short' => array(
                'min' => 800,
                'max' => 1000,
                'label' => 'Short (800-1000 words)'
            ),
            'medium' => array(
                'min' => 1500,
                'max' => 2500,
                'label' => 'Medium (1500-2500 words)'
            ),
            'long' => array(
                'min' => 2500,
                'max' => 4000,
                'label' => 'Long (2500-4000 words)'
            ),
            'deep' => array(
                'min' => 5000,
                'max' => 8000,
                'label' => 'Deep (5000+ words)'
            )
        );
    }
    
    /**
     * Check if word count is within acceptable range
     */
    private function isWithinRange($actualCount, $targetRange) {
        return $actualCount >= $targetRange['min'] && $actualCount <= $targetRange['max'];
    }
    
    /**
     * Calculate deviation percentage from target range
     */
    private function calculateDeviationPercentage($actualCount, $targetRange) {
        $targetMin = $targetRange['min'];
        $targetMax = $targetRange['max'];
        $targetAverage = ($targetMin + $targetMax) / 2;
        
        if ($actualCount >= $targetMin && $actualCount <= $targetMax) {
            return 0; // Within range
        }
        
        if ($actualCount < $targetMin) {
            // Too short - calculate how far below minimum
            return (($targetMin - $actualCount) / $targetMin) * 100;
        } else {
            // Too long - calculate how far above maximum
            return (($actualCount - $targetMax) / $targetMax) * 100;
        }
    }
    
    /**
     * Get validation message based on results
     */
    private function getValidationMessage($actualCount, $targetRange, $isValid) {
        if ($isValid) {
            return "Word count is within target range ({$actualCount} words)";
        }
        
        $targetMin = $targetRange['min'];
        $targetMax = $targetRange['max'];
        
        if ($actualCount < $targetMin) {
            $shortfall = $targetMin - $actualCount;
            return "Content is too short by {$shortfall} words ({$actualCount} words, target: {$targetMin}-{$targetMax})";
        } else {
            $excess = $actualCount - $targetMax;
            return "Content is too long by {$excess} words ({$actualCount} words, target: {$targetMin}-{$targetMax})";
        }
    }
    
    /**
     * Get retry strategy based on previous attempts
     */
    public function getRetryStrategy($validationHistory) {
        if (empty($validationHistory)) {
            return 'standard';
        }
        
        $lastAttempt = end($validationHistory);
        $actualCount = $lastAttempt['actual_count'];
        $targetRange = $lastAttempt['target_range'];
        
        // Analyze pattern of previous attempts
        if (count($validationHistory) >= 2) {
            $previousAttempt = $validationHistory[count($validationHistory) - 2];
            $trend = $actualCount - $previousAttempt['actual_count'];
            
            if ($trend > 0 && $actualCount < $targetRange['min']) {
                return 'aggressive_expansion'; // Getting closer but still too short
            } elseif ($trend < 0 && $actualCount > $targetRange['max']) {
                return 'aggressive_reduction'; // Getting closer but still too long
            }
        }
        
        // Default strategies based on current state
        if ($actualCount < $targetRange['min']) {
            return 'expansion';
        } elseif ($actualCount > $targetRange['max']) {
            return 'reduction';
        }
        
        return 'fine_tuning';
    }
    
    /**
     * Apply retry strategy to prompt adjustment
     */
    public function applyRetryStrategy($originalPrompt, $strategy, $targetRange, $actualCount) {
        $basePrompt = $this->adjustPromptForWordCount($originalPrompt, $targetRange, $actualCount);
        
        switch ($strategy) {
            case 'aggressive_expansion':
                $basePrompt .= "\n\nSTRATEGY: SIGNIFICANTLY EXPAND CONTENT\n";
                $basePrompt .= "- Add multiple detailed examples for each point\n";
                $basePrompt .= "- Include comprehensive background information\n";
                $basePrompt .= "- Add step-by-step breakdowns where applicable\n";
                $basePrompt .= "- Add practical detail, worked examples or step-by-step explanation (do not invent statistics or data)\n";
                break;
                
            case 'aggressive_reduction':
                $basePrompt .= "\n\nSTRATEGY: SIGNIFICANTLY REDUCE CONTENT\n";
                $basePrompt .= "- Focus only on essential information\n";
                $basePrompt .= "- Remove redundant explanations\n";
                $basePrompt .= "- Use bullet points instead of long paragraphs\n";
                $basePrompt .= "- Eliminate unnecessary examples\n";
                break;
                
            case 'expansion':
                $basePrompt .= "\n\nSTRATEGY: EXPAND CONTENT MODERATELY\n";
                $basePrompt .= "- Add more detail to existing sections\n";
                $basePrompt .= "- Include additional relevant points\n";
                $basePrompt .= "- Provide more context and explanation\n";
                break;
                
            case 'reduction':
                $basePrompt .= "\n\nSTRATEGY: REDUCE CONTENT MODERATELY\n";
                $basePrompt .= "- Be more concise in explanations\n";
                $basePrompt .= "- Combine related points\n";
                $basePrompt .= "- Remove less important details\n";
                break;
                
            case 'fine_tuning':
                $basePrompt .= "\n\nSTRATEGY: FINE-TUNE CONTENT LENGTH\n";
                $basePrompt .= "- Make minor adjustments to reach target\n";
                $basePrompt .= "- Maintain current quality and structure\n";
                break;
        }
        
        return $basePrompt;
    }
    
    /**
     * Generate word count report for logging
     */
    public function generateWordCountReport($validationResults) {
        $report = array(
            'timestamp' => current_time('mysql'),
            'target_range' => $validationResults['target_range'],
            'actual_count' => $validationResults['actual_count'],
            'valid' => $validationResults['valid'],
            'deviation_percentage' => $validationResults['deviation_percentage'],
            'message' => $validationResults['message']
        );
        
        return $report;
    }
    
    /**
     * Get word count statistics for analytics
     */
    public function getWordCountStats($validationHistory) {
        if (empty($validationHistory)) {
            return array();
        }
        
        $totalAttempts = count($validationHistory);
        $successfulAttempts = array_filter($validationHistory, function($result) {
            return $result['valid'];
        });
        
        $wordCounts = array_column($validationHistory, 'actual_count');
        $deviations = array_column($validationHistory, 'deviation_percentage');
        
        return array(
            'total_attempts' => $totalAttempts,
            'successful_attempts' => count($successfulAttempts),
            'success_rate' => $totalAttempts > 0 ? (count($successfulAttempts) / $totalAttempts) * 100 : 0,
            'average_word_count' => $totalAttempts > 0 ? array_sum($wordCounts) / $totalAttempts : 0,
            'average_deviation' => $totalAttempts > 0 ? array_sum($deviations) / $totalAttempts : 0,
            'min_word_count' => $totalAttempts > 0 ? min($wordCounts) : 0,
            'max_word_count' => $totalAttempts > 0 ? max($wordCounts) : 0
        );
    }
}